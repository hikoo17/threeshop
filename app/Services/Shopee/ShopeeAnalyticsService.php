<?php

namespace App\Services\Shopee;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shop;
use App\Support\DateRange;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;

/**
 * Agregasi statistik penjualan dari snapshot pesanan/produk Shopee di database.
 * Tidak memanggil API Shopee; dashboard membaca hasil sinkronisasi.
 *
 * Definisi metrik (lihat juga penjelasan di UI):
 * - Nilai pesanan (Total Revenue / Total Sales Value) = Σ orders.total_amount
 *   dari pesanan berstatus sukses penjualan (sudah dibayar, tidak dibatalkan,
 *   tidak return/refund). Ini BUKAN omzet bersih: biaya layanan, komisi, dan
 *   potongan marketplace lain tidak termasuk data order API.
 * - Total Sales = jumlah pesanan yang dihitung sebagai penjualan berhasil.
 * - Total Items Sold = Σ quantity item pada pesanan tersebut.
 * - Average Order Value = Nilai pesanan / Total Sales (dihitung per mata uang).
 * - Total Products / Stock = snapshot terkini hasil sinkronisasi produk,
 *   tidak dibatasi rentang tanggal.
 * - Tanggal pesanan mengikuti order_created_at (waktu dibuat di Shopee).
 */
