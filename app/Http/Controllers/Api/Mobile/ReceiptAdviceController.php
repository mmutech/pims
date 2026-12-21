<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Procurement\Models\PurchaseOrder;
use App\Domain\Receiving\Models\QualityInspection;
use App\Domain\Receiving\Models\StoreReceiptAdvice;
use App\Domain\Receiving\Services\DeliveryVerificationService;
use App\Domain\Receiving\Services\QualityInspectionService;
use App\Domain\Receiving\Services\StoreReceiptAdviceService;
use App\DTOs\Receiving\DeliveryVerificationData;
use App\DTOs\Receiving\QualityInspectionData;
use App\DTOs\Receiving\StoreReceiptAdviceData;
use App\Enums\PurchaseOrderStatus;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesReceiving;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReceiptAdviceController extends Controller
{
    use SerializesReceiving;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', StoreReceiptAdvice::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(array_map(fn (ReceiptStatus $s) => $s->value, ReceiptStatus::cases()))],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $sras = StoreReceiptAdvice::query()
            ->with(['purchaseOrder', 'warehouse', 'supplier'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $sras->getCollection()
                ->filter(fn (StoreReceiptAdvice $sra) => $user->can('view', $sra))
                ->map(fn (StoreReceiptAdvice $sra) => $this->sraSummary($sra, $user))
                ->values(),
            'meta' => [
                'current_page' => $sras->currentPage(),
                'last_page' => $sras->lastPage(),
                'per_page' => $sras->perPage(),
                'total' => $sras->total(),
            ],
            'can_create' => $user->can('create', StoreReceiptAdvice::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', StoreReceiptAdvice::class);

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'items.item', 'items.unitOfMeasure'])
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->visibleTo($user)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (PurchaseOrder $order): array => [
                'id' => $order->id,
                'document_number' => $order->document_number,
                'supplier_id' => $order->supplier_id,
                'delivery_warehouse_id' => $order->delivery_warehouse_id,
                'status' => $order->status->value,
                'lines' => $order->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'item_id' => $item->item_id,
                    'item_code' => $item->item?->code ?? '—',
                    'item_name' => $item->item?->name ?? 'Unknown item',
                    'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                    'ordered_quantity' => (string) $item->ordered_quantity,
                    'received_quantity' => (string) $item->received_quantity,
                    'remaining_quantity' => $item->remainingQuantity(),
                    'unit_price' => (string) $item->unit_price,
                ])->values()->all(),
            ])
            ->values();

        $suppliers = PurchaseOrder::query()
            ->with('supplier')
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->visibleTo($user)
            ->get()
            ->pluck('supplier')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->map(fn ($supplier): array => ['id' => $supplier->id, 'name' => $supplier->name])
            ->values()
            ->all();

        return response()->json([
            'warehouses' => $this->distributionOptions($user)['warehouses'],
            'suppliers' => $suppliers,
            'purchase_orders' => $orders,
        ]);
    }

    public function store(Request $request, StoreReceiptAdviceService $service): JsonResponse
    {
        Gate::authorize('create', StoreReceiptAdvice::class);
        $data = $this->validatedSra($request);

        $sra = $this->runDomainAction(
            fn () => $service->create(StoreReceiptAdviceData::fromArray([...$data, 'received_by' => $request->user()->id]), $request->user()),
            'sra',
        );

        return response()->json($this->detail($sra->refresh(), $request->user()), 201);
    }

    public function show(Request $request, StoreReceiptAdvice $sra): JsonResponse
    {
        Gate::authorize('view', $sra);

        return response()->json($this->detail($sra, $request->user()));
    }

    public function submit(Request $request, StoreReceiptAdvice $sra, StoreReceiptAdviceService $service): JsonResponse
    {
        Gate::authorize('submit', $sra);

        $this->runDomainAction(fn () => $service->submit($sra, $request->user()), 'sra');

        return response()->json($this->detail($sra->refresh(), $request->user()));
    }

    public function verify(Request $request, StoreReceiptAdvice $sra, DeliveryVerificationService $service): JsonResponse
    {
        Gate::authorize('verify', $sra);

        $validated = $request->validate([
            'discrepancy_summary' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sra_item_id' => ['required', 'integer', 'exists:store_receipt_advice_items,id'],
            'items.*.verified_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.damaged_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.condition' => ['nullable', 'string', 'max:20'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->runDomainAction(fn () => $service->verify($sra, DeliveryVerificationData::fromArray([
            'sra_id' => $sra->id,
            'verified_by' => $request->user()->id,
            'discrepancy_summary' => $validated['discrepancy_summary'] ?? null,
            'items' => array_map(fn (array $item): array => [
                'sra_item_id' => $item['sra_item_id'],
                'verified_quantity' => (string) $item['verified_quantity'],
                'damaged_quantity' => (string) $item['damaged_quantity'],
                'short_quantity' => '0',
                'condition' => $item['condition'] ?? null,
                'notes' => $item['notes'] ?? null,
            ], $validated['items']),
        ]), $request->user()), 'sra');

        return response()->json($this->detail($sra->refresh(), $request->user()));
    }

    public function startInspection(Request $request, StoreReceiptAdvice $sra, QualityInspectionService $service): JsonResponse
    {
        Gate::authorize('startInspection', $sra);

        $validated = $request->validate([
            'method' => ['nullable', 'string', 'max:30'],
            'sample_size' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
        ]);

        $this->runDomainAction(fn () => $service->start(
            $sra,
            $request->user(),
            $validated['method'] ?? null,
            isset($validated['sample_size']) ? (string) $validated['sample_size'] : null,
        ), 'sra');

        return response()->json($this->detail($sra->refresh(), $request->user()));
    }

    public function recordInspection(Request $request, StoreReceiptAdvice $sra, QualityInspectionService $service): JsonResponse
    {
        Gate::authorize('startInspection', $sra);

        $sra->loadMissing('inspections');
        $inspection = $sra->inspections()->where('status', 'in_progress')->latest('id')->first()
            ?? $sra->inspections()->where('status', 'pending')->latest('id')->first();

        if ($inspection === null) {
            return response()->json(['message' => 'No active inspection was found for this receipt advice.'], 422);
        }

        Gate::authorize('record', $inspection);

        $validated = $request->validate([
            'method' => ['nullable', 'string', 'max:30'],
            'sample_size' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'inspection_date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sra_item_id' => ['required', 'integer', 'exists:store_receipt_advice_items,id'],
            'items.*.inspected_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.accepted_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.rejected_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.quarantined_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.result' => ['nullable', 'string', 'max:30'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.findings' => ['sometimes', 'array'],
            'items.*.findings.*.finding_type' => ['required', 'string', 'max:30'],
            'items.*.findings.*.severity' => ['required', 'string', 'max:20'],
            'items.*.findings.*.description' => ['required', 'string', 'max:2000'],
        ]);

        $this->runDomainAction(fn () => $service->record($inspection, QualityInspectionData::fromArray([
            'sra_id' => $sra->id,
            'inspector_id' => $request->user()->id,
            'method' => $validated['method'] ?? $inspection->method?->value,
            'sample_size' => isset($validated['sample_size']) ? (string) $validated['sample_size'] : ($inspection->sample_size !== null ? (string) $inspection->sample_size : null),
            'summary' => $validated['summary'] ?? null,
            'inspection_date' => $validated['inspection_date'] ?? now()->toDateString(),
            'items' => array_map(fn (array $item): array => [
                'sra_item_id' => $item['sra_item_id'],
                'inspected_quantity' => (string) $item['inspected_quantity'],
                'accepted_quantity' => (string) $item['accepted_quantity'],
                'rejected_quantity' => (string) $item['rejected_quantity'],
                'quarantined_quantity' => (string) $item['quarantined_quantity'],
                'result' => $item['result'] ?? null,
                'notes' => $item['notes'] ?? null,
                'findings' => $item['findings'] ?? [],
            ], $validated['items']),
        ]), $request->user()), 'inspection');

        return response()->json($this->detail($sra->refresh(), $request->user()));
    }

    public function cancel(Request $request, StoreReceiptAdvice $sra, StoreReceiptAdviceService $service): JsonResponse
    {
        Gate::authorize('cancel', $sra);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->runDomainAction(fn () => $service->cancel($sra, $request->user(), $validated['reason']), 'sra');

        return response()->json($this->detail($sra->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(StoreReceiptAdvice $sra, User $user): array
    {
        $sra->load([
            'purchaseOrder',
            'warehouse',
            'supplier',
            'receiver',
            'items.item',
            'items.unitOfMeasure',
            'verification.verifier',
            'verification.items.sraItem.item',
            'inspections.inspector',
            'inspections.items.sraItem.item',
            'inspections.items.findings',
            'goodsReceivedNotes',
        ])->loadCount('items');

        return [
            ...$this->sraSummary($sra, $user),
            'received_by' => $this->userData($sra->receiver),
            'verified_at' => $sra->verified_at?->toIso8601String(),
            'cancelled_at' => $sra->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $sra->cancellation_reason,
            'items' => $sra->items->map(fn ($item): array => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_code' => $item->item?->code ?? '—',
                'item_name' => $item->item?->name ?? 'Unknown item',
                'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                'expected_quantity' => (string) $item->expected_quantity,
                'delivered_quantity' => (string) $item->delivered_quantity,
                'batch_number' => $item->batch_number,
                'serial_numbers' => $item->serial_numbers,
                'condition_notes' => $item->condition_notes,
            ])->values()->all(),
            'verification' => $this->verificationData($sra->verification),
            'inspections' => $sra->inspections
                ->sortByDesc('id')
                ->map(fn (QualityInspection $inspection) => $this->inspectionData($inspection))
                ->values()
                ->all(),
            'grns' => $sra->goodsReceivedNotes
                ->sortByDesc('id')
                ->map(fn ($grn): array => ['id' => $grn->id, 'document_number' => $grn->document_number])
                ->values()
                ->all(),
            'inspection_options' => $this->inspectionOptions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSra(Request $request): array
    {
        $validated = $request->validate([
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'expected_delivery_date' => ['nullable', 'date'],
            'vehicle_number' => ['nullable', 'string', 'max:60'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:40'],
            'delivery_note_number' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'items.*.expected_quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.delivered_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.batch_number' => ['nullable', 'string', 'max:120'],
            'items.*.serial_numbers' => ['nullable'],
            'items.*.condition_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['items'] = array_map(function (array $item): array {
            $serials = $item['serial_numbers'] ?? [];
            if (is_string($serials)) {
                $serials = array_filter(array_map('trim', explode(',', $serials)));
            }
            $item['serial_numbers'] = is_array($serials) ? array_values($serials) : [];
            $item['expected_quantity'] = (string) $item['expected_quantity'];
            $item['delivered_quantity'] = (string) $item['delivered_quantity'];

            return $item;
        }, $validated['items']);

        return $validated;
    }
}
