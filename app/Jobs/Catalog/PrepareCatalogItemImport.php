<?php

namespace App\Jobs\Catalog;

use App\Domain\Catalog\Models\CatalogItemImport;
use App\Imports\Catalog\ItemImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Throwable;

class PrepareCatalogItemImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public int $importId) {}

    public function handle(): void
    {
        $import = CatalogItemImport::findOrFail($this->importId);

        if (in_array($import->status, [CatalogItemImport::STATUS_COMPLETED, CatalogItemImport::STATUS_FAILED], true)) {
            return;
        }

        if ($import->source_path === null || ! Storage::disk('local')->exists($import->source_path)) {
            throw new RuntimeException('The uploaded item import file is missing.');
        }

        $import->update(['status' => CatalogItemImport::STATUS_PROCESSING]);

        $extension = strtolower(pathinfo($import->original_filename, PATHINFO_EXTENSION));
        $readerType = in_array($extension, ['csv', 'txt', 'tsv'], true) ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $rows = Excel::toCollection(
            new ItemImport,
            Storage::disk('local')->path($import->source_path),
            null,
            $readerType,
        )->first() ?? collect();

        $import->update(['total_rows' => $rows->count()]);

        $jobs = [];
        $offset = 0;

        foreach ($rows->chunk(500) as $chunkNumber => $chunk) {
            $chunkRows = $chunk
                ->map(fn (Collection $row): array => $row->all())
                ->values()
                ->all();
            $chunkPath = sprintf('catalog-item-import-chunks/%d/%06d.json', $import->id, $chunkNumber);
            $encodedRows = json_encode($chunkRows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            if (! Storage::disk('local')->put($chunkPath, $encodedRows)) {
                throw new RuntimeException('A batch of uploaded item rows could not be saved for processing.');
            }

            $jobs[] = new ProcessCatalogItemImportBatch($import->id, $offset, count($chunkRows), $chunkPath);
            $offset += count($chunkRows);
        }

        if ($jobs === []) {
            $sourcePath = $import->source_path;
            $import->update([
                'status' => CatalogItemImport::STATUS_COMPLETED,
                'source_path' => null,
            ]);
            $this->deleteImportFiles($sourcePath);

            return;
        }

        Bus::chain($jobs)
            ->onConnection('database')
            ->dispatch();
    }

    public function failed(Throwable $exception): void
    {
        $import = CatalogItemImport::find($this->importId);

        if ($import === null) {
            $this->deleteImportFiles(null);

            return;
        }

        $sourcePath = $import->source_path;

        if ($import->status === CatalogItemImport::STATUS_COMPLETED) {
            $this->deleteImportFiles($sourcePath);

            return;
        }

        $import->update([
            'status' => CatalogItemImport::STATUS_FAILED,
            'failure_message' => mb_substr($exception->getMessage(), 0, 2000),
            'source_path' => null,
        ]);
        $this->deleteImportFiles($sourcePath);
    }

    private function deleteImportFiles(?string $sourcePath): void
    {
        if ($sourcePath !== null) {
            Storage::disk('local')->delete($sourcePath);
        }

        Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
        Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");
    }
}
