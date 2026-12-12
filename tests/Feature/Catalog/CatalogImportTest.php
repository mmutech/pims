<?php

use App\Domain\Catalog\Models\CatalogItemImport;
use App\Domain\Catalog\Models\Item;
use App\Domain\Catalog\Models\ItemCategory;
use App\Domain\Catalog\Models\UnitOfMeasure;
use App\Domain\Catalog\Services\CatalogImportService;
use App\Domain\Catalog\Services\CatalogService;
use App\DTOs\Catalog\CategoryData;
use App\Jobs\Catalog\PrepareCatalogItemImport;
use App\Jobs\Catalog\ProcessCatalogItemImportBatch;
use App\Livewire\Catalog\Categories\Index as CategoriesIndex;
use App\Livewire\Catalog\Items\Index as ItemsIndex;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

it('imports categories, resolves parent codes in the file, and skips duplicates', function () {
    $existingParent = ItemCategory::factory()->create(['code' => 'PARENT-EXISTING']);

    $result = app(CatalogImportService::class)->importCategories(collect([
        ['code' => 'child-1', 'name' => 'Child One', 'parent_code' => 'parent-existing'],
        ['code' => 'parent-new', 'name' => 'Parent New', 'gl_code' => 'GL-4000'],
        ['code' => 'child-2', 'name' => 'Child Two', 'parent_code' => 'parent-new'],
        ['code' => 'CHILD-1', 'name' => 'Duplicate child'],
        ['code' => 'bad-parent', 'name' => 'Bad parent', 'parent_code' => 'missing'],
    ])->map(fn (array $row) => collect($row)));

    expect($result->created)->toBe(3)
        ->and($result->updated)->toBe(0)
        ->and($result->skipped)->toBe(1)
        ->and($result->failed())->toBe(1)
        ->and($result->errors[0])->toContain('Row 6:')
        ->and(ItemCategory::where('code', 'CHILD-1')->value('parent_id'))->toBe($existingParent->id)
        ->and(ItemCategory::where('code', 'CHILD-2')->value('parent_id'))
        ->toBe(ItemCategory::where('code', 'PARENT-NEW')->value('id'))
        ->and(ItemCategory::where('code', 'PARENT-NEW')->value('gl_code'))->toBe('GL-4000');
});

it('updates existing categories by code and keeps blank cells unchanged', function () {
    $existing = ItemCategory::factory()->create([
        'code' => 'CAT-EXISTING',
        'name' => 'Old Name',
        'gl_code' => 'GL-100',
        'description' => 'Old description',
        'track_batches' => true,
        'requires_quality_inspection' => true,
    ]);

    $result = app(CatalogImportService::class)->importCategories(collect([
        ['code' => 'cat-existing', 'name' => 'New Name'],
    ])->map(fn (array $row) => collect($row)));

    $existing->refresh();

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($result->skipped)->toBe(0)
        ->and($result->failed())->toBe(0)
        ->and($existing->name)->toBe('New Name')
        ->and($existing->gl_code)->toBe('GL-100')
        ->and($existing->description)->toBe('Old description')
        ->and($existing->track_batches)->toBeTrue()
        ->and($existing->requires_quality_inspection)->toBeTrue();
});

it('edits a category GL code', function () {
    $category = ItemCategory::factory()->create();
    $unit = UnitOfMeasure::factory()->create();
    $item = Item::factory()->forCategory($category)->create([
        'base_unit_of_measure_id' => $unit->id,
    ]);

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(CategoriesIndex::class)
        ->call('openEdit', $category->id)
        ->set('form.gl_code', 'GL-4100')
        ->call('save')
        ->assertHasNoErrors();

    expect($item->refresh()->category->gl_code)->toBe('GL-4100');
});

it('edits an item class on the item form', function () {
    $category = ItemCategory::factory()->create();
    $unit = UnitOfMeasure::factory()->create();
    $item = Item::factory()->forCategory($category)->create([
        'base_unit_of_measure_id' => $unit->id,
    ]);

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(ItemsIndex::class)
        ->call('openEdit', $item->id)
        ->set('form.item_class', 'CAPITAL')
        ->call('save')
        ->assertHasNoErrors();

    expect($item->refresh()->item_class)->toBe('CAPITAL');
});

