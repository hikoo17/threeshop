<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\StockMovementAudit;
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

            $currentStock = max(0, (int) $variation->stock_available);
            $currentBackorder = max(0, (int) $variation->backorder_qty);

            if ($type === StockMovement::TYPE_OUT && $affectsStock && $quantity > $currentStock) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok utama tidak mencukupi. Stok tersedia: '.$currentStock.'.',
                ]);
            }

            $backorderSettled = 0;
            $newBackorder = $currentBackorder;

            if (! $affectsStock) {
                $newStock = $currentStock;
            } elseif ($type === StockMovement::TYPE_IN) {
                $backorderSettled = min($currentBackorder, $quantity);
                $newBackorder = $currentBackorder - $backorderSettled;
                $newStock = $currentStock + ($quantity - $backorderSettled);
            } else {
                $newStock = $currentStock - $quantity;
            }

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

            $poBefore = (int) $variation->stock_po;
            $poConsumed = 0;
            if ($type === StockMovement::TYPE_IN && $category === 'purchase' && $affectsStock && $poBefore > 0) {
                $poConsumed = min($poBefore, $quantity);
                $variation->stock_po = $poBefore - $poConsumed;
            }

            $variation->stock_available = $newStock;
            $variation->backorder_qty = $newBackorder;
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
            if ($poConsumed > 0) {
                $metadata['po_consumed'] = $poConsumed;
            }
            if ($backorderSettled > 0) {
                $metadata['backorder_settled'] = $backorderSettled;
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

            StockMovementAudit::query()->create([
                'stock_movement_id' => $movement->id,
                'user_id' => $data['actor_id'] ?? $movement->user_id,
                'action' => 'created',
                'changes' => array_filter([
                    'quantity' => ['before' => null, 'after' => $quantity],
                    'stock_before' => ['before' => null, 'after' => $currentStock],
                    'stock_after' => ['before' => null, 'after' => $newStock],
                    'stock_po' => $poConsumed > 0 ? ['before' => $poBefore, 'after' => $poBefore - $poConsumed] : null,
                    'backorder_qty' => $backorderSettled > 0 ? ['before' => $currentBackorder, 'after' => $newBackorder] : null,
                ]),
                'reason' => null,
            ]);

            $product = Product::query()->find($variation->product_id);
            if ($product) {
                $product->forceFill([
                    'stock_available' => (int) ProductVariation::query()->where('product_id', $product->id)->sum('stock_available'),
                    'backorder_qty' => (int) ProductVariation::query()->where('product_id', $product->id)->sum('backorder_qty'),
                ])->save();
            }

            return $movement;
        });

        $this->pushToShopee($variation->refresh()->product);

        return $movement;
    }

    public function cancelMovement(StockMovement $movement, int $actorId, string $reason): StockMovement
    {
        if ($movement->status === 'cancelled') {
            throw ValidationException::withMessages([
                'movement' => 'Transaksi ini sudah dibatalkan sebelumnya.',
            ]);
        }

        if ($movement->source === 'order' || $movement->transaction_category === 'marketplace_order') {
            throw ValidationException::withMessages([
                'movement' => 'Transaksi pesanan marketplace dikelola otomatis dan tidak dapat dibatalkan manual.',
            ]);
        }

        $variation = DB::transaction(function () use ($movement, $actorId, $reason) {
            $movement->refresh();
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->find($movement->variation_id);

            if ($variation) {
                $metadata = is_array($movement->metadata) ? $movement->metadata : [];
                $currentStock = max(0, (int) $variation->stock_available);
                $currentBackorder = max(0, (int) $variation->backorder_qty);
                $newStock = $currentStock;
                $newBackorder = $currentBackorder;
                $quantity = (int) $movement->quantity;

                if ($this->affectsStock($movement)) {
                    if ($movement->type === StockMovement::TYPE_IN) {
                        $backorderSettled = min($quantity, (int) ($metadata['backorder_settled'] ?? 0));
                        $availableAdded = $quantity - $backorderSettled;

                        if ($availableAdded > $currentStock) {
                            throw ValidationException::withMessages([
                                'movement' => 'Transaksi tidak dapat dibatalkan karena stok utama sudah terpakai atau berubah.',
                            ]);
                        }

                        $newStock = $currentStock - $availableAdded;
                        $newBackorder = $currentBackorder + $backorderSettled;
                    } else {
                        $newStock = $currentStock + $quantity;
                    }
                }

                $variation->stock_available = $newStock;
                $variation->backorder_qty = $newBackorder;
                $poConsumed = (int) ($metadata['po_consumed'] ?? 0);
                if ($poConsumed > 0 && $movement->type === StockMovement::TYPE_IN) {
                    $variation->stock_po = (int) $variation->stock_po + $poConsumed;
                }
                $variation->save();

                StockMovementAudit::query()->create([
                    'stock_movement_id' => $movement->id,
                    'user_id' => $actorId,
                    'action' => 'cancelled',
                    'changes' => array_filter([
                        'stock_before' => ['before' => $currentStock, 'after' => $newStock],
                        'backorder_qty' => $newBackorder !== $currentBackorder ? ['before' => $currentBackorder, 'after' => $newBackorder] : null,
                        'quantity_impact' => ['before' => $this->stockImpact($movement), 'after' => 0],
                    ]),
                    'reason' => $reason,
                ]);
            }

            $movement->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $actorId,
                'cancel_reason' => $reason,
            ])->save();

            if ($variation?->product) {
                $variation->product->forceFill([
                    'stock_available' => (int) ProductVariation::query()->where('product_id', $variation->product_id)->sum('stock_available'),
                    'backorder_qty' => (int) ProductVariation::query()->where('product_id', $variation->product_id)->sum('backorder_qty'),
                ])->save();
            }

            return $variation;
        });

        $this->pushToShopee($variation?->refresh()->product);

        return $movement->refresh();
    }

    public function deleteMovement(StockMovement $movement): void
    {
        $this->cancelMovement($movement, (int) $movement->user_id, 'Dibatalkan oleh pengguna.');
    }

    public function correctMovement(StockMovement $movement, array $data, int $actorId): StockMovement
    {
        if ($movement->status === 'cancelled') {
            throw ValidationException::withMessages([
                'movement' => 'Transaksi yang sudah dibatalkan tidak dapat dikoreksi.',
            ]);
        }

        if ($movement->source === 'order' || $movement->transaction_category === 'marketplace_order') {
            throw ValidationException::withMessages([
                'movement' => 'Transaksi pesanan marketplace dikelola otomatis dan tidak dapat dikoreksi manual.',
            ]);
        }

        $oldQuantity = (int) $movement->quantity;
        $newQuantity = array_key_exists('quantity', $data) && $data['quantity'] !== null
            ? max(1, (int) $data['quantity'])
            : $oldQuantity;

        $updates = [];
        $changes = [];
        $metadata = is_array($movement->metadata) ? $movement->metadata : [];

        if ($newQuantity !== $oldQuantity) {
            $updates['quantity'] = $newQuantity;
            $changes['quantity'] = ['before' => $oldQuantity, 'after' => $newQuantity];
        }

        $oldCategory = $movement->transaction_category;
        $newCategory = $oldCategory;
        if (array_key_exists('transaction_category', $data) && $data['transaction_category'] !== null && $data['transaction_category'] !== '') {
            $newCategory = (string) $data['transaction_category'];
            $allowedCategories = $movement->type === StockMovement::TYPE_IN
                ? self::INCOMING_CATEGORIES
                : self::OUTGOING_CATEGORIES;

            if (! in_array($newCategory, $allowedCategories, true)) {
                throw ValidationException::withMessages([
                    'transaction_category' => 'Kategori transaksi tidak sesuai dengan arah pergerakan stok.',
                ]);
            }

            if ($newCategory !== $oldCategory) {
                $updates['transaction_category'] = $newCategory;
                $changes['transaction_category'] = ['before' => $oldCategory, 'after' => $newCategory];
            }
        }

        foreach (['reference_no', 'supplier_name', 'purchase_order_no', 'note'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $newValue = $this->stringOrNull($data[$field]);
            $oldValue = $movement->{$field};

            if ($newValue !== $oldValue) {
                $updates[$field] = $newValue;
                $changes[$field] = ['before' => $oldValue, 'after' => $newValue];
            }
        }

        $oldDiscount = (float) ($metadata['discount'] ?? 0);
        $newDiscount = array_key_exists('discount', $data) && $data['discount'] !== null
            ? max(0, round((float) $data['discount'], 2))
            : $oldDiscount;
        if (abs($newDiscount - $oldDiscount) > 0.0001) {
            $changes['discount'] = ['before' => $oldDiscount, 'after' => $newDiscount];
            if ($newDiscount > 0) {
                $metadata['discount'] = $newDiscount;
            } else {
                unset($metadata['discount']);
            }
            $updates['metadata'] = $metadata !== [] ? $metadata : null;
        }

        $oldExtraCost = (float) ($metadata['extra_cost'] ?? 0);
        $newExtraCost = array_key_exists('extra_cost', $data) && $data['extra_cost'] !== null
            ? max(0, round((float) $data['extra_cost'], 2))
            : $oldExtraCost;
        if (abs($newExtraCost - $oldExtraCost) > 0.0001) {
            $changes['extra_cost'] = ['before' => $oldExtraCost, 'after' => $newExtraCost];
            if ($newExtraCost > 0) {
                $metadata['extra_cost'] = $newExtraCost;
            } else {
                unset($metadata['extra_cost']);
            }
            $updates['metadata'] = $metadata !== [] ? $metadata : null;
        }

        if (! empty($data['attachment_changes'])) {
            $changes['attachments'] = [
                'before' => $data['attachment_count_before'] ?? null,
                'after' => $data['attachment_count_after'] ?? null,
            ];
        }

        if ($changes === []) {
            throw ValidationException::withMessages([
                'correction_reason' => 'Tidak ada perubahan data yang perlu dikoreksi.',
            ]);
        }

        $variation = DB::transaction(function () use ($movement, $updates, $changes, $newQuantity, $oldQuantity, $newCategory, $oldCategory, $newDiscount, $oldDiscount, $newExtraCost, $oldExtraCost, $actorId, $data) {
            $movement->refresh();
            $variation = ProductVariation::query()
                ->with('product')
                ->lockForUpdate()
                ->findOrFail($movement->variation_id);

            $affectsStock = $this->affectsStock($movement);
            $sign = $movement->type === StockMovement::TYPE_IN ? 1 : -1;
            $oldEffect = $affectsStock ? $sign * $oldQuantity : 0;
            $newEffect = $affectsStock ? $sign * $newQuantity : 0;
            $stockDelta = $newEffect - $oldEffect;
            $currentStock = (int) $variation->stock_available;
            $newStock = $currentStock + $stockDelta;

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Koreksi jumlah tidak dapat dilakukan karena stok utama tidak mencukupi.',
                ]);
            }

            $hasSnapshot = $this->hasStockSnapshot($movement);
            $oldBefore = $hasSnapshot ? max(0, (int) $movement->stock_before) : max(0, $currentStock - $oldEffect);
            $oldAfter = $hasSnapshot ? max(0, (int) $movement->stock_after) : $currentStock;
            $newBefore = $oldBefore;
            $newAfter = $oldBefore + $newEffect;

            if ($stockDelta !== 0) {
                if ($newStock < 0) {
                    $variation->backorder_qty = max(0, (int) $variation->backorder_qty) + abs($newStock);
                    $newStock = 0;
                }
                $variation->stock_available = $newStock;
                $variation->save();
            }

            $updates['stock_before'] = $newBefore;
            $updates['stock_after'] = $newAfter;

            $changedFinancials = $newQuantity !== $oldQuantity
                || $newCategory !== $oldCategory
                || abs($newDiscount - $oldDiscount) > 0.0001
                || abs($newExtraCost - $oldExtraCost) > 0.0001;

            if ($changedFinancials) {
                $unitCost = (float) $movement->unit_cost;
                $unitPrice = (float) $movement->unit_price;

                if ($movement->type === StockMovement::TYPE_IN) {
                    $updates['total_amount'] = $newCategory === 'purchase'
                        ? max(0, round($newQuantity * $unitCost + $newExtraCost - $newDiscount, 2))
                        : round($newQuantity * $unitCost, 2);
                } elseif (in_array($newCategory, ['sale_manual', 'marketplace_order'], true)) {
                    if ($unitPrice <= 0) {
                        $unitPrice = (float) $variation->price;
                        $updates['unit_price'] = $unitPrice;
                    }
                    $updates['total_amount'] = max(0, round($newQuantity * $unitPrice - $newDiscount, 2));
                } else {
                    $updates['unit_price'] = 0;
                    $updates['total_amount'] = round($newQuantity * $unitCost, 2);
                }
            }

            $updates['status'] = 'corrected';
            $updates['corrected_at'] = now();
            $updates['corrected_by'] = $actorId;
            $updates['correction_reason'] = $this->stringOrNull($data['correction_reason'] ?? null) ?? 'Koreksi transaksi.';

            $movement->forceFill($updates)->save();

            $changes['stock_before'] = ['before' => $oldBefore, 'after' => $newBefore];
            $changes['stock_after'] = ['before' => $oldAfter, 'after' => $newAfter];

            StockMovementAudit::query()->create([
                'stock_movement_id' => $movement->id,
                'user_id' => $actorId,
                'action' => 'corrected',
                'changes' => $changes,
                'reason' => $updates['correction_reason'],
            ]);

            $variation->product?->forceFill([
                'stock_available' => (int) ProductVariation::query()->where('product_id', $variation->product_id)->sum('stock_available'),
                'backorder_qty' => (int) ProductVariation::query()->where('product_id', $variation->product_id)->sum('backorder_qty'),
            ])->save();

            return $variation;
        });

        $this->pushToShopee($variation->refresh()->product);

        return $movement->refresh();
    }

    private function stockImpact(StockMovement $movement): int
    {
        if (! $this->affectsStock($movement)) {
            return 0;
        }

        $quantity = (int) $movement->quantity;

        return $movement->type === StockMovement::TYPE_IN ? $quantity : -$quantity;
    }

    private function affectsStock(StockMovement $movement): bool
    {
        $metadata = is_array($movement->metadata) ? $movement->metadata : [];

        return ! array_key_exists('affects_stock', $metadata) || (bool) $metadata['affects_stock'];
    }

    private function hasStockSnapshot(StockMovement $movement): bool
    {
        return ! ((int) $movement->stock_before === 0
            && (int) $movement->stock_after === 0
            && $movement->metadata === null);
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
