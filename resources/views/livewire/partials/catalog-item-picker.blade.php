@php
    $selected = $selectedItems[(int) ($itemId ?? 0)] ?? null;
    $isSearching = $searchingLine === $index;
@endphp

@if ($isSearching)
    <div class="space-y-2">
        <div class="flex items-end gap-2">
            <flux:input
                wire:model.live.debounce.250ms="itemSearch"
                label="Find item"
                placeholder="Search by code or name…"
                icon="magnifying-glass"
                class="flex-1"
                autofocus
            />
            <flux:button type="button" size="sm" variant="ghost" wire:click="stopSearching">Done</flux:button>
        </div>

        @if (trim($itemSearch) !== '')
            <div class="max-h-60 overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                @forelse ($searchResults as $result)
                    @php
                        $alreadyAdded = isset($selectedItems[$result['id']]) && (int) ($itemId ?? 0) !== $result['id'];
                    @endphp
                    <button
                        type="button"
                        wire:click="chooseItem({{ $index }}, {{ $result['id'] }})"
                        wire:key="item-search-{{ $index }}-{{ $result['id'] }}"
                        @disabled($alreadyAdded)
                        class="flex w-full items-center gap-3 border-b border-zinc-100 px-3 py-2.5 text-left transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-zinc-800 dark:hover:bg-zinc-800"
                    >
                        <span class="shrink-0 rounded bg-blue-50 px-2 py-1 text-[11px] font-bold text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">{{ $result['code'] }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $result['name'] }}</span>
                            @if ($result['unit'] !== '')
                                <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $result['unit'] }}</span>
                            @endif
                        </span>
                        <span class="shrink-0 text-xs font-semibold text-blue-700 dark:text-blue-300">{{ $alreadyAdded ? 'Added' : 'Select' }}</span>
                    </button>
                @empty
                    <p class="px-3 py-4 text-sm text-zinc-500 dark:text-zinc-400">No active items match “{{ $itemSearch }}”.</p>
                @endforelse
            </div>
            <p wire:loading wire:target="itemSearch" class="text-xs text-zinc-500 dark:text-zinc-400">Searching…</p>
        @else
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Type an item code or name to see matching active items.</p>
        @endif
    </div>
@else
    <button
        type="button"
        wire:click="startSearching({{ $index }})"
        class="flex w-full items-center justify-between gap-3 rounded-lg border border-dashed border-zinc-300 bg-white px-3 py-2.5 text-left transition hover:border-blue-400 hover:bg-blue-50/40 dark:border-zinc-600 dark:bg-zinc-900 dark:hover:border-blue-500 dark:hover:bg-blue-500/5"
    >
        <span class="flex min-w-0 items-center gap-2">
            <flux:icon name="magnifying-glass" class="size-4 shrink-0 text-zinc-400" />
            <span class="truncate text-sm text-zinc-700 dark:text-zinc-200">
                {{ $selected ? 'Change item' : 'Search and select an item' }}
            </span>
        </span>
        <span class="shrink-0 text-xs font-semibold text-blue-700 dark:text-blue-300">{{ $selected ? 'Change' : 'Select' }}</span>
    </button>
@endif

@error($errorKey)
    <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
@enderror
