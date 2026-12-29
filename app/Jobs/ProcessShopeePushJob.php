<?php

namespace App\Jobs;

use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\SyncLogger;
use App\Services\Shopee\ShopeeLogisticsService;
use App\Services\Shopee\ShopeeOrderService;
use App\Services\Shopee\ShopeeProductService;
use App\Services\Shopee\ShopeePushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Mengambil data terbaru dari Shopee setelah Push Mechanism diterima.
 * Push hanya memberi tahu bahwa ada perubahan; data selalu ditarik lewat API.
 */
class ProcessShopeePushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly int $shopId,
        public readonly int $eventCode,
        public readonly array $data = [],
    ) {}

    public function handle(
        ShopeeOrderService $orders,
        ShopeeProductService $products,
        ShopeeLogisticsService $logistics,
        ShopeePushService $push,
        SyncLogger $logger,
    ): void {
        $shop = Shop::query()->with(['marketplace', 'connection'])->find($this->shopId);

        if (! $shop || ! $shop->supportsCommerceSync()) {
            return;
        }

        $label = $push->eventLabel($this->eventCode);
        $orderSn = $this->orderSn();

        try {
            $summary = match ($this->eventCode) {
                1 => ['metadata' => 'dilewati'],
                2 => $this->handleDeauthorization($shop),
                3 => $this->handleOrder($shop, $orders),
                4 => $this->handleTracking($shop, $orders, $logistics),
                8, 9 => ['products' => $products->syncProducts($shop)['saved'] ?? 0],
                default => [],
            };

            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'push.process',
                SyncLog::STATUS_SUCCESS,
                'Sinkronisasi dari push Shopee ('.$label.') selesai.',
                [
                    'event' => $label,
                    'event_code' => $this->eventCode,
                    'order_sn' => $orderSn,
                    'summary' => $summary,
                ],
                shop: $shop,
                connection: $shop->connection,
            );
        } catch (MarketplaceApiException $e) {
            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'push.process',
                SyncLog::STATUS_ERROR,
                $e->getMessage(),
                [
                    'event' => $label,
                    'event_code' => $this->eventCode,
                    'order_sn' => $orderSn,
                ] + $e->safeContext(),
                shop: $shop,
                connection: $shop->connection,
                errorCode: $e->errorCode,
                requestId: $e->requestId,
            );
        } catch (Throwable $e) {
            report($e);

            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'push.process',
                SyncLog::STATUS_ERROR,
                'Terjadi kesalahan tak terduga saat memproses push Shopee ('.$label.').',
                [
                    'event' => $label,
                    'event_code' => $this->eventCode,
                    'order_sn' => $orderSn,
                    'exception' => $e::class,
                ],
                shop: $shop,
                connection: $shop->connection,
                errorCode: 'unexpected_error',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function handleOrder(Shop $shop, ShopeeOrderService $orders): array
    {
        $orderSn = $this->orderSn();

        if ($orderSn !== null) {
            $order = $orders->syncOrderBySn($shop, $orderSn);

            return ['order_sn' => $orderSn, 'found' => $order !== null];
        }

        return $orders->syncOrders($shop);
    }

    /**
     * @return array<string, mixed>
     */
    private function handleTracking(Shop $shop, ShopeeOrderService $orders, ShopeeLogisticsService $logistics): array
    {
        $orderSn = $this->orderSn();

        if ($orderSn !== null) {
            $orders->syncOrderBySn($shop, $orderSn);
        }

        return ['order_sn' => $orderSn] + $logistics->syncTracking($shop, 10);
    }

    /**
     * @return array<string, mixed>
     */
    private function handleDeauthorization(Shop $shop): array
    {
        $shop->forceFill([
            'status' => Shop::STATUS_DISCONNECTED,
            'last_error' => 'Otorisasi toko dicabut di Shopee.',
        ])->save();

        if ($shop->connection) {
            $shop->connection->forceFill([
                'status' => \App\Models\MarketplaceConnection::STATUS_DISCONNECTED,
            ])->save();
        }

        return ['status' => Shop::STATUS_DISCONNECTED];
    }

    private function orderSn(): ?string
    {
        foreach (['ordersn', 'order_sn'] as $key) {
            $value = $this->data[$key] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        foreach ((array) ($this->data['order_sn_list'] ?? $this->data['ordersn_list'] ?? []) as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }
}
