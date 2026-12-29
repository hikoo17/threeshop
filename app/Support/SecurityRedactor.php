<?php

namespace App\Support;

class SecurityRedactor
{
    /**
     * Kunci yang tidak boleh pernah masuk ke log, flash data, atau API response.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'token',
        'access_token',
        'refresh_token',
        'partner_key',
        'app_secret',
        'app_key',
        'secret',
        'password',
        'password_confirmation',
        'current_password',
        'authorization',
        'shop_cipher',
        'cipher',
        'sign',
        'signature',
        'auth_code',
        'code',
        'state',
        'oauth_state',
        'state_hash',
    ];

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function context(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::context($value);

                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        foreach (['secret', 'password', 'access_token', 'refresh_token', 'partner_key', 'cipher'] as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }
}
