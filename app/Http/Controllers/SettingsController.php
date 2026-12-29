<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventorySettingsRequest;
use App\Http\Requests\PasswordUpdateRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\UserSetting;
use App\Services\Marketplace\MarketplaceManager;
use App\Services\Shopee\ShopeeInventoryService;
use App\Services\Shopee\ShopeePushService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request, MarketplaceManager $manager): View
    {
        $integrations = collect(MarketplaceManager::SUPPORTED)
            ->map(function (string $code) use ($manager) {
                $config = (array) config("services.{$code}", []);
                $missing = $manager->missingConfiguration($code);

                return [
                    'code' => $code,
                    'label' => $manager->label($code),
                    'configured' => $missing === [],
                    'missing' => $missing,
                    'mock_enabled' => $manager->isMockEnabled($code),
                    'environment' => $code === 'shopee'
                        ? (string) ($config['environment'] ?? 'sandbox')
                        : null,
                    'api_base_url' => (string) ($config['api_base_url'] ?? ''),
                    'auth_base_url' => (string) ($config['auth_base_url'] ?? ''),
                    'token_base_url' => $code === 'tiktok' ? (string) ($config['token_base_url'] ?? '') : null,
                    'redirect_url' => (string) ($config['redirect_url'] ?? ''),
                    'callback_route' => route('integrations.callback', ['marketplace' => $code]),
                    'push_callback_url' => $code === 'shopee' ? app(ShopeePushService::class)->callbackUrl() : null,
                    'refresh_lead' => $manager->driver($code)->refreshLeadMinutes(),
                ];
            })
            ->values();

        return view('settings.index', [
            'user' => $request->user(),
            'lowStockThreshold' => app(ShopeeInventoryService::class)->threshold($request->user()->id),
            'integrations' => $integrations,
            'runtime' => [
                'app_env' => app()->environment(),
                'app_url' => (string) config('app.url'),
                'queue_connection' => (string) config('queue.default'),
                'cache_store' => (string) config('cache.default'),
                'session_driver' => (string) config('session.driver'),
                'locale' => (string) config('app.locale'),
                'timezone' => (string) config('app.timezone'),
                'state_ttl' => \App\Services\Marketplace\OAuthStateManager::TTL_MINUTES,
            ],
        ]);
    }

    public function updateProfile(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return redirect()->route('settings.index')->with('success', 'Profil berhasil diperbarui.');
    }

    public function updateInventory(InventorySettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        UserSetting::put(
            $request->user()->id,
            UserSetting::KEY_LOW_STOCK_THRESHOLD,
            (string) (int) $validated['low_stock_threshold'],
        );

        return redirect()->route('settings.index')->with('success', 'Ambang stok menipis berhasil disimpan.');
    }

    public function updatePassword(PasswordUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        $request->session()->regenerate();

        return redirect()->route('settings.index')->with('success', 'Password berhasil diperbarui.');
    }
}
