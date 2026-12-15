<?php

namespace App\Livewire\Concerns;

use App\Domain\Catalog\Models\Item;

/**
 * Adds a code/name catalog search picker for Livewire components that keep
 * selected items in a public `$items` array.
 */
trait UsesCatalogItemSearch
{
    public ?int $searchingLine = null;

    public string $itemSearch = '';

    public function startSearching(int $index): void
    {
        if (! array_key_exists($index, $this->items)) {
            return;
        }

        $this->searchingLine = $index;
        $this->itemSearch = '';
    }

    public function stopSearching(): void
    {
        $this->searchingLine = null;
        $this->itemSearch = '';
    }

    public function chooseItem(int $index, int $itemId): void
    {
        if (! array_key_exists($index, $this->items)) {
            return;
        }

        $item = Item::query()
            ->with('baseUnit')
            ->where('is_active', true)
            ->find($itemId);

        if ($item === null) {
            return;
        }

        $this->items[$index]['item_id'] = (string) $item->id;
        $this->items[$index]['unit_of_measure_id'] = (string) $item->base_unit_of_measure_id;
        $this->afterChoosingItem($item, $index);
        $this->stopSearching();
    }

    /**
     * Hook for forms that need to seed additional line fields from the item.
     */
    protected function afterChoosingItem(Item $item, int $index): void
    {
        //
    }

    /**
     * Reuse the same defaults when item_id changes outside the picker.
     */
    protected function syncItemUnit(int $index, int $itemId): void
    {
        if (! array_key_exists($index, $this->items)) {
            return;
        }

        $item = Item::query()->with('baseUnit')->find($itemId);

        if ($item === null) {
            return;
        }

        $this->items[$index]['unit_of_measure_id'] = (string) $item->base_unit_of_measure_id;
        $this->afterChoosingItem($item, $index);
    }

    /**
     * @return list<array{id: int, code: string, name: string, unit: string}>
     */
    protected function catalogSearchResults(): array
    {
        if ($this->searchingLine === null || trim($this->itemSearch) === '') {
            return [];
        }

        $term = trim($this->itemSearch);

        return Item::query()
            ->with('baseUnit')
            ->where('is_active', true)
            ->where(function ($query) use ($term): void {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%');
            })
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (Item $item): array => [
                'id' => $item->id,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'unit' => (string) ($item->baseUnit?->code ?? ''),
            ])
            ->all();
    }

    /**
     * @return array<int, array{code: string, name: string, unit: string}>
     */
    protected function selectedCatalogItems(): array
    {
        $ids = collect($this->items)
            ->pluck('item_id')
            ->filter(fn ($value): bool => $value !== '' && $value !== null)
            ->map(fn ($value): int => (int) $value)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        return Item::query()
            ->with('baseUnit')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (Item $item): array => [$item->id => [
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'unit' => (string) ($item->baseUnit?->code ?? ''),
            ]])
            ->all();
    }
}
