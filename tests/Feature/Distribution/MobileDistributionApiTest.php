<?php

use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\StockTransfer;
use App\Domain\Distribution\Services\MaterialRequisitionService;
use App\Domain\Organization\Models\Department;
use App\Models\User;

it('runs the requisition, issue, acknowledgement and return flow through the mobile API', function () {
    $context = $this->makeDistributionContext(stock: '100.0000');
    $this->grantWarehouseAccess($context['requester'], $context['warehouse']);
    $requesterToken = $context['requester']->createToken('mobile')->plainTextToken;
    $inventoryToken = $context['warehouse_manager']->createToken('mobile')->plainTextToken;
    $storeToken = $context['store_officer']->createToken('mobile')->plainTextToken;

    $this->withToken($requesterToken)
        ->getJson('/api/v1/material-requisitions/options')
        ->assertOk()
        ->assertJsonPath('priorities.1.value', 'normal')
        ->assertJsonPath('default_department_id', $context['department']->id)
        ->assertJsonPath('default_department.name', $context['department']->name)
        ->assertJsonCount(1, 'departments')
        ->assertJsonCount(0, 'warehouses');

    $requiredBy = now()->addWeek()->toDateString();
    $otherDepartment = Department::factory()->create();

    $created = $this->withToken($requesterToken)
        ->postJson('/api/v1/material-requisitions', [
            'requesting_department_id' => $otherDepartment->id,
            'purpose' => 'Repair the feeder pillar on site.',
            'required_by' => $requiredBy,
            'priority' => 'normal',
            'items' => [[
                'item_id' => $context['item']->id,
                'unit_of_measure_id' => $context['unit']->id,
                'requested_quantity' => '10',
                'notes' => 'First batch.',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('required_by', $requiredBy)
        ->assertJsonPath('requesting_department.id', $context['department']->id)
        ->assertJsonPath('destination_warehouse', null)
        ->assertJsonPath('can_view_destination_warehouse', false)
        ->assertJsonPath('can_assign_warehouse', false)
        ->assertJsonPath('can_submit', true)
        ->assertJsonPath('can_update', true);

    $requisitionId = $created->json('id');

    $this->withToken($requesterToken)
        ->getJson('/api/v1/material-requisitions?status=draft&search='.urlencode($created->json('document_number')))
        ->assertOk()
        ->assertJsonPath('data.0.id', $requisitionId)
        ->assertJsonPath('data.0.destination_warehouse', null)
        ->assertJsonPath('data.0.item_count', 1);

    $this->withToken($requesterToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/submit")
        ->assertOk()
        ->assertJsonPath('status', 'submitted');

    $this->app['auth']->forgetGuards();

    $this->withToken($requesterToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/assign-warehouse", [
            'destination_warehouse_id' => $context['warehouse']->id,
        ])
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken($inventoryToken)
        ->getJson("/api/v1/material-requisitions/{$requisitionId}")
        ->assertOk()
        ->assertJsonPath('status', 'submitted')
        ->assertJsonPath('can_view_destination_warehouse', true)
        ->assertJsonPath('can_assign_warehouse', true)
        ->assertJsonPath('can_reserve', false)
        ->assertJsonPath('available_destinations.0.warehouse_id', $context['warehouse']->id)
        ->assertJsonPath('available_destinations.0.fulfillment_status', 'full');

    $this->withToken($inventoryToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/assign-warehouse", [
            'destination_warehouse_id' => $context['warehouse']->id,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'submitted')
        ->assertJsonPath('destination_warehouse.id', $context['warehouse']->id)
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonPath('can_reserve', false)
        ->assertJsonPath('can_create_issue', false)
        ->assertJsonPath('items.0.reserved_quantity', '10.0000');

    $this->approveDocument(
        MaterialRequisition::query()->findOrFail($requisitionId),
        $context['warehouse_manager'],
    );

    $this->app['auth']->forgetGuards();

    $detail = $this->withToken($inventoryToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/reserve")
        ->assertOk()
        ->assertJsonPath('status', 'approved')
        ->assertJsonPath('destination_warehouse.id', $context['warehouse']->id)
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonPath('can_reserve', false)
        ->assertJsonPath('can_create_issue', true);

    $issueId = $detail->json('issues.0.id');

    expect($issueId)->not->toBeNull();

    $this->app['auth']->forgetGuards();

    $this->withToken($storeToken)
        ->getJson("/api/v1/material-requisitions/{$requisitionId}")
        ->assertOk()
        ->assertJsonPath('status', 'approved')
        ->assertJsonPath('destination_warehouse', null)
        ->assertJsonPath('can_view_destination_warehouse', false)
        ->assertJsonPath('can_assign_warehouse', false)
        ->assertJsonPath('can_reserve', false)
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonPath('items.0.outstanding_quantity', '10.0000');

    $this->withToken($storeToken)
        ->getJson("/api/v1/stock-issues/{$issueId}")
        ->assertOk()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('can_post', true)
        ->assertJsonPath('items.0.quantity', '10.0000');

    $this->withToken($storeToken)
        ->postJson("/api/v1/stock-issues/{$issueId}/post")
        ->assertOk()
        ->assertJsonPath('status', 'posted')
        ->assertJsonPath('acknowledged', false)
        ->assertJsonPath('can_acknowledge', false);

    $requesterToken = $context['requester']->createToken('mobile-2')->plainTextToken;

    $this->app['auth']->forgetGuards();

    $this->withToken($requesterToken)
        ->getJson("/api/v1/stock-issues/{$issueId}")
        ->assertOk()
        ->assertJsonPath('can_acknowledge', true);

    $this->withToken($requesterToken)
        ->postJson("/api/v1/stock-issues/{$issueId}/acknowledge", [
            'comment' => 'Received in good order.',
        ])
        ->assertOk()
        ->assertJsonPath('acknowledged', true)
        ->assertJsonPath('acknowledgement.comment', 'Received in good order.');

    $returnLines = $this->withToken($requesterToken)
        ->getJson("/api/v1/stock-issues/{$issueId}/return-lines")
        ->assertOk()
        ->assertJsonPath('data.0.max_returnable', '10.0000');

    $returnLine = $returnLines->json('data.0');

    $return = $this->withToken($requesterToken)
        ->postJson('/api/v1/material-returns', [
            'return_type' => 'project',
            'warehouse_id' => $context['warehouse']->id,
            'original_issue_id' => $issueId,
            'reason' => 'Surplus material returned from site.',
            'items' => [[
                'item_id' => $returnLine['item_id'],
                'unit_of_measure_id' => $returnLine['unit_of_measure_id'],
                'returned_quantity' => '2',
                'condition' => 'good',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('original_issue.id', $issueId)
        ->assertJsonPath('items.0.returned_quantity', '2.0000');

    $returnId = $return->json('id');
    $returnItemId = $return->json('items.0.id');

    $this->app['auth']->forgetGuards();

    $this->withToken($storeToken)
        ->getJson("/api/v1/material-returns/{$returnId}")
        ->assertOk()
        ->assertJsonPath('can_assess', true)
        ->assertJsonPath('assessment_lines.0.material_return_item_id', $returnItemId);

    $this->withToken($storeToken)
        ->postJson("/api/v1/material-returns/{$returnId}/assess", [
            'items' => [[
                'material_return_item_id' => $returnItemId,
                'condition' => 'good',
                'disposition' => 'return_to_stock',
                'accepted_quantity' => '2',
                'rejected_quantity' => '0',
                'findings' => 'No visible damage.',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'assessed')
        ->assertJsonPath('can_post', true)
        ->assertJsonPath('items.0.assessment.disposition', 'return_to_stock');

    $this->withToken($storeToken)
        ->postJson("/api/v1/material-returns/{$returnId}/post")
        ->assertOk()
        ->assertJsonPath('status', 'posted')
        ->assertJsonPath('can_cancel', false);
});

it('assigns multiple destination warehouses with per-item quantities and auto-creates a draft issue for each through the mobile API', function () {
    $context = $this->makeDistributionContext(stock: '4.0000');

    $this->receiveStock([
        'item' => $context['item'],
        'unit' => $context['unit'],
        'warehouse' => $context['destination_warehouse'],
        'dimension' => $context['destination_dimension'],
        'actor' => $context['store_officer'],
    ], '6.0000');

    $requisition = $this->makeMaterialRequisition($context, '7.0000', ['destination_warehouse_id' => null]);
    app(MaterialRequisitionService::class)->submit($requisition, $context['requester']);

    $inventoryToken = $context['warehouse_manager']->createToken('mobile')->plainTextToken;
    $this->app['auth']->forgetGuards();

    $detail = $this->withToken($inventoryToken)
        ->getJson("/api/v1/material-requisitions/{$requisition->id}")
        ->assertOk()
        ->assertJsonPath('status', 'submitted')
        ->assertJsonPath('can_assign_warehouse', true)
        ->assertJsonPath('can_reserve', false);

    $availableWarehouseIds = collect($detail->json('available_destinations'))
        ->pluck('warehouse_id')
        ->all();

    expect($availableWarehouseIds)
        ->toContain($context['warehouse']->id)
        ->toContain($context['destination_warehouse']->id);

    $itemId = $detail->json('items.0.id');

    $this->withToken($inventoryToken)
        ->postJson("/api/v1/material-requisitions/{$requisition->id}/assign-warehouse", [
            'destinations' => [
                [
                    'warehouse_id' => $context['warehouse']->id,
                    'items' => [[
                        'material_requisition_item_id' => $itemId,
                        'quantity' => '3',
                    ]],
                ],
                [
                    'warehouse_id' => $context['destination_warehouse']->id,
                    'items' => [[
                        'material_requisition_item_id' => $itemId,
                        'quantity' => '4',
                    ]],
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'submitted')
        ->assertJsonPath('destination_warehouse', null)
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonCount(2, 'destinations')
        ->assertJsonCount(0, 'issues')
        ->assertJsonPath('items.0.reserved_quantity', '7.0000');

    $this->approveDocument(
        MaterialRequisition::query()->findOrFail($requisition->id),
        $context['warehouse_manager'],
    );

    $this->app['auth']->forgetGuards();

    $this->withToken($inventoryToken)
        ->postJson("/api/v1/material-requisitions/{$requisition->id}/reserve")
        ->assertOk()
        ->assertJsonPath('status', 'approved')
        ->assertJsonPath('destination_warehouse', null)
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonCount(2, 'destinations')
        ->assertJsonCount(2, 'issues')
        ->assertJsonPath('items.0.reserved_quantity', '7.0000');

    $requisition->refresh()->load(['items', 'destinations', 'issues']);

    $destinationWarehouseIds = $requisition->destinations->pluck('warehouse_id')->sort()->values()->all();
    $issueWarehouseIds = $requisition->issues->pluck('warehouse_id')->sort()->values()->all();

    expect($requisition->destination_warehouse_id)->toBeNull()
        ->and($destinationWarehouseIds)->toBe([
            $context['warehouse']->id,
            $context['destination_warehouse']->id,
        ])
        ->and($issueWarehouseIds)->toBe($destinationWarehouseIds)
        ->and($requisition->issues->every(fn ($issue): bool => $issue->status->value === 'draft'))->toBeTrue()
        ->and($requisition->items->first()->reserved_quantity)->toBe('7.0000');
});

it('runs the stock transfer dispatch, receipt and discrepancy flow through the mobile API', function () {
    $context = $this->makeDistributionContext(stock: '100.0000');
    $storeToken = $context['store_officer']->createToken('mobile')->plainTextToken;
    $destinationToken = $context['destination_officer']->createToken('mobile')->plainTextToken;

    $this->withToken($storeToken)
        ->getJson('/api/v1/stock-transfers/options')
        ->assertOk()
        ->assertJsonCount(1, 'warehouses');

    $transfer = $this->withToken($storeToken)
        ->postJson('/api/v1/stock-transfers', [
            'source_warehouse_id' => $context['warehouse']->id,
            'destination_warehouse_id' => $context['destination_warehouse']->id,
            'reason' => 'Rebalance stock to the district store.',
            'required_by' => now()->addDays(3)->toDateString(),
            'items' => [[
                'item_id' => $context['item']->id,
                'unit_of_measure_id' => $context['unit']->id,
                'requested_quantity' => '20',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('can_submit', true);

    $transferId = $transfer->json('id');

    $this->withToken($storeToken)
        ->postJson("/api/v1/stock-transfers/{$transferId}/submit")
        ->assertOk()
        ->assertJsonPath('status', 'pending_approval');

    $this->approveDocument(
        StockTransfer::query()->findOrFail($transferId),
        $context['warehouse_manager'],
    );

    $detail = $this->withToken($storeToken)
        ->getJson("/api/v1/stock-transfers/{$transferId}")
        ->assertOk()
        ->assertJsonPath('status', 'approved')
        ->assertJsonPath('can_dispatch', true)
        ->assertJsonPath('items.0.approved_quantity', '20.0000')
        ->assertJsonPath('dispatch_lines.0.remaining', '20.0000');

    $transferItemId = $detail->json('items.0.id');

    $this->withToken($storeToken)
        ->postJson("/api/v1/stock-transfers/{$transferId}/dispatch", [
            'vehicle_number' => 'KCA 123X',
            'driver_name' => 'John Driver',
            'dispatched_at' => now()->toDateString(),
            'lines' => [[
                'stock_transfer_item_id' => $transferItemId,
                'quantity' => '20',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'in_transit')
        ->assertJsonPath('dispatches.0.vehicle_number', 'KCA 123X')
        ->assertJsonPath('dispatches.0.items.0.quantity', '20.0000');

    $this->app['auth']->forgetGuards();

    $receivable = $this->withToken($destinationToken)
        ->getJson("/api/v1/stock-transfers/{$transferId}")
        ->assertOk()
        ->assertJsonPath('status', 'in_transit')
        ->assertJsonPath('can_receive', true)
        ->assertJsonPath('receive_dispatches.0.lines.0.remaining', '20.0000');

    $dispatchId = $receivable->json('receive_dispatches.0.id');
    $dispatchItemId = $receivable->json('receive_dispatches.0.lines.0.dispatch_item_id');

    $received = $this->withToken($destinationToken)
        ->postJson("/api/v1/stock-transfers/{$transferId}/receive", [
            'dispatch_id' => $dispatchId,
            'received_at' => now()->toDateString(),
            'notes' => 'Two units missing and three damaged in transit.',
            'lines' => [[
                'dispatch_item_id' => $dispatchItemId,
                'received_quantity' => '15',
                'damaged_quantity' => '3',
                'missing_quantity' => '2',
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'partially_received')
        ->assertJsonPath('items.0.received_quantity', '15.0000')
        ->assertJsonPath('discrepancies.0.resolution', 'pending');

    expect($received->json('discrepancies'))->toHaveCount(2);

    $discrepancies = $received->json('discrepancies');

    foreach ($discrepancies as $discrepancy) {
        $resolved = $this->withToken($destinationToken)
            ->postJson("/api/v1/stock-transfers/{$transferId}/discrepancies/{$discrepancy['id']}/resolve", [
                'resolution' => 'write_off',
                'notes' => 'Accepted as a transit loss.',
            ])
            ->assertOk();

        $updated = collect($resolved->json('discrepancies'))->firstWhere('id', $discrepancy['id']);

        expect($updated['resolution'])->toBe('write_off');
    }

    $this->withToken($destinationToken)
        ->getJson("/api/v1/stock-transfers/{$transferId}")
        ->assertOk()
        ->assertJsonPath('status', 'completed')
        ->assertJsonPath('can_resolve_discrepancy', false);
});

it('enforces distribution permissions and payload validation on the mobile API', function () {
    $context = $this->makeDistributionContext(stock: '10.0000');
    $plainUser = User::factory()->create();
    $plainToken = $plainUser->createToken('mobile')->plainTextToken;
    $storeToken = $context['store_officer']->createToken('mobile')->plainTextToken;

    $this->withToken($plainToken)
        ->getJson('/api/v1/material-requisitions')
        ->assertForbidden();

    $this->withToken($plainToken)
        ->getJson('/api/v1/stock-issues')
        ->assertForbidden();

    $this->withToken($plainToken)
        ->getJson('/api/v1/stock-transfers')
        ->assertForbidden();

    $this->withToken($plainToken)
        ->getJson('/api/v1/material-returns')
        ->assertForbidden();

    $this->app['auth']->forgetGuards();

    $this->withToken($storeToken)
        ->postJson('/api/v1/material-requisitions', [
            'requesting_department_id' => $context['department']->id,
            'destination_warehouse_id' => $context['warehouse']->id,
            'purpose' => 'Invalid quantity check.',
            'priority' => 'normal',
            'items' => [[
                'item_id' => $context['item']->id,
                'unit_of_measure_id' => $context['unit']->id,
                'requested_quantity' => '1.23456',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.requested_quantity');

    $this->withToken($storeToken)
        ->postJson('/api/v1/stock-transfers', [
            'source_warehouse_id' => $context['warehouse']->id,
            'destination_warehouse_id' => $context['warehouse']->id,
            'reason' => 'Source and destination are the same.',
            'items' => [[
                'item_id' => $context['item']->id,
                'unit_of_measure_id' => $context['unit']->id,
                'requested_quantity' => '1',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('destination_warehouse_id');

    $this->withToken($storeToken)
        ->getJson('/api/v1/catalog/items?search='.urlencode($context['item']->code))
        ->assertOk()
        ->assertJsonPath('data.0.id', $context['item']->id)
        ->assertJsonPath('data.0.code', $context['item']->code);
});
