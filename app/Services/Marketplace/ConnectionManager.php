<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\OAuthState;
use App\Models\OAuthToken;
use App\Models\Shop;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\Marketplace\Data\AuthorizationResult;
use App\Services\Marketplace\Data\ShopData;
use App\Services\Marketplace\Data\TokenSet;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orkestrasi siklus hidup koneksi marketplace:
 * begin (state + URL otorisasi) -> complete (callback -> token -> persist)
 * -> refresh token -> sinkronisasi toko -> disconnect lokal.
 *
 * Semua kegagalan dicatat ke sync_logs dengan konteks yang sudah dibersihkan
 * dan tidak pernah memuat token, secret, signature, atau cipher.
 */
class ConnectionManager
{
    public function __construct(
        private readonly MarketplaceManager $manager,
        private readonly OAuthStateManager $states,
        private readonly SyncLogger $logger,
    ) {}

    /**
     * Membuat state baru dan mengembalikan URL otorisasi (eksternal untuk live,
     * halaman consent internal untuk mock).
     */
    public function begin(User $user, Marketplace $marketplace, bool $mock = false): string
    {
        $code = $marketplace->code;

        if (! $marketplace->is_active || ! $this->manager->supports($code)) {
            throw new MarketplaceApiException($code, 'connect', 'Marketplace tidak tersedia atau tidak mendukung OAuth.', 'unsupported_marketplace');
        }

        $useMock = $mock && $this->manager->isMockEnabled($code);

        if ($mock && ! $useMock) {
            throw new MarketplaceApiException($code, 'connect', 'Mode simulasi tidak diaktifkan untuk '.$this->manager->label($code).' di environment ini.', 'mock_disabled');
        }

        $driver = $this->manager->driver($code, $useMock);

        if (! $useMock) {
            $missing = $driver->missingConfiguration();

            if ($missing !== []) {
                throw new MarketplaceApiException(
                    $code,
                    'connect',
                    'Kredensial '.$this->manager->label($code).' belum lengkap: '.implode(', ', $missing).'. Lengkapi variabel tersebut di .env lalu jalankan php artisan config:clear.',
                    'missing_configuration',
                );
            }
        }

        $rawState = $this->states->create($user, $marketplace, $useMock ? 'mock' : 'live');

        $this->logger->log(
            $user,
            $marketplace,
            $useMock ? 'mock.connect' : 'oauth.connect',
            SyncLog::STATUS_INFO,
            $useMock
                ? 'Memulai koneksi simulasi (bukan koneksi nyata).'
                : 'Memulai alur otorisasi OAuth '.$this->manager->label($code).'.',
            ['mode' => $useMock ? 'mock' : 'live'],
        );

        return $driver->authorizationUrl($rawState);
    }

