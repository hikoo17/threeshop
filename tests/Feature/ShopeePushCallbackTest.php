<?php

namespace Tests\Feature;

use App\Jobs\ProcessShopeePushJob;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ShopeePushCallbackTest extends TestCase
{
    use RefreshDatabase;

    private function makeShop(User $user, string $externalShopId = '123456'): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => 'shopee'], ['name' => 'Shopee']);

        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => 'Toko Shopee',
            'external_account_id' => 'acc-'.$externalShopId,
            'account_type' => 'shop',
            'status' => 'connected',
            'is_mock' => false,
        ]);

        return Shop::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'external_shop_id' => $externalShopId,
            'name' => 'Toko Shopee '.$externalShopId,
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(array $payload, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $url = route('integrations.shopee.push');
        $signature ??= hash_hmac('sha256', $url.'|'.$raw, (string) config('services.shopee.partner_key'));

        return $this->call(
            'POST',
            $url,
            [],
            [],
            [],
            ['HTTP_AUTHORIZATION' => $signature, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            $raw,
        );
    }

    public function test_valid_signed_order_push_dispatches_sync_job(): void
    {
        config(['services.shopee.partner_key' => 'test-partner-key']);
        Queue::fake();

        $user = User::factory()->create();
        $shop = $this->makeShop($user, '123456');

        $response = $this->postSigned([
            'code' => 3,
            'timestamp' => time(),
            'shop_id' => (int) $shop->external_shop_id,
            'data' => ['ordersn' => '261229ABC123', 'status' => 'READY_TO_SHIP'],
        ]);

        $response->assertStatus(200)->assertSee('');

        Queue::assertPushed(ProcessShopeePushJob::class, function (ProcessShopeePushJob $job) use ($shop) {
            return $job->shopId === $shop->id && $job->eventCode === 3;
        });
    }

    public function test_verification_push_returns_200_without_sync(): void
    {
        config(['services.shopee.partner_key' => 'test-partner-key']);
        Queue::fake();

        $response = $this->postSigned([
            'code' => 0,
            'timestamp' => time(),
            'data' => ['verify_info' => 'This is a Verification message.'],
        ]);

        $response->assertStatus(200);
        Queue::assertNothingPushed();
    }

    public function test_unsigned_verification_push_is_accepted(): void
    {
        Queue::fake();

        $raw = json_encode([
            'code' => 0,
            'data' => ['verify_info' => 'This is a Verification message.Please respond in the certain format.'],
        ], JSON_THROW_ON_ERROR);

        $response = $this->call(
            'POST',
            route('integrations.shopee.push'),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            $raw,
        );

        $response->assertStatus(200);
        Queue::assertNothingPushed();
    }

    public function test_invalid_signature_is_rejected(): void
    {
        config(['services.shopee.partner_key' => 'test-partner-key']);
        Queue::fake();

        $response = $this->postSigned([
            'code' => 3,
            'shop_id' => 123456,
            'data' => ['ordersn' => '261229ABC123'],
        ], str_repeat('0', 64));

        $response->assertStatus(401);
        Queue::assertNothingPushed();
    }

    public function test_unknown_shop_returns_200_without_dispatch(): void
    {
        config(['services.shopee.partner_key' => 'test-partner-key']);
        Queue::fake();

        $response = $this->postSigned([
            'code' => 3,
            'shop_id' => 999999,
            'data' => ['ordersn' => '261229ABC123'],
        ]);

        $response->assertStatus(200);
        Queue::assertNothingPushed();
    }

    public function test_authenticated_user_can_register_push_callback(): void
    {
        config([
            'services.shopee.partner_id' => '12345',
            'services.shopee.partner_key' => 'test-partner-key',
            'services.shopee.api_base_url' => 'https://partner.shopeemobile.com',
            'services.shopee.push_callback_url' => 'https://example.com/integrations/shopee/push',
        ]);

        Http::fake([
            'partner.shopeemobile.com/api/v2/push/set_app_push_config*' => Http::response([
                'request_id' => 'req-1',
                'error' => '',
                'message' => '',
                'response' => ['result' => 'success'],
            ], 200),
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('integrations.shopee.push.register'));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://partner.shopeemobile.com/api/v2/push/set_app_push_config?')
                && $request['callback_url'] === 'https://example.com/integrations/shopee/push'
                && $request['set_push_config_on'] === [1, 2, 3, 4, 8, 9];
        });
    }
}
