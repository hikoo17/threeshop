<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Marker colors (status normalisasi -> warna)
    |--------------------------------------------------------------------------
    */
    'marker_colors' => [
        'in_transit' => '#3b82f6',
        'awaiting' => '#facc15',
        'delivered' => '#22c55e',
        'problem' => '#ef4444',
        'return' => '#f97316',
        'unknown' => '#9ca3af',
    ],

    /*
    |--------------------------------------------------------------------------
    | Red Alert System — aturan yang dapat dikonfigurasi
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'stale_in_transit_hours' => (int) env('LOGISTICS_STALE_IN_TRANSIT_HOURS', 48),
        'stale_return_hours' => (int) env('LOGISTICS_STALE_RETURN_HOURS', 72),
        'overdue_after_days' => (int) env('LOGISTICS_OVERDUE_AFTER_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Geocoding checkpoint (fallback lokasi karena marketplace tidak memberi GPS)
    |--------------------------------------------------------------------------
    */
    'geocoding' => [
        'enabled' => filter_var(env('LOGISTICS_GEOCODING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'url' => env('LOGISTICS_GEOCODING_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('LOGISTICS_GEOCODING_USER_AGENT', env('APP_NAME', 'Tutax Commerce').' Logistics'),
        'timeout' => (int) env('LOGISTICS_GEOCODING_TIMEOUT', 10),
        'min_interval_ms' => (int) env('LOGISTICS_GEOCODING_MIN_INTERVAL_MS', 1200),
    ],

    /*
    |--------------------------------------------------------------------------
    | RajaOngkir — pelacakan resi on-demand (hemat kuota: cache + batas harian)
    |--------------------------------------------------------------------------
    */
    'rajaongkir' => [
        'enabled' => filter_var(env('RAJAONGKIR_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'key' => (string) env('RAJAONGKIR_API_KEY', ''),
        'base_url' => rtrim((string) env('RAJAONGKIR_BASE_URL', 'https://rajaongkir.komerce.id/api/v1'), '/'),
        'timeout' => (int) env('RAJAONGKIR_TIMEOUT', 15),
        'cache_ttl' => (int) env('RAJAONGKIR_CACHE_TTL', 1800),
        'delivered_cache_ttl' => (int) env('RAJAONGKIR_DELIVERED_CACHE_TTL', 21600),
        'error_cache_ttl' => (int) env('RAJAONGKIR_ERROR_CACHE_TTL', 300),
        'daily_limit' => (int) env('RAJAONGKIR_DAILY_LIMIT', 150),
        'min_interval_ms' => (int) env('RAJAONGKIR_MIN_INTERVAL_MS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | MapLibre map configuration
    |--------------------------------------------------------------------------
    */
    'map' => [
        'tile_mode' => env('MAP_TILE_MODE', 'osm'),
        'maptiler_key' => env('MAPTILER_KEY', ''),
        'osm_tile_url' => env('MAP_OSM_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'center_lng' => (float) env('MAP_CENTER_LNG', 106.8456),
        'center_lat' => (float) env('MAP_CENTER_LAT', -6.2088),
        'zoom' => (int) env('MAP_DEFAULT_ZOOM', 4),
    ],

    'max_markers' => (int) env('LOGISTICS_MAX_MARKERS', 2000),
];
