<?php

namespace App\Services\Vault;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Log;

/**
 * Loads a bundle of application secrets from Vault and merges them into the
 * Laravel config at boot, so .env only needs the Vault connection details.
 *
 * The bundle is cached (in a store independent of the secrets themselves) to
 * avoid contacting Vault on every request.
 */
class VaultConfigLoader
{
    public function __construct(
        private VaultClient $vault,
        private Config $config,
        private Cache $cache,
    ) {}

    /**
     * Fetch secrets from Vault (cached) and apply them to config.
     *
     * @return int number of config values applied
     */
    public function load(): int
    {
        try {
            $secrets = $this->fetch();
        } catch (VaultException $e) {
            if ($this->config->get('vault.config.strict')) {
                throw $e;
            }

            Log::critical('Failed to load application secrets from Vault; falling back to existing config.', [
                'exception' => $e,
            ]);

            return 0;
        }

        return $this->apply($secrets);
    }

    /**
     * Forget the cached bundle and reload from Vault.
     *
     * @return int number of config values applied
     */
    public function refresh(): int
    {
        $this->cache->forget($this->cacheKey());

        return $this->load();
    }

    /**
     * @param  array<string, mixed>  $secrets
     */
    private function apply(array $secrets): int
    {
        $applied = 0;

        foreach ($this->map() as $vaultKey => $configKey) {
            if (array_key_exists($vaultKey, $secrets) && $secrets[$vaultKey] !== null && $secrets[$vaultKey] !== '') {
                $this->config->set($configKey, $secrets[$vaultKey]);
                $applied++;
            }
        }

        return $applied;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(): array
    {
        $ttl = (int) $this->config->get('vault.config.cache_ttl', 300);

        if ($ttl <= 0) {
            return $this->vault->readSecret($this->path()) ?? [];
        }

        return $this->cache->remember(
            $this->cacheKey(),
            $ttl,
            fn () => $this->vault->readSecret($this->path()) ?? [],
        );
    }

    /**
     * @return array<string, string>
     */
    public function map(): array
    {
        return (array) $this->config->get('vault.config.map', []);
    }

    public function path(): string
    {
        return (string) $this->config->get('vault.config.path', 'config');
    }

    private function cacheKey(): string
    {
        return (string) $this->config->get('vault.config.cache_key', 'vault:config');
    }
}
