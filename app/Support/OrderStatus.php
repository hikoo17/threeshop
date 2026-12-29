<?php

namespace App\Support;

/**
 * Pemetaan status pesanan Shopee Open Platform API V2 (order_status) ke grup
 * metrik dashboard.
 *
 * Sumber nilai mentah: Shopee Order API V2 — get_order_list / get_order_detail.
 * Nilai yang tidak dikenal tidak dipaksa masuk grup penjualan: dianggap "other".
 */
class OrderStatus
{
    /**
     * @var array<string, array{label: string, group: string, tone: string, description: string}>
     */
    public const MAP = [
        'UNPAID' => ['label' => 'Belum dibayar', 'group' => 'unpaid', 'tone' => 'warning', 'description' => 'Pesanan dibuat tetapi pembayaran belum diterima.'],
        'READY_TO_SHIP' => ['label' => 'Siap dikirim', 'group' => 'pending', 'tone' => 'info', 'description' => 'Sudah dibayar dan menunggu diproses/dikirim penjual.'],
        'PROCESSED' => ['label' => 'Diproses', 'group' => 'pending', 'tone' => 'info', 'description' => 'Pesanan sedang diproses penjual sebelum diserahkan ke kurir.'],
        'RETRY_SHIP' => ['label' => 'Kirim ulang', 'group' => 'pending', 'tone' => 'warning', 'description' => 'Pesanan perlu dikirim ulang setelah percobaan pengiriman gagal.'],
        'SHIPPED' => ['label' => 'Dalam pengiriman', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Paket sudah diserahkan ke kurir dan dalam perjalanan.'],
        'TO_CONFIRM_RECEIVE' => ['label' => 'Menunggu konfirmasi penerimaan', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Paket tiba/dalam pengantaran akhir dan menunggu konfirmasi penerimaan.'],
        'IN_CANCEL' => ['label' => 'Pembatalan diproses', 'group' => 'cancelled', 'tone' => 'warning', 'description' => 'Permintaan pembatalan sedang diproses.'],
        'CANCELLED' => ['label' => 'Dibatalkan', 'group' => 'cancelled', 'tone' => 'danger', 'description' => 'Pesanan dibatalkan.'],
        'TO_RETURN' => ['label' => 'Return / Refund', 'group' => 'return', 'tone' => 'danger', 'description' => 'Pesanan dalam proses pengembalian dana/barang.'],
        'COMPLETED' => ['label' => 'Selesai', 'group' => 'completed', 'tone' => 'success', 'description' => 'Pesanan selesai.'],

        // Status TikTok Shop Open API (order/202309)
        'ON_HOLD' => ['label' => 'Ditahan', 'group' => 'pending', 'tone' => 'warning', 'description' => 'Pesanan diterima dan menunggu diproses penjual.'],
        'AWAITING_SHIPMENT' => ['label' => 'Menunggu pengiriman', 'group' => 'pending', 'tone' => 'info', 'description' => 'Sudah dibayar dan siap dikirim penjual.'],
        'PARTIALLY_SHIPPING' => ['label' => 'Sebagian dikirim', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Sebagian item pesanan sudah dikirim.'],
        'AWAITING_COLLECTION' => ['label' => 'Menunggu penjemputan', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Pengiriman diatur, paket menunggu dijemput kurir.'],
        'IN_TRANSIT' => ['label' => 'Dalam perjalanan', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Paket sudah diambil kurir dan dalam perjalanan.'],
        'DELIVERED' => ['label' => 'Terkirim', 'group' => 'shipping', 'tone' => 'info', 'description' => 'Paket sudah diterima pembeli.'],
    ];

    /**
     * Grup status yang dihitung sebagai penjualan berhasil (sudah dibayar dan
     * tidak dibatalkan/dikembalikan). UNPAID, IN_CANCEL, CANCELLED, TO_RETURN,
     * dan status tak dikenal tidak dihitung.
     *
     * @var list<string>
     */
    public const SALES_GROUPS = ['pending', 'shipping', 'completed'];

    /**
     * @var array<string, string>
     */
    public const GROUP_LABELS = [
        'unpaid' => 'Belum dibayar',
        'pending' => 'Pending (diproses)',
        'shipping' => 'Dalam pengiriman',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'return' => 'Return / Refund',
        'other' => 'Lainnya',
    ];

    /**
     * Urutan tampil grup pada grafik distribusi status.
     *
     * @var list<string>
     */
    public const GROUP_ORDER = ['unpaid', 'pending', 'shipping', 'completed', 'cancelled', 'return', 'other'];

    /**
     * Status Shopee yang dapat dikirim sebagai filter order_status.
     *
     * @var list<string>
     */
    public const FILTERABLE = [
        'UNPAID',
        'READY_TO_SHIP',
        'PROCESSED',
        'RETRY_SHIP',
        'SHIPPED',
        'TO_CONFIRM_RECEIVE',
        'IN_CANCEL',
        'CANCELLED',
        'TO_RETURN',
        'COMPLETED',
        'ON_HOLD',
        'AWAITING_SHIPMENT',
        'PARTIALLY_SHIPPING',
        'AWAITING_COLLECTION',
        'IN_TRANSIT',
        'DELIVERED',
    ];

    public static function isKnown(string $status): bool
    {
        return isset(self::MAP[$status]);
    }

    public static function label(string $status): string
    {
        return self::MAP[$status]['label'] ?? ($status !== '' ? $status : 'Tidak diketahui');
    }

    public static function group(string $status): string
    {
        return self::MAP[$status]['group'] ?? 'other';
    }

    public static function tone(string $status): string
    {
        return self::MAP[$status]['tone'] ?? 'neutral';
    }

    public static function groupLabel(string $group): string
    {
        return self::GROUP_LABELS[$group] ?? ucfirst($group);
    }

    /**
     * Status pengiriman yang perlu dicek tracking-nya.
     *
     * @var list<string>
     */
    public const SHIPPING_STATUSES = ['SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN', 'PARTIALLY_SHIPPING', 'AWAITING_COLLECTION', 'IN_TRANSIT', 'DELIVERED'];

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::FILTERABLE as $status) {
            $options[$status] = self::label($status);
        }

        return $options;
    }
}
