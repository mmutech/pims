<?php

use App\Domain\Catalog\Models\Item;
use App\Domain\Catalog\Models\UnitOfMeasure;
use App\Domain\Organization\Models\BusinessUnit;
use App\Livewire\Procurement\Orders\Form as OrderForm;
use App\Livewire\Procurement\Requisitions\Form as RequisitionForm;
use App\Livewire\Procurement\Rfqs\Form as RfqForm;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seedProcurement();

    $this->businessUnit = BusinessUnit::factory()->create();
    $this->department = $this->makeDepartment();
    $this->unit = UnitOfMeasure::factory()->create();
    $this->item = Item::factory()->create([
        'base_unit_of_measure_id' => $this->unit->id,
        'standard_cost' => '1500.0000',
    ]);

    $this->actingAs(User::factory()->withRole('Super Administrator')->create());
});

it('searches and selects items on procurement line forms', function () {
    Livewire::test(RequisitionForm::class)
        ->assertSee('Search and select an item')
        ->call('startSearching', 0)
        ->set('itemSearch', $this->item->name)
        ->assertSee($this->item->code)
        ->assertSee($this->item->name)
        ->call('chooseItem', 0, $this->item->id)
        ->assertSet('items.0.item_id', (string) $this->item->id)
        ->assertSet('items.0.unit_of_measure_id', (string) $this->unit->id)
        ->assertSet('items.0.estimated_unit_price', '1500.0000')
        ->assertSee('Change item');

    Livewire::test(RfqForm::class)
        ->assertSee('Search and select an item')
        ->call('startSearching', 0)
        ->set('itemSearch', $this->item->code)
        ->assertSee($this->item->name)
        ->call('chooseItem', 0, $this->item->id)
        ->assertSet('items.0.item_id', (string) $this->item->id)
        ->assertSet('items.0.unit_of_measure_id', (string) $this->unit->id)
        ->assertSee('Change item');

    Livewire::test(OrderForm::class)
        ->assertSee('Search and select an item')
        ->call('startSearching', 0)
        ->set('itemSearch', $this->item->code)
        ->assertSee($this->item->name)
        ->call('chooseItem', 0, $this->item->id)
        ->assertSet('items.0.item_id', (string) $this->item->id)
        ->assertSet('items.0.unit_of_measure_id', (string) $this->unit->id)
        ->assertSet('items.0.unit_price', '1500.0000')
        ->assertSee('Change item');
});