class ShopeeAnalyticsService
{
    /**
     * @param  list<int>  $shopIds
     * @return array<string, mixed>
     */
    public function overview(int $userId, array $shopIds, DateRange $range, int $lowStockThreshold = 5): array
    {
        $days = $range->days();
        $orderStats = [
            'total' => 0, 'pending' => 0, 'unpaid' => 0, 'ready_to_ship' => 0, 'shipping' => 0,
            'completed' => 0, 'cancelled' => 0, 'return' => 0, 'other' => 0,
        ];
        $productStats = [
            'total' => 0, 'active' => 0, 'inactive' => 0, 'variations' => 0, 'stock' => 0,
            'stock_po' => 0, 'low_stock' => 0, 'out_of_stock' => 0,
        ];

        $emptySales = [
            'revenue_by_currency' => [],
            'by_currency' => [],
            'total_sales' => 0,
            'items_sold' => 0,
            'aov_by_currency' => [],
        ];

        $chart = ['days' => $days, 'currencies' => []];

        if ($shopIds === []) {
            return [
                'orders' => $orderStats,
                'products' => $productStats,
                'sales' => $emptySales,
                'status_distribution' => $this->statusDistribution([]),
                'chart' => $chart,
                'top_products' => collect(),
                'recent_orders' => collect(),
                'stores' => [],
                'has_orders' => false,
                'has_sales' => false,
            ];
        }

        $base = fn () => Order::query()
            ->where('orders.user_id', $userId)
            ->whereIn('orders.shop_id', $shopIds)
            ->whereBetween('orders.order_created_at', [$range->start, $range->end]);

        // ------------------------------------------------------------------
        // Statistik pesanan
        // ------------------------------------------------------------------
        $orderStats['total'] = (clone $base())->count();

        $groupRows = (clone $base())
            ->selectRaw('orders.status_group as grp, COUNT(*) as total')
            ->groupBy('orders.status_group')
            ->pluck('total', 'grp');

        foreach ($groupRows as $group => $count) {
            if (array_key_exists((string) $group, $orderStats) && $group !== 'total') {
                $orderStats[(string) $group] = (int) $count;
            }
        }

        $orderStats['pending'] = (int) ($groupRows['pending'] ?? 0);
        $orderStats['unpaid'] = (int) ($groupRows['unpaid'] ?? 0);
        $orderStats['shipping'] = (int) ($groupRows['shipping'] ?? 0);
        $orderStats['completed'] = (int) ($groupRows['completed'] ?? 0);
        $orderStats['cancelled'] = (int) ($groupRows['cancelled'] ?? 0);
        $orderStats['return'] = (int) ($groupRows['return'] ?? 0);
        $orderStats['other'] = (int) ($groupRows['other'] ?? 0);

        $orderStats['ready_to_ship'] = (clone $base())
            ->where('orders.status', 'READY_TO_SHIP')
            ->count();
        $orderStats['pending'] = max(0, $orderStats['pending'] - $orderStats['ready_to_ship']);

        // ------------------------------------------------------------------
        // Statistik produk (snapshot terkini)
        // ------------------------------------------------------------------
        $productBase = fn () => Product::query()->where('user_id', $userId)->whereIn('shop_id', $shopIds);

        $productStats['total'] = (clone $productBase())->count();
        $productStats['active'] = (clone $productBase())->where('status', Product::STATUS_ACTIVE)->count();
        $productStats['inactive'] = max(0, $productStats['total'] - $productStats['active']);
        $productStats['variations'] = (int) (clone $productBase())->sum('variations_count');
        $productStats['stock'] = (int) (clone $productBase())->sum('stock_available');
        $productStats['stock_po'] = (int) (clone $productBase())->sum('stock_po');
        $productStats['low_stock'] = (clone $productBase())
            ->where('stock_available', '>', 0)
            ->where('stock_available', '<=', max(1, $lowStockThreshold))
            ->count();
        $productStats['out_of_stock'] = (clone $productBase())
            ->where('stock_available', '<=', 0)
            ->where('stock_po', '<=', 0)
            ->count();

        // ------------------------------------------------------------------
        // Statistik penjualan (hanya pesanan yang dihitung sebagai penjualan)
        // ------------------------------------------------------------------
        $salesBase = fn () => (clone $base())->whereIn('orders.status_group', OrderStatus::SALES_GROUPS);

        $currencyRows = (clone $salesBase())
            ->selectRaw("COALESCE(NULLIF(orders.currency, ''), 'N/A') as cur, COUNT(*) as orders_count, COALESCE(SUM(orders.total_amount), 0) as revenue, COALESCE(SUM(orders.items_quantity), 0) as items")
            ->groupBy('cur')
            ->get();

        $byCurrency = [];
        $revenueByCurrency = [];

        foreach ($currencyRows as $row) {
            $cur = (string) $row->cur;
            $ordersCount = (int) $row->orders_count;
            $revenue = round((float) $row->revenue, 2);

            $byCurrency[$cur] = [
                'currency' => $cur,
                'orders' => $ordersCount,
                'revenue' => $revenue,
                'items_sold' => (int) $row->items,
                'aov' => $ordersCount > 0 ? round($revenue / $ordersCount, 2) : 0.0,
            ];
            $revenueByCurrency[$cur] = $revenue;
        }

        ksort($byCurrency);
        ksort($revenueByCurrency);

        $sales = [
            'revenue_by_currency' => $revenueByCurrency,
            'by_currency' => array_values($byCurrency),
            'total_sales' => array_sum(array_column($byCurrency, 'orders')),
            'items_sold' => array_sum(array_column($byCurrency, 'items_sold')),
            'aov_by_currency' => array_map(fn ($row) => $row['aov'], $byCurrency),
        ];

        // ------------------------------------------------------------------
        // Deret harian per mata uang
        // ------------------------------------------------------------------
        $dailyRows = (clone $salesBase())
            ->selectRaw("DATE(orders.order_created_at) as d, COALESCE(NULLIF(orders.currency, ''), 'N/A') as cur, COALESCE(SUM(orders.total_amount), 0) as revenue, COUNT(*) as orders_count")
            ->groupBy('d', 'cur')
            ->get();

        $currencies = array_keys($byCurrency);

        foreach ($currencies as $cur) {
            $chart['currencies'][$cur] = [
                'revenue' => array_fill_keys($days, 0.0),
                'orders' => array_fill_keys($days, 0),
            ];
        }

        foreach ($dailyRows as $row) {
            $day = substr((string) $row->d, 0, 10);
            $cur = (string) $row->cur;

            if (! isset($chart['currencies'][$cur])) {
                $chart['currencies'][$cur] = ['revenue' => array_fill_keys($days, 0.0), 'orders' => array_fill_keys($days, 0)];
            }

            if (array_key_exists($day, $chart['currencies'][$cur]['revenue'])) {
                $chart['currencies'][$cur]['revenue'][$day] = round((float) $row->revenue, 2);
                $chart['currencies'][$cur]['orders'][$day] = (int) $row->orders_count;
            }
        }

        // ------------------------------------------------------------------
        // Produk terlaris
        // ------------------------------------------------------------------
        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.user_id', $userId)
            ->whereIn('orders.shop_id', $shopIds)
            ->whereIn('orders.status_group', OrderStatus::SALES_GROUPS)
            ->whereBetween('orders.order_created_at', [$range->start, $range->end])
            ->selectRaw("order_items.external_item_id, order_items.item_name, order_items.model_name, order_items.sku, COALESCE(NULLIF(order_items.currency, ''), 'N/A') as cur, SUM(order_items.quantity) as qty, SUM(order_items.line_total) as revenue")
            ->groupBy('order_items.external_item_id', 'order_items.item_name', 'order_items.model_name', 'order_items.sku', 'cur')
            ->orderByDesc('qty')
            ->limit(8)
            ->get();

        // ------------------------------------------------------------------
        // Pesanan terbaru
        // ------------------------------------------------------------------
        $recentOrders = (clone $base())
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock', 'items'])
            ->orderByDesc('orders.order_created_at')
            ->limit(8)
            ->get();

        // ------------------------------------------------------------------
        // Performa per toko
        // ------------------------------------------------------------------
        $shops = Shop::query()
            ->whereIn('id', $shopIds)
            ->with('marketplace:id,code,name')
            ->orderBy('name')
            ->get();

        $ordersPerShop = (clone $base())
            ->selectRaw('orders.shop_id, COUNT(*) as total')
            ->groupBy('orders.shop_id')
            ->pluck('total', 'shop_id');

        $salesPerShop = (clone $salesBase())
            ->selectRaw("orders.shop_id, COALESCE(NULLIF(orders.currency, ''), 'N/A') as cur, COUNT(*) as orders_count, COALESCE(SUM(orders.total_amount), 0) as revenue, COALESCE(SUM(orders.items_quantity), 0) as items")
            ->groupBy('orders.shop_id', 'cur')
            ->get();

        $productsPerShop = Product::query()
            ->where('user_id', $userId)
            ->whereIn('shop_id', $shopIds)
            ->selectRaw('shop_id, COUNT(*) as total, COALESCE(SUM(stock_available), 0) as stock')
            ->groupBy('shop_id')
            ->get()
            ->keyBy('shop_id');

        $stores = [];

        foreach ($shops as $shop) {
            $shopSales = $salesPerShop->where('shop_id', $shop->id);
            $revenueByCur = [];

            foreach ($shopSales as $row) {
                $revenueByCur[(string) $row->cur] = round((float) $row->revenue, 2);
            }

            ksort($revenueByCur);

            $stores[] = [
                'shop' => $shop,
                'total_orders' => (int) ($ordersPerShop[$shop->id] ?? 0),
                'sales_orders' => (int) $shopSales->sum('orders_count'),
                'items_sold' => (int) $shopSales->sum('items'),
                'revenue_by_currency' => $revenueByCur,
                'products' => (int) ($productsPerShop[$shop->id]->total ?? 0),
                'stock' => (int) ($productsPerShop[$shop->id]->stock ?? 0),
            ];
        }

        return [
            'orders' => $orderStats,
            'products' => $productStats,
            'sales' => $sales,
            'status_distribution' => $this->statusDistribution($groupRows->all()),
            'chart' => $chart,
            'top_products' => $topProducts,
            'recent_orders' => $recentOrders,
            'stores' => $stores,
            'has_orders' => $orderStats['total'] > 0,
            'has_sales' => $sales['total_sales'] > 0,
        ];
    }

