<?php

namespace App\Services\Logistics;

use App\Models\Order;
use App\Models\OrderTrackingEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pelacakan resi via RajaOngkir (Komerce) untuk melengkapi data marketplace.
 *
 * Hemat kuota:
 * - hanya dipanggil on-demand (tombol di Pelacakan / map logistik),
 * - respons sukses di-cache (lebih lama bila paket sudah delivered),
 * - kegagalan di-cache sebentar agar tidak memanggil berulang,
 * - dibatasi kuota harian dan interval minimum antar panggilan.
 */
class RajaOngkirTrackingService
{
    private const CACHE_PREFIX = 'rajaongkir:track:';

    private const BUDGET_KEY_PREFIX = 'rajaongkir:calls:';

    private const LAST_CALL_KEY = 'rajaongkir:last_call_at';

    /**
     * Alias nama kurir marketplace -> kode kurir RajaOngkir.
     *
     * @var array<string, string>
     */
    private const COURIER_ALIASES = [
        'shopee express' => 'spx',
        'spx standard' => 'spx',
        'spx instant' => 'spx',
        'spx same day' => 'spx',
        'spx' => 'spx',
        'j&t express' => 'jnt',
        'j&t' => 'jnt',
        'jnt' => 'jnt',
        'sicepat express' => 'sicepat',
        'sicepat' => 'sicepat',
        'anteraja' => 'anteraja',
        'pos indonesia' => 'pos',
        'pos' => 'pos',
        'tiki indonesia' => 'tiki',
        'tiki' => 'tiki',
        'ninja xpress' => 'ninja',
        'ninjaxpress' => 'ninja',
        'ninja' => 'ninja',
        'id express' => 'ide',
        'idexpress' => 'ide',
        'ide' => 'ide',
        'jne' => 'jne',
        'lion parcel' => 'lion',
        'lion' => 'lion',
        'wahana express' => 'wahana',
        'wahana' => 'wahana',
        'sap express' => 'sap',
        'sap' => 'sap',
        'rpx' => 'rpx',
        'pandu' => 'pandu',
        'dse' => 'dse',
        'first logistics' => 'first',
        'first' => 'first',
    ];

    public function __construct(
        private readonly TrackingEventProcessor $processor,
        private readonly ShipmentNormalizationService $normalization,
    ) {}

    public function configured(): bool
    {
        return (bool) config('logistics.rajaongkir.enabled', true)
            && trim((string) config('logistics.rajaongkir.key', '')) !== '';
    }

    public function courierCode(?string $carrier): ?string
    {
        $needle = strtolower(trim((string) $carrier));

        if ($needle === '') {
            return null;
        }

        if (isset(self::COURIER_ALIASES[$needle])) {
            return self::COURIER_ALIASES[$needle];
        }

        foreach (self::COURIER_ALIASES as $alias => $code) {
            if (str_contains($needle, $alias)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Lacak pesanan lewat RajaOngkir lalu simpan manifest sebagai tracking event.
     *
     * @return array{ok: bool, message: string, events_added?: int, total_events?: int, cached?: bool, delivered?: bool}
     */
    public function trackOrder(Order $order): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'message' => 'Integrasi RajaOngkir belum dikonfigurasi (RAJAONGKIR_API_KEY belum diisi).'];
        }

        $awb = trim((string) $order->tracking_number);

        if ($awb === '') {
            return ['ok' => false, 'message' => 'Pesanan ini belum memiliki nomor resi untuk dilacak.'];
        }

        $courier = $this->courierCode($order->shipping_carrier);

        if ($courier === null) {
            return ['ok' => false, 'message' => 'Kurir "'.($order->shipping_carrier ?: '—').'" belum didukung pelacakan RajaOngkir.'];
        }

        $fetched = $this->fetchTracking($awb, $courier, $this->lastPhoneDigits($order));

        if (! $fetched['ok']) {
            return ['ok' => false, 'message' => $fetched['message'], 'cached' => $fetched['cached'] ?? false];
        }

        $data = is_array($fetched['data'] ?? null) ? $fetched['data'] : [];
        $events = $this->parseManifest($data, $courier, $awb);
        $added = $this->persistEvents($order, $events);
        $this->updateOrder($order, $data, $courier, $events, $fetched);

        $fresh = $order->fresh(['shop.marketplace', 'trackingEvents']);

        if ($fresh) {
            $this->processor->syncOrder($fresh);
        }

        $message = $added > 0
            ? $added.' riwayat pengiriman ditambahkan dari RajaOngkir.'
            : (($fetched['cached'] ?? false)
                ? 'Data RajaOngkir masih baru (dari cache) — tidak ada panggilan API baru.'
                : 'Tidak ada riwayat baru dari RajaOngkir.');

        return [
            'ok' => true,
            'message' => $message,
            'events_added' => $added,
            'total_events' => count($events),
            'cached' => (bool) ($fetched['cached'] ?? false),
            'delivered' => (bool) ($data['delivered'] ?? false),
        ];
    }

