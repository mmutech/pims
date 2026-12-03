<?php

namespace App\Imports\Stocktaking;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads stock count rows without mutating data. Count resolution and
 * persistence stay in the stocktaking domain services.
 */
final class StockCountImport implements SkipsEmptyRows, ToCollection, WithHeadingRow
{
    public function collection(Collection $collection): void
    {
        // Rows are consumed through Excel::toCollection() by the Livewire
        // upload action; this importer never writes to the database itself.
    }
}
