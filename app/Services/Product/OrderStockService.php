<?php

namespace App\Services\Product;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\StockMovementAudit;
use App\Services\Shopee\ShopeeProductPublisher;
use App\Support\OrderStatus;
use Illuminate\Support\Facades\DB;

class OrderStockService
{
    public function syncOrder(Order $order): void
    {
        $order->loadMissing(['items', 'marketplace']);

        $isSale = in_array($order->status_group, OrderStatus::SALES_GROUPS, true);
        $desired = [];

        if ($isSale) {
            foreach ($order->items as $item) {
                $quantity = max(0, (int) $item->quantity);
                if ($quantity <= 0) {
                    continue;
                }

                $variation = $this->matchVariation($order, $item);
                if (! $variation) {
                    continue;
                }

                $id = $variation->id;
                if (! isset($desired[$id])) {
                    $desired[$id] = ['variation' => $variation, 'qty' => 0, 'total' => 0.0];
                }

                $desired[$id]['qty'] += $quantity;
                $desired[$id]['total'] += (float) $item->line_total;
            }
        }

        $existing = StockMovement::query()
            ->where('source', 'order')
            ->where('reference_no', $order->external_order_id)
            ->get();

        $existingQty = $existing
            ->groupBy('variation_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity'))
            ->sortKeys()
            ->all();

        $desiredQty = collect($desired)
            ->map(fn ($row) => (int) $row['qty'])
            ->sortKeys()
            ->all();

        if ($existingQty === $desiredQty) {
            return;
        }

        $affectedProductIds = DB::transaction(function () use ($existing, $desired, $order) {
            $affected = [];

            foreach ($existing as $movement) {
                $variation = ProductVariation::query()->lockForUpdate()->find($movement->variation_id);
                if ($variation) {
                    $metadata = is_array($movement->metadata) ? $movement->metadata : [];
                    $usedAvailable = array_key_exists('stock_available_used', $metadata)
                        ? (int) $metadata['stock_available_used']
                        : (int) $movement->quantity;
                    $backorderAdded = (int) ($metadata['backorder_added'] ?? 0);

                    $variation->stock_available = (int) $variation->stock_available + $usedAvailable;
                    if ($backorderAdded > 0) {
                        $variation->backorder_qty = max(0, (int) $variation->backorder_qty - $backorderAdded);
                    }
                    $variation->save();
                    $affected[] = $variation->product_id;
                }
                $movement->delete();
            }

            foreach ($desired as $variationId => $row) {
                $variation = ProductVariation::query()->lockForUpdate()->find($variationId);
                if (! $variation) {
                    continue;
                }

                $quantity = (int) $row['qty'];
                $stockBefore = max(0, (int) $variation->stock_available);
                $backorderBefore = max(0, (int) $variation->backorder_qty);
                $usedAvailable = min($stockBefore, $quantity);
                $backorderAdded = max(0, $quantity - $usedAvailable);
                $stockAfter = $stockBefore - $usedAvailable;
                $backorderAfter = $backorderBefore + $backorderAdded;

                $variation->stock_available = $stockAfter;
                $variation->backorder_qty = $backorderAfter;
                $variation->save();

                $total = (float) $row['total'];
                $unitPrice = $quantity > 0 ? round($total / $quantity, 2) : (float) $variation->price;

                $movement = StockMovement::query()->create([
                    'user_id' => $order->user_id,
                    'shop_id' => $order->shop_id,
                    'product_id' => $variation->product_id,
                    'variation_id' => $variation->id,
                    'type' => StockMovement::TYPE_OUT,
                    'source' => 'order',
                    'transaction_category' => 'marketplace_order',
                    'quantity' => $quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'unit_cost' => (float) $variation->cost_price,
                    'unit_price' => $unitPrice,
                    'total_amount' => round($total > 0 ? $total : $unitPrice * $quantity, 2),
                    'reference_no' => $order->external_order_id,
                    'channel' => $order->marketplace?->name ?? ucfirst((string) $order->marketplace?->code),
                    'note' => 'Penjualan otomatis dari order',
                    'metadata' => [
                        'order_status' => $order->status,
                        'order_status_group' => $order->status_group,
                        'stock_available_used' => $usedAvailable,
                        'backorder_added' => $backorderAdded,
                        'backorder_before' => $backorderBefore,
                        'backorder_after' => $backorderAfter,
                    ],
                    'occurred_at' => ($order->pay_time ?? $order->order_created_at ?? now())->toDateString(),
                ]);

                StockMovementAudit::query()->create([
                    'stock_movement_id' => $movement->id,
                    'user_id' => $order->user_id,
                    'action' => 'created',
                    'changes' => array_filter([
                        'quantity' => ['before' => null, 'after' => $quantity],
                        'stock_before' => ['before' => null, 'after' => $stockBefore],
                        'stock_after' => ['before' => null, 'after' => $stockAfter],
                        'backorder_qty' => $backorderAdded > 0 ? ['before' => $backorderBefore, 'after' => $backorderAfter] : null,
                    ]),
                    'reason' => null,
                ]);

                $affected[] = $variation->product_id;
            }

            foreach (array_unique($affected) as $productId) {
                $product = Product::query()->find($productId);
                if ($product) {
                    $product->forceFill([
                        'stock_available' => (int) ProductVariation::query()->where('product_id', $productId)->sum('stock_available'),
                        'backorder_qty' => (int) ProductVariation::query()->where('product_id', $productId)->sum('backorder_qty'),
                    ])->save();
                }
            }

            return array_values(array_unique($affected));
        });

        foreach (Product::query()->whereIn('id', $affectedProductIds)->get() as $product) {
            try {
                app(ShopeeProductPublisher::class)->pushStock($product);
            } catch (\Throwable) {
                // Perubahan lokal tetap tersimpan.
            }
        }
    }

    private function matchVariation(Order $order, $item): ?ProductVariation
    {
        $itemId = trim((string) $item->external_item_id);
        $modelId = trim((string) ($item->external_model_id ?? '0')) ?: '0';

        if ($itemId === '') {
            return null;
        }

        return ProductVariation::query()
            ->where('shop_id', $order->shop_id)
            ->where('external_model_id', $modelId)
            ->whereHas('product', fn ($query) => $query
                ->where('shop_id', $order->shop_id)
                ->where('external_item_id', $itemId))
            ->first();
    }
}