    /**
     * @return array{ok: bool, data?: array<string, mixed>, cached: bool, fetched_at?: string, reason?: string, message?: string}
     */
    private function fetchTracking(string $awb, string $courier, ?string $lastPhone): array
    {
        $cacheKey = self::CACHE_PREFIX.sha1($courier.'|'.$awb.'|'.($lastPhone ?? ''));

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached + ['cached' => true];
        }

        if (! $this->consumeBudget()) {
            return [
                'ok' => false,
                'cached' => false,
                'reason' => 'budget',
                'message' => 'Batas panggilan RajaOngkir hari ini tercapai. Coba lagi besok atau naikkan RAJAONGKIR_DAILY_LIMIT.',
            ];
        }

        $this->throttle();

        $url = rtrim((string) config('logistics.rajaongkir.base_url', 'https://rajaongkir.komerce.id/api/v1'), '/').'/track/waybill';

        try {
            $response = Http::withHeaders([
                'key' => (string) config('logistics.rajaongkir.key', ''),
                'Accept' => 'application/json',
            ])->asForm()
                ->timeout(max(3, (int) config('logistics.rajaongkir.timeout', 15)))
                ->post($url.'?'.http_build_query(['awb' => $awb, 'courier' => $courier]), $lastPhone !== null ? ['last_phone_number' => $lastPhone] : []);

            $json = $response->json();
            $meta = is_array($json['meta'] ?? null) ? $json['meta'] : [];
            $data = is_array($json['data'] ?? null) ? $json['data'] : null;

            if (! $response->successful() || $data === null) {
                $code = (int) ($meta['code'] ?? $response->status());
                $message = match (true) {
                    $code === 401 || $code === 403 => 'API key RajaOngkir tidak valid atau tidak diizinkan.',
                    $code === 404 => 'Resi belum ditemukan di kurir (atau AWB belum terdaftar).',
                    $code === 429 => 'Kuota atau limit RajaOngkir sedang penuh. Coba lagi beberapa saat lagi.',
                    default => is_string($meta['message'] ?? null) && trim($meta['message']) !== ''
                        ? 'RajaOngkir: '.$meta['message']
                        : 'Gagal mengambil data pelacakan dari RajaOngkir.',
                };

                $result = [
                    'ok' => false,
                    'cached' => false,
                    'reason' => 'api_error',
                    'message' => $message,
                ];

                Cache::put($cacheKey, $result, now()->addSeconds(max(30, (int) config('logistics.rajaongkir.error_cache_ttl', 300))));

                return $result;
            }

            $delivered = (bool) ($data['delivered'] ?? false);
            $ttl = $delivered
                ? (int) config('logistics.rajaongkir.delivered_cache_ttl', 21600)
                : (int) config('logistics.rajaongkir.cache_ttl', 1800);

            $result = [
                'ok' => true,
                'cached' => false,
                'data' => $data,
                'fetched_at' => now()->toIso8601String(),
            ];

            Cache::put($cacheKey, $result, now()->addSeconds(max(60, $ttl)));

            return $result;
        } catch (Throwable $e) {
            Log::debug('logistics.rajaongkir_failed', ['error' => $e::class]);

            $result = [
                'ok' => false,
                'cached' => false,
                'reason' => 'network',
                'message' => 'Gagal menghubungi RajaOngkir. Periksa koneksi lalu coba lagi.',
            ];

            Cache::put($cacheKey, $result, now()->addSeconds(60));

            return $result;
        }
    }

    private function consumeBudget(): bool
    {
        $limit = max(1, (int) config('logistics.rajaongkir.daily_limit', 150));
        $key = self::BUDGET_KEY_PREFIX.now()->format('Y-m-d');
        $count = (int) Cache::get($key, 0);

        if ($count >= $limit) {
            return false;
        }

        Cache::put($key, $count + 1, now()->endOfDay()->addMinutes(5));

        return true;
    }

    private function throttle(): void
    {
        $intervalMs = max(0, (int) config('logistics.rajaongkir.min_interval_ms', 1000));
        $last = Cache::get(self::LAST_CALL_KEY);

        if (is_numeric($last)) {
            $waitMicro = (int) ($intervalMs * 1000) - (int) ((microtime(true) - (float) $last) * 1_000_000);

            if ($waitMicro > 0) {
                usleep(min($waitMicro, 2_000_000));
            }
        }

        Cache::put(self::LAST_CALL_KEY, microtime(true), now()->addMinutes(5));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{logistics_status: string, description: string, event_time: ?Carbon, raw: array<string, mixed>}>
     */
    private function parseManifest(array $data, string $courier, string $awb): array
    {
        $manifest = is_array($data['manifest'] ?? null) ? $data['manifest'] : [];
        $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
        $delivery = is_array($data['delivery_status'] ?? null) ? $data['delivery_status'] : [];
        $delivered = (bool) ($data['delivered'] ?? false);
        $deliveryStatus = is_scalar($delivery['status'] ?? null) ? (string) $delivery['status'] : null;

        $events = [];

        foreach ($manifest as $row) {
            if (! is_array($row)) {
                continue;
            }

            $code = trim((string) ($row['manifest_code'] ?? ''));
            $description = trim((string) ($row['manifest_description'] ?? ''));
            $city = trim((string) ($row['city_name'] ?? ''));

            if ($code === '' && $description === '') {
                continue;
            }

            $status = $this->mapManifestStatus($code, $description, $delivered, $deliveryStatus);

            $raw = array_filter([
                'source' => 'rajaongkir',
                'courier_code' => $courier,
                'waybill' => $awb,
                'manifest_code' => $code !== '' ? $code : null,
                'manifest_description' => $description !== '' ? $description : null,
                'city_name' => $city !== '' ? $city : null,
                'city' => $city !== '' ? $city : null,
                'location' => $city !== '' ? $city : null,
                'summary_status' => is_scalar($summary['status'] ?? null) ? (string) $summary['status'] : null,
                'delivered' => $delivered,
            ], fn ($value) => $value !== null && $value !== '');

            $events[] = [
                'logistics_status' => $status,
                'description' => $description !== '' ? $description : $code,
                'event_time' => $this->parseDateTime((string) ($row['manifest_date'] ?? ''), (string) ($row['manifest_time'] ?? '')),
                'raw' => $raw,
            ];
        }

        if ($events === []) {
            $fallback = trim((string) ($summary['status'] ?? ($deliveryStatus ?? '')));

            if ($fallback !== '') {
                $events[] = [
                    'logistics_status' => $this->mapManifestStatus($fallback, $fallback, $delivered, $deliveryStatus),
                    'description' => $fallback,
                    'event_time' => null,
                    'raw' => array_filter([
                        'source' => 'rajaongkir',
                        'courier_code' => $courier,
                        'waybill' => $awb,
                        'summary_status' => $fallback,
                        'delivered' => $delivered,
                    ], fn ($value) => $value !== null && $value !== ''),
                ];
            }
        }

        return $events;
    }

    private function mapManifestStatus(string $code, string $description, bool $delivered, ?string $deliveryStatus): string
    {
        $haystack = strtoupper(trim($code.' '.$description.' '.(string) $deliveryStatus));

        if ($haystack === '') {
            return $delivered ? 'LOGISTICS_DELIVERY_DONE' : 'LOGISTICS_IN_TRANSIT';
        }

        if (str_contains($haystack, 'RETURN') || str_contains($haystack, 'KEMBALI') || str_contains($haystack, 'RETUR')) {
            return 'LOGISTICS_RETURNING';
        }

        if (str_contains($haystack, 'FAIL') || str_contains($haystack, 'GAGAL') || str_contains($haystack, 'EXCEPTION')
            || str_contains($haystack, 'CANCEL') || str_contains($haystack, 'BATAL') || str_contains($haystack, 'REJECT') || str_contains($haystack, 'TOLAK')) {
            return 'LOGISTICS_DELIVERY_FAILED';
        }

        if ($delivered || str_contains($haystack, 'DELIVERED') || str_contains($haystack, 'TERKIRIM') || str_contains($haystack, 'DITERIMA')
            || str_contains($haystack, 'RECEIVED BY') || str_contains($haystack, 'SIGNED') || str_contains($haystack, 'POD ')) {
            return 'LOGISTICS_DELIVERY_DONE';
        }

        if (str_contains($haystack, 'PICKUP') || str_contains($haystack, 'JEMPUT') || str_contains($haystack, 'DIAMBIL') || str_contains($haystack, 'COLLECT')) {
            if (str_contains($haystack, 'ARRANGE') || str_contains($haystack, 'REQUEST') || str_contains($haystack, 'JADWAL')) {
                return 'LOGISTICS_PICKUP_ARRANGE';
            }

            return 'LOGISTICS_PICKUP_DONE';
        }

        if (str_contains($haystack, 'PROCESS') || str_contains($haystack, 'DIPROSES') || str_contains($haystack, 'PACK')
            || str_contains($haystack, 'KEMAS') || str_contains($haystack, 'PENDING') || str_contains($haystack, 'MENUNGGU')
            || str_contains($haystack, 'ARRANGE') || str_contains($haystack, 'MANIFEST')) {
            return 'LOGISTICS_PENDING_ARRANGE';
        }

        return 'LOGISTICS_IN_TRANSIT';
    }

    private function parseDateTime(string $date, string $time): ?Carbon
    {
        $date = trim($date);
        $time = trim($time);

        if ($date === '') {
            return null;
        }

        $combined = trim($date.' '.$time);

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y/m/d H:i:s', 'Y/m/d H:i'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $combined);

                if ($parsed !== false) {
                    return $parsed;
                }
            } catch (Throwable) {
            }
        }

        try {
            return Carbon::parse($combined);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<array{logistics_status: string, description: string, event_time: ?Carbon, raw: array<string, mixed>}>  $events
     */
    private function persistEvents(Order $order, array $events): int
    {
        if ($events === []) {
            return 0;
        }

        $existing = OrderTrackingEvent::query()
            ->where('order_id', $order->id)
            ->get(['logistics_status', 'event_time', 'description']);

        $seen = [];

        foreach ($existing as $event) {
            $seen[$this->eventHash($event->logistics_status, $event->event_time?->toDateTimeString(), $event->description)] = true;
        }

        $added = 0;

        foreach ($events as $event) {
            $hash = $this->eventHash($event['logistics_status'], $event['event_time']?->toDateTimeString(), $event['description']);

            if (isset($seen[$hash])) {
                continue;
            }

            OrderTrackingEvent::query()->create([
                'order_id' => $order->id,
                'shop_id' => $order->shop_id,
                'logistics_status' => $event['logistics_status'],
                'description' => $event['description'],
                'event_time' => $event['event_time'],
                'raw' => $event['raw'],
            ]);

            $seen[$hash] = true;
            $added++;
        }

        return $added;
    }

    private function eventHash(?string $status, ?string $eventTime, ?string $description): string
    {
        return sha1(implode('|', [
            strtoupper((string) $status),
            (string) $eventTime,
            trim((string) $description),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{logistics_status: string, description: string, event_time: ?Carbon, raw: array<string, mixed>}>  $events
     * @param  array<string, mixed>  $fetched
     */
    private function updateOrder(Order $order, array $data, string $courier, array $events, array $fetched): void
    {
        $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
        $delivery = is_array($data['delivery_status'] ?? null) ? $data['delivery_status'] : [];
        $meta = is_array($order->metadata) ? $order->metadata : [];

        $meta['rajaongkir'] = array_filter([
            'fetched_at' => $fetched['fetched_at'] ?? now()->toIso8601String(),
            'courier_code' => $courier,
            'courier_name' => $this->stringOrNull($summary['courier_name'] ?? null),
            'service' => $this->stringOrNull($summary['service_code'] ?? null),
            'origin' => $this->stringOrNull($summary['origin'] ?? null),
            'destination' => $this->stringOrNull($summary['destination'] ?? null),
            'status' => $this->stringOrNull($summary['status'] ?? ($delivery['status'] ?? null)),
            'delivered' => (bool) ($data['delivered'] ?? false),
        ], fn ($value) => $value !== null);

        $values = ['metadata' => $meta];

        $latest = $this->latestEventStatus($events);

        if ($latest !== null && $this->normalization->normalize($order->logistics_status)['status'] === ShipmentNormalizationService::STATUS_UNKNOWN) {
            $values['logistics_status'] = $latest;
        }

        $courierName = $this->stringOrNull($summary['courier_name'] ?? null);

        if (trim((string) $order->shipping_carrier) === '' && $courierName !== null) {
            $values['shipping_carrier'] = $courierName;
        }

        $order->forceFill($values)->save();
    }

    /**
     * @param  list<array{logistics_status: string, description: string, event_time: ?Carbon, raw: array<string, mixed>}>  $events
     */
    private function latestEventStatus(array $events): ?string
    {
        $latest = null;
        $latestTime = null;

        foreach ($events as $event) {
            $time = $event['event_time'];
            $status = $event['logistics_status'];

            if ($latest === null || ($time !== null && ($latestTime === null || $time->greaterThan($latestTime)))) {
                $latest = $status;
                $latestTime = $time;
            }
        }

        return $latest;
    }

    private function lastPhoneDigits(Order $order): ?string
    {
        $recipient = is_array($order->recipient) ? $order->recipient : [];
        $phone = $recipient['phone'] ?? $recipient['recipient_phone'] ?? null;

        if (! is_scalar($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        return strlen($digits) >= 5 ? substr($digits, -5) : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}
