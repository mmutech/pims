<?php

namespace App\Livewire\Distribution\Requisitions;

use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Services\MaterialRequisitionService;
use App\Domain\Inventory\Models\StockReservation;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Enums\RequisitionStatus;
use App\Livewire\Concerns\HandlesDomainActions;
use App\Support\Decimal;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Material Requisition')]
class Show extends Component
{
    use HandlesDomainActions;

    public MaterialRequisition $requisition;

    /** @var array<int, string> */
    public array $approvedQuantities = [];

    /** @var array<int, bool> */
    public array $selectedWarehouses = [];

    /** @var array<int, array<int, string>> */
    public array $allocationQuantities = [];

    public bool $showCancelModal = false;

    public string $cancellationReason = '';

    public function mount(MaterialRequisition $requisition): void
    {
        $this->authorize('view', $requisition);

        $this->requisition = $requisition;
        $this->loadRequisition();
    }

    public function submit(MaterialRequisitionService $service): void
    {
        $this->authorize('submit', $this->requisition);

        if ($this->runDomainAction(
            fn () => $service->submit($this->requisition, auth()->user()),
            'Material requisition submitted for approval.',
        )) {
            $this->loadRequisition();
        }
    }

    public function saveApprovedQuantities(MaterialRequisitionService $service): void
    {
        $this->authorize('adjustApprovedQuantities', $this->requisition);

        if ($this->runDomainAction(
            fn () => $service->updateApprovedQuantities(
                $this->requisition,
                $this->approvedQuantities,
                auth()->user(),
            ),
            'Approved quantities updated.',
        )) {
            $this->loadRequisition();
        }
    }

    public function updatedSelectedWarehouses(mixed $value, string $key): void
    {
        $warehouseId = (int) $key;

        if (! ($this->selectedWarehouses[$warehouseId] ?? false)) {
            unset($this->allocationQuantities[$warehouseId]);

            return;
        }

        $service = app(MaterialRequisitionService::class);
        $destinations = collect($service->availableDestinationsFor($this->requisition, auth()->user()))
            ->keyBy('warehouse_id');
        $option = $destinations->get($warehouseId);

        if ($option === null) {
            return;
        }

        foreach ($option['items'] as $line) {
            $reqItemId = (int) $line['material_requisition_item_id'];
            $alreadyAllocatedElsewhere = '0';

            foreach ($this->selectedWarehouses as $otherWhId => $isSelected) {
                if (! $isSelected || (int) $otherWhId === $warehouseId) {
                    continue;
                }

                $otherQty = trim((string) ($this->allocationQuantities[$otherWhId][$reqItemId] ?? '0'));

                if ($otherQty !== '' && is_numeric($otherQty)) {
                    $alreadyAllocatedElsewhere = Decimal::add(
                        $alreadyAllocatedElsewhere,
                        Decimal::normalize($otherQty, Decimal::QUANTITY_SCALE),
                        Decimal::QUANTITY_SCALE,
                    );
                }
            }

            $remainingNeeded = Decimal::subtract(
                (string) $line['required_quantity'],
                $alreadyAllocatedElsewhere,
                Decimal::QUANTITY_SCALE,
            );

            if (Decimal::isNegative($remainingNeeded)) {
                $remainingNeeded = '0';
            }

            $available = (string) $line['available_quantity'];
            $suggested = Decimal::compare($available, $remainingNeeded) <= 0 ? $available : $remainingNeeded;
            $this->allocationQuantities[$warehouseId][$reqItemId] = Decimal::isPositive($suggested)
                ? rtrim(rtrim($suggested, '0'), '.')
                : '0';
        }
    }

