<?php

namespace App\Exports\Catalog;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Import templates use the same headings the importers expect. The sample row
 * documents the format without creating any records.
 */
final class CatalogImportTemplateExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /**
     * @param  list<string>  $headings
     * @param  array<string, mixed>  $sample
     */
    private function __construct(
        private readonly array $headings,
        private readonly array $sample,
        private readonly string $title,
    ) {}

    public static function categories(): self
    {
        return new self(
            headings: [
                'code',
                'name',
                'gl_code',
                'parent_code',
                'description',
                'track_batches',
                'track_serials',
                'requires_quality_inspection',
                'is_active',
            ],
            sample: [
                'code' => 'CAT-CABLES',
                'name' => 'Cables & Conductors',
                'gl_code' => '',
                'parent_code' => '',
                'description' => 'Low and medium voltage cables',
                'track_batches' => 0,
                'track_serials' => 0,
                'requires_quality_inspection' => 1,
                'is_active' => 1,
            ],
            title: 'Categories',
        );
    }

    public static function items(): self
    {
        return new self(
            headings: [
                'code',
                'name',
                'category_code',
                'item_class',
                'base_unit_code',
                'tracking_type',
                'description',
                'brand',
                'model',
                'manufacturer_part_number',
                'minimum_stock',
                'maximum_stock',
                'reorder_level',
                'reorder_quantity',
                'standard_cost',
                'valuation_method',
                'requires_quality_inspection',
                'shelf_life_days',
                'is_active',
            ],
            sample: [
                'code' => '',
                'name' => '11kV Drop-out Fuse',
                'category_code' => 'CAT-CABLES',
                'item_class' => 'STOCK',
                'base_unit_code' => 'EA',
                'tracking_type' => 'none',
                'description' => '',
                'brand' => '',
                'model' => '',
                'manufacturer_part_number' => '',
                'minimum_stock' => '0.0000',
                'maximum_stock' => '',
                'reorder_level' => '0.0000',
                'reorder_quantity' => '0.0000',
                'standard_cost' => '0.0000',
                'valuation_method' => 'weighted_average',
                'requires_quality_inspection' => 1,
                'shelf_life_days' => '',
                'is_active' => 1,
            ],
            title: 'Items',
        );
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return [array_values($this->sample)];
    }

    public function title(): string
    {
        return $this->title;
    }
}
