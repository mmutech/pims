<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Catalog\Models\ItemBatch;
use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\MaterialRequisitionItem;
use App\Domain\Distribution\Models\MaterialReturnItem;
use App\Domain\Distribution\Models\StockIssue;
use App\Domain\Distribution\Services\StockIssueService;
use App\Domain\Inventory\Models\StockReservation;
use App\DTOs\Distribution\StockIssueData;
use App\Enums\IssueStatus;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesDistribution;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockIssueController extends Controller
{
    use SerializesDistribution;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', StockIssue::class);

        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_map(fn (IssueStatus $status): string => $status->value, IssueStatus::cases())),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $issues = StockIssue::query()
            ->with(['requisition', 'warehouse', 'recipient', 'issuer', 'acknowledgement'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $issues->getCollection()
                ->filter(fn (StockIssue $issue): bool => $user->can('view', $issue))
                ->map(fn (StockIssue $issue): array => $this->summary($issue, $user))
                ->values(),
            'meta' => [
                'current_page' => $issues->currentPage(),
                'last_page' => $issues->lastPage(),
                'per_page' => $issues->perPage(),
                'total' => $issues->total(),
            ],
            'can_create' => $user->can('create', StockIssue::class),
        ]);
    }

    public function createOptions(Request $request): JsonResponse
    {
        Gate::authorize('create', StockIssue::class);

        $user = $request->user();

        $reservations = StockReservation::query()
            ->open()
            ->where('source_type', (new MaterialRequisition)->getMorphClass())
            ->with([
                'items.item.baseUnit',
                'items.batch',
                'items.dimension.location',
                'items.dimension.bin',
            ])
            ->latest('id')
            ->get();

        $requisitions = [];

        foreach ($reservations as $reservation) {
            $requisition = $reservation->source;

            if (! $requisition instanceof MaterialRequisition || ! $user->can('view', $requisition)) {
                continue;
            }

            $requisition->load([
                'requestingDepartment',
                'destinationWarehouse',
                'requester',
                'project',
                'items.unitOfMeasure',
            ]);

            $requisitionItems = $requisition->items->keyBy('item_id');
            $lines = [];

            foreach ($reservation->items as $reservationItem) {
                $outstanding = $reservationItem->outstandingQuantity();

                if (! Decimal::isPositive($outstanding)) {
                    continue;
                }

                $requisitionItem = $requisitionItems->get($reservationItem->item_id);

                if (! $requisitionItem instanceof MaterialRequisitionItem) {
                    continue;
                }

                $lines[] = [
                    'material_requisition_item_id' => $requisitionItem->id,
                    'stock_reservation_item_id' => $reservationItem->id,
                    'item_id' => $reservationItem->item_id,
                    'item_name' => $reservationItem->item?->name,
                    'item_code' => $reservationItem->item?->code,
                    'unit' => $requisitionItem->unitOfMeasure?->code
                        ?? $reservationItem->item?->baseUnit?->code,
                    'batch_number' => $reservationItem->batch?->batch_number,
                    'location' => $reservationItem->dimension?->location?->name
                        ?? $reservationItem->dimension?->bin?->code
                        ?? $reservationItem->dimension?->code,
                    'outstanding_quantity' => $outstanding,
                ];
            }

            if ($lines === []) {
                continue;
            }

            $requisitions[] = [
                'id' => $requisition->id,
                'document_number' => $requisition->document_number,
                'status' => $requisition->status->value,
                'requesting_department' => $this->departmentData($requisition->requestingDepartment),
                'destination_warehouse' => $this->warehouseData($reservation->warehouse ?? $requisition->destinationWarehouse),
                'requester' => $this->userData($requisition->requester),
                'project' => $this->projectData($requisition->project),
                'reservation_id' => $reservation->id,
                'lines' => $lines,
            ];
        }

        return response()->json([
            'data' => $requisitions,
            'issued_by' => $this->userData($user),
        ]);
    }

    public function show(Request $request, StockIssue $issue): JsonResponse
    {
        Gate::authorize('view', $issue);

        return response()->json($this->detail($issue, $request->user()));
    }

    public function store(Request $request, StockIssueService $service): JsonResponse
    {
        Gate::authorize('create', StockIssue::class);

        $validated = $request->validate([
            'material_requisition_id' => ['required', 'integer', 'exists:material_requisitions,id'],
            'issue_date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:material_requisition_item_id,stock_reservation_item_id,quantity'],
            'items.*.material_requisition_item_id' => ['required', 'integer', 'exists:material_requisition_items,id'],
            'items.*.stock_reservation_item_id' => ['required', 'integer', 'exists:stock_reservation_items,id'],
            'items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
        ]);

        $requisition = MaterialRequisition::query()->findOrFail($validated['material_requisition_id']);
        Gate::authorize('view', $requisition);

        $firstReservationItemId = (int) ($validated['items'][0]['stock_reservation_item_id'] ?? 0);
        $warehouseId = \App\Domain\Inventory\Models\StockReservationItem::query()
            ->with('reservation')
            ->find($firstReservationItemId)?->reservation?->warehouse_id
            ?? $requisition->destination_warehouse_id;

        $data = StockIssueData::fromArray([
            'material_requisition_id' => $requisition->id,
            'warehouse_id' => $warehouseId,
            'issued_to' => $requisition->requested_by,
            'issued_by' => $request->user()->id,
            'issue_date' => $validated['issue_date'] ?? null,
            'items' => $validated['items'],
        ]);

        $issue = $this->runDomainAction(
            fn () => $service->create($data, $request->user()),
            'issue',
        );

        return response()->json(
            $this->detail($issue->refresh(), $request->user()),
            201,
        );
    }

    public function post(Request $request, StockIssue $issue, StockIssueService $service): JsonResponse
    {
        Gate::authorize('post', $issue);

        $this->runDomainAction(
            fn () => $service->post($issue, $request->user()),
            'issue',
        );

        return response()->json($this->detail($issue->refresh(), $request->user()));
    }

    public function reverse(Request $request, StockIssue $issue, StockIssueService $service): JsonResponse
    {
        Gate::authorize('reverse', $issue);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->runDomainAction(
            fn () => $service->reverse($issue, $request->user(), $validated['reason']),
            'issue',
        );

        return response()->json($this->detail($issue->refresh(), $request->user()));
    }

    public function cancel(Request $request, StockIssue $issue, StockIssueService $service): JsonResponse
    {
        Gate::authorize('cancel', $issue);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->runDomainAction(
            fn () => $service->cancel($issue, $request->user(), $validated['reason']),
            'issue',
        );

        return response()->json($this->detail($issue->refresh(), $request->user()));
    }

    public function acknowledge(Request $request, StockIssue $issue, StockIssueService $service): JsonResponse
    {
        Gate::authorize('acknowledge', $issue);

        $validated = $request->validate([
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->runDomainAction(
            fn () => $service->acknowledge(
                $issue,
                $request->user(),
                ($validated['comment'] ?? '') !== '' ? $validated['comment'] : null,
                null,
                $request->ip(),
            ),
            'issue',
        );

        return response()->json($this->detail($issue->refresh(), $request->user()));
    }

    public function returnLines(Request $request, StockIssue $issue): JsonResponse
    {
        Gate::authorize('view', $issue);

        if ($issue->status !== IssueStatus::Posted) {
            return response()->json([
                'message' => 'Only posted stock issues can be returned against.',
                'data' => [],
            ], 422);
        }

        $issue->load(['items.item', 'items.unitOfMeasure', 'warehouse', 'requisition']);

        $previouslyReturned = MaterialReturnItem::query()
            ->join('material_returns', 'material_returns.id', '=', 'material_return_items.material_return_id')
            ->where('material_returns.original_issue_id', $issue->id)
            ->whereNull('material_returns.deleted_at')
            ->whereNotIn('material_returns.status', [
                ReturnStatus::Cancelled->value,
                ReturnStatus::Rejected->value,
            ])
            ->selectRaw('material_return_items.item_id, SUM(material_return_items.returned_quantity) as returned_total')
            ->groupBy('material_return_items.item_id')
            ->pluck('returned_total', 'item_id');

        $lines = [];

        foreach ($issue->items->groupBy('item_id') as $itemId => $issueItems) {
            $issued = $issueItems->reduce(
                fn (string $carry, $line): string => Decimal::add($carry, $line->issued_quantity, Decimal::QUANTITY_SCALE),
                Decimal::normalize('0'),
            );

            $returned = Decimal::normalize(
                (string) ($previouslyReturned[$itemId] ?? '0'),
                Decimal::QUANTITY_SCALE,
            );

            $remaining = Decimal::subtract($issued, $returned, Decimal::QUANTITY_SCALE);

            if (! Decimal::isPositive($remaining)) {
                continue;
            }

            $first = $issueItems->first();
            $batchIds = $issueItems->pluck('batch_id')->filter()->unique()->values();
            $batches = $batchIds->isNotEmpty()
                ? ItemBatch::query()
                    ->whereIn('id', $batchIds->all())
                    ->orderBy('batch_number')
                    ->get()
                    ->map(fn (ItemBatch $batch): array => [
                        'id' => (int) $batch->id,
                        'label' => (string) $batch->batch_number,
                    ])
                    ->all()
                : [];

            $lines[] = [
                'item_id' => (int) $first->item_id,
                'unit_of_measure_id' => (int) $first->unit_of_measure_id,
                'item_name' => $first->item?->name,
                'item_code' => $first->item?->code,
                'unit' => $first->unitOfMeasure?->code,
                'max_returnable' => $remaining,
                'condition' => 'good',
                'requires_batch' => (bool) ($first->item?->tracking_type?->requiresBatch() ?? false),
                'requires_serial' => (bool) ($first->item?->tracking_type?->requiresSerial() ?? false),
                'batch_id' => $batchIds->count() === 1 ? (string) $batchIds->first() : '',
                'serial_number_id' => $first->serial_number_id,
                'batches' => $batches,
            ];
        }

        return response()->json([
            'issue' => [
                'id' => $issue->id,
                'document_number' => $issue->document_number,
                'warehouse' => $this->warehouseData($issue->warehouse),
                'requisition' => $issue->requisition === null ? null : [
                    'id' => $issue->requisition->id,
                    'document_number' => $issue->requisition->document_number,
                ],
            ],
            'data' => $lines,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(StockIssue $issue, User $user): array
    {
        return [
            'id' => $issue->id,
            'document_number' => $issue->document_number,
            'status' => $issue->status->value,
            'requisition' => $issue->requisition === null ? null : [
                'id' => $issue->requisition->id,
                'document_number' => $issue->requisition->document_number,
            ],
            'warehouse' => $this->warehouseData($issue->warehouse),
            'issued_to' => $this->userData($issue->recipient),
            'issued_by' => $this->userData($issue->issuer),
            'issue_date' => $issue->issue_date?->toDateString(),
            'item_count' => $issue->items_count ?? $issue->items()->count(),
            'posted_at' => $issue->posted_at?->toIso8601String(),
            'acknowledged' => $issue->relationLoaded('acknowledgement')
                ? $issue->acknowledgement !== null
                : $issue->acknowledgement()->exists(),
            'created_at' => $issue->created_at?->toIso8601String(),
            'can_post' => $user->can('post', $issue),
            'can_reverse' => $user->can('reverse', $issue),
            'can_cancel' => $user->can('cancel', $issue),
            'can_acknowledge' => $user->can('acknowledge', $issue),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(StockIssue $issue, User $user): array
    {
        $issue->load([
            'requisition.requestingDepartment',
            'requisition.project',
            'warehouse',
            'recipient',
            'issuer',
            'poster',
            'acknowledgement.acknowledgedBy',
            'items.item.baseUnit',
            'items.unitOfMeasure',
            'items.batch',
            'items.dimension.location',
            'items.dimension.bin',
        ]);
        $issue->loadCount('items');

        return [
            ...$this->summary($issue, $user),
            'posted_by' => $this->userData($issue->poster),
            'cancelled_at' => $issue->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $issue->cancellation_reason,
            'reversal_reason' => $issue->reversal_reason,
            'acknowledgement' => $issue->acknowledgement === null ? null : [
                'acknowledged_at' => $issue->acknowledgement->acknowledged_at?->toIso8601String(),
                'comment' => $issue->acknowledgement->comment,
                'acknowledged_by' => $this->userData($issue->acknowledgement->acknowledgedBy),
            ],
            'items' => $issue->items->map(fn ($item): array => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_name' => $item->item?->name,
                'item_code' => $item->item?->code,
                'unit' => $item->unitOfMeasure?->code,
                'quantity' => (string) $item->issued_quantity,
                'batch_number' => $item->batch?->batch_number,
                'location' => $item->dimension?->location?->name
                    ?? $item->dimension?->bin?->code
                    ?? $item->dimension?->code,
            ])->values(),
        ];
    }
}