    /**
     * Menyelesaikan callback OAuth: konsumsi state, tukar code menjadi token,
     * lalu simpan koneksi + toko + token dalam satu transaksi database.
     *
     * @param  array<string, mixed>  $callbackParams
     * @return array{connection: MarketplaceConnection, shops: Collection<int, Shop>, is_mock: bool}
     */
    public function complete(string $marketplaceCode, string $rawState, array $callbackParams, ?User $fallbackUser = null): array
    {
        $marketplace = Marketplace::query()->where('code', $marketplaceCode)->first();

        if (! $marketplace) {
            throw new MarketplaceApiException($marketplaceCode, 'callback', 'Marketplace tidak dikenal.', 'unsupported_marketplace');
        }

        $label = $this->manager->label($marketplace->code);
        $rawState = trim($rawState);
        $stateRow = $rawState !== ''
            ? OAuthState::query()->where('state_hash', OAuthStateManager::hash($rawState))->first()
            : null;

        try {
            $state = $this->states->consume($rawState, $marketplace);
        } catch (MarketplaceApiException $e) {
            // Beberapa kanal otorisasi (mis. tombol "Authorize app" pada test
            // account TikTok Shop Partner Center) tidak membawa state buatan
            // aplikasi, sehingga sesi login user dipakai sebagai identitas.
            if ($fallbackUser === null) {
                if ($stateRow) {
                    $this->logger->log(
                        $stateRow->user_id,
                        $marketplace,
                        'oauth.callback',
                        SyncLog::STATUS_ERROR,
                        'Callback OAuth ditolak: state tidak valid, sudah dipakai, atau kedaluwarsa.',
                        ['reason' => 'invalid_state'],
                        errorCode: 'invalid_state',
                    );
                }

                Log::warning('marketplace.oauth.state_rejected', [
                    'marketplace' => $marketplace->code,
                    'reason' => 'invalid_state',
                ]);

                throw $e;
            }

            $state = new OAuthState([
                'user_id' => $fallbackUser->id,
                'marketplace_id' => $marketplace->id,
                'payload' => ['mode' => 'live'],
            ]);
        }

        $user = $fallbackUser ?? $state->user;
        $isMock = $state->isMock();

        try {
            if ($isMock && ! $this->manager->isMockEnabled($marketplace->code)) {
                throw new MarketplaceApiException($marketplace->code, 'callback', 'Mode simulasi tidak diaktifkan untuk '.$label.' di environment ini.', 'mock_disabled');
            }

            $driver = $this->manager->driver($marketplace->code, $isMock);

            if (! $isMock) {
                $missing = $driver->missingConfiguration();

                if ($missing !== []) {
                    throw new MarketplaceApiException($marketplace->code, 'callback', 'Kredensial '.$label.' belum lengkap: '.implode(', ', $missing).'.', 'missing_configuration');
                }
            }

            $authCode = trim((string) ($callbackParams['code'] ?? $callbackParams['auth_code'] ?? ''));
            $errorParam = trim((string) ($callbackParams['error'] ?? $callbackParams['error_code'] ?? ''));

            if ($authCode === 'auth_denied' || $errorParam !== '') {
                // Penjual menolak / membatalkan otorisasi: tidak ada koneksi dibuat.
                throw new MarketplaceApiException($marketplace->code, 'callback', 'Otorisasi '.$label.' dibatalkan atau ditolak oleh penjual. Tidak ada koneksi yang dibuat.', 'authorization_denied');
            }

            if (! $isMock && $authCode === '') {
                throw new MarketplaceApiException($marketplace->code, 'callback', 'Callback '.$label.' tidak memuat authorization code.', 'missing_code');
            }

            try {
                $result = $driver->exchangeCode($isMock ? 'mock' : $authCode, $callbackParams, $state->payload ?? []);
            } catch (MarketplaceApiException $e) {
                throw $e;
            } catch (Throwable $e) {
                Log::error('marketplace.oauth.exchange_unexpected', [
                    'marketplace' => $marketplace->code,
                    'exception' => $e::class,
                ]);

                throw new MarketplaceApiException($marketplace->code, 'exchange_code', 'Terjadi kesalahan tak terduga saat menukar authorization code.', 'unexpected_error', previous: $e);
            }

            $connection = $this->persistAuthorization($user, $marketplace, $result, $isMock);
        } catch (MarketplaceApiException $e) {
            $this->logger->log(
                $user,
                $marketplace,
                'oauth.callback',
                SyncLog::STATUS_ERROR,
                $e->getMessage(),
                $e->safeContext() + ['mode' => $isMock ? 'mock' : 'live'],
                errorCode: $e->errorCode,
                requestId: $e->requestId,
            );

            Log::warning('marketplace.oauth.callback_failed', [
                'marketplace' => $marketplace->code,
                'action' => $e->action,
                'error_code' => $e->errorCode,
                'mock' => $isMock,
            ]);

            throw $e;
        } catch (Throwable $e) {
            $wrapped = new MarketplaceApiException($marketplace->code, 'persist', 'Koneksi berhasil diotorisasi tetapi gagal disimpan. Silakan coba lagi.', 'persist_failed', previous: $e);

            $this->logger->log(
                $user,
                $marketplace,
                'oauth.callback',
                SyncLog::STATUS_ERROR,
                $wrapped->getMessage(),
                $wrapped->safeContext() + ['exception' => $e::class],
                errorCode: 'persist_failed',
            );

            Log::error('marketplace.oauth.persist_failed', [
                'marketplace' => $marketplace->code,
                'exception' => $e::class,
                'db_error' => $e instanceof QueryException ? ($e->errorInfo[2] ?? $e->getMessage()) : null,
                'db_sql' => $e instanceof QueryException ? $e->getSql() : null,
            ]);

            throw $wrapped;
        }

        $shops = $connection->shops()
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->orderBy('name')
            ->get();

        $this->logger->log(
            $user,
            $marketplace,
            $isMock ? 'mock.connect' : 'oauth.callback',
            SyncLog::STATUS_SUCCESS,
            $isMock
                ? 'Koneksi simulasi '.$label.' aktif untuk '.$shops->count().' toko (bukan koneksi nyata; seluruh data fiktif).'
                : 'Koneksi '.$label.' berhasil. '.$shops->count().' toko terhubung.',
            [
                'mode' => $isMock ? 'mock' : 'live',
                'shop_count' => $shops->count(),
                'account_id' => $connection->external_account_id,
                'shop_ids' => $shops->pluck('external_shop_id')->all(),
            ],
            connection: $connection,
        );

        // Setelah koneksi nyata Shopee tersimpan, jadwalkan sinkronisasi data
        // commerce (pesanan, produk, tracking) di background. Toko simulasi
        // tidak pernah disinkronkan dengan data nyata.
        if (! $isMock && $marketplace->code === Marketplace::CODE_SHOPEE) {
            foreach ($shops as $shop) {
                \App\Jobs\SyncShopDataJob::dispatch($shop->id, $user->id);
            }
        }

        if (! $isMock && $marketplace->code === Marketplace::CODE_TIKTOK) {
            foreach ($shops as $shop) {
                \App\Jobs\SyncTikTokDataJob::dispatch($shop->id, $user->id);
            }
        }

        return [
            'connection' => $connection->fresh(['marketplace', 'token', 'shops']),
            'shops' => $shops,
            'is_mock' => $isMock,
        ];
    }

