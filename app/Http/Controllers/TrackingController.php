<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Logistics\RajaOngkirTrackingService;
use App\Services\Shopee\ShopeeLogisticsService;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TrackingController extends Controller
{
    public function __construct(private readonly RajaOngkirTrackingService $rajaOngkir) {}

    public function index(Request $request, StoreContext $context): View
    {
        $user = $request->user();
        $shopIds = $context->commerceShopIds($request);
        $selectedShop = $context->selectedShop($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'shipping_status' => (string) $request->query('shipping_status', ''),
        ];

        if (! array_key_exists($filters['shipping_status'], ShopeeLogisticsService::FILTERS)) {
            $filters['shipping_status'] = '';
        }

        $base = fn () => Order::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('orders.shop_id', $shopIds))
            ->where(function (Builder $q) {
                $q->whereNotNull('orders.tracking_number')->where('orders.tracking_number', '!=', '')
                    ->orWhereNotNull('orders.logistics_status')->where('orders.logistics_status', '!=', '');
            });

        $query = $base()
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock,region,currency', 'shop.marketplace:id,code,name', 'items'])
            ->withCount('trackingEvents');

        if ($filters['shipping_status'] !== '') {
            $codes = ShopeeLogisticsService::rawCodesFor($filters['shipping_status']);

            if ($filters['shipping_status'] === 'unknown') {
                $allKnown = array_keys(ShopeeLogisticsService::STATUS_MAP);
                $query->where(function (Builder $q) use ($allKnown) {
                    $q->whereNull('orders.logistics_status')->orWhereNotIn('orders.logistics_status', $allKnown);
                });
            } else {
                $query->whereIn('orders.logistics_status', $codes);
            }
        }

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('orders.external_order_id', 'like', $term)
                    ->orWhere('orders.tracking_number', 'like', $term)
                    ->orWhere('orders.shipping_carrier', 'like', $term);
            });
        }

        $shipments = $query->orderByDesc('orders.order_updated_at')->orderByDesc('orders.id')->paginate(20)->withQueryString();

        $shipments->getCollection()->transform(function (Order $order) {
            $order->setAttribute('tracking', ShopeeLogisticsService::normalize($order->logistics_status));

            return $order;
        });

        $statusRows = $base()
            ->selectRaw("orders.logistics_status as raw_status, COUNT(*) as total")
            ->groupBy('orders.logistics_status')
            ->pluck('total', 'raw_status');

        $statusCounts = array_fill_keys(array_keys(ShopeeLogisticsService::FILTERS), 0);

        foreach ($statusRows as $raw => $total) {
            $normalized = ShopeeLogisticsService::normalize($raw !== null ? (string) $raw : null)['normalized'];
            $statusCounts[$normalized] = ($statusCounts[$normalized] ?? 0) + (int) $total;
        }

        return view('tracking.index', [
            'shipments' => $shipments,
            'filters' => $filters,
            'shippingFilters' => ShopeeLogisticsService::FILTERS,
            'statusCounts' => $statusCounts,
            'shopIds' => $shopIds,
            'selectedShop' => $selectedShop,
            'contextShops' => $context->commerceShops($request),
            'filtered' => $filters['q'] !== '' || $filters['shipping_status'] !== '',
        ]);
    }

    public function show(Request $request, int $order): View
    {
        $userId = $request->user()->id;

        $orderModel = Order::query()
            ->ownedBy($userId)
            ->whereHas('shop', fn (Builder $q) => $q->where('user_id', $userId)->where('is_mock', false))
            ->with(['shop.marketplace', 'items', 'trackingEvents' => fn ($q) => $q->orderByDesc('event_time')->orderByDesc('id')])
            ->findOrFail($order);

        $tracking = ShopeeLogisticsService::normalize($orderModel->logistics_status);
        $events = $orderModel->trackingEvents->map(fn ($event) => [
            'event' => $event,
            'status' => ShopeeLogisticsService::normalize($event->logistics_status),
            'source' => is_array($event->raw) ? ($event->raw['source'] ?? null) : null,
        ]);

        if ($tracking['normalized'] === 'unknown' && $orderModel->trackingEvents->isNotEmpty()) {
            $latestStatus = ShopeeLogisticsService::normalize($orderModel->trackingEvents->first()->logistics_status);

            if ($latestStatus['normalized'] !== 'unknown') {
                $tracking = $latestStatus;
            }
        }

        $meta = is_array($orderModel->metadata) ? $orderModel->metadata : [];
        $rajaMeta = is_array($meta['rajaongkir'] ?? null) ? $meta['rajaongkir'] : [];

        return view('tracking.show', [
            'order' => $orderModel,
            'tracking' => $tracking,
            'events' => $events,
            'rajaongkir' => [
                'configured' => $this->rajaOngkir->configured(),
                'courier_code' => $this->rajaOngkir->courierCode($orderModel->shipping_carrier),
                'last_synced_at' => $rajaMeta['fetched_at'] ?? null,
                'status' => $rajaMeta['status'] ?? null,
            ],
        ]);
    }

    public function trackWithRajaOngkir(Request $request, int $order): RedirectResponse
    {
        $userId = $request->user()->id;

        $orderModel = Order::query()
            ->ownedBy($userId)
            ->whereHas('shop', fn (Builder $q) => $q->where('user_id', $userId)->where('is_mock', false))
            ->findOrFail($order);

        $result = $this->rajaOngkir->trackOrder($orderModel);

        return redirect()
            ->route('tracking.show', $orderModel->id)
            ->with($result['ok'] ? 'success' : 'warning', $result['message']);
    }
}
