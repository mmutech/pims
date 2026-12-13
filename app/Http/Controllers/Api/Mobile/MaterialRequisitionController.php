<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\StockIssue;
use App\Domain\Distribution\Services\MaterialRequisitionService;
use App\Domain\Inventory\Models\StockReservation;
use App\DTOs\Distribution\MaterialRequisitionData;
use App\Enums\RequisitionStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesDistribution;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MaterialRequisitionController extends Controller
{
    use SerializesDistribution;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', MaterialRequisition::class);

        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_map(fn (RequisitionStatus $status): string => $status->value, RequisitionStatus::cases())),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $requisitions = MaterialRequisition::query()
            ->with(['requestingDepartment', 'destinationWarehouse', 'requester', 'project'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $requisitions->getCollection()
                ->filter(fn (MaterialRequisition $requisition): bool => $user->can('view', $requisition))
                ->map(fn (MaterialRequisition $requisition): array => $this->summary($requisition, $user))
                ->values(),
            'meta' => [
                'current_page' => $requisitions->currentPage(),
                'last_page' => $requisitions->lastPage(),
                'per_page' => $requisitions->perPage(),
                'total' => $requisitions->total(),
            ],
            'can_create' => $user->can('create', MaterialRequisition::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('create', MaterialRequisition::class);

        return response()->json($this->distributionOptions($request->user()));
    }

    public function show(Request $request, MaterialRequisition $requisition): JsonResponse
    {
        Gate::authorize('view', $requisition);

        return response()->json($this->detail($requisition, $request->user()));
    }

    public function store(Request $request, MaterialRequisitionService $service): JsonResponse
    {
        Gate::authorize('create', MaterialRequisition::class);

        $data = MaterialRequisitionData::fromArray([
            ...$this->validated($request),
            'requested_by' => $request->user()->id,
        ]);

        $requisition = $this->runDomainAction(
            fn () => $service->create($data, $request->user()),
            'requisition',
        );

        return response()->json(
            $this->detail($requisition->refresh(), $request->user()),
            201,
        );
    }

    public function update(Request $request, MaterialRequisition $requisition, MaterialRequisitionService $service): JsonResponse
    {
        Gate::authorize('update', $requisition);

        $data = MaterialRequisitionData::fromArray([
            ...$this->validated($request),
            'requested_by' => $requisition->requested_by,
        ]);

        $this->runDomainAction(
            fn () => $service->update($requisition, $data, $request->user()),
            'requisition',
        );

        return response()->json($this->detail($requisition->refresh(), $request->user()));
    }

    public function submit(Request $request, MaterialRequisition $requisition, MaterialRequisitionService $service): JsonResponse
    {
        Gate::authorize('submit', $requisition);

        $this->runDomainAction(
            fn () => $service->submit($requisition, $request->user()),
            'requisition',
        );

        return response()->json($this->detail($requisition->refresh(), $request->user()));
    }

    public function reserve(Request $request, MaterialRequisition $requisition, MaterialRequisitionService $service): JsonResponse
    {
        Gate::authorize('reserve', $requisition);

        $this->runDomainAction(
            fn () => $service->reserve($requisition, $request->user()),
            'requisition',
        );

        return response()->json($this->detail($requisition->refresh(), $request->user()));
    }

    public function cancel(Request $request, MaterialRequisition $requisition, MaterialRequisitionService $service): JsonResponse
    {
        Gate::authorize('cancel', $requisition);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->runDomainAction(
            fn () => $service->cancel($requisition, $request->user(), $validated['reason']),
            'requisition',
        );

        return response()->json($this->detail($requisition->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'requesting_department_id' => ['required', 'integer', 'exists:departments,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'destination_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'purpose' => ['required', 'string', 'max:2000'],
            'required_by' => ['nullable', 'date'],
            'priority' => ['required', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:item_id,unit_of_measure_id,requested_quantity,notes'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.unit_of_measure_id' => ['required', 'integer', 'exists:units_of_measure,id'],
            'items.*.requested_quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(MaterialRequisition $requisition, User $user): array
    {
        return [
            'id' => $requisition->id,
            'document_number' => $requisition->document_number,
            'status' => $requisition->status->value,
            'requesting_department' => $this->departmentData($requisition->requestingDepartment),
            'destination_warehouse' => $this->warehouseData($requisition->destinationWarehouse),
            'requester' => $this->userData($requisition->requester),
            'project' => $this->projectData($requisition->project),
            'purpose' => $requisition->purpose,
            'required_by' => $requisition->required_by?->toDateString(),
            'priority' => $requisition->priority,
            'item_count' => $requisition->items_count ?? $requisition->items()->count(),
            'created_at' => $requisition->created_at?->toIso8601String(),
            'can_update' => $user->can('update', $requisition),
            'can_submit' => $user->can('submit', $requisition),
            'can_reserve' => $user->can('reserve', $requisition),
            'can_cancel' => $user->can('cancel', $requisition),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(MaterialRequisition $requisition, User $user): array
    {
        $requisition->load([
            'items.item.baseUnit',
            'items.unitOfMeasure',
            'items.backorders',
            'requestingDepartment',
            'destinationWarehouse',
            'requester',
            'project',
            'costCenter',
            'approvedBy',
            'issues',
        ]);
        $requisition->loadCount('items');

        $hasOpenReservation = StockReservation::query()
            ->open()
            ->where('source_type', $requisition->getMorphClass())
            ->where('source_id', $requisition->id)
            ->exists();

        return [
            ...$this->summary($requisition, $user),
            'cost_center' => $requisition->costCenter === null ? null : [
                'id' => $requisition->costCenter->id,
                'name' => $requisition->costCenter->name,
            ],
            'approved_by' => $this->userData($requisition->approvedBy),
            'approved_at' => $requisition->approved_at?->toIso8601String(),
            'cancelled_at' => $requisition->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $requisition->cancellation_reason,
            'has_open_reservation' => $hasOpenReservation,
            'can_create_issue' => $hasOpenReservation
                && $user->can('create', StockIssue::class)
                && $requisition->isApprovedForIssue(),
            'items' => $requisition->items->map(fn ($item): array => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_name' => $item->item?->name,
                'item_code' => $item->item?->code,
                'unit' => $item->unitOfMeasure?->code,
                'requested_quantity' => (string) $item->requested_quantity,
                'approved_quantity' => (string) $item->approved_quantity,
                'reserved_quantity' => (string) $item->reserved_quantity,
                'issued_quantity' => (string) $item->issued_quantity,
                'outstanding_quantity' => (string) $item->outstanding_quantity,
                'notes' => $item->notes,
            ])->values(),
            'issues' => $requisition->issues
                ->map(fn (StockIssue $issue): array => [
                    'id' => $issue->id,
                    'document_number' => $issue->document_number,
                    'status' => $issue->status->value,
                    'issue_date' => $issue->issue_date?->toDateString(),
                ])
                ->values(),
        ];
    }
}
