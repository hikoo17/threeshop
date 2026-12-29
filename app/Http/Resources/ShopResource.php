<?php

namespace App\Http\Resources;

use App\Models\OAuthToken;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi toko untuk API. Tidak pernah memuat token, cipher, atau metadata
 * mentah — hanya field yang aman ditampilkan ke frontend.
 *
 * @mixin Shop
 */
class ShopResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Shop $shop */
        $shop = $this->resource;
        $shop->loadMissing(['marketplace', 'connection.token']);

        $tokenStatus = $shop->tokenStatus();
        $connection = $shop->connection;

        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'code' => $shop->code,
            'external_shop_id' => $shop->external_shop_id,
            'region' => $shop->region,
            'currency' => $shop->currency,
            'seller_type' => $shop->seller_type,
            'seller_type_label' => $shop->sellerTypeLabel(),
            'status' => $shop->status,
            'status_label' => $shop->statusLabel(),
            'is_mock' => (bool) $shop->is_mock,
            'mode' => $shop->is_mock ? 'mock' : 'live',
            'needs_attention' => $shop->needsAttention(),
            'token_status' => $tokenStatus,
            'token_status_label' => OAuthToken::labelFor($tokenStatus),
            'token_expires_at' => $shop->tokenExpiresAt()?->toIso8601String(),
            'authorization_expires_at' => $shop->authorization_expires_at?->toIso8601String(),
            'last_synced_at' => $shop->last_synced_at?->toIso8601String(),
            'last_error' => $shop->last_error,
            'marketplace' => [
                'code' => $shop->marketplace?->code,
                'name' => $shop->marketplace?->label(),
            ],
            'connection' => $connection ? [
                'id' => $connection->id,
                'name' => $connection->name,
                'is_mock' => (bool) $connection->is_mock,
                'status' => $connection->status,
            ] : null,
            'created_at' => $shop->created_at?->toIso8601String(),
            'updated_at' => $shop->updated_at?->toIso8601String(),
        ];
    }
}
