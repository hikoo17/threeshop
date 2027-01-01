<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Models\Shop;
use App\Services\Marketplace\Contracts\MarketplaceDriver;
use App\Services\Marketplace\Data\AuthorizationResult;
use App\Services\Marketplace\Data\ShopData;
use App\Services\Marketplace\Data\TokenSet;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Integrasi TikTok Shop Open API.
 *
 * Referensi resmi yang diverifikasi:
 * - Authorization overview (202407): https://partner.tiktokshop.com/docv2/page/authorization-overview-202407
 * - Create your app (domain auth/token/OpenAPI): https://partner.tiktokshop.com/docv2/page/create-your-app
 * - Sign your API request: https://partner.tiktokshop.com/docv2/page/sign-your-api-request
 * - Get Authorized Shops (202309): GET /authorization/202309/shops
 *
 * Algoritma signature BERBEDA dari Shopee:
 *   HMAC_SHA256(app_secret, app_secret + path + urut(key+value) + body + app_secret)
 * dengan query `sign` dan `access_token` dikecualikan, sedangkan access token
 * API 202309 dikirim lewat header `x-tts-access-token` (tidak ikut signature).
 */
class TikTokShopService implements MarketplaceDriver
{
    public const PATH_AUTHORIZE = '/open/authorize';

    public const PATH_TOKEN_GET = '/api/v2/token/get';

    public const PATH_TOKEN_REFRESH = '/api/v2/token/refresh';

    public const PATH_AUTHORIZED_SHOPS = '/authorization/202309/shops';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function code(): string
    {
        return 'tiktok';
    }

