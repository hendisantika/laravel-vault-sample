<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HashiCorp Vault Connection
    |--------------------------------------------------------------------------
    |
    | Configuration for talking to a HashiCorp Vault server using the KV v2
    | secrets engine. Sensitive product data is stored in Vault instead of
    | the application database.
    |
    */

    // Base address of the Vault server, e.g. http://127.0.0.1:8200
    'address' => env('VAULT_ADDR', 'http://127.0.0.1:8200'),

    // Mount point of the KV v2 secrets engine (default "secret").
    'kv_mount' => env('VAULT_KV_MOUNT', 'secret'),

    // Prefix prepended to every secret path so this app's secrets are namespaced.
    'path_prefix' => env('VAULT_PATH_PREFIX', 'laravel-vault-sample'),

    // HTTP request timeout in seconds.
    'timeout' => (float) env('VAULT_TIMEOUT', 5),

    // Verify TLS certificates. Set to false only for local dev with self-signed certs.
    'verify' => env('VAULT_VERIFY_TLS', true),

    // Cache store used for Vault-derived data (the AppRole token and the app
    // secret bundle below). IMPORTANT: pick a store that does NOT itself depend
    // on a secret fetched from Vault — e.g. do not use "database" if your DB
    // password lives in Vault, or you create a chicken-and-egg at boot. "file"
    // is a safe default.
    'cache_store' => env('VAULT_CACHE_STORE', 'file'),

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    |
    | "approle" (default) logs in with a role_id + secret_id to obtain a
    | short-lived client token, which is cached for its lease duration and
    | renewed automatically. "token" uses a static token verbatim.
    |
    */

    'auth' => [

        'method' => env('VAULT_AUTH_METHOD', 'approle'),

        'token' => env('VAULT_TOKEN', ''),

        'approle' => [
            'mount' => env('VAULT_APPROLE_MOUNT', 'approle'),
            'role_id' => env('VAULT_ROLE_ID', ''),
            'secret_id' => env('VAULT_SECRET_ID', ''),

            // Cache key for the obtained client token and the number of seconds
            // shaved off the lease TTL before the token is treated as expired.
            'cache_key' => env('VAULT_TOKEN_CACHE_KEY', 'vault:approle:token'),
            'leeway' => (int) env('VAULT_TOKEN_LEEWAY', 10),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Application Secrets (config bootstrap)
    |--------------------------------------------------------------------------
    |
    | When enabled, a bundle of secrets is read from Vault at boot and merged
    | into Laravel's config, so .env only needs the Vault connection details.
    | The bundle is cached (see cache_store above) for "cache_ttl" seconds to
    | avoid hitting Vault on every request. Use `php artisan vault:config-push`
    | to seed Vault from the current config and `vault:config-refresh` to force
    | a re-fetch.
    |
    | "map" maps each key inside the Vault secret to a Laravel config key.
    |
    */

    'config' => [

        'enabled' => env('VAULT_CONFIG_ENABLED', false),

        // KV path (relative to path_prefix) holding the app secret bundle.
        'path' => env('VAULT_CONFIG_PATH', 'config'),

        // Seconds to cache the fetched bundle. 0 = fetch on every boot.
        'cache_ttl' => (int) env('VAULT_CONFIG_CACHE_TTL', 300),

        'cache_key' => env('VAULT_CONFIG_CACHE_KEY', 'vault:config'),

        // When true, a failure to load secrets aborts the boot instead of
        // falling back to existing config/.env values.
        'strict' => env('VAULT_CONFIG_STRICT', false),

        // Vault secret key => Laravel config key. Extend this with whatever
        // secrets your app needs (API keys, tokens, etc.).
        'map' => [
            'app_key' => 'app.key',
            'db_password' => 'database.connections.mysql.password',
            'mail_password' => 'mail.mailers.smtp.password',

            // Redis. Each Vault key maps to exactly one config key, so to fill
            // every connection that shares the password, store the value under
            // one key per connection you use:
            // 'redis_password'       => 'database.redis.default.password',
            // 'redis_cache_password' => 'database.redis.cache.password',

            // AWS / S3 credentials:
            // 'aws_access_key_id'     => 'filesystems.disks.s3.key',
            // 'aws_secret_access_key' => 'filesystems.disks.s3.secret',
            // 'aws_ses_key'           => 'services.ses.key',
            // 'aws_ses_secret'        => 'services.ses.secret',
        ],

    ],

];
