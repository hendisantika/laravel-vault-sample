<?php

use App\Providers\AppServiceProvider;
use App\Providers\VaultConfigServiceProvider;

return [
    // Registered first so Vault-sourced secrets are merged into config before
    // other providers consume them.
    VaultConfigServiceProvider::class,
    AppServiceProvider::class,
];
