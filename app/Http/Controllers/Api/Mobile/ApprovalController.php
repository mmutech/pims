<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Workflow\Contracts\ApprovalEngine;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Domain\Workflow\Models\ApprovalRequestStage;
use App\Enums\ApprovalActionType;
use App\Enums\ApprovalRequestStageStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalEngine $engine): JsonResponse
    {
        Gate::authorize('viewAny', ApprovalRequest::class);

        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $term = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $requests = $engine->pendingFor($request->user())
            ->filter(function (ApprovalRequest $approval) use ($term): bool {
                if ($term === '') {
                    return true;
                }

                return str_contains(mb_strtolower($approval->document_type), $term)
                    || str_contains(mb_strtolower((string) ($approval->metadata['document_number'] ?? '')), $term)
                    || str_contains(mb_strtolower($approval->requester?->name ?? ''), $term);
            })
            ->values();

        $page = (int) ($filters['page'] ?? 1);
        $perPage = 15;
        $total = $requests->count();

        return response()->json([
            'data' => $requests
                ->slice(($page - 1) * $perPage, $perPage)
                ->map(fn (ApprovalRequest $approval): array => $this->summary($approval, $request))
                ->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    public function show(Request $request, ApprovalRequest $approval): JsonResponse
    {
        Gate::authorize('view', $approval);

        return response()->json($this->detail($approval, $request));
    }

    public function act(Request $request, ApprovalRequest $approval, ApprovalEngine $engine): JsonResponse
    {
        Gate::authorize('act', $approval);

        $validated = $request->validate([
            'action' => [
                'required',
                Rule::in([
                    ApprovalActionType::Approve->value,
                    ApprovalActionType::Reject->value,
                    ApprovalActionType::Return->value,
                ]),
            ],
            'comment' => [
                'required_if:action,reject,return',
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $updated = $this->runDomainAction(fn (): ApprovalRequest => $engine->act(
            $approval,
            $request->user(),
            ApprovalActionType::from($validated['action']),
            $validated['comment'] ?? null,
        ));

        return response()->json($this->detail($updated, $request));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ApprovalRequest $approval, Request $request): array
    {
        $approval->loadMissing(['requester', 'flow', 'stages.assignees.user']);
        $stage = $approval->currentStage();
        $user = $request->user();
        $canAct = $approval->isPending()
            && $stage !== null
            && $user->can('act', $approval);
        $blocked = $stage?->status === ApprovalRequestStageStatus::Blocked;
        $isStageApprover = $approval->isAssignedToCurrentStage($user)
            || $approval->isDelegatedToCurrentStage($user);

        $actions = $blocked || ! $isStageApprover
            ? [ApprovalActionType::Approve->value]
            : [
                ApprovalActionType::Approve->value,
                ApprovalActionType::Reject->value,
                ApprovalActionType::Return->value,
            ];

        return [
            'id' => $approval->id,
            'document_type' => $approval->document_type,
            'document_number' => $approval->metadata['document_number']
                ?? 'Document #'.$approval->document_id,
            'status' => $approval->status->value,
            'requester' => $approval->requester === null ? null : [
                'id' => $approval->requester->id,
                'name' => $approval->requester->name,
            ],
            'requested_at' => $approval->requested_at?->toIso8601String(),
            'expires_at' => $approval->expires_at?->toIso8601String(),
            'amount' => isset($approval->metadata['amount'])
                ? (string) $approval->metadata['amount']
                : null,
            'currency' => $approval->metadata['currency'] ?? null,
            'stage' => $stage === null ? null : $this->stageData($stage),
            'can_act' => $canAct,
            'available_actions' => $canAct ? $actions : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(ApprovalRequest $approval, Request $request): array
    {
        $approval->load([
            'requester',
            'flow',
            'stages.assignees.user',
            'actions.actor',
            'actions.stage',
        ]);

        return [
            ...$this->summary($approval, $request),
            'flow' => $approval->flow === null ? null : [
                'name' => $approval->flow->name,
                'version' => $approval->flow->version,
            ],
            'stages' => $approval->stages
                ->map(fn (ApprovalRequestStage $stage): array => $this->stageData($stage))
                ->values(),
            'actions' => $approval->actions
                ->map(fn ($action): array => [
                    'action' => $action->action->value,
                    'actor' => $action->actor?->name ?? 'System',
                    'stage' => $action->stage?->name,
                    'comment' => $action->comment,
                    'acted_at' => $action->acted_at?->toIso8601String(),
                ])
                ->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stageData(ApprovalRequestStage $stage): array
    {
        return [
            'sequence' => $stage->sequence,
            'name' => $stage->name,
            'approval_mode' => $stage->approval_mode->value,
            'status' => $stage->status->value,
            'required_approvals' => $stage->required_approvals,
            'received_approvals' => $stage->received_approvals,
            'sla_due_at' => $stage->sla_due_at?->toIso8601String(),
            'is_overdue' => $stage->isOverdue(),
            'blocked_reason' => $stage->blocked_reason,
            'assignees' => $stage->assignees
                ->map(fn ($assignee): array => [
                    'name' => $assignee->user?->name ?? 'Unknown user',
                    'status' => $assignee->status->value,
                ])
                ->values(),
        ];
    }

    private function runDomainAction(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages([
                'action' => [$exception->getMessage()],
            ]);
        }
    }
}
