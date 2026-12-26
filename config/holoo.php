<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('HOLOO_ENABLED', false),
    'url' => env('HOLOO_API_URL'),
    'username' => env('HOLOO_API_USERNAME'),
    // The documented Login endpoint expects an already base64-encoded password.
    'password_base64' => env('HOLOO_API_PASSWORD_BASE64'),
    'database' => env('HOLOO_API_DATABASE', 'Holoo1'),
    'instance_key' => env('HOLOO_INSTANCE_KEY', 'asa-holoo'),
    'name' => env('HOLOO_CONNECTION_NAME', 'هلو آسا'),
    'connect_timeout' => 10,
    'timeout' => 60,
    'token_cache_minutes' => 10,
    'allow_http' => (bool) env('HOLOO_ALLOW_HTTP', false),
];
