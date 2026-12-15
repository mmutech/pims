<div class="space-y-6">
    <x-page-header :title="$adjustmentId ? 'Edit stock adjustment' : 'New stock adjustment'" description="Record a controlled correction to on-hand stock. Increases and decreases are posted as append-only ledger transactions.">
        <x-slot name="actions">
            <flux:button variant="ghost" icon="arrow-left" :href="route('stocktaking.adjustments.index')" wire:navigate>All adjustments</flux:button>
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading>Adjustment details</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:select wire:model.live="form.warehouse_id" label="Warehouse" required>
                    <option value="">Select warehouse</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->code }} — {{ $warehouse->name }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="form.adjustment_type" label="Adjustment type" required>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.reason_code" label="Reason code" required>
                    @foreach ($reasons as $reason)
                        <option value="{{ $reason->value }}">{{ $reason->label() }}</option>
                    @endforeach
                </flux:select>
            </div>

            <flux:textarea wire:model="form.reason" label="Reason" rows="3" description="Explain the correction so the variance and audit reports are meaningful." required />
        </flux:card>

        <flux:card class="space-y-5">
            <div class="flex flex-col gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <flux:heading>Lines</flux:heading>
                        <flux:badge size="sm" color="zinc">{{ count($items) }} {{ Str::plural('line', count($items)) }}</flux:badge>
                    </div>
                    <flux:subheading>Search by item code or name. Quantities are positive; the adjustment type sets the direction.</flux:subheading>
                </div>
                <flux:button type="button" size="sm" icon="plus" wire:click="addItem">Add line</flux:button>
            </div>

            <div class="space-y-4">
                @foreach ($items as $index => $item)
                    @php
                        $selected = $selectedItems[(int) ($item['item_id'] ?? 0)] ?? null;
                    @endphp
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40" wire:key="stock-adjustment-item-{{ $index }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-zinc-900 text-xs font-bold text-white dark:bg-zinc-100 dark:text-zinc-900">
                                    {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Line {{ $index + 1 }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($selected)
                                            <flux:badge size="sm" color="blue">{{ $selected['code'] }}</flux:badge>
                                        @endif
                                        <p class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $selected['name'] ?? 'Choose an item' }}</p>
                                    </div>
                                </div>
                            </div>
                            <flux:button type="button" size="sm" variant="ghost" icon="trash" aria-label="Remove line {{ $index + 1 }}" wire:click="removeItem({{ $index }})" />
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-12 sm:items-start">
                            <div class="sm:col-span-12 lg:col-span-5">
                                @include('livewire.partials.catalog-item-picker', [
                                    'index' => $index,
                                    'itemId' => $item['item_id'] ?? '',
                                    'errorKey' => 'items.'.$index.'.item_id',
                                ])
                            </div>

                            <flux:select wire:model="items.{{ $index }}.unit_of_measure_id" label="Unit" class="sm:col-span-6 lg:col-span-2" :disabled="! $selected" required>
                                <option value="">Unit</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->code }}</option>
                                @endforeach
                            </flux:select>

                            <flux:input wire:model="items.{{ $index }}.quantity" type="number" step="0.0001" min="0" label="Quantity" class="sm:col-span-6 lg:col-span-2" required />
                            <flux:input wire:model="items.{{ $index }}.unit_cost" type="number" step="0.000001" min="0" label="Unit cost" class="sm:col-span-6 lg:col-span-3" />
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-12 sm:items-end">
                            <flux:select wire:model="items.{{ $index }}.batch_id" label="Batch" class="sm:col-span-5" description="Leave blank for non-batch items.">
                                <option value="">No batch</option>
                                @foreach ($batches[$item['item_id'] ?? ''] ?? [] as $batch)
                                    <option value="{{ $batch['id'] }}">{{ $batch['label'] }}</option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="items.{{ $index }}.reason" label="Line note" class="sm:col-span-7" placeholder="Optional line-specific explanation" />
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('stocktaking.adjustments.index')" wire:navigate>Cancel</flux:button>
            <flux:button type="submit" variant="primary">{{ $adjustmentId ? 'Save changes' : 'Create draft' }}</flux:button>
        </div>
    </form>
</div>
