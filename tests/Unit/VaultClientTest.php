<?php

use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function client(): VaultClient
{
    return new VaultClient(
        address: 'http://vault.test:8200',
        token: 'test-token',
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
        'vault.test:8200/*' => Http::response('permission denied', 403),
    ]);

    client()->writeSecret('products/1', ['secret' => 'x']);
})->throws(VaultException::class);
