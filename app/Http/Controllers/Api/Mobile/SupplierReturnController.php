<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Receiving\Models\GoodsReceivedNote;
use App\Domain\Receiving\Models\SupplierReturn;
use App\Domain\Receiving\Services\SupplierReturnService;
use App\DTOs\Receiving\SupplierReturnData;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Api\Mobile\Concerns\SerializesReceiving;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SupplierReturnController extends Controller
{
    use SerializesReceiving;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', SupplierReturn::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(array_map(fn (ReturnStatus $s) => $s->value, ReturnStatus::cases()))],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $returns = SupplierReturn::query()
            ->with(['supplier', 'warehouse', 'grn'])
            ->withCount('items')
            ->visibleTo($user)
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $returns->getCollection()
                ->filter(fn (SupplierReturn $return) => $user->can('view', $return))
                ->map(fn (SupplierReturn $return) => $this->supplierReturnSummary($return, $user))
                ->values(),
            'meta' => [
                'current_page' => $returns->currentPage(),
                'last_page' => $returns->lastPage(),
                'per_page' => $returns->perPage(),
                'total' => $returns->total(),
            ],
            'can_create' => $user->can('create', SupplierReturn::class),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', SupplierReturn::class);

        $grns = GoodsReceivedNote::query()
            ->with(['supplier', 'warehouse', 'items.item', 'items.unitOfMeasure'])
            ->where('status', 'posted')
            ->visibleTo($user)
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (GoodsReceivedNote $grn) => $user->can('view', $grn))
            ->map(fn (GoodsReceivedNote $grn): array => [
                'id' => $grn->id,
                'document_number' => $grn->document_number,
                'supplier' => $this->supplierData($grn->supplier),
                'warehouse' => $this->warehouseData($grn->warehouse),
                'items' => $grn->items
                    ->filter(fn ($item) => (float) $item->accepted_quantity > 0)
                    ->map(fn ($item): array => [
                        'id' => $item->id,
                        'item_id' => $item->item_id,
                        'unit_of_measure_id' => $item->unit_of_measure_id,
                        'item_code' => $item->item?->code ?? '—',
                        'item_name' => $item->item?->name ?? 'Unknown item',
                        'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                        'accepted_quantity' => (string) $item->accepted_quantity,
                        'unit_cost' => (string) $item->unit_cost,
                    ])->values()->all(),
            ])
            ->values()
            ->all();

        $warehouses = $this->distributionOptions($user)['warehouses'];

        $suppliers = GoodsReceivedNote::query()
            ->with('supplier')
            ->where('status', 'posted')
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
            'warehouses' => $warehouses,
            'suppliers' => $suppliers,
            'grns' => $grns,
        ]);
    }

    public function store(Request $request, SupplierReturnService $service): JsonResponse
    {
        Gate::authorize('create', SupplierReturn::class);

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'grn_id' => ['nullable', 'integer', 'exists:goods_received_notes,id'],
            'return_date' => ['nullable', 'date'],
            'credit_note_number' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.grn_item_id' => ['nullable', 'integer', 'exists:goods_received_note_items,id'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.unit_of_measure_id' => ['required', 'integer', 'exists:units_of_measure,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.batch_number' => ['nullable', 'string', 'max:120'],
            'items.*.serial_numbers' => ['nullable'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $items = array_map(function (array $item): array {
            $serials = $item['serial_numbers'] ?? [];
            if (is_string($serials)) {
                $serials = array_filter(array_map('trim', explode(',', $serials)));
            }

            return [
                'grn_item_id' => $item['grn_item_id'] ?? null,
                'item_id' => $item['item_id'],
                'unit_of_measure_id' => $item['unit_of_measure_id'],
                'quantity' => (string) $item['quantity'],
                'unit_cost' => (string) $item['unit_cost'],
                'batch_number' => $item['batch_number'] ?? null,
                'serial_numbers' => is_array($serials) ? array_values($serials) : [],
                'notes' => $item['notes'] ?? null,
            ];
        }, $validated['items']);

        $return = $this->runDomainAction(
            fn () => $service->create(SupplierReturnData::fromArray([
                'supplier_id' => $validated['supplier_id'],
                'warehouse_id' => $validated['warehouse_id'],
                'grn_id' => $validated['grn_id'] ?? null,
                'return_date' => $validated['return_date'] ?? null,
                'credit_note_number' => $validated['credit_note_number'] ?? null,
                'reason' => $validated['reason'],
                'created_by' => $request->user()->id,
                'items' => $items,
            ]), $request->user()),
            'return',
        );

        return response()->json($this->detail($return->refresh(), $request->user()), 201);
    }

    public function show(Request $request, SupplierReturn $supplierReturn): JsonResponse
    {
        Gate::authorize('view', $supplierReturn);

        return response()->json($this->detail($supplierReturn, $request->user()));
    }

    public function post(Request $request, SupplierReturn $supplierReturn, SupplierReturnService $service): JsonResponse
    {
        Gate::authorize('post', $supplierReturn);

        $this->runDomainAction(fn () => $service->post($supplierReturn, $request->user()), 'return');

        return response()->json($this->detail($supplierReturn->refresh(), $request->user()));
    }

    public function cancel(Request $request, SupplierReturn $supplierReturn, SupplierReturnService $service): JsonResponse
    {
        Gate::authorize('cancel', $supplierReturn);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->runDomainAction(fn () => $service->cancel($supplierReturn, $request->user(), $validated['reason']), 'return');

        return response()->json($this->detail($supplierReturn->refresh(), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(SupplierReturn $return, User $user): array
    {
        $return->load([
            'supplier',
            'warehouse',
            'grn',
            'creator',
            'poster',
            'items.item',
            'items.unitOfMeasure',
        ])->loadCount('items');

        return [
            ...$this->supplierReturnSummary($return, $user),
            'return_date' => $return->return_date?->toDateString(),
            'credit_note_number' => $return->credit_note_number,
            'created_by' => $this->userData($return->creator),
            'posted_by' => $this->userData($return->poster),
            'items' => $return->items->map(fn ($item): array => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_code' => $item->item?->code ?? '—',
                'item_name' => $item->item?->name ?? 'Unknown item',
                'unit' => $item->unitOfMeasure?->symbol ?? 'unit',
                'quantity' => (string) $item->quantity,
                'unit_cost' => (string) $item->unit_cost,
                'batch_number' => $item->batch_number,
                'serial_numbers' => $item->serial_numbers,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }
}
