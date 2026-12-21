<?php

namespace App\Domain\Distribution\Services;

use App\Domain\Administration\Services\DocumentSequenceService;
use App\Domain\Distribution\Models\MaterialBackorder;
use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\MaterialRequisitionDestination;
use App\Domain\Distribution\Models\MaterialRequisitionItem;
use App\Domain\Inventory\Models\InventoryBalance;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Inventory\Services\StockReservationService;
use App\Domain\Warehouse\Models\Warehouse;
use App\Domain\Workflow\Contracts\ApprovalEngine;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\DTOs\Distribution\MaterialRequisitionData;
use App\DTOs\Distribution\StockIssueData;
use App\DTOs\Distribution\StockIssueItemData;
use App\DTOs\Inventory\StockReservationData;
use App\DTOs\Inventory\StockReservationLineData;
use App\Enums\DocumentType;
use App\Enums\IssueStatus;
use App\Enums\MaterialBackorderStatus;
use App\Enums\RequisitionStatus;
use App\Enums\StockDimensionType;
use App\Enums\WarehouseAccessLevel;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Permissions;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Material requisition lifecycle: request, approval, warehouse reservation and
 * shortfall backorders. Physical movements belong to StockIssueService.
 */
class MaterialRequisitionService
{
    public function __construct(
        private readonly DocumentSequenceService $sequences,
        private readonly ApprovalEngine $approvals,
        private readonly StockReservationService $reservations,
        private readonly StockIssueService $issues,
    ) {}

