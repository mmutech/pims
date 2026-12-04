<div class="space-y-6">
    <x-page-header
        title="Stock Adjustments"
        description="Review, filter, and post stock corrections. Each posted adjustment moves the ledger through the controlled posting path."
    >
        <x-slot name="actions">
            @can('create', App\Domain\Stocktaking\Models\StockAdjustment::class)
                <flux:button variant="primary" icon="plus" :href="route('stocktaking.adjustments.create')" wire:navigate>
                    New adjustment
                </flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    @if ($postErrors !== [])
        <flux:callout variant="danger" icon="exclamation-triangle">
            <flux:callout.heading>
                {{ count($postErrors) }} adjustment{{ count($postErrors) === 1 ? '' : 's' }} could not be posted
            </flux:callout.heading>
            <flux:callout.text>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($postErrors as $postError)
                        <li class="break-words">{{ $postError }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    <flux:card class="space-y-5">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div class="grid flex-1 gap-3 sm:grid-cols-2 xl:max-w-4xl xl:grid-cols-3">
                <div class="sm:col-span-2 xl:col-span-1">
                    <flux:input
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search number, reason, or code"
                        icon="magnifying-glass"
                        label="Search"
                    />
                </div>

                <flux:select wire:model.live="statusFilter" label="Status">
                    <option value="">All statuses</option>
                    @foreach ($statusOptions as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="typeFilter" label="Type">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between xl:justify-end">
                <div class="text-sm text-zinc-500 dark:text-zinc-400">
                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $adjustments->total() }}</span>
                    adjustment{{ $adjustments->total() === 1 ? '' : 's' }}
                    @if (count($selected) > 0)
                        <span class="mx-1 text-zinc-300 dark:text-zinc-600">•</span>
                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ count($selected) }}</span> selected
                    @endif
                </div>

                @if (auth()->user()->can(App\Support\Permissions::INVENTORY_ADJUSTMENTS_POST))
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="check-circle"
                            wire:click="selectPostableOnPage"
                            wire:loading.attr="disabled"
                            wire:target="selectPostableOnPage,postSelected"
                        >
                            Select postable
                        </flux:button>

                        <flux:button
                            size="sm"
                            variant="primary"
                            icon="arrow-up-tray"
                            wire:click="postSelected"
                            wire:confirm="Post the selected stock adjustments to the ledger? Each document posts independently."
                            wire:loading.attr="disabled"
                            wire:target="postSelected"
                            :disabled="count($selected) === 0"
                        >
                            <span wire:loading.remove wire:target="postSelected">
                                Post selected{{ count($selected) > 0 ? ' ('.count($selected).')' : '' }}
                            </span>
                            <span wire:loading wire:target="postSelected">Posting…</span>
                        </flux:button>

                        @if (count($selected) > 0)
                            <flux:button
                                size="sm"
                                variant="ghost"
                                wire:click="clearSelection"
                                wire:loading.attr="disabled"
                                wire:target="postSelected"
                            >
                                Clear
                            </flux:button>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <flux:table :paginate="$adjustments" class="min-w-full">
                <flux:table.columns>
                    <flux:table.column class="w-12">
                        <span class="sr-only">Select</span>
                    </flux:table.column>
                    <flux:table.column>Adjustment</flux:table.column>
                    <flux:table.column class="hidden md:table-cell">Warehouse</flux:table.column>
                    <flux:table.column class="hidden lg:table-cell">Reason</flux:table.column>
                    <flux:table.column align="end">Value</flux:table.column>
                    <flux:table.column align="end" class="hidden sm:table-cell">Lines</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column align="end">Actions</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($adjustments as $adjustment)
                        @php
                            $isSelected = in_array($adjustment->id, array_map('intval', $selected), true);
                        @endphp
                        <flux:table.row :key="$adjustment->id" @class(['bg-zinc-50/80 dark:bg-zinc-800/40' => $isSelected])>
                            <flux:table.cell>
                                @can('post', $adjustment)
                                    <flux:checkbox
                                        wire:model.live="selected"
                                        value="{{ $adjustment->id }}"
                                        aria-label="Select {{ $adjustment->document_number }}"
                                    />
                                @else
                                    <span class="inline-block size-4" aria-hidden="true"></span>
                                @endcan
                            </flux:table.cell>

                            <flux:table.cell variant="strong">
                                <div class="min-w-0 space-y-1">
                                    <a
                                        href="{{ route('stocktaking.adjustments.show', $adjustment) }}"
                                        wire:navigate
                                        class="block truncate font-medium text-zinc-900 hover:underline dark:text-zinc-100"
                                    >
                                        {{ $adjustment->document_number }}
                                    </a>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span>{{ $adjustment->adjustment_type->label() }}</span>
                                        <span class="hidden sm:inline text-zinc-300 dark:text-zinc-600">•</span>
                                        <span class="hidden sm:inline md:hidden">{{ $adjustment->warehouse?->name ?? '—' }}</span>
                                        <span class="sm:hidden">{{ $adjustment->warehouse?->code ?? $adjustment->warehouse?->name ?? '—' }}</span>
                                    </div>
                                </div>
                            </flux:table.cell>

                            <flux:table.cell class="hidden md:table-cell">
                                <span class="block max-w-[14rem] truncate">{{ $adjustment->warehouse?->name ?? '—' }}</span>
                            </flux:table.cell>

                            <flux:table.cell class="hidden lg:table-cell">
                                <span class="block max-w-[14rem] truncate" title="{{ $adjustment->reason_code->label() }}">
                                    {{ $adjustment->reason_code->label() }}
                                </span>
                            </flux:table.cell>

                            <flux:table.cell align="end">
                                <div class="space-y-1">
                                    <div class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">
                                        {{ number_format((float) $adjustment->total_value, 2) }}
                                    </div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400 sm:hidden">
                                        {{ $adjustment->items_count }} line{{ $adjustment->items_count === 1 ? '' : 's' }}
                                    </div>
                                </div>
                            </flux:table.cell>

                            <flux:table.cell align="end" class="hidden sm:table-cell tabular-nums">
                                {{ $adjustment->items_count }}
                            </flux:table.cell>

                            <flux:table.cell>
                                <flux:badge size="sm" :color="match ($adjustment->status) {
                                    App\Enums\AdjustmentStatus::Draft => 'zinc',
                                    App\Enums\AdjustmentStatus::PendingApproval => 'blue',
                                    App\Enums\AdjustmentStatus::Approved => 'amber',
                                    App\Enums\AdjustmentStatus::Posted => 'green',
                                    App\Enums\AdjustmentStatus::Reversed => 'purple',
                                    App\Enums\AdjustmentStatus::Cancelled => 'red',
                                }">
                                    {{ $adjustment->status->label() }}
                                </flux:badge>
                            </flux:table.cell>

                            <flux:table.cell align="end">
                                <div class="flex justify-end gap-1">
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        icon="eye"
                                        aria-label="Open adjustment {{ $adjustment->document_number }}"
                                        :href="route('stocktaking.adjustments.show', $adjustment)"
                                        wire:navigate
                                    />
                                    @can('delete', $adjustment)
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="trash"
                                            aria-label="Delete adjustment {{ $adjustment->document_number }}"
                                            wire:click="delete({{ $adjustment->id }})"
                                            wire:confirm="Delete this draft stock adjustment?"
                                            wire:loading.attr="disabled"
                                            wire:target="delete({{ $adjustment->id }})"
                                        />
                                    @endcan
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="8" class="py-12">
                                <div class="mx-auto max-w-md text-center">
                                    <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                                        <flux:icon name="adjustments-horizontal" class="size-6" />
                                    </div>
                                    <p class="mt-4 text-sm font-medium text-zinc-900 dark:text-zinc-100">No stock adjustments found</p>
                                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                                        Try adjusting your search or filters, or create a new stock adjustment.
                                    </p>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>
</div>
