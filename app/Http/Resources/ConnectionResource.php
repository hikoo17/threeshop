<?php

namespace App\Http\Resources;

use App\Models\MarketplaceConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MarketplaceConnection
 */
class ConnectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MarketplaceConnection $connection */
        $connection = $this->resource;
        $connection->loadMissing(['marketplace', 'token']);

        $tokenStatus = $connection->tokenStatus();
        $token = $connection->relationLoaded('token') ? $connection->token : null;

        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'account_type' => $connection->account_type,
            'account_type_label' => $connection->accountTypeLabel(),
            'status' => $connection->status,
            'status_label' => MarketplaceConnection::STATUS_LABELS[$connection->status] ?? ucfirst($connection->status),
            'is_mock' => (bool) $connection->is_mock,
            'mode' => $connection->is_mock ? 'mock' : 'live',
            'marketplace' => [
                'code' => $connection->marketplace?->code,
                'name' => $connection->marketplace?->label(),
            ],
            'token_status' => $tokenStatus,
            'token_status_label' => \App\Models\OAuthToken::labelFor($tokenStatus),
            'token_expires_at' => $token?->access_token_expires_at?->toIso8601String(),
            'refresh_token_expires_at' => $token?->refresh_token_expires_at?->toIso8601String(),
            'last_synced_at' => $connection->last_synced_at?->toIso8601String(),
            'last_error' => $connection->last_error,
            'active_shops_count' => $this->whenCounted('active_shops_count'),
            'created_at' => $connection->created_at?->toIso8601String(),
        ];
    }
}
