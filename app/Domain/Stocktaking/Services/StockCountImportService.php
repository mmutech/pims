<?php

namespace App\Domain\Stocktaking\Services;

use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Models\StockCountItem;
use App\DTOs\Stocktaking\StockCountEntryData;
use App\DTOs\Stocktaking\StockCountImportResult;
use App\Models\User;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use ValueError;

/**
 * Spreadsheet import for counted quantities.
 *
 * Rows are matched to existing count lines by item code and optional batch
 * number; the count line id is resolved automatically. Valid rows are handed
 * to StockCountService::recordCount() so the import follows the same variance
 * and audit rules as manual counting.
 */
final class StockCountImportService
{
    public function __construct(private readonly StockCountService $counts) {}

    public function import(StockCount $count, Collection $rows, User $actor): StockCountImportResult
    {
        $items = $count->items()->with(['item', 'batch'])->get();
        $byCodeAndBatch = [];

        foreach ($items as $item) {
            $key = $this->codeKey($item);

            $byCodeAndBatch[$key][] = $item;
        }

        $entries = [];
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            try {
                $quantity = trim((string) $row->get('counted_quantity'));

                if ($quantity === '') {
                    $skipped++;

                    continue;
                }

                if (! is_numeric($quantity)) {
                    throw new DomainException('The counted quantity must be numeric.');
                }

                $quantity = Decimal::normalize($quantity);

                if (Decimal::isNegative($quantity)) {
                    throw new DomainException('The counted quantity cannot be negative.');
                }

                $item = $this->resolveItem($row, $byCodeAndBatch);
                $notes = trim((string) $row->get('notes'));

                if (isset($entries[$item->id])) {
                    $skipped++;
                }

                $entries[$item->id] = new StockCountEntryData(
                    stockCountItemId: $item->id,
                    countedQuantity: $quantity,
                    notes: $notes !== '' ? $notes : null,
                );
            } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                $errors[] = "Row {$line}: {$exception->getMessage()}";
            }
        }

        if ($entries === []) {
            if ($errors === []) {
                $errors[] = 'No counted quantities were found in the file.';
            }

            return new StockCountImportResult(0, $skipped, $errors);
        }

        $this->counts->recordCount($count, array_values($entries), $actor);

        return new StockCountImportResult(count($entries), $skipped, $errors);
    }

    /**
     * @param  array<string, list<StockCountItem>>  $byCodeAndBatch
     */
    private function resolveItem(Collection $row, array $byCodeAndBatch): StockCountItem
    {
        $code = strtoupper(trim((string) $row->get('item_code')));
        $batchNumber = strtoupper(trim((string) $row->get('batch_number')));

        if ($code === '') {
            throw new DomainException('The item code column is required.');
        }

        $matches = $byCodeAndBatch[$code.'|'.$batchNumber] ?? [];

        if ($matches === []) {
            throw new DomainException("No count line matches item '{$code}'"
                .($batchNumber !== '' ? " and batch '{$batchNumber}'" : '').'.');
        }

        if (count($matches) > 1) {
            throw new DomainException("Item '{$code}' and batch '{$batchNumber}' match multiple count lines; record those lines manually.");
        }

        return $matches[0];
    }

    private function codeKey(StockCountItem $item): string
    {
        return strtoupper(trim((string) $item->item?->code)).'|'.strtoupper(trim((string) $item->batch?->batch_number));
    }
}
