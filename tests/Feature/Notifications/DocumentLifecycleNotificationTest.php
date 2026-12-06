<?php

use App\Domain\Notifications\NotificationCategory;
use App\Domain\Procurement\Models\PurchaseRequisition;
use App\Enums\PurchaseRequisitionStatus;
use App\Models\User;

/**
 * Execute the callbacks queued with DB::afterCommit while the test transaction
 * is still open (RefreshDatabase wraps each test in a transaction).
 */
function flushAfterCommitCallbacks(): void
{
    $transaction = app('db.transactions')->getPendingTransactions()->last();

    $transaction?->executeCallbacks();
}

it('notifies the document owner when a tracked status changes', function () {
    $owner = User::factory()->create();

    $requisition = PurchaseRequisition::factory()->create([
        'requested_by' => $owner->id,
        'created_by' => $owner->id,
        'status' => PurchaseRequisitionStatus::Draft,
    ]);

    $requisition->update(['status' => PurchaseRequisitionStatus::Submitted]);

    flushAfterCommitCallbacks();

    expect($owner->fresh()->notifications()->count())->toBe(1);

    $data = $owner->notifications()->sole()->data;

    expect($data['category'])->toBe(NotificationCategory::DOCUMENT)
        ->and($data['type'])->toBe('document_submitted')
        ->and($data['title'])->toBe('Purchase requisition Submitted')
        ->and($data['document_id'])->toBe($requisition->id)
        ->and($data['document_number'])->toBe($requisition->document_number)
        ->and($data['url'])->toBe(route('procurement.requisitions.show', $requisition->id));
});

it('does not send duplicate lifecycle notifications for the same status', function () {
    $owner = User::factory()->create();

    $requisition = PurchaseRequisition::factory()->create([
        'requested_by' => $owner->id,
        'created_by' => $owner->id,
        'status' => PurchaseRequisitionStatus::Draft,
    ]);

    $requisition->update(['status' => PurchaseRequisitionStatus::Submitted]);
    $requisition->update(['status' => PurchaseRequisitionStatus::Draft]);
    $requisition->update(['status' => PurchaseRequisitionStatus::Submitted]);

    flushAfterCommitCallbacks();

    expect($owner->fresh()->notifications()->count())->toBe(1);
});

it('ignores status changes that are not mapped for notifications', function () {
    $owner = User::factory()->create();

    $requisition = PurchaseRequisition::factory()->create([
        'requested_by' => $owner->id,
        'created_by' => $owner->id,
        'status' => PurchaseRequisitionStatus::Draft,
    ]);

    $requisition->update(['status' => PurchaseRequisitionStatus::Approved]);

    flushAfterCommitCallbacks();

    expect($owner->fresh()->notifications()->count())->toBe(0);
});
