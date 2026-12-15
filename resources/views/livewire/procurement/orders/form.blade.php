<div class="space-y-6">
    <x-page-header :title="$orderId ? 'Edit purchase order' : 'New purchase order'" description="Commit to a supplier against an approved requisition or accepted quotation.">
        <x-slot name="actions">
            <flux:button variant="ghost" icon="arrow-left" :href="route('procurement.orders.index')" wire:navigate>All purchase orders</flux:button>
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    @if (! $allowUnsourced && $form['purchase_requisition_id'] === '' && $form['supplier_quotation_id'] === '')
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Sourcing required">
            Purchase orders must trace to an accepted quotation or an approved requisition. Select a source below or start from an approved document.
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading>Order details</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <flux:select wire:model.live="form.supplier_quotation_id" label="Accepted quotation">
                    <option value="">No quotation</option>
                    @foreach ($quotations as $quotation)
                        <option value="{{ $quotation->id }}">{{ $quotation->document_number }} — {{ $quotation->supplier?->name }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="form.purchase_requisition_id" label="Approved requisition">
                    <option value="">No requisition</option>
                    @foreach ($requisitions as $requisition)
                        <option value="{{ $requisition->id }}">{{ $requisition->document_number }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.supplier_id" label="Supplier" required>
                    <option value="">Select supplier</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.delivery_warehouse_id" label="Delivery warehouse" required>
                    <option value="">Select warehouse</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.currency" label="Currency" maxlength="3" required />
                <flux:input wire:model="form.payment_terms" label="Payment terms" />
                <flux:input wire:model="form.incoterms" label="Incoterms" maxlength="20" />
                <flux:input wire:model="form.expected_delivery_date" type="date" label="Expected delivery" />
            </div>
        </flux:card>

        <flux:card class="space-y-5">
            <div class="flex flex-col gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <flux:heading>Order lines</flux:heading>
                        <flux:badge size="sm" color="zinc">{{ count($items) }} {{ Str::plural('line', count($items)) }}</flux:badge>
                    </div>
                    <flux:subheading>Search by item code or name. Quantities and prices use fixed decimal precision.</flux:subheading>
                </div>
                <flux:button type="button" size="sm" icon="plus" wire:click="addItem">Add line</flux:button>
            </div>

            <div class="space-y-4">
                @foreach ($items as $index => $item)
                    @php
                        $selected = $selectedItems[(int) ($item['item_id'] ?? 0)] ?? null;
                        $lineTotal = \App\Support\Decimal::multiply((string) $item['ordered_quantity'], (string) $item['unit_price'], \App\Support\Decimal::MONEY_SCALE);
                    @endphp
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40" wire:key="order-item-{{ $index }}">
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

                            <flux:input wire:model="items.{{ $index }}.ordered_quantity" type="number" step="0.0001" min="0" label="Quantity" class="sm:col-span-6 lg:col-span-2" required />
                            <flux:input wire:model="items.{{ $index }}.unit_price" type="number" step="0.0001" min="0" label="Unit price" class="sm:col-span-6 lg:col-span-3" required />
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-12 sm:items-end">
                            <flux:input wire:model="items.{{ $index }}.tax_rate" type="number" step="0.0001" min="0" max="100" label="Tax %" class="sm:col-span-3" required />
                            <flux:input wire:model="items.{{ $index }}.discount_amount" type="number" step="0.01" min="0" label="Discount" class="sm:col-span-3" required />
                            <flux:input wire:model="items.{{ $index }}.required_by" type="date" label="Required by" class="sm:col-span-3" />
                            <div class="sm:col-span-3">
                                <flux:label>Line total</flux:label>
                                <div class="mt-2 text-right font-mono text-sm font-medium">{{ number_format((float) $lineTotal, 2) }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('procurement.orders.index')" wire:navigate>Cancel</flux:button>
            <flux:button type="submit" variant="primary">{{ $orderId ? 'Save changes' : 'Create order' }}</flux:button>
        </div>
    </form>
</div>
