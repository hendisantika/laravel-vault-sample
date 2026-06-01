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

    // Token used to authenticate against Vault.
    'token' => env('VAULT_TOKEN', ''),

    // Mount point of the KV v2 secrets engine (default "secret").
    'kv_mount' => env('VAULT_KV_MOUNT', 'secret'),

    // Prefix prepended to every secret path so this app's secrets are namespaced.
    'path_prefix' => env('VAULT_PATH_PREFIX', 'laravel-vault-sample'),

    // HTTP request timeout in seconds.
    'timeout' => (float) env('VAULT_TIMEOUT', 5),

    // Verify TLS certificates. Set to false only for local dev with self-signed certs.
    'verify' => env('VAULT_VERIFY_TLS', true),

];
