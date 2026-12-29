<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace;
use App\Models\OAuthState;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola parameter `state` OAuth:
 * - nilai mentah (96 hex char) hanya ada di URL, DB menyimpan SHA-256-nya;
 * - sekali pakai, kedaluwarsa 10 menit, terikat user + marketplace.
 */
class OAuthStateManager
{
    public const TTL_MINUTES = 10;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(User $user, Marketplace $marketplace, string $mode = 'live', array $payload = []): string
    {
        $rawState = bin2hex(random_bytes(48));

        OAuthState::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'state_hash' => self::hash($rawState),
            'payload' => array_merge($payload, [
                'mode' => $mode === 'mock' ? 'mock' : 'live',
            ]),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        return $rawState;
    }

    public static function hash(string $rawState): string
    {
        return hash('sha256', $rawState);
    }

    public function findPending(string $rawState, ?User $user = null, ?Marketplace $marketplace = null): ?OAuthState
    {
        $rawState = trim($rawState);

        if ($rawState === '') {
            return null;
        }

        return OAuthState::query()
            ->where('state_hash', self::hash($rawState))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->when($marketplace, fn ($query) => $query->where('marketplace_id', $marketplace->id))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updatePayload(OAuthState $state, array $payload): OAuthState
    {
        $state->payload = array_merge($state->payload ?? [], $payload);
        $state->save();

        return $state;
    }

    /**
     * Konsumsi state secara atomik. State yang tidak ditemukan, sudah dipakai,
     * kedaluwarsa, atau milik marketplace lain dianggap tidak valid dengan pesan
     * yang sama (tidak membocorkan alasan spesifik).
     *
     * @throws MarketplaceApiException
     */
    public function consume(string $rawState, ?Marketplace $marketplace = null): OAuthState
    {
        $rawState = trim($rawState);
        $hash = self::hash($rawState);

        return DB::transaction(function () use ($hash, $marketplace, $rawState) {
            $state = $rawState === ''
                ? null
                : OAuthState::query()->where('state_hash', $hash)->lockForUpdate()->first();

            $invalid = $state === null
                || $state->consumed_at !== null
                || $state->expires_at === null
                || $state->expires_at->isPast()
                || ($marketplace !== null && (int) $state->marketplace_id !== (int) $marketplace->id);

            if ($invalid) {
                throw new MarketplaceApiException(
                    $marketplace?->code ?? 'system',
                    'oauth_state',
                    'Sesi otorisasi tidak valid atau sudah kedaluwarsa. Silakan ulangi proses koneksi.',
                    'invalid_state',
                );
            }

            $state->forceFill(['consumed_at' => now()])->save();

            return $state;
        });
    }

    public function prune(): int
    {
        $cutoff = now()->subHour();

        return OAuthState::query()
            ->where(function ($query) use ($cutoff) {
                $query->where('expires_at', '<', $cutoff)
                    ->orWhere(function ($inner) use ($cutoff) {
                        $inner->whereNotNull('consumed_at')->where('consumed_at', '<', $cutoff);
                    });
            })
            ->delete();
    }
}
