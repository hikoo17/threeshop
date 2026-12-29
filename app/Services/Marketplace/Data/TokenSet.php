<?php

namespace App\Services\Marketplace\Data;

use Carbon\CarbonInterface;

final readonly class TokenSet
{
    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public CarbonInterface $accessTokenExpiresAt,
        public ?CarbonInterface $refreshTokenExpiresAt = null,
        public array $scopes = [],
        public ?string $tokenType = 'Bearer',
        public ?CarbonInterface $refreshedAt = null,
    ) {}

    /**
     * Hanya field non-rahasia yang boleh dikembalikan untuk konteks/log.
     *
     * @return array<string, mixed>
     */
    public function safeSummary(): array
    {
        return [
            'access_token_expires_at' => $this->accessTokenExpiresAt->toIso8601String(),
            'refresh_token_expires_at' => $this->refreshTokenExpiresAt?->toIso8601String(),
            'scopes' => $this->scopes,
        ];
    }
}
