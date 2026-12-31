<?php

namespace App\Services\Logistics;

/**
 * Menerjemahkan status mentah marketplace (Shopee logistics_status, status
 * pesanan Shopee, status paket/order TikTok Shop) menjadi status internal
 * yang seragam + warna marker map.
 *
 * Internal status -> warna marker:
 *  in_transit  BLUE    sedang dalam perjalanan
 *  awaiting    YELLOW  menunggu pickup / diproses
 *  delivered   GREEN   berhasil diterima
 *  problem     RED     bermasalah (gagal kirim, exception, dibatalkan)
 *  return      ORANGE  dalam proses retur
 *  unknown     GRAY    status tidak diketahui / data belum tersedia
 */
class ShipmentNormalizationService
{
    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_AWAITING = 'awaiting';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_PROBLEM = 'problem';

    public const STATUS_RETURN = 'return';

    public const STATUS_UNKNOWN = 'unknown';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_IN_TRANSIT => 'Dalam perjalanan',
        self::STATUS_AWAITING => 'Menunggu pickup / diproses',
        self::STATUS_DELIVERED => 'Berhasil diterima',
        self::STATUS_PROBLEM => 'Bermasalah',
        self::STATUS_RETURN => 'Dalam proses retur',
        self::STATUS_UNKNOWN => 'Status tidak diketahui',
    ];

    /** @var array<string, string> */
    public const RETURN_STATUS_LABELS = [
        'return_requested' => 'Return requested',
        'return_approved' => 'Return approved',
        'return_pickup' => 'Return pickup',
        'return_in_transit' => 'Return in transit',
        'return_arrived' => 'Return arrived at seller',
        'return_completed' => 'Return completed',
        'return_failed' => 'Return failed / exception',
        'unknown' => 'Status retur tidak diketahui',
    ];

    /**
     * Status paket/logistik mentah -> status internal.
     *
     * @var array<string, string>
     */
    private const RAW_MAP = [
        // Shopee logistics_status (nilai mentah)
        'LOGISTICS_NOT_INITIALIZED' => self::STATUS_AWAITING,
        'LOGISTICS_PENDING_ARRANGE' => self::STATUS_AWAITING,
        'LOGISTICS_REQUEST_CREATED' => self::STATUS_AWAITING,
        'LOGISTICS_PICKUP_ARRANGE' => self::STATUS_AWAITING,
        'LOGISTICS_PICKUP_DONE' => self::STATUS_IN_TRANSIT,
        'LOGISTICS_COLLECTED' => self::STATUS_IN_TRANSIT,
        'LOGISTICS_IN_TRANSIT' => self::STATUS_IN_TRANSIT,
        'LOGISTICS_DELIVERY_DONE' => self::STATUS_DELIVERED,
        'LOGISTICS_DELIVERY_FAILED' => self::STATUS_PROBLEM,
        'LOGISTICS_PICKUP_FAILED' => self::STATUS_PROBLEM,
        'LOGISTICS_RETURN_INITIATED' => self::STATUS_RETURN,
        'LOGISTICS_RETURNING' => self::STATUS_RETURN,
        'LOGISTICS_RETURNED' => self::STATUS_RETURN,

        // TikTok package_status (fulfillment/202309)
        'TO_FULFILL' => self::STATUS_AWAITING,
        'PROCESSING' => self::STATUS_AWAITING,
        'FULFILLING' => self::STATUS_IN_TRANSIT,
        'IN_TRANSIT' => self::STATUS_IN_TRANSIT,
        'DELIVERED' => self::STATUS_DELIVERED,
        'COMPLETED' => self::STATUS_DELIVERED,
        'CANCELLED' => self::STATUS_PROBLEM,

        // Status pesanan (fallback bila status paket belum tersedia)
        'UNPAID' => self::STATUS_AWAITING,
        'READY_TO_SHIP' => self::STATUS_AWAITING,
        'PROCESSED' => self::STATUS_AWAITING,
        'ON_HOLD' => self::STATUS_AWAITING,
        'AWAITING_SHIPMENT' => self::STATUS_AWAITING,
        'AWAITING_COLLECTION' => self::STATUS_IN_TRANSIT,
        'SHIPPED' => self::STATUS_IN_TRANSIT,
        'TO_CONFIRM_RECEIVE' => self::STATUS_IN_TRANSIT,
        'PARTIALLY_SHIPPING' => self::STATUS_IN_TRANSIT,
        'TO_RETURN' => self::STATUS_RETURN,
        'RETRY_SHIP' => self::STATUS_PROBLEM,
        'IN_CANCEL' => self::STATUS_PROBLEM,
    ];

    public function colorFor(string $status): string
    {
        $colors = (array) config('logistics.marker_colors', []);

        return (string) ($colors[$status] ?? $colors[self::STATUS_UNKNOWN] ?? '#9ca3af');
    }

    public function labelFor(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? self::STATUS_LABELS[self::STATUS_UNKNOWN];
    }

    /**
     * @return array{status: string, color: string, label: string, raw: ?string}
     */
    public function normalize(?string $rawStatus, ?string $orderStatus = null): array
    {
        $raw = strtoupper(trim((string) $rawStatus));
        $order = strtoupper(trim((string) $orderStatus));

        $status = $this->resolve($raw, $order);

        return [
            'status' => $status,
            'color' => $this->colorFor($status),
            'label' => $this->labelFor($status),
            'raw' => $raw !== '' ? $raw : ($order !== '' ? $order : null),
        ];
    }

    private function resolve(string $raw, string $order): string
    {
        if ($raw !== '' && isset(self::RAW_MAP[$raw])) {
            return self::RAW_MAP[$raw];
        }

        if ($order !== '' && isset(self::RAW_MAP[$order])) {
            return self::RAW_MAP[$order];
        }

        $haystack = $raw.' '.$order;

        foreach ([
            self::STATUS_RETURN => ['RETURN'],
            self::STATUS_PROBLEM => ['FAIL', 'EXCEPTION', 'CANCEL', 'LOST', 'DAMAGE', 'REJECT'],
            self::STATUS_DELIVERED => ['DELIVER', 'COMPLETE', 'RECEIVED'],
            self::STATUS_IN_TRANSIT => ['TRANSIT', 'SHIP', 'COLLECT', 'FULFILL', 'PICKUP_DONE'],
            self::STATUS_AWAITING => ['PENDING', 'AWAIT', 'PROCESS', 'PICKUP', 'PACK'],
        ] as $status => $needles) {
            foreach ($needles as $needle) {
                if ($haystack !== '' && str_contains($haystack, $needle)) {
                    return $status;
                }
            }
        }

        return self::STATUS_UNKNOWN;
    }

    /**
     * Normalisasi status retur. Marketplace belum tentu memberi tahap detail,
     * jadi nilai yang tidak dikenal dipetakan apa adanya ke "unknown".
     *
     * @return array{status: string, label: string, raw: ?string}
     */
    public function normalizeReturn(?string $rawStatus, ?string $orderStatus = null): array
    {
        $raw = strtoupper(trim((string) $rawStatus));
        $order = strtoupper(trim((string) $orderStatus));
        $haystack = $raw.' '.$order;

        $status = 'unknown';
        $map = [
            'return_failed' => ['FAIL', 'REJECT', 'EXCEPTION', 'DISPUTE'],
            'return_completed' => ['COMPLETE', 'REFUNDED', 'SUCCESS'],
            'return_arrived' => ['ARRIVED', 'RECEIVED_BACK', 'AT_SELLER'],
            'return_in_transit' => ['IN_TRANSIT', 'SHIPPING', 'RETURNING'],
            'return_pickup' => ['PICKUP', 'COLLECT'],
            'return_approved' => ['APPROVE', 'ACCEPTED'],
            'return_requested' => ['TO_RETURN', 'REQUEST', 'RETURN'],
        ];

        foreach ($map as $candidate => $needles) {
            foreach ($needles as $needle) {
                if ($haystack !== '' && str_contains($haystack, $needle)) {
                    $status = $candidate;
                    break 2;
                }
            }
        }

        return [
            'status' => $status,
            'label' => self::RETURN_STATUS_LABELS[$status] ?? self::RETURN_STATUS_LABELS['unknown'],
            'raw' => $raw !== '' ? $raw : ($order !== '' ? $order : null),
        ];
    }
}
