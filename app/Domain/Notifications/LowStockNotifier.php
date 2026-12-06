<?php

namespace App\Domain\Notifications;

use App\Domain\Administration\Services\SystemSettingService;
use App\Domain\Catalog\Models\Item;
use App\Domain\Inventory\Models\InventoryBalance;
use App\Domain\Inventory\Models\StockTransaction;
use App\Domain\Warehouse\Models\Warehouse;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Permissions;
use Throwable;

/**
 * Raises a low-stock alert when an outbound movement crosses the reorder level.
 */
final class LowStockNotifier
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SystemSettingService $settings,
    ) {}

    public function check(StockTransaction $transaction): void
    {
        if (! $this->enabled()) {
            return;
        }

        $transaction->loadMissing('items');

        foreach ($transaction->items as $line) {
            if ((int) $line->direction >= 0) {
                continue;
            }

            $item = Item::query()->find($line->item_id);

            if ($item === null) {
                continue;
            }

            $threshold = (float) $item->reorder_level > 0
                ? (float) $item->reorder_level
                : (float) $item->minimum_stock;

            if ($threshold <= 0) {
                continue;
            }

            $balance = InventoryBalance::query()
                ->where('warehouse_id', $transaction->warehouse_id)
                ->where('stock_dimension_id', $line->stock_dimension_id)
                ->where('item_id', $line->item_id)
                ->where('batch_key', $line->batch_id ?? 0)
                ->first();

            if ($balance === null) {
                continue;
            }

            $after = (float) $balance->on_hand_quantity;
            $before = $after + (float) $line->quantity;

            if ($before > $threshold && $after <= $threshold) {
                $this->notify($item, $transaction, $after, $threshold);
            }
        }
    }

    private function notify(Item $item, StockTransaction $transaction, float $onHand, float $threshold): void
    {
        $warehouse = Warehouse::query()->find($transaction->warehouse_id);

        $recipients = User::query()
            ->where('status', UserStatus::Active->value)
            ->permission(Permissions::INVENTORY_BALANCES_VIEW)
            ->get()
            ->filter(fn (User $user): bool => $user->hasGlobalAccess()
                || in_array($transaction->warehouse_id, $user->activeWarehouseIds(), true));

        if ($recipients->isEmpty()) {
            return;
        }

        $this->notifications->sendMany($recipients, 'Low stock: '.$item->name, sprintf(
            '%s at %s has fallen to %s, at or below its reorder level of %s.',
            $item->name,
            $warehouse?->name ?? 'the warehouse',
            $this->quantity($onHand),
            $this->quantity($threshold),
        ), [
            'category' => NotificationCategory::INVENTORY,
            'type' => 'low_stock',
            'icon' => 'exclamation-triangle',
            'url' => route('inventory.balances.index'),
            'dedupeKey' => 'low-stock:'.$transaction->warehouse_id.':'.$item->id.':'.now()->toDateString(),
            'meta' => [
                'item_id' => $item->id,
                'warehouse_id' => $transaction->warehouse_id,
            ],
        ]);
    }

    private function enabled(): bool
    {
        try {
            return filter_var(
                $this->settings->get('inventory.low_stock_notification', '1'),
                FILTER_VALIDATE_BOOLEAN,
            );
        } catch (Throwable) {
            return false;
        }
    }

    private function quantity(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}
