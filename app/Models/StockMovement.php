<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    public const CATEGORY_LABELS = [
        'purchase' => 'Pembelian dari Supplier',
        'opening_stock' => 'Stok Awal',
        'customer_return' => 'Retur Pelanggan / Marketplace',
        'adjustment_in' => 'Penyesuaian Stok Masuk',
        'sale_manual' => 'Penjualan Manual',
        'marketplace_order' => 'Pesanan Marketplace',
        'internal_use' => 'Pemakaian Internal',
        'damaged' => 'Barang Rusak / Cacat',
        'lost' => 'Barang Hilang',
        'supplier_return' => 'Retur ke Supplier',
        'adjustment_out' => 'Penyesuaian Stok Keluar',
    ];

    protected $fillable = [
        'user_id',
        'shop_id',
        'product_id',
        'variation_id',
        'type',
        'source',
        'transaction_category',
        'quantity',
        'stock_before',
        'stock_after',
        'unit_cost',
        'unit_price',
        'total_amount',
        'reference_no',
        'channel',
        'supplier_name',
        'purchase_order_no',
        'note',
        'metadata',
        'idempotency_key',
        'attachment_path',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
            'unit_cost' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'occurred_at' => 'date',
            'metadata' => 'array',
        ];
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->transaction_category] ?? ucfirst((string) $this->transaction_category);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(ProductVariation::class, 'variation_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
