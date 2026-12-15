<div class="space-y-6">
    <x-page-header :title="$returnId ? 'Edit supplier return' : 'New supplier return'" description="Return rejected or excess stock to the supplier.">
        <x-slot name="actions">
            <flux:button variant="ghost" icon="arrow-left" :href="route('receiving.returns.index')" wire:navigate>All supplier returns</flux:button>
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading>Return details</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="form.grn_id" label="Goods received note">
                    <option value="">Not linked</option>
                    @foreach ($grns as $grn)
                        <option value="{{ $grn->id }}">{{ $grn->document_number }} — {{ $grn->supplier?->name }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="form.supplier_id" label="Supplier" required>
                    <option value="">Select supplier</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="form.warehouse_id" label="Warehouse" required>
                    <option value="">Select warehouse</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="form.return_date" type="date" label="Return date" />
                <flux:input wire:model="form.credit_note_number" label="Credit note number" />
                <flux:textarea wire:model="form.reason" label="Reason" rows="2" required />
            </div>
        </flux:card>

        <flux:card class="space-y-5">
            <div class="flex flex-col gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <flux:heading>Return lines</flux:heading>
                        <flux:badge size="sm" color="zinc">{{ count($items) }} {{ Str::plural('line', count($items)) }}</flux:badge>
                    </div>
                    <flux:subheading>Search by item code or name. Posting validates stock in the selected warehouse.</flux:subheading>
                </div>
                <flux:button type="button" icon="plus" wire:click="addLine">Add line</flux:button>
            </div>

            <div class="space-y-4">
                @foreach ($items as $index => $line)
                    @php
                        $selected = $selectedItems[(int) ($line['item_id'] ?? 0)] ?? null;
                    @endphp
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40" wire:key="supplier-return-item-{{ $index }}">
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
                                            @if ($selected['unit'] !== '')
                                                <flux:badge size="sm" color="zinc">{{ $selected['unit'] }}</flux:badge>
                                            @endif
                                        @endif
                                        <p class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $selected['name'] ?? 'Choose an item' }}</p>
                                    </div>
                                </div>
                            </div>
                            <flux:button type="button" size="sm" variant="danger" icon="trash" wire:click="removeLine({{ $index }})">Remove</flux:button>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-12 sm:items-start">
                            <div class="sm:col-span-12 lg:col-span-5">
                                @include('livewire.partials.catalog-item-picker', [
                                    'index' => $index,
                                    'itemId' => $line['item_id'] ?? '',
                                    'errorKey' => 'items.'.$index.'.item_id',
                                ])
                            </div>

                            <flux:input wire:model="items.{{ $index }}.quantity" type="number" step="0.0001" min="0.0001" label="Quantity" class="sm:col-span-6 lg:col-span-2" required />
                            <flux:input wire:model="items.{{ $index }}.unit_cost" type="number" step="0.000001" min="0" label="Unit cost" class="sm:col-span-6 lg:col-span-2" required />

                            <flux:select wire:model="items.{{ $index }}.batch_id" label="Batch" class="sm:col-span-6 lg:col-span-3">
                                <option value="">Not batched</option>
                                @foreach ($batchesByItem[(int) ($line['item_id'] ?? 0)] ?? [] as $batch)
                                    <option value="{{ $batch->id }}">{{ $batch->batch_number }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <flux:input wire:model="items.{{ $index }}.serial_numbers" label="Serial numbers" placeholder="Comma separated" />
                            <flux:select wire:model="items.{{ $index }}.condition" label="Condition">
                                @foreach ($conditionOptions as $condition)
                                    <option value="{{ $condition->value }}">{{ $condition->label() }}</option>
                                @endforeach
                            </flux:select>
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('receiving.returns.index')" wire:navigate>Cancel</flux:button>
            <flux:button type="submit" variant="primary">{{ $returnId ? 'Save changes' : 'Create draft' }}</flux:button>
        </div>
    </form>
</div>
