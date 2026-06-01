<?php

namespace App\Providers;

use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultConfigLoader;
use Illuminate\Support\ServiceProvider;

class VaultConfigServiceProvider extends ServiceProvider
{
    /**
     * Register the config loader and, when enabled, pull application secrets
     * from Vault into config during registration — before the database,
     * mailer or encrypter resolve their (lazy) configuration.
     */
    public function register(): void
    {
        $this->app->singleton(VaultConfigLoader::class, fn ($app) => new VaultConfigLoader(
            VaultClient::fromConfig(),
            $app['config'],
            $app['cache']->store($app['config']->get('vault.cache_store')),
        ));

        if ($this->app['config']->get('vault.config.enabled')) {
            $this->app->make(VaultConfigLoader::class)->load();
        }
    }
}
