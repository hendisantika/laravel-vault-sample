<?php

namespace App\Services\Vault;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for HashiCorp Vault's KV v2 secrets engine.
 *
 * @see https://developer.hashicorp.com/vault/api-docs/secret/kv/kv-v2
 */
class VaultClient
{
    public function __construct(
        private string $address,
        private string $token,
        private string $kvMount = 'secret',
        private string $pathPrefix = '',
        private float $timeout = 5.0,
        private bool $verify = true,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            address: rtrim((string) config('vault.address'), '/'),
            token: (string) config('vault.token'),
            kvMount: (string) config('vault.kv_mount'),
            pathPrefix: (string) config('vault.path_prefix'),
            timeout: (float) config('vault.timeout'),
            verify: (bool) config('vault.verify'),
        );
    }

    /**
     * Create or overwrite a secret at the given logical path.
     *
     * @param  array<string, mixed>  $data
     */
    public function writeSecret(string $path, array $data): void
    {
        try {
            $response = $this->request()->post($this->dataPath($path), ['data' => $data]);
        } catch (ConnectionException $e) {
            throw VaultException::connectionFailed('write', $path, $e);
        }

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
        try {
            $response = $this->request()->get($this->dataPath($path));
        } catch (ConnectionException $e) {
            throw VaultException::connectionFailed('read', $path, $e);
        }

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
        try {
            $response = $this->request()->delete($this->metadataPath($path));
        } catch (ConnectionException $e) {
            throw VaultException::connectionFailed('delete', $path, $e);
        }

        // A missing secret is fine when deleting; anything else is an error.
        if ($response->failed() && $response->status() !== 404) {
            throw VaultException::fromResponse('delete', $path, $response);
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->address.'/v1')
            ->timeout($this->timeout)
            ->withHeaders(['X-Vault-Token' => $this->token])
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
