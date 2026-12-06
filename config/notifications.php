<?php

use App\Domain\Distribution\Models\MaterialRequisition;
use App\Domain\Distribution\Models\MaterialReturn;
use App\Domain\Distribution\Models\StockIssue;
use App\Domain\Distribution\Models\StockTransfer;
use App\Domain\Procurement\Models\PurchaseOrder;
use App\Domain\Procurement\Models\PurchaseOrderAmendment;
use App\Domain\Procurement\Models\PurchaseRequisition;
use App\Domain\Procurement\Models\QuotationEvaluation;
use App\Domain\Procurement\Models\RequestForQuotation;
use App\Domain\Procurement\Models\SupplierQuotation;
use App\Domain\Receiving\Models\GoodsReceivedNote;
use App\Domain\Receiving\Models\StoreReceiptAdvice;
use App\Domain\Receiving\Models\SupplierReturn;
use App\Domain\Stocktaking\Models\StockAdjustment;
use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Models\StockReconciliation;
use App\Domain\Supplier\Models\Supplier;

return [
    /*
    |--------------------------------------------------------------------------
    | Document lifecycle notifications
    |--------------------------------------------------------------------------
    |
    | Each entry listens for a status transition on the model and notifies the
    | document owner. Approval decisions (approved/rejected/returned) are left
    | to the approval notifications so the requester is not told twice.
    |
    */
    'lifecycle' => [
        PurchaseRequisition::class => [
            'label' => 'purchase requisition',
            'owner' => ['requested_by', 'created_by'],
            'route' => 'procurement.requisitions.show',
            'statuses' => ['submitted', 'converted'],
            'status_labels' => ['submitted' => 'Submitted', 'converted' => 'Converted'],
            'icon' => 'clipboard-document-list',
        ],
        PurchaseOrder::class => [
            'label' => 'purchase order',
            'owner' => ['created_by'],
            'route' => 'procurement.orders.show',
            'statuses' => ['pending_approval', 'closed'],
            'status_labels' => ['pending_approval' => 'Submitted for approval', 'closed' => 'Closed'],
            'icon' => 'shopping-cart',
        ],
        RequestForQuotation::class => [
            'label' => 'request for quotation',
            'owner' => ['created_by'],
            'route' => 'procurement.rfqs.show',
            'statuses' => ['issued', 'closed', 'awarded', 'cancelled'],
            'icon' => 'document-magnifying-glass',
        ],
        SupplierQuotation::class => [
            'label' => 'supplier quotation',
            'owner' => ['created_by'],
            'route' => 'procurement.quotations.show',
            'statuses' => ['submitted', 'withdrawn', 'accepted', 'rejected'],
            'icon' => 'receipt-percent',
        ],
        QuotationEvaluation::class => [
            'label' => 'quotation evaluation',
            'owner' => ['created_by'],
            'route' => 'procurement.evaluations.show',
            'statuses' => ['pending_approval'],
            'status_labels' => ['pending_approval' => 'Submitted for approval'],
            'icon' => 'document-check',
        ],
        PurchaseOrderAmendment::class => [
            'label' => 'purchase order amendment',
            'owner' => ['requested_by'],
            'route' => null,
            'statuses' => ['pending_approval'],
            'status_labels' => ['pending_approval' => 'Submitted for approval'],
            'icon' => 'pencil-square',
        ],
        StoreReceiptAdvice::class => [
            'label' => 'store receipt advice',
            'owner' => ['received_by'],
            'route' => 'receiving.sra.show',
            'statuses' => ['pending_verification', 'verified', 'pending_inspection', 'inspected', 'cancelled'],
            'status_labels' => [
                'pending_verification' => 'Submitted',
                'verified' => 'Verified',
                'pending_inspection' => 'Sent for inspection',
                'inspected' => 'Inspected',
                'cancelled' => 'Cancelled',
            ],
            'icon' => 'inbox-arrow-down',
        ],
        GoodsReceivedNote::class => [
            'label' => 'goods received note',
            'owner' => ['created_by'],
            'route' => 'receiving.grn.show',
            'statuses' => ['posted', 'reversed', 'cancelled'],
            'icon' => 'document-check',
        ],
        SupplierReturn::class => [
            'label' => 'supplier return',
            'owner' => ['created_by'],
            'route' => 'receiving.returns.show',
            'statuses' => ['posted', 'rejected', 'cancelled'],
            'icon' => 'arrow-uturn-left',
        ],
        MaterialRequisition::class => [
            'label' => 'material requisition',
            'owner' => ['requested_by', 'created_by'],
            'route' => 'distribution.requisitions.show',
            'statuses' => ['submitted', 'reserved', 'partially_issued', 'issued', 'acknowledged', 'closed'],
            'status_labels' => ['submitted' => 'Submitted'],
            'icon' => 'clipboard-document-list',
        ],
        StockIssue::class => [
            'label' => 'stock issue',
            'owner' => ['created_by', 'issued_by'],
            'route' => 'distribution.issues.show',
            'statuses' => ['posted', 'reversed', 'cancelled'],
            'icon' => 'arrow-up-tray',
        ],
        StockTransfer::class => [
            'label' => 'stock transfer',
            'owner' => ['requested_by', 'created_by'],
            'route' => 'distribution.transfers.show',
            'statuses' => ['pending_approval', 'in_transit', 'completed'],
            'status_labels' => [
                'pending_approval' => 'Submitted for approval',
                'in_transit' => 'Dispatched',
                'completed' => 'Received',
            ],
            'icon' => 'arrows-right-left',
        ],
        MaterialReturn::class => [
            'label' => 'material return',
            'owner' => ['created_by'],
            'route' => 'distribution.returns.show',
            'statuses' => ['assessed', 'posted', 'rejected', 'cancelled'],
            'icon' => 'arrow-uturn-left',
        ],
        StockAdjustment::class => [
            'label' => 'stock adjustment',
            'owner' => ['created_by'],
            'route' => 'stocktaking.adjustments.show',
            'statuses' => ['pending_approval', 'posted', 'reversed'],
            'status_labels' => ['pending_approval' => 'Submitted for approval'],
            'icon' => 'adjustments-horizontal',
        ],
        StockCount::class => [
            'label' => 'stock count',
            'owner' => ['created_by'],
            'route' => 'stocktaking.counts.show',
            'statuses' => ['completed', 'cancelled'],
            'icon' => 'clipboard-document-check',
        ],
        StockReconciliation::class => [
            'label' => 'stock reconciliation',
            'owner' => ['prepared_by'],
            'route' => 'stocktaking.reconciliations.index',
            'route_parameter' => false,
            'statuses' => ['approved', 'posted'],
            'icon' => 'calculator',
        ],
        Supplier::class => [
            'label' => 'supplier',
            'number' => 'code',
            'owner' => ['created_by'],
            'route' => 'suppliers.show',
            'statuses' => ['active', 'suspended', 'blacklisted', 'inactive'],
            'status_labels' => [
                'active' => 'Approved',
                'suspended' => 'Suspended',
                'blacklisted' => 'Blacklisted',
                'inactive' => 'Deactivated',
            ],
            'icon' => 'truck',
        ],
    ],
];
