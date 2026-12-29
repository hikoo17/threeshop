<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace;
use App\Services\Marketplace\Contracts\MarketplaceDriver;
use InvalidArgumentException;

/**
 * Titik masuk tunggal untuk memilih driver marketplace (asli atau simulasi).
 * Shopee dan TikTok punya service + algoritma signature yang terpisah total.
 */
class MarketplaceManager
{
    /**
     * @var list<string>
     */
    public const SUPPORTED = [
        Marketplace::CODE_SHOPEE,
        Marketplace::CODE_TIKTOK,
    ];

    public function supports(string $code): bool
    {
        return in_array($code, self::SUPPORTED, true);
    }

    public function driver(string $code, bool $mock = false): MarketplaceDriver
    {
        if (! $this->supports($code)) {
            throw new InvalidArgumentException("Marketplace [{$code}] tidak didukung.");
        }

        if ($mock) {
            return new MockMarketplaceService($code);
        }

        return match ($code) {
            Marketplace::CODE_SHOPEE => new ShopeeService((array) config('services.shopee', [])),
            Marketplace::CODE_TIKTOK => new TikTokShopService((array) config('services.tiktok', [])),
        };
    }

    /**
     * Mock hanya boleh aktif bila flag env true DAN environment bukan production.
     */
    public function isMockEnabled(string $code): bool
    {
        if (! $this->supports($code) || app()->environment('production')) {
            return false;
        }

        return (bool) config("services.{$code}.mock_enabled", false);
    }

    /**
     * @return list<string>
     */
    public function missingConfiguration(string $code): array
    {
        if (! $this->supports($code)) {
            return [];
        }

        return $this->driver($code)->missingConfiguration();
    }

    public function label(string $code): string
    {
        return Marketplace::CODE_LABELS[$code] ?? ucfirst($code);
    }

    /**
     * @return array<string, array{name: string, code: string, region: string, currency: string, seller_type: string}>
     */
    public function catalog(string $code): array
    {
        return MockMarketplaceService::catalog($code);
    }

    public function mockAccountName(string $code): string
    {
        return MockMarketplaceService::account($code)['name'];
    }
}
