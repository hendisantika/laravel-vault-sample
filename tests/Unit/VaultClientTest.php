<?php

use App\Services\Vault\AppRoleAuthenticator;
use App\Services\Vault\TokenAuthenticator;
use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function client(string $token = 'test-token'): VaultClient
{
    return new VaultClient(
        auth: new TokenAuthenticator($token),
        address: 'http://vault.test:8200',
        kvMount: 'secret',
        pathPrefix: 'laravel-vault-sample',
    );
}

it('writes a secret to the KV v2 data path with the token header', function () {
    Http::fake([
        'vault.test:8200/*' => Http::response(['data' => []], 200),
    ]);

    client()->writeSecret('products/1', ['secret' => 'sk_live_123']);

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request->url() === 'http://vault.test:8200/v1/secret/data/laravel-vault-sample/products/1'
            && $request->hasHeader('X-Vault-Token', 'test-token')
            && $request['data'] === ['secret' => 'sk_live_123'];
    });
});

it('reads the nested data payload from a KV v2 response', function () {
    Http::fake([
        'vault.test:8200/*' => Http::response([
            'data' => ['data' => ['secret' => 'sk_live_123']],
        ], 200),
    ]);

    expect(client()->readSecret('products/1'))->toBe(['secret' => 'sk_live_123']);
});

it('returns null when the secret does not exist', function () {
    Http::fake([
        'vault.test:8200/*' => Http::response(['errors' => []], 404),
    ]);

    expect(client()->readSecret('products/missing'))->toBeNull();
});

it('deletes the metadata path and tolerates a 404', function () {
    Http::fake([
        'vault.test:8200/*' => Http::response('', 404),
    ]);

    client()->deleteSecret('products/1');

    Http::assertSent(function ($request) {
        return $request->method() === 'DELETE'
            && $request->url() === 'http://vault.test:8200/v1/secret/metadata/laravel-vault-sample/products/1';
    });
});

it('throws a VaultException on server errors', function () {
    Http::fake([
        'vault.test:8200/*' => Http::response('internal error', 500),
    ]);

    client()->writeSecret('products/1', ['secret' => 'x']);
})->throws(VaultException::class);

it('re-authenticates and retries once when Vault returns a 403', function () {
    // Start with a cached (stale) token so the first write uses it directly.
    cache()->store()->put('vault:approle:token', 'stale-token', 3600);

    Http::fake([
        '*/v1/auth/approle/login' => Http::response([
            'auth' => ['client_token' => 'fresh-token', 'lease_duration' => 3600],
        ], 200),
        '*/v1/secret/data/*' => fn ($request) => $request->hasHeader('X-Vault-Token', 'fresh-token')
            ? Http::response(['data' => ['data' => []]], 200)
            : Http::response('permission denied', 403),
    ]);

    $client = new VaultClient(
        auth: new AppRoleAuthenticator(
            address: 'http://vault.test:8200',
            roleId: 'role-id',
            secretId: 'secret-id',
            cache: cache()->store(),
        ),
        address: 'http://vault.test:8200',
        kvMount: 'secret',
        pathPrefix: 'laravel-vault-sample',
    );

    // Should not throw: the stale-token 403 triggers a refresh + retry that succeeds.
    $client->writeSecret('products/1', ['secret' => 'x']);

    Http::assertSentCount(3); // rejected write (stale) + login + retried write (fresh)
});