    /**
     * Memperbarui token koneksi. Bila $force false, hanya refresh saat token
     * sudah masuk masa refresh (lead time sesuai marketplace).
     */
    public function refreshConnection(MarketplaceConnection $connection, bool $force = true): void
    {
        $connection->loadMissing('marketplace', 'token');
        $marketplace = $connection->marketplace;
        $token = $connection->token;

        if (! $marketplace || $connection->status === MarketplaceConnection::STATUS_DISCONNECTED) {
            throw new MarketplaceApiException($marketplace?->code ?? 'system', 'refresh_token', 'Koneksi sudah terputus. Hubungkan ulang toko untuk mendapatkan token baru.', 'connection_disconnected');
        }

        $label = $this->manager->label($marketplace->code);
        $driver = $this->manager->driver($marketplace->code, $connection->is_mock);

        if (! $token) {
            $e = new MarketplaceApiException($marketplace->code, 'refresh_token', 'Token '.$label.' tidak ditemukan. Hubungkan ulang toko.', 'token_missing', requiresReauth: true);
            $this->failConnection($connection, $e, 'token.refresh', SyncLog::STATUS_ERROR);

            throw $e;
        }

        if (! $force && ! $token->needsRefresh($driver->refreshLeadMinutes())) {
            return;
        }

        if ($token->refreshTokenExpired()) {
            $e = new MarketplaceApiException($marketplace->code, 'refresh_token', 'Refresh token '.$label.' sudah kedaluwarsa. Hubungkan ulang toko.', 'refresh_token_expired', requiresReauth: true);
            $this->failConnection($connection, $e, 'token.refresh', SyncLog::STATUS_ERROR);

            throw $e;
        }

        try {
            $newToken = $driver->refreshToken($token, $connection);
        } catch (MarketplaceApiException $e) {
            $this->failConnection($connection, $e, 'token.refresh', SyncLog::STATUS_ERROR);

            throw $e;
        } catch (Throwable $e) {
            $wrapped = new MarketplaceApiException($marketplace->code, 'refresh_token', 'Terjadi kesalahan tak terduga saat memperbarui token '.$label.'.', 'unexpected_error', previous: $e);
            $this->failConnection($connection, $wrapped, 'token.refresh', SyncLog::STATUS_ERROR);

            throw $wrapped;
        }

        $applied = DB::transaction(function () use ($connection, $newToken) {
            $fresh = MarketplaceConnection::query()->lockForUpdate()->find($connection->id);

            if (! $fresh || $fresh->status === MarketplaceConnection::STATUS_DISCONNECTED) {
                return false;
            }

            $this->storeToken($fresh, $newToken);
            $fresh->forceFill([
                'status' => MarketplaceConnection::STATUS_CONNECTED,
                'last_error' => null,
            ])->save();

            $fresh->shops()
                ->where('status', Shop::STATUS_NEEDS_REAUTH)
                ->update(['status' => Shop::STATUS_CONNECTED, 'last_error' => null]);

            return true;
        });

        if (! $applied) {
            return;
        }

        $this->logger->log(
            $connection->user_id,
            $marketplace,
            'token.refresh',
            SyncLog::STATUS_SUCCESS,
            'Token '.$label.' berhasil diperbarui.',
            array_merge($newToken->safeSummary(), [
                'mock' => (bool) $connection->is_mock,
                'mode' => $connection->is_mock ? 'mock' : 'live',
            ]),
            connection: $connection,
        );

        $connection->refresh()->load('marketplace', 'token');
    }

