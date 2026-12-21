<?php

use App\Domain\Receiving\Models\GoodsReceivedNote;
use App\Domain\Receiving\Models\SupplierReturn;
use App\Domain\Receiving\Services\GoodsReceivedNoteService;
use App\Enums\GoodsReceivedNoteStatus;
use App\Enums\ReceiptStatus;
use App\Enums\ReturnStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seedReceiving();
});

it('lists and creates receipt advices and verifies them through mobile API', function (): void {
    $context = $this->makeReceivingContext();
    $actor = $this->receivingActor('Store Officer');
    $this->grantWarehouseAccess($actor, $context['warehouse']);
    $token = $actor->createToken('mobile')->plainTextToken;

    $options = $this->withToken($token)
        ->getJson('/api/v1/receipt-advices/options')
        ->assertOk()
        ->assertJsonStructure(['warehouses', 'suppliers', 'purchase_orders']);

    $poId = $options->json('purchase_orders.0.id');
    $poItemId = $options->json('purchase_orders.0.lines.0.id');

    $created = $this->withToken($token)
        ->postJson('/api/v1/receipt-advices', [
            'purchase_order_id' => $poId,
            'delivery_note_number' => 'DN-1',
            'items' => [[
                'purchase_order_item_id' => $poItemId,
                'expected_quantity' => '5',
                'delivered_quantity' => '5',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', ReceiptStatus::Draft->value);

    $sraId = $created->json('id');

    $this->withToken($token)
        ->getJson('/api/v1/receipt-advices?status=draft&search='.urlencode($created->json('document_number')))
        ->assertOk()
        ->assertJsonPath('data.0.id', $sraId);

    $this->withToken($token)
        ->postJson("/api/v1/receipt-advices/{$sraId}/submit")
        ->assertOk()
        ->assertJsonPath('status', ReceiptStatus::PendingVerification->value);

    $sraItemId = $created->json('items.0.id');

    $this->withToken($token)
        ->postJson("/api/v1/receipt-advices/{$sraId}/verify", [
            'items' => [[
                'sra_item_id' => $sraItemId,
                'verified_quantity' => '5',
                'damaged_quantity' => '0',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', ReceiptStatus::Verified->value)
        ->assertJsonPath('can_create_grn', true);
});

it('creates, posts and reverses a GRN through mobile API', function (): void {
    $context = $this->makeReceivingContext();
    $actor = $this->receivingActor('Store Officer');
    $this->grantWarehouseAccess($actor, $context['warehouse']);
    $sra = $this->makeReceiptAdvice($context['order_item'], $actor, '5.0000', '5.0000');
    $sra = $this->submitReceiptAdvice($sra, $actor);
    $this->verifyReceiptAdvice($sra->fresh(), $actor, '5.0000', '0');

    $token = $actor->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/goods-received-notes/options')
        ->assertOk()
        ->assertJsonPath('sras.0.id', $sra->id);

    $created = $this->withToken($token)
        ->postJson('/api/v1/goods-received-notes', [
            'sra_id' => $sra->id,
            'received_date' => now()->toDateString(),
        ])
        ->assertCreated()
        ->assertJsonPath('status', GoodsReceivedNoteStatus::Draft->value);

    $grnId = $created->json('id');

    $this->withToken($token)
        ->postJson("/api/v1/goods-received-notes/{$grnId}/post")
        ->assertOk()
        ->assertJsonPath('status', GoodsReceivedNoteStatus::Posted->value);

    $manager = $this->receivingActor('Inventory Officer');
    $this->grantWarehouseAccess($manager, $context['warehouse']);
    $managerToken = $manager->createToken('mobile')->plainTextToken;

    $this->app['auth']->forgetGuards();

    $this->withToken($managerToken)
        ->postJson("/api/v1/goods-received-notes/{$grnId}/reverse", ['reason' => 'Posted in error'])
        ->assertOk()
        ->assertJsonPath('status', GoodsReceivedNoteStatus::Reversed->value);

    expect(GoodsReceivedNote::query()->whereKey($grnId)->value('status'))
        ->toBe(GoodsReceivedNoteStatus::Reversed);
});

it('starts and records a quality inspection through mobile API', function (): void {
    $context = $this->makeReceivingContext();
    $context['item']->update(['requires_quality_inspection' => true]);

    $officer = $this->receivingActor('Store Officer');
    $this->grantWarehouseAccess($officer, $context['warehouse']);
    $sra = $this->makeReceiptAdvice($context['order_item'], $officer, '10.0000', '10.0000');
    $sra = $this->submitReceiptAdvice($sra, $officer);
    $this->verifyReceiptAdvice($sra->fresh(), $officer);

    expect($sra->fresh()->status)->toBe(ReceiptStatus::PendingInspection);

    $inspector = $this->receivingActor('Quality Inspector');
    $this->grantWarehouseAccess($inspector, $context['warehouse']);
    $inspectorToken = $inspector->createToken('mobile')->plainTextToken;

    $this->app['auth']->forgetGuards();

    $this->withToken($inspectorToken)
        ->postJson("/api/v1/receipt-advices/{$sra->id}/start-inspection")
        ->assertOk()
        ->assertJsonCount(1, 'inspections');

    $sraItemId = $sra->fresh()->items()->firstOrFail()->id;

    $this->withToken($inspectorToken)
        ->postJson("/api/v1/receipt-advices/{$sra->id}/record-inspection", [
            'summary' => 'All units passed inspection.',
            'items' => [[
                'sra_item_id' => $sraItemId,
                'inspected_quantity' => '10',
                'accepted_quantity' => '10',
                'rejected_quantity' => '0',
                'quarantined_quantity' => '0',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', ReceiptStatus::Inspected->value)
        ->assertJsonPath('inspections.0.status', 'passed')
        ->assertJsonPath('inspections.0.items.0.accepted_quantity', '10.0000');
});

it('creates and posts a supplier return through mobile API', function (): void {
    $context = $this->makeReceivingContext();
    $actor = $this->receivingActor('Store Officer');
    $this->grantWarehouseAccess($actor, $context['warehouse']);
    $sra = $this->makeReceiptAdvice($context['order_item'], $actor, '5.0000', '5.0000');
    $sra = $this->submitReceiptAdvice($sra, $actor);
    $this->verifyReceiptAdvice($sra->fresh(), $actor, '5.0000', '0');
    $grn = app(GoodsReceivedNoteService::class)->createFromSra($sra->fresh(), $actor);
    $grn = app(GoodsReceivedNoteService::class)->post($grn, $actor);
    $grn->load('items');

    $token = $actor->createToken('mobile')->plainTextToken;

    $options = $this->withToken($token)
        ->getJson('/api/v1/supplier-returns/options')
        ->assertOk();
    $grnOption = collect($options->json('grns'))->firstWhere('id', $grn->id);
    expect($grnOption)->not->toBeNull();

    $created = $this->withToken($token)
        ->postJson('/api/v1/supplier-returns', [
            'supplier_id' => $context['supplier']->id,
            'warehouse_id' => $context['warehouse']->id,
            'grn_id' => $grn->id,
            'reason' => 'Damaged items',
            'items' => [[
                'grn_item_id' => $grn->items->first()->id,
                'item_id' => $context['item']->id,
                'unit_of_measure_id' => $context['unit']->id,
                'quantity' => '1',
                'unit_cost' => '1500.0000',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', ReturnStatus::Draft->value);

    $returnId = $created->json('id');

    $this->withToken($token)
        ->postJson("/api/v1/supplier-returns/{$returnId}/post")
        ->assertOk()
        ->assertJsonPath('status', ReturnStatus::Posted->value);

    expect(SupplierReturn::query()->whereKey($returnId)->exists())->toBeTrue();
});
