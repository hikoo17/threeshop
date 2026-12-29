<?php

namespace App\Services\Marketplace\Contracts;

use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Services\Marketplace\Data\AuthorizationResult;
use App\Services\Marketplace\Data\ShopData;
use App\Services\Marketplace\Data\TokenSet;

interface MarketplaceDriver
{
    /**
     * Kode marketplace: shopee | tiktok.
     */
    public function code(): string;

    public function isMock(): bool;

    /**
     * Nama environment variable yang belum diisi (kosong jika siap).
     *
     * @return list<string>
     */
    public function missingConfiguration(): array;

    /**
     * URL otorisasi marketplace (atau halaman consent internal untuk mock).
     */
    public function authorizationUrl(string $state): string;

    /**
     * Tukar authorization code menjadi token DAN ambil daftar toko yang
     * diotorisasi. Tidak ada koneksi yang disimpan sebelum ini berhasil.
     *
     * @param  array<string, mixed>  $callbackParams
     * @param  array<string, mixed>  $statePayload
     */
    public function exchangeCode(string $code, array $callbackParams, array $statePayload = []): AuthorizationResult;

    /**
     * Rotasi access token + refresh token.
     */
    public function refreshToken(OAuthToken $token, MarketplaceConnection $connection): TokenSet;

    /**
     * Ambil ulang metadata toko yang sudah terhubung (sinkronisasi).
     *
     * @return list<ShopData>
     */
    public function fetchShops(OAuthToken $token, MarketplaceConnection $connection): array;

    /**
     * Refresh token lebih awal sebelum access token kedaluwarsa.
     */
    public function refreshLeadMinutes(): int;
}
