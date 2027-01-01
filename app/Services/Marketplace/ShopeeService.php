<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Services\Marketplace\Contracts\MarketplaceDriver;
use App\Services\Marketplace\Data\AuthorizationResult;
use App\Services\Marketplace\Data\ShopData;
use App\Services\Marketplace\Data\TokenSet;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Integrasi Shopee Open Platform API V2.
 *
 * Referensi resmi yang diverifikasi:
 * - Authorization (new flow + state): https://open.shopee.com/developer-guide/20
 * - Signature & common params: https://open.shopee.com/developer-guide/16
 * - GetAccessToken: POST /api/v2/auth/token/get
 * - RefreshAccessToken: POST /api/v2/auth/access_token/get
 * - GetShopInfo: GET /api/v2/shop/get_shop_info
 */
class ShopeeService implements MarketplaceDriver
{
    public const PATH_AUTH_LINK = '/auth';

    public const PATH_TOKEN_GET = '/api/v2/auth/token/get';

    public const PATH_REFRESH_TOKEN = '/api/v2/auth/access_token/get';

    public const PATH_SHOP_INFO = '/api/v2/shop/get_shop_info';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function code(): string
    {
        return 'shopee';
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

        if (! ctype_digit($this->partnerId()) || (int) $this->partnerId() <= 0) {
            $missing[] = 'SHOPEE_PARTNER_ID';
        }

        if (trim($this->partnerKey()) === '') {
            $missing[] = 'SHOPEE_PARTNER_KEY';
        }

        if (! $this->isHttpUrl((string) ($this->config['redirect_url'] ?? ''))) {
            $missing[] = 'SHOPEE_REDIRECT_URL';
        }

        if (! $this->isHttpUrl((string) ($this->config['api_base_url'] ?? ''))) {
            $missing[] = 'SHOPEE_API_BASE_URL';
        }

        if (! $this->isHttpUrl((string) ($this->config['auth_base_url'] ?? ''))) {
            $missing[] = 'SHOPEE_AUTH_BASE_URL';
        }

        return $missing;
    }

