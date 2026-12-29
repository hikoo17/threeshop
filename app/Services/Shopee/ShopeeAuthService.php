<?php

namespace App\Services\Shopee;

use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\MarketplaceManager;

/**
 * Akses token Shopee untuk request data per toko.
 *
 * Setiap toko memakai koneksi & token miliknya sendiri (shop context). Bila
 * access token sudah masuk masa refresh (lead time Shopee 30 menit), token
 * diperbarui otomatis lewat ConnectionManager sebelum request dikirim.
 */
class ShopeeAuthService
{
    public function __construct(
        private readonly ConnectionManager $connections,
        private readonly MarketplaceManager $manager,
    ) {}

    public function connection(Shop $shop): MarketplaceConnection
    {
        $connection = $shop->relationLoaded('connection') ? $shop->getRelation('connection') : $shop->connection()->first();

        if (! $connection) {
            throw new MarketplaceApiException('shopee', 'auth', 'Koneksi Shopee untuk toko ini tidak ditemukan. Hubungkan ulang toko.', 'connection_missing', requiresReauth: true);
        }

        return $connection;
    }

    public function accessToken(Shop $shop): string
    {
        $connection = $this->connection($shop);
        $connection->loadMissing('token', 'marketplace');

        if ($connection->status === MarketplaceConnection::STATUS_DISCONNECTED) {
            throw new MarketplaceApiException('shopee', 'auth', 'Koneksi toko sudah terputus. Hubungkan ulang toko untuk melanjutkan sinkronisasi.', 'connection_disconnected');
        }

        $token = $connection->token;

        if (! $token) {
            throw new MarketplaceApiException('shopee', 'auth', 'Token Shopee untuk toko ini tidak tersedia. Hubungkan ulang toko.', 'token_missing', requiresReauth: true);
        }

        $leadMinutes = $this->manager->driver('shopee', false)->refreshLeadMinutes();

        if ($token->needsRefresh($leadMinutes)) {
            // force=false: hanya refresh bila memang masuk masa refresh.
            $this->connections->refreshConnection($connection, false);
            $connection->refresh()->load('token');
            $token = $connection->token;
        }

        if (! $token || blank($token->access_token)) {
            throw new MarketplaceApiException('shopee', 'auth', 'Token Shopee tidak tersedia setelah pembaruan. Hubungkan ulang toko.', 'token_missing', requiresReauth: true);
        }

        return (string) $token->access_token;
    }

    /**
     * Refresh paksa (dipakai bila API menolak access token sebelum jadwal).
     */
    public function forceRefresh(Shop $shop): void
    {
        $connection = $this->connection($shop);
        $this->connections->refreshConnection($connection, true);
    }
}