    public function isMock(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public function missingConfiguration(): array
    {
        $missing = [];

        if (trim($this->appKey()) === '') {
            $missing[] = 'TIKTOK_APP_KEY';
        }

        if (trim($this->appSecret()) === '') {
            $missing[] = 'TIKTOK_APP_SECRET';
        }

        if (! $this->isHttpUrl((string) ($this->config['redirect_url'] ?? ''))) {
            $missing[] = 'TIKTOK_REDIRECT_URL';
        }

        if (! $this->isHttpUrl((string) ($this->config['api_base_url'] ?? ''))) {
            $missing[] = 'TIKTOK_API_BASE_URL';
        }

        if (! $this->isHttpUrl((string) ($this->config['auth_base_url'] ?? ''))) {
            $missing[] = 'TIKTOK_AUTH_BASE_URL';
        }

        if (! $this->isHttpUrl((string) ($this->config['token_base_url'] ?? ''))) {
            $missing[] = 'TIKTOK_TOKEN_BASE_URL';
        }

        return $missing;
    }

    /**
     * {TIKTOK_AUTH_BASE_URL}/open/authorize?service_id=..&state=..
     * Redirect URL diatur di Partner Center (tidak dikirim di sini).
     */
    public function authorizationUrl(string $state): string
    {
        $base = rtrim((string) ($this->config['auth_base_url'] ?? ''), '/');

        return $base.self::PATH_AUTHORIZE.'?'.http_build_query([
            'service_id' => $this->serviceId(),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Signature TikTok Shop:
     * app_secret + path + (key+value terurut, tanpa `sign` & `access_token`) + body + app_secret
     * lalu HMAC-SHA256 dengan app_secret sebagai key, hex lowercase.
     *
     * @param  array<string, mixed>  $query
     */
    public function signRequest(string $path, array $query, string $body = '', ?string $appSecret = null): string
    {
        $secret = $appSecret ?? $this->appSecret();
        $params = [];

        foreach ($query as $key => $value) {
            if (in_array($key, ['sign', 'access_token', 'x-tts-access-token'], true) || $value === null) {
                continue;
            }

            $params[(string) $key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        ksort($params, SORT_STRING);

        $input = $secret.$path;

        foreach ($params as $key => $value) {
            $input .= $key.$value;
        }

        $input .= $body.$secret;

        return hash_hmac('sha256', $input, $secret);
    }

    /**
     * Melengkapi query dengan app_key, timestamp, dan sign.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function signedQuery(string $path, array $query = [], string $body = ''): array
    {
        $query = array_merge([
            'app_key' => $this->appKey(),
            'timestamp' => time(),
        ], $query);

        $query['sign'] = $this->signRequest($path, $query, $body);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $callbackParams
     * @param  array<string, mixed>  $statePayload
     */
    public function exchangeCode(string $code, array $callbackParams, array $statePayload = []): AuthorizationResult
    {
        $code = trim($code);

        if ($code === '') {
            throw new MarketplaceApiException(
                $this->code(),
                'exchange_code',
                'Authorization code TikTok Shop kosong.',
                'missing_code',
            );
        }

        $data = $this->tokenRequest(self::PATH_TOKEN_GET, [
            'app_key' => $this->appKey(),
            'app_secret' => $this->appSecret(),
            'auth_code' => $code,
            'grant_type' => 'authorized_code',
        ], 'exchange_code');

        $token = $this->tokenSetFrom($data, null, 'exchange_code');

        $openId = trim((string) ($data['open_id'] ?? ''));

        if ($openId === '') {
            throw new MarketplaceApiException(
                $this->code(),
                'exchange_code',
                'TikTok Shop tidak mengembalikan open_id seller.',
                'invalid_token_response',
                $this->stringOrNull($data['request_id'] ?? null),
            );
        }

        $shops = $this->requestShops($token->accessToken, 'exchange_code');

        if ($shops === []) {
            throw new MarketplaceApiException(
                $this->code(),
                'exchange_code',
                'Tidak ada toko TikTok Shop yang diotorisasi untuk akun ini.',
                'empty_shop_list',
            );
        }

        $sellerName = trim((string) ($data['seller_name'] ?? ''));
        $accountName = $sellerName !== '' ? $sellerName : 'TikTok Shop Seller';

        return new AuthorizationResult(
            token: $token,
            accountType: 'seller',
            externalAccountId: $openId,
            accountName: $accountName,
            shops: $shops,
            metadata: array_filter([
                'open_id' => $openId,
                'seller_name' => $this->stringOrNull($data['seller_name'] ?? null),
                'seller_base_region' => $this->stringOrNull($data['seller_base_region'] ?? null),
                'user_type' => $this->stringOrNull($data['user_type'] ?? null),
                'granted_scopes' => $token->scopes,
            ], fn ($value) => $value !== null && $value !== []),
        );
    }

    public function refreshToken(OAuthToken $token, MarketplaceConnection $connection): TokenSet
    {
        $data = $this->tokenRequest(self::PATH_TOKEN_REFRESH, [
            'app_key' => $this->appKey(),
            'app_secret' => $this->appSecret(),
            'refresh_token' => $token->refresh_token,
            'grant_type' => 'refresh_token',
        ], 'refresh_token');

        return $this->tokenSetFrom($data, $token, 'refresh_token');
    }

    /**
     * @return list<ShopData>
     */
    public function fetchShops(OAuthToken $token, MarketplaceConnection $connection): array
    {
        $activeIds = $connection->shops()
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->pluck('external_shop_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if ($activeIds === []) {
            return [];
        }

        $shops = $this->requestShops($token->access_token, 'shops');

        // Hanya toko yang sudah terhubung dan aktif pada koneksi ini yang
        // dikembalikan, sehingga sync tidak pernah meng-claim toko baru.
        return array_values(array_filter(
            $shops,
            fn (ShopData $shop) => in_array($shop->externalId, $activeIds, true),
        ));
    }

    public function refreshLeadMinutes(): int
    {
        // Access token TikTok Shop berlaku 7 hari; refresh lebih awal 24 jam.
        return 24 * 60;
    }

    /**
     * GET {token_base_url}/api/v2/token/get | /api/v2/token/refresh
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function tokenRequest(string $path, array $params, string $action): array
    {
        $query = $this->signedQuery($path, $params);
        $base = rtrim((string) ($this->config['token_base_url'] ?? ''), '/');

        return $this->send('GET', $base.$path, $query, null, $action);
    }

    /**
     * GET /authorization/202309/shops — access token lewat header x-tts-access-token.
     *
     * @return list<ShopData>
     */
    private function requestShops(string $accessToken, string $action): array
    {
        $path = self::PATH_AUTHORIZED_SHOPS;
        $base = rtrim((string) ($this->config['api_base_url'] ?? ''), '/');
        $data = $this->send('GET', $base.$path, $this->signedQuery($path), null, $action, $accessToken);

        $shops = [];

        foreach ((array) ($data['shops'] ?? []) as $shop) {
            if (! is_array($shop)) {
                continue;
            }

            $id = trim((string) ($shop['id'] ?? ''));

            if ($id === '') {
                continue;
            }

            $shops[] = new ShopData(
                externalId: $id,
                name: trim((string) ($shop['name'] ?? '')) ?: 'TikTok Shop '.$id,
                code: $this->stringOrNull($shop['code'] ?? null),
                region: $this->stringOrNull($shop['region'] ?? null),
                currency: null,
                sellerType: $this->stringOrNull($shop['seller_type'] ?? null),
                // Cipher disimpan terenkripsi oleh cast `encrypted` pada model Shop.
                shopCipher: $this->stringOrNull($shop['cipher'] ?? null),
                metadata: array_filter([
                    'region' => $this->stringOrNull($shop['region'] ?? null),
                    'seller_type' => $this->stringOrNull($shop['seller_type'] ?? null),
                ], fn ($value) => $value !== null),
            );
        }

        return $shops;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function tokenSetFrom(array $data, ?OAuthToken $existing, string $action): TokenSet
    {
        $accessToken = trim((string) ($data['access_token'] ?? ''));
        $refreshToken = trim((string) ($data['refresh_token'] ?? ''));

        if ($accessToken === '' || ($existing === null && $refreshToken === '')) {
            throw new MarketplaceApiException(
                $this->code(),
                $action,
                'TikTok Shop tidak mengembalikan access token atau refresh token.',
                'invalid_token_response',
                $this->stringOrNull($data['request_id'] ?? null),
                requiresReauth: $existing !== null,
            );
        }

        $now = now();
        $scopes = $data['granted_scopes'] ?? [];

        if (is_string($scopes)) {
            $scopes = array_values(array_filter(array_map('trim', explode(',', $scopes))));
        }

        return new TokenSet(
            accessToken: $accessToken,
            refreshToken: $refreshToken !== '' ? $refreshToken : (string) $existing?->refresh_token,
            accessTokenExpiresAt: $this->expiry($data['access_token_expire_in'] ?? null, $now, 7 * 24 * 3600),
            refreshTokenExpiresAt: $this->expiry($data['refresh_token_expire_in'] ?? null, $now, 30 * 24 * 3600),
            scopes: is_array($scopes) ? array_values(array_map('strval', $scopes)) : [],
            tokenType: 'Bearer',
            refreshedAt: $now->copy(),
        );
    }

    /**
     * TikTok mengembalikan waktu kedaluwarsa sebagai Unix timestamp (detik).
     * Nilai kecil diperlakukan sebagai durasi detik untuk kompatibilitas.
     */
    private function expiry(mixed $value, CarbonInterface $now, int $fallbackSeconds): CarbonInterface
    {
        if (is_numeric($value) && (int) $value > 0) {
            $seconds = (int) $value;

            if ($seconds >= 1_000_000_000) {
                $date = Carbon::createFromTimestamp($seconds, $now->getTimezone());

                if ($date->isFuture()) {
                    return $date;
                }
            } else {
                return $now->copy()->addSeconds(max(60, $seconds));
            }
        }

        return $now->copy()->addSeconds($fallbackSeconds);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function send(string $method, string $url, array $query, ?array $body, string $action, ?string $accessToken = null): array
    {
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $fullUrl = $url.($queryString !== '' ? '?'.$queryString : '');
        $timeout = (int) ($this->config['timeout'] ?? 20);

        try {
            $pending = Http::acceptJson()->timeout($timeout);

            if ($accessToken !== null && $accessToken !== '') {
                // API 202309+: access token di header, tidak ikut signature.
                $pending = $pending->withHeaders(['x-tts-access-token' => $accessToken]);
            }

            $response = $method === 'POST'
                ? $pending->asJson()->post($fullUrl, $body ?? [])
                : $pending->get($fullUrl);
        } catch (Throwable $e) {
            // URL token memuat app_secret; jangan pernah diteruskan ke pesan/log.
            throw new MarketplaceApiException(
                $this->code(),
                $action,
                'Tidak dapat terhubung ke TikTok Shop. Coba lagi beberapa saat lagi.',
                'network_error',
                previous: $e,
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new MarketplaceApiException(
                $this->code(),
                $action,
                'Respons TikTok Shop tidak dapat dibaca.',
                'invalid_response',
                httpStatus: $response->status(),
            );
        }

        $code = $json['code'] ?? null;
        $requestId = $this->stringOrNull($json['request_id'] ?? null);
        $success = $response->successful() && $code !== null && (string) $code === '0';

        if (! $success) {
            $rawMessage = (string) ($json['message'] ?? $json['msg'] ?? '');
            $errorCode = $code !== null && $code !== '' ? (string) $code : 'http_'.$response->status();

            throw new MarketplaceApiException(
                $this->code(),
                $action,
                $this->friendlyError($errorCode, $rawMessage),
                $errorCode,
                $requestId,
                $response->status(),
                $this->isAuthError($errorCode, $rawMessage),
            );
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    private function appKey(): string
    {
        return trim((string) ($this->config['app_key'] ?? ''));
    }

    private function appSecret(): string
    {
        return trim((string) ($this->config['app_secret'] ?? ''));
    }

    /**
     * Service ID berasal dari Partner Center dan bisa berbeda dari App Key.
     * Bila TIKTOK_SERVICE_ID kosong, fallback ke App Key.
     */
    private function serviceId(): string
    {
        $serviceId = trim((string) ($this->config['service_id'] ?? ''));

        return $serviceId !== '' ? $serviceId : $this->appKey();
    }

    private function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function isAuthError(string $errorCode, string $rawMessage): bool
    {
        $haystack = strtolower($errorCode.' '.$rawMessage);

        foreach (['token', 'sign', 'auth', 'permission', 'unauthorized', 'expired', 'app_key', 'app_secret', 'access'] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function friendlyError(string $errorCode, string $rawMessage): string
    {
        $normalized = strtolower($errorCode.' '.$rawMessage);
        $detail = trim(preg_replace('/\s+/', ' ', strip_tags($rawMessage)) ?? '');
        $secret = $this->appSecret();

        if ($secret !== '') {
            $detail = str_replace($secret, '[redacted]', $detail);
        }

        $detail = mb_substr($detail, 0, 140);

        $message = match (true) {
            str_contains($normalized, 'rate') || str_contains($normalized, 'limit') || str_contains($normalized, 'frequency') => 'Terlalu banyak permintaan ke TikTok Shop. Tunggu beberapa saat, lalu coba lagi.',
            str_contains($normalized, 'token') || str_contains($normalized, 'sign') || str_contains($normalized, 'auth') || str_contains($normalized, 'permission') || str_contains($normalized, 'secret') => 'Sesi toko TikTok Shop tidak valid atau sudah berakhir. Hubungkan ulang toko TikTok Shop, lalu coba lagi.',
            str_contains($normalized, 'not found') || str_contains($normalized, 'not_found') || str_contains($normalized, 'not exist') => 'Data produk atau variasi tidak ditemukan di TikTok Shop. Tarik ulang data produk, lalu coba lagi.',
            str_contains($normalized, 'image') => 'Gambar produk ditolak TikTok Shop. Periksa format dan ukuran gambar, lalu coba lagi.',
            str_contains($normalized, 'stock') || str_contains($normalized, 'inventory') => 'Stok produk ditolak TikTok Shop. Periksa jumlah stok variasi, lalu coba lagi.',
            str_contains($normalized, 'category') => 'Kategori produk ditolak TikTok Shop. Periksa kategori produk, lalu coba lagi.',
            str_contains($normalized, 'price') => 'Harga produk ditolak TikTok Shop. Periksa harga dan harga promo, lalu coba lagi.',
            str_contains($normalized, 'param') || str_contains($normalized, 'invalid') || str_contains($normalized, 'missing') => 'Data produk belum sesuai ketentuan TikTok Shop. Periksa nama, deskripsi, dan isian produk, lalu coba lagi.',
            str_contains($normalized, 'server') || str_contains($normalized, 'system') || str_contains($normalized, 'internal') || str_contains($normalized, 'network') => 'TikTok Shop sedang mengalami gangguan. Coba lagi beberapa saat lagi.',
            default => 'TikTok Shop menolak permintaan. Periksa data produk, lalu coba lagi.',
        };

        if ($detail !== '' && ! str_contains(strtolower($message), strtolower($detail))) {
            $message .= ' Detail: '.$detail;
        }

        return $message;
    }
    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        return (string) $value;
    }
}