    /**
     * Authorization URL mengikuti alur baru Shopee yang mendukung state:
     * {auth_base}/auth?partner_id=..&auth_type=seller&redirect_uri=..&response_type=code&state=..
     * Tidak memerlukan signature; signature tetap dipakai untuk API V2.
     */
    public function authorizationUrl(string $state): string
    {
        $base = rtrim((string) ($this->config['auth_base_url'] ?? ''), '/');
        $endpoint = str_ends_with($base, '/auth') ? $base : $base.self::PATH_AUTH_LINK;

        return $endpoint.'?'.http_build_query([
            'partner_id' => $this->partnerId(),
            'auth_type' => 'seller',
            'redirect_uri' => (string) ($this->config['redirect_url'] ?? ''),
            'response_type' => 'code',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Signature Public API: partner_id + api_path + timestamp.
     */
    public function signPublic(string $path, int $timestamp, ?int $partnerId = null, ?string $partnerKey = null): string
    {
        $base = ($partnerId ?? (int) $this->partnerId()).$path.$timestamp;

        return hash_hmac('sha256', $base, $partnerKey ?? $this->partnerKey());
    }

    /**
     * Signature Shop API: partner_id + api_path + timestamp + access_token + shop_id.
     */
    public function signShop(
        string $path,
        int $timestamp,
        string $accessToken,
        string $shopId,
        ?int $partnerId = null,
        ?string $partnerKey = null,
    ): string {
        $base = ($partnerId ?? (int) $this->partnerId()).$path.$timestamp.$accessToken.$shopId;

        return hash_hmac('sha256', $base, $partnerKey ?? $this->partnerKey());
    }

    /**
     * @param  array<string, mixed>  $callbackParams
     * @param  array<string, mixed>  $statePayload
     */
    public function exchangeCode(string $code, array $callbackParams, array $statePayload = []): AuthorizationResult
    {
        $shopId = $this->numericId($callbackParams['shop_id'] ?? null);
        $mainAccountId = $this->numericId($callbackParams['main_account_id'] ?? null);

        if (($shopId === null) === ($mainAccountId === null)) {
            throw new MarketplaceApiException(
                $this->code(),
                'exchange_code',
                'Callback Shopee harus memuat tepat satu dari shop_id atau main_account_id.',
                'invalid_callback',
            );
        }

        $body = [
            'code' => $code,
            'partner_id' => (int) $this->partnerId(),
        ];

        if ($shopId !== null) {
            $body['shop_id'] = (int) $shopId;
        } else {
            $body['main_account_id'] = (int) $mainAccountId;
        }

        $data = $this->send('POST', self::PATH_TOKEN_GET, $this->publicQuery(self::PATH_TOKEN_GET), $body, 'exchange_code');

        $accessToken = (string) ($data['access_token'] ?? '');
        $refreshToken = (string) ($data['refresh_token'] ?? '');

        if ($accessToken === '' || $refreshToken === '') {
            throw new MarketplaceApiException(
                $this->code(),
                'exchange_code',
                'Shopee tidak mengembalikan access token atau refresh token.',
                'invalid_token_response',
                $this->stringOrNull($data['request_id'] ?? null),
            );
        }

        $expireIn = max(60, (int) ($data['expire_in'] ?? 14400));
        $now = now();

        $token = new TokenSet(
            accessToken: $accessToken,
            refreshToken: $refreshToken,
            accessTokenExpiresAt: $now->copy()->addSeconds($expireIn),
            refreshTokenExpiresAt: $now->copy()->addDays(30),
            scopes: [],
            tokenType: 'Bearer',
            refreshedAt: $now->copy(),
        );

        if ($mainAccountId !== null) {
            $shopIds = [];

            foreach ((array) ($data['shop_id_list'] ?? []) as $id) {
                $normalized = $this->numericId($id);
                if ($normalized !== null) {
                    $shopIds[] = $normalized;
                }
            }

            $shopIds = array_values(array_unique($shopIds));

            if ($shopIds === []) {
                throw new MarketplaceApiException(
                    $this->code(),
                    'exchange_code',
                    'Akun utama Shopee tidak mengembalikan daftar toko yang diotorisasi. Pastikan toko dipilih saat otorisasi.',
                    'empty_shop_list',
                    $this->stringOrNull($data['request_id'] ?? null),
                );
            }

            $accountType = 'main_account';
            $externalAccountId = $mainAccountId;
            $accountName = 'Shopee Main Account · '.$mainAccountId;
        } else {
            $shopIds = [$shopId];
            $accountType = 'shop';
            $externalAccountId = $shopId;
            $accountName = 'Shopee Shop · '.$shopId;
        }

        $shops = [];

        foreach ($shopIds as $id) {
            try {
                $info = $this->getShopInfo($accessToken, $id);
                $shops[] = $this->mapShopInfo($id, $info);
            } catch (MarketplaceApiException $e) {
                // Token sudah berhasil didapat. Jika sekadar gagal mengambil profil,
                // koneksi tetap dibuat dan profil akan dilengkapi oleh SyncMarketplaceShopsJob.
                if ($e->requiresReauth) {
                    throw $e;
                }

                $shops[] = new ShopData(
                    externalId: $id,
                    name: 'Shopee Shop '.$id,
                    metadata: [
                        'profile_pending' => true,
                        'profile_error' => $e->errorCode,
                    ],
                );
            }
        }

        if ($accountType === 'shop' && isset($shops[0])) {
            $accountName = $shops[0]->name;
        }

        $metadata = array_filter([
            'environment' => $this->config['environment'] ?? null,
            'merchant_id' => $this->stringOrNull($data['merchant_id'] ?? null),
            'merchant_id_list' => array_values(array_map('strval', (array) ($data['merchant_id_list'] ?? []))),
            'shop_id_list' => $shopIds,
        ], fn ($value) => $value !== null && $value !== []);

        return new AuthorizationResult(
            token: $token,
            accountType: $accountType,
            externalAccountId: $externalAccountId,
            accountName: $accountName,
            shops: $shops,
            metadata: $metadata,
        );
    }

    public function refreshToken(OAuthToken $token, MarketplaceConnection $connection): TokenSet
    {
        $body = [
            'refresh_token' => $token->refresh_token,
            'partner_id' => (int) $this->partnerId(),
        ];

        if ($connection->account_type === 'main_account') {
            $body['main_account_id'] = (int) $connection->external_account_id;
        } else {
            $body['shop_id'] = (int) $connection->external_account_id;
        }

        $data = $this->send('POST', self::PATH_REFRESH_TOKEN, $this->publicQuery(self::PATH_REFRESH_TOKEN), $body, 'refresh_token');

        $accessToken = (string) ($data['access_token'] ?? '');
        $refreshToken = (string) ($data['refresh_token'] ?? '');

        if ($accessToken === '') {
            throw new MarketplaceApiException(
                $this->code(),
                'refresh_token',
                'Shopee tidak mengembalikan access token baru.',
                'invalid_token_response',
                $this->stringOrNull($data['request_id'] ?? null),
                requiresReauth: true,
            );
        }

        $expireIn = max(60, (int) ($data['expire_in'] ?? 14400));
        $now = now();

        return new TokenSet(
            accessToken: $accessToken,
            refreshToken: $refreshToken !== '' ? $refreshToken : $token->refresh_token,
            accessTokenExpiresAt: $now->copy()->addSeconds($expireIn),
            // Refresh token Shopee berlaku 30 hari dan dirotasi setiap refresh.
            refreshTokenExpiresAt: $now->copy()->addDays(30),
            scopes: $token->scopes ?? [],
            tokenType: 'Bearer',
            refreshedAt: $now->copy(),
        );
    }

    /**
     * @return list<ShopData>
     */
    public function fetchShops(OAuthToken $token, MarketplaceConnection $connection): array
    {
        $shops = $connection->shops()
            ->where('status', '!=', \App\Models\Shop::STATUS_DISCONNECTED)
            ->orderBy('id')
            ->get();

        $result = [];

        foreach ($shops as $shop) {
            $info = $this->getShopInfo($token->access_token, $shop->external_shop_id);
            $result[] = $this->mapShopInfo($shop->external_shop_id, $info);
        }

        return $result;
    }

    public function refreshLeadMinutes(): int
    {
        return 30;
    }

    /**
     * GET /api/v2/shop/get_shop_info — Shop API yang ditandatangani dengan
     * partner_id + path + timestamp + access_token + shop_id.
     *
     * @return array<string, mixed>
     */
    public function getShopInfo(string $accessToken, string $shopId): array
    {
        $timestamp = time();
        $query = [
            'partner_id' => (int) $this->partnerId(),
            'timestamp' => $timestamp,
            'access_token' => $accessToken,
            'shop_id' => $shopId,
            'sign' => $this->signShop(self::PATH_SHOP_INFO, $timestamp, $accessToken, $shopId),
        ];

        return $this->send('GET', self::PATH_SHOP_INFO, $query, null, 'shop_info');
    }

    /**
     * @return array<string, mixed>
     */
    private function publicQuery(string $path): array
    {
        $timestamp = time();

        return [
            'partner_id' => (int) $this->partnerId(),
            'timestamp' => $timestamp,
            'sign' => $this->signPublic($path, $timestamp),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $query, ?array $body, string $action): array
    {
        $base = rtrim((string) ($this->config['api_base_url'] ?? ''), '/');
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $url = $base.$path.($queryString !== '' ? '?'.$queryString : '');
        $timeout = (int) ($this->config['timeout'] ?? 20);

        try {
            $pending = Http::acceptJson()->timeout($timeout);

            /** @var Response $response */
            $response = $method === 'POST'
                ? $pending->asJson()->post($url, $body ?? [])
                : $pending->get($url);
        } catch (Throwable $e) {
            // Jangan pernah meneruskan pesan exception HTTP mentah: URL Shop API
            // memuat access_token. Cukup laporkan kegagalan jaringan yang aman.
            throw new MarketplaceApiException(
                $this->code(),
                $action,
                'Tidak dapat terhubung ke Shopee Open Platform. Coba lagi beberapa saat lagi.',
                'network_error',
                previous: $e,
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new MarketplaceApiException(
                $this->code(),
                $action,
                'Respons Shopee tidak dapat dibaca.',
                'invalid_response',
                httpStatus: $response->status(),
            );
        }

        $error = trim((string) ($json['error'] ?? ''));
        $requestId = $this->stringOrNull($json['request_id'] ?? null);

        if ($response->failed() || $error !== '') {
            $rawMessage = (string) ($json['message'] ?? $json['msg'] ?? '');
            $errorCode = $error !== '' ? $error : 'http_'.$response->status();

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

        return $json;
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function mapShopInfo(string $shopId, array $info): ShopData
    {
        $expireTime = $info['expire_time'] ?? null;
        $authorizationExpiresAt = is_numeric($expireTime) && (int) $expireTime > 0
            ? Carbon::createFromTimestamp((int) $expireTime)
            : null;

        $sellerType = null;
        if (array_key_exists('is_cb', $info)) {
            $sellerType = (bool) $info['is_cb'] ? 'CROSS_BORDER' : 'LOCAL';
        }

        return new ShopData(
            externalId: $shopId,
            name: trim((string) ($info['shop_name'] ?? '')) ?: 'Shopee Shop '.$shopId,
            region: $this->stringOrNull($info['region'] ?? null),
            currency: $this->stringOrNull($info['currency'] ?? null),
            sellerType: $sellerType,
            authorizationExpiresAt: $authorizationExpiresAt,
            metadata: array_filter([
                'shop_status' => $this->stringOrNull($info['status'] ?? null),
                'is_cb' => isset($info['is_cb']) ? (bool) $info['is_cb'] : null,
                'is_sip' => isset($info['is_sip']) ? (bool) $info['is_sip'] : null,
                'merchant_id' => $this->stringOrNull($info['merchant_id'] ?? null),
            ], fn ($value) => $value !== null),
        );
    }

    private function numericId(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $string = trim((string) $value);

        return ctype_digit($string) && (int) $string > 0 ? $string : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        return (string) $value;
    }

    private function partnerId(): string
    {
        return trim((string) ($this->config['partner_id'] ?? ''));
    }

    private function partnerKey(): string
    {
        return trim((string) ($this->config['partner_key'] ?? ''));
    }

    private function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function isAuthError(string $errorCode, string $rawMessage): bool
    {
        $haystack = strtolower($errorCode.' '.$rawMessage);

        foreach (['auth', 'token', 'expired', 'unauthorized', 'invalid refresh', 'wrong sign', 'partner_key', 'permission'] as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function friendlyError(string $errorCode, string $rawMessage): string
    {
        $normalized = strtolower($errorCode);
        $haystack = strtolower($errorCode.' '.$rawMessage);
        $detail = trim(preg_replace('/\s+/', ' ', strip_tags($rawMessage)) ?? '');
        $detail = mb_substr($detail, 0, 140);

        if (str_contains($haystack, 'price_ratio')) {
            return 'Rasio harga variasi melebihi batas Shopee (maksimal 5x antara variasi termahal dan termurah, termasuk harga promo). Samakan rentang harga variasi atau pecah produk menjadi beberapa listing, lalu coba lagi.';
        }

        $message = match (true) {
            str_contains($normalized, 'rate') || str_contains($normalized, 'limit') => 'Terlalu banyak permintaan ke Shopee. Tunggu beberapa saat, lalu coba lagi.',
            str_contains($normalized, 'auth') || str_contains($normalized, 'sign') || str_contains($normalized, 'partner') => 'Sesi toko Shopee tidak valid atau sudah berakhir. Hubungkan ulang toko Shopee, lalu coba lagi.',
            str_contains($haystack, 'not found') || str_contains($haystack, 'not_found') => 'Data produk atau variasi tidak ditemukan di Shopee. Tarik ulang data produk, lalu coba lagi.',
            str_contains($haystack, 'image') => 'Gambar produk ditolak Shopee. Periksa format dan ukuran gambar, lalu coba lagi.',
            str_contains($haystack, 'stock') => 'Stok produk ditolak Shopee. Periksa jumlah stok variasi, lalu coba lagi.',
            str_contains($haystack, 'category') => 'Kategori produk ditolak Shopee. Periksa kategori produk, lalu coba lagi.',
            str_contains($haystack, 'price') => 'Harga produk ditolak Shopee. Periksa harga dan harga promo, lalu coba lagi.',
            str_contains($normalized, 'param') || str_contains($haystack, 'invalid') || str_contains($haystack, 'required') => 'Data produk belum sesuai ketentuan Shopee. Periksa nama, deskripsi, dan isian produk, lalu coba lagi.',
            str_contains($normalized, 'server') || str_contains($normalized, 'network') => 'Shopee sedang mengalami gangguan. Coba lagi beberapa saat lagi.',
            default => 'Shopee menolak permintaan. Periksa data produk, lalu coba lagi.',
        };

        if ($detail !== '' && ! str_contains(strtolower($message), strtolower($detail))) {
            $message .= ' Detail: '.$detail;
        }

        return $message;
    }
}
