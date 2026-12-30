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
    /**
     * @param  array{type:string, quantity:int|string, unit_cost?:mixed, unit_price?:mixed, reference_no?:mixed, channel?:mixed, note?:mixed, occurred_at?:mixed}  $data
     */
    public function record(ProductVariation $variation, array $data): StockMovement
    {
        $type = $data['type'] === StockMovement::TYPE_OUT ? StockMovement::TYPE_OUT : StockMovement::TYPE_IN;
        $quantity = max(1, (int) $data['quantity']);

        $movement = DB::transaction(function () use ($variation, $data, $type, $quantity) {
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->findOrFail($variation->id);

            $currentStock = (int) $variation->stock_available;

            if ($type === StockMovement::TYPE_OUT && $quantity > $currentStock) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok utama tidak mencukupi. Stok tersedia: '.$currentStock.'.',
                ]);
            }

            $newStock = $type === StockMovement::TYPE_IN
                ? $currentStock + $quantity
                : $currentStock - $quantity;

            $costPrice = is_numeric($data['unit_cost'] ?? null) && (float) $data['unit_cost'] > 0
                ? round((float) $data['unit_cost'], 2)
                : (float) $variation->cost_price;

            if ($type === StockMovement::TYPE_IN && is_numeric($data['unit_cost'] ?? null) && (float) $data['unit_cost'] > 0) {
                $variation->cost_price = $costPrice;
            }

            $variation->stock_available = $newStock;
            $variation->save();

            $unitPrice = is_numeric($data['unit_price'] ?? null) && (float) $data['unit_price'] > 0
                ? round((float) $data['unit_price'], 2)
                : (float) $variation->price;

            $totalAmount = round($quantity * ($type === StockMovement::TYPE_IN ? $costPrice : $unitPrice), 2);

            $movement = StockMovement::query()->create([
                'user_id' => $variation->product?->user_id,
                'shop_id' => $variation->shop_id,
                'product_id' => $variation->product_id,
                'variation_id' => $variation->id,
                'type' => $type,
                'quantity' => $quantity,
                'unit_cost' => $costPrice,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'reference_no' => $this->stringOrNull($data['reference_no'] ?? null),
                'channel' => $this->stringOrNull($data['channel'] ?? null),
                'note' => $this->stringOrNull($data['note'] ?? null),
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
        $variation = DB::transaction(function () use ($movement) {
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->find($movement->variation_id);

            if ($variation) {
                $quantity = (int) $movement->quantity;

                if ($movement->type === StockMovement::TYPE_IN) {
                    if ((int) $variation->stock_available < $quantity) {
                        throw ValidationException::withMessages([
                            'quantity' => 'Transaksi tidak dapat dihapus karena stok utama sudah terpakai.',
                        ]);
                    }
                    $variation->stock_available = (int) $variation->stock_available - $quantity;
                } else {
                    $variation->stock_available = (int) $variation->stock_available + $quantity;
                }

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
