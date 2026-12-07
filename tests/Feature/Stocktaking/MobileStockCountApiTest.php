<?php

use App\Domain\Stocktaking\Services\StockCountService;
use App\Domain\Warehouse\Models\Warehouse;
use App\DTOs\Stocktaking\StockCountData;
use App\DTOs\Stocktaking\StockCountScopeData;
use App\Enums\CountType;
use App\Models\User;

it('issues and revokes a mobile token for an active verified user', function () {
    $user = User::factory()->create(['password' => 'password']);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

    $token = $response->json('token');

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('id', $user->id);

    $this->withToken($token)
        ->deleteJson('/api/v1/logout')
        ->assertOk();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'tokenable_id' => $user->id,
        'name' => 'mobile',
    ]);
});

it('lists authorized counts and starts a count through the stocktaking service', function () {
    $context = $this->makeStocktakingContext(stock: '40.0000');
    $count = $this->makeStockCount($context);
    $token = $context['store_officer']->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/stock-counts')
        ->assertOk()
        ->assertJsonPath('data.0.id', $count->id)
        ->assertJsonPath('data.0.status', 'draft')
        ->assertJsonPath('data.0.can_start', true);

    $this->withToken($token)
        ->postJson("/api/v1/stock-counts/{$count->id}/start")
        ->assertOk()
        ->assertJsonPath('status', 'counting')
        ->assertJsonPath('can_start', false)
        ->assertJsonPath('items', [])
        ->assertJsonPath('items_meta.total', 0);
});

it('records physical quantities and keeps blind count expectations hidden', function () {
    $context = $this->makeStocktakingContext(stock: '40.0000');
    $count = app(StockCountService::class)
        ->start($this->makeStockCount($context, CountType::Blind), $context['store_officer']);
    $item = $count->items()->firstOrFail();
    $token = $context['store_officer']->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}")
        ->assertOk()
        ->assertJsonPath('items', [])
        ->assertJsonPath('items_meta.total', 0);

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}?items_search=".urlencode($context['item']->code))
        ->assertOk()
        ->assertJsonPath('items.0.expected_quantity', null)
        ->assertJsonMissingPath('items.0.system_quantity');

    $this->withToken($token)
        ->postJson("/api/v1/stock-counts/{$count->id}/entries?items_search=".urlencode($context['item']->code), [
            'entries' => [[
                'stock_count_item_id' => $item->id,
                'counted_quantity' => '38.5',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'variance_review')
        ->assertJsonPath('items.0.counted_quantity', '38.5000')
        ->assertJsonPath('items.0.expected_quantity', null);
});

it('searches count items by item name or code', function () {
    $context = $this->makeStocktakingContext(stock: '40.0000');
    $count = app(StockCountService::class)
        ->start($this->makeStockCount($context), $context['store_officer']);
    $token = $context['store_officer']->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}?items_search=".urlencode($context['item']->code))
        ->assertOk()
        ->assertJsonPath('items_meta.total', 1)
        ->assertJsonPath('items.0.item_code', $context['item']->code);

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}?items_search=".urlencode($context['item']->name))
        ->assertOk()
        ->assertJsonPath('items_meta.total', 1)
        ->assertJsonPath('items.0.item_name', $context['item']->name);

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}?items_search=not-a-matching-item")
        ->assertOk()
        ->assertJsonPath('items_meta.total', 0)
        ->assertJsonPath('items', []);
});

it('rejects invalid quantities and mobile sign-in for unavailable accounts', function () {
    $context = $this->makeStocktakingContext(stock: '40.0000');
    $count = app(StockCountService::class)
        ->start($this->makeStockCount($context), $context['store_officer']);
    $item = $count->items()->firstOrFail();
    $token = $context['store_officer']->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->postJson("/api/v1/stock-counts/{$count->id}/entries", [
            'entries' => [[
                'stock_count_item_id' => $item->id,
                'counted_quantity' => '1.23456',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entries.0.counted_quantity');

    $inactive = User::factory()->inactive()->create(['password' => 'password']);
    $this->postJson('/api/v1/login', [
        'email' => $inactive->email,
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('denies stock counts outside the signed-in user warehouse scope', function () {
    $context = $this->makeStocktakingContext(stock: '40.0000');
    $otherWarehouse = Warehouse::factory()
        ->forBusinessUnit($context['business_unit'])
        ->create();
    $count = app(StockCountService::class)->create(new StockCountData(
        warehouseId: $otherWarehouse->id,
        countType: CountType::Cycle,
        scopeDescription: 'Count in another warehouse.',
        scopes: [new StockCountScopeData],
    ), $context['controller']);
    $token = $context['store_officer']->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson("/api/v1/stock-counts/{$count->id}")
        ->assertForbidden();
});
