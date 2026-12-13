<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Distribution\Models\StockTransfer;
use App\Domain\Distribution\Models\StockTransferDiscrepancy;
use App\Domain\Distribution\Models\StockTransferDispatch;
use App\Domain\Distribution\Models\StockTransferDispatchItem;
use App\Domain\Distribution\Services\StockTransferService;
use App\Domain\Inventory\Models\InventoryBalance;
use App\DTOs\Distribution\StockTransferData;
use App\DTOs\Distribution\StockTransferDispatchData;
use App\DTOs\Distribution\StockTransferReceiptData;
use App\Enums\StockDimensionType;
use App\Enums\TransferDiscrepancyResolution;
use App\Enums\TransferStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesDistribution;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockTransferController extends Controller
{
    use SerializesDistribution;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', StockTransfer::class);

        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_map(fn (TransferStatus $status): string => $status->value, TransferStatus::cases())),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $transfers = StockTransfer::query()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'requester'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $transfers->getCollection()
                ->filter(fn (StockTransfer $transfer): bool => $user->can('view', $transfer))
                ->map(fn (StockTransfer $transfer): array => $this->summary($transfer, $user))
                ->values(),
            'meta' => [
                'current_page' => $transfers->currentPage(),
                'last_page' => $transfers->lastPage(),
                'per_page' => $transfers->perPage(),
                'total' => $transfers->total(),
            ],
            'can_create' => $user->can('create', StockTransfer::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('create', StockTransfer::class);

        return response()->json($this->distributionOptions($request->user()));
    }

    public function show(Request $request, StockTransfer $transfer): JsonResponse
    {
        Gate::authorize('view', $transfer);

        return response()->json($this->detail($transfer, $request->user()));
    }

    public function store(Request $request, StockTransferService $service): JsonResponse
    {
        Gate::authorize('create', StockTransfer::class);

        $data = StockTransferData::fromArray([
            ...$this->validated($request),
            'requested_by' => $request->user()->id,
        ]);

        $transfer = $this->runDomainAction(
            fn () => $service->create($data, $request->user()),
            'transfer',
        );

        return response()->json(
            $this->detail($transfer->refresh(), $request->user()),
            201,
        );
    }

    public function update(Request $request, StockTransfer $transfer, StockTransferService $service): JsonResponse
    {
        Gate::authorize('update', $transfer);

        $data = StockTransferData::fromArray([
            ...$this->validated($request),
            'requested_by' => $transfer->requested_by,
        ]);

        $this->runDomainAction(
            fn () => $service->update($transfer, $data, $request->user()),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    public function submit(Request $request, StockTransfer $transfer, StockTransferService $service): JsonResponse
    {
        Gate::authorize('submit', $transfer);

        $this->runDomainAction(
            fn () => $service->submit($transfer, $request->user()),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    public function cancel(Request $request, StockTransfer $transfer, StockTransferService $service): JsonResponse
    {
        Gate::authorize('cancel', $transfer);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->runDomainAction(
            fn () => $service->cancel($transfer, $request->user(), $validated['reason']),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    public function dispatch(Request $request, StockTransfer $transfer, StockTransferService $service): JsonResponse
    {
        Gate::authorize('dispatch', $transfer);

        $validated = $request->validate([
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'driver_name' => ['nullable', 'string', 'max:150'],
            'dispatched_at' => ['nullable', 'date'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*' => ['required', 'array:stock_transfer_item_id,quantity,batch_id'],
            'lines.*.stock_transfer_item_id' => ['required', 'integer', 'exists:stock_transfer_items,id'],
            'lines.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
            'lines.*.batch_id' => ['nullable', 'integer', 'exists:item_batches,id'],
        ]);

        $data = StockTransferDispatchData::fromArray([
            'stock_transfer_id' => $transfer->id,
            'dispatched_by' => $request->user()->id,
            'dispatched_at' => $validated['dispatched_at'] ?? null,
            'vehicle_number' => $validated['vehicle_number'] ?? null,
            'driver_name' => $validated['driver_name'] ?? null,
            'lines' => $validated['lines'],
        ]);

        $this->runDomainAction(
            fn () => $service->dispatch($data, $request->user()),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    public function receive(Request $request, StockTransfer $transfer, StockTransferService $service): JsonResponse
    {
        Gate::authorize('receive', $transfer);

        $validated = $request->validate([
            'dispatch_id' => ['required', 'integer', 'exists:stock_transfer_dispatches,id'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*' => ['required', 'array:dispatch_item_id,received_quantity,damaged_quantity,missing_quantity'],
            'lines.*.dispatch_item_id' => ['required', 'integer', 'exists:stock_transfer_dispatch_items,id'],
            'lines.*.received_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.damaged_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.missing_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
        ]);

        $dispatch = StockTransferDispatch::query()
            ->where('stock_transfer_id', $transfer->id)
            ->findOrFail($validated['dispatch_id']);

        $data = StockTransferReceiptData::fromArray([
            'dispatch_id' => $dispatch->id,
            'received_by' => $request->user()->id,
            'received_at' => $validated['received_at'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'lines' => array_map(fn (array $line): array => [
                'dispatch_item_id' => $line['dispatch_item_id'],
                'received_quantity' => (string) ($line['received_quantity'] ?? '0'),
                'damaged_quantity' => (string) ($line['damaged_quantity'] ?? '0'),
                'missing_quantity' => (string) ($line['missing_quantity'] ?? '0'),
            ], $validated['lines']),
        ]);

        $this->runDomainAction(
            fn () => $service->receive($data, $request->user()),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    public function resolveDiscrepancy(
        Request $request,
        StockTransfer $transfer,
        StockTransferDiscrepancy $discrepancy,
        StockTransferService $service,
    ): JsonResponse {
        Gate::authorize('resolveDiscrepancy', $transfer);

        abort_unless((int) $discrepancy->stock_transfer_id === (int) $transfer->id, 404);

        $validated = $request->validate([
            'resolution' => [
                'required',
                'string',
                Rule::in([
                    TransferDiscrepancyResolution::WriteOff->value,
                    TransferDiscrepancyResolution::ReturnToSource->value,
                    TransferDiscrepancyResolution::Claim->value,
                    TransferDiscrepancyResolution::Replacement->value,
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->runDomainAction(
            fn () => $service->resolveDiscrepancy(
                $discrepancy,
                TransferDiscrepancyResolution::from($validated['resolution']),
                $request->user(),
                $validated['notes'] ?? null,
            ),
            'transfer',
        );

        return response()->json($this->detail($transfer->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'source_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'destination_warehouse_id' => [
                'required',
                'integer',
                'exists:warehouses,id',
                'different:source_warehouse_id',
            ],
            'reason' => ['required', 'string', 'max:2000'],
            'required_by' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:item_id,unit_of_measure_id,requested_quantity'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.unit_of_measure_id' => ['required', 'integer', 'exists:units_of_measure,id'],
            'items.*.requested_quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(StockTransfer $transfer, User $user): array
    {
        return [
            'id' => $transfer->id,
            'document_number' => $transfer->document_number,
            'status' => $transfer->status->value,
            'source_warehouse' => $this->warehouseData($transfer->sourceWarehouse),
            'destination_warehouse' => $this->warehouseData($transfer->destinationWarehouse),
            'requester' => $this->userData($transfer->requester),
            'reason' => $transfer->reason,
            'required_by' => $transfer->required_by?->toDateString(),
            'item_count' => $transfer->items_count ?? $transfer->items()->count(),
            'created_at' => $transfer->created_at?->toIso8601String(),
            'can_update' => $user->can('update', $transfer),
            'can_submit' => $user->can('submit', $transfer),
            'can_dispatch' => $user->can('dispatch', $transfer),
            'can_receive' => $user->can('receive', $transfer),
            'can_resolve_discrepancy' => $user->can('resolveDiscrepancy', $transfer),
            'can_cancel' => $user->can('cancel', $transfer),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(StockTransfer $transfer, User $user): array
    {
        $transfer->load([
            'sourceWarehouse',
            'destinationWarehouse',
            'requester',
            'approvedBy',
            'items.item.baseUnit',
            'items.unitOfMeasure',
            'dispatches.items.item',
            'dispatches.items.transferItem.unitOfMeasure',
            'dispatches.dispatchedBy',
            'receipts.receivedBy',
            'discrepancies.dispatchItem.item',
            'discrepancies.resolvedBy',
        ]);
        $transfer->loadCount('items');

        $canDispatch = $user->can('dispatch', $transfer);
        $canReceive = $user->can('receive', $transfer);

        return [
            ...$this->summary($transfer, $user),
            'approved_by' => $this->userData($transfer->approvedBy),
            'approved_at' => $transfer->approved_at?->toIso8601String(),
            'completed_at' => $transfer->completed_at?->toIso8601String(),
            'cancelled_at' => $transfer->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $transfer->cancellation_reason,
            'items' => $transfer->items->map(function ($item): array {
                $remaining = Decimal::subtract(
                    $item->approved_quantity,
                    $item->dispatched_quantity,
                    Decimal::QUANTITY_SCALE,
                );

                return [
                    'id' => $item->id,
                    'item_id' => $item->item_id,
                    'item_name' => $item->item?->name,
                    'item_code' => $item->item?->code,
                    'unit' => $item->unitOfMeasure?->code,
                    'tracking_type' => $item->item?->tracking_type?->value,
                    'requires_batch' => (bool) ($item->item?->tracking_type?->requiresBatch() ?? false),
                    'requested_quantity' => (string) $item->requested_quantity,
                    'approved_quantity' => (string) $item->approved_quantity,
                    'dispatched_quantity' => (string) $item->dispatched_quantity,
                    'received_quantity' => (string) $item->received_quantity,
                    'variance_quantity' => (string) $item->variance_quantity,
                    'remaining_to_dispatch' => Decimal::isPositive($remaining) ? $remaining : '0',
                ];
            })->values(),
            'dispatch_lines' => $canDispatch
                ? $this->dispatchLines($transfer)
                : [],
            'dispatches' => $transfer->dispatches->map(fn (StockTransferDispatch $dispatch): array => [
                'id' => $dispatch->id,
                'document_number' => $dispatch->document_number,
                'status' => $dispatch->status,
                'dispatched_at' => $dispatch->dispatched_at?->toIso8601String(),
                'vehicle_number' => $dispatch->vehicle_number,
                'driver_name' => $dispatch->driver_name,
                'dispatched_by' => $this->userData($dispatch->dispatchedBy),
                'items' => $dispatch->items->map(fn (StockTransferDispatchItem $item): array => [
                    'id' => $item->id,
                    'item_name' => $item->item?->name,
                    'item_code' => $item->item?->code,
                    'unit' => $item->transferItem?->unitOfMeasure?->code,
                    'quantity' => (string) $item->quantity,
                    'received_quantity' => (string) $item->received_quantity,
                    'remaining' => $this->remainingOnDispatch($item),
                ])->values(),
            ])->values(),
            'receipts' => $transfer->receipts->map(fn ($receipt): array => [
                'id' => $receipt->id,
                'document_number' => $receipt->document_number,
                'received_at' => $receipt->received_at?->toIso8601String(),
                'received_by' => $this->userData($receipt->receivedBy),
                'notes' => $receipt->notes,
            ])->values(),
            'discrepancies' => $transfer->discrepancies->map(fn (StockTransferDiscrepancy $discrepancy): array => [
                'id' => $discrepancy->id,
                'variance_type' => $discrepancy->variance_type->value,
                'quantity' => (string) $discrepancy->quantity,
                'resolution' => $discrepancy->resolution->value,
                'notes' => $discrepancy->notes,
                'item_name' => $discrepancy->dispatchItem?->item?->name,
                'resolved_by' => $this->userData($discrepancy->resolvedBy),
                'resolved_at' => $discrepancy->resolved_at?->toIso8601String(),
            ])->values(),
            'receive_dispatches' => $canReceive
                ? $this->receiveDispatches($transfer)
                : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dispatchLines(StockTransfer $transfer): array
    {
        $lines = [];

        foreach ($transfer->items as $item) {
            $remaining = Decimal::subtract(
                $item->approved_quantity,
                $item->dispatched_quantity,
                Decimal::QUANTITY_SCALE,
            );

            if (! Decimal::isPositive($remaining)) {
                continue;
            }

            $lines[] = [
                'stock_transfer_item_id' => $item->id,
                'item_name' => $item->item?->name,
                'item_code' => $item->item?->code,
                'unit' => $item->unitOfMeasure?->code,
                'remaining' => $remaining,
                'requires_batch' => (bool) ($item->item?->tracking_type?->requiresBatch() ?? false),
                'batches' => $this->batchOptions($transfer->source_warehouse_id, $item->item_id),
            ];
        }

        return $lines;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function receiveDispatches(StockTransfer $transfer): array
    {
        $dispatches = [];

        foreach ($transfer->dispatches as $dispatch) {
            if ($dispatch->status !== 'posted') {
                continue;
            }

            $lines = [];

            foreach ($dispatch->items as $item) {
                $remaining = $this->remainingOnDispatch($item);

                if (! Decimal::isPositive($remaining)) {
                    continue;
                }

                $lines[] = [
                    'dispatch_item_id' => $item->id,
                    'item_name' => $item->item?->name,
                    'item_code' => $item->item?->code,
                    'unit' => $item->transferItem?->unitOfMeasure?->code,
                    'remaining' => $remaining,
                ];
            }

            if ($lines === []) {
                continue;
            }

            $dispatches[] = [
                'id' => $dispatch->id,
                'document_number' => $dispatch->document_number,
                'dispatched_at' => $dispatch->dispatched_at?->toIso8601String(),
                'vehicle_number' => $dispatch->vehicle_number,
                'driver_name' => $dispatch->driver_name,
                'lines' => $lines,
            ];
        }

        return $dispatches;
    }

    private function remainingOnDispatch(StockTransferDispatchItem $item): string
    {
        $remaining = Decimal::subtract(
            $item->quantity,
            $item->received_quantity,
            Decimal::QUANTITY_SCALE,
        );

        return Decimal::isPositive($remaining) ? $remaining : '0';
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function batchOptions(int $warehouseId, int $itemId): array
    {
        return InventoryBalance::query()
            ->where('warehouse_id', $warehouseId)
            ->where('item_id', $itemId)
            ->where('available_quantity', '>', 0)
            ->whereNotNull('batch_id')
            ->whereHas('dimension', fn (Builder $query) => $query
                ->where('type', StockDimensionType::Warehouse->value)
                ->where('is_active', true))
            ->with('batch')
            ->get()
            ->map(fn (InventoryBalance $balance): ?array => $balance->batch !== null ? [
                'id' => (int) $balance->batch->id,
                'label' => (string) $balance->batch->batch_number,
            ] : null)
            ->filter()
            ->unique('id')
            ->values()
            ->all();
    }
}
