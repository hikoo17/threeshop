<?php

namespace App\Providers;

use App\Models\Shop;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureViewComposers();
    }

    private function configureRateLimiting(): void
    {
        // Login/register: per email + IP.
        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());

            return Limit::perMinute(10)->by($key);
        });

        // Inisiasi koneksi OAuth (termasuk mode simulasi): per user.
        RateLimiter::for('oauth-connect', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip());
        });

        // Halaman consent simulasi: per user.
        RateLimiter::for('mock-consent', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip());
        });

        // Callback OAuth publik: per IP.
        RateLimiter::for('oauth-callback', function (Request $request) {
            return Limit::perMinute(40)->by('ip:'.$request->ip());
        });

        // API ber-session: per user (fallback IP), respons JSON 429.
        RateLimiter::for('api-user', function (Request $request) {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(120)->by($key)->response(function (Request $request, array $headers) {
                $retryAfter = $headers['Retry-After'] ?? 60;

                return response()->json([
                    'message' => 'Terlalu banyak permintaan. Coba lagi dalam '.$retryAfter.' detik.',
                ], 429, $headers);
            });
        });
    }

    private function configureViewComposers(): void
    {
        View::composer('layouts.app', function ($view) {
            $count = 0;

            if (Auth::check()) {
                $count = Shop::query()
                    ->ownedBy((int) Auth::id())
                    ->whereIn('status', [Shop::STATUS_NEEDS_REAUTH, Shop::STATUS_ERROR])
                    ->count();
            }

            $view->with('navAttentionCount', $count);
        });

        View::composer('partials.topbar', function ($view) {
            $shops = collect();
            $selectedShopId = null;

            if (Auth::check() && request()->hasSession()) {
                $context = app(\App\Support\StoreContext::class);
                $shops = $context->activeShops((int) Auth::id());
                $selectedShopId = $context->selectedShopId(request());
            }

            $view->with([
                'storeSelectorShops' => $shops,
                'selectedStoreId' => $selectedShopId,
            ]);
        });
    }
}
