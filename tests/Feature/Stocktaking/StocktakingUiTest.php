<?php

use App\Domain\Inventory\Models\InventoryBalance;
use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Services\StockCountService;
use App\Domain\Warehouse\Models\Warehouse;
use App\Enums\AdjustmentStatus;
use App\Enums\AdjustmentType;
use App\Enums\CountStatus;
use App\Enums\CountType;
use App\Livewire\Stocktaking\Adjustments\Form as AdjustmentForm;
use App\Livewire\Stocktaking\Adjustments\Index as AdjustmentsIndex;
use App\Livewire\Stocktaking\Adjustments\Show as AdjustmentShow;
use App\Livewire\Stocktaking\Counts\Form as CountForm;
use App\Livewire\Stocktaking\Counts\Show as CountShow;
use Livewire\Livewire;

it('renders the stocktaking index and create screens', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $this->actingAs($context['warehouse_manager']);

    $this->get(route('stocktaking.adjustments.index'))
        ->assertOk()
        ->assertSee('Stock Adjustments');

    $this->get(route('stocktaking.adjustments.create'))
        ->assertOk();

    $this->get(route('stocktaking.counts.index'))
        ->assertOk()
        ->assertSee('Stock Counts');

    $this->get(route('stocktaking.counts.create'))
        ->assertOk();

    $this->get(route('stocktaking.reconciliations.index'))
        ->assertOk()
        ->assertSee('Stock Reconciliations');
});

it('posts multiple authorized adjustments from the list', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $first = $this->makeStockAdjustment($context, '5.0000', autoSubmit: true);
    $second = $this->makeStockAdjustment($context, '3.0000', autoSubmit: true);
    $decrease = $this->makeStockAdjustment($context, '-1.0000');

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(AdjustmentsIndex::class)
        ->set('typeFilter', AdjustmentType::Increase->value)
        ->assertSee($first->document_number)
        ->assertSee($second->document_number)
        ->assertDontSee($decrease->document_number)
        ->set('selected', [$first->id, $second->id])
        ->call('postSelected')
        ->assertHasNoErrors()
        ->assertSee('2 stock adjustments posted to the ledger.');

    expect($first->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and($second->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('108.0000');
});

it('approves an adjustment from its detail screen and posts it when approval completes', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $adjustment = $this->makeStockAdjustment($context, '20.0000', autoSubmit: true);

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(AdjustmentShow::class, ['adjustment' => $adjustment])
        ->assertSee('Approve')
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSee('Approval decision recorded.');

    expect($adjustment->refresh()->status)->toBe(AdjustmentStatus::Posted)
        ->and($adjustment->posted_by)->toBe($context['warehouse_manager']->id)
        ->and((string) $this->inventoryBalanceFor($context)->on_hand_quantity)->toBe('120.0000');
});

it('searches stock adjustment items by code or name and seeds unit and cost', function () {
    $context = $this->makeStocktakingContext();

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(AdjustmentForm::class)
        ->assertSee('Search and select an item')
        ->call('startSearching', 0)
        ->set('itemSearch', $context['item']->code)
        ->assertSee($context['item']->name)
        ->call('chooseItem', 0, $context['item']->id)
        ->assertSet('items.0.item_id', (string) $context['item']->id)
        ->assertSet('items.0.unit_of_measure_id', (string) $context['item']->base_unit_of_measure_id)
        ->assertSet('items.0.unit_cost', (string) $context['item']->standard_cost)
        ->assertSee('Change item');
});

it('approves all assigned count adjustments from the stock count screen', function () {
    config(['inventory.adjustment_approval_threshold' => '1.00']);

    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->countedTwoItemStockCount($context);
    $adjustments = app(StockCountService::class)
        ->createAdjustments($count->refresh(), $context['warehouse_manager']);

    expect($adjustments)->toHaveCount(2)
        ->and($adjustments->every(fn ($adjustment) => $adjustment->status === AdjustmentStatus::PendingApproval))->toBeTrue();

    $this->actingAs($context['controller']);

    Livewire::test(CountShow::class, ['count' => $count])
        ->assertSee('Approve count adjustments (2)')
        ->call('approveCountAdjustments')
        ->assertHasNoErrors()
        ->assertSee('Approval actions recorded for 2 count adjustments.');

    $adjustments->each->refresh();
    $secondItemId = $count->items()->where('item_id', '!=', $context['item']->id)->value('item_id');

    expect($adjustments->every(fn ($adjustment) => $adjustment->status === AdjustmentStatus::Posted))->toBeTrue()
        ->and($adjustments->pluck('posted_by')->unique()->all())->toBe([$context['controller']->id])
        ->and((string) InventoryBalance::query()->where('warehouse_id', $context['warehouse']->id)->where('item_id', $context['item']->id)->value('on_hand_quantity'))->toBe('98.0000')
        ->and((string) InventoryBalance::query()->where('warehouse_id', $context['warehouse']->id)->where('item_id', $secondItemId)->value('on_hand_quantity'))->toBe('97.0000');
});

