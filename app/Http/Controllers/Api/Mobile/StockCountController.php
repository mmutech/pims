<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Domain\Stocktaking\Models\StockCount;
use App\Domain\Stocktaking\Models\StockCountItem;
use App\Domain\Stocktaking\Services\StockCountService;
use App\DTOs\Stocktaking\StockCountEntryData;
use App\Enums\CountStatus;
use App\Enums\WarehouseAccessLevel;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockCountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', StockCount::class);

        $filters = $request->validate([
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_map(fn (CountStatus $status): string => $status->value, CountStatus::cases())),
            ],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? null;
        $search = trim($filters['search'] ?? '');

        $counts = StockCount::query()
            ->with(['warehouse'])
            ->withCount('items')
            ->when(
                ! $user->hasGlobalAccess(),
                function (Builder $query) use ($user): void {
                    $warehouseIds = $user->warehouseAccess()
                        ->whereNull('revoked_at')
                        ->whereIn('access_level', array_map(
                            fn (WarehouseAccessLevel $level): string => $level->value,
                            array_filter(
                                WarehouseAccessLevel::cases(),
                                fn (WarehouseAccessLevel $level): bool => $level->satisfies(WarehouseAccessLevel::View),
                            ),
                        ))
                        ->pluck('warehouse_id');

                    $query->where(function (Builder $query) use ($user, $warehouseIds): void {
                        $query->whereIn('warehouse_id', $warehouseIds)
                            ->orWhere('created_by', $user->id);
                    });
                },
            )
            ->when(
                $status !== null,
                fn (Builder $query) => $query->where('status', $status),
            )
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => $counts->getCollection()
                ->filter(fn (StockCount $count): bool => $user->can('view', $count))
                ->map(fn (StockCount $count): array => $this->countSummary($count, $user))
                ->values(),
            'meta' => [
                'current_page' => $counts->currentPage(),
                'last_page' => $counts->lastPage(),
                'per_page' => $counts->perPage(),
                'total' => $counts->total(),
            ],
        ]);
    }

    public function show(Request $request, StockCount $count, StockCountService $service): JsonResponse
    {
        Gate::authorize('view', $count);

        $request->validate([
            'items_page' => ['sometimes', 'integer', 'min:1'],
            'items_search' => ['sometimes', 'string', 'max:100'],
        ]);
        $count->load('warehouse');

        $itemsSearch = trim((string) $request->input('items_search', ''));
        $items = $count->items()
            ->with([
                'item.baseUnit',
                'batch',
                'serialNumber',
                'dimension.location',
                'dimension.bin',
            ])
            ->whereHas('item', function (Builder $itemQuery) use ($itemsSearch): void {
                if ($itemsSearch === '') {
                    $itemQuery->whereRaw('1 = 0');
                } else {
                    $itemQuery->where(function (Builder $itemQuery) use ($itemsSearch): void {
                        $itemQuery->where('name', 'like', '%'.$itemsSearch.'%')
                            ->orWhere('code', 'like', '%'.$itemsSearch.'%');
                    });
                }
            })
            ->paginate(40, ['*'], 'items_page');

        $user = $request->user();
        $canCount = $user->can('count', $count);

        return response()->json([
            ...$this->countSummary($count, $user),
            'items' => $items->getCollection()->map(fn (StockCountItem $item): array => [
                'id' => $item->id,
                'item_name' => $item->item->name,
                'item_code' => $item->item->code,
                'unit' => $item->item->baseUnit?->code,
                'batch_number' => $item->batch?->batch_number,
                'serial_number' => $item->serialNumber?->serial_number,
                'location' => $item->dimension->location?->name
                    ?? $item->dimension->bin?->code
                    ?? $item->dimension->code,
                'expected_quantity' => $count->hidesSystemQuantity()
                    ? null
                    : $service->expectedQuantity($count, $item),
                'counted_quantity' => $item->counted_quantity,
                'notes' => $item->notes,
            ])->values(),
            'items_meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
            'can_count' => $canCount,
        ]);
    }

    public function start(Request $request, StockCount $count, StockCountService $service): JsonResponse
    {
        Gate::authorize('start', $count);

        try {
            $service->start($count, $request->user());
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([
                'count' => [$exception->getMessage()],
            ]);
        }

        return $this->show($request, $count->refresh(), $service);
    }

    public function record(Request $request, StockCount $count, StockCountService $service): JsonResponse
    {
        Gate::authorize('count', $count);

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1'],
            'entries.*' => ['required', 'array:stock_count_item_id,counted_quantity,notes'],
            'entries.*.stock_count_item_id' => ['required', 'integer', 'distinct'],
            'entries.*.counted_quantity' => [
                'required',
                'numeric',
                'min:0',
                'decimal:0,4',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],
            'entries.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $entries = array_map(
            fn (array $entry): StockCountEntryData => new StockCountEntryData(
                stockCountItemId: (int) $entry['stock_count_item_id'],
                countedQuantity: (string) $entry['counted_quantity'],
                notes: $entry['notes'] ?? null,
            ),
            $validated['entries'],
        );

        try {
            $service->recordCount($count, $entries, $request->user());
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([
                'entries' => [$exception->getMessage()],
            ]);
        }

        return $this->show($request, $count->refresh(), $service);
    }

    /**
     * @return array<string, mixed>
     */
    private function countSummary(StockCount $count, User $user): array
    {
        return [
            'id' => $count->id,
            'document_number' => $count->document_number,
            'warehouse' => $count->warehouse->name,
            'count_type' => $count->count_type->value,
            'scope_description' => $count->scope_description,
            'status' => $count->status->value,
            'item_count' => $count->items_count ?? $count->items()->count(),
            'counted_item_count' => $count->items()->whereNotNull('counted_quantity')->count(),
            'started_at' => $count->started_at?->toIso8601String(),
            'can_start' => $user->can('start', $count),
            'can_count' => $user->can('count', $count),
        ];
    }
}
