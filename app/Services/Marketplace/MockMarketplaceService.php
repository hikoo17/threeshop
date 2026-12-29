<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Models\Shop;
use App\Services\Marketplace\Contracts\MarketplaceDriver;
use App\Services\Marketplace\Data\AuthorizationResult;
use App\Services\Marketplace\Data\ShopData;
use App\Services\Marketplace\Data\TokenSet;
use Illuminate\Support\Str;

/**
 * Driver SIMULASI untuk pengembangan lokal.
 *
 * Tidak pernah memanggil API Shopee/TikTok. Semua data (toko, token) adalah
 * fiktif. Hanya boleh dipakai bila flag mock aktif DAN environment bukan
 * production (lihat MarketplaceManager::isMockEnabled()).
 */
class MockMarketplaceService implements MarketplaceDriver
{
    /**
     * Katalog toko simulasi per marketplace.
     *
     * @var array<string, array<string, array{name: string, code: string, region: string, currency: string, seller_type: string}>>
     */
    public const CATALOG = [
        Marketplace::CODE_SHOPEE => [
            'shopee-a' => ['name' => 'Toko A (Simulasi)', 'code' => 'SIM-SHP-A', 'region' => 'ID', 'currency' => 'IDR', 'seller_type' => 'LOCAL'],
            'shopee-b' => ['name' => 'Toko B (Simulasi)', 'code' => 'SIM-SHP-B', 'region' => 'MY', 'currency' => 'MYR', 'seller_type' => 'CROSS_BORDER'],
            'shopee-c' => ['name' => 'Toko C (Simulasi)', 'code' => 'SIM-SHP-C', 'region' => 'SG', 'currency' => 'SGD', 'seller_type' => 'CROSS_BORDER'],
        ],
        Marketplace::CODE_TIKTOK => [
            'tiktok-a' => ['name' => 'Toko A (Simulasi)', 'code' => 'SIM-TTS-A', 'region' => 'ID', 'currency' => 'IDR', 'seller_type' => 'LOCAL'],
            'tiktok-b' => ['name' => 'Toko B (Simulasi)', 'code' => 'SIM-TTS-B', 'region' => 'MY', 'currency' => 'MYR', 'seller_type' => 'CROSS_BORDER'],
            'tiktok-c' => ['name' => 'Toko C (Simulasi)', 'code' => 'SIM-TTS-C', 'region' => 'SG', 'currency' => 'SGD', 'seller_type' => 'CROSS_BORDER'],
        ],
    ];

    /**
     * Akun eksternal fiktif yang stabil per marketplace, sehingga otorisasi
     * ulang oleh user yang sama memakai koneksi yang sama.
     *
     * @var array<string, array{id: string, name: string, account_type: string}>
     */
    public const ACCOUNTS = [
        Marketplace::CODE_SHOPEE => ['id' => 'mock-shopee-account-001', 'name' => 'Akun Simulasi Shopee', 'account_type' => 'mock_account'],
        Marketplace::CODE_TIKTOK => ['id' => 'mock-tiktok-seller-001', 'name' => 'Seller Simulasi TikTok Shop', 'account_type' => 'mock_seller'],
    ];

    public function __construct(private readonly string $marketplaceCode) {}

    public function code(): string
    {
        return $this->marketplaceCode;
    }

