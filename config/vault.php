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

];
