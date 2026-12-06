<?php

use App\Domain\Administration\Services\SystemSettingService;
use App\Domain\Notifications\NotificationCategory;
use App\Models\User;
use Tests\Concerns\BuildsInventoryFixtures;

uses(BuildsInventoryFixtures::class);

beforeEach(function () {
    $this->seedInventory();
});

it('alerts warehouse users when an issue crosses the reorder level', function () {
    $context = $this->makeInventoryContext();
    $context['item']->update(['reorder_level' => '5.0000', 'minimum_stock' => '2.0000']);

    $manager = User::factory()->withRole('System Administrator')->create();

    $this->receiveStock($context, '8.0000');

    expect($manager->notifications()->count())->toBe(0);

    $this->issueStock($context, '4.0000');

    expect($manager->fresh()->notifications()->count())->toBe(1);

    $data = $manager->notifications()->sole()->data;

    expect($data['type'])->toBe('low_stock')
        ->and($data['category'])->toBe(NotificationCategory::INVENTORY)
        ->and($data['item_id'])->toBe($context['item']->id)
        ->and($data['warehouse_id'])->toBe($context['warehouse']->id)
        ->and($data['url'])->toBe(route('inventory.balances.index'));
});

it('does not alert while stock remains above the reorder level', function () {
    $context = $this->makeInventoryContext();
    $context['item']->update(['reorder_level' => '3.0000']);

    $manager = User::factory()->withRole('System Administrator')->create();

    $this->receiveStock($context, '8.0000');
    $this->issueStock($context, '2.0000');

    expect($manager->fresh()->notifications()->count())->toBe(0);
});

it('does not repeat the same low stock alert on the same day', function () {
    $context = $this->makeInventoryContext();
    $context['item']->update(['reorder_level' => '5.0000']);

    $manager = User::factory()->withRole('System Administrator')->create();

    $this->receiveStock($context, '8.0000');
    $this->issueStock($context, '4.0000');

    $this->receiveStock($context, '8.0000');
    $this->issueStock($context, '4.0000');

    expect($manager->fresh()->notifications()->count())->toBe(1);
});

it('respects the low stock notification setting', function () {
    app(SystemSettingService::class)->set('inventory.low_stock_notification', '0', 'inventory', 'boolean');

    $context = $this->makeInventoryContext();
    $context['item']->update(['reorder_level' => '5.0000']);

    $manager = User::factory()->withRole('System Administrator')->create();

    $this->receiveStock($context, '8.0000');
    $this->issueStock($context, '4.0000');

    expect($manager->fresh()->notifications()->count())->toBe(0);
});