    /**
     * Sinkronisasi metadata toko yang SUDAH terhubung pada koneksi ini.
     * Tidak pernah meng-claim toko baru dan tidak menghapus toko yang hilang
     * dari respons marketplace.
     */
    public function syncConnection(MarketplaceConnection $connection): void
    {
        $connection->loadMissing('marketplace', 'token');
        $marketplace = $connection->marketplace;

        if (! $marketplace || $connection->status === MarketplaceConnection::STATUS_DISCONNECTED) {
            throw new MarketplaceApiException($marketplace?->code ?? 'system', 'shop_sync', 'Koneksi sudah terputus.', 'connection_disconnected');
        }

        $label = $this->manager->label($marketplace->code);
        $driver = $this->manager->driver($marketplace->code, $connection->is_mock);
        $token = $connection->token;

        if (! $token || $token->isExpired()) {
            $e = new MarketplaceApiException($marketplace->code, 'shop_sync', 'Token '.$label.' tidak tersedia atau sudah kedaluwarsa. Perbarui token atau hubungkan ulang toko.', 'token_expired', requiresReauth: true);
            $this->failConnection($connection, $e, 'shop.sync', SyncLog::STATUS_ERROR);

            throw $e;
        }

        $activeShopCount = $connection->shops()->where('status', '!=', Shop::STATUS_DISCONNECTED)->count();

        try {
            $fetched = $driver->fetchShops($token, $connection);
        } catch (MarketplaceApiException $e) {
            $this->failConnection($connection, $e, 'shop.sync', SyncLog::STATUS_ERROR);

            throw $e;
        } catch (Throwable $e) {
            $wrapped = new MarketplaceApiException($marketplace->code, 'shop_sync', 'Terjadi kesalahan tak terduga saat menyinkronkan toko '.$label.'.', 'unexpected_error', previous: $e);
            $this->failConnection($connection, $wrapped, 'shop.sync', SyncLog::STATUS_ERROR);

            throw $wrapped;
        }

        if ($fetched === []) {
            if ($activeShopCount > 0) {
                // Jangan pernah menghapus toko hanya karena respons kosong.
                $e = new MarketplaceApiException($marketplace->code, 'shop_sync', $label.' tidak mengembalikan data toko. Data toko yang sudah ada tidak diubah.', 'empty_shop_list');
                $this->failConnection($connection, $e, 'shop.sync', SyncLog::STATUS_ERROR);

                throw $e;
            }

            $this->logger->log($connection->user_id, $marketplace, 'shop.sync', SyncLog::STATUS_INFO, 'Tidak ada toko aktif untuk disinkronkan.', [], connection: $connection);

            return;
        }

        $now = now();

        $updated = DB::transaction(function () use ($connection, $marketplace, $fetched, $now) {
            $count = 0;

            foreach ($fetched as $data) {
                $shop = Shop::query()
                    ->where('marketplace_id', $marketplace->id)
                    ->where('external_shop_id', $data->externalId)
                    ->where('user_id', $connection->user_id)
                    ->where('marketplace_connection_id', $connection->id)
                    ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                    ->lockForUpdate()
                    ->first();

                if (! $shop) {
                    continue;
                }

                $values = [
                    'name' => $data->name,
                    'code' => $data->code,
                    'region' => $data->region,
                    'currency' => $data->currency,
                    'seller_type' => $data->sellerType,
                    'status' => Shop::STATUS_CONNECTED,
                    'last_synced_at' => $now,
                    'last_error' => null,
                    'metadata' => array_merge($shop->metadata ?? [], $data->metadata),
                ];

                if ($data->authorizationExpiresAt !== null) {
                    $values['authorization_expires_at'] = $data->authorizationExpiresAt;
                }

                if ($data->shopCipher !== null) {
                    $values['shop_cipher'] = $data->shopCipher;
                }

                $shop->fill($values)->save();
                $count++;
            }

            $freshConnection = MarketplaceConnection::query()->lockForUpdate()->find($connection->id);

            if ($freshConnection && $freshConnection->status !== MarketplaceConnection::STATUS_DISCONNECTED) {
                $freshConnection->forceFill([
                    'status' => MarketplaceConnection::STATUS_CONNECTED,
                    'last_error' => null,
                    'last_synced_at' => $now,
                ])->save();
            }

            return $count;
        });

        $this->logger->log(
            $connection->user_id,
            $marketplace,
            'shop.sync',
            SyncLog::STATUS_SUCCESS,
            'Sinkronisasi '.$label.' selesai: '.$updated.' dari '.count($fetched).' toko diperbarui.',
            [
                'fetched' => count($fetched),
                'updated' => $updated,
            ],
            connection: $connection,
        );

        $connection->refresh()->load('marketplace', 'token', 'shops');
    }

