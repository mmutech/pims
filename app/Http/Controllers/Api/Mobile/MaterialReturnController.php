<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Distribution\Models\MaterialReturn;
use App\Domain\Distribution\Models\MaterialReturnItem;
use App\Domain\Distribution\Models\StockIssue;
use App\Domain\Distribution\Services\MaterialReturnService;
use App\DTOs\Distribution\MaterialReturnData;
use App\Enums\ConditionDisposition;
use App\Enums\IssueStatus;
use App\Enums\MaterialCondition;
use App\Enums\MaterialReturnType;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesDistribution;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MaterialReturnController extends Controller
{
    use SerializesDistribution;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', MaterialReturn::class);

        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_map(fn (ReturnStatus $status): string => $status->value, ReturnStatus::cases())),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $returns = MaterialReturn::query()
            ->with(['originalIssue.requisition', 'warehouse', 'returnedBy'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $returns->getCollection()
                ->filter(fn (MaterialReturn $return): bool => $user->can('view', $return))
                ->map(fn (MaterialReturn $return): array => $this->summary($return, $user))
                ->values(),
            'meta' => [
                'current_page' => $returns->currentPage(),
                'last_page' => $returns->lastPage(),
                'per_page' => $returns->perPage(),
                'total' => $returns->total(),
            ],
            'can_create' => $user->can('create', MaterialReturn::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', MaterialReturn::class);

        $issues = StockIssue::query()
            ->with(['requisition', 'warehouse', 'recipient'])
            ->where('status', IssueStatus::Posted)
            ->visibleTo($user)
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (StockIssue $issue): bool => $user->can('view', $issue))
            ->map(fn (StockIssue $issue): array => [
                'id' => $issue->id,
                'document_number' => $issue->document_number,
                'requisition' => $issue->requisition === null ? null : [
                    'id' => $issue->requisition->id,
                    'document_number' => $issue->requisition->document_number,
                ],
                'warehouse' => $this->warehouseData($issue->warehouse),
                'issued_to' => $this->userData($issue->recipient),
                'issue_date' => $issue->issue_date?->toDateString(),
            ])
            ->values();

        return response()->json([
            ...$this->distributionOptions($user),
            'return_types' => [
                ['value' => MaterialReturnType::Project->value, 'label' => 'Project'],
                ['value' => MaterialReturnType::Department->value, 'label' => 'Department'],
            ],
            'conditions' => collect(MaterialCondition::cases())
                ->map(fn (MaterialCondition $condition): array => [
                    'value' => $condition->value,
                    'label' => str($condition->value)->replace('_', ' ')->title()->toString(),
                ])
                ->values(),
            'dispositions' => collect(ConditionDisposition::cases())
                ->map(fn (ConditionDisposition $disposition): array => [
                    'value' => $disposition->value,
                    'label' => str($disposition->value)->replace('_', ' ')->title()->toString(),
                ])
                ->values(),
            'issues' => $issues,
        ]);
    }

    public function show(Request $request, MaterialReturn $return): JsonResponse
    {
        Gate::authorize('view', $return);

        return response()->json($this->detail($return, $request->user()));
    }

    public function store(Request $request, MaterialReturnService $service): JsonResponse
    {
        Gate::authorize('create', MaterialReturn::class);

        $data = MaterialReturnData::fromArray([
            ...$this->validated($request),
            'returned_by' => $request->user()->id,
        ]);

        $return = $this->runDomainAction(
            fn () => $service->create($data, $request->user()),
            'return',
        );

        return response()->json(
            $this->detail($return->refresh(), $request->user()),
            201,
        );
    }

    public function update(Request $request, MaterialReturn $return, MaterialReturnService $service): JsonResponse
    {
        Gate::authorize('update', $return);

        $data = MaterialReturnData::fromArray([
            ...$this->validated($request),
            'returned_by' => $return->returned_by,
        ]);

        $this->runDomainAction(
            fn () => $service->update($return, $data, $request->user()),
            'return',
        );

        return response()->json($this->detail($return->refresh(), $request->user()));
    }

    public function assess(Request $request, MaterialReturn $return, MaterialReturnService $service): JsonResponse
    {
        Gate::authorize('assess', $return);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:material_return_item_id,condition,disposition,accepted_quantity,rejected_quantity,findings'],
            'items.*.material_return_item_id' => [
                'required',
                'integer',
                Rule::exists('material_return_items', 'id')->where('material_return_id', $return->id),
            ],
            'items.*.condition' => [
                'required',
                'string',
                Rule::in(array_map(fn (MaterialCondition $condition): string => $condition->value, MaterialCondition::cases())),
            ],
            'items.*.disposition' => [
                'required',
                'string',
                Rule::in(array_map(fn (ConditionDisposition $disposition): string => $disposition->value, ConditionDisposition::cases())),
            ],
            'items.*.accepted_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.rejected_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.findings' => ['nullable', 'string', 'max:2000'],
        ]);

        $assessments = [];

        foreach ($validated['items'] as $line) {
            $assessments[(int) $line['material_return_item_id']] = [
                'material_return_item_id' => (int) $line['material_return_item_id'],
                'condition' => $line['condition'],
                'disposition' => $line['disposition'],
                'accepted_quantity' => (string) ($line['accepted_quantity'] ?? '0'),
                'rejected_quantity' => (string) ($line['rejected_quantity'] ?? '0'),
                'findings' => $line['findings'] ?? null,
            ];
        }

        $this->runDomainAction(
            fn () => $service->assess($return, $assessments, $request->user()),
            'return',
        );

        return response()->json($this->detail($return->refresh(), $request->user()));
    }

    public function post(Request $request, MaterialReturn $return, MaterialReturnService $service): JsonResponse
    {
        Gate::authorize('post', $return);

        $this->runDomainAction(
            fn () => $service->post($return, $request->user()),
            'return',
        );

        return response()->json($this->detail($return->refresh(), $request->user()));
    }

    public function cancel(Request $request, MaterialReturn $return, MaterialReturnService $service): JsonResponse
    {
        Gate::authorize('cancel', $return);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->runDomainAction(
            fn () => $service->cancel($return, $request->user(), $validated['reason']),
            'return',
        );

        return response()->json($this->detail($return->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'return_type' => [
                'required',
                'string',
                Rule::in([
                    MaterialReturnType::Project->value,
                    MaterialReturnType::Department->value,
                ]),
            ],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'original_issue_id' => ['required', 'integer', 'exists:stock_issues,id'],
            'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:item_id,unit_of_measure_id,returned_quantity,condition,batch_id,serial_number_id,notes'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.unit_of_measure_id' => ['required', 'integer', 'exists:units_of_measure,id'],
            'items.*.returned_quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
            'items.*.condition' => [
                'required',
                'string',
                Rule::in(array_map(fn (MaterialCondition $condition): string => $condition->value, MaterialCondition::cases())),
            ],
            'items.*.batch_id' => ['nullable', 'integer', 'exists:item_batches,id'],
            'items.*.serial_number_id' => ['nullable', 'integer', 'exists:item_serial_numbers,id'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(MaterialReturn $return, User $user): array
    {
        return [
            'id' => $return->id,
            'document_number' => $return->document_number,
            'status' => $return->status->value,
            'return_type' => $return->return_type->value,
            'original_issue' => $return->originalIssue === null ? null : [
                'id' => $return->originalIssue->id,
                'document_number' => $return->originalIssue->document_number,
                'requisition_document_number' => $return->originalIssue->requisition?->document_number,
            ],
            'warehouse' => $this->warehouseData($return->warehouse),
            'returned_by' => $this->userData($return->returnedBy),
            'reason' => $return->reason,
            'item_count' => $return->items_count ?? $return->items()->count(),
            'posted_at' => $return->posted_at?->toIso8601String(),
            'created_at' => $return->created_at?->toIso8601String(),
            'can_update' => $user->can('update', $return),
            'can_assess' => $user->can('assess', $return),
            'can_post' => $user->can('post', $return),
            'can_cancel' => $user->can('cancel', $return),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(MaterialReturn $return, User $user): array
    {
        $return->load([
            'originalIssue.requisition.project',
            'originalIssue.requisition.requestingDepartment',
            'warehouse',
            'returnedBy',
            'receiver',
            'items.item.baseUnit',
            'items.unitOfMeasure',
            'items.batch',
            'items.dimension',
            'items.assessments.assessor',
        ]);
        $return->loadCount('items');

        return [
            ...$this->summary($return, $user),
            'received_by' => $this->userData($return->receiver),
            'posted_at' => $return->posted_at?->toIso8601String(),
            'items' => $return->items->map(function (MaterialReturnItem $item): array {
                $assessment = $item->assessments->sortByDesc('id')->first();

                return [
                    'id' => $item->id,
                    'item_id' => $item->item_id,
                    'item_name' => $item->item?->name,
                    'item_code' => $item->item?->code,
                    'unit' => $item->unitOfMeasure?->code,
                    'tracking_type' => $item->item?->tracking_type?->value,
                    'requires_batch' => (bool) ($item->item?->tracking_type?->requiresBatch() ?? false),
                    'requires_serial' => (bool) ($item->item?->tracking_type?->requiresSerial() ?? false),
                    'returned_quantity' => (string) $item->returned_quantity,
                    'accepted_quantity' => (string) $item->accepted_quantity,
                    'rejected_quantity' => (string) $item->rejected_quantity,
                    'condition' => $item->condition->value,
                    'batch_number' => $item->batch?->batch_number,
                    'notes' => $item->notes,
                    'assessment' => $assessment === null ? null : [
                        'condition' => $assessment->condition->value,
                        'accepted_quantity' => (string) $assessment->accepted_quantity,
                        'rejected_quantity' => (string) $assessment->rejected_quantity,
                        'disposition' => $assessment->disposition->value,
                        'findings' => $assessment->findings,
                        'assessed_at' => $assessment->assessed_at?->toIso8601String(),
                        'assessor' => $this->userData($assessment->assessor),
                    ],
                ];
            })->values(),
            'assessment_lines' => $user->can('assess', $return)
                ? $return->items->map(fn (MaterialReturnItem $item): array => [
                    'material_return_item_id' => $item->id,
                    'item_name' => $item->item?->name,
                    'item_code' => $item->item?->code,
                    'returned_quantity' => (string) $item->returned_quantity,
                    'condition' => $item->condition->value,
                    'default_disposition' => $this->defaultDisposition($item->condition)->value,
                ])->values()
                : [],
        ];
    }

    private function defaultDisposition(MaterialCondition $condition): ConditionDisposition
    {
        return match ($condition) {
            MaterialCondition::Good => ConditionDisposition::ReturnToStock,
            MaterialCondition::Damaged,
            MaterialCondition::Defective,
            MaterialCondition::Quarantined,
            MaterialCondition::Repairable => ConditionDisposition::Quarantine,
            MaterialCondition::DisposalPending => ConditionDisposition::Dispose,
        };
    }
}
