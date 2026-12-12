<?php

use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Services\StockAdjustmentService;
use App\Domain\Stocktaking\Services\StockCountService;
use App\Domain\Stocktaking\Services\StockReconciliationService;
use App\Domain\Workflow\Models\ApprovalFlow;
use App\Enums\ApprovalAssigneeType;
use App\Models\User;
use Database\Seeders\ApprovalFlowSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

it('allows inventory officers to manage the stock count lifecycle', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->countedStockCount($context, '98.0000');
    $inventoryOfficer = $context['warehouse_manager'];

    expect($inventoryOfficer->can('create', StockCount::class))->toBeTrue()
        ->and($inventoryOfficer->can('count', $count))->toBeTrue()
        ->and($inventoryOfficer->can('adjust', $count))->toBeTrue();
});

it('adds inventory officers to the default stock adjustment approval route when reseeded', function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        ApprovalFlowSeeder::class,
    ]);

    $flow = ApprovalFlow::query()->where('document_type', 'stock_adjustment')->firstOrFail();
    $stage = $flow->stages()->orderBy('sequence')->firstOrFail();
    $roleId = Role::findByName('Inventory Officer')->id;
    $assignment = $stage->assignments()
        ->where('assignee_type', ApprovalAssigneeType::Role->value)
        ->where('role_id', $roleId)
        ->firstOrFail();

    $assignment->delete();
    $this->seed(ApprovalFlowSeeder::class);

    expect($stage->assignments()
        ->where('assignee_type', ApprovalAssigneeType::Role->value)
        ->where('role_id', $roleId)
        ->count())->toBe(1);
});

it('scopes stocktaking documents to warehouses the user may access', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $adjustment = $this->makeStockAdjustment($context, '5.0000');
    $count = $this->makeStockCount($context);

    $outsider = User::factory()
        ->withRole('Store Officer')
        ->create();

    expect($outsider->can('view', $adjustment))->toBeFalse()
        ->and($outsider->can('view', $count))->toBeFalse()
        ->and($context['warehouse_manager']->can('view', $adjustment))->toBeTrue()
        ->and($context['warehouse_manager']->can('view', $count))->toBeTrue();
});

it('lets counters record but never adjust count variances', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->countedStockCount($context, '98.0000');

    expect($context['counter']->can('count', $count))->toBeTrue()
        ->and($context['counter']->can('adjust', $count))->toBeFalse()
        ->and($context['store_officer']->can('adjust', $count))->toBeFalse()
        ->and($context['warehouse_manager']->can('adjust', $count))->toBeTrue();
});

it('prevents the adjustment creator from posting their own document', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $adjustment = $this->makeStockAdjustment(
        $context,
        '5.0000',
        actor: $context['warehouse_manager'],
        autoSubmit: true,
    );

    expect($context['warehouse_manager']->can('post', $adjustment))->toBeFalse()
        ->and($context['controller']->can('post', $adjustment))->toBeTrue()
        ->and($context['counter']->can('post', $adjustment))->toBeFalse();
});

it('prevents the reconciliation preparer from approving their own statement', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->countedStockCount($context, '98.0000');

    $created = app(StockCountService::class)
        ->createAdjustments($count->refresh(), $context['warehouse_manager']);

    app(StockAdjustmentService::class)->post($created->first(), $context['controller']);

    $reconciliation = app(StockReconciliationService::class)
        ->prepare($count->refresh(), $context['warehouse_manager']);

    expect($context['warehouse_manager']->can('approve', $reconciliation))->toBeFalse()
        ->and($context['controller']->can('approve', $reconciliation))->toBeTrue()
        ->and($context['counter']->can('approve', $reconciliation))->toBeFalse();
});
