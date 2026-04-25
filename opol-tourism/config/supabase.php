<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Supabase Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Supabase connection over HTTPS (port 443)
    | This bypasses ISP blocking issues
    |
    */

    'url' => env('SUPABASE_URL', ''),
    'key' => env('SUPABASE_KEY', ''),
    'service_key' => env('SUPABASE_SERVICE_KEY', ''),
    
    /*
    |--------------------------------------------------------------------------
    | Database Connection Settings
    |--------------------------------------------------------------------------
    */
    'database' => [
        'host' => env('DB_HOST', 'db.supabase.co'),
        'port' => env('DB_PORT', 5432),
        'database' => env('DB_DATABASE', 'postgres'),
        'username' => env('DB_USERNAME', 'postgres'),
        'password' => env('DB_PASSWORD', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Settings
    |--------------------------------------------------------------------------
    */
    'auth' => [
        'auto_refresh_token' => true,
        'persist_session' => true,
        'detect_session_in_url' => true,
        'storage_key' => 'supabase.auth.token',
    ],

    /*
    |--------------------------------------------------------------------------
    | API Endpoints
    |--------------------------------------------------------------------------
    */
    'endpoints' => [
        'auth' => '/auth/v1',
        'rest' => '/rest/v1',
        'realtime' => '/realtime/v1',
        'storage' => '/storage/v1',
    ],
];