it('generates unique sequential GL codes while preserving supplied codes', function () {
    $service = app(CatalogService::class);

    $makeCategory = fn (string $code, ?string $glCode = null) => CategoryData::fromArray([
        'code' => $code,
        'name' => $code,
        'gl_code' => $glCode,
    ]);

    $first = $service->createCategory($makeCategory('CAT-GL-1'));
    $second = $service->createCategory($makeCategory('CAT-GL-2'));
    $manual = $service->createCategory($makeCategory('CAT-GL-MANUAL', '2400100'));
    $afterManual = $service->createCategory($makeCategory('CAT-GL-3'));

    expect($first->gl_code)->toBe('2400001')
        ->and($second->gl_code)->toBe('2400002')
        ->and($manual->gl_code)->toBe('2400100')
        ->and($afterManual->gl_code)->toBe('2400101')
        ->and(fn () => $service->createCategory($makeCategory('CAT-GL-DUPLICATE', '2400100')))
        ->toThrow(DomainException::class, 'already in use');
});

it('moves an existing category under a parent created in the same upload', function () {
    $child = ItemCategory::factory()->create(['code' => 'CHILD-MOVE']);

    $result = app(CatalogImportService::class)->importCategories(collect([
        ['code' => 'child-move', 'parent_code' => 'parent-uploaded'],
        ['code' => 'parent-uploaded', 'name' => 'Uploaded Parent'],
    ])->map(fn (array $row) => collect($row)));

    expect($result->created)->toBe(1)
        ->and($result->updated)->toBe(1)
        ->and($result->failed())->toBe(0)
        ->and($child->refresh()->parent?->code)->toBe('PARENT-UPLOADED');
});

it('imports items with fixed-precision values and reports invalid rows', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-ELEC']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);

    $result = app(CatalogImportService::class)->importItems(collect([
        [
            'code' => 'itm-1',
            'name' => 'Insulator',
            'category_code' => 'cat-elec',
            'item_class' => 'STOCK',
            'base_unit_code' => 'ea',
            'tracking_type' => 'Batch',
            'minimum_stock' => '10.5',
            'maximum_stock' => '100',
            'reorder_level' => '5',
            'reorder_quantity' => '20',
            'standard_cost' => '12.3456',
            'valuation_method' => 'fifo',
            'requires_quality_inspection' => 'no',
        ],
        [
            'code' => 'ITM-1',
            'name' => 'Duplicate',
            'category_code' => 'CAT-ELEC',
            'base_unit_code' => 'EA',
        ],
        [
            'code' => 'ITM-2',
            'name' => 'Bad category',
            'category_code' => 'CAT-MISSING',
            'base_unit_code' => 'EA',
        ],
        [
            'code' => 'ITM-3',
            'name' => 'Bad cost',
            'category_code' => 'CAT-ELEC',
            'base_unit_code' => 'EA',
            'standard_cost' => 'abc',
        ],
    ])->map(fn (array $row) => collect($row)));

    $item = Item::where('code', 'ITM-1')->firstOrFail();

    expect($result->created)->toBe(1)
        ->and($result->updated)->toBe(0)
        ->and($result->skipped)->toBe(1)
        ->and($result->failed())->toBe(2)
        ->and($item->category_id)->toBe($category->id)
        ->and($item->base_unit_of_measure_id)->toBe($unit->id)
        ->and($item->item_class)->toBe('STOCK')
        ->and($item->tracking_type->value)->toBe('batch')
        ->and($item->minimum_stock)->toBe('10.5000')
        ->and($item->standard_cost)->toBe('12.3456')
        ->and($item->requires_quality_inspection)->toBeFalse()
        ->and($item->units()->where('is_base', true)->count())->toBe(1);
});

it('generates item codes for import rows with a blank code', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-GENERATED']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);

    $result = app(CatalogImportService::class)->importItems(collect([
        ['name' => 'Generated One', 'category_code' => $category->code, 'base_unit_code' => $unit->code],
        ['code' => '', 'name' => 'Generated Two', 'category_code' => $category->code, 'base_unit_code' => $unit->code],
    ])->map(fn (array $row) => collect($row)));

    expect($result->created)->toBe(2)
        ->and($result->failed())->toBe(0)
        ->and(Item::where('name', 'Generated One')->value('code'))->toBe('NIV-0001')
        ->and(Item::where('name', 'Generated Two')->value('code'))->toBe('NIV-0002');
});

