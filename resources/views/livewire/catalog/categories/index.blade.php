<div class="space-y-6">
    <x-page-header title="Item Categories" description="Hierarchical classification for catalog items and stock reporting.">
        <x-slot name="actions">
            @canany(['upload', 'create'], App\Domain\Catalog\Models\ItemCategory::class)
                <div class="flex flex-wrap gap-2">
                    @can('upload', App\Domain\Catalog\Models\ItemCategory::class)
                        <flux:button variant="ghost" icon="arrow-up-tray" wire:click="openImport">Upload categories</flux:button>
                    @endcan
                    @can('create', App\Domain\Catalog\Models\ItemCategory::class)
                        <flux:button variant="primary" icon="plus" wire:click="openCreate">New category</flux:button>
                    @endcan
                </div>
            @endcanany
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <flux:card>
        <div class="flex flex-wrap items-center gap-3">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search categories" icon="magnifying-glass" class="max-w-sm" />
            <flux:spacer />
            <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $categories->total() }} categories</span>
        </div>

        <flux:table :paginate="$categories" class="mt-4">
            <flux:table.columns>
                <flux:table.column>Code</flux:table.column>
                <flux:table.column>Category</flux:table.column>
                <flux:table.column>GL code</flux:table.column>
                <flux:table.column>Item class</flux:table.column>
                <flux:table.column>Parent</flux:table.column>
                <flux:table.column>Items</flux:table.column>
                <flux:table.column>Tracking</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($categories as $category)
                    <flux:table.row :key="$category->id">
                        <flux:table.cell variant="strong">{{ $category->code }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-zinc-100">{{ $category->name }}</div>
                            @if ($category->description)
                                <div class="max-w-xs truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $category->description }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $category->gl_code ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $category->item_class ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $category->parent?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <div>{{ $category->items_count }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $category->children_count }} subcategories</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-wrap gap-1">
                                @if ($category->track_batches)
                                    <flux:badge size="sm" color="blue">Batches</flux:badge>
                                @endif
                                @if ($category->track_serials)
                                    <flux:badge size="sm" color="purple">Serials</flux:badge>
                                @endif
                                @if (! $category->track_batches && ! $category->track_serials)
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">None</span>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$category->is_active ? 'green' : 'zinc'">
                                {{ $category->is_active ? 'Active' : 'Inactive' }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <div class="flex justify-end gap-1">
                                @can('update', $category)
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" aria-label="Edit category" wire:click="openEdit({{ $category->id }})" />
                                @endcan
                                @can('delete', $category)
                                    <flux:button size="sm" variant="ghost" icon="trash" aria-label="Delete category" wire:click="confirmDelete({{ $category->id }})" />
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="9" class="py-10 text-center text-zinc-500 dark:text-zinc-400">
                            No categories match your search.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showForm" class="md:w-[34rem]">
        <form wire:submit="save" class="space-y-4">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit category' : 'New category' }}</flux:heading>
                <flux:subheading>Categories nest up to five levels. Codes are immutable.</flux:subheading>
            </div>

            <flux:select wire:model="form.parent_id" label="Parent category">
                <option value="">Top-level category</option>
                @foreach ($parents as $parent)
                    <option value="{{ $parent->id }}">{{ $parent->code }} · {{ $parent->name }}</option>
                @endforeach
            </flux:select>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.code" label="Code" placeholder="e.g. CAT-CABLE" :disabled="$editingId !== null" required />
                <!-- <flux:input wire:model="form.gl_code" label="GL code" placeholder="Auto-generated from 2400001 when blank" /> -->
                <flux:input wire:model="form.item_class" label="Item class" />
            </div>
                       
            <flux:input wire:model="form.name" label="Name" placeholder="e.g. Cables & Conductors" required />
            
            <flux:textarea wire:model="form.description" label="Description" rows="2" />

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:switch wire:model="form.track_batches" label="Track batches" />
                <flux:switch wire:model="form.track_serials" label="Track serials" />
            </div>
            <flux:switch wire:model="form.requires_quality_inspection" label="Requires quality inspection" />
            <flux:switch wire:model="form.is_active" label="Active" />

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showForm', false)">Cancel</flux:button>
                <flux:button type="submit" variant="primary">{{ $editingId ? 'Save changes' : 'Create category' }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @can('upload', App\Domain\Catalog\Models\ItemCategory::class)
    <flux:modal wire:model="showImportModal" class="md:w-[40rem]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Upload categories</flux:heading>
                <flux:subheading>Import XLSX or CSV rows. Codes are immutable; existing codes are updated and blank cells keep current values.</flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('xlsx')">XLSX template</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('csv')">CSV template</flux:button>
            </div>

            <div>
                <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-200" for="category-import-file">Spreadsheet</label>
                <input id="category-import-file" type="file" wire:model="upload" accept=".xlsx,.csv,.txt"
                    class="mt-2 block w-full text-sm text-zinc-600 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-medium dark:text-zinc-300 dark:file:bg-zinc-700" />
                @error('upload')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Maximum 5 MB. Parent codes may refer to an existing category or another row in the same file.</p>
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

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showImportModal', false)">Close</flux:button>
                <flux:button type="button" variant="primary" icon="arrow-up-tray" wire:click="importCategories">Upload categories</flux:button>
            </div>
        </div>
    </flux:modal>
    @endcan

    <flux:modal wire:model="showDeleteModal" class="md:w-96">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Delete category</flux:heading>
                <flux:subheading>Categories with items or subcategories cannot be deleted.</flux:subheading>
            </div>
            <p class="text-sm text-zinc-600 dark:text-zinc-300">
                Delete <span class="font-semibold">{{ $deletingName }}</span>?
            </p>
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showDeleteModal', false)">Cancel</flux:button>
                <flux:button type="button" variant="danger" wire:click="delete">Delete category</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
