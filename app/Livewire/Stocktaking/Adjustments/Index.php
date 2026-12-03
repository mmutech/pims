<?php

namespace App\Livewire\Stocktaking\Adjustments;

use App\Domain\Stocktaking\Models\StockAdjustment;
use App\Domain\Stocktaking\Services\StockAdjustmentService;
use App\Enums\AdjustmentStatus;
use App\Enums\AdjustmentType;
use App\Livewire\Concerns\HandlesDomainActions;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Stock Adjustments')]
class Index extends Component
{
    use HandlesDomainActions, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $typeFilter = '';

    /** @var list<int|string> */
    public array $selected = [];

    /** @var list<string> */
    public array $postErrors = [];

    public function mount(): void
    {
        $this->authorize('viewAny', StockAdjustment::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedSelected(): void
    {
        $this->postErrors = [];
    }

    public function selectPostableOnPage(): void
    {
        $user = auth()->user();

        $this->selected = $this->adjustmentQuery()
            ->forPage($this->getPage(), 15)
            ->get()
            ->filter(fn (StockAdjustment $adjustment): bool => $user->can('post', $adjustment))
            ->map(fn (StockAdjustment $adjustment): int => $adjustment->id)
            ->values()
            ->all();

        $this->postErrors = [];

        if ($this->selected === []) {
            $this->error('There are no postable stock adjustments on this page.');

            return;
        }

        $this->success(count($this->selected).' stock adjustment'.(count($this->selected) === 1 ? '' : 's').' selected.');
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->postErrors = [];
    }

    public function postSelected(StockAdjustmentService $service): void
    {
        $this->postErrors = [];

        $user = auth()->user();

        $ids = collect($this->selected)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            $this->error('Select at least one stock adjustment to post.');

            return;
        }

        $adjustments = StockAdjustment::query()
            ->visibleTo($user)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $authorizedIds = [];

        foreach ($adjustments as $adjustment) {
            if ($user->can('post', $adjustment)) {
                $authorizedIds[] = $adjustment->id;

                continue;
            }

            $this->postErrors[] = $adjustment->document_number.': you are not allowed to post this adjustment.';
        }

        foreach (array_diff($ids, $adjustments->keys()->all()) as $missingId) {
            $this->postErrors[] = "Adjustment #{$missingId} is no longer available.";
        }

        $posted = 0;

        if ($authorizedIds !== []) {
            $result = $service->postMany($authorizedIds, $user);

            $posted = $result->postedCount();

            foreach ($result->errors as $error) {
                $this->postErrors[] = $error;
            }
        }

        $this->selected = [];

        if ($posted > 0 && $this->postErrors === []) {
            $this->success("{$posted} stock adjustment".($posted === 1 ? '' : 's').' posted to the ledger.');

            return;
        }

        if ($posted > 0) {
            $this->feedbackType = 'danger';
            $this->feedback = "{$posted} stock adjustment".($posted === 1 ? '' : 's').' posted; '
                .count($this->postErrors).' could not be posted.';

            return;
        }

        $this->error('No stock adjustments were posted. '.count($this->postErrors).' could not be posted.');
    }

    public function delete(int $adjustmentId, StockAdjustmentService $service): void
    {
        $adjustment = StockAdjustment::query()->findOrFail($adjustmentId);

        $this->authorize('delete', $adjustment);

        if ($this->runDomainAction(fn () => $service->delete($adjustment), 'Stock adjustment deleted.')) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $adjustments = $this->adjustmentQuery()->paginate(15);

        return view('livewire.stocktaking.adjustments.index', [
            'adjustments' => $adjustments,
            'statusOptions' => AdjustmentStatus::cases(),
            'typeOptions' => AdjustmentType::cases(),
        ]);
    }

    private function adjustmentQuery(): Builder
    {
        return StockAdjustment::query()
            ->with(['warehouse', 'creator'])
            ->withCount('items')
            ->visibleTo(auth()->user())
            ->search($this->search)
            ->when(
                $this->statusFilter !== '',
                fn (Builder $query) => $query->where('status', $this->statusFilter),
            )
            ->when(
                $this->typeFilter !== '',
                fn (Builder $query) => $query->where('adjustment_type', $this->typeFilter),
            )
            ->latest('id');
    }
}
