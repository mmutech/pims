<?php

namespace App\Exports\Stocktaking;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Editable count sheet. Rows are identified by item code and optional batch
 * number; the count line is resolved automatically during upload.
 */
final class StockCountTemplateExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(private readonly array $rows) {}

    public function headings(): array
    {
        return [
            'item_code',
            'batch_number',
            'counted_quantity',
            'notes',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'Count sheet';
    }
}