    /**
     * Memutuskan toko secara LOKAL. Tidak ada API revoke yang terverifikasi,
     * sehingga otorisasi di marketplace tidak ikut dicabut. Bila koneksi tidak
     * punya toko aktif lain, token dihapus dan koneksi ditandai disconnected.
     * Baris toko/koneksi tidak dihapus agar riwayat log tetap utuh.
     */
    public function disconnectShop(Shop $shop, ?int $actorUserId = null): void
    {
        $shop->loadMissing('marketplace', 'connection');
        $marketplace = $shop->marketplace;
        $connection = $shop->connection;
        $connectionDisconnected = false;

        if (! $connection) {
            $shop->forceFill(['status' => Shop::STATUS_DISCONNECTED, 'shop_cipher' => null, 'last_error' => null])->save();
        } else {
            DB::transaction(function () use ($shop, $connection, &$connectionDisconnected) {
                $freshShop = Shop::query()->lockForUpdate()->find($shop->id);

                if (! $freshShop || $freshShop->status === Shop::STATUS_DISCONNECTED) {
                    return;
                }

                $freshShop->forceFill([
                    'status' => Shop::STATUS_DISCONNECTED,
                    'shop_cipher' => null,
                    'last_error' => null,
                ])->save();

                $freshConnection = MarketplaceConnection::query()->lockForUpdate()->find($connection->id);

                if (! $freshConnection) {
                    return;
                }

                $remaining = $freshConnection->shops()
                    ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                    ->count();

                if ($remaining === 0) {
                    $this->disconnectConnectionLocally($freshConnection);
                    $connectionDisconnected = true;
                }
            });
        }

        $shop->refresh();
        $label = $this->manager->label($marketplace?->code ?? '');

        $this->logger->log(
            $actorUserId ?? $shop->user_id,
            $marketplace,
            'shop.disconnect',
            SyncLog::STATUS_SUCCESS,
            'Toko "'.$shop->name.'" diputuskan dari Tutax Commerce. Disconnect bersifat lokal; otorisasi di '.$label.' tidak dicabut otomatis. '
                .($connectionDisconnected ? 'Koneksi marketplace ikut diputus dan token dihapus.' : 'Koneksi marketplace tetap aktif untuk toko lain.'),
            [
                'local_only' => true,
                'connection_disconnected' => $connectionDisconnected,
            ],
            shop: $shop,
            connection: $connection?->fresh(),
        );
    }

