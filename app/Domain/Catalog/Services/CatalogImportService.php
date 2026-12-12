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
 * Rows are matched by code: unknown codes create records, existing codes update
 * the record in place, and blank cells keep the current value on update. Codes
 * repeated inside one file are skipped. Every mutation still goes through
 * CatalogService so import and manual entry share the same domain rules.
 */
final class CatalogImportService
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function importCategories(Collection $rows): CatalogImportResult
    {
        /** @var array<string, ItemCategory> $existing */
        $existing = ItemCategory::withTrashed()
            ->get()
            ->mapWithKeys(fn (ItemCategory $category): array => [strtoupper((string) $category->code) => $category])
            ->all();

        $codes = [];
        $codesById = [];

        foreach ($existing as $code => $category) {
            $codes[$code] = (int) $category->id;
            $codesById[(int) $category->id] = $code;
        }

        $queuedCodes = [];
        $pending = [];
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            try {
                $code = $this->codeCell($row->get('code'));

                $this->required((string) $code, 'code');

                if (isset($queuedCodes[$code])) {
                    $skipped++;

                    continue;
                }

                $model = $existing[$code] ?? null;
                $payload = $this->categoryPayload($row, $model);
                $data = CategoryData::fromArray($payload);

                $this->required($data->name, 'name');

                $parentCode = $this->codeCell($row->get('parent_code'));

                if ($parentCode === null && $model !== null && $model->parent_id !== null) {
                    $parentCode = $codesById[(int) $model->parent_id] ?? null;
                }

                if ($parentCode !== null && $parentCode === $data->code) {
                    throw new DomainException('A category cannot be its own parent.');
                }

                $queuedCodes[$data->code] = true;

                $pending[] = [
                    'line' => $line,
                    'parent_code' => $parentCode,
                    'payload' => $payload,
                    'code' => $data->code,
                    'existing' => $model,
                ];
            } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                $errors[] = "Row {$line}: {$exception->getMessage()}";
            }
        }

        $created = 0;
        $updated = 0;

        // Resolve parents in rounds so a child may appear before its parent in
        // the same file. Rows whose parent is never available are reported.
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

                    $model = $entry['existing'];

                    if ($model !== null) {
                        if ($model->trashed()) {
                            $model->restore();
                        }

                        $this->catalog->updateCategory($model, CategoryData::fromArray($payload));
                        $updated++;
                    } else {
                        $category = $this->catalog->createCategory(CategoryData::fromArray($payload));

                        $codes[$entry['code']] = (int) $category->id;
                        $created++;
                    }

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

        return new CatalogImportResult($created, $updated, $skipped, $errors);
    }

    /**
     * @param  array<string, true>  $seenCodes  Codes successfully handled by prior chunks in this upload
     */
    public function importItems(Collection $rows, array &$seenCodes = [], int $lineOffset = 0): CatalogImportResult
    {
        $categories = $this->codeMap(ItemCategory::query()->get(['id', 'code']));
        $units = $this->codeMap(UnitOfMeasure::query()->get(['id', 'code']));

        /** @var array<string, Item> $existing */
        $existing = Item::withTrashed()
            ->with(['specifications', 'units'])
            ->get()
            ->mapWithKeys(fn (Item $item): array => [strtoupper((string) $item->code) => $item])
            ->all();

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + $lineOffset + 2;

            try {
                $code = $this->codeCell($row->get('code'));

                if ($code !== null && isset($seenCodes[$code])) {
                    $skipped++;

                    continue;
                }

                $model = $code !== null ? ($existing[$code] ?? null) : null;
                $payload = $this->itemPayload($row, $categories, $units, $line, $model);
                $data = ItemData::fromArray($payload);

                $this->required($data->name, 'name');

                if ($model !== null) {
                    if ($model->trashed()) {
                        $model->restore();
                    }

                    $this->catalog->updateItem($model, $data);
                    $updated++;
                } else {
                    $this->catalog->createItem($data);
                    $created++;
                }

                if ($code !== null) {
                    $seenCodes[$code] = true;
                }
            } catch (DomainException|InvalidArgumentException|ValueError $exception) {
                $errors[] = "Row {$line}: {$exception->getMessage()}";
            }
        }

        return new CatalogImportResult($created, $updated, $skipped, $errors);
    }

    /**
     * @param  Collection<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function categoryPayload(Collection $row, ?ItemCategory $existing = null): array
    {
        return [
            'code' => $this->codeCell($row->get('code')),
            'name' => $this->textOrFallback($row->get('name'), $existing?->name, ''),
            'parent_id' => null,
            'gl_code' => $this->textOrFallback($row->get('gl_code'), $existing?->gl_code, null),
            'description' => $this->textOrFallback($row->get('description'), $existing?->description, null),
            'track_batches' => $this->booleanCell($row->get('track_batches'), $existing?->track_batches ?? false),
            'track_serials' => $this->booleanCell($row->get('track_serials'), $existing?->track_serials ?? false),
            'requires_quality_inspection' => $this->booleanCell($row->get('requires_quality_inspection'), $existing?->requires_quality_inspection ?? true),
            'is_active' => $this->booleanCell($row->get('is_active'), $existing?->is_active ?? true),
        ];
    }

    /**
     * @param  Collection<string, mixed>  $row
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $units
     * @return array<string, mixed>
     */
    private function itemPayload(Collection $row, array $categories, array $units, int $line, ?Item $existing = null): array
    {
        return [
            'code' => $this->codeCell($row->get('code')),
            'name' => $this->textOrFallback($row->get('name'), $existing?->name, ''),
            'item_class' => $this->textOrFallback($row->get('item_class'), $existing?->item_class, null),
            'category_id' => $this->resolveReferenceOrExisting($row->get('category_code'), $categories, 'category code', $line, $existing?->category_id),
            'base_unit_of_measure_id' => $this->resolveReferenceOrExisting($row->get('base_unit_code'), $units, 'base unit code', $line, $existing?->base_unit_of_measure_id),
            'tracking_type' => $this->enumValue($row->get('tracking_type'), ItemTrackingType::class, 'tracking type', $existing?->tracking_type->value ?? ItemTrackingType::None->value),
            'description' => $this->textOrFallback($row->get('description'), $existing?->description, null),
            'brand' => $this->textOrFallback($row->get('brand'), $existing?->brand, null),
            'model' => $this->textOrFallback($row->get('model'), $existing?->model, null),
            'manufacturer_part_number' => $this->textOrFallback($row->get('manufacturer_part_number'), $existing?->manufacturer_part_number, null),
            'minimum_stock' => (string) $this->decimalCell($row->get('minimum_stock'), 'minimum stock', $existing?->minimum_stock ?? '0.0000'),
            'maximum_stock' => $this->decimalCell($row->get('maximum_stock'), 'maximum stock', $existing?->maximum_stock),
            'reorder_level' => (string) $this->decimalCell($row->get('reorder_level'), 'reorder level', $existing?->reorder_level ?? '0.0000'),
            'reorder_quantity' => (string) $this->decimalCell($row->get('reorder_quantity'), 'reorder quantity', $existing?->reorder_quantity ?? '0.0000'),
            'standard_cost' => (string) $this->decimalCell($row->get('standard_cost'), 'standard cost', $existing?->standard_cost ?? '0.0000'),
            'valuation_method' => $this->enumValue($row->get('valuation_method'), ValuationMethod::class, 'valuation method', $existing?->valuation_method->value ?? ValuationMethod::WeightedAverage->value),
            'requires_quality_inspection' => $this->booleanCell($row->get('requires_quality_inspection'), $existing?->requires_quality_inspection ?? true),
            'shelf_life_days' => $this->integerCell($row->get('shelf_life_days'), 'shelf life days', $existing?->shelf_life_days),
            'is_active' => $this->booleanCell($row->get('is_active'), $existing?->is_active ?? true),
            'specifications' => $existing !== null ? $this->existingSpecifications($existing) : [],
            'units' => $existing !== null ? $this->existingUnits($existing) : [],
        ];
    }

    /**
     * @return list<array{attribute: string, value: string, unit_of_measure_id: int|null}>
     */
    private function existingSpecifications(Item $item): array
    {
        return $item->specifications
            ->map(fn ($specification): array => [
                'attribute' => (string) $specification->attribute,
                'value' => (string) $specification->value,
                'unit_of_measure_id' => $specification->unit_of_measure_id,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{unit_of_measure_id: int, conversion_factor: string}>
     */
    private function existingUnits(Item $item): array
    {
        return $item->units
            ->where('is_base', false)
            ->map(fn ($unit): array => [
                'unit_of_measure_id' => (int) $unit->unit_of_measure_id,
                'conversion_factor' => (string) $unit->conversion_factor,
            ])
            ->values()
            ->all();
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
    private function resolveReferenceOrExisting(mixed $value, array $references, string $label, int $line, ?int $existingId): int
    {
        $code = $this->codeCell($value);

        if ($code === null && $existingId !== null) {
            return $existingId;
        }

        return $this->resolveReference($value, $references, $label, $line);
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

    private function textOrFallback(mixed $value, ?string $fallback, ?string $default): ?string
    {
        $text = $this->textCell($value);

        if ($text !== '') {
            return $text;
        }

        return $fallback ?? $default;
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

    private function integerCell(mixed $value, string $label, ?int $default = null): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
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