    public function assignDestinations(MaterialRequisitionService $service): void
    {
        $this->authorize('assignWarehouse', $this->requisition);

        $allocations = [];

        foreach ($this->selectedWarehouses as $warehouseId => $selected) {
            if (! $selected) {
                continue;
            }

            $items = [];

            foreach ($this->allocationQuantities[(int) $warehouseId] ?? [] as $reqItemId => $qty) {
                $items[] = [
                    'material_requisition_item_id' => (int) $reqItemId,
                    'quantity' => trim((string) $qty) === '' ? '0' : (string) $qty,
                ];
            }

            $allocations[] = [
                'warehouse_id' => (int) $warehouseId,
                'items' => $items,
            ];
        }

        $previousIssues = $this->requisition->issues()->count();
        $wasSubmitted = $this->requisition->status === RequisitionStatus::Submitted;

        if ($this->runDomainAction(
            fn () => $service->assignDestinations(
                $this->requisition,
                $allocations,
                auth()->user(),
            ),
            $wasSubmitted
                ? 'Issuing store selected and stock reserved.'
                : 'Destination warehouse(s) assigned and draft stock issue(s) created.',
        )) {
            $this->loadRequisition();
            $createdCount = max(0, $this->requisition->issues->count() - $previousIssues);

            if (! $wasSubmitted && $createdCount > 0) {
                $this->success("Assigned destination(s) and created {$createdCount} draft stock issue(s).");
            }
        }
    }

    public function reserve(MaterialRequisitionService $service): void
    {
        $this->authorize('reserve', $this->requisition);

        if ($this->runDomainAction(
            fn () => $service->reserve($this->requisition, auth()->user()),
            'Draft stock issues created from reserved stock.',
        )) {
            $this->loadRequisition();
        }
    }

    public function cancel(MaterialRequisitionService $service): void
    {
        $this->authorize('cancel', $this->requisition);

        $this->validate([
            'cancellationReason' => ['required', 'string', 'max:500'],
        ]);

        if ($this->runDomainAction(
            fn () => $service->cancel($this->requisition, auth()->user(), $this->cancellationReason),
            'Material requisition cancelled.',
        )) {
            $this->showCancelModal = false;
            $this->cancellationReason = '';
            $this->loadRequisition();
        }
    }

    public function render(MaterialRequisitionService $service)
    {
        $approval = ApprovalRequest::query()
            ->where('document_type', $this->requisition->approvalDocumentType())
            ->where('document_id', $this->requisition->id)
            ->latest('id')
            ->first();

        $user = auth()->user();
        $canViewDestinationWarehouse = $user->can('viewDestinationWarehouse', MaterialRequisition::class);
        $canAssignWarehouse = $user->can('assignWarehouse', $this->requisition);
        $availableDestinations = $canAssignWarehouse
            ? $service->availableDestinationsFor($this->requisition, $user)
            : [];

        $allocatedByItem = [];

        foreach ($this->selectedWarehouses as $warehouseId => $selected) {
            if (! $selected) {
                continue;
            }

            foreach ($this->allocationQuantities[(int) $warehouseId] ?? [] as $reqItemId => $qty) {
                $raw = trim((string) $qty);

                if ($raw === '' || ! is_numeric($raw)) {
                    continue;
                }

                $allocatedByItem[(int) $reqItemId] = Decimal::add(
                    $allocatedByItem[(int) $reqItemId] ?? '0',
                    Decimal::normalize($raw, Decimal::QUANTITY_SCALE),
                    Decimal::QUANTITY_SCALE,
                );
            }
        }

        return view('livewire.distribution.requisitions.show', [
            'approval' => $approval,
            'canViewDestinationWarehouse' => $canViewDestinationWarehouse,
            'canAssignWarehouse' => $canAssignWarehouse,
            'availableDestinations' => $availableDestinations,
            'allocatedByItem' => $allocatedByItem,
            'canReserve' => in_array($this->requisition->status, [
                RequisitionStatus::Approved,
                RequisitionStatus::PartiallyApproved,
            ], true)
                && ($this->requisition->destination_warehouse_id !== null
                    || $this->requisition->destinations()->exists()),
            'hasOpenReservation' => StockReservation::query()
                ->open()
                ->where('source_type', $this->requisition->getMorphClass())
                ->where('source_id', $this->requisition->id)
                ->exists(),
        ]);
    }

    private function loadRequisition(): void
    {
        $this->requisition = $this->requisition->fresh([
            'items.item',
            'items.unitOfMeasure',
            'items.backorders',
            'requestingDepartment',
            'costCenter',
            'project',
            'requester',
            'approvedBy',
            'destinationWarehouse',
            'destinations.warehouse',
            'destinations.requisitionItem.item',
            'issues.warehouse',
        ]);

        $this->selectedWarehouses = [];
        $this->allocationQuantities = [];

        $this->approvedQuantities = [];

        foreach ($this->requisition->items as $item) {
            $this->approvedQuantities[$item->id] = (string) $item->approved_quantity;
        }
    }
}