    private function persistAuthorization(User $user, Marketplace $marketplace, AuthorizationResult $result, bool $isMock): MarketplaceConnection
    {
        return DB::transaction(function () use ($user, $marketplace, $result, $isMock) {
            $connection = MarketplaceConnection::query()
                ->where('user_id', $user->id)
                ->where('marketplace_id', $marketplace->id)
                ->where('external_account_id', $result->externalAccountId)
                ->lockForUpdate()
                ->first();

            $now = now();

            $connectionData = [
                'name' => $result->accountName,
                'account_type' => $result->accountType,
                'status' => MarketplaceConnection::STATUS_CONNECTED,
                'is_mock' => $isMock,
                'last_synced_at' => $now,
                'last_error' => null,
                'metadata' => array_merge($connection?->metadata ?? [], $result->metadata, [
                    'mode' => $isMock ? 'mock' : 'live',
                ]),
            ];

            if ($connection) {
                $connection->fill($connectionData)->save();
            } else {
                $connection = MarketplaceConnection::query()->create($connectionData + [
                    'user_id' => $user->id,
                    'marketplace_id' => $marketplace->id,
                    'external_account_id' => $result->externalAccountId,
                ]);
            }

            $this->storeToken($connection, $result->token);

            foreach ($result->shops as $data) {
                $this->upsertShop($user, $marketplace, $connection, $data, $isMock, $now);
            }

            return $connection;
        });
    }

