<?php

namespace App\Jobs\Catalog;

use App\Domain\Catalog\Models\CatalogItemImport;
use App\Domain\Catalog\Services\CatalogImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

class ProcessCatalogItemImportBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $importId,
        public int $offset,
        public int $rowCount,
        public string $chunkPath,
    ) {}

    /**
     * @throws JsonException
     */
    public function handle(CatalogImportService $service): void
    {
        $import = CatalogItemImport::findOrFail($this->importId);

        if ($import->status === CatalogItemImport::STATUS_COMPLETED) {
            if ($import->source_path !== null) {
                Storage::disk('local')->delete($import->source_path);
            }

            Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
            Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");

            return;
        }

        if ($import->status === CatalogItemImport::STATUS_FAILED) {
            return;
        }

        if ($import->processed_rows >= $this->offset + $this->rowCount) {
            Storage::disk('local')->delete($this->chunkPath);

            return;
        }

        if ($import->processed_rows !== $this->offset) {
            throw new RuntimeException('The item import batches were received out of order.');
        }

        if (! Storage::disk('local')->exists($this->chunkPath)) {
            throw new RuntimeException('A queued batch of item rows is missing.');
        }

        $data = json_decode(Storage::disk('local')->get($this->chunkPath), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data) || count($data) !== $this->rowCount) {
            throw new RuntimeException('A queued batch of item rows is invalid.');
        }

        $rows = collect($data)->map(function (mixed $row): Collection {
            if (! is_array($row)) {
                throw new RuntimeException('A row in the queued item batch is invalid.');
            }

            return collect($row);
        });
        $seenCodes = array_fill_keys($import->seen_codes ?? [], true);
        $sourcePath = $import->source_path;

        $completed = DB::transaction(function () use ($service, $rows, &$seenCodes): bool {
            $import = CatalogItemImport::query()->lockForUpdate()->findOrFail($this->importId);

            if (in_array($import->status, [CatalogItemImport::STATUS_COMPLETED, CatalogItemImport::STATUS_FAILED], true)
                || $import->processed_rows >= $this->offset + $this->rowCount) {
                return $import->status === CatalogItemImport::STATUS_COMPLETED;
            }

            if ($import->processed_rows !== $this->offset) {
                throw new RuntimeException('The item import batches were received out of order.');
            }

            $result = $service->importItems($rows, $seenCodes, $this->offset);
            $import->processed_rows += $this->rowCount;
            $import->created_rows += $result->created;
            $import->updated_rows += $result->updated;
            $import->skipped_rows += $result->skipped;
            $import->failed_rows += $result->failed();
            $import->seen_codes = array_keys($seenCodes);
            $import->errors = array_merge($import->errors ?? [], $result->errors);

            if ($import->processed_rows >= $import->total_rows) {
                $import->status = CatalogItemImport::STATUS_COMPLETED;
                $import->source_path = null;
            }

            $import->save();

            return $import->status === CatalogItemImport::STATUS_COMPLETED;
        });

        Storage::disk('local')->delete($this->chunkPath);

        if ($completed) {
            if ($sourcePath !== null) {
                Storage::disk('local')->delete($sourcePath);
            }

            Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
            Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");
        }
    }

    public function failed(Throwable $exception): void
    {
        $import = CatalogItemImport::find($this->importId);

        if ($import === null) {
            Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
            Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");

            return;
        }

        $sourcePath = $import->source_path;

        if ($import->status === CatalogItemImport::STATUS_COMPLETED) {
            if ($sourcePath !== null) {
                Storage::disk('local')->delete($sourcePath);
            }

            Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
            Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");

            return;
        }

        $import->update([
            'status' => CatalogItemImport::STATUS_FAILED,
            'failure_message' => mb_substr($exception->getMessage(), 0, 2000),
            'source_path' => null,
        ]);

        if ($sourcePath !== null) {
            Storage::disk('local')->delete($sourcePath);
        }

        Storage::disk('local')->deleteDirectory("catalog-item-imports/{$this->importId}");
        Storage::disk('local')->deleteDirectory("catalog-item-import-chunks/{$this->importId}");
    }
}
