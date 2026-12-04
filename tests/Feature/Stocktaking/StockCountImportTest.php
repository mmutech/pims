<?php

use App\Domain\Stocktaking\Services\StockCountImportService;
use App\Domain\Stocktaking\Services\StockCountService;
use App\Livewire\Stocktaking\Counts\Show as CountShow;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

it('imports counted quantities by item code and skips blank rows', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = app(StockCountService::class)->start($this->makeStockCount($context), $context['store_officer']);
    $item = $count->items()->firstOrFail();

    $result = app(StockCountImportService::class)->import($count, collect([
        [
            'item_code' => strtolower((string) $item->item->code),
            'batch_number' => '',
            'counted_quantity' => '88',
            'notes' => 'Imported count',
        ],
        [
            'item_code' => $item->item->code,
            'batch_number' => '',
            'counted_quantity' => '',
            'notes' => '',
        ],
    ])->map(fn (array $row) => collect($row)), $context['counter']);

    $item->refresh();

    expect($result->recorded)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($result->errors)->toBe([])
        ->and((string) $item->counted_quantity)->toBe('88.0000')
        ->and((string) $item->variance_quantity)->toBe('-12.0000')
        ->and($item->notes)->toBe('Imported count')
        ->and($item->counted_by)->toBe($context['counter']->id);
});

it('imports by item code and reports invalid rows without recording others', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = app(StockCountService::class)->start($this->makeStockCount($context), $context['store_officer']);
    $item = $count->items()->firstOrFail();

    $result = app(StockCountImportService::class)->import($count, collect([
        [
            'item_code' => (string) $item->item->code,
            'batch_number' => '',
            'counted_quantity' => '95',
            'notes' => '',
        ],
        [
            'item_code' => 'MISSING-CODE',
            'batch_number' => '',
            'counted_quantity' => '10',
            'notes' => '',
        ],
        [
            'item_code' => (string) $item->item->code,
            'batch_number' => '',
            'counted_quantity' => 'not-a-number',
            'notes' => '',
        ],
        [
            'item_code' => '',
            'batch_number' => '',
            'counted_quantity' => '10',
            'notes' => '',
        ],
    ])->map(fn (array $row) => collect($row)), $context['counter']);

    expect($result->recorded)->toBe(1)
        ->and($result->failed())->toBe(3)
        ->and($result->errors[0])->toContain('Row 3:')
        ->and($result->errors[1])->toContain('Row 4:')
        ->and($result->errors[2])->toContain('Row 5:')
        ->and((string) $count->items()->firstOrFail()->counted_quantity)->toBe('95.0000');
});

it('uploads counted quantities and offers count sheet templates from the detail screen', function () {
    $context = $this->makeStocktakingContext(stock: '100.0000', unitCost: '100.0000');
    $count = app(StockCountService::class)->start($this->makeStockCount($context), $context['store_officer']);
    $item = $count->items()->firstOrFail();

    $this->actingAs($context['warehouse_manager']);

    Livewire::test(CountShow::class, ['count' => $count])
        ->call('openUploadModal')
        ->assertSet('showUploadModal', true)
        ->set('upload', UploadedFile::fake()->createWithContent(
            'counts.csv',
            "item_code,batch_number,counted_quantity,notes\n"
            ."{$item->item->code},,88,Uploaded count\n",
        ))
        ->call('importCounts')
        ->assertSet('showUploadModal', false)
        ->assertSet('uploadSummary', '1 count line recorded; 0 rows skipped.')
        ->assertSet('uploadErrors', [])
        ->assertSee('1 count line recorded; 0 rows skipped.');

    expect((string) $count->items()->firstOrFail()->counted_quantity)->toBe('88.0000');

    $documentNumber = str_replace(['/', '\\'], '-', $count->document_number);

    Livewire::test(CountShow::class, ['count' => $count->refresh()])
        ->call('downloadTemplate', 'xlsx')
        ->assertFileDownloaded("stock-count-{$documentNumber}-template.xlsx");

    Livewire::test(CountShow::class, ['count' => $count])
        ->call('downloadTemplate', 'csv')
        ->assertFileDownloaded("stock-count-{$documentNumber}-template.csv");
});
