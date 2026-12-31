<?php

namespace App\Services\Logistics;

use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentTrackingEvent;
use App\Support\OrderStatus;

/**
 * Mengubah order + order_tracking_events (sumber existing) menjadi shipment,
 * shipment_tracking_events (idempotent) dan shipment_locations (koordinat
 * hasil geocoding checkpoint bila tersedia).
 */
class TrackingEventProcessor
{
    public function __construct(
        private readonly ShipmentNormalizationService $normalization,
        private readonly LocationProcessingService $locations,
    ) {}

    /**
     * @return array{shipment: Shipment, events_added: int, locations_added: int}|null
     */
    public function syncOrder(Order $order): ?array
    {
        $order->loadMissing(['shop.marketplace', 'trackingEvents']);

        $hasTracking = filled($order->tracking_number)
            || filled($order->logistics_status)
            || in_array($order->status, OrderStatus::SHIPPING_STATUSES, true);

        if (! $hasTracking) {
            return null;
        }

        $orderNorm = $this->normalization->normalize($order->logistics_status, $order->status);

        $shipment = Shipment::query()->firstOrNew(['order_id' => $order->id]);
        $shipment->fill([
            'user_id' => $order->user_id,
            'shop_id' => $order->shop_id,
            'marketplace_id' => $order->marketplace_id,
            'external_order_id' => $order->external_order_id,
            'tracking_number' => $order->tracking_number,
            'carrier' => $order->shipping_carrier,
            'status_raw' => $order->logistics_status ?: $order->status,
            'status_normalized' => $orderNorm['status'],
            'status_label' => $orderNorm['label'],
            'marker_color' => $orderNorm['color'],
            'ship_by_date' => $order->ship_by_date,
            'is_return' => $orderNorm['status'] === ShipmentNormalizationService::STATUS_RETURN,
            'metadata' => array_merge($shipment->metadata ?? [], [
                'order_status' => $order->status,
            ]),
        ]);
        $shipment->save();

        $eventsAdded = 0;
        $locationsAdded = 0;

        $events = $order->trackingEvents->sortBy(fn ($event) => $event->event_time?->getTimestamp() ?? 0);

        foreach ($events as $event) {
            $description = trim((string) $event->description) ?: null;
            $hash = sha1(implode('|', [
                strtoupper((string) $event->logistics_status),
                $event->event_time?->toDateTimeString() ?? '',
                (string) $description,
            ]));

            $shipmentEvent = ShipmentTrackingEvent::query()
                ->where('shipment_id', $shipment->id)
                ->where('event_hash', $hash)
                ->first();

            if (! $shipmentEvent) {
                $eventNorm = $this->normalization->normalize($event->logistics_status, null);
                $raw = is_array($event->raw) ? $event->raw : null;

                $shipmentEvent = ShipmentTrackingEvent::query()->create([
                    'shipment_id' => $shipment->id,
                    'order_id' => $order->id,
                    'shop_id' => $order->shop_id,
                    'status_raw' => $event->logistics_status,
                    'status_normalized' => $eventNorm['status'],
                    'description' => $description,
                    'location_name' => $this->locations->locationNameFrom($raw, $description),
                    'event_time' => $event->event_time,
                    'event_hash' => $hash,
                    'raw' => $event->raw,
                ]);
                $eventsAdded++;
            }

            if (! ShipmentLocation::query()->where('shipment_tracking_event_id', $shipmentEvent->id)->exists()) {
                $coords = $this->resolveCoordinates($shipmentEvent);

                if ($coords !== null) {
                    $name = $shipmentEvent->location_name ?: ('Checkpoint #'.$shipmentEvent->id);
                    $this->locations->storeLocation($shipment->id, $shipmentEvent->id, $name, $coords);
                    $locationsAdded++;
                }
            }
        }

        $this->refreshShipmentSummary($shipment, $order, $orderNorm);

        return [
            'shipment' => $shipment->refresh(),
            'events_added' => $eventsAdded,
            'locations_added' => $locationsAdded,
        ];
    }

    /**
     * @return array{latitude: float, longitude: float, source: string, display_name?: ?string}|null
     */
    private function resolveCoordinates(ShipmentTrackingEvent $event): ?array
    {
        $raw = is_array($event->raw) ? $event->raw : null;
        $fromRaw = $this->locations->coordinatesFromRaw($raw);

        if ($fromRaw !== null) {
            return $fromRaw;
        }

        $name = $event->location_name;

        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        return $this->locations->geocode($name);
    }

    /**
     * @param  array{status: string, color: string, label: string, raw: ?string}  $orderNorm
     */
    private function refreshShipmentSummary(Shipment $shipment, Order $order, array $orderNorm): void
    {
        $latestEvent = ShipmentTrackingEvent::query()
            ->where('shipment_id', $shipment->id)
            ->orderByDesc('event_time')
            ->orderByDesc('id')
            ->first();

        $latestLocation = ShipmentLocation::query()
            ->where('shipment_id', $shipment->id)
            ->orderByDesc('id')
            ->first();

        $status = $orderNorm['status'];
        $label = $orderNorm['label'];
        $color = $orderNorm['color'];

        if ($latestEvent && $latestEvent->status_normalized !== ShipmentNormalizationService::STATUS_UNKNOWN) {
            $eventNorm = $this->normalization->normalize($latestEvent->status_raw, null);
            $status = $eventNorm['status'];
            $label = $eventNorm['label'];
            $color = $eventNorm['color'];
        }

        $lastEventAt = $latestEvent?->event_time ?? $order->order_updated_at ?? $order->order_created_at;

        $shipment->forceFill([
            'status_normalized' => $status,
            'status_label' => $label,
            'marker_color' => $color,
            'last_event_at' => $lastEventAt,
            'last_location_id' => $latestLocation?->id ?? $shipment->last_location_id,
            'last_location_name' => $latestLocation?->name ?? $latestEvent?->location_name ?? $shipment->last_location_name,
            'delivered_at' => $status === ShipmentNormalizationService::STATUS_DELIVERED
                ? ($shipment->delivered_at ?? $lastEventAt ?? now())
                : null,
            'is_return' => $status === ShipmentNormalizationService::STATUS_RETURN,
        ])->save();
    }
}
