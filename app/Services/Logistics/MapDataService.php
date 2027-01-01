<?php

namespace App\Services\Logistics;

use App\Models\LogisticsAlert;
use App\Models\LogisticsReturn;
use App\Models\Shipment;
use Illuminate\Support\Carbon;

/**
 * Menyusun payload data untuk Logistics Command Center (map + panel).
 * Hanya mengirim ringkasan yang dibutuhkan map; detail riwayat diambil
 * terpisah ketika marker/paket dipilih (lazy loading).
 */
class MapDataService
{
    public function __construct(private readonly ShipmentNormalizationService $normalization) {}

    /**
     * @return array<string, int>
     */
    public function summary(int $userId): array
    {
        $base = Shipment::query()->ownedBy($userId);

        return [
            'total' => (clone $base)->count(),
            'in_transit' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_IN_TRANSIT)->count(),
            'awaiting' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_AWAITING)->count(),
            'delivered' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_DELIVERED)->count(),
            'problem' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_PROBLEM)->count(),
            'return' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_RETURN)->count(),
            'unknown' => (clone $base)->where('status_normalized', ShipmentNormalizationService::STATUS_UNKNOWN)->count(),
            'returns' => LogisticsReturn::query()->ownedBy($userId)->count(),
            'open_alerts' => LogisticsAlert::query()->ownedBy($userId)->open()->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function mapData(int $userId, array $filters = []): array
    {
        $query = $this->filteredShipmentsQuery($userId, $filters);

        $matched = (clone $query)->count();
        $limit = max(1, (int) config('logistics.max_markers', 2000));
        $shipments = $query->orderByDesc('last_event_at')->orderByDesc('id')->limit($limit)->get();

        $features = [];
        $unlocated = 0;

        foreach ($shipments as $shipment) {
            $location = $shipment->lastLocation;

            if (! $location || $location->latitude === null || $location->longitude === null) {
                $unlocated++;
                continue;
            }

            $topAlert = $shipment->alerts
                ->sortBy(fn ($alert) => array_search($alert->priority, ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'], true))
                ->first();

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $location->longitude, (float) $location->latitude],
                ],
                'properties' => [
                    'id' => $shipment->id,
                    'kind' => 'shipment',
                    'order_id' => $shipment->order_id,
                    'external_order_id' => $shipment->external_order_id,
                    'tracking_number' => $shipment->tracking_number,
                    'carrier' => $shipment->carrier,
                    'marketplace' => $shipment->shop?->marketplace?->code,
                    'marketplace_label' => $shipment->shop?->marketplace?->name,
                    'status' => $shipment->status_normalized,
                    'status_label' => $shipment->status_label,
                    'color' => $shipment->marker_color,
                    'raw_status' => $shipment->status_raw,
                    'location_name' => $location->name,
                    'location_source' => $location->source,
                    'last_event_at' => $shipment->last_event_at?->toIso8601String(),
                    'alert_priority' => $topAlert?->priority,
                    'is_return' => (bool) $shipment->is_return,
                    'product_name' => $shipment->order?->items->first()?->item_name,
                    'product_image_url' => $shipment->order?->items->first()?->image_url,
                ],
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'matched' => $matched,
                'mapped' => count($features),
                'unlocated' => $unlocated,
                'truncated' => $matched > $shipments->count(),
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * Paket dengan nomor resi yang belum punya koordinat di map.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function unlocatedList(int $userId, array $filters = [], int $limit = 20): array
    {
        $query = $this->filteredShipmentsQuery($userId, $filters)
            ->where(function ($q) {
                $q->whereDoesntHave('lastLocation')
                    ->orWhereHas('lastLocation', fn ($loc) => $loc->whereNull('latitude')->orWhereNull('longitude'));
            })
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '');

        return $query
            ->orderByDesc('last_event_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (Shipment $shipment) => [
                'id' => $shipment->id,
                'order_id' => $shipment->order_id,
                'external_order_id' => $shipment->external_order_id,
                'tracking_number' => $shipment->tracking_number,
                'carrier' => $shipment->carrier,
                'status' => $shipment->status_normalized,
                'status_label' => $shipment->status_label,
                'marketplace' => $shipment->shop?->marketplace?->code,
                'marketplace_label' => $shipment->shop?->marketplace?->name,
                'last_event_at' => $shipment->last_event_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredShipmentsQuery(int $userId, array $filters = []): \Illuminate\Database\Eloquent\Builder
    {
        $query = Shipment::query()
            ->ownedBy($userId)
            ->with([
                'lastLocation',
                'shop.marketplace:id,code,name',
                'order.items:id,order_id,item_name,sku,image_url',
                'alerts' => fn ($q) => $q->where('status', '!=', LogisticsAlert::STATUS_RESOLVED),
            ]);

        $status = isset($filters['status']) && is_string($filters['status']) ? trim($filters['status']) : '';

        if ($status !== '' && $status !== 'all') {
            $query->where('status_normalized', $status);
        }

        $marketplace = isset($filters['marketplace']) && is_string($filters['marketplace']) ? trim($filters['marketplace']) : '';

        if ($marketplace !== '' && $marketplace !== 'all') {
            $query->whereHas('shop.marketplace', fn ($q) => $q->where('code', $marketplace));
        }

        $carrier = isset($filters['carrier']) && is_string($filters['carrier']) ? trim($filters['carrier']) : '';

        if ($carrier !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $carrier).'%';
            $query->where('carrier', 'like', $term);
        }

        $q = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';

        if ($q !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $query->where(function ($sub) use ($term) {
                $sub->where('tracking_number', 'like', $term)
                    ->orWhere('external_order_id', 'like', $term);
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function shipmentDetail(int $userId, int $shipmentId): ?array
    {
        $shipment = Shipment::query()
            ->ownedBy($userId)
            ->with([
                'order.items',
                'shop.marketplace:id,code,name',
                'events',
                'locations',
                'lastLocation',
                'alerts' => fn ($q) => $q->orderByDesc('detected_at'),
            ])
            ->find($shipmentId);

        if (! $shipment) {
            return null;
        }

        $events = $shipment->events;
        $locationsByEvent = $shipment->locations->keyBy('shipment_tracking_event_id');

        $timeline = $events->map(function ($event) use ($locationsByEvent) {
            $norm = $this->normalization->normalize($event->status_raw, null);
            $location = $locationsByEvent->get($event->id);

            return [
                'id' => $event->id,
                'status_raw' => $event->status_raw,
                'status_normalized' => $event->status_normalized ?: $norm['status'],
                'status_label' => $norm['label'],
                'color' => $norm['color'],
                'description' => $event->description,
                'event_time' => $event->event_time?->toIso8601String(),
                'location_name' => $event->location_name,
                'latitude' => $location?->latitude,
                'longitude' => $location?->longitude,
                'location_source' => $location?->source,
                'source' => is_array($event->raw) ? ($event->raw['source'] ?? null) : null,
            ];
        })->values();

        $route = $timeline
            ->filter(fn ($item) => $item['latitude'] !== null && $item['longitude'] !== null)
            ->map(fn ($item) => [
                'lng' => (float) $item['longitude'],
                'lat' => (float) $item['latitude'],
                'name' => $item['location_name'],
                'status' => $item['status_normalized'],
                'status_label' => $item['status_label'],
                'color' => $item['color'],
                'event_time' => $item['event_time'],
                'source' => $item['location_source'],
            ])
            ->values();

        $order = $shipment->order;
        $recipient = is_array($order?->recipient) ? $order->recipient : [];
        $addressParts = array_filter([
            $recipient['address'] ?? $recipient['address_line'] ?? null,
            $recipient['city'] ?? null,
            $recipient['state'] ?? null,
            $recipient['zip'] ?? $recipient['zipcode'] ?? null,
        ], fn ($value) => is_string($value) && trim($value) !== '');

        $lastLocation = $shipment->lastLocation;
        $returnRecord = LogisticsReturn::query()->ownedBy($userId)->where('order_id', $shipment->order_id)->first();
        $orderMeta = is_array($order?->metadata) ? $order->metadata : [];
        $rajaMeta = is_array($orderMeta['rajaongkir'] ?? null) ? $orderMeta['rajaongkir'] : null;

        return [
            'shipment' => [
                'id' => $shipment->id,
                'order_id' => $shipment->order_id,
                'external_order_id' => $shipment->external_order_id,
                'tracking_number' => $shipment->tracking_number,
                'carrier' => $shipment->carrier,
                'marketplace' => $shipment->shop?->marketplace?->code,
                'marketplace_label' => $shipment->shop?->marketplace?->name,
                'status_raw' => $shipment->status_raw,
                'status' => $shipment->status_normalized,
                'status_label' => $shipment->status_label,
                'color' => $shipment->marker_color,
                'last_location' => $lastLocation ? [
                    'name' => $lastLocation->name,
                    'latitude' => $lastLocation->latitude,
                    'longitude' => $lastLocation->longitude,
                    'source' => $lastLocation->source,
                ] : null,
                'last_event_at' => $shipment->last_event_at?->toIso8601String(),
                'delivered_at' => $shipment->delivered_at?->toIso8601String(),
                'ship_by_date' => $shipment->ship_by_date?->toIso8601String(),
                'late' => $shipment->ship_by_date
                    && $shipment->ship_by_date->isPast()
                    && $shipment->status_normalized !== ShipmentNormalizationService::STATUS_DELIVERED,
                'is_return' => (bool) $shipment->is_return,
                'shipping_fee' => $order?->shipping_fee,
                'actual_shipping_fee' => $order?->actual_shipping_fee,
                'actual_shipping_fee_confirmed' => $order?->actual_shipping_fee_confirmed,
                'currency' => $order?->currency,
                'rajaongkir' => $rajaMeta,
                'order_link' => $order ? route('orders.show', $order->id) : null,
                'tracking_link' => $order ? route('tracking.show', $order->id) : null,
            ],
            'recipient' => [
                'name' => $recipient['name'] ?? $recipient['recipient_name'] ?? $order?->buyer_username,
                'address' => $addressParts !== [] ? implode(', ', $addressParts) : null,
            ],
            'timeline' => $timeline,
            'route' => $route,
            'alerts' => $shipment->alerts->map(fn ($alert) => [
                'id' => $alert->id,
                'type' => $alert->type,
                'priority' => $alert->priority,
                'priority_label' => LogisticsAlert::PRIORITY_LABELS[$alert->priority] ?? $alert->priority,
                'status' => $alert->status,
                'title' => $alert->title,
                'description' => $alert->description,
                'reason' => $alert->reason,
                'detected_at' => $alert->detected_at?->toIso8601String(),
            ])->values(),
            'return' => $returnRecord ? [
                'id' => $returnRecord->id,
                'return_id' => $returnRecord->return_id,
                'status_normalized' => $returnRecord->status_normalized,
                'status_label' => $returnRecord->status_label,
                'is_returned' => (bool) $returnRecord->is_returned,
                'is_physical' => $returnRecord->is_physical,
                'last_event_at' => $returnRecord->last_event_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function returnsList(int $userId, int $limit = 100): array
    {
        $returns = LogisticsReturn::query()
            ->ownedBy($userId)
            ->with(['order:id,external_order_id', 'shop.marketplace:id,code,name', 'events'])
            ->orderByDesc('last_event_at')
            ->limit($limit)
            ->get();

        return [
            'data' => $returns->map(function (LogisticsReturn $return) {
                $latestEvent = $return->events->last();

                return [
                    'id' => $return->id,
                    'return_id' => $return->return_id,
                    'order_id' => $return->order_id,
                    'external_order_id' => $return->external_order_id,
                    'tracking_number' => $return->tracking_number,
                    'carrier' => $return->carrier,
                    'marketplace' => $return->shop?->marketplace?->code,
                    'marketplace_label' => $return->shop?->marketplace?->name,
                    'status_raw' => $return->status_raw,
                    'status' => $return->status_normalized,
                    'status_label' => $return->status_label,
                    'is_physical' => $return->is_physical,
                    'is_returned' => (bool) $return->is_returned,
                    'source' => $return->source,
                    'last_location_name' => $return->last_location_name ?? $latestEvent?->location_name,
                    'latitude' => $latestEvent?->latitude,
                    'longitude' => $latestEvent?->longitude,
                    'last_event_at' => $return->last_event_at?->toIso8601String(),
                    'color' => '#f97316',
                    'events' => $return->events->map(fn ($event) => [
                        'id' => $event->id,
                        'status' => $event->status_normalized,
                        'description' => $event->description,
                        'location_name' => $event->location_name,
                        'event_time' => $event->event_time?->toIso8601String(),
                    ])->values(),
                ];
            })->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function alertsList(int $userId, int $limit = 100): array
    {
        $priorityOrder = ['CRITICAL' => 0, 'HIGH' => 1, 'MEDIUM' => 2, 'LOW' => 3];

        $alerts = LogisticsAlert::query()
            ->ownedBy($userId)
            ->open()
            ->with(['shipment.lastLocation', 'shipment.shop.marketplace:id,code,name', 'logisticsReturn'])
            ->latest('detected_at')
            ->limit($limit)
            ->get()
            ->sortBy(fn ($alert) => [$priorityOrder[$alert->priority] ?? 9, -1 * ($alert->detected_at?->getTimestamp() ?? 0)]);

        return [
            'data' => $alerts->values()->map(function (LogisticsAlert $alert) {
                $location = $alert->shipment?->lastLocation;

                return [
                    'id' => $alert->id,
                    'kind' => $alert->logistics_return_id ? 'return' : 'shipment',
                    'shipment_id' => $alert->shipment_id,
                    'logistics_return_id' => $alert->logistics_return_id,
                    'order_id' => $alert->order_id,
                    'tracking_number' => $alert->tracking_number,
                    'type' => $alert->type,
                    'priority' => $alert->priority,
                    'priority_label' => LogisticsAlert::PRIORITY_LABELS[$alert->priority] ?? $alert->priority,
                    'status' => $alert->status,
                    'title' => $alert->title,
                    'description' => $alert->description,
                    'reason' => $alert->reason,
                    'detected_at' => $alert->detected_at?->toIso8601String(),
                    'latitude' => $location?->latitude,
                    'longitude' => $location?->longitude,
                ];
            })->values(),
        ];
    }

    public function lastSyncAt(int $userId): ?Carbon
    {
        $log = \App\Models\MarketplaceTrackingSyncLog::query()
            ->where('user_id', $userId)
            ->whereNotNull('finished_at')
            ->latest('finished_at')
            ->first();

        return $log?->finished_at;
    }
}