it('posts all eligible count adjustments from the stock count screen', function () {
    config(['inventory.adjustment_approval_threshold' => '1000.00']);

    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->countedTwoItemStockCount($context);
    $adjustments = app(StockCountService::class)
        ->createAdjustments($count->refresh(), $context['warehouse_manager']);

    expect($adjustments)->toHaveCount(2)
        ->and($adjustments->every(fn ($adjustment) => $adjustment->status === AdjustmentStatus::Approved))->toBeTrue();

    $this->actingAs($context['controller']);

    Livewire::test(CountShow::class, ['count' => $count])
        ->assertSee('Post count adjustments (2)')
        ->call('postCountAdjustments')
        ->assertHasNoErrors()
        ->assertSee('2 count adjustments posted to stock balances.');

    $adjustments->each->refresh();
    $secondItemId = $count->items()->where('item_id', '!=', $context['item']->id)->value('item_id');

    expect($adjustments->every(fn ($adjustment) => $adjustment->status === AdjustmentStatus::Posted))->toBeTrue()
        ->and((string) InventoryBalance::query()->where('warehouse_id', $context['warehouse']->id)->where('item_id', $context['item']->id)->value('on_hand_quantity'))->toBe('98.0000')
        ->and((string) InventoryBalance::query()->where('warehouse_id', $context['warehouse']->id)->where('item_id', $secondItemId)->value('on_hand_quantity'))->toBe('97.0000');
});

it('renders adjustment and count detail screens and starts a count from the UI', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $adjustment = $this->makeStockAdjustment($context, '5.0000');
    $count = $this->makeStockCount($context);

    $this->actingAs($context['warehouse_manager']);

    $this->get(route('stocktaking.adjustments.show', $adjustment))
        ->assertOk()
        ->assertSee($adjustment->document_number);

    $this->get(route('stocktaking.adjustments.edit', $adjustment))
        ->assertOk();

    $this->get(route('stocktaking.counts.show', $count))
        ->assertOk()
        ->assertSee($count->document_number);

    $this->get(route('stocktaking.counts.edit', $count))
        ->assertOk();

    Livewire::test(CountShow::class, ['count' => $count])
        ->call('start')
        ->assertHasNoErrors()
        ->assertSee($context['item']->name)
        ->set('lineSearch', $context['item']->code)
        ->assertSee($context['item']->name)
        ->set('lineSearch', 'no-matching-stock-line')
        ->assertDontSee($context['item']->name)
        ->set('lineSearch', '')
        ->set('linePerPage', '10')
        ->set('varianceSearch', $context['item']->code)
        ->assertSee($context['item']->name)
        ->set('varianceSearch', 'no-matching-variance')
        ->assertSee('No variances match your search.')
        ->set('varianceSearch', '')
        ->set('variancePerPage', '25')
        ->assertHasNoErrors();

    expect($count->refresh()->status)->toBe(CountStatus::Counting)
        ->and($count->items()->count())->toBe(1);
});

it('lists every accessible active warehouse on the new count form', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $secondWarehouse = Warehouse::factory()
        ->forBusinessUnit($context['business_unit'])
        ->create();

    $this->grantStocktakingWarehouseAccess($context['warehouse_manager'], $secondWarehouse);

    $inaccessibleWarehouse = Warehouse::factory()
        ->forBusinessUnit($context['business_unit'])
        ->create();

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(CountForm::class)
        ->assertSee($context['warehouse']->code)
        ->assertSee($secondWarehouse->code)
        ->assertDontSee($inaccessibleWarehouse->code);
});

it('keeps the current warehouse selectable when editing a deactivated warehouse', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = $this->makeStockCount($context);

    $context['warehouse']->forceFill(['is_active' => false])->save();

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(CountForm::class, ['count' => $count])
        ->assertSee($context['warehouse']->code)
        ->assertDontSee('All warehouses (one count per warehouse)');
});

it('creates one draft count per accessible warehouse when all warehouses is selected', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');

    $secondWarehouse = Warehouse::factory()
        ->forBusinessUnit($context['business_unit'])
        ->create();

    $this->grantStocktakingWarehouseAccess($context['warehouse_manager'], $secondWarehouse);

    Warehouse::factory()
        ->forBusinessUnit($context['business_unit'])
        ->create();

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(CountForm::class)
        ->assertSee('All warehouses (one count per warehouse)')
        ->set('form.warehouse_id', 'all')
        ->set('form.count_type', CountType::Cycle->value)
        ->set('form.scope_description', 'All warehouse cycle count')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('stocktaking.counts.index'));

    $counts = StockCount::query()->get();

    expect($counts)->toHaveCount(2)
        ->and($counts->pluck('warehouse_id')->all())->toEqualCanonicalizing([
            $context['warehouse']->id,
            $secondWarehouse->id,
        ])
        ->and($counts->pluck('status')->unique()->values()->all())->toBe([CountStatus::Draft]);
});
