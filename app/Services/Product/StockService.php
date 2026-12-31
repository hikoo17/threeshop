<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Services\Shopee\ShopeeProductPublisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public const INCOMING_CATEGORIES = [
        'purchase',
        'opening_stock',
        'customer_return',
        'adjustment_in',
    ];

    public const OUTGOING_CATEGORIES = [
        'sale_manual',
        'marketplace_order',
        'internal_use',
        'damaged',
        'lost',
        'supplier_return',
        'adjustment_out',
    ];

    /**
     * @param  array{type:string, transaction_category?:mixed, quantity:int|string, unit_cost?:mixed, unit_price?:mixed, discount?:mixed, extra_cost?:mixed, reference_no?:mixed, channel?:mixed, supplier_name?:mixed, purchase_order_no?:mixed, note?:mixed, metadata?:mixed, occurred_at?:mixed, idempotency_key?:mixed, attachment_path?:mixed, affects_stock?:mixed, source?:mixed}  $data
     */
    public function record(ProductVariation $variation, array $data): StockMovement
    {
        $type = $data['type'] === StockMovement::TYPE_OUT ? StockMovement::TYPE_OUT : StockMovement::TYPE_IN;
        $category = $this->resolveCategory($type, $data['transaction_category'] ?? null);
        $quantity = max(1, (int) $data['quantity']);
        $idempotencyKey = $this->stringOrNull($data['idempotency_key'] ?? null);
        $variation->loadMissing('product');
        $userId = $variation->product?->user_id;

        if ($idempotencyKey !== null && $userId) {
            $existing = StockMovement::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $affectsStock = array_key_exists('affects_stock', $data) ? (bool) $data['affects_stock'] : true;
        $discount = max(0, (float) ($data['discount'] ?? 0));
        $extraCost = max(0, (float) ($data['extra_cost'] ?? 0));
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        $movement = DB::transaction(function () use ($variation, $data, $type, $category, $quantity, $idempotencyKey, $userId, $affectsStock, $discount, $extraCost, $metadata) {
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->findOrFail($variation->id);

            if ($idempotencyKey !== null && $userId) {
                $existing = StockMovement::query()
                    ->where('user_id', $userId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $currentStock = (int) $variation->stock_available;
            $stockDelta = $affectsStock
                ? ($type === StockMovement::TYPE_IN ? $quantity : -$quantity)
                : 0;

            if ($type === StockMovement::TYPE_OUT && $affectsStock && $quantity > $currentStock) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok utama tidak mencukupi. Stok tersedia: '.$currentStock.'.',
                ]);
            }

            $newStock = max(0, $currentStock + $stockDelta);

            $rawUnitCost = is_numeric($data['unit_cost'] ?? null) && (float) $data['unit_cost'] > 0
                ? round((float) $data['unit_cost'], 2)
                : null;
            $costPrice = $rawUnitCost ?? (float) $variation->cost_price;
            $unitPrice = is_numeric($data['unit_price'] ?? null) && (float) $data['unit_price'] > 0
                ? round((float) $data['unit_price'], 2)
                : (float) $variation->price;

            if ($type === StockMovement::TYPE_IN
                && $affectsStock
                && $rawUnitCost !== null
                && in_array($category, ['purchase', 'opening_stock'], true)) {
                $variation->cost_price = $costPrice;
            }

            if ($type === StockMovement::TYPE_IN) {
                $unitPrice = 0.0;
                $totalAmount = $category === 'purchase'
                    ? max(0, round($quantity * $costPrice + $extraCost - $discount, 2))
                    : round($quantity * $costPrice, 2);
            } elseif (in_array($category, ['sale_manual', 'marketplace_order'], true)) {
                $totalAmount = max(0, round($quantity * $unitPrice - $discount, 2));
            } else {
                $unitPrice = 0.0;
                $totalAmount = round($quantity * $costPrice, 2);
            }

            $variation->stock_available = $newStock;
            $variation->save();

            if (! array_key_exists('affects_stock', $metadata)) {
                $metadata['affects_stock'] = $affectsStock;
            }
            if ($discount > 0) {
                $metadata['discount'] = $discount;
            }
            if ($extraCost > 0) {
                $metadata['extra_cost'] = $extraCost;
            }

            $movement = StockMovement::query()->create([
                'user_id' => $variation->product?->user_id,
                'shop_id' => $variation->shop_id,
                'product_id' => $variation->product_id,
                'variation_id' => $variation->id,
                'type' => $type,
                'source' => $this->stringOrNull($data['source'] ?? null) ?? 'manual',
                'transaction_category' => $category,
                'quantity' => $quantity,
                'stock_before' => $currentStock,
                'stock_after' => $newStock,
                'unit_cost' => $costPrice,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'reference_no' => $this->stringOrNull($data['reference_no'] ?? null),
                'channel' => $this->stringOrNull($data['channel'] ?? null),
                'supplier_name' => $this->stringOrNull($data['supplier_name'] ?? null),
                'purchase_order_no' => $this->stringOrNull($data['purchase_order_no'] ?? null),
                'note' => $this->stringOrNull($data['note'] ?? null),
                'metadata' => $metadata !== [] ? $metadata : null,
                'idempotency_key' => $idempotencyKey,
                'attachment_path' => $this->stringOrNull($data['attachment_path'] ?? null),
                'occurred_at' => $this->dateOrToday($data['occurred_at'] ?? null),
            ]);

            $product = Product::query()->find($variation->product_id);
            if ($product) {
                $product->forceFill([
                    'stock_available' => (int) ProductVariation::query()->where('product_id', $product->id)->sum('stock_available'),
                ])->save();
            }

            return $movement;
        });

        $this->pushToShopee($variation->refresh()->product);

        return $movement;
    }

    public function deleteMovement(StockMovement $movement): void
    {
        if ($movement->source === 'order' || $movement->transaction_category === 'marketplace_order') {
            throw ValidationException::withMessages([
                'movement' => 'Transaksi pesanan marketplace dikelola otomatis dan tidak dapat dihapus manual.',
            ]);
        }

        $variation = DB::transaction(function () use ($movement) {
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->find($movement->variation_id);

            if ($variation) {
                $delta = (int) $movement->stock_after - (int) $movement->stock_before;

                if ($delta === 0
                    && (int) $movement->stock_before === 0
                    && (int) $movement->stock_after === 0
                    && $movement->metadata === null) {
                    $delta = $movement->type === StockMovement::TYPE_IN
                        ? (int) $movement->quantity
                        : -(int) $movement->quantity;
                }

                $newStock = (int) $variation->stock_available - $delta;

                if ($newStock < 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Transaksi tidak dapat dihapus karena stok utama sudah terpakai atau berubah.',
                    ]);
                }

                $variation->stock_available = $newStock;
                $variation->save();
            }

            $movement->delete();

            if ($variation?->product) {
                $variation->product->forceFill([
                    'stock_available' => (int) ProductVariation::query()->where('product_id', $variation->product_id)->sum('stock_available'),
                ])->save();
            }

            return $variation;
        });

        $this->pushToShopee($variation?->refresh()->product);
    }

    private function resolveCategory(string $type, mixed $category): string
    {
        $category = is_string($category) ? trim($category) : '';

        if ($type === StockMovement::TYPE_IN) {
            return in_array($category, self::INCOMING_CATEGORIES, true) ? $category : 'purchase';
        }

        return in_array($category, self::OUTGOING_CATEGORIES, true) ? $category : 'sale_manual';
    }

    private function pushToShopee(?Product $product): void
    {
        if (! $product) {
            return;
        }

        try {
            app(ShopeeProductPublisher::class)->pushStock($product);
        } catch (\Throwable) {
            // Stok lokal tetap tersimpan walaupun Shopee sedang tidak dapat dihubungi.
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }

    private function dateOrToday(mixed $value): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        return now()->toDateString();
    }
}
