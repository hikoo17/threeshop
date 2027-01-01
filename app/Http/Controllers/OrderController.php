<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Shop;
use App\Services\Shopee\ShopeeLogisticsService;
use App\Support\DateRange;
use App\Support\OrderStatus;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request, StoreContext $context): View
    {
        $user = $request->user();
        $range = DateRange::fromRequest($request, '30d');
        $shopIds = $context->commerceShopIds($request);
        $selectedShop = $context->selectedShop($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => strtoupper(trim((string) $request->query('status', ''))),
            'group' => strtolower(trim((string) $request->query('group', ''))),
            'sort' => (string) $request->query('sort', 'newest'),
        ];

        if (! isset(OrderStatus::options()[$filters['status']])) {
            $filters['status'] = '';
        }

        if (! array_key_exists($filters['group'], OrderStatus::GROUP_LABELS)) {
            $filters['group'] = '';
        }

        if (! in_array($filters['sort'], ['newest', 'oldest', 'total_desc', 'total_asc'], true)) {
            $filters['sort'] = 'newest';
        }

        $query = Order::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('orders.shop_id', $shopIds))
            ->whereBetween('orders.order_created_at', [$range->start, $range->end])
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock,region,currency', 'shop.marketplace:id,code,name', 'items']);

        if ($filters['status'] !== '') {
            $query->where('orders.status', $filters['status']);
        }

        if ($filters['group'] !== '') {
            $query->where('orders.status_group', $filters['group']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('orders.external_order_id', 'like', $term)
                    ->orWhere('orders.buyer_username', 'like', $term);
            });
        }

        match ($filters['sort']) {
            'oldest' => $query->orderBy('orders.order_created_at'),
            'total_desc' => $query->orderByDesc('orders.total_amount'),
            'total_asc' => $query->orderBy('orders.total_amount'),
            default => $query->orderByDesc('orders.order_created_at'),
        };

        $orders = $query->orderByDesc('orders.id')->paginate(20)->withQueryString();

        // Ringkasan status untuk rentang & toko terpilih (tanpa filter status/pencarian).
        $statusCounts = Order::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('orders.shop_id', $shopIds))
            ->whereBetween('orders.order_created_at', [$range->start, $range->end])
            ->selectRaw('orders.status_group as grp, COUNT(*) as total')
            ->groupBy('orders.status_group')
            ->pluck('total', 'grp');

        $filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['group'] !== '';

        return view('orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'range' => $range,
            'statusOptions' => OrderStatus::options(),
            'groupLabels' => OrderStatus::GROUP_LABELS,
            'statusCounts' => $statusCounts,
            'shopIds' => $shopIds,
            'selectedShop' => $selectedShop,
            'contextShops' => $context->commerceShops($request),
            'filtered' => $filtered,
            'totalOrders' => (clone $query)->reorder()->count(),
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
        $shippingEvents = $orderModel->trackingEvents->map(fn ($event) => [
            'event' => $event,
            'status' => ShopeeLogisticsService::normalize($event->logistics_status),
            'source' => is_array($event->raw) ? ($event->raw['source'] ?? null) : null,
        ]);

        return view('orders.show', [
            'order' => $orderModel,
            'tracking' => $tracking,
            'shippingEvents' => $shippingEvents,
        ]);
    }
}