    public function create(MaterialRequisitionData $data, User $actor): MaterialRequisition
    {
        $this->validateItems($data);

        return DB::transaction(function () use ($data, $actor): MaterialRequisition {
            $requisition = MaterialRequisition::create([
                ...$data->toArray(),
                'document_number' => $this->sequences->nextNumber(DocumentType::MaterialRequisition),
                'status' => RequisitionStatus::Draft,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncItems($requisition, $data);

            return $requisition->refresh()->load('items');
        });
    }

    public function update(MaterialRequisition $requisition, MaterialRequisitionData $data, User $actor): MaterialRequisition
    {
        if (! $requisition->canBeEdited()) {
            throw new DomainException('Only draft or returned requisitions can be edited.');
        }

        $this->validateItems($data);

        return DB::transaction(function () use ($requisition, $data, $actor): MaterialRequisition {
            $requisition->update([
                ...$data->toArray(),
                'updated_by' => $actor->id,
            ]);

            $requisition->items()->delete();
            $this->syncItems($requisition, $data);

            return $requisition->refresh()->load('items');
        });
    }

    /**
     * Approvers may reduce approved quantities while the request is pending.
     *
     * @param  array<int, string>  $quantities  requisition item id => approved quantity
     */
    public function updateApprovedQuantities(MaterialRequisition $requisition, array $quantities, User $actor): MaterialRequisition
    {
        if (! in_array($requisition->status, [
            RequisitionStatus::Draft,
            RequisitionStatus::Submitted,
            RequisitionStatus::Returned,
        ], true)) {
            throw new DomainException('Approved quantities can only be adjusted before the requisition is approved.');
        }

        return DB::transaction(function () use ($requisition, $quantities, $actor): MaterialRequisition {
            foreach ($requisition->items()->get() as $item) {
                if (! array_key_exists($item->id, $quantities)) {
                    continue;
                }

                $approved = Decimal::normalize((string) $quantities[$item->id], Decimal::QUANTITY_SCALE);

                if (Decimal::compare($approved, '0') < 0) {
                    throw new DomainException('Approved quantities cannot be negative.');
                }

                if (Decimal::compare($approved, $item->requested_quantity) > 0) {
                    throw new DomainException('Approved quantities cannot exceed the requested quantity.');
                }

                if (Decimal::compare($approved, $item->issued_quantity) < 0) {
                    throw new DomainException('Approved quantities cannot be below the already issued quantity.');
                }

                if (Decimal::compare($approved, $item->reserved_quantity) < 0) {
                    throw new DomainException('Approved quantities cannot be below the already reserved quantity.');
                }

                $item->forceFill([
                    'approved_quantity' => $approved,
                    'outstanding_quantity' => Decimal::subtract(
                        $approved,
                        $item->issued_quantity,
                        Decimal::QUANTITY_SCALE,
                    ),
                ])->save();
            }

            $requisition->forceFill(['updated_by' => $actor->id])->save();

            return $requisition->refresh()->load('items');
        });
    }

    public function submit(MaterialRequisition $requisition, User $actor): MaterialRequisition
    {
        if (! $requisition->canBeSubmitted()) {
            throw new DomainException('This requisition cannot be submitted.');
        }

        if (! $requisition->items()->exists()) {
            throw new DomainException('A material requisition must contain at least one item.');
        }

        return DB::transaction(function () use ($requisition, $actor): MaterialRequisition {
            foreach ($requisition->items()->get() as $item) {
                $item->forceFill(['approved_quantity' => $item->requested_quantity])->save();
            }

            $requisition->forceFill([
                'status' => RequisitionStatus::Submitted,
                'updated_by' => $actor->id,
            ])->save();

            $this->approvals->submit($requisition, $actor);

            return $requisition->refresh()->load('items');
        });
    }

    /**
     * Allocate approved quantities across available warehouse stock.
     *
     * Quantities that cannot be covered become open material backorders.
     */
    public function reserve(MaterialRequisition $requisition, User $actor): MaterialRequisition
    {
        return DB::transaction(function () use ($requisition, $actor): MaterialRequisition {
            $requisition = MaterialRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! $requisition->isApprovedForIssue()) {
                throw new DomainException('Only approved requisitions can reserve stock.');
            }

            $existingReservations = StockReservation::query()
                ->where('source_type', $requisition->getMorphClass())
                ->where('source_id', $requisition->id)
                ->open()
                ->with('items')
                ->lockForUpdate()
                ->get();

            if ($existingReservations->isNotEmpty()) {
                $this->createDraftIssuesFromReservations($requisition, $existingReservations, $actor);

                return $requisition->refresh()->load('items');
            }

            $destinations = $requisition->destinations()->get();

            if ($destinations->isNotEmpty()) {
                $requisition->loadMissing('items');
                $allocations = $destinations
                    ->groupBy('warehouse_id')
                    ->map(fn ($rows, $warehouseId): array => [
                        'warehouse_id' => (int) $warehouseId,
                        'items' => $rows->map(fn ($row): array => [
                            'material_requisition_item_id' => (int) $row->material_requisition_item_id,
                            'quantity' => (string) $row->allocated_quantity,
                        ])->values()->all(),
                    ])
                    ->values()
                    ->all();

                return $this->reserveFromSelections($requisition, $allocations, $actor);
            }

            if ($requisition->destination_warehouse_id === null) {
                throw new DomainException('An inventory officer must select the issuing store before approval/reservation.');
            }

            if (StockReservation::query()
                ->where('source_type', $requisition->getMorphClass())
                ->where('source_id', $requisition->id)
                ->open()
                ->exists()) {
                throw new DomainException('An open reservation already exists for this requisition.');
            }

            $items = $requisition->items()->get();
            $lines = [];
            $allocations = [];
            $backorders = [];

            foreach ($items as $item) {
                $remaining = Decimal::subtract(
                    $item->outstanding_quantity,
                    $item->reserved_quantity,
                    Decimal::QUANTITY_SCALE,
                );

                if (! Decimal::isPositive($remaining)) {
                    continue;
                }

                $balances = InventoryBalance::query()
                    ->where('warehouse_id', $requisition->destination_warehouse_id)
                    ->where('item_id', $item->item_id)
                    ->where('available_quantity', '>', 0)
                    ->whereHas('dimension', fn ($query) => $query
                        ->where('type', StockDimensionType::Warehouse->value)
                        ->where('is_active', true))
                    ->orderBy('batch_key')
                    ->orderBy('id')
                    ->get();

                foreach ($balances as $balance) {
                    if (! Decimal::isPositive($remaining)) {
                        break;
                    }

                    $available = Decimal::normalize($balance->available_quantity, Decimal::QUANTITY_SCALE);

                    if (! Decimal::isPositive($available)) {
                        continue;
                    }

                    $take = Decimal::compare($remaining, $available) <= 0 ? $remaining : $available;

                    $lines[] = new StockReservationLineData(
                        itemId: $item->item_id,
                        stockDimensionId: $balance->stock_dimension_id,
                        quantity: $take,
                        batchId: $balance->batch_id,
                        reference: 'requisition_item:'.$item->id,
                    );

                    $allocations[] = ['item' => $item, 'quantity' => $take];
                    $remaining = Decimal::subtract($remaining, $take, Decimal::QUANTITY_SCALE);
                }

                if (Decimal::isPositive($remaining)) {
                    $backorders[] = ['item' => $item, 'quantity' => $remaining];
                }
            }

            if ($lines !== []) {
                $this->reservations->reserve(new StockReservationData(
                    source: $requisition,
                    warehouseId: $requisition->destination_warehouse_id,
                    lines: $lines,
                    createdBy: $actor->id,
                ));

                foreach ($allocations as $allocation) {
                    /** @var MaterialRequisitionItem $item */
                    $item = $allocation['item'];
                    $item->forceFill([
                        'reserved_quantity' => Decimal::add(
                            $item->reserved_quantity,
                            $allocation['quantity'],
                            Decimal::QUANTITY_SCALE,
                        ),
                    ])->save();
                }
            }

            foreach ($backorders as $backorder) {
                /** @var MaterialRequisitionItem $item */
                $item = $backorder['item'];

                MaterialBackorder::query()->updateOrCreate(
                    [
                        'material_requisition_item_id' => $item->id,
                        'warehouse_id' => $requisition->destination_warehouse_id,
                        'status' => MaterialBackorderStatus::Open,
                    ],
                    ['outstanding_quantity' => $backorder['quantity']],
                );
            }

            if ($lines !== []) {
                $requisition->forceFill(['status' => RequisitionStatus::Reserved])->save();
            }

            return $requisition->refresh()->load('items');
        });
    }

    public function cancel(MaterialRequisition $requisition, User $actor, string $reason): MaterialRequisition
    {
        if (! $requisition->canBeCancelled()) {
            throw new DomainException('This requisition cannot be cancelled.');
        }

        if (blank($reason)) {
            throw new DomainException('A cancellation reason is required.');
        }

        return DB::transaction(function () use ($requisition, $actor, $reason): MaterialRequisition {
            $this->cancelPendingApproval($requisition, $actor, $reason);

            foreach ($requisition->issues()->where('status', IssueStatus::Draft->value)->get() as $draftIssue) {
                $this->issues->cancel($draftIssue, $actor, 'Requisition cancelled: '.$reason);
            }

            $this->releaseReservation($requisition, $actor, 'Requisition cancelled: '.$reason);

            MaterialBackorder::query()
                ->whereIn('material_requisition_item_id', $requisition->items()->select('id'))
                ->where('status', MaterialBackorderStatus::Open->value)
                ->update(['status' => MaterialBackorderStatus::Cancelled->value]);

            $requisition->forceFill([
                'status' => RequisitionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'updated_by' => $actor->id,
            ])->save();

            return $requisition->refresh()->load('items');
        });
    }

    /**
     * Assign multiple destination warehouses with per-item quantities, reserve stock
     * at each destination, and auto-create a draft stock issue per selected warehouse.
     *
     * @param  list<array{
     *     warehouse_id: int,
     *     items: list<array{material_requisition_item_id: int, quantity: string}>
     * }>  $allocations
     */
    public function assignDestinations(MaterialRequisition $requisition, array $allocations, User $actor): MaterialRequisition
    {
        if (! $actor->isSuperAdmin() && ! $actor->can(Permissions::REQUISITION_REQUESTS_ASSIGN_WAREHOUSE)) {
            throw new AuthorizationException('Only an inventory officer may select the destination warehouses.');
        }

        return DB::transaction(function () use ($requisition, $allocations, $actor): MaterialRequisition {
            $requisition = MaterialRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            $canSelectBeforeApproval = in_array($requisition->status, [
                RequisitionStatus::Submitted,
                RequisitionStatus::Returned,
            ], true);

            if (! $canSelectBeforeApproval && ! $requisition->isApprovedForIssue()) {
                throw new DomainException('Destination warehouses can only be selected for submitted or approved requisitions.');
            }

            if ($requisition->isApprovedForIssue() && ! $requisition->canAssignDestinationWarehouse()) {
                throw new DomainException('No unreserved quantities remain for destination assignment.');
            }

            $requisitionItems = $requisition->items()
                ->with('item')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $remainingNeeded = [];

            foreach ($requisitionItems as $reqItem) {
                $remaining = $reqItem->unreservedQuantity();

                if (! Decimal::isPositive($remaining)) {
                    $remaining = Decimal::isPositive((string) $reqItem->outstanding_quantity)
                        ? (string) $reqItem->outstanding_quantity
                        : (Decimal::isPositive((string) $reqItem->approved_quantity)
                            ? (string) $reqItem->approved_quantity
                            : (string) $reqItem->requested_quantity);
                }

                $remainingNeeded[$reqItem->id] = Decimal::normalize((string) $remaining, Decimal::QUANTITY_SCALE);
            }

            if ($allocations === []) {
                throw new DomainException('Select at least one destination warehouse with quantities to provide.');
            }

            $normalized = [];
            $seenWarehouses = [];
            $itemTotals = [];

            foreach ($allocations as $allocation) {
                $warehouseId = (int) ($allocation['warehouse_id'] ?? 0);

                if ($warehouseId <= 0) {
                    continue;
                }

                if (isset($seenWarehouses[$warehouseId])) {
                    throw new DomainException('Duplicate destination warehouses are not allowed in one selection.');
                }

                $seenWarehouses[$warehouseId] = true;

                $warehouse = Warehouse::query()
                    ->where('is_active', true)
                    ->find($warehouseId);

                if ($warehouse === null) {
                    throw new DomainException('Select an active destination warehouse.');
                }

                if (! $actor->hasGlobalAccess() && ! $actor->hasWarehouseAccess($warehouse, WarehouseAccessLevel::Operate)) {
                    throw new AuthorizationException('You do not have operate access to the selected warehouse.');
                }

                if (StockReservation::query()
                    ->where('source_type', $requisition->getMorphClass())
                    ->where('source_id', $requisition->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->open()
                    ->exists()) {
                    throw new DomainException(sprintf(
                        'Stock has already been reserved from %s for this requisition.',
                        $warehouse->name,
                    ));
                }

                $positiveLines = [];

                foreach ((array) ($allocation['items'] ?? []) as $line) {
                    $reqItemId = (int) ($line['material_requisition_item_id'] ?? 0);
                    $qtyRaw = trim((string) ($line['quantity'] ?? '0'));

                    if ($qtyRaw === '') {
                        $qtyRaw = '0';
                    }

                    $qty = Decimal::normalize($qtyRaw, Decimal::QUANTITY_SCALE);

                    if (Decimal::isNegative($qty)) {
                        throw new DomainException('Provided quantities cannot be negative.');
                    }

                    if (! Decimal::isPositive($qty)) {
                        continue;
                    }

                    /** @var MaterialRequisitionItem|null $reqItem */
                    $reqItem = $requisitionItems->get($reqItemId);

                    if ($reqItem === null) {
                        throw new DomainException('An allocation references an unknown requisition item.');
                    }

                    $itemTotals[$reqItemId] = Decimal::add(
                        $itemTotals[$reqItemId] ?? '0',
                        $qty,
                        Decimal::QUANTITY_SCALE,
                    );

                    $positiveLines[] = [
                        'requisition_item' => $reqItem,
                        'quantity' => $qty,
                    ];
                }

                if ($positiveLines !== []) {
                    $normalized[] = [
                        'warehouse' => $warehouse,
                        'lines' => $positiveLines,
                    ];
                }
            }

            if ($normalized === []) {
                throw new DomainException('Enter a quantity greater than zero for at least one destination warehouse.');
            }

            foreach ($itemTotals as $reqItemId => $totalAllocated) {
                $maxAllowed = $remainingNeeded[$reqItemId] ?? '0';

                if (Decimal::compare($totalAllocated, $maxAllowed) > 0) {
                    /** @var MaterialRequisitionItem $reqItem */
                    $reqItem = $requisitionItems->get($reqItemId);

                    throw new DomainException(sprintf(
                        'Allocated quantity (%s) for %s exceeds the remaining unreserved quantity (%s).',
                        $totalAllocated,
                        $reqItem->item?->name ?? 'item',
                        $maxAllowed,
                    ));
                }
            }

            $now = now();
            $requisition->destinations()->delete();

            foreach ($normalized as $entry) {
                /** @var Warehouse $warehouse */
                $warehouse = $entry['warehouse'];

                foreach ($entry['lines'] as $line) {
                    /** @var MaterialRequisitionItem $reqItem */
                    $reqItem = $line['requisition_item'];
                    $qtyNeeded = $line['quantity'];

                    MaterialRequisitionDestination::query()->create([
                        'material_requisition_id' => $requisition->id,
                        'warehouse_id' => $warehouse->id,
                        'material_requisition_item_id' => $reqItem->id,
                        'allocated_quantity' => $qtyNeeded,
                        'assigned_by' => $actor->id,
                        'assigned_at' => $now,
                    ]);
                }
            }

            $assignedWarehouseIds = $requisition->destinations()
                ->reorder()
                ->distinct()
                ->pluck('warehouse_id')
                ->all();

            $requisition->forceFill([
                'destination_warehouse_id' => count($assignedWarehouseIds) === 1
                    ? (int) $assignedWarehouseIds[0]
                    : null,
                'updated_by' => $actor->id,
            ])->save();

            $requisition->loadMissing('items');
            $allocations = $requisition->destinations()
                ->get()
                ->groupBy('warehouse_id')
                ->map(fn ($rows, $warehouseId): array => [
                    'warehouse_id' => (int) $warehouseId,
                    'items' => $rows->map(fn ($row): array => [
                        'material_requisition_item_id' => (int) $row->material_requisition_item_id,
                        'quantity' => (string) $row->allocated_quantity,
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            return $this->reserveFromSelections(
                $requisition,
                $allocations,
                $actor,
                ! $requisition->isApprovedForIssue(),
            );
        });
    }

    /**
     * Create draft stock issues from reservations made at issuing-store selection time.
     */
    private function createDraftIssuesFromReservations(
        MaterialRequisition $requisition,
        Collection $reservations,
        User $actor,
    ): void {
        $requisitionItems = $requisition->items()->get()->keyBy('item_id');
        $now = now();

        foreach ($reservations as $reservation) {
            $issueLines = [];

            foreach ($reservation->items as $resItem) {
                /** @var MaterialRequisitionItem|null $reqItem */
                $reqItem = $requisitionItems->get($resItem->item_id);

                if ($reqItem === null) {
                    continue;
                }

                $issueLines[] = new StockIssueItemData(
                    materialRequisitionItemId: $reqItem->id,
                    reservationItemId: $resItem->id,
                    quantity: (string) $resItem->quantity,
                );
            }

            if ($issueLines === []) {
                continue;
            }

            $existingDraft = $requisition->issues()
                ->where('warehouse_id', $reservation->warehouse_id)
                ->where('status', IssueStatus::Draft->value)
                ->exists();

            if ($existingDraft) {
                continue;
            }

            $this->issues->create(new StockIssueData(
                materialRequisitionId: $requisition->id,
                warehouseId: $reservation->warehouse_id,
                issuedTo: $requisition->requested_by,
                issuedBy: $actor->id,
                items: $issueLines,
                issueDate: $now->toDateString(),
            ), $actor);
        }
    }

    /**
     * @param  list<array{warehouse_id:int, items:list<array{material_requisition_item_id:int, quantity:string}>}>  $allocations
     */
    private function reserveFromSelections(
        MaterialRequisition $requisition,
        array $allocations,
        User $actor,
        bool $preApproval = false,
    ): MaterialRequisition {
        $requisition = MaterialRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

        if ($preApproval) {
            if (! in_array($requisition->status, [
                RequisitionStatus::Submitted,
                RequisitionStatus::Returned,
            ], true)) {
                throw new DomainException('Stock can only be reserved at store selection for submitted or returned requisitions.');
            }
        } elseif (! $requisition->isApprovedForIssue()) {
            throw new DomainException('Only approved requisitions can reserve stock.');
        }

        if (StockReservation::query()
            ->where('source_type', $requisition->getMorphClass())
            ->where('source_id', $requisition->id)
            ->open()
            ->exists()) {
            throw new DomainException('An open reservation already exists for this requisition.');
        }

        $requisitionItems = $requisition->items()->with('item')->lockForUpdate()->get()->keyBy('id');
        $now = now();

        foreach ($allocations as $allocation) {
            $warehouseId = (int) ($allocation['warehouse_id'] ?? 0);
            $warehouse = Warehouse::query()->where('is_active', true)->find($warehouseId);

            if ($warehouse === null) {
                throw new DomainException('Select an active destination warehouse.');
            }

            $reservationLines = [];
            $requisitionItemByItemId = [];

            foreach ((array) ($allocation['items'] ?? []) as $line) {
                $reqItemId = (int) ($line['material_requisition_item_id'] ?? 0);
                $qty = Decimal::normalize((string) ($line['quantity'] ?? '0'), Decimal::QUANTITY_SCALE);
                if (! Decimal::isPositive($qty)) {
                    continue;
                }

                /** @var MaterialRequisitionItem|null $reqItem */
                $reqItem = $requisitionItems->get($reqItemId);
                if ($reqItem === null) {
                    throw new DomainException('An allocation references an unknown requisition item.');
                }

                $requisitionItemByItemId[$reqItem->item_id] = $reqItem;
                $balances = InventoryBalance::query()
                    ->where('warehouse_id', $warehouse->id)
                    ->where('item_id', $reqItem->item_id)
                    ->where('available_quantity', '>', 0)
                    ->whereHas('dimension', fn ($query) => $query
                        ->where('type', StockDimensionType::Warehouse->value)
                        ->where('is_active', true))
                    ->orderBy('batch_key')
                    ->orderBy('id')
                    ->get();

                $remaining = $qty;
                foreach ($balances as $balance) {
                    if (! Decimal::isPositive($remaining)) {
                        break;
                    }

                    $available = Decimal::normalize($balance->available_quantity, Decimal::QUANTITY_SCALE);
                    if (! Decimal::isPositive($available)) {
                        continue;
                    }

                    $take = Decimal::compare($remaining, $available) <= 0 ? $remaining : $available;
                    $reservationLines[] = new StockReservationLineData(
                        itemId: $reqItem->item_id,
                        stockDimensionId: $balance->stock_dimension_id,
                        quantity: $take,
                        batchId: $balance->batch_id,
                        reference: 'requisition_item:'.$reqItem->id,
                    );
                    $remaining = Decimal::subtract($remaining, $take, Decimal::QUANTITY_SCALE);
                }

                if (Decimal::isPositive($remaining)) {
                    throw new DomainException(sprintf(
                        'Insufficient available stock at %s for %s (requested %s).',
                        $warehouse->name,
                        $reqItem->item?->name ?? 'item',
                        $qty,
                    ));
                }

                $reqItem->forceFill([
                    'reserved_quantity' => Decimal::add($reqItem->reserved_quantity, $qty, Decimal::QUANTITY_SCALE),
                ])->save();
            }

            if ($reservationLines === []) {
                continue;
            }

            $reservation = $this->reservations->reserve(new StockReservationData(
                source: $requisition,
                warehouseId: $warehouse->id,
                lines: $reservationLines,
                createdBy: $actor->id,
            ));

            $issueLines = [];
            foreach ($reservation->items as $resItem) {
                /** @var MaterialRequisitionItem $reqItem */
                $reqItem = $requisitionItemByItemId[$resItem->item_id];
                $issueLines[] = new StockIssueItemData(
                    materialRequisitionItemId: $reqItem->id,
                    reservationItemId: $resItem->id,
                    quantity: (string) $resItem->quantity,
                );
            }

            if (! $preApproval) {
                $this->issues->create(new StockIssueData(
                    materialRequisitionId: $requisition->id,
                    warehouseId: $warehouse->id,
                    issuedTo: $requisition->requested_by,
                    issuedBy: $actor->id,
                    items: $issueLines,
                    issueDate: $now->toDateString(),
                ), $actor);
            }
        }

        $attributes = ['updated_by' => $actor->id];

        if (! $preApproval) {
            $attributes['status'] = RequisitionStatus::Reserved;
        }

        $requisition->forceFill($attributes)->save();

        return $requisition->refresh()->load([
            'items',
            'destinationWarehouse',
            'destinations.warehouse',
            'destinations.requisitionItem.item',
            'issues',
        ]);
    }

    /**
     * Single-warehouse convenience wrapper: allocates up to available/remaining quantities
     * at the chosen warehouse and auto-creates a draft stock issue.
     */
    public function assignDestinationWarehouse(MaterialRequisition $requisition, int $warehouseId, User $actor): MaterialRequisition
    {
        $requisition->loadMissing('items');
        $availableByWarehouse = collect($this->availableDestinationsFor($requisition, $actor))
            ->keyBy('warehouse_id');

        $warehouseOption = $availableByWarehouse->get($warehouseId);
        $items = [];

        foreach ($requisition->items as $reqItem) {
            $unreserved = $reqItem->unreservedQuantity();

            if (! Decimal::isPositive($unreserved)) {
                $unreserved = Decimal::isPositive((string) $reqItem->outstanding_quantity)
                    ? (string) $reqItem->outstanding_quantity
                    : (Decimal::isPositive((string) $reqItem->approved_quantity)
                        ? (string) $reqItem->approved_quantity
                        : (string) $reqItem->requested_quantity);
            }

            $unreserved = Decimal::normalize((string) $unreserved, Decimal::QUANTITY_SCALE);

            if (! Decimal::isPositive($unreserved)) {
                continue;
            }

            $available = '0';

            if ($warehouseOption !== null) {
                $matched = collect($warehouseOption['items'])->firstWhere('material_requisition_item_id', $reqItem->id);
                $available = (string) ($matched['available_quantity'] ?? '0');
            }

            $provide = Decimal::compare($available, $unreserved) <= 0 ? $available : $unreserved;

            if (Decimal::isPositive($provide)) {
                $items[] = [
                    'material_requisition_item_id' => $reqItem->id,
                    'quantity' => $provide,
                ];
            }
        }

        return $this->assignDestinations($requisition, [[
            'warehouse_id' => $warehouseId,
            'items' => $items,
        ]], $actor);
    }

    /**
     * List accessible active warehouses with live available stock for each requested item.
     *
     * @return list<array{
     *     warehouse_id: int,
     *     code: string,
     *     name: string,
     *     fulfillment_status: string,
     *     already_assigned: bool,
     *     matched_items_count: int,
     *     fulfilled_items_count: int,
     *     total_items_count: int,
     *     items: list<array{
     *         material_requisition_item_id: int,
     *         item_id: int,
     *         item_code: string,
     *         item_name: string,
     *         unit: string,
     *         required_quantity: string,
     *         available_quantity: string,
     *         is_sufficient: bool
     *     }>
     * }>
     */
    public function availableDestinationsFor(MaterialRequisition $requisition, User $user): array
    {
        if (! $user->isSuperAdmin() && ! $user->can(Permissions::REQUISITION_REQUESTS_ASSIGN_WAREHOUSE)) {
            return [];
        }

        $requisition->loadMissing(['items.item', 'items.unitOfMeasure']);

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (Warehouse $warehouse): bool => $user->hasGlobalAccess()
                || $user->hasWarehouseAccess($warehouse, WarehouseAccessLevel::Operate))
            ->values();

        if ($warehouses->isEmpty()) {
            return [];
        }

        $itemIds = $requisition->items->pluck('item_id')->unique()->values()->all();
        $warehouseIds = $warehouses->pluck('id')->all();

        $assignedWarehouseIds = StockReservation::query()
            ->where('source_type', $requisition->getMorphClass())
            ->where('source_id', $requisition->id)
            ->open()
            ->pluck('warehouse_id')
            ->all();

        $balances = $itemIds === []
            ? collect()
            : InventoryBalance::query()
                ->selectRaw('warehouse_id, item_id, SUM(available_quantity) as available_total')
                ->whereIn('warehouse_id', $warehouseIds)
                ->whereIn('item_id', $itemIds)
                ->where('available_quantity', '>', 0)
                ->whereHas('dimension', fn ($query) => $query
                    ->where('type', StockDimensionType::Warehouse->value)
                    ->where('is_active', true))
                ->groupBy('warehouse_id', 'item_id')
                ->get()
                ->groupBy('warehouse_id');

        $totalItems = $requisition->items->count();
        $options = [];

        foreach ($warehouses as $warehouse) {
            $warehouseBalances = $balances->get($warehouse->id);
            $matchedItems = 0;
            $fulfilledItems = 0;
            $lineAvailability = [];

            foreach ($requisition->items as $line) {
                $unreserved = $line->unreservedQuantity();
                $required = Decimal::isPositive($unreserved)
                    ? $unreserved
                    : (Decimal::isPositive((string) $line->outstanding_quantity)
                        ? (string) $line->outstanding_quantity
                        : (string) $line->requested_quantity);

                $required = Decimal::normalize($required, Decimal::QUANTITY_SCALE);
                $availableRaw = $warehouseBalances?->firstWhere('item_id', $line->item_id)?->available_total ?? '0';
                $available = Decimal::normalize((string) $availableRaw, Decimal::QUANTITY_SCALE);
                $isSufficient = Decimal::compare($available, $required) >= 0;

                if (Decimal::isPositive($available)) {
                    $matchedItems++;
                }

                if ($isSufficient) {
                    $fulfilledItems++;
                }

                $lineAvailability[] = [
                    'material_requisition_item_id' => $line->id,
                    'item_id' => $line->item_id,
                    'item_code' => (string) ($line->item?->code ?? '—'),
                    'item_name' => (string) ($line->item?->name ?? 'Unknown item'),
                    'unit' => (string) ($line->unitOfMeasure?->code ?? ''),
                    'required_quantity' => $required,
                    'available_quantity' => $available,
                    'is_sufficient' => $isSufficient,
                ];
            }

            $fulfillmentStatus = $totalItems > 0 && $fulfilledItems === $totalItems
                ? 'full'
                : ($matchedItems > 0 ? 'partial' : 'none');

            $options[] = [
                'warehouse_id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'fulfillment_status' => $fulfillmentStatus,
                'already_assigned' => in_array($warehouse->id, $assignedWarehouseIds, true),
                'matched_items_count' => $matchedItems,
                'fulfilled_items_count' => $fulfilledItems,
                'total_items_count' => $totalItems,
                'items' => $lineAvailability,
            ];
        }

        $rank = ['full' => 0, 'partial' => 1, 'none' => 2];

        usort($options, function (array $left, array $right) use ($rank): int {
            return [$left['already_assigned'] ? 1 : 0, $rank[$left['fulfillment_status']], -$left['fulfilled_items_count'], -$left['matched_items_count'], $left['name']]
                <=> [$right['already_assigned'] ? 1 : 0, $rank[$right['fulfillment_status']], -$right['fulfilled_items_count'], -$right['matched_items_count'], $right['name']];
        });

        return $options;
    }

    public function delete(MaterialRequisition $requisition): void
    {
        if (! $requisition->canBeEdited()) {
            throw new DomainException('Only draft or returned requisitions can be deleted.');
        }

        $requisition->delete();
    }

    /**
     * Release any open reservations and reset reserved projections.
     */
    public function releaseReservation(MaterialRequisition $requisition, User $actor, string $reason): void
    {
        $reservations = StockReservation::query()
            ->where('source_type', $requisition->getMorphClass())
            ->where('source_id', $requisition->id)
            ->open()
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $reservation) {
            $this->reservations->release($reservation, $reason, [], $actor);
        }

        $requisition->items()->update(['reserved_quantity' => '0']);
    }

    private function syncItems(MaterialRequisition $requisition, MaterialRequisitionData $data): void
    {
        foreach ($data->items as $index => $item) {
            MaterialRequisitionItem::create([
                'material_requisition_id' => $requisition->id,
                ...$item->toArray(),
                'approved_quantity' => '0',
                'reserved_quantity' => '0',
                'issued_quantity' => '0',
                'outstanding_quantity' => '0',
                'sort_order' => $index,
            ]);
        }
    }

    private function validateItems(MaterialRequisitionData $data): void
    {
        if ($data->items === []) {
            throw new DomainException('A material requisition must contain at least one item.');
        }

        if (blank(trim($data->purpose))) {
            throw new DomainException('A requisition purpose is required.');
        }

        $seen = [];

        foreach ($data->items as $item) {
            if (Decimal::compare($item->requestedQuantity, '0') <= 0) {
                throw new DomainException('Requested quantities must be greater than zero.');
            }

            if (isset($seen[$item->itemId])) {
                throw new DomainException('Duplicate item lines are not allowed. Combine quantities instead.');
            }

            $seen[$item->itemId] = true;
        }
    }

    private function cancelPendingApproval(MaterialRequisition $requisition, User $actor, string $reason): void
    {
        $request = ApprovalRequest::query()
            ->where('document_type', $requisition->approvalDocumentType())
            ->where('document_id', $requisition->id)
            ->where('status', 'pending')
            ->first();

        if ($request !== null) {
            $this->approvals->cancel($request, $actor, $reason);
        }
    }
}
