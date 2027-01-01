<?php

$shopeeEnvironment = env('SHOPEE_ENV', 'sandbox') === 'production' ? 'production' : 'sandbox';
$tiktokMockDefault = env('TIKTOK_MOCK_ENABLED', true);
$shopeeMockDefault = env('SHOPEE_MOCK_ENABLED', true);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Shopee Open Platform API V2
    |--------------------------------------------------------------------------
    |
    | Auth URL mengikuti alur otorisasi terbaru Shopee (memiliki parameter
    | state). API host dipakai untuk token exchange, refresh, dan Shop API.
    |
    */
    'shopee' => [
        'environment' => $shopeeEnvironment,
        'partner_id' => (string) env('SHOPEE_PARTNER_ID', ''),
        'partner_key' => (string) env('SHOPEE_PARTNER_KEY', ''),
        'redirect_url' => (string) env('SHOPEE_REDIRECT_URL', ''),
        'push_callback_url' => (string) env('SHOPEE_PUSH_CALLBACK_URL', ''),
        'api_base_url' => rtrim((string) env(
            'SHOPEE_API_BASE_URL',
            $shopeeEnvironment === 'production'
                ? 'https://partner.shopeemobile.com'
                : 'https://openplatform.sandbox.test-stable.shopee.sg'
        ), '/'),
        'auth_base_url' => rtrim((string) env(
            'SHOPEE_AUTH_BASE_URL',
            $shopeeEnvironment === 'production'
                ? 'https://open.shopee.com/auth'
                : 'https://open.sandbox.test-stable.shopee.com/auth'
        ), '/'),
        'mock_enabled' => filter_var($shopeeMockDefault, FILTER_VALIDATE_BOOLEAN),
        'timeout' => (int) env('SHOPEE_HTTP_TIMEOUT', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | TikTok Shop Open API
    |--------------------------------------------------------------------------
    |
    | Tiga host berbeda: seller authorization entry, token API, dan OpenAPI.
    | Service ID berasal dari Partner Center dan dapat berbeda dari App Key.
    |
    */
    'tiktok' => [
        'app_key' => (string) env('TIKTOK_APP_KEY', ''),
        'app_secret' => (string) env('TIKTOK_APP_SECRET', ''),
        'service_id' => (string) env('TIKTOK_SERVICE_ID', ''),
        'redirect_url' => (string) env('TIKTOK_REDIRECT_URL', ''),
        'api_base_url' => rtrim((string) env('TIKTOK_API_BASE_URL', 'https://open-api.tiktokglobalshop.com'), '/'),
        'auth_base_url' => rtrim((string) env('TIKTOK_AUTH_BASE_URL', 'https://services.tiktokshop.com'), '/'),
        'token_base_url' => rtrim((string) env('TIKTOK_TOKEN_BASE_URL', 'https://auth.tiktok-shops.com'), '/'),
        'mock_enabled' => filter_var($tiktokMockDefault, FILTER_VALIDATE_BOOLEAN),
        'default_category_id' => (string) env('TIKTOK_DEFAULT_CATEGORY_ID', '600032'),
        'timeout' => (int) env('TIKTOK_HTTP_TIMEOUT', 20),
    ],

];
