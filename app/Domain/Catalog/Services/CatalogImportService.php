<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Item;
use App\Domain\Catalog\Models\ItemCategory;
use App\Domain\Catalog\Models\UnitOfMeasure;
use App\DTOs\Catalog\CatalogImportResult;
use App\DTOs\Catalog\CategoryData;
use App\DTOs\Catalog\ItemData;
use App\Enums\ItemTrackingType;
use App\Enums\ValuationMethod;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use ValueError;

/**
 * Spreadsheet import for catalog master data.
 *
 * Rows are validated individually, existing codes are skipped, and every
 * mutation still goes through CatalogService so import and manual entry share
 * the same domain rules.
 */
final class CatalogImportService
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function importCategories(Collection $rows): CatalogImportResult
    {
        $codes = $this->codeMap(ItemCategory::withTrashed()->get(['id', 'code']));
        $queuedCodes = [];
        $pending = [];
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            try {
                $code = $this->codeCell($row->get('code'));

                $this->required((string) $code, 'code');

                if (isset($codes[$code]) || isset($queuedCodes[$code])) {
                    $skipped++;

                    continue;
                }

                $payload = $this->categoryPayload($row);
                $data = CategoryData::fromArray($payload);

                $this->required($data->name, 'name');

                $parentCode = $this->codeCell($row->get('parent_code'));

                if ($parentCode === $data->code) {
                    throw new DomainException('A category cannot be its own parent.');
                }

                $queuedCodes[$data->code] = true;

                $pending[] = [
                    'line' => $line,
                    'parent_code' => $parentCode,
                    'payload' => $payload,
                    'code' => $data->code,
                ];
            } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                $errors[] = "Row {$line}: {$exception->getMessage()}";
            }
        }

        $created = 0;

        // Resolve parents in rounds so a child may appear before its parent in
        // the same file. Rows whose parent is never created are reported.
        while ($pending !== []) {
            $progress = false;

            foreach ($pending as $key => $entry) {
                $parentCode = $entry['parent_code'];

                if ($parentCode !== null && ! isset($codes[$parentCode])) {
                    continue;
                }

                try {
                    $payload = $entry['payload'];
                    $payload['parent_id'] = $parentCode !== null ? $codes[$parentCode] : null;

                    $category = $this->catalog->createCategory(CategoryData::fromArray($payload));

                    $codes[$entry['code']] = $category->id;
                    $created++;
                    $progress = true;
                    unset($pending[$key]);
                } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                    $errors[] = "Row {$entry['line']}: {$exception->getMessage()}";
                    unset($pending[$key]);
                }
            }

            if (! $progress) {
                foreach ($pending as $entry) {
                    $errors[] = "Row {$entry['line']}: parent category '{$entry['parent_code']}' was not found or forms a cycle.";
                }

                break;
            }
        }

        return new CatalogImportResult($created, $skipped, $errors);
    }

    public function importItems(Collection $rows): CatalogImportResult
    {
        $categories = $this->codeMap(ItemCategory::query()->get(['id', 'code']));
        $units = $this->codeMap(UnitOfMeasure::query()->get(['id', 'code']));
        $existingCodes = $this->codeMap(Item::withTrashed()->get(['id', 'code']));

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            try {
                $code = $this->codeCell($row->get('code'));

                $this->required((string) $code, 'code');

                if (isset($existingCodes[$code])) {
                    $skipped++;

                    continue;
                }

                $payload = $this->itemPayload($row, $categories, $units, $line);
                $data = ItemData::fromArray($payload);

                $this->required($data->name, 'name');

                $item = $this->catalog->createItem($data);

                $existingCodes[$data->code] = $item->id;
                $created++;
            } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                $errors[] = "Row {$line}: {$exception->getMessage()}";
            }
        }

        return new CatalogImportResult($created, $skipped, $errors);
    }

    /**
     * @param  Collection<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function categoryPayload(Collection $row): array
    {
        return [
            'code' => $this->codeCell($row->get('code')),
            'name' => $this->textCell($row->get('name')),
            'parent_id' => null,
            'description' => $this->textOrNull($row->get('description')),
            'track_batches' => $this->booleanCell($row->get('track_batches'), false),
            'track_serials' => $this->booleanCell($row->get('track_serials'), false),
            'requires_quality_inspection' => $this->booleanCell($row->get('requires_quality_inspection'), true),
            'is_active' => $this->booleanCell($row->get('is_active'), true),
        ];
    }

    /**
     * @param  Collection<string, mixed>  $row
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $units
     * @return array<string, mixed>
     */
    private function itemPayload(Collection $row, array $categories, array $units, int $line): array
    {
        return [
            'code' => $this->codeCell($row->get('code')),
            'name' => $this->textCell($row->get('name')),
            'category_id' => $this->resolveReference($row->get('category_code'), $categories, 'category code', $line),
            'base_unit_of_measure_id' => $this->resolveReference($row->get('base_unit_code'), $units, 'base unit code', $line),
            'tracking_type' => $this->enumValue($row->get('tracking_type'), ItemTrackingType::class, 'tracking type', ItemTrackingType::None->value),
            'description' => $this->textOrNull($row->get('description')),
            'brand' => $this->textOrNull($row->get('brand')),
            'model' => $this->textOrNull($row->get('model')),
            'manufacturer_part_number' => $this->textOrNull($row->get('manufacturer_part_number')),
            'minimum_stock' => (string) $this->decimalCell($row->get('minimum_stock'), 'minimum stock'),
            'maximum_stock' => $this->decimalCell($row->get('maximum_stock'), 'maximum stock', null),
            'reorder_level' => (string) $this->decimalCell($row->get('reorder_level'), 'reorder level'),
            'reorder_quantity' => (string) $this->decimalCell($row->get('reorder_quantity'), 'reorder quantity'),
            'standard_cost' => (string) $this->decimalCell($row->get('standard_cost'), 'standard cost'),
            'valuation_method' => $this->enumValue($row->get('valuation_method'), ValuationMethod::class, 'valuation method', ValuationMethod::WeightedAverage->value),
            'requires_quality_inspection' => $this->booleanCell($row->get('requires_quality_inspection'), true),
            'shelf_life_days' => $this->integerCell($row->get('shelf_life_days'), 'shelf life days'),
            'is_active' => $this->booleanCell($row->get('is_active'), true),
        ];
    }

    /**
     * @param  Collection<int, ItemCategory|Item|UnitOfMeasure>  $models
     * @return array<string, int>
     */
    private function codeMap(Collection $models): array
    {
        return $models
            ->mapWithKeys(fn ($model): array => [strtoupper((string) $model->code) => (int) $model->id])
            ->all();
    }

    /**
     * @param  array<string, int>  $references
     */
    private function resolveReference(mixed $value, array $references, string $label, int $line): int
    {
        $code = $this->codeCell($value);

        $this->required((string) $code, $label);

        if (! isset($references[$code])) {
            throw new DomainException("The {$label} '{$code}' does not exist.");
        }

        return $references[$code];
    }

    private function required(string $value, string $label): void
    {
        if ($value === '') {
            throw new DomainException("The {$label} column is required.");
        }
    }

    private function codeCell(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return strtoupper(trim((string) $value));
    }

    private function textCell(mixed $value): string
    {
        return $value === null ? '' : trim((string) $value);
    }

    private function textOrNull(mixed $value): ?string
    {
        $text = $this->textCell($value);

        return $text === '' ? null : $text;
    }

    private function booleanCell(mixed $value, bool $default): bool
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        return match (strtolower(trim((string) $value))) {
            '1', 'true', 'yes', 'y' => true,
            '0', 'false', 'no', 'n' => false,
            default => throw new DomainException('Boolean columns must contain 1/0, yes/no or true/false.'),
        };
    }

    private function decimalCell(mixed $value, string $label, ?string $default = '0.0000'): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $raw = is_float($value)
            ? number_format($value, Decimal::QUANTITY_SCALE, '.', '')
            : (string) $value;

        if (! is_numeric($raw)) {
            throw new DomainException("The {$label} value must be numeric.");
        }

        return Decimal::normalize($raw);
    }

    private function integerCell(mixed $value, string $label): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $integer = filter_var(trim((string) $value), FILTER_VALIDATE_INT);

        if ($integer === false) {
            throw new DomainException("The {$label} value must be a whole number.");
        }

        return $integer;
    }

    /**
     * @param  class-string<\BackedEnum>  $enumClass
     */
    private function enumValue(mixed $value, string $enumClass, string $label, string $default): string
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        $raw = strtolower(str_replace([' ', '-'], '_', trim((string) $value)));

        foreach ($enumClass::cases() as $case) {
            if ($case->value === $raw) {
                return (string) $case->value;
            }
        }

        throw new DomainException("The {$label} value '{$raw}' is not valid.");
    }
}