it('generates an item code from the catalog form when the code is blank', function () {
    $category = ItemCategory::factory()->create();
    $unit = UnitOfMeasure::factory()->create();

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(ItemsIndex::class)
        ->call('openCreate')
        ->set('form.category_id', (string) $category->id)
        ->set('form.base_unit_of_measure_id', (string) $unit->id)
        ->set('form.name', 'Generated from form')
        ->set('form.code', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Item::where('name', 'Generated from form')->value('code'))->toBe('NIV-0001');
});

it('updates existing items by code and preserves specifications, units and blank cells', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-ELEC']);
    $newCategory = ItemCategory::factory()->create(['code' => 'CAT-TOOLS']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);
    $box = UnitOfMeasure::factory()->create(['code' => 'BOX']);

    $item = Item::factory()->forCategory($category)->create([
        'code' => 'ITM-EXIST',
        'name' => 'Old name',
        'item_class' => 'OLD-CLASS',
        'base_unit_of_measure_id' => $unit->id,
        'minimum_stock' => '5.0000',
        'standard_cost' => '10.0000',
    ]);

    $item->specifications()->create([
        'attribute' => 'Voltage',
        'value' => '11kV',
        'sort_order' => 0,
    ]);

    $item->units()->create([
        'unit_of_measure_id' => $box->id,
        'conversion_factor' => '12.000000',
        'is_base' => false,
    ]);

    $result = app(CatalogImportService::class)->importItems(collect([
        [
            'code' => 'itm-exist',
            'name' => 'New name',
            'category_code' => 'cat-tools',
            'item_class' => 'CONSUMABLE',
        ],
    ])->map(fn (array $row) => collect($row)));

    $item->refresh()->load(['specifications', 'units']);

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and($result->skipped)->toBe(0)
        ->and($result->failed())->toBe(0)
        ->and($item->name)->toBe('New name')
        ->and($item->item_class)->toBe('CONSUMABLE')
        ->and($item->category_id)->toBe($newCategory->id)
        ->and($item->base_unit_of_measure_id)->toBe($unit->id)
        ->and($item->minimum_stock)->toBe('5.0000')
        ->and($item->standard_cost)->toBe('10.0000')
        ->and($item->specifications)->toHaveCount(1)
        ->and($item->specifications->first()->attribute)->toBe('Voltage')
        ->and($item->units->where('is_base', false))->toHaveCount(1)
        ->and((string) $item->units->firstWhere('unit_of_measure_id', $box->id)->conversion_factor)->toBe('12.000000');
});

it('restores a soft-deleted item when its code is imported again', function () {
    $item = Item::factory()->create(['code' => 'ITM-DELETED', 'name' => 'Deleted item']);
    $item->delete();

    $result = app(CatalogImportService::class)->importItems(collect([
        ['code' => 'itm-deleted', 'name' => 'Restored item'],
    ])->map(fn (array $row) => collect($row)));

    expect($result->created)->toBe(0)
        ->and($result->updated)->toBe(1)
        ->and(Item::where('code', 'ITM-DELETED')->whereNull('deleted_at')->firstOrFail()->name)
        ->toBe('Restored item');
});

it('uploads a spreadsheet through the category screen and offers both templates', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(CategoriesIndex::class)
        ->call('openImport')
        ->assertSet('showImportModal', true)
        ->set('upload', UploadedFile::fake()->createWithContent('categories.csv', "code,name,parent_code\nCAT-A,Alpha,\nCAT-B,Beta,CAT-A\n"))
        ->call('importCategories')
        ->assertSet('importSummary', '2 categories created; 0 categories updated.')
        ->assertSet('importErrors', []);

    expect(ItemCategory::where('code', 'CAT-B')->firstOrFail()->parent?->code)->toBe('CAT-A');

    Livewire::test(CategoriesIndex::class)
        ->call('downloadTemplate', 'xlsx')
        ->assertFileDownloaded('item-categories-template.xlsx');

    Livewire::test(CategoriesIndex::class)
        ->call('downloadTemplate', 'csv')
        ->assertFileDownloaded('item-categories-template.csv');
});

