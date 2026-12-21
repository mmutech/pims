<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Receiving\Models\GoodsReceivedNote;
use App\Domain\Receiving\Models\QualityInspection;
use App\Domain\Receiving\Models\StoreReceiptAdvice;
use App\Domain\Receiving\Services\GoodsReceivedNoteService;
use App\Enums\GoodsReceivedNoteStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesReceiving;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GoodsReceivedNoteController extends Controller
{
    use SerializesReceiving;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', GoodsReceivedNote::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(array_map(fn (GoodsReceivedNoteStatus $s) => $s->value, GoodsReceivedNoteStatus::cases()))],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $grns = GoodsReceivedNote::query()
            ->with(['sra', 'purchaseOrder', 'warehouse', 'supplier'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $grns->getCollection()
                ->filter(fn (GoodsReceivedNote $grn) => $user->can('view', $grn))
                ->map(fn (GoodsReceivedNote $grn) => $this->grnSummary($grn, $user))
                ->values(),
            'meta' => [
                'current_page' => $grns->currentPage(),
                'last_page' => $grns->lastPage(),
                'per_page' => $grns->perPage(),
                'total' => $grns->total(),
            ],
            'can_create' => $user->can('create', GoodsReceivedNote::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', GoodsReceivedNote::class);

        $sras = StoreReceiptAdvice::query()
            ->with(['purchaseOrder', 'warehouse', 'supplier', 'items.item', 'items.unitOfMeasure', 'verification.items', 'inspections'])
            ->visibleTo($user)
            ->whereIn('status', ['verified', 'inspected'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (StoreReceiptAdvice $sra) => $user->can('view', $sra) && $user->can('createGoodsReceivedNote', $sra))
            ->map(fn (StoreReceiptAdvice $sra): array => [
                'id' => $sra->id,
                'document_number' => $sra->document_number,
                'purchase_order' => $this->purchaseOrderData($sra->purchaseOrder),
                'warehouse' => $this->warehouseData($sra->warehouse),
                'supplier' => $this->supplierData($sra->supplier),
                'status' => $sra->status->value,
                'requires_quality_inspection' => $sra->requiresQualityInspection(),
                'has_completed_inspection' => $sra->completedInspection() !== null,
                'items' => $sra->items->map(fn ($item): array => [
                    'sra_item_id' => $item->id,
                    'item_code' => $item->item?->code ?? '—',
                    'item_name' => $item->item?->name ?? 'Unknown item',
                    'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                    'delivered_quantity' => (string) $item->delivered_quantity,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return response()->json([
            'sras' => $sras,
        ]);
    }

    public function store(Request $request, GoodsReceivedNoteService $service): JsonResponse
    {
        Gate::authorize('create', GoodsReceivedNote::class);

        $validated = $request->validate([
            'sra_id' => ['required', 'integer', 'exists:store_receipt_advices,id'],
            'quality_inspection_id' => ['nullable', 'integer', 'exists:quality_inspections,id'],
            'received_date' => ['nullable', 'date'],
        ]);

        $sra = StoreReceiptAdvice::query()->findOrFail($validated['sra_id']);
        Gate::authorize('createGoodsReceivedNote', $sra);

        $inspection = null;
        if (! empty($validated['quality_inspection_id'])) {
            $inspection = QualityInspection::query()
                ->where('sra_id', $sra->id)
                ->findOrFail($validated['quality_inspection_id']);
        }

        $grn = $this->runDomainAction(
            fn () => $service->createFromSra($sra, $request->user(), $inspection, $validated['received_date'] ?? null),
            'grn',
        );

        return response()->json($this->detail($grn->refresh(), $request->user()), 201);
    }

    public function show(Request $request, GoodsReceivedNote $grn): JsonResponse
    {
        Gate::authorize('view', $grn);

        return response()->json($this->detail($grn, $request->user()));
    }

    public function post(Request $request, GoodsReceivedNote $grn, GoodsReceivedNoteService $service): JsonResponse
    {
        Gate::authorize('post', $grn);

        $this->runDomainAction(fn () => $service->post($grn, $request->user()), 'grn');

        return response()->json($this->detail($grn->refresh(), $request->user()));
    }

    public function cancel(Request $request, GoodsReceivedNote $grn, GoodsReceivedNoteService $service): JsonResponse
    {
        Gate::authorize('cancel', $grn);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->runDomainAction(fn () => $service->cancel($grn, $request->user(), $validated['reason']), 'grn');

        return response()->json($this->detail($grn->refresh(), $request->user()));
    }

    public function reverse(Request $request, GoodsReceivedNote $grn, GoodsReceivedNoteService $service): JsonResponse
    {
        Gate::authorize('reverse', $grn);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $reversal = $this->runDomainAction(fn () => $service->reverse($grn, $request->user(), $validated['reason']), 'grn');

        return response()->json($this->detail($reversal->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(GoodsReceivedNote $grn, User $user): array
    {
        $grn->load([
            'sra',
            'purchaseOrder',
            'warehouse',
            'supplier',
            'poster',
            'creator',
            'items.item',
            'items.unitOfMeasure',
            'reversalOf',
        ])->loadCount('items');

        return [
            ...$this->grnSummary($grn, $user),
            'posted_by' => $this->userData($grn->poster),
            'created_by' => $this->userData($grn->creator),
            'reversal_of' => $grn->reversalOf ? [
                'id' => $grn->reversalOf->id,
                'document_number' => $grn->reversalOf->document_number,
            ] : null,
            'received_date' => $grn->received_date?->toDateString(),
            'items' => $grn->items->map(fn ($item): array => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_code' => $item->item?->code ?? '—',
                'item_name' => $item->item?->name ?? 'Unknown item',
                'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                'ordered_quantity' => (string) $item->ordered_quantity,
                'received_quantity' => (string) $item->received_quantity,
                'accepted_quantity' => (string) $item->accepted_quantity,
                'rejected_quantity' => (string) $item->rejected_quantity,
                'unit_cost' => (string) $item->unit_cost,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }
}
