<?php

namespace App\Livewire\Stocktaking\Counts;

use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Models\StockCountItem;
use App\Domain\Stocktaking\Models\StockCountVariance;
use App\Domain\Stocktaking\Models\StockReconciliation;
use App\Domain\Stocktaking\Services\StockAdjustmentService;
use App\Domain\Stocktaking\Services\StockCountImportService;
use App\Domain\Stocktaking\Services\StockCountService;
use App\Domain\Stocktaking\Services\StockReconciliationService;
use App\Domain\Workflow\Contracts\ApprovalEngine;
use App\DTOs\Stocktaking\StockCountEntryData;
use App\Enums\AdjustmentStatus;
use App\Enums\ApprovalActionType;
use App\Enums\CountStatus;
use App\Exports\Stocktaking\StockCountTemplateExport;
use App\Imports\Stocktaking\StockCountImport;
use App\Livewire\Concerns\HandlesDomainActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

#[Layout('layouts.app')]
#[Title('Stock Count')]
class Show extends Component
{
    use HandlesDomainActions, WithFileUploads, WithPagination;

    public StockCount $count;

    public string $lineSearch = '';

    public string $linePerPage = '10';

    public string $varianceSearch = '';

    public string $variancePerPage = '10';

    public bool $showCountModal = false;

    /** @var list<array<string, mixed>> */
    public array $countLines = [];

    /** @var mixed */
    public $upload = null;

    public bool $showUploadModal = false;

    public string $uploadSummary = '';

    /** @var list<string> */
    public array $uploadErrors = [];

    /** @var list<string> */
    public array $adjustmentActionErrors = [];

    public bool $showRecountModal = false;

    public ?int $recountItemId = null;

    public string $recountQuantity = '';

    public string $recountNotes = '';

    public bool $showCancelModal = false;

    public string $cancellationReason = '';

    public bool $showPostAdjustmentsModal = false;

    public function mount(StockCount $count): void
    {
        $this->authorize('view', $count);

        $this->count = $count;
        $this->loadCount();
    }

    public function updatedLineSearch(): void
    {
        $this->resetPage('countLinesPage');
    }

    public function updatedLinePerPage(): void
    {
        $this->validate([
            'linePerPage' => ['required', 'in:10,25,50'],
        ]);

        $this->resetPage('countLinesPage');
    }

    public function updatedVarianceSearch(): void
    {
        $this->resetPage('variancePage');
    }

    public function updatedVariancePerPage(): void
    {
        $this->validate([
            'variancePerPage' => ['required', 'in:10,25,50'],
        ]);

        $this->resetPage('variancePage');
    }

    public function start(StockCountService $service): void
    {
        $this->authorize('start', $this->count);

        if ($this->runDomainAction(
            fn () => $service->start($this->count, auth()->user()),
            'Stock count started and the inventory snapshot captured.',
        )) {
            $this->loadCount();
        }
    }

    public function openCountModal(): void
    {
        $this->authorize('count', $this->count);

        $this->countLines = $this->count->items()
            ->with(['item.baseUnit', 'batch'])
            ->get()
            ->map(fn ($item): array => [
                'stock_count_item_id' => $item->id,
                'item' => $item->item?->name ?? 'Unknown item',
                'code' => $item->item?->code ?? '—',
                'unit' => $item->item?->baseUnit?->code ?? '—',
                'batch' => $item->batch?->batch_number ?? '—',
                'system_quantity' => (string) $item->system_quantity,
                'counted_quantity' => $item->counted_quantity !== null ? (string) $item->counted_quantity : '',
                'notes' => (string) ($item->notes ?? ''),
            ])->all();

        $this->showCountModal = true;
    }

