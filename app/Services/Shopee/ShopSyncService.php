<?php

namespace App\Services\Shopee;

use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\SyncLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orkestrasi sinkronisasi data satu toko Shopee:
 * metadata toko -> pesanan -> produk & varian -> tracking pengiriman.
 *
 * - Satu toko diproses pada satu waktu (cache lock per shop) agar scheduler
 *   dan sinkronisasi manual tidak saling tumpang tindih.
 * - Kegagalan satu bagian tidak menghapus data yang sudah tersimpan; bagian
 *   lain tetap dijalankan bila memungkinkan (status "partial").
 * - Data selalu diambil dengan token + shop context milik toko itu sendiri.
 */
class ShopSyncService
{
    public function __construct(
        private readonly ShopeeOrderService $orders,
        private readonly ShopeeProductService $products,
        private readonly ShopeeLogisticsService $logistics,
        private readonly ConnectionManager $connections,
        private readonly SyncLogger $logger,
    ) {}

    /**
     * @return array{status: string, shop_id: int, sections: array<string, array<string, mixed>>, errors: array<string, string>, message: string}
     */
    public function syncShop(Shop $shop, ?int $actorUserId = null, bool $syncMetadata = true): array
    {
        $shop->loadMissing('marketplace');
        $marketplace = $shop->marketplace;
        $code = $marketplace?->code ?? 'shopee';
        $label = $marketplace?->label() ?? 'Shopee';

        if (! $shop->supportsCommerceSync()) {
            throw new MarketplaceApiException(
                $code,
                'data_sync',
                $shop->commerceUnsupportedReason() ?? 'Toko ini belum mendukung sinkronisasi data.',
                'sync_unsupported',
            );
        }

        $lock = Cache::lock('shop-sync:'.$shop->id, 900);

        if (! $lock->get()) {
            return [
                'status' => 'skipped',
                'shop_id' => $shop->id,
                'sections' => [],
                'errors' => [],
                'message' => 'Sinkronisasi toko "'.$shop->name.'" sedang berjalan.',
            ];
        }

        $startedAt = now();
        $actor = $actorUserId ?? $shop->user_id;

        $shop->forceFill([
            'last_sync_status' => 'running',
            'last_sync_error' => null,
        ])->save();

        $sections = [];
        $errors = [];
        $updates = [];
        $abort = false;
        $meta = ['actor' => $actorUserId ? 'manual' : 'system'];

        try {
            if ($syncMetadata && $shop->marketplace_connection_id) {
                $connection = $shop->connection()->with('marketplace')->first();

                if ($connection) {
                    try {
                        $this->connections->syncConnection($connection);
                        $sections['metadata'] = ['status' => 'success'];
                        $updates['last_synced_at'] = now();
                    } catch (MarketplaceApiException $e) {
                        $errors['metadata'] = $e->getMessage();
                        $sections['metadata'] = ['status' => 'error', 'error_code' => $e->errorCode];

                        if ($e->requiresReauth) {
                            $abort = true;
                        }
                    }
                }
            }

            if (! $abort) {
                try {
                    $result = $this->orders->syncOrders($shop);
                    $sections['orders'] = ['status' => 'success'] + $result;
                    $updates['orders_synced_at'] = now();
                    $updates['last_synced_at'] = now();

                    if ($result['truncated']) {
                        $this->logger->log(
                            $shop->user_id,
                            $marketplace,
                            'order.sync',
                            SyncLog::STATUS_WARNING,
                            'Sinkronisasi pesanan '.$shop->name.' mencapai batas aman; sebagian pesanan belum ditarik. Sinkronisasi berikutnya akan melanjutkan.',
                            $result,
                            shop: $shop,
                            connection: $shop->connection,
                        );
                    }
                } catch (MarketplaceApiException $e) {
                    $errors['orders'] = $e->getMessage();
                    $sections['orders'] = ['status' => 'error', 'error_code' => $e->errorCode];
                    $this->logSectionError($shop, $marketplace, 'order.sync', $shop->name, $e, $actor);

                    if ($e->requiresReauth) {
                        $abort = true;
                    }
                } catch (Throwable $e) {
                    $errors['orders'] = 'Terjadi kesalahan tak terduga saat sinkronisasi pesanan.';
                    $sections['orders'] = ['status' => 'error', 'error_code' => 'unexpected_error'];
                    $this->logUnexpected($shop, $marketplace, 'order.sync', $e, $actor);
                }
            }

            if (! $abort) {
                try {
                    $result = $this->products->syncProducts($shop);
                    $sections['products'] = ['status' => 'success'] + $result;
                    $updates['products_synced_at'] = now();
                    $updates['last_synced_at'] = now();

                    if ($result['truncated']) {
                        $this->logger->log(
                            $shop->user_id,
                            $marketplace,
                            'product.sync',
                            SyncLog::STATUS_WARNING,
                            'Sinkronisasi produk '.$shop->name.' mencapai batas aman; sebagian produk belum ditarik.',
                            $result,
                            shop: $shop,
                            connection: $shop->connection,
                        );
                    }
                } catch (MarketplaceApiException $e) {
                    $errors['products'] = $e->getMessage();
                    $sections['products'] = ['status' => 'error', 'error_code' => $e->errorCode];
                    $this->logSectionError($shop, $marketplace, 'product.sync', $shop->name, $e, $actor);

                    if ($e->requiresReauth) {
                        $abort = true;
                    }
                } catch (Throwable $e) {
                    $errors['products'] = 'Terjadi kesalahan tak terduga saat sinkronisasi produk.';
                    $sections['products'] = ['status' => 'error', 'error_code' => 'unexpected_error'];
                    $this->logUnexpected($shop, $marketplace, 'product.sync', $e, $actor);
                }
            }

            if (! $abort) {
                try {
                    $result = $this->logistics->syncTracking($shop);
                    $sections['tracking'] = ['status' => 'success'] + $result;
                    $updates['tracking_synced_at'] = now();
                    $updates['last_synced_at'] = now();
                } catch (MarketplaceApiException $e) {
                    $errors['tracking'] = $e->getMessage();
                    $sections['tracking'] = ['status' => 'error', 'error_code' => $e->errorCode];
                    $this->logSectionError($shop, $marketplace, 'tracking.sync', $shop->name, $e, $actor);
                } catch (Throwable $e) {
                    $errors['tracking'] = 'Terjadi kesalahan tak terduga saat sinkronisasi pengiriman.';
                    $sections['tracking'] = ['status' => 'error', 'error_code' => 'unexpected_error'];
                    $this->logUnexpected($shop, $marketplace, 'tracking.sync', $e, $actor);
                }
            }
        } finally {
            $dataSections = array_intersect_key($sections, array_flip(['orders', 'products', 'tracking']));
            $dataSuccesses = count(array_filter($dataSections, fn ($section) => ($section['status'] ?? '') === 'success'));
            $dataAttempts = count($dataSections);

            $status = match (true) {
                $errors === [] && $dataAttempts === 3 => 'success',
                $dataSuccesses === 0 && $dataAttempts === 0 && ! $abort && $errors === [] => 'success',
                $dataSuccesses > 0 => 'partial',
                default => 'error',
            };

            $updates += [
                'last_sync_status' => $status,
                'last_sync_error' => $errors !== [] ? Str::limit((string) reset($errors), 480, '…') : null,
            ];

            $shop->forceFill($updates)->save();

            $message = match ($status) {
                'success' => 'Sinkronisasi data '.$label.' "'.$shop->name.'" selesai.',
                'partial' => 'Sinkronisasi data '.$label.' "'.$shop->name.'" selesai sebagian; periksa bagian yang gagal.',
                default => 'Sinkronisasi data '.$label.' "'.$shop->name.'" gagal.',
            };

            $this->logger->log(
                $shop->user_id,
                $marketplace,
                'data.sync',
                match ($status) {
                    'success' => SyncLog::STATUS_SUCCESS,
                    'partial' => SyncLog::STATUS_WARNING,
                    default => SyncLog::STATUS_ERROR,
                },
                $message,
                [
                    'actor' => $meta['actor'],
                    'status' => $status,
                    'sections' => array_map(fn ($section) => $section['status'] ?? 'unknown', $sections),
                    'error_parts' => array_keys($errors),
                    'failed_sections' => array_keys($errors),
                    'counts' => [
                        'orders' => $sections['orders']['saved'] ?? null,
                        'products' => $sections['products']['saved'] ?? null,
                        'tracking' => $sections['tracking']['updated'] ?? null,
                    ],
                    'started_at' => $startedAt->toIso8601String(),
                ],
                shop: $shop,
                connection: $shop->connection,
            );

            $lock->release();
        }

        return [
            'status' => $status,
            'shop_id' => $shop->id,
            'sections' => $sections,
            'errors' => $errors,
            'message' => $message,
        ];
    }

    private function logSectionError(Shop $shop, $marketplace, string $type, string $shopName, MarketplaceApiException $e, int $actor): void
    {
        $this->logger->log(
            $shop->user_id,
            $marketplace,
            $type,
            SyncLog::STATUS_ERROR,
            $e->getMessage(),
            [
                'actor' => $actor === $shop->user_id ? 'system' : 'manual',
                'shop' => $shopName,
                'requires_reauth' => $e->requiresReauth,
            ] + $e->safeContext(),
            shop: $shop,
            connection: $shop->connection,
            errorCode: $e->errorCode,
            requestId: $e->requestId,
        );
    }

    private function logUnexpected(Shop $shop, $marketplace, string $type, Throwable $e, int $actor): void
    {
        report($e);

        $this->logger->log(
            $shop->user_id,
            $marketplace,
            $type,
            SyncLog::STATUS_ERROR,
            'Terjadi kesalahan tak terduga saat sinkronisasi data "'.$shop->name.'".',
            [
                'actor' => $actor === $shop->user_id ? 'system' : 'manual',
                'exception' => $e::class,
            ],
            shop: $shop,
            connection: $shop->connection,
            errorCode: 'unexpected_error',
        );
    }
}
