<?php

namespace App\Services\Marketplace;

use RuntimeException;
use Throwable;

class MarketplaceApiException extends RuntimeException
{
    public function __construct(
        public readonly string $marketplace,
        public readonly string $action,
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?string $requestId = null,
        public readonly int $httpStatus = 0,
        public readonly bool $requiresReauth = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Konteks aman untuk SyncLog — tidak memuat token, secret, signature,
     * atau URL lengkap.
     *
     * @return array<string, mixed>
     */
    public function safeContext(): array
    {
        return array_filter([
            'marketplace' => $this->marketplace,
            'action' => $this->action,
            'error_code' => $this->errorCode,
            'request_id' => $this->requestId,
            'http_status' => $this->httpStatus ?: null,
            'requires_reauth' => $this->requiresReauth,
        ], fn ($value) => $value !== null);
    }
}
