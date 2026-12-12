<div class="space-y-6">
    <x-page-header title="Catalog Items" description="Materials, equipment, and consumables available for procurement and issue.">
        <x-slot name="actions">
            @canany(['upload', 'create'], App\Domain\Catalog\Models\Item::class)
                <div class="flex flex-wrap gap-2">
                    @can('upload', App\Domain\Catalog\Models\Item::class)
                        <flux:button variant="ghost" icon="arrow-up-tray" wire:click="openImport">Upload items</flux:button>
                    @endcan
                    @can('create', App\Domain\Catalog\Models\Item::class)
                        <flux:button variant="primary" icon="plus" wire:click="openCreate">New item</flux:button>
                    @endcan
                </div>
            @endcanany
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <flux:card>
        <div class="flex flex-wrap items-center gap-3">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search code, name, brand, or MPN" icon="magnifying-glass" class="max-w-sm" />
            <flux:select wire:model.live="categoryFilter" class="max-w-48">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="trackingFilter" class="max-w-44">
                <option value="">All tracking</option>
                @foreach ($trackingOptions as $tracking)
                    <option value="{{ $tracking->value }}">{{ $tracking->label() }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="statusFilter" class="max-w-36">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </flux:select>
            <flux:spacer />
            <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $items->total() }} items</span>
        </div>

        <flux:table :paginate="$items" class="mt-4">
            <flux:table.columns>
                <flux:table.column>Code</flux:table.column>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column>Category</flux:table.column>
                <flux:table.column>Base unit</flux:table.column>
                <flux:table.column>Tracking</flux:table.column>
                <flux:table.column>Standard cost</flux:table.column>
                <flux:table.column>Reorder level</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($items as $item)
                    <flux:table.row :key="$item->id">
                        <flux:table.cell variant="strong">{{ $item->code }}</flux:table.cell>
                        <flux:table.cell>
                            <a href="{{ route('catalog.items.show', $item) }}" wire:navigate class="font-medium text-zinc-800 hover:underline dark:text-zinc-100">
                                {{ $item->name }}
                            </a>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $item->brand ?? 'No brand' }}@if ($item->model) · {{ $item->model }}@endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div>{{ $item->category?->name }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                GL {{ $item->category?->gl_code ?? '—' }} · {{ $item->item_class ?? '—' }}
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $item->baseUnit?->symbol }} <span class="text-xs text-zinc-500 dark:text-zinc-400">({{ $item->baseUnit?->code }})</span></flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" color="zinc">{{ $item->tracking_type->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>{{ number_format((float) $item->standard_cost, 2) }}</flux:table.cell>
                        <flux:table.cell>{{ number_format((float) $item->reorder_level, 2) }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$item->is_active ? 'green' : 'zinc'">
                                {{ $item->is_active ? 'Active' : 'Inactive' }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-1">
                                @can('view', $item)
                                    <flux:button size="sm" variant="ghost" icon="eye" aria-label="Open item" :href="route('catalog.items.show', $item)" wire:navigate />
                                @endcan
                                @can('update', $item)
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" aria-label="Edit item" wire:click="openEdit({{ $item->id }})" />
                                @endcan
                                @can('delete', $item)
                                    <flux:button size="sm" variant="ghost" icon="trash" aria-label="Delete item" wire:click="confirmDelete({{ $item->id }})" />
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="9" class="py-10 text-center text-zinc-500 dark:text-zinc-400">
                            No items match your filters.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @can('upload', App\Domain\Catalog\Models\Item::class)
    <flux:modal wire:model="showImportModal" class="md:w-[44rem]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Upload items</flux:heading>
                <flux:subheading>Import XLSX or CSV rows. Existing codes are updated, and blank codes are generated automatically with the next NIV code.</flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('xlsx')">XLSX template</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('csv')">CSV template</flux:button>
            </div>

            <div>
                <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-200" for="item-import-file">Spreadsheet</label>
                <input id="item-import-file" type="file" wire:model="upload" accept=".xlsx,.csv,.txt"
                    class="mt-2 block w-full text-sm text-zinc-600 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-medium dark:text-zinc-300 dark:file:bg-zinc-700" />
                @error('upload')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Maximum 5 MB. Category and base-unit codes must already exist. Optional numeric columns default to zero and booleans accept 1/0, yes/no or true/false.
                </p>
            </div>

            @if ($importSummary !== '')
                <div class="rounded-md bg-zinc-100 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">{{ $importSummary }}</div>
            @endif

            @if ($importErrors !== [])
                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($importErrors as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($latestItemImport)
                <div @if (in_array($latestItemImport->status, [\App\Domain\Catalog\Models\CatalogItemImport::STATUS_QUEUED, \App\Domain\Catalog\Models\CatalogItemImport::STATUS_PROCESSING], true)) wire:poll.5s @endif
                    class="space-y-2 rounded-md border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-medium">{{ $latestItemImport->original_filename }}</span>
                        <flux:badge size="sm" :color="$latestItemImport->status === \App\Domain\Catalog\Models\CatalogItemImport::STATUS_FAILED ? 'red' : 'zinc'">
                            {{ ucfirst($latestItemImport->status) }}
                        </flux:badge>
                    </div>

                    @if (in_array($latestItemImport->status, [\App\Domain\Catalog\Models\CatalogItemImport::STATUS_QUEUED, \App\Domain\Catalog\Models\CatalogItemImport::STATUS_PROCESSING], true))
                        <p class="text-zinc-500 dark:text-zinc-400">
                            {{ $latestItemImport->processed_rows }} of {{ $latestItemImport->total_rows }} rows processed in batches of up to 500.
                        </p>
                        @if ($latestItemImport->total_rows > 0)
                            <progress class="w-full accent-blue-600" max="{{ $latestItemImport->total_rows }}" value="{{ $latestItemImport->processed_rows }}"></progress>
                        @endif
                    @elseif ($latestItemImport->status === \App\Domain\Catalog\Models\CatalogItemImport::STATUS_COMPLETED)
                        <p class="text-zinc-600 dark:text-zinc-300">
                            {{ $latestItemImport->created_rows }} created; {{ $latestItemImport->updated_rows }} updated;
                            {{ $latestItemImport->skipped_rows }} duplicates skipped; {{ $latestItemImport->failed_rows }} rows failed.
                        </p>
                    @endif

                    @if ($latestItemImport->failure_message)
                        <p class="text-red-700 dark:text-red-300">{{ $latestItemImport->failure_message }}</p>
                    @endif

                    @if (! empty($latestItemImport->errors))
                        <div class="max-h-40 overflow-y-auto rounded bg-red-50 p-2 text-red-700 dark:bg-red-950/40 dark:text-red-300">
                            <ul class="list-disc space-y-1 pl-5">
                                @foreach (array_slice($latestItemImport->errors, 0, 50) as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            @if (count($latestItemImport->errors) > 50)
                                <p class="mt-2">Showing the first 50 row errors.</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showImportModal', false)">Close</flux:button>
                <flux:button type="button" variant="primary" icon="arrow-up-tray" wire:click="importItems">Upload items</flux:button>
            </div>
        </div>
    </flux:modal>
    @endcan

    <flux:modal wire:model="showForm" class="md:w-[48rem]">
        <form wire:submit="save" class="space-y-4">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit item' : 'New item' }}</flux:heading>
                <flux:subheading>Item codes are immutable once assigned. Leave the code blank to generate the next NIV code. Specifications and alternate units are managed from the item page.</flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.category_id" label="Category" required>
                    <option value="">Select a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->code }} · {{ $category->name }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="form.base_unit_of_measure_id" label="Base unit of measure" required>
                    <option value="">Select a unit</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->symbol }})</option>
                    @endforeach
                </flux:select>

                <!-- <flux:input wire:model="form.code" label="Code" placeholder="Auto-generated: NIV-0001 onward" :disabled="$editingId !== null" :required="$editingId !== null" /> -->
                <flux:input wire:model="form.name" label="Name" placeholder="e.g. 11kV Drop-out Fuse" required />

                <flux:input wire:model="form.item_class" label="Item class" placeholder="e.g. STOCK, CAPITAL" />

                <flux:input wire:model="form.brand" label="Brand" />
                <flux:input wire:model="form.model" label="Model" />
                <flux:input wire:model="form.manufacturer_part_number" label="Manufacturer part number" />

                <flux:select wire:model="form.tracking_type" label="Tracking type">
                    @foreach ($trackingOptions as $tracking)
                        <option value="{{ $tracking->value }}">{{ $tracking->label() }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="form.valuation_method" label="Valuation method">
                    @foreach ($valuationOptions as $valuation)
                        <option value="{{ $valuation->value }}">{{ $valuation->label() }}</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="form.minimum_stock" label="Minimum stock" />
                <flux:input wire:model="form.maximum_stock" label="Maximum stock" />
                <flux:input wire:model="form.reorder_level" label="Reorder level" />
                <flux:input wire:model="form.reorder_quantity" label="Reorder quantity" />
                <flux:input wire:model="form.standard_cost" label="Standard cost" />
                <flux:input wire:model="form.shelf_life_days" type="number" min="0" label="Shelf life (days)" />
            </div>

            <flux:textarea wire:model="form.description" label="Description" rows="2" />
            <flux:switch wire:model="form.requires_quality_inspection" label="Requires quality inspection" />
            <flux:switch wire:model="form.is_active" label="Active" description="Inactive items cannot be ordered or issued." />

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showForm', false)">Cancel</flux:button>
                <flux:button type="submit" variant="primary">{{ $editingId ? 'Save changes' : 'Create item' }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showDeleteModal" class="md:w-96">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Delete item</flux:heading>
                <flux:subheading>Items with batches or serial numbers cannot be deleted.</flux:subheading>
            </div>
            <p class="text-sm text-zinc-600 dark:text-zinc-300">
                Delete <span class="font-semibold">{{ $deletingName }}</span>?
            </p>
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showDeleteModal', false)">Cancel</flux:button>
                <flux:button type="button" variant="danger" wire:click="delete">Delete item</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