    /**
     * Kelompokkan deret harian menjadi harian / mingguan (mulai Senin) / bulanan.
     *
     * @param  array{days: list<string>, currencies: array<string, array{revenue: array<string, float>, orders: array<string, int>}>}  $chart
     * @return array{labels: array<string, string>, revenue: array<string, array<string, float>>, orders: array<string, array<string, int>>}
     */
    public function aggregate(array $chart, string $bucket = 'day'): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $labels = [];
        $revenue = [];
        $orders = [];

        foreach ($chart['days'] as $day) {
            $date = CarbonImmutable::parse($day, $tz)->locale('id');

            [$key, $label] = match ($bucket) {
                'week' => [$date->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), 'Minggu '.$date->startOfWeek(CarbonImmutable::MONDAY)->translatedFormat('d M')],
                'month' => [$date->format('Y-m'), $date->translatedFormat('M Y')],
                default => [$day, $date->translatedFormat('d M')],
            };

            $labels[$key] ??= $label;
        }

        foreach ($chart['currencies'] as $currency => $series) {
            $revenue[$currency] = array_fill_keys(array_keys($labels), 0.0);
            $orders[$currency] = array_fill_keys(array_keys($labels), 0);
        }

        foreach ($chart['days'] as $day) {
            $date = CarbonImmutable::parse($day, $tz);

            $key = match ($bucket) {
                'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                'month' => $date->format('Y-m'),
                default => $day,
            };

            foreach ($chart['currencies'] as $currency => $series) {
                $revenue[$currency][$key] = round(($revenue[$currency][$key] ?? 0) + (float) ($series['revenue'][$day] ?? 0), 2);
                $orders[$currency][$key] = (int) ($orders[$currency][$key] ?? 0) + (int) ($series['orders'][$day] ?? 0);
            }
        }

        return ['labels' => $labels, 'revenue' => $revenue, 'orders' => $orders];
    }

    /**
     * @param  array<string, int|string>  $groupCounts
     * @return list<array{group: string, label: string, count: int, percent: float}>
     */
    private function statusDistribution(array $groupCounts): array
    {
        $total = array_sum(array_map('intval', $groupCounts));
        $distribution = [];

        foreach (OrderStatus::GROUP_ORDER as $group) {
            $count = (int) ($groupCounts[$group] ?? 0);
            $distribution[] = [
                'group' => $group,
                'label' => OrderStatus::groupLabel($group),
                'count' => $count,
                'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        return $distribution;
    }
}
