<?php

use App\Jobs\RefreshExpiringTokensJob;
use App\Jobs\SyncAllLogisticsJob;
use App\Jobs\SyncAllShopsJob;
use App\Services\Marketplace\OAuthStateManager;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
| Jalankan `php artisan schedule:work` (lokal) atau cron `schedule:run`
| setiap menit di server. Job queue membutuhkan `php artisan queue:work`.
*/

// Cek koneksi yang tokennya masuk masa refresh (Shopee 30 menit, TikTok 24 jam).
Schedule::job(new RefreshExpiringTokensJob)
    ->everyTenMinutes()
    ->withoutOverlapping();

// Sinkronisasi otomatis data commerce (pesanan, produk, tracking) untuk
// setiap toko Shopee nyata. Job terpisah per toko; lock per toko mencegah
// tumpang tindih dengan sinkronisasi manual.
Schedule::job(new SyncAllShopsJob)
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Sinkronisasi modul logistik (shipments, event, retur, alert) untuk semua
// toko nyata. Berjalan berkala (bukan real-time) menghormati batas API.
Schedule::job(new SyncAllLogisticsJob)
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Bersihkan state OAuth yang kedaluwarsa/terpakai lebih dari 1 jam.
Schedule::call(fn () => app(OAuthStateManager::class)->prune())
    ->daily()
    ->name('prune-oauth-states')
    ->withoutOverlapping();