    public function saveCounts(StockCountService $service): void
    {
        $this->authorize('count', $this->count);

        $this->validate([
            'countLines' => ['required', 'array', 'min:1'],
            'countLines.*.counted_quantity' => ['nullable', 'numeric', 'min:0'],
            'countLines.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $entries = [];

        foreach ($this->countLines as $line) {
            $quantity = trim((string) ($line['counted_quantity'] ?? ''));

            if ($quantity === '') {
                continue;
            }

            $entries[] = new StockCountEntryData(
                stockCountItemId: (int) $line['stock_count_item_id'],
                countedQuantity: $quantity,
                notes: trim((string) ($line['notes'] ?? '')) !== '' ? (string) $line['notes'] : null,
            );
        }

        if ($entries === []) {
            $this->error('Enter at least one counted quantity.');

            return;
        }

        if ($this->runDomainAction(
            fn () => $service->recordCount($this->count, $entries, auth()->user()),
            'Counted quantities recorded and variances analysed.',
        )) {
            $this->showCountModal = false;
            $this->loadCount();
        }
    }

    public function openUploadModal(): void
    {
        $this->authorize('count', $this->count);

        $this->resetUpload();
        $this->showUploadModal = true;
    }

    public function importCounts(StockCountImportService $service): void
    {
        $this->authorize('count', $this->count);

        $this->validate([
            'upload' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ]);

        $extension = strtolower($this->upload->getClientOriginalExtension());
        $readerType = in_array($extension, ['csv', 'txt', 'tsv'], true)
            ? ExcelFormat::CSV
            : ExcelFormat::XLSX;

        $rows = Excel::toCollection(new StockCountImport, $this->upload, null, $readerType)
            ->first() ?? collect();

        try {
            $result = $service->import($this->count, $rows, auth()->user());
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage());

            return;
        }

        $this->uploadSummary = $result->summary();
        $this->uploadErrors = $result->errors;
        $this->showUploadModal = false;

        if ($result->recorded > 0) {
            $this->loadCount();
        }

        $this->success($result->failed() > 0
            ? 'Count upload finished with row errors.'
            : 'Count upload finished.');
    }

    /**
     * @return mixed
     */
    public function downloadTemplate(string $format)
    {
        $this->authorize('count', $this->count);
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        $rows = $this->count->items()
            ->with(['item', 'batch'])
            ->get()
            ->map(fn ($item): array => [
                'item_code' => $item->item?->code ?? '',
                'batch_number' => $item->batch?->batch_number ?? '',
                'counted_quantity' => $item->counted_quantity !== null ? (string) $item->counted_quantity : '',
                'notes' => (string) ($item->notes ?? ''),
            ])->all();

        $documentNumber = str_replace(['/', '\\'], '-', $this->count->document_number);

        return Excel::download(
            new StockCountTemplateExport($rows),
            "stock-count-{$documentNumber}-template.{$format}",
            $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX,
        );
    }

    private function resetUpload(): void
    {
        $this->reset('upload');
        $this->uploadSummary = '';
        $this->uploadErrors = [];
        $this->resetValidation();
    }

    public function openRecountModal(int $stockCountItemId): void
    {
        $this->authorize('recount', $this->count);

        $item = $this->count->items()
            ->with(['item', 'batch'])
            ->find($stockCountItemId);

        if ($item === null) {
            $this->error('The count line could not be found.');

            return;
        }

        $this->recountItemId = $item->id;
        $this->recountQuantity = $item->counted_quantity !== null ? (string) $item->counted_quantity : '';
        $this->recountNotes = '';
        $this->showRecountModal = true;
    }

    public function saveRecount(StockCountService $service): void
    {
        $this->authorize('recount', $this->count);

        $this->validate([
            'recountItemId' => ['required', 'integer'],
            'recountQuantity' => ['required', 'numeric', 'min:0'],
            'recountNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($this->runDomainAction(
            fn () => $service->recount(
                $this->count,
                (int) $this->recountItemId,
                $this->recountQuantity,
                auth()->user(),
                $this->recountNotes !== '' ? $this->recountNotes : null,
            ),
            'Recount recorded and the variance recalculated.',
        )) {
            $this->showRecountModal = false;
            $this->recountItemId = null;
            $this->recountQuantity = '';
            $this->recountNotes = '';
            $this->loadCount();
        }
    }

    public function createAdjustments(StockCountService $service): void
    {
        $this->authorize('adjust', $this->count);

        if ($this->runDomainAction(
            fn () => $service->createAdjustments($this->count, auth()->user()),
            'Adjustments created from the open count variances.',
        )) {
            $this->loadCount();
        }
    }

    public function approveCountAdjustments(ApprovalEngine $engine): void
    {
        $this->adjustmentActionErrors = [];
        $user = auth()->user();
        $adjustments = $this->count->adjustments()
            ->with('approvalRequest.stages.assignees')
            ->orderBy('id')
            ->get();
        $pending = $adjustments->filter(fn ($adjustment) => $adjustment->approvalRequest?->isPending());

        if ($pending->isEmpty()) {
            $this->error('There are no pending count adjustments to approve.');

            return;
        }

        $acted = 0;

        foreach ($pending as $adjustment) {
            $approval = $adjustment->approvalRequest;

            if (! $user->can('act', $approval)) {
                $this->adjustmentActionErrors[] = $adjustment->document_number.': you are not assigned to its current approval stage.';

                continue;
            }

            try {
                $engine->act($approval, $user, ApprovalActionType::Approve);
                $acted++;
            } catch (\DomainException|AuthorizationException $exception) {
                $this->adjustmentActionErrors[] = $adjustment->document_number.': '.$exception->getMessage();
            }
        }

        $this->loadCount();

        if ($acted === 0) {
            $this->error('No count adjustments could be approved.');

            return;
        }

        if ($this->adjustmentActionErrors !== []) {
            $this->feedbackType = 'danger';
            $this->feedback = "{$acted} approval action(s) recorded; ".count($this->adjustmentActionErrors).' could not be processed.';

            return;
        }

        $this->success("Approval actions recorded for {$acted} count adjustment".($acted === 1 ? '.' : 's.'));
    }

    public function postCountAdjustments(StockAdjustmentService $service): void
    {
        $this->adjustmentActionErrors = [];
        $this->showPostAdjustmentsModal = false;
        $user = auth()->user();
        $adjustments = $this->count->adjustments()->orderBy('id')->get();
        $postableIds = $adjustments
            ->filter(fn ($adjustment): bool => $user->can('post', $adjustment))
            ->map(fn ($adjustment): int => $adjustment->id)
            ->values()
            ->all();

        if ($postableIds === []) {
            $this->error('There are no count adjustments you are authorized to post.');

            return;
        }

        $result = $service->postMany($postableIds, $user);
        $this->adjustmentActionErrors = $result->errors;
        $this->loadCount();

        if ($result->postedCount() === 0) {
            $this->error('No count adjustments were posted.');

            return;
        }

        if ($this->adjustmentActionErrors !== []) {
            $this->feedbackType = 'danger';
            $this->feedback = "{$result->postedCount()} count adjustment(s) posted; "
                .count($this->adjustmentActionErrors).' could not be posted.';

            return;
        }

        $this->success("{$result->postedCount()} count adjustment".($result->postedCount() === 1 ? '' : 's').' posted to stock balances.');
    }

    public function prepareReconciliation(StockReconciliationService $service): void
    {
        $this->authorize('reconcile', $this->count);

        if ($this->runDomainAction(
            fn () => $service->prepare($this->count, auth()->user()),
            'Reconciliation prepared from the current ledger position.',
        )) {
            $this->loadCount();
        }
    }

    public function approveReconciliation(StockReconciliationService $service, int $reconciliationId): void
    {
        $reconciliation = $this->findReconciliation($reconciliationId);

        $this->authorize('approve', $reconciliation);

        if ($this->runDomainAction(
            fn () => $service->approve($reconciliation, auth()->user()),
            'Reconciliation approved.',
        )) {
            $this->loadCount();
        }
    }

    public function postReconciliation(StockReconciliationService $service, int $reconciliationId): void
    {
        $reconciliation = $this->findReconciliation($reconciliationId);

        $this->authorize('post', $reconciliation);

        if ($this->runDomainAction(
            fn () => $service->post($reconciliation, auth()->user()),
            'Reconciliation posted; the count now balances to the ledger.',
        )) {
            $this->loadCount();
        }
    }

    public function complete(StockCountService $service): void
    {
        $this->authorize('complete', $this->count);

        if ($this->runDomainAction(
            fn () => $service->complete($this->count, auth()->user()),
            'Stock count completed.',
        )) {
            $this->loadCount();
        }
    }

    public function cancel(StockCountService $service): void
    {
        $this->authorize('cancel', $this->count);

        $this->validate([
            'cancellationReason' => ['required', 'string', 'max:500'],
        ]);

        if ($this->runDomainAction(
            fn () => $service->cancel($this->count, auth()->user(), $this->cancellationReason),
            'Stock count cancelled.',
        )) {
            $this->showCancelModal = false;
            $this->cancellationReason = '';
            $this->loadCount();
        }
    }

    public function delete(StockCountService $service)
    {
        $this->authorize('delete', $this->count);

        if ($this->runDomainAction(
            fn () => $service->delete($this->count),
            'Stock count deleted.',
        )) {
            return redirect()->route('stocktaking.counts.index');
        }

        return null;
    }

    private function findReconciliation(int $reconciliationId): StockReconciliation
    {
        $reconciliation = StockReconciliation::query()
            ->where('stock_count_id', $this->count->id)
            ->findOrFail($reconciliationId);

        return $reconciliation;
    }

    private function loadCount(): void
    {
        $this->count->refresh()->load([
            'warehouse',
            'creator',
            'scopes.location',
            'scopes.category',
            'scopes.item',
            'variances.stockCountItem.item',
            'variances.adjustment',
            'adjustments.approvalRequest.stages.assignees',
            'reconciliations.preparedBy',
            'reconciliations.approvedBy',
        ]);
    }

    public function render()
    {
        $reconciliation = $this->count->reconciliations
            ->sortByDesc('id')
            ->first();

        $hideSystemQuantities = $this->count->hidesSystemQuantity()
            && $this->count->status === CountStatus::Counting;
        $adjustments = $this->count->adjustments;
        $user = auth()->user();
        $pendingAdjustmentCount = $adjustments
            ->filter(fn ($adjustment) => $adjustment->status === AdjustmentStatus::PendingApproval)
            ->count();
        $approvedAdjustmentCount = $adjustments
            ->filter(fn ($adjustment) => $adjustment->status === AdjustmentStatus::Approved)
            ->count();
        $postedAdjustmentCount = $adjustments
            ->filter(fn ($adjustment) => $adjustment->status === AdjustmentStatus::Posted)
            ->count();

        $adjustmentStatus = 'No adjustments';
        $adjustmentStatusColor = 'zinc';
        if ($adjustments->isNotEmpty()) {
            if ($postedAdjustmentCount === $adjustments->count()) {
                $adjustmentStatus = 'Posted';
                $adjustmentStatusColor = 'green';
            } elseif ($pendingAdjustmentCount > 0) {
                $adjustmentStatus = 'Approval pending';
                $adjustmentStatusColor = 'blue';
            } elseif ($approvedAdjustmentCount > 0) {
                $adjustmentStatus = 'Approved';
                $adjustmentStatusColor = 'amber';
            } else {
                $adjustmentStatus = 'In progress';
            }
        }

        return view('livewire.stocktaking.counts.show', [
            'reconciliation' => $reconciliation,
            'hideSystemQuantities' => $hideSystemQuantities,
            'countItems' => $this->countItemsQuery()
                ->paginate((int) $this->linePerPage, ['*'], 'countLinesPage'),
            'variances' => $this->varianceQuery()
                ->paginate((int) $this->variancePerPage, ['*'], 'variancePage'),
            'lineTotal' => $this->count->items()->count(),
            'countedTotal' => $this->count->items()->whereNotNull('counted_quantity')->count(),
            'recountItem' => $this->recountItemId !== null
                ? $this->count->items()->with(['item', 'batch'])->find($this->recountItemId)
                : null,
            'openVariances' => $this->count->variances
                ->filter(fn ($variance) => $variance->isOpen())
                ->values(),
            'approvableAdjustmentCount' => $adjustments->filter(function ($adjustment) use ($user): bool {
                $approval = $adjustment->approvalRequest;

                return $approval !== null
                    && $approval->isPending()
                    && $user->can('act', $approval);
            })->count(),
            'postableAdjustmentCount' => $adjustments
                ->filter(fn ($adjustment): bool => $user->can('post', $adjustment))
                ->count(),
            'pendingAdjustmentCount' => $pendingAdjustmentCount,
            'approvedAdjustmentCount' => $approvedAdjustmentCount,
            'postedAdjustmentCount' => $postedAdjustmentCount,
            'adjustmentValue' => $adjustments->sum(fn ($adjustment) => (float) $adjustment->total_value),
            'adjustmentStatus' => $adjustmentStatus,
            'adjustmentStatusColor' => $adjustmentStatusColor,
        ]);
    }

    private function countItemsQuery(): Builder
    {
        $search = trim($this->lineSearch);

        return StockCountItem::query()
            ->where('stock_count_id', $this->count->id)
            ->with(['item.baseUnit', 'batch', 'serialNumber', 'countedBy', 'recounts.countedBy'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->whereHas('item', fn (Builder $item) => $item
                        ->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term))
                        ->orWhereHas('batch', fn (Builder $batch) => $batch->where('batch_number', 'like', $term))
                        ->orWhereHas('serialNumber', fn (Builder $serial) => $serial->where('serial_number', 'like', $term));
                });
            })
            ->orderBy('id');
    }

    private function varianceQuery(): Builder
    {
        $search = trim($this->varianceSearch);

        return StockCountVariance::query()
            ->where('stock_count_id', $this->count->id)
            ->with(['stockCountItem.item', 'adjustment'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';

                $query->whereHas('stockCountItem.item', fn (Builder $item) => $item
                    ->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term));
            })
            ->orderBy('id');
    }
}
