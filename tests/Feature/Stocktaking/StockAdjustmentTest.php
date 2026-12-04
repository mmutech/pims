<?php

use App\Domain\Inventory\Models\StockTransaction;
use App\Domain\Stocktaking\Services\StockAdjustmentService;
use App\Enums\AdjustmentStatus;
use App\Enums\AdjustmentType;
use App\Enums\ApprovalStatus;
use App\Enums\StockMovementType;

it('posts an increase adjustment below the approval threshold and updates the ledger', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $adjustment = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);

    expect($adjustment->status)->toBe(AdjustmentStatus::Approved)
        ->and($adjustment->document_number)->toStartWith('ADJ')
        ->and((string) $adjustment->total_value)->toBe('500.00');

    $posted = app(StockAdjustmentService::class)->post($adjustment, $context['warehouse_manager']);

    $balance = $this->inventoryBalanceFor($context);

    expect($posted->status)->toBe(AdjustmentStatus::Posted)
        ->and($posted->posted_by)->toBe($context['warehouse_manager']->id)
        ->and((string) $balance->on_hand_quantity)->toBe('105.0000')
        ->and($posted->transaction)->not->toBeNull()
        ->and($posted->transaction->transaction_type)->toBe(StockMovementType::AdjustmentIn)
        ->and($posted->transaction->items)->toHaveCount(1);
});

it('posts multiple selected adjustments and reports per-document failures', function () {
    $context = $this->makeStocktakingContext(stock: '10.0000', unitCost: '100.0000');
    config(['inventory.adjustment_approval_threshold' => '0']);

    $insufficientStock = $this->makeStockAdjustment($context, '-20.0000', autoSubmit: true);
    $postable = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);

    $result = app(StockAdjustmentService::class)->postMany(
        [$insufficientStock->id, $postable->id, $postable->id, 999999],
        $context['warehouse_manager'],
    );

    expect($result->postedCount())->toBe(1)
        ->and($result->failedCount())->toBe(2)
        ->and($result->posted[0]->is($postable))->toBeTrue()
        ->and($result->errors)->toContain('Adjustment #999999 is no longer available.')
        ->and($result->errors[1])->toContain($insufficientStock->document_number)
        ->and($insufficientStock->refresh()->status)->toBe(AdjustmentStatus::Approved)
        ->and($postable->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('15.0000');
});

it('automatically posts an adjustment when its approval workflow completes', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $adjustment = $this->makeStockAdjustment($context, '20.0000', autoSubmit: true);

    expect($adjustment->status)->toBe(AdjustmentStatus::PendingApproval)
        ->and($adjustment->requiresApproval())->toBeTrue()
        ->and($adjustment->approval_request_id)->not->toBeNull();

    expect(fn () => app(StockAdjustmentService::class)->post($adjustment, $context['warehouse_manager']))
        ->toThrow(DomainException::class);

    $request = $this->approveDocument($adjustment, $context['warehouse_manager']);

    $adjustment->refresh();

    expect($request->status)->toBe(ApprovalStatus::Approved)
        ->and($adjustment->status)->toBe(AdjustmentStatus::Posted)
        ->and($adjustment->approved_at)->not->toBeNull()
        ->and($adjustment->approved_by)->toBe($context['warehouse_manager']->id)
        ->and($adjustment->posted_by)->toBe($context['warehouse_manager']->id)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('120.0000')
        ->and($adjustment->transaction)->not->toBeNull();
});

it('rolls back approval when an approved decrease cannot be posted', function () {
    $context = $this->makeStocktakingContext(stock: '10.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '-20.0000', autoSubmit: true);

    expect($adjustment->status)->toBe(AdjustmentStatus::PendingApproval);

    expect(fn () => $this->approveDocument($adjustment, $context['warehouse_manager']))
        ->toThrow(DomainException::class, 'Insufficient available stock');

    expect($adjustment->refresh()->status)->toBe(AdjustmentStatus::PendingApproval)
        ->and($this->approvalRequestFor($adjustment)->status)->toBe(ApprovalStatus::Pending)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('10.0000');
});

it('prevents the creator from posting their own adjustment', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);

    expect(fn () => app(StockAdjustmentService::class)->post($adjustment, $context['store_officer']))
        ->toThrow(DomainException::class, 'The adjustment creator cannot post their own adjustment.');

    expect($adjustment->refresh()->status)->toBe(AdjustmentStatus::Approved)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('100.0000');
});

it('rejects a decrease adjustment that would drive stock negative', function () {
    config(['inventory.adjustment_approval_threshold' => '0']);

    $context = $this->makeStocktakingContext(stock: '10.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '-20.0000', autoSubmit: true);

    expect($adjustment->adjustment_type)->toBe(AdjustmentType::Decrease);

    expect(fn () => app(StockAdjustmentService::class)->post($adjustment, $context['warehouse_manager']))
        ->toThrow(DomainException::class, 'Insufficient available stock');

    expect($adjustment->refresh()->status)->toBe(AdjustmentStatus::Approved)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('10.0000');
});

it('reverses a posted adjustment with an equal and opposite document', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);
    $posted = app(StockAdjustmentService::class)->post($adjustment, $context['warehouse_manager']);

    $reversal = app(StockAdjustmentService::class)->reverse(
        $posted,
        $context['controller'],
        'Wrong bin was adjusted.',
    );

    expect($posted->refresh()->status)->toBe(AdjustmentStatus::Reversed)
        ->and($reversal->status)->toBe(AdjustmentStatus::Posted)
        ->and($reversal->reversal_of_id)->toBe($posted->id)
        ->and($reversal->adjustment_type)->toBe(AdjustmentType::Decrease)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('100.0000')
        ->and(StockTransaction::query()->where('source_type', $posted->getMorphClass())->count())->toBeGreaterThanOrEqual(2);
});

it('prevents the original poster from reversing their own adjustment', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);
    $posted = app(StockAdjustmentService::class)->post($adjustment, $context['warehouse_manager']);

    expect(fn () => app(StockAdjustmentService::class)->reverse(
        $posted,
        $context['warehouse_manager'],
        'Attempted self reversal.',
    ))->toThrow(DomainException::class, 'The original poster cannot reverse their own adjustment.');

    expect($posted->refresh()->status)->toBe(AdjustmentStatus::Posted);
});

it('cancels a draft adjustment without touching stock', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '5.0000');

    expect($adjustment->status)->toBe(AdjustmentStatus::Draft);

    $cancelled = app(StockAdjustmentService::class)->cancel(
        $adjustment,
        $context['store_officer'],
        'Raised in error.',
    );

    expect($cancelled->status)->toBe(AdjustmentStatus::Cancelled)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('100.0000');
});

it('posts several adjustments in one batch and reports documents that cannot post', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $first = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);
    $second = $this->makeStockAdjustment($context, '7.0000', autoSubmit: true);
    $pending = $this->makeStockAdjustment($context, '20.0000', autoSubmit: true);

    $result = app(StockAdjustmentService::class)->postMany(
        [$first->id, $second->id, $pending->id],
        $context['warehouse_manager'],
    );

    expect($result->postedCount())->toBe(2)
        ->and($result->failedCount())->toBe(1)
        ->and($result->hasErrors())->toBeTrue()
        ->and($result->errors[0])->toContain($pending->document_number)
        ->and($first->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and($second->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and($pending->refresh()->status)->toBe(AdjustmentStatus::PendingApproval)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('112.0000');
});
