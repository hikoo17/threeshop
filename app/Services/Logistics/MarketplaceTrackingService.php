<?php

namespace App\Services\Logistics;

use App\Models\MarketplaceTrackingSyncLog;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Shopee\ShopeeLogisticsService;
use App\Services\TikTok\TikTokLogisticsService;
use App\Support\OrderStatus;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orkestrasi sinkronisasi logistik per toko:
 * 1. ambil tracking terbaru dari marketplace (memakai service existing),
 * 2. proses order -> shipments / shipment_tracking_events / lokasi,
 * 3. sinkronisasi data retur,
 * 4. evaluasi alert.
 */
class MarketplaceTrackingService
{
    public function __construct(
        private readonly ShopeeLogisticsService $shopee,
        private readonly TikTokLogisticsService $tiktok,
        private readonly TrackingEventProcessor $processor,
        private readonly ReturnTrackingService $returns,
        private readonly AlertDetectionService $alerts,
    ) {}

    /**
     * @return array{shops:int, shipments_checked:int, shipments_updated:int, events_added:int, returns_checked:int, alerts_created:int, errors:list<string>}
     */
    public function syncUser(User $user): array
    {
        $shops = Shop::query()
            ->ownedBy($user->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->with('marketplace')
            ->get();

        $summary = [
            'shops' => 0,
            'shipments_checked' => 0,
            'shipments_updated' => 0,
            'events_added' => 0,
            'returns_checked' => 0,
            'alerts_created' => 0,
            'errors' => [],
        ];

        foreach ($shops as $shop) {
            if (! in_array($shop->marketplace?->code, ['shopee', 'tiktok'], true)) {
                continue;
            }

            $result = $this->syncShop($shop, $user->id);
            $summary['shops']++;
            $summary['shipments_checked'] += $result['shipments_checked'];
            $summary['shipments_updated'] += $result['shipments_updated'];
            $summary['events_added'] += $result['events_added'];
            $summary['returns_checked'] += $result['returns_checked'];
            $summary['alerts_created'] += $result['alerts_created'];
            $summary['errors'] = array_merge($summary['errors'], $result['errors']);
        }

        return $summary;
    }

    /**
     * @return array{shipments_checked:int, shipments_updated:int, events_added:int, returns_checked:int, alerts_created:int, errors:list<string>}
     */
    public function syncShop(Shop $shop, ?int $actorUserId = null): array
    {
        $shop->loadMissing('marketplace');
        $userId = (int) $shop->user_id;

        $log = MarketplaceTrackingSyncLog::query()->create([
            'user_id' => $userId,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'status' => 'running',
            'started_at' => now(),
        ]);

        $errors = [];
        $checked = 0;
        $updated = 0;
        $eventsAdded = 0;
        $returnsChecked = 0;
        $alertsCreated = 0;

        try {
            $code = $shop->marketplace?->code;

            try {
                if ($shop->supportsCommerceSync()) {
                    $this->shopee->syncTracking($shop);
                } elseif (! $shop->is_mock && $code === 'tiktok') {
                    $this->tiktok->syncTracking($shop);
                }
            } catch (MarketplaceApiException $e) {
                $errors[] = $e->getMessage();
                Log::warning('logistics.tracking_fetch_failed', [
                    'shop_id' => $shop->id,
                    'code' => $e->errorCode,
                ]);

                if ($e->requiresReauth) {
                    $shop->forceFill(['status' => Shop::STATUS_NEEDS_REAUTH, 'last_error' => $e->getMessage()])->save();
                }
            } catch (Throwable $e) {
                report($e);
                $errors[] = 'Terjadi kesalahan tak terduga saat mengambil tracking dari marketplace.';
            }

            $orders = Order::query()
                ->where('shop_id', $shop->id)
                ->where(function ($query) {
                    $query->whereNotNull('tracking_number')->where('tracking_number', '!=', '')
                        ->orWhereNotNull('logistics_status')->where('logistics_status', '!=', '')
                        ->orWhereIn('status', OrderStatus::SHIPPING_STATUSES);
                })
                ->with(['shop.marketplace', 'trackingEvents'])
                ->cursor();

            foreach ($orders as $order) {
                $checked++;

                try {
                    $result = $this->processor->syncOrder($order);

                    if ($result !== null) {
                        $updated++;
                        $eventsAdded += $result['events_added'];
                    }
                } catch (Throwable $e) {
                    report($e);
                    $errors[] = 'Gagal memproses shipment untuk pesanan '.$order->external_order_id.'.';
                }
            }

            try {
                $returnResult = $this->returns->syncFromOrders($userId, $shop->id);
                $returnsChecked = $returnResult['checked'];
            } catch (Throwable $e) {
                report($e);
                $errors[] = 'Gagal memproses data retur.';
            }

            try {
                $alertsCreated = $this->alerts->evaluateUser($userId);
            } catch (Throwable $e) {
                report($e);
                $errors[] = 'Gagal mengevaluasi alert.';
            }

            $log->fill([
                'status' => $errors === [] ? 'success' : 'partial',
                'shipments_checked' => $checked,
                'shipments_updated' => $updated,
                'events_added' => $eventsAdded,
                'returns_checked' => $returnsChecked,
                'alerts_created' => $alertsCreated,
                'message' => $errors === [] ? 'Sinkronisasi logistik selesai.' : implode(' ', array_slice($errors, 0, 3)),
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            report($e);
            $errors[] = 'Sinkronisasi logistik gagal.';

            $log->fill([
                'status' => 'error',
                'error_code' => 'unexpected_error',
                'message' => mb_substr($e->getMessage(), 0, 240),
                'finished_at' => now(),
            ])->save();
        }

        return [
            'shipments_checked' => $checked,
            'shipments_updated' => $updated,
            'events_added' => $eventsAdded,
            'returns_checked' => $returnsChecked,
            'alerts_created' => $alertsCreated,
            'errors' => $errors,
        ];
    }
}
