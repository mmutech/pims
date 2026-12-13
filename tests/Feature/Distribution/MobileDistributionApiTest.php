<?php

use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\StockTransfer;
use App\Models\User;

it('runs the requisition, issue, acknowledgement and return flow through the mobile API', function () {
    $context = $this->makeDistributionContext(stock: '100.0000');
    $this->grantWarehouseAccess($context['requester'], $context['warehouse']);
    $requesterToken = $context['requester']->createToken('mobile')->plainTextToken;
    $storeToken = $context['store_officer']->createToken('mobile')->plainTextToken;

    $this->withToken($requesterToken)
        ->getJson('/api/v1/material-requisitions/options')
        ->assertOk()
        ->assertJsonPath('priorities.1.value', 'normal')
        ->assertJsonCount(1, 'departments')
        ->assertJsonCount(1, 'warehouses');

    $created = $this->withToken($requesterToken)
        ->postJson('/api/v1/material-requisitions', [
            'requesting_department_id' => $context['department']->id,
            'destination_warehouse_id' => $context['warehouse']->id,
            'purpose' => 'Repair the feeder pillar on site.',
            'required_by' => now()->addWeek()->toDateString(),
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
        ->assertJsonPath('can_submit', true)
        ->assertJsonPath('can_update', true);

    $requisitionId = $created->json('id');

    $this->withToken($requesterToken)
        ->getJson('/api/v1/material-requisitions?status=draft&search='.urlencode($created->json('document_number')))
        ->assertOk()
        ->assertJsonPath('data.0.id', $requisitionId)
        ->assertJsonPath('data.0.item_count', 1);

    $this->withToken($requesterToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/submit")
        ->assertOk()
        ->assertJsonPath('status', 'submitted');

    $this->approveDocument(
        MaterialRequisition::query()->findOrFail($requisitionId),
        $context['warehouse_manager'],
    );

    $this->app['auth']->forgetGuards();

    $this->withToken($storeToken)
        ->getJson("/api/v1/material-requisitions/{$requisitionId}")
        ->assertOk()
        ->assertJsonPath('status', 'approved')
        ->assertJsonPath('can_reserve', true)
        ->assertJsonPath('items.0.outstanding_quantity', '10.0000');

    $this->withToken($storeToken)
        ->postJson("/api/v1/material-requisitions/{$requisitionId}/reserve")
        ->assertOk()
        ->assertJsonPath('status', 'reserved')
        ->assertJsonPath('has_open_reservation', true)
        ->assertJsonPath('can_create_issue', true);

    $options = $this->withToken($storeToken)
        ->getJson('/api/v1/stock-issues/create-options')
        ->assertOk()
        ->assertJsonPath('data.0.id', $requisitionId)
        ->assertJsonPath('data.0.lines.0.outstanding_quantity', '10.0000');

    $line = $options->json('data.0.lines.0');

    $issue = $this->withToken($storeToken)
        ->postJson('/api/v1/stock-issues', [
            'material_requisition_id' => $requisitionId,
            'issue_date' => now()->toDateString(),
            'items' => [[
                'material_requisition_item_id' => $line['material_requisition_item_id'],
                'stock_reservation_item_id' => $line['stock_reservation_item_id'],
                'quantity' => '5',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('can_post', true)
        ->assertJsonPath('items.0.quantity', '5.0000');

    $issueId = $issue->json('id');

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
        ->assertJsonPath('data.0.max_returnable', '5.0000');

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
