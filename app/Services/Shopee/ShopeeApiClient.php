<?php

namespace App\Services\Shopee;

use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\ShopeeService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien HTTP untuk Shopee Open Platform API V2 (Shop API).
 *
 * Tanggung jawab:
 * - menyusun parameter umum + signature Shop API (partner_id + path + timestamp
 *   + access_token + shop_id, HMAC-SHA256 dengan partner key),
 * - memastikan access token masih berlaku (refresh otomatis lewat
 *   ShopeeAuthService / ConnectionManager),
 * - retry dengan backoff untuk rate limit,
 * - refresh paksa + retry sekali bila token ditolak,
 * - tidak pernah membocorkan access_token di pesan exception/log.
 */
class ShopeeApiClient
{
    public function __construct(private readonly ShopeeAuthService $auth) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function get(Shop $shop, string $path, array $params = []): array
    {
        return $this->request($shop, 'GET', $path, $params, null);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function post(Shop $shop, string $path, array $params = [], array $body = []): array
    {
        return $this->request($shop, 'POST', $path, $params, $body);
    }

    /**
     * POST multipart/form-data (mis. media_space/upload_image).
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $files  field => path file lokal
     * @return array<string, mixed>
     */
    public function postMultipart(Shop $shop, string $path, array $params = [], array $files = [], array $fields = []): array
    {
        return $this->request($shop, 'POST_MULTIPART', $path, $params, null, $files, $fields);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $files
     * @return array<string, mixed>
     */
    private function request(Shop $shop, string $method, string $path, array $params, ?array $body, array $files = [], array $fields = []): array
    {
        $config = (array) config('services.shopee', []);
        $base = rtrim((string) ($config['api_base_url'] ?? ''), '/');
        $timeout = max(5, (int) ($config['timeout'] ?? 20));
        $maxAttempts = max(1, (int) ($config['retry_max_attempts'] ?? 3));
        $retryDelayMs = max(0, (int) ($config['retry_delay_ms'] ?? 1500));
        $action = $this->actionFromPath($path);
        $signer = new ShopeeService($config);

        $tokenRefreshed = false;
        $attempt = 0;

        while (true) {
            $attempt++;

            $accessToken = $this->auth->accessToken($shop);
            $timestamp = time();

            $query = array_merge($this->commonQuery($config, $path, $timestamp, $accessToken, $shop->external_shop_id, $signer), $this->normalizeParams($params));
            $url = $base.$path.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);

            try {
                /** @var Response $response */
                if ($method === 'POST_MULTIPART') {
                    $pending = Http::acceptJson()->timeout($timeout);

                    foreach ($files as $field => $file) {
                        $pending = $pending->attach($field, (string) file_get_contents($file), basename($file));
                    }

                    $response = $pending->post($url, array_merge($fields, $body ?? []));
                } else {
                    $response = $method === 'GET'
                        ? Http::acceptJson()->timeout($timeout)->get($url)
                        : Http::acceptJson()->timeout($timeout)->asJson()->post($url, $body ?? []);
                }
            } catch (Throwable $e) {
                // URL Shop API memuat access_token: jangan teruskan pesan mentah.
                throw new MarketplaceApiException(
                    'shopee',
                    $action,
                    'Tidak dapat terhubung ke Shopee Open Platform. Coba lagi beberapa saat lagi.',
                    'network_error',
                    previous: $e,
                );
            }

            $json = $response->json();

            if (! is_array($json)) {
                throw new MarketplaceApiException(
                    'shopee',
                    $action,
                    'Respons Shopee tidak dapat dibaca.',
                    'invalid_response',
                    httpStatus: $response->status(),
                );
            }

            $error = trim((string) ($json['error'] ?? ''));
            $message = trim((string) ($json['message'] ?? $json['msg'] ?? ''));

            if ($error === '' && ! $response->failed()) {
                return $json;
            }

            $errorCode = $error !== '' ? $error : 'http_'.$response->status();
            $requestId = $this->stringOrNull($json['request_id'] ?? null);

            if ($this->isRateLimited($errorCode, $message, $response->status()) && $attempt < $maxAttempts) {
                // Backoff eksponensial: 1x, 2x, 4x ... delay dasar.
                usleep((int) ($retryDelayMs * (2 ** ($attempt - 1)) * 1000));

                continue;
            }

            if (! $tokenRefreshed && $this->isTokenError($errorCode, $message)) {
                $tokenRefreshed = true;
                $this->auth->forceRefresh($shop);

                continue;
            }

            $tokenError = $this->isTokenError($errorCode, $message);

            throw new MarketplaceApiException(
                'shopee',
                $action,
                $this->friendlyError($errorCode, $message),
                $errorCode,
                $requestId,
                $response->status(),
                $tokenError,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function commonQuery(array $config, string $path, int $timestamp, string $accessToken, string $shopId, ShopeeService $signer): array
    {
        return [
            'partner_id' => (int) ($config['partner_id'] ?? 0),
            'timestamp' => $timestamp,
            'access_token' => $accessToken,
            'shop_id' => $shopId,
            'sign' => $signer->signShop($path, $timestamp, $accessToken, $shopId),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function normalizeParams(array $params): array
    {
        $clean = [];

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (is_bool($value)) {
                $clean[$key] = $value ? 'true' : 'false';
            } elseif (is_array($value)) {
                $clean[$key] = implode(',', array_map(static fn ($item) => (string) $item, $value));
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function actionFromPath(string $path): string
    {
        $parts = explode('/', trim($path, '/'));

        return (string) end($parts);
    }

    private function isRateLimited(string $code, string $message, int $httpStatus): bool
    {
        $haystack = strtolower($code.' '.$message);

        return $httpStatus === 429
            || str_contains($haystack, 'rate_limit')
            || str_contains($haystack, 'ratelimit')
            || str_contains($haystack, 'too_many')
            || str_contains($haystack, 'too many request')
            || str_contains($haystack, 'qps')
            || str_contains($haystack, 'limitation')
            || str_contains($haystack, 'too frequent')
            || str_contains($haystack, 'frequency limit');
    }

    private function isTokenError(string $code, string $message): bool
    {
        $haystack = strtolower($code.' '.$message);

        if (str_contains($haystack, 'refresh_token') || str_contains($haystack, 'refresh token')) {
            return false;
        }

        foreach (['invalid_access_token', 'access_token', 'error_auth', 'token_expired', 'token expired', 'invalid token'] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        return (string) $value;
    }

    private function friendlyError(string $errorCode, string $rawMessage): string
    {
        $normalized = strtolower($errorCode);
        $prefix = match (true) {
            $this->isRateLimited($errorCode, $rawMessage, 0) => 'Batas permintaan Shopee tercapai',
            str_contains($normalized, 'auth') || str_contains($normalized, 'sign') || str_contains($normalized, 'token') || str_contains($normalized, 'partner') => 'Autentikasi Shopee gagal',
            str_contains($normalized, 'param') => 'Permintaan ditolak Shopee',
            str_contains($normalized, 'server') || str_contains($normalized, 'network') => 'Shopee sedang mengalami gangguan',
            default => 'Shopee mengembalikan kesalahan',
        };

        $detail = trim(preg_replace('/\s+/', ' ', strip_tags($rawMessage)) ?? '');
        $detail = mb_substr($detail, 0, 160);

        return $prefix.' ('.$errorCode.')'.($detail !== '' ? ': '.$detail : '.');
    }
}