it('uploads an existing category code as an update', function () {
    ItemCategory::factory()->create(['code' => 'CAT-UPLOAD', 'name' => 'Before']);

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(CategoriesIndex::class)
        ->call('openImport')
        ->set('upload', UploadedFile::fake()->createWithContent('categories.csv', "code,name\nCAT-UPLOAD,After\n"))
        ->call('importCategories')
        ->assertSet('importSummary', '0 categories created; 1 category updated.')
        ->assertSet('importErrors', []);

    expect(ItemCategory::where('code', 'CAT-UPLOAD')->value('name'))->toBe('After');
});

it('uploads items through the item screen', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-TOOLS']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);
    Storage::fake('local');
    Bus::fake();

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(ItemsIndex::class)
        ->call('openImport')
        ->set('upload', UploadedFile::fake()->createWithContent('items.csv', "code,name,category_code,base_unit_code,standard_cost\nITM-100,Hammer,CAT-TOOLS,EA,1500.50\n"))
        ->call('importItems')
        ->assertSet('importSummary', 'Upload queued. Rows will be processed in batches of up to 500.')
        ->assertSee('Queued');

    $import = CatalogItemImport::firstOrFail();

    expect($import->status)->toBe(CatalogItemImport::STATUS_QUEUED)
        ->and(Storage::disk('local')->exists($import->source_path))->toBeTrue();

    Bus::assertDispatched(PrepareCatalogItemImport::class, fn (PrepareCatalogItemImport $job): bool => $job->importId === $import->id
        && $job->connection === 'database');
});

it('prepares queued uploads as 500-row and remainder chunks', function () {
    Storage::fake('local');
    Bus::fake();

    $user = User::factory()->superAdmin()->create();
    $import = CatalogItemImport::create([
        'user_id' => $user->id,
        'original_filename' => 'items.csv',
    ]);

    $csv = "code,name\n";
    for ($index = 1; $index <= 501; $index++) {
        $csv .= "ITEM-{$index},Item {$index}\n";
    }

    $sourcePath = "catalog-item-imports/{$import->id}/items.csv";
    Storage::disk('local')->put($sourcePath, $csv);
    $import->update(['source_path' => $sourcePath]);

    (new PrepareCatalogItemImport($import->id))->handle();
    $import->refresh();

    expect($import->status)->toBe(CatalogItemImport::STATUS_PROCESSING)
        ->and($import->total_rows)->toBe(501);

    Bus::assertChained([
        fn (ProcessCatalogItemImportBatch $job): bool => $job->offset === 0 && $job->rowCount === 500,
        fn (ProcessCatalogItemImportBatch $job): bool => $job->offset === 500 && $job->rowCount === 1,
    ]);
});

it('tracks item import progress and duplicate codes across queued chunks', function () {
    Storage::fake('local');
    $category = ItemCategory::factory()->create(['code' => 'CAT-CHUNK']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);
    $user = User::factory()->superAdmin()->create();
    $sourcePath = 'catalog-item-imports/source.csv';
    Storage::disk('local')->put($sourcePath, 'source');

    $import = CatalogItemImport::create([
        'user_id' => $user->id,
        'original_filename' => 'items.csv',
        'source_path' => $sourcePath,
        'status' => CatalogItemImport::STATUS_PROCESSING,
        'total_rows' => 2,
    ]);

    $firstChunk = "catalog-item-import-chunks/{$import->id}/000000.json";
    $secondChunk = "catalog-item-import-chunks/{$import->id}/000001.json";
    $row = [
        'code' => 'ITM-CHUNK',
        'name' => 'Chunked Item',
        'category_code' => $category->code,
        'base_unit_code' => $unit->code,
    ];
    Storage::disk('local')->put($firstChunk, json_encode([$row], JSON_THROW_ON_ERROR));
    Storage::disk('local')->put($secondChunk, json_encode([$row], JSON_THROW_ON_ERROR));

    (new ProcessCatalogItemImportBatch($import->id, 0, 1, $firstChunk))->handle(app(CatalogImportService::class));
    $import->refresh();

    expect($import->processed_rows)->toBe(1)
        ->and($import->status)->toBe(CatalogItemImport::STATUS_PROCESSING)
        ->and($import->seen_codes)->toBe(['ITM-CHUNK']);

    (new ProcessCatalogItemImportBatch($import->id, 1, 1, $secondChunk))->handle(app(CatalogImportService::class));
    $import->refresh();

    expect($import->processed_rows)->toBe(2)
        ->and($import->status)->toBe(CatalogItemImport::STATUS_COMPLETED)
        ->and($import->created_rows)->toBe(1)
        ->and($import->skipped_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0)
        ->and(Item::where('code', 'ITM-CHUNK')->count())->toBe(1)
        ->and(Storage::disk('local')->exists($sourcePath))->toBeFalse();
});

