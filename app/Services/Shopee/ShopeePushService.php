<?php

namespace App\Services\Shopee;

use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\ShopeeService;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Push Mechanism (webhook) Shopee Open Platform.
 *
 * Shopee mengirim POST ke callback URL dan menandatangani setiap request:
 * HMAC-SHA256(url callback + "|" + raw body, partner key) pada header
 * Authorization. Endpoint harus membalas 2xx dengan body kosong.
 */
class ShopeePushService
{
    public const PATH_SET_APP_PUSH_CONFIG = '/api/v2/push/set_app_push_config';

    /** @var array<int, string> */
    public const EVENTS = [
        1 => 'shop_auth',
        2 => 'shop_deauth',
        3 => 'order_status',
        4 => 'tracking_no',
        5 => 'shopee_updates',
        6 => 'banned_item',
        7 => 'item_promotion',
        8 => 'reserved_stock',
        9 => 'promotion_update',
        10 => 'webchat',
        11 => 'video_upload',
        12 => 'auth_expiry',
        13 => 'brand_register',
    ];

    /** Event yang relevan untuk sinkronisasi data toko. */
    public const SUBSCRIBED_EVENTS = [1, 2, 3, 4, 8, 9];

    public function callbackUrl(): string
    {
        $configured = trim((string) config('services.shopee.push_callback_url', ''));

        return $configured !== '' ? $configured : route('integrations.shopee.push');
    }

    public function eventCode(mixed $code): ?int
    {
        if (! is_numeric($code)) {
            return null;
        }

        $code = (int) $code;

        return isset(self::EVENTS[$code]) ? $code : null;
    }

    public function eventLabel(int $code): string
    {
        return self::EVENTS[$code] ?? 'unknown_'.$code;
    }

    public function verify(string $rawBody, ?string $signature, string $requestUrl): bool
    {
        $partnerKey = trim((string) config('services.shopee.partner_key', ''));

        if ($partnerKey === '' || $signature === null || trim($signature) === '') {
            return false;
        }

        $signature = trim($signature);

        foreach (['sha256 ', 'bearer '] as $prefix) {
            if (str_starts_with(strtolower($signature), $prefix)) {
                $signature = trim(substr($signature, strlen($prefix)));
            }
        }

        $signature = strtolower($signature);

        foreach ($this->candidateUrls($requestUrl) as $url) {
            $expected = hash_hmac('sha256', $url.'|'.$rawBody, $partnerKey);

            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mendaftarkan callback URL + event push ke Shopee lewat Public API.
     *
     * @return array{callback_url:string, events:list<int>, result:string}
     */
    public function registerCallback(?string $callbackUrl = null): array
    {
        $config = (array) config('services.shopee', []);
        $partnerId = trim((string) ($config['partner_id'] ?? ''));
        $partnerKey = trim((string) ($config['partner_key'] ?? ''));

        if (! ctype_digit($partnerId) || (int) $partnerId <= 0 || $partnerKey === '') {
            throw new MarketplaceApiException(
                'shopee',
                'push_config',
                'Kredensial Shopee belum lengkap. Isi SHOPEE_PARTNER_ID dan SHOPEE_PARTNER_KEY terlebih dahulu.',
                'push_config_missing_credentials',
            );
        }

        $url = $callbackUrl !== null && trim($callbackUrl) !== '' ? trim($callbackUrl) : $this->callbackUrl();

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($url), 'https://')) {
            throw new MarketplaceApiException(
                'shopee',
                'push_config',
                'Callback URL push harus berupa URL HTTPS yang dapat diakses publik.',
                'push_config_invalid_callback_url',
            );
        }

        $timestamp = time();
        $signer = new ShopeeService($config);
        $query = [
            'partner_id' => (int) $partnerId,
            'timestamp' => $timestamp,
            'sign' => $signer->signPublic(self::PATH_SET_APP_PUSH_CONFIG, $timestamp),
        ];

        $endpoint = rtrim((string) ($config['api_base_url'] ?? ''), '/').self::PATH_SET_APP_PUSH_CONFIG
            .'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        try {
            $response = Http::acceptJson()
                ->timeout(max(5, (int) ($config['timeout'] ?? 20)))
                ->asJson()
                ->post($endpoint, [
                    'callback_url' => $url,
                    'set_push_config_on' => self::SUBSCRIBED_EVENTS,
                ]);
        } catch (Throwable $e) {
            throw new MarketplaceApiException(
                'shopee',
                'push_config',
                'Tidak dapat terhubung ke Shopee Open Platform. Coba lagi beberapa saat lagi.',
                'network_error',
                previous: $e,
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new MarketplaceApiException(
                'shopee',
                'push_config',
                'Respons Shopee tidak dapat dibaca.',
                'invalid_response',
                httpStatus: $response->status(),
            );
        }

        $error = trim((string) ($json['error'] ?? ''));

        if ($error !== '' || $response->failed()) {
            $code = $error !== '' ? $error : 'http_'.$response->status();
            $message = trim((string) ($json['message'] ?? $json['msg'] ?? ''));

            throw new MarketplaceApiException(
                'shopee',
                'push_config',
                'Shopee menolak pendaftaran callback (' . $code . ')' . ($message !== '' ? ': ' . mb_substr($message, 0, 160) : '.'),
                $code,
                is_string($json['request_id'] ?? null) ? $json['request_id'] : null,
                $response->status(),
            );
        }

        return [
            'callback_url' => $url,
            'events' => self::SUBSCRIBED_EVENTS,
            'result' => (string) ($json['response']['result'] ?? 'success'),
        ];
    }

    /**
     * @return list<string>
     */
    private function candidateUrls(string $requestUrl): array
    {
        $urls = [
            $this->callbackUrl(),
            $requestUrl,
            rtrim($requestUrl, '/'),
            route('integrations.shopee.push'),
        ];

        return array_values(array_unique(array_filter($urls, fn ($url) => is_string($url) && $url !== '')));
    }
}