    public function isMock(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public function missingConfiguration(): array
    {
        return [];
    }

    public function authorizationUrl(string $state): string
    {
        return route('mock.consent', [
            'marketplace' => $this->marketplaceCode,
            'state' => $state,
        ]);
    }

    /**
     * @param  array<string, mixed>  $callbackParams
     * @param  array<string, mixed>  $statePayload
     */
    public function exchangeCode(string $code, array $callbackParams, array $statePayload = []): AuthorizationResult
    {
        $catalog = self::catalog($this->marketplaceCode);
        $selected = $statePayload['mock_shops'] ?? [];

        if (! is_array($selected)) {
            $selected = [];
        }

        $shops = [];

        foreach (array_values(array_unique($selected)) as $shopId) {
            if (is_string($shopId) && isset($catalog[$shopId])) {
                $shops[] = $this->toShopData($shopId, $catalog[$shopId]);
            }
        }

        if ($shops === []) {
            throw new MarketplaceApiException(
                $this->marketplaceCode,
                'exchange_code',
                'Tidak ada toko simulasi yang dipilih. Ulangi proses koneksi simulasi.',
                'empty_shop_list',
            );
        }

        $account = self::account($this->marketplaceCode);
        $now = now();

        $token = new TokenSet(
            accessToken: 'mock-'.$this->marketplaceCode.'-access-'.Str::random(40),
            refreshToken: 'mock-'.$this->marketplaceCode.'-refresh-'.Str::random(40),
            accessTokenExpiresAt: $now->copy()->addSeconds($this->accessTokenLifetimeSeconds()),
            refreshTokenExpiresAt: $now->copy()->addDays(30),
            scopes: ['mock'],
            tokenType: 'Bearer',
            refreshedAt: $now->copy(),
        );

        return new AuthorizationResult(
            token: $token,
            accountType: $account['account_type'],
            externalAccountId: $account['id'],
            accountName: $account['name'],
            shops: $shops,
            metadata: [
                'mock' => true,
                'environment' => 'simulation',
            ],
        );
    }

    public function refreshToken(OAuthToken $token, MarketplaceConnection $connection): TokenSet
    {
        $now = now();

        return new TokenSet(
            accessToken: 'mock-'.$this->marketplaceCode.'-access-'.Str::random(40),
            refreshToken: 'mock-'.$this->marketplaceCode.'-refresh-'.Str::random(40),
            accessTokenExpiresAt: $now->copy()->addSeconds($this->accessTokenLifetimeSeconds()),
            refreshTokenExpiresAt: $now->copy()->addDays(30),
            scopes: $token->scopes ?? ['mock'],
            tokenType: 'Bearer',
            refreshedAt: $now->copy(),
        );
    }

    /**
     * @return list<ShopData>
     */
    public function fetchShops(OAuthToken $token, MarketplaceConnection $connection): array
    {
        $catalog = self::catalog($this->marketplaceCode);
        $result = [];

        foreach ($connection->shops()->where('status', '!=', Shop::STATUS_DISCONNECTED)->orderBy('id')->get() as $shop) {
            $entry = $catalog[$shop->external_shop_id] ?? [
                'name' => $shop->name,
                'code' => $shop->code ?? 'SIM-'.$shop->external_shop_id,
                'region' => $shop->region ?? 'ID',
                'currency' => $shop->currency ?? 'IDR',
                'seller_type' => $shop->seller_type ?? 'LOCAL',
            ];

            $result[] = $this->toShopData($shop->external_shop_id, $entry);
        }

        return $result;
    }

    public function refreshLeadMinutes(): int
    {
        return $this->marketplaceCode === Marketplace::CODE_SHOPEE ? 30 : 24 * 60;
    }

    /**
     * @return array<string, array{name: string, code: string, region: string, currency: string, seller_type: string}>
     */
    public static function catalog(string $marketplaceCode): array
    {
        return self::CATALOG[$marketplaceCode] ?? [];
    }

    /**
     * @return array{id: string, name: string, account_type: string}
     */
    public static function account(string $marketplaceCode): array
    {
        return self::ACCOUNTS[$marketplaceCode] ?? [
            'id' => 'mock-'.$marketplaceCode.'-account-001',
            'name' => 'Akun Simulasi '.ucfirst($marketplaceCode),
            'account_type' => 'mock_account',
        ];
    }

    private function accessTokenLifetimeSeconds(): int
    {
        // Shopee asli: 4 jam. TikTok asli: 7 hari.
        return $this->marketplaceCode === Marketplace::CODE_SHOPEE ? 4 * 3600 : 7 * 24 * 3600;
    }

    /**
     * @param  array{name: string, code: string, region: string, currency: string, seller_type: string}  $entry
     */
    private function toShopData(string $shopId, array $entry): ShopData
    {
        return new ShopData(
            externalId: $shopId,
            name: $entry['name'],
            code: $entry['code'],
            region: $entry['region'],
            currency: $entry['currency'],
            sellerType: $entry['seller_type'],
            shopCipher: 'mock-cipher-'.$shopId,
            authorizationExpiresAt: now()->addDays(30),
            metadata: [
                'mock' => true,
                'catalog_id' => $shopId,
            ],
        );
    }
}
