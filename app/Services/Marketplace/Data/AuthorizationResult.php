<?php

namespace App\Services\Marketplace\Data;

final readonly class AuthorizationResult
{
    /**
     * @param  list<ShopData>  $shops
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public TokenSet $token,
        public string $accountType,
        public string $externalAccountId,
        public string $accountName,
        public array $shops,
        public array $metadata = [],
    ) {}
}
