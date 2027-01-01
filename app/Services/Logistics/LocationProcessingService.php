<?php

namespace App\Services\Logistics;

use App\Models\ShipmentLocation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menentukan koordinat lokasi checkpoint pengiriman.
 *
 * Marketplace (Shopee/TikTok) tidak menyediakan GPS. Sumber koordinat:
 * 1. Koordinat eksplisit di data mentah (jarang tersedia) -> source "api".
 * 2. Geocoding nama fasilitas/kota via Nominatim (OpenStreetMap) -> source "geocoded".
 * Bila tidak ditemukan, koordinat dibiarkan null (tidak pernah dibuat-buat).
 */
class LocationProcessingService
{
    private const GEOCODE_CACHE_KEY = 'logistics:geocode:';

    /**
     * Mengambil nama lokasi dari data mentah event atau deskripsi tracking.
     *
     * @param  array<string, mixed>|null  $raw
     */
    public function locationNameFrom(?array $raw, ?string $description): ?string
    {
        if (is_array($raw)) {
            foreach (['location', 'checkpoint_location', 'checkpoint', 'city', 'facility', 'location_name'] as $key) {
                $value = $raw[$key] ?? null;

                if (is_scalar($value) && trim((string) $value) !== '') {
                    return mb_substr(trim((string) $value), 0, 191);
                }
            }
        }

        $description = trim((string) $description);

        if ($description === '') {
            return null;
        }

        $patterns = [
            '/lokasi\s*:\s*([^|,;\n]+)/iu',
            '/location\s*:\s*([^|,;\n]+)/iu',
            '/\bat\s+(?:facility\s+)?([A-Za-z][A-Za-z0-9 .\'-]{2,80}?)(?:\s+hub|\s+center|\s+centre|$|[.,;])/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $description, $matches)) {
                $name = trim($matches[1]);

                if ($name !== '' && mb_strlen($name) >= 3) {
                    return mb_substr($name, 0, 191);
                }
            }
        }

        return null;
    }

    /**
     * Koordinat eksplisit dari raw event (bila marketplace menyediakannya).
     *
     * @param  array<string, mixed>|null  $raw
     * @return array{latitude: float, longitude: float, source: string}|null
     */
    public function coordinatesFromRaw(?array $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $lat = $raw['latitude'] ?? $raw['lat'] ?? ($raw['location']['latitude'] ?? null);
        $lng = $raw['longitude'] ?? $raw['lng'] ?? $raw['lon'] ?? ($raw['location']['longitude'] ?? null);

        if (is_numeric($lat) && is_numeric($lng)) {
            $lat = (float) $lat;
            $lng = (float) $lng;

            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ! ($lat === 0.0 && $lng === 0.0)) {
                $source = is_string($raw['coordinate_source'] ?? null) && $raw['coordinate_source'] !== ''
                    ? $raw['coordinate_source']
                    : 'api';

                return ['latitude' => $lat, 'longitude' => $lng, 'source' => $source];
            }
        }

        return null;
    }

    /**
     * Geocode satu nama lokasi/checkpoint. Hasil di-cache di shipment_locations
     * agar request Nominatim tidak berulang (menghormati batas 1 req/detik).
     *
     * @return array{latitude: float, longitude: float, display_name: ?string, source: string}|null
     */
    public function geocode(string $query): ?array
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        $normalized = mb_strtolower($query);
        $cacheKey = self::GEOCODE_CACHE_KEY.sha1($normalized);

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached === [] ? null : $cached;
        }

        $stored = ShipmentLocation::query()
            ->where('query', $normalized)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->first();

        if ($stored) {
            $result = [
                'latitude' => (float) $stored->latitude,
                'longitude' => (float) $stored->longitude,
                'display_name' => $stored->display_name,
                'source' => $stored->source,
            ];

            Cache::put($cacheKey, $result, now()->addDays(30));

            return $result;
        }

        if (! $this->enabled() || app()->environment('testing')) {
            return null;
        }

        $this->throttle();

        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('logistics.geocoding.user_agent', 'Tutax Commerce Logistics'),
                'Accept' => 'application/json',
            ])->timeout(max(2, (int) config('logistics.geocoding.timeout', 10)))
                ->get((string) config('logistics.geocoding.url'), [
                    'q' => $query,
                    'format' => 'json',
                    'limit' => 1,
                    'addressdetails' => 0,
                ]);

            $json = $response->successful() ? $response->json() : null;
            $first = is_array($json) && isset($json[0]) && is_array($json[0]) ? $json[0] : null;

            if ($first && is_numeric($first['lat'] ?? null) && is_numeric($first['lon'] ?? null)) {
                $result = [
                    'latitude' => round((float) $first['lat'], 7),
                    'longitude' => round((float) $first['lon'], 7),
                    'display_name' => is_string($first['display_name'] ?? null) ? mb_substr($first['display_name'], 0, 255) : null,
                    'source' => 'geocoded',
                ];

                Cache::put($cacheKey, $result, now()->addDays(30));

                return $result;
            }
        } catch (Throwable $e) {
            Log::debug('logistics.geocode_failed', ['error' => $e::class]);

            return null;
        }

        Cache::put($cacheKey, [], now()->addMinute());

        return null;
    }

    private function enabled(): bool
    {
        return (bool) config('logistics.geocoding.enabled', true);
    }

    private function throttle(): void
    {
        $intervalMs = max(0, (int) config('logistics.geocoding.min_interval_ms', 1200));
        $last = Cache::get('logistics:geocode:last_at');

        if (is_numeric($last)) {
            $waitMicro = (int) ($intervalMs * 1000) - (int) ((microtime(true) - (float) $last) * 1_000_000);

            if ($waitMicro > 0) {
                usleep(min($waitMicro, 2_000_000));
            }
        }

        Cache::put('logistics:geocode:last_at', microtime(true), now()->addMinutes(5));
    }

    /**
     * Simpan lokasi untuk shipment (bila koordinat tersedia).
     *
     * @param  array{latitude: float, longitude: float, source: string, display_name?: ?string}  $coords
     */
    public function storeLocation(int $shipmentId, ?int $eventId, string $name, array $coords): ShipmentLocation
    {
        return ShipmentLocation::query()->create([
            'shipment_id' => $shipmentId,
            'shipment_tracking_event_id' => $eventId,
            'name' => mb_substr($name, 0, 191),
            'query' => mb_strtolower(mb_substr($name, 0, 255)),
            'latitude' => $coords['latitude'],
            'longitude' => $coords['longitude'],
            'source' => $coords['source'] ?? 'geocoded',
            'display_name' => $coords['display_name'] ?? null,
        ]);
    }
}
