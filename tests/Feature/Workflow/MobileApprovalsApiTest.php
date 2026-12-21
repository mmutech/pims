<?php

use App\Domain\Workflow\Contracts\ApprovalEngine;
use App\Domain\Workflow\Models\ApprovalRequest;
use App\Domain\Workflow\Services\ApprovalFlowService;
use App\Enums\ApprovalActionType;
use App\Enums\ApprovalAssigneeType;
use App\Enums\ApprovalMode;
use App\Enums\ApprovalStatus;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\FakeApprovableDocument;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function createMobileApprovalRequest(User $requester): ApprovalRequest
{
    app(ApprovalFlowService::class)->create([
        'name' => 'Mobile Approval Flow',
        'document_type' => 'test_document',
        'is_active' => true,
        'stages' => [[
            'name' => 'Manager Review',
            'approval_mode' => ApprovalMode::AnyOne->value,
            'required_approvals' => 1,
            'prevent_self_approval' => true,
            'is_final' => true,
            'assignments' => [[
                'assignee_type' => ApprovalAssigneeType::Role->value,
                'role_id' => Role::findByName('Procurement Manager')->id,
                'is_primary' => true,
            ]],
            'conditions' => [],
        ]],
    ], $requester);

    return app(ApprovalEngine::class)->submit(
        FakeApprovableDocument::makeDocument([
            'amount' => '1250.00',
            'currency' => 'KES',
            'document_number' => 'TEST-001',
            'requested_by' => $requester->id,
            'created_by' => $requester->id,
        ], 1, 'test_document'),
        $requester,
    );
}

it('lists, shows and approves approvals assigned to an authenticated approver', function () {
    $requester = User::factory()->withRole('Department Requester')->create();
    $approver = User::factory()->withRole('Procurement Manager')->create();
    $stranger = User::factory()->create();
    $approval = createMobileApprovalRequest($requester);
    $approverToken = $approver->createToken('mobile')->plainTextToken;
    $strangerToken = $stranger->createToken('mobile')->plainTextToken;

    $this->withToken($approverToken)
        ->getJson('/api/v1/approvals')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $approval->id)
        ->assertJsonPath('data.0.document_number', 'TEST-001')
        ->assertJsonPath('data.0.stage.name', 'Manager Review')
        ->assertJsonPath('data.0.can_act', true);

    $this->withToken($approverToken)
        ->getJson("/api/v1/approvals/{$approval->id}")
        ->assertOk()
        ->assertJsonPath('flow.name', 'Mobile Approval Flow')
        ->assertJsonPath('stages.0.assignees.0.name', $approver->name)
        ->assertJsonPath('actions', []);

    $this->app['auth']->forgetGuards();

    $this->withToken($strangerToken)
        ->getJson('/api/v1/approvals')
        ->assertForbidden();

    $this->withToken($strangerToken)
        ->postJson("/api/v1/approvals/{$approval->id}/act", [
            'action' => 'approve',
        ])
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken($approverToken)
        ->postJson("/api/v1/approvals/{$approval->id}/act", [
            'action' => 'approve',
            'comment' => 'Reviewed on mobile.',
        ])
        ->assertOk()
        ->assertJsonPath('status', ApprovalStatus::Approved->value)
        ->assertJsonPath('can_act', false)
        ->assertJsonPath('actions.0.action', ApprovalActionType::Approve->value)
        ->assertJsonPath('actions.0.comment', 'Reviewed on mobile.');
});

it('lets an auditor approve any pending approval on mobile without a stage assignment', function () {
    $requester = User::factory()->withRole('Department Requester')->create();
    $auditor = User::factory()->withRole('Auditor')->create();
    $approval = createMobileApprovalRequest($requester);
    $token = $auditor->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/approvals')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $approval->id)
        ->assertJsonPath('data.0.can_act', true)
        ->assertJsonPath('data.0.available_actions', [ApprovalActionType::Approve->value]);

    $this->withToken($token)
        ->getJson("/api/v1/approvals/{$approval->id}")
        ->assertOk()
        ->assertJsonPath('can_act', true)
        ->assertJsonPath('available_actions', [ApprovalActionType::Approve->value]);

    $this->withToken($token)
        ->postJson("/api/v1/approvals/{$approval->id}/act", [
            'action' => 'approve',
            'comment' => 'Auditor sign-off on mobile.',
        ])
        ->assertOk()
        ->assertJsonPath('status', ApprovalStatus::Approved->value)
        ->assertJsonPath('can_act', false)
        ->assertJsonPath('actions.0.action', ApprovalActionType::Approve->value)
        ->assertJsonPath('actions.0.actor', $auditor->name)
        ->assertJsonPath('actions.0.comment', 'Auditor sign-off on mobile.');
});

it('requires a decision reason when rejecting or returning an approval', function () {
    $requester = User::factory()->withRole('Department Requester')->create();
    $approver = User::factory()->withRole('Procurement Manager')->create();
    $approval = createMobileApprovalRequest($requester);
    $token = $approver->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->postJson("/api/v1/approvals/{$approval->id}/act", [
            'action' => 'reject',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('comment');

    $this->withToken($token)
        ->postJson("/api/v1/approvals/{$approval->id}/act", [
            'action' => 'return',
            'comment' => 'Please correct the quantity.',
        ])
        ->assertOk()
        ->assertJsonPath('status', ApprovalStatus::Returned->value)
        ->assertJsonPath('actions.0.comment', 'Please correct the quantity.');
});
