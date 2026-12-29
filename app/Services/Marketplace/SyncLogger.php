<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Models\SyncLog;
use App\Models\User;
use App\Support\SecurityRedactor;
use Illuminate\Support\Str;

/**
 * Menulis aktivitas sinkronisasi/OAuth ke tabel sync_logs.
 * Konteks selalu dibersihkan lewat SecurityRedactor sebelum disimpan.
 */
class SyncLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function log(
        int|User $user,
        ?Marketplace $marketplace,
        string $type,
        string $status,
        string $message,
        array $context = [],
        ?Shop $shop = null,
        ?MarketplaceConnection $connection = null,
        ?string $errorCode = null,
        ?string $requestId = null,
    ): SyncLog {
        return SyncLog::query()->create([
            'user_id' => $user instanceof User ? $user->id : $user,
            'marketplace_id' => $marketplace?->id ?? $connection?->marketplace_id ?? $shop?->marketplace_id,
            'shop_id' => $shop?->id,
            'marketplace_connection_id' => $connection?->id ?? $shop?->marketplace_connection_id,
            'type' => $type,
            'status' => $status,
            'message' => Str::limit($message, 480, '…'),
            'context' => $context === [] ? null : SecurityRedactor::context($context),
            'error_code' => $errorCode !== null && $errorCode !== '' ? Str::limit($errorCode, 95, '') : null,
            'request_id' => $requestId !== null && $requestId !== '' ? Str::limit($requestId, 185, '') : null,
        ]);
    }
}
