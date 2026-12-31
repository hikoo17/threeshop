<?php

namespace App\Services\Logistics;

use App\Models\LogisticsAlert;
use App\Models\LogisticsReturn;
use App\Models\Shipment;
use Illuminate\Support\Carbon;

/**
 * Red Alert System — mendeteksi pengiriman/retur bermasalah berdasarkan
 * aturan yang dapat dikonfigurasi (config/logistics.php). Setiap alert
 * menyimpan alasan (reason) yang berasal dari data aktual.
 */
class AlertDetectionService
{
    public function __construct(private readonly ShipmentNormalizationService $normalization) {}

    /**
     * @return int jumlah alert baru yang dibuat
     */
    public function evaluateUser(int $userId): int
    {
        $created = 0;
        $created += $this->evaluateShipments($userId);
        $created += $this->evaluateReturns($userId);

        return $created;
    }

    private function evaluateShipments(int $userId): int
    {
        $created = 0;
        $staleHours = max(1, (int) config('logistics.alerts.stale_in_transit_hours', 48));
        $staleThreshold = now()->subHours($staleHours);

        $shipments = Shipment::query()
            ->ownedBy($userId)
            ->where('status_normalized', '!=', ShipmentNormalizationService::STATUS_DELIVERED)
            ->get();

        foreach ($shipments as $shipment) {
            $status = $shipment->status_normalized;
            $violations = [];

            if ($status === ShipmentNormalizationService::STATUS_PROBLEM) {
                $isDeliveryFailure = str_contains((string) $shipment->status_raw, 'FAIL');

                $violations[] = [
                    'type' => $isDeliveryFailure ? 'delivery_failed' : 'shipment_exception',
                    'priority' => LogisticsAlert::PRIORITY_CRITICAL,
                    'title' => $isDeliveryFailure ? 'Percobaan pengiriman gagal' : 'Paket bermasalah / exception',
                    'description' => 'Status pengiriman marketplace: '.($shipment->status_raw ?: 'tidak diketahui').'. Perlu tindak lanjut penjual/kurir.',
                    'reason' => 'Status mentah "'.($shipment->status_raw ?: '-').'" dinormalisasi menjadi "problem".',
                ];
            }

            if ($status === ShipmentNormalizationService::STATUS_RETURN) {
                $violations[] = [
                    'type' => 'in_return',
                    'priority' => LogisticsAlert::PRIORITY_LOW,
                    'title' => 'Paket dalam proses pengembalian',
                    'description' => 'Paket sedang dalam proses retur. Pantau apakah barang kembali ke penjual.',
                    'reason' => 'Status pengiriman: '.($shipment->status_raw ?: 'return').'.',
                ];
            }

            if ($shipment->last_event_at && $shipment->last_event_at->lt($staleThreshold)
                && in_array($status, [ShipmentNormalizationService::STATUS_IN_TRANSIT, ShipmentNormalizationService::STATUS_AWAITING], true)) {
                $hours = (int) $shipment->last_event_at->diffInHours(now());
                $violations[] = [
                    'type' => 'stale_'.$status,
                    'priority' => LogisticsAlert::PRIORITY_MEDIUM,
                    'title' => 'Tidak ada pembaruan status sejak '.$hours.' jam',
                    'description' => 'Tidak ada pembaruan tracking selama '.$hours.' jam (batas '.$staleHours.' jam).',
                    'reason' => 'Terakhir update '.$shipment->last_event_at->toDateTimeString().', status "'.$status.'".',
                ];
            }

            if ($shipment->ship_by_date && $shipment->ship_by_date->isPast() && $status !== ShipmentNormalizationService::STATUS_DELIVERED) {
                $violations[] = [
                    'type' => 'overdue_delivery',
                    'priority' => LogisticsAlert::PRIORITY_HIGH,
                    'title' => 'Melewati batas kirim',
                    'description' => 'Batas kirim dari marketplace adalah '.$shipment->ship_by_date->toDateTimeString().' dan paket belum diterima.',
                    'reason' => 'ship_by_date sudah lewat dan status belum "delivered".',
                ];
            }

            foreach ($violations as $violation) {
                $created += (int) $this->upsert($userId, ['shipment_id' => $shipment->id, 'type' => $violation['type']], [
                    'order_id' => $shipment->order_id,
                    'tracking_number' => $shipment->tracking_number,
                    'rule' => $violation['type'],
                    'priority' => $violation['priority'],
                    'title' => $violation['title'],
                    'description' => $violation['description'],
                    'reason' => $violation['reason'],
                    'metadata' => [
                        'status_raw' => $shipment->status_raw,
                        'status_normalized' => $status,
                        'last_event_at' => $shipment->last_event_at?->toDateTimeString(),
                    ],
                ]);
            }
        }

        return $created;
    }

    private function evaluateReturns(int $userId): int
    {
        $created = 0;
        $staleHours = max(1, (int) config('logistics.alerts.stale_return_hours', 72));
        $staleThreshold = now()->subHours($staleHours);

        $returns = LogisticsReturn::query()->ownedBy($userId)->get();

        foreach ($returns as $return) {
            if ($return->status_normalized === 'return_failed') {
                $created += (int) $this->upsert($userId, ['logistics_return_id' => $return->id, 'type' => 'return_failed'], [
                    'order_id' => $return->order_id,
                    'tracking_number' => $return->tracking_number,
                    'rule' => 'return_failed',
                    'priority' => LogisticsAlert::PRIORITY_CRITICAL,
                    'title' => 'Retur gagal dikirim kembali ke penjual',
                    'description' => 'Proses retur untuk pesanan '.$return->external_order_id.' berstatus gagal / exception.',
                    'reason' => 'Status retur: '.($return->status_raw ?: $return->status_normalized).'.',
                ]);
            }

            if (! $return->is_returned && $return->last_event_at && $return->last_event_at->lt($staleThreshold)) {
                $hours = (int) $return->last_event_at->diffInHours(now());
                $created += (int) $this->upsert($userId, ['logistics_return_id' => $return->id, 'type' => 'return_stale'], [
                    'order_id' => $return->order_id,
                    'tracking_number' => $return->tracking_number,
                    'rule' => 'return_stale',
                    'priority' => LogisticsAlert::PRIORITY_MEDIUM,
                    'title' => 'Retur tidak mengalami pembaruan',
                    'description' => 'Tidak ada pembaruan retur selama '.$hours.' jam (batas '.$staleHours.' jam).',
                    'reason' => 'Terakhir update '.$return->last_event_at->toDateTimeString().'.',
                ]);
            }
        }

        return $created;
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $values
     */
    private function upsert(int $userId, array $key, array $values): bool
    {
        $alert = LogisticsAlert::query()->firstOrNew(array_merge(['user_id' => $userId], $key));
        $created = ! $alert->exists;

        if ($created) {
            $alert->status = LogisticsAlert::STATUS_OPEN;
            $alert->detected_at = Carbon::now();
        }

        $alert->fill($values);
        $alert->save();

        return $created;
    }
}
