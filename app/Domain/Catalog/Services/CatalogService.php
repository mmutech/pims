<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Item;
use App\Domain\Catalog\Models\ItemBatch;
use App\Domain\Catalog\Models\ItemCategory;
use App\Domain\Catalog\Models\ItemSerialNumber;
use App\Domain\Catalog\Models\UnitOfMeasure;
use App\DTOs\Catalog\CategoryData;
use App\DTOs\Catalog\ItemData;
use App\DTOs\Catalog\UnitData;
use App\Enums\BatchStatus;
use App\Support\Decimal;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    private const FIRST_GL_CODE = 2400001;

    private const ITEM_CODE_PREFIX = 'NIV-';

    public function createCategory(CategoryData $data): ItemCategory
    {
        $this->validateCategoryParent($data->parentId, null);

        $attributes = $data->toArray();

        if ($data->glCode !== null) {
            $this->validateUniqueGlCode($data->glCode);

            return ItemCategory::create($attributes);
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $attributes['gl_code'] = $this->nextGlCode();

            try {
                return ItemCategory::create($attributes);
            } catch (QueryException $exception) {
                if (! $this->isGlCodeUniqueViolation($exception)) {
                    throw $exception;
                }
            }
        }

        throw new DomainException('Unable to allocate a unique GL code after several attempts.');
    }

    public function updateCategory(ItemCategory $category, CategoryData $data): ItemCategory
    {
        if ($category->code !== $data->code) {
            throw new DomainException('The category code is immutable once created.');
        }

        $this->validateCategoryParent($data->parentId, $category);
        $glCode = $data->glCode ?? $category->gl_code ?? $this->nextGlCode();
        $this->validateUniqueGlCode($glCode, $category);

        if (! $data->isActive && $category->items()->where('is_active', true)->exists()) {
            throw new DomainException('Category cannot be deactivated while active items exist.');
        }

        $attributes = $data->toArray();
        $attributes['gl_code'] = $glCode;
        $category->update($attributes);

        return $category->refresh();
    }

    public function deleteCategory(ItemCategory $category): void
    {
        if ($category->children()->exists()) {
            throw new DomainException('Category cannot be deleted while subcategories exist.');
        }

        if ($category->items()->exists()) {
            throw new DomainException('Category cannot be deleted while items reference it.');
        }

        $category->delete();
    }

    public function createUnit(UnitData $data): UnitOfMeasure
    {
        $this->validateUnit($data);

        return UnitOfMeasure::create($data->toArray());
    }

    public function updateUnit(UnitOfMeasure $unit, UnitData $data): UnitOfMeasure
    {
        if ($unit->code !== $data->code) {
            throw new DomainException('The unit code is immutable once created.');
        }

        $this->validateUnit($data);

        if (! $data->isActive && $unit->items()->where('is_active', true)->exists()) {
            throw new DomainException('Unit cannot be deactivated while active items use it.');
        }

        $unit->update($data->toArray());

        return $unit->refresh();
    }

    public function deleteUnit(UnitOfMeasure $unit): void
    {
        if ($unit->items()->exists() || $unit->itemUnits()->exists()) {
            throw new DomainException('Unit cannot be deleted while items reference it.');
        }

        $unit->delete();
    }

    public function createItem(ItemData $data): Item
    {
        $this->validateItem($data);

        if ($data->code !== '') {
            $this->validateUniqueItemCode($data->code);

            return $this->persistItem($data, $data->toArray());
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $attributes = $data->toArray();
            $attributes['code'] = $this->nextItemCode();

            try {
                return $this->persistItem($data, $attributes);
            } catch (QueryException $exception) {
                if (! $this->isItemCodeUniqueViolation($exception)) {
                    throw $exception;
                }
            }
        }

        throw new DomainException('Unable to allocate a unique item code after several attempts.');
    }

    public function updateItem(Item $item, ItemData $data): Item
    {
        if ($item->code !== $data->code) {
            throw new DomainException('The item code is immutable once created.');
        }

        $this->validateItem($data);

        if ($item->tracking_type !== $data->trackingType && ($item->batches()->exists() || $item->serialNumbers()->exists())) {
            throw new DomainException('Tracking type cannot change once batches or serial numbers exist.');
        }

        return DB::transaction(function () use ($item, $data): Item {
            $item->update($data->toArray());
            $this->syncSpecifications($item, $data->specifications);
            $this->syncUnits($item, $data->units);

            return $item->refresh();
        });
    }

    public function deleteItem(Item $item): void
    {
        if ($item->batches()->exists() || $item->serialNumbers()->exists()) {
            throw new DomainException('Item cannot be deleted while batches or serial numbers exist.');
        }

        $item->delete();
    }

    public function createBatch(Item $item, string $batchNumber, ?string $manufactureDate, ?string $expiryDate, ?int $supplierId = null): ItemBatch
    {
        if ($manufactureDate !== null && $expiryDate !== null && strtotime($expiryDate) < strtotime($manufactureDate)) {
            throw new DomainException('Batch expiry date must be on or after the manufacture date.');
        }

        return $item->batches()->create([
            'batch_number' => trim($batchNumber),
            'manufacture_date' => $manufactureDate,
            'expiry_date' => $expiryDate,
            'supplier_id' => $supplierId,
            'status' => BatchStatus::Active->value,
        ]);
    }

    public function createSerial(Item $item, string $serialNumber, ?ItemBatch $batch = null, ?int $warehouseId = null): ItemSerialNumber
    {
        if ($item->serialNumbers()->where('serial_number', $serialNumber)->exists()) {
            throw new DomainException('Serial number already exists.');
        }

        return $item->serialNumbers()->create([
            'batch_id' => $batch?->id,
            'serial_number' => trim($serialNumber),
            'current_warehouse_id' => $warehouseId,
        ]);
    }

    /**
     * @param  list<array{attribute: string, value: string, unit_of_measure_id?: int|null}>  $specifications
     */
    public function syncSpecifications(Item $item, array $specifications): void
    {
        $item->specifications()->delete();

        foreach (array_values($specifications) as $index => $specification) {
            if (blank($specification['attribute'] ?? null)) {
                continue;
            }

            $item->specifications()->create([
                'attribute' => trim((string) $specification['attribute']),
                'value' => (string) ($specification['value'] ?? ''),
                'unit_of_measure_id' => $specification['unit_of_measure_id'] ?? null,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  list<array{unit_of_measure_id: int, conversion_factor: string, is_base?: bool}>  $units
     */
    public function syncUnits(Item $item, array $units): void
    {
        $item->units()->delete();

        $item->units()->create([
            'unit_of_measure_id' => $item->base_unit_of_measure_id,
            'conversion_factor' => '1.000000',
            'is_base' => true,
        ]);

        $baseUnits = $item->units()->pluck('unit_of_measure_id')->all();

        foreach ($units as $unit) {
            $unitId = (int) ($unit['unit_of_measure_id'] ?? 0);

            if ($unitId === 0 || in_array($unitId, $baseUnits, true)) {
                continue;
            }

            $factor = (string) ($unit['conversion_factor'] ?? '1');

            if (! Decimal::isPositive($factor, Decimal::COST_SCALE)) {
                throw new DomainException('Unit conversion factors must be greater than zero.');
            }

            $item->units()->create([
                'unit_of_measure_id' => $unitId,
                'conversion_factor' => $factor,
                'is_base' => false,
            ]);
        }
    }

    private function validateCategoryParent(?int $parentId, ?ItemCategory $category): void
    {
        if ($parentId === null) {
            return;
        }

        if ($category !== null && $parentId === $category->id) {
            throw new DomainException('A category cannot be its own parent.');
        }

        $parent = ItemCategory::find($parentId);

        if ($parent === null) {
            throw new DomainException('The selected parent category does not exist.');
        }

        if ($category !== null && $parent->isDescendantOf($category)) {
            throw new DomainException('A category cannot be nested under one of its descendants.');
        }

        if ($parent->depth() >= 4) {
            throw new DomainException('Category nesting is limited to five levels.');
        }
    }

    private function nextGlCode(): string
    {
        $lastNumericCode = ItemCategory::withTrashed()
            ->whereNotNull('gl_code')
            ->pluck('gl_code')
            ->filter(fn (string $code): bool => ctype_digit($code))
            ->map(fn (string $code): int => (int) $code)
            ->max();

        $candidate = (string) max(self::FIRST_GL_CODE, ($lastNumericCode ?? self::FIRST_GL_CODE - 1) + 1);

        while (ItemCategory::withTrashed()->where('gl_code', $candidate)->exists()) {
            $candidate = (string) ((int) $candidate + 1);
        }

        return $candidate;
    }

    /**
     * Creates the item and its dependent catalog rows atomically.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function persistItem(ItemData $data, array $attributes): Item
    {
        return DB::transaction(function () use ($data, $attributes): Item {
            $item = Item::create($attributes);
            $this->syncSpecifications($item, $data->specifications);
            $this->syncUnits($item, $data->units);

            return $item;
        });
    }

    private function nextItemCode(): string
    {
        $highestNumber = 0;
        $width = 4;

        foreach (Item::withTrashed()->where('code', 'like', self::ITEM_CODE_PREFIX.'%')->pluck('code') as $code) {
            if (preg_match('/^NIV-(\d+)$/i', (string) $code, $matches) !== 1) {
                continue;
            }

            $highestNumber = max($highestNumber, (int) $matches[1]);
            $width = max($width, strlen($matches[1]));
        }

        do {
            $highestNumber++;
            $candidate = self::ITEM_CODE_PREFIX.str_pad((string) $highestNumber, $width, '0', STR_PAD_LEFT);
        } while (Item::withTrashed()->where('code', $candidate)->exists());

        return $candidate;
    }

    private function validateUniqueItemCode(string $code): void
    {
        if (Item::withTrashed()->where('code', $code)->exists()) {
            throw new DomainException("The item code '{$code}' is already in use.");
        }
    }

    private function isItemCodeUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return (str_contains($message, 'unique') || str_contains($message, 'duplicate'))
            && (str_contains($message, 'items.code') || str_contains($message, 'items_code_unique'));
    }

    private function validateUniqueGlCode(string $glCode, ?ItemCategory $category = null): void
    {
        $query = ItemCategory::withTrashed()->where('gl_code', $glCode);

        if ($category !== null) {
            $query->whereKeyNot($category->id);
        }

        if ($query->exists()) {
            throw new DomainException("The GL code '{$glCode}' is already in use.");
        }
    }

    private function isGlCodeUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'gl_code')
            && (str_contains($message, 'unique') || str_contains($message, 'duplicate'));
    }

    private function validateUnit(UnitData $data): void
    {
        if ($data->decimalPlaces < 0 || $data->decimalPlaces > 6) {
            throw new DomainException('Unit decimal places must be between 0 and 6.');
        }
    }

    private function validateItem(ItemData $data): void
    {
        if ($data->itemClass !== null && mb_strlen($data->itemClass) > 50) {
            throw new DomainException('Item class cannot exceed 50 characters.');
        }

        if (! Decimal::isPositive($data->standardCost, Decimal::QUANTITY_SCALE) && ! Decimal::isZero($data->standardCost, Decimal::QUANTITY_SCALE)) {
            throw new DomainException('Standard cost cannot be negative.');
        }

        if ($data->maximumStock !== null && Decimal::compare($data->maximumStock, $data->minimumStock, Decimal::QUANTITY_SCALE) < 0) {
            throw new DomainException('Maximum stock must be greater than or equal to minimum stock.');
        }

        if (Decimal::isNegative($data->reorderLevel, Decimal::QUANTITY_SCALE)) {
            throw new DomainException('Reorder level cannot be negative.');
        }

        if (Decimal::isNegative($data->reorderQuantity, Decimal::QUANTITY_SCALE)) {
            throw new DomainException('Reorder quantity cannot be negative.');
        }

        if ($data->shelfLifeDays !== null && $data->shelfLifeDays < 0) {
            throw new DomainException('Shelf life days cannot be negative.');
        }

        $unitExists = UnitOfMeasure::whereKey($data->baseUnitOfMeasureId)->exists();

        if (! $unitExists) {
            throw new DomainException('The selected base unit of measure does not exist.');
        }
    }
}
