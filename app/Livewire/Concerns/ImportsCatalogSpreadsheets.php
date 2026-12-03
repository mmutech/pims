<?php

namespace App\Livewire\Concerns;

use App\DTOs\Catalog\CatalogImportResult;
use App\Exports\Catalog\CatalogImportTemplateExport;
use Illuminate\Support\Collection;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Shared XLSX/CSV upload state for the category and item screens. Parsing and
 * persistence remain in the catalog domain services; this trait only reads the
 * uploaded file and presents the result.
 */
trait ImportsCatalogSpreadsheets
{
    use WithFileUploads;

    /** @var mixed */
    public $upload = null;

    public bool $showImportModal = false;

    public string $importSummary = '';

    /** @var list<string> */
    public array $importErrors = [];

    protected function validateUpload(): void
    {
        $this->validate([
            'upload' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ]);
    }

    /**
     * @return Collection<int, Collection<string, mixed>>
     */
    protected function uploadedRows(object $importer): Collection
    {
        $extension = strtolower($this->upload->getClientOriginalExtension());
        $readerType = in_array($extension, ['csv', 'txt', 'tsv'], true) ? ExcelFormat::CSV : ExcelFormat::XLSX;

        return Excel::toCollection($importer, $this->upload, null, $readerType)
            ->first() ?? collect();
    }

    protected function recordImport(CatalogImportResult $result, string $label): void
    {
        $this->importSummary = $result->summary($label);
        $this->importErrors = $result->errors;

        $this->success($result->failed() > 0
            ? 'Import finished with row errors.'
            : 'Import finished.');
    }

    protected function resetImport(): void
    {
        $this->reset('upload');
        $this->importSummary = '';
        $this->importErrors = [];
        $this->resetValidation();
    }

    /**
     * @return mixed
     */
    protected function templateDownload(CatalogImportTemplateExport $template, string $format, string $filename)
    {
        return Excel::download(
            $template,
            $filename,
            $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX,
        );
    }
}
