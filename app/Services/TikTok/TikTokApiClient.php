<?php

namespace App\Services\TikTok;

use App\Models\Shop;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien HTTP untuk TikTok Shop Open API (Shop API 202309).
 *
 * - Menyusun query bertanda tangan (app_key, timestamp, shop_cipher, sign)
 *   dan mengirim access token lewat header x-tts-access-token.
 * - Memperbarui token lewat ConnectionManager bila sudah masuk masa refresh.
 * - Tidak pernah membocorkan access token/app secret di pesan exception.
 */
class TikTokApiClient
{
    public function __construct(
        private readonly MarketplaceManager $marketplaces,
        private readonly ConnectionManager $connections,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(Shop $shop, string $path, array $query = []): array
    {
        return $this->request($shop, 'GET', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function post(Shop $shop, string $path, array $query = [], array $body = []): array
    {
        return $this->request($shop, 'POST', $path, $query, $body);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $files  field => path file lokal
     * @return array<string, mixed>
     */
    public function postMultipart(Shop $shop, string $path, array $fields = [], array $files = [], bool $includeShopCipher = true): array
    {
        return $this->request($shop, 'POST_MULTIPART', $path, [], [], $fields, $files, $includeShopCipher);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $files
     * @return array<string, mixed>
     */
    private function request(Shop $shop, string $method, string $path, array $query, array $body = [], array $fields = [], array $files = [], bool $includeShopCipher = true): array
    {
        $config = (array) config('services.tiktok', []);
        $base = rtrim((string) ($config['api_base_url'] ?? ''), '/');
        $timeout = max(5, (int) ($config['timeout'] ?? 20));
        $action = $this->actionFromPath($path);

        $shop->loadMissing('marketplace');
        $shopCipher = (string) ($shop->shop_cipher ?? '');

        if ($shop->marketplace?->code !== 'tiktok' || $shop->is_mock) {
            throw new MarketplaceApiException('tiktok', $action, 'Toko ini bukan toko TikTok Shop nyata.', 'unsupported_marketplace');
        }

        if ($includeShopCipher && $shopCipher === '') {
            throw new MarketplaceApiException('tiktok', $action, 'Shop cipher toko TikTok belum tersedia. Hubungkan ulang toko.', 'missing_shop_cipher', requiresReauth: true);
        }

        $accessToken = $this->accessToken($shop, $action);
        $driver = $this->marketplaces->driver('tiktok', false);
        if (! method_exists($driver, 'signedQuery')) {
            throw new MarketplaceApiException('tiktok', $action, 'Driver TikTok tidak mendukung permintaan API.', 'unsupported_marketplace');
        }

        if ($includeShopCipher) {
            $query = array_merge(['shop_cipher' => $shopCipher], $query);
        }

        $isMultipart = $method === 'POST_MULTIPART';
        $bodyJson = $method === 'POST' ? (json_encode($body === [] ? new \stdClass : $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') : '';
        $signed = $driver->signedQuery($path, $query, $bodyJson);
        $url = $base.$path.'?'.http_build_query($signed, '', '&', PHP_QUERY_RFC3986);

        try {
            $pending = Http::acceptJson()->timeout($timeout)->withHeaders(['x-tts-access-token' => $accessToken]);

            if ($isMultipart) {
                foreach ($files as $field => $file) {
                    $pending = $pending->attach($field, (string) file_get_contents($file), basename($file));
                }

                $response = $pending->post($url, $fields);
            } elseif ($method === 'POST') {
                $response = $pending->withBody($bodyJson, 'application/json')->post($url);
            } else {
                $response = $pending->get($url);
            }
        } catch (Throwable $e) {
            throw new MarketplaceApiException('tiktok', $action, 'Tidak dapat terhubung ke TikTok Shop. Coba lagi beberapa saat lagi.', 'network_error', previous: $e);
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new MarketplaceApiException('tiktok', $action, 'Respons TikTok Shop tidak dapat dibaca.', 'invalid_response', httpStatus: $response->status());
        }

        $code = $json['code'] ?? null;
        $success = $response->successful() && $code !== null && (string) $code === '0';

        if (! $success) {
            $errorCode = $code !== null && $code !== '' ? (string) $code : 'http_'.$response->status();
            $rawMessage = trim((string) ($json['message'] ?? $json['msg'] ?? ''));
            $secret = trim((string) ($config['app_secret'] ?? ''));

            if ($secret !== '') {
                $rawMessage = str_replace($secret, '[redacted]', $rawMessage);
            }

            $needle = strtolower($errorCode.' '.$rawMessage);
            $requiresReauth = str_contains($needle, 'token') || str_contains($needle, 'auth') || str_contains($needle, 'unauthorized');

            throw new MarketplaceApiException(
                'tiktok',
                $action,
                'Permintaan TikTok Shop gagal ('.$errorCode.')'.($rawMessage !== '' ? ': '.mb_substr($rawMessage, 0, 160) : '.'),
                $errorCode,
                is_string($json['request_id'] ?? null) ? $json['request_id'] : null,
                $response->status(),
                $requiresReauth,
            );
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    private function accessToken(Shop $shop, string $action): string
    {
        $connection = $shop->connection()->with('token')->first();
        $token = $connection?->token;

        if (! $connection || ! $token) {
            throw new MarketplaceApiException('tiktok', $action, 'Token TikTok Shop tidak ditemukan. Hubungkan ulang toko.', 'token_missing', requiresReauth: true);
        }

        if ($token->isExpired() || ($token->access_token_expires_at && $token->access_token_expires_at->lte(now()->addMinutes(60)))) {
            $this->connections->refreshConnection($connection, false);
            $token = $connection->fresh(['token'])?->token;
        }

        $accessToken = trim((string) ($token?->access_token ?? ''));

        if ($accessToken === '') {
            throw new MarketplaceApiException('tiktok', $action, 'Token TikTok Shop tidak tersedia. Hubungkan ulang toko.', 'token_missing', requiresReauth: true);
        }

        return $accessToken;
    }

    private function actionFromPath(string $path): string
    {
        $trimmed = trim($path, '/');
        $parts = explode('/', $trimmed);

        return $parts[count($parts) - 1] ?? 'request';
    }
}
