<?php

namespace App\Services\Vault;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Authenticates against Vault's AppRole auth method, exchanging a role_id and
 * secret_id for a short-lived client token that is cached for its lease.
 *
 * @see https://developer.hashicorp.com/vault/docs/auth/approle
 */
class AppRoleAuthenticator implements VaultAuthenticator
{
    public function __construct(
        private string $address,
        private string $roleId,
        private string $secretId,
        private Cache $cache,
        private string $mount = 'approle',
        private string $cacheKey = 'vault:approle:token',
        private int $leeway = 10,
        private float $timeout = 5.0,
        private bool $verify = true,
    ) {}

    public function token(): string
    {
        $cached = $this->cache->get($this->cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        return $this->login();
    }

    public function refresh(): string
    {
        $this->cache->forget($this->cacheKey);

        return $this->login();
    }

    private function login(): string
    {
        if ($this->roleId === '' || $this->secretId === '') {
            throw new VaultException('Vault AppRole authentication requires a role_id and secret_id.');
        }

        $path = "auth/{$this->mount}/login";

        try {
            $response = Http::baseUrl($this->address.'/v1')
                ->timeout($this->timeout)
                ->withOptions(['verify' => $this->verify])
                ->acceptJson()
                ->post($path, [
                    'role_id' => $this->roleId,
                    'secret_id' => $this->secretId,
                ]);
        } catch (ConnectionException $e) {
            throw VaultException::connectionFailed('AppRole login', $path, $e);
        }

        if ($response->failed()) {
            throw VaultException::fromResponse('AppRole login', $path, $response);
        }

        $token = $response->json('auth.client_token');

        if (! is_string($token) || $token === '') {
            throw new VaultException('Vault AppRole login response did not include a client token.');
        }

        $ttl = (int) $response->json('auth.lease_duration', 0);

        if ($ttl > 0) {
            $this->cache->put($this->cacheKey, $token, max(1, $ttl - $this->leeway));
        }

        return $token;
    }
}
