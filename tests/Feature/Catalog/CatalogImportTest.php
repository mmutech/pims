<?php

use App\Domain\Catalog\Models\Item;
use App\Domain\Catalog\Models\ItemCategory;
use App\Domain\Catalog\Models\UnitOfMeasure;
use App\Domain\Catalog\Services\CatalogImportService;
use App\Livewire\Catalog\Categories\Index as CategoriesIndex;
use App\Livewire\Catalog\Items\Index as ItemsIndex;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

it('imports categories, resolves parent codes in the file, and skips duplicates', function () {
    $existingParent = ItemCategory::factory()->create(['code' => 'PARENT-EXISTING']);

    $result = app(CatalogImportService::class)->importCategories(collect([
        ['code' => 'child-1', 'name' => 'Child One', 'parent_code' => 'parent-existing'],
        ['code' => 'parent-new', 'name' => 'Parent New'],
        ['code' => 'child-2', 'name' => 'Child Two', 'parent_code' => 'parent-new'],
        ['code' => 'CHILD-1', 'name' => 'Duplicate child'],
        ['code' => 'bad-parent', 'name' => 'Bad parent', 'parent_code' => 'missing'],
    ])->map(fn (array $row) => collect($row)));

    expect($result->created)->toBe(3)
        ->and($result->skipped)->toBe(1)
        ->and($result->failed())->toBe(1)
        ->and($result->errors[0])->toContain('Row 6:')
        ->and(ItemCategory::where('code', 'CHILD-1')->value('parent_id'))->toBe($existingParent->id)
        ->and(ItemCategory::where('code', 'CHILD-2')->value('parent_id'))
        ->toBe(ItemCategory::where('code', 'PARENT-NEW')->value('id'));
});

it('imports items with fixed-precision values and reports invalid rows', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-ELEC']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);

    $result = app(CatalogImportService::class)->importItems(collect([
        [
            'code' => 'itm-1',
            'name' => 'Insulator',
            'category_code' => 'cat-elec',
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
        ->and($result->skipped)->toBe(1)
        ->and($result->failed())->toBe(2)
        ->and($item->category_id)->toBe($category->id)
        ->and($item->base_unit_of_measure_id)->toBe($unit->id)
        ->and($item->tracking_type->value)->toBe('batch')
        ->and($item->minimum_stock)->toBe('10.5000')
        ->and($item->standard_cost)->toBe('12.3456')
        ->and($item->requires_quality_inspection)->toBeFalse()
        ->and($item->units()->where('is_base', true)->count())->toBe(1);
});

it('uploads a spreadsheet through the category screen and offers both templates', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(CategoriesIndex::class)
        ->call('openImport')
        ->assertSet('showImportModal', true)
        ->set('upload', UploadedFile::fake()->createWithContent('categories.csv', "code,name,parent_code\nCAT-A,Alpha,\nCAT-B,Beta,CAT-A\n"))
        ->call('importCategories')
        ->assertSet('importSummary', '2 categories created; 0 duplicate codes skipped.')
        ->assertSet('importErrors', []);

    expect(ItemCategory::where('code', 'CAT-B')->firstOrFail()->parent?->code)->toBe('CAT-A');

    Livewire::test(CategoriesIndex::class)
        ->call('downloadTemplate', 'xlsx')
        ->assertFileDownloaded('item-categories-template.xlsx');

    Livewire::test(CategoriesIndex::class)
        ->call('downloadTemplate', 'csv')
        ->assertFileDownloaded('item-categories-template.csv');
});

it('uploads items through the item screen', function () {
    $category = ItemCategory::factory()->create(['code' => 'CAT-TOOLS']);
    $unit = UnitOfMeasure::factory()->create(['code' => 'EA']);

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(ItemsIndex::class)
        ->call('openImport')
        ->set('upload', UploadedFile::fake()->createWithContent('items.csv', "code,name,category_code,base_unit_code,standard_cost\nITM-100,Hammer,CAT-TOOLS,EA,1500.50\n"))
        ->call('importItems')
        ->assertSet('importSummary', '1 item created; 0 duplicate codes skipped.')
        ->assertSet('importErrors', []);

    expect(Item::where('code', 'ITM-100')->firstOrFail()->standard_cost)->toBe('1500.5000');
});

it('does not allow a non-creator role to open catalog uploads', function () {
    $this->actingAs(User::factory()->withRole('Store Officer')->create());

    Livewire::test(CategoriesIndex::class)->call('openImport')->assertForbidden();
    Livewire::test(ItemsIndex::class)->call('openImport')->assertForbidden();
});
