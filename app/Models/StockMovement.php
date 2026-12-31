<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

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
        'transaction_no',
        'status',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'corrected_at',
        'corrected_by',
        'correction_reason',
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

    public const STATUS_LABELS = [
        'recorded' => 'Tercatat',
        'corrected' => 'Dikoreksi',
        'cancelled' => 'Dibatalkan',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $movement) {
            if (empty($movement->transaction_no)) {
                $movement->transaction_no = 'STK-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            }

            if (empty($movement->status)) {
                $movement->status = 'recorded';
            }
        });
    }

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
            'cancelled_at' => 'datetime',
            'corrected_at' => 'datetime',
        ];
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->transaction_category] ?? ucfirst((string) $this->transaction_category);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(StockMovementAttachment::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(StockMovementAudit::class)->orderBy('created_at')->orderBy('id');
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