    private function upsertShop(User $user, Marketplace $marketplace, MarketplaceConnection $connection, ShopData $data, bool $isMock, Carbon $now): Shop
    {
        $shop = Shop::query()
            ->where('marketplace_id', $marketplace->id)
            ->where('external_shop_id', $data->externalId)
            ->lockForUpdate()
            ->first();

        if ($shop && (int) $shop->user_id !== (int) $user->id && $shop->status !== Shop::STATUS_DISCONNECTED) {
            // Satu akun seller tidak otomatis memberi akses ke toko milik user lain.
            throw new MarketplaceApiException(
                $marketplace->code,
                'authorize',
                'Toko "'.$data->name.'" sudah terhubung ke akun Tutax Commerce lain. Minta pemiliknya memutuskan koneksi terlebih dahulu.',
                'shop_already_claimed',
            );
        }

        $previousConnectionId = $shop?->marketplace_connection_id;

        $values = [
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'name' => $data->name,
            'code' => $data->code,
            'region' => $data->region,
            'currency' => $data->currency,
            'seller_type' => $data->sellerType,
            'shop_cipher' => $data->shopCipher,
            'status' => Shop::STATUS_CONNECTED,
            'is_mock' => $isMock,
            'authorization_expires_at' => $data->authorizationExpiresAt,
            'last_synced_at' => $now,
            'last_error' => null,
            'metadata' => array_merge($shop?->metadata ?? [], $data->metadata, ['mock' => $isMock]),
        ];

        if ($shop) {
            $shop->fill($values)->save();
        } else {
            $shop = Shop::query()->create($values + ['external_shop_id' => $data->externalId]);
        }

        // Toko yang sama dipindahkan ke koneksi baru (mis. otorisasi ulang
        // dengan tipe akun berbeda). Koneksi lama yang kosong diputus lokal.
        if ($previousConnectionId !== null && (int) $previousConnectionId !== (int) $connection->id) {
            $previous = MarketplaceConnection::query()->find($previousConnectionId);

            if ($previous && $previous->shops()->where('status', '!=', Shop::STATUS_DISCONNECTED)->count() === 0) {
                $this->disconnectConnectionLocally($previous);
            }
        }

        return $shop;
    }

    private function storeToken(MarketplaceConnection $connection, TokenSet $token): OAuthToken
    {
        return OAuthToken::query()->updateOrCreate(
            ['marketplace_connection_id' => $connection->id],
            [
                'access_token' => $token->accessToken,
                'refresh_token' => $token->refreshToken,
                'token_type' => $token->tokenType,
                'scopes' => $token->scopes,
                'access_token_expires_at' => $token->accessTokenExpiresAt,
                'refresh_token_expires_at' => $token->refreshTokenExpiresAt,
                'last_refreshed_at' => $token->refreshedAt ?? now(),
            ],
        );
    }

    private function disconnectConnectionLocally(MarketplaceConnection $connection): void
    {
        $connection->token()->delete();
        $connection->forceFill([
            'status' => MarketplaceConnection::STATUS_DISCONNECTED,
            'last_error' => null,
        ])->save();
    }

    /**
     * Menandai koneksi (dan seluruh toko aktifnya untuk kegagalan autentikasi)
     * bermasalah, lalu menulis sync_logs.
     */
    private function failConnection(MarketplaceConnection $connection, MarketplaceApiException $e, string $logType, string $logStatus): void
    {
        $needsReauth = $e->requiresReauth
            || in_array($e->errorCode, ['token_missing', 'refresh_token_expired', 'token_expired'], true);

        $message = Str::limit($e->getMessage(), 480, '…');

        DB::transaction(function () use ($connection, $needsReauth, $message) {
            $fresh = MarketplaceConnection::query()->lockForUpdate()->find($connection->id);

            if (! $fresh || $fresh->status === MarketplaceConnection::STATUS_DISCONNECTED) {
                return;
            }

            $fresh->forceFill([
                'status' => $needsReauth ? MarketplaceConnection::STATUS_NEEDS_REAUTH : MarketplaceConnection::STATUS_ERROR,
                'last_error' => $message,
            ])->save();

            if ($needsReauth) {
                $fresh->shops()
                    ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                    ->update(['status' => Shop::STATUS_NEEDS_REAUTH, 'last_error' => $message]);
            }
        });

        $this->logger->log(
            $connection->user_id,
            $connection->marketplace,
            $logType,
            $logStatus,
            $e->getMessage(),
            $e->safeContext() + ['mock' => (bool) $connection->is_mock],
            connection: $connection,
            errorCode: $e->errorCode,
            requestId: $e->requestId,
        );

        Log::warning('marketplace.connection_failed', [
            'marketplace' => $connection->marketplace?->code,
            'type' => $logType,
            'error_code' => $e->errorCode,
            'requires_reauth' => $needsReauth,
        ]);

        $connection->refresh()->load('marketplace', 'token');
    }
}
