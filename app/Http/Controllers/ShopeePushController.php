<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessShopeePushJob;
use App\Models\Marketplace;
use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\SyncLogger;
use App\Services\Shopee\ShopeePushService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShopeePushController extends Controller
{
    /**
     * POST /integrations/shopee/push/register — daftarkan callback push ke
     * Shopee lewat API v2.push.set_app_push_config.
     */
    public function register(Request $request, ShopeePushService $push, SyncLogger $logger): RedirectResponse
    {
        $marketplace = Marketplace::query()->where('code', Marketplace::CODE_SHOPEE)->first();

        try {
            $result = $push->registerCallback();
        } catch (MarketplaceApiException $e) {
            if ($marketplace) {
                $logger->log(
                    $request->user(),
                    $marketplace,
                    'push.config',
                    SyncLog::STATUS_ERROR,
                    $e->getMessage(),
                    $e->safeContext(),
                    errorCode: $e->errorCode,
                    requestId: $e->requestId,
                );
            }

            return back()->with('error', $e->getMessage());
        }

        if ($marketplace) {
            $logger->log(
                $request->user(),
                $marketplace,
                'push.config',
                SyncLog::STATUS_SUCCESS,
                'Callback push Shopee terdaftar: '.$result['callback_url'],
                [
                    'events' => $result['events'],
                    'result' => $result['result'],
                ],
            );
        }

        return back()->with('success', 'Callback Push Shopee berhasil didaftarkan. Event: '.count($result['events']).'.');
    }

    /**
     * POST /integrations/shopee/push — callback Push Mechanism Shopee.
     *
     * Publik (tanpa auth) karena dipanggil Shopee. Request diverifikasi
     * dengan signature Authorization sebelum diproses.
     */
    public function handle(Request $request, ShopeePushService $push, SyncLogger $logger): Response
    {
        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true);
        $signature = $request->header('Authorization')
            ?? $request->header('X-Shopee-Signature')
            ?? $request->header('Sign');

        $isVerification = is_array($payload)
            && (int) ($payload['code'] ?? -1) === 0
            && is_string($payload['data']['verify_info'] ?? null);

        if (! $isVerification && ! $push->verify($rawBody, is_string($signature) ? $signature : null, $request->url())) {
            return response('', 401);
        }

        if (! is_array($payload)) {
            return response('', 400);
        }

        $code = $push->eventCode($payload['code'] ?? null);

        // code 0 = pesan verifikasi callback URL dari Shopee.
        if ($code === null) {
            return response('', 200);
        }

        $shop = $this->resolveShop($payload['shop_id'] ?? null);

        if (! $shop) {
            return response('', 200);
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $label = $push->eventLabel($code);

        ProcessShopeePushJob::dispatch($shop->id, $code, $data);

        $logger->log(
            $shop->user_id,
            $shop->marketplace,
            'push.callback',
            SyncLog::STATUS_INFO,
            'Push Shopee diterima: '.$label.'. Sinkronisasi data toko dijadwalkan.',
            [
                'event' => $label,
                'event_code' => $code,
                'order_sn' => $this->firstString($data, ['ordersn', 'order_sn']),
            ],
            shop: $shop,
            connection: $shop->connection,
        );

        return response('', 200);
    }

    private function resolveShop(mixed $externalShopId): ?Shop
    {
        $externalShopId = is_scalar($externalShopId) ? trim((string) $externalShopId) : '';

        if ($externalShopId === '') {
            return null;
        }

        return Shop::query()
            ->with('marketplace')
            ->where('external_shop_id', $externalShopId)
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($query) => $query->where('code', Marketplace::CODE_SHOPEE))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private function firstString(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }
}
