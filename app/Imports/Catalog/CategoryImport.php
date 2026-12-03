<?php

namespace App\Imports\Catalog;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads category rows without mutating data. All validation and persistence
 * stays in the catalog domain services.
 */
final class CategoryImport implements SkipsEmptyRows, ToCollection, WithHeadingRow
{
    public function collection(Collection $collection): void
    {
        // Rows are consumed through Excel::toCollection() by the Livewire
        // upload concern; this importer never writes to the database itself.
    }
}