it('updates an existing item code in a queued batch', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-TOOLS']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);
    $item = Item::factory()->forCategory($category)->create([
        'code' => 'ITM-200',
        'name' => 'Before',
        'base_unit_of_measure_id' => $unit->id,
        'standard_cost' => '100.0000',
    ]);
    Storage::fake('local');
    $user = User::factory()->superAdmin()->create();
    $import = CatalogItemImport::create([
        'user_id' => $user->id,
        'original_filename' => 'items.csv',
        'status' => CatalogItemImport::STATUS_PROCESSING,
        'total_rows' => 1,
    ]);
    $chunkPath = "catalog-item-import-chunks/{$import->id}/000000.json";
    Storage::disk('local')->put($chunkPath, json_encode([[
        'code' => 'ITM-200',
        'name' => 'After',
        'category_code' => $category->code,
        'base_unit_code' => $unit->code,
    ]], JSON_THROW_ON_ERROR));

    (new ProcessCatalogItemImportBatch($import->id, 0, 1, $chunkPath))->handle(app(CatalogImportService::class));
    $item->refresh();
    $import->refresh();

    expect($item->name)->toBe('After')
        ->and($item->standard_cost)->toBe('100.0000')
        ->and($import->status)->toBe(CatalogItemImport::STATUS_COMPLETED)
        ->and($import->updated_rows)->toBe(1);
});

it('does not allow a non-creator role to open catalog uploads', function () {
    $this->actingAs(User::factory()->withRole('Store Officer')->create());

    Livewire::test(CategoriesIndex::class)->call('openImport')->assertForbidden();
    Livewire::test(ItemsIndex::class)->call('openImport')->assertForbidden();
});

it('restricts catalog uploads to system and super administrators', function () {
    $role = Role::create(['name' => 'Catalog Editor', 'guard_name' => 'web']);
    $role->givePermissionTo([
        Permissions::CATEGORIES_VIEW,
        Permissions::CATEGORIES_CREATE,
        Permissions::ITEMS_VIEW,
        Permissions::ITEMS_CREATE,
    ]);

    $editor = User::factory()->create();
    $editor->assignRole($role);
    $this->actingAs($editor);

    Livewire::test(CategoriesIndex::class)
        ->assertSee('New category')
        ->assertDontSee('Upload categories')
        ->call('openImport')
        ->assertForbidden();
    Livewire::test(CategoriesIndex::class)->call('importCategories')->assertForbidden();
    Livewire::test(CategoriesIndex::class)->call('downloadTemplate', 'csv')->assertForbidden();
    Livewire::test(ItemsIndex::class)
        ->assertSee('New item')
        ->assertDontSee('Upload items')
        ->call('openImport')
        ->assertForbidden();
    Livewire::test(ItemsIndex::class)->call('importItems')->assertForbidden();
    Livewire::test(ItemsIndex::class)->call('downloadTemplate', 'csv')->assertForbidden();

    $this->actingAs(User::factory()->withRole('System Administrator')->create());

    Livewire::test(CategoriesIndex::class)
        ->assertSee('Upload categories')
        ->call('openImport')
        ->assertSet('showImportModal', true);
    Livewire::test(CategoriesIndex::class)
        ->call('downloadTemplate', 'csv')
        ->assertFileDownloaded('item-categories-template.csv');
    Livewire::test(ItemsIndex::class)
        ->assertSee('Upload items')
        ->call('openImport')
        ->assertSet('showImportModal', true);
    Livewire::test(ItemsIndex::class)
        ->call('downloadTemplate', 'csv')
        ->assertFileDownloaded('catalog-items-template.csv');

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(CategoriesIndex::class)->call('openImport')->assertSet('showImportModal', true);
    Livewire::test(ItemsIndex::class)->call('openImport')->assertSet('showImportModal', true);
});
