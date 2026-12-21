<?php

namespace App\Http\Controllers\Api\Mobile\Concerns;

use App\Domain\Receiving\Models\DeliveryVerification;
use App\Domain\Receiving\Models\GoodsReceivedNote;
use App\Domain\Receiving\Models\QualityInspection;
use App\Domain\Receiving\Models\StoreReceiptAdvice;
use App\Domain\Receiving\Models\SupplierReturn;
use App\Enums\InspectionFindingSeverity;
use App\Enums\InspectionFindingType;
use App\Enums\InspectionMethod;
use App\Enums\InspectionResult;
use App\Models\User;

trait SerializesReceiving
{
    use SerializesDistribution;

    /**
     * @return array{id: int, name: string}|null
     */
    protected function supplierData($supplier): ?array
    {
        return $supplier === null ? null : [
            'id' => $supplier->id,
            'name' => $supplier->name,
        ];
    }

    /**
     * @return array{id: int, document_number: string}|null
     */
    protected function purchaseOrderData($purchaseOrder): ?array
    {
        return $purchaseOrder === null ? null : [
            'id' => $purchaseOrder->id,
            'document_number' => $purchaseOrder->document_number,
        ];
    }

    /**
     * @return array{id: int, document_number: string}|null
     */
    protected function sraData($sra): ?array
    {
        return $sra === null ? null : [
            'id' => $sra->id,
            'document_number' => $sra->document_number,
        ];
    }

    /**
     * @return array{id: int, document_number: string}|null
     */
    protected function grnData($grn): ?array
    {
        return $grn === null ? null : [
            'id' => $grn->id,
            'document_number' => $grn->document_number,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function sraSummary(StoreReceiptAdvice $sra, User $user): array
    {
        $sra->loadMissing(['purchaseOrder', 'warehouse', 'supplier'])->loadCount('items');

        return [
            'id' => $sra->id,
            'document_number' => $sra->document_number,
            'status' => $sra->status->value,
            'purchase_order' => $this->purchaseOrderData($sra->purchaseOrder),
            'warehouse' => $this->warehouseData($sra->warehouse),
            'supplier' => $this->supplierData($sra->supplier),
            'expected_delivery_date' => $sra->expected_delivery_date?->toDateString(),
            'delivery_note_number' => $sra->delivery_note_number,
            'item_count' => (int) ($sra->items_count ?? $sra->items()->count()),
            'created_at' => $sra->created_at?->toIso8601String(),
            'can_update' => $user->can('update', $sra),
            'can_submit' => $user->can('submit', $sra),
            'can_cancel' => $user->can('cancel', $sra),
            'can_verify' => $user->can('verify', $sra),
            'can_start_inspection' => $user->can('startInspection', $sra),
            'can_create_grn' => $user->can('createGoodsReceivedNote', $sra),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function grnSummary(GoodsReceivedNote $grn, User $user): array
    {
        $grn->loadMissing(['sra', 'purchaseOrder', 'warehouse', 'supplier'])->loadCount('items');

        return [
            'id' => $grn->id,
            'document_number' => $grn->document_number,
            'status' => $grn->status->value,
            'sra' => $this->sraData($grn->sra),
            'purchase_order' => $this->purchaseOrderData($grn->purchaseOrder),
            'warehouse' => $this->warehouseData($grn->warehouse),
            'supplier' => $this->supplierData($grn->supplier),
            'item_count' => (int) ($grn->items_count ?? $grn->items()->count()),
            'posted_at' => $grn->posted_at?->toIso8601String(),
            'created_at' => $grn->created_at?->toIso8601String(),
            'can_post' => $user->can('post', $grn),
            'can_cancel' => $user->can('cancel', $grn),
            'can_reverse' => $user->can('reverse', $grn),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function supplierReturnSummary(SupplierReturn $return, User $user): array
    {
        $return->loadMissing(['supplier', 'warehouse', 'grn'])->loadCount('items');

        return [
            'id' => $return->id,
            'document_number' => $return->document_number,
            'status' => $return->status->value,
            'supplier' => $this->supplierData($return->supplier),
            'warehouse' => $this->warehouseData($return->warehouse),
            'grn' => $this->grnData($return->grn),
            'reason' => $return->reason,
            'item_count' => (int) ($return->items_count ?? $return->items()->count()),
            'posted_at' => $return->posted_at?->toIso8601String(),
            'created_at' => $return->created_at?->toIso8601String(),
            'can_post' => $user->can('post', $return),
            'can_cancel' => $user->can('cancel', $return),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function verificationData(?DeliveryVerification $verification): ?array
    {
        if ($verification === null) {
            return null;
        }

        $verification->loadMissing(['verifier', 'items.sraItem.item']);

        return [
            'id' => $verification->id,
            'status' => $verification->status->value,
            'discrepancy_summary' => $verification->discrepancy_summary,
            'verified_by' => $this->userData($verification->verifier),
            'verified_at' => $verification->verified_at?->toIso8601String(),
            'items' => $verification->items->map(fn ($item): array => [
                'id' => $item->id,
                'sra_item_id' => $item->sra_item_id,
                'item_code' => $item->sraItem?->item?->code ?? '—',
                'item_name' => $item->sraItem?->item?->name ?? 'Unknown item',
                'verified_quantity' => (string) $item->verified_quantity,
                'damaged_quantity' => (string) $item->damaged_quantity,
                'short_quantity' => (string) $item->short_quantity,
                'condition' => $item->condition?->value,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function inspectionData(QualityInspection $inspection): array
    {
        $inspection->loadMissing(['inspector', 'items.sraItem.item', 'items.findings']);

        return [
            'id' => $inspection->id,
            'status' => $inspection->status->value,
            'method' => $inspection->method?->value,
            'sample_size' => $inspection->sample_size !== null ? (string) $inspection->sample_size : null,
            'summary' => $inspection->summary,
            'inspection_date' => $inspection->inspection_date?->toDateString(),
            'inspector' => $this->userData($inspection->inspector),
            'items' => $inspection->items->map(fn ($item): array => [
                'id' => $item->id,
                'sra_item_id' => $item->sra_item_id,
                'item_code' => $item->sraItem?->item?->code ?? '—',
                'item_name' => $item->sraItem?->item?->name ?? 'Unknown item',
                'inspected_quantity' => (string) $item->inspected_quantity,
                'accepted_quantity' => (string) $item->accepted_quantity,
                'rejected_quantity' => (string) $item->rejected_quantity,
                'quarantined_quantity' => (string) $item->quarantined_quantity,
                'result' => $item->result?->value,
                'notes' => $item->notes,
                'findings' => $item->findings->map(fn ($finding): array => [
                    'finding_type' => $finding->finding_type->value,
                    'severity' => $finding->severity->value,
                    'description' => $finding->description,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function inspectionOptions(): array
    {
        return [
            'methods' => $this->enumOptions(InspectionMethod::cases()),
            'results' => $this->enumOptions(InspectionResult::cases()),
            'finding_types' => $this->enumOptions(InspectionFindingType::cases()),
            'severities' => $this->enumOptions(InspectionFindingSeverity::cases()),
        ];
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return list<array{value: string, label: string}>
     */
    protected function enumOptions(array $cases): array
    {
        return collect($cases)
            ->map(fn ($case): array => [
                'value' => $case->value,
                'label' => str($case->value)->replace('_', ' ')->title()->toString(),
            ])
            ->values()
            ->all();
    }
}
