<?php

namespace App\Services\Vault;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for HashiCorp Vault's KV v2 secrets engine.
 *
 * Authentication is delegated to a VaultAuthenticator (AppRole or static
 * token); on a 403 the client re-authenticates once and retries, so an
 * expired AppRole token is renewed transparently.
 *
 * @see https://developer.hashicorp.com/vault/api-docs/secret/kv/kv-v2
 */
class VaultClient
{
    public function __construct(
        private VaultAuthenticator $auth,
        private string $address,
        private string $kvMount = 'secret',
        private string $pathPrefix = '',
        private float $timeout = 5.0,
        private bool $verify = true,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            auth: self::authenticatorFromConfig(),
            address: rtrim((string) config('vault.address'), '/'),
            kvMount: (string) config('vault.kv_mount'),
            pathPrefix: (string) config('vault.path_prefix'),
            timeout: (float) config('vault.timeout'),
            verify: (bool) config('vault.verify'),
        );
    }

    private static function authenticatorFromConfig(): VaultAuthenticator
    {
        $method = (string) config('vault.auth.method', 'approle');

        return match ($method) {
            'approle' => new AppRoleAuthenticator(
                address: rtrim((string) config('vault.address'), '/'),
                roleId: (string) config('vault.auth.approle.role_id'),
                secretId: (string) config('vault.auth.approle.secret_id'),
                cache: cache()->store(config('vault.cache_store')),
                mount: (string) config('vault.auth.approle.mount'),
                cacheKey: (string) config('vault.auth.approle.cache_key'),
                leeway: (int) config('vault.auth.approle.leeway'),
                timeout: (float) config('vault.timeout'),
                verify: (bool) config('vault.verify'),
            ),
            'token' => new TokenAuthenticator((string) config('vault.auth.token')),
            default => throw new VaultException("Unsupported Vault auth method [{$method}]."),
        };
    }

    /**
     * Create or overwrite a secret at the given logical path.
     *
     * @param  array<string, mixed>  $data
     */
    public function writeSecret(string $path, array $data): void
    {
        $url = $this->dataPath($path);
        $response = $this->send(fn (PendingRequest $req) => $req->post($url, ['data' => $data]), 'write', $path);

        if ($response->failed()) {
            throw VaultException::fromResponse('write', $path, $response);
        }
    }

    /**
     * Read a secret. Returns null when the secret does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function readSecret(string $path): ?array
    {
        $url = $this->dataPath($path);
        $response = $this->send(fn (PendingRequest $req) => $req->get($url), 'read', $path);

        if ($response->status() === 404) {
            return null;
        }

        if ($response->failed()) {
            throw VaultException::fromResponse('read', $path, $response);
        }

        return $response->json('data.data', []);
    }

    /**
     * Permanently delete a secret and all of its versions (KV v2 metadata).
     */
    public function deleteSecret(string $path): void
    {
        $url = $this->metadataPath($path);
        $response = $this->send(fn (PendingRequest $req) => $req->delete($url), 'delete', $path);

        // A missing secret is fine when deleting; anything else is an error.
        if ($response->failed() && $response->status() !== 404) {
            throw VaultException::fromResponse('delete', $path, $response);
        }
    }

    /**
     * Dispatch a request with the current token, re-authenticating and retrying
     * once if Vault rejects the token with a 403.
     *
     * @param  callable(PendingRequest): Response  $perform
     */
    private function send(callable $perform, string $operation, string $path): Response
    {
        try {
            $response = $perform($this->request($this->auth->token()));

            if ($response->status() === 403) {
                $response = $perform($this->request($this->auth->refresh()));
            }

            return $response;
        } catch (ConnectionException $e) {
            throw VaultException::connectionFailed($operation, $path, $e);
        }
    }

    private function request(string $token): PendingRequest
    {
        return Http::baseUrl($this->address.'/v1')
            ->timeout($this->timeout)
            ->withHeaders(['X-Vault-Token' => $token])
            ->withOptions(['verify' => $this->verify])
            ->acceptJson();
    }

    private function dataPath(string $path): string
    {
        return sprintf('%s/data/%s', trim($this->kvMount, '/'), $this->qualify($path));
    }

    private function metadataPath(string $path): string
    {
        return sprintf('%s/metadata/%s', trim($this->kvMount, '/'), $this->qualify($path));
    }

    private function qualify(string $path): string
    {
        $prefix = trim($this->pathPrefix, '/');
        $path = trim($path, '/');

        return $prefix !== '' ? $prefix.'/'.$path : $path;
    }
}
