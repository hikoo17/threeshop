<?php

namespace App\Services\Marketplace\Data;

use Carbon\CarbonInterface;

final readonly class ShopData
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public ?string $code = null,
        public ?string $region = null,
        public ?string $currency = null,
        public ?string $sellerType = null,
        public ?string $shopCipher = null,
        public ?CarbonInterface $authorizationExpiresAt = null,
        public array $metadata = [],
    ) {}
}
