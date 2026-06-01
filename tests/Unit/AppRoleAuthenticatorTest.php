<?php

use App\Services\Vault\AppRoleAuthenticator;
use App\Services\Vault\VaultException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function authenticator(array $overrides = []): AppRoleAuthenticator
{
    return new AppRoleAuthenticator(
        address: 'http://vault.test:8200',
        roleId: $overrides['roleId'] ?? 'the-role-id',
        secretId: $overrides['secretId'] ?? 'the-secret-id',
        cache: cache()->store(),
        mount: $overrides['mount'] ?? 'approle',
    );
}

it('logs in with role_id and secret_id and returns the client token', function () {
    Http::fake([
        '*/v1/auth/approle/login' => Http::response([
            'auth' => ['client_token' => 'hvs.fresh', 'lease_duration' => 3600],
        ], 200),
    ]);

    expect(authenticator()->token())->toBe('hvs.fresh');

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request->url() === 'http://vault.test:8200/v1/auth/approle/login'
            && $request['role_id'] === 'the-role-id'
            && $request['secret_id'] === 'the-secret-id';
    });
});

it('caches the token for its lease and does not log in again', function () {
    Http::fake([
        '*/v1/auth/approle/login' => Http::response([
            'auth' => ['client_token' => 'hvs.cached', 'lease_duration' => 3600],
        ], 200),
    ]);

    $auth = authenticator();

    expect($auth->token())->toBe('hvs.cached');
    expect($auth->token())->toBe('hvs.cached');

    Http::assertSentCount(1);
    expect(cache()->store()->get('vault:approle:token'))->toBe('hvs.cached');
});

it('forces a new login on refresh', function () {
    Http::fake([
        '*/v1/auth/approle/login' => Http::sequence()
            ->push(['auth' => ['client_token' => 'hvs.first', 'lease_duration' => 3600]], 200)
            ->push(['auth' => ['client_token' => 'hvs.second', 'lease_duration' => 3600]], 200),
    ]);

    $auth = authenticator();

    expect($auth->token())->toBe('hvs.first');
    expect($auth->refresh())->toBe('hvs.second');

    Http::assertSentCount(2);
});

it('throws when credentials are missing', function () {
    authenticator(['roleId' => '', 'secretId' => ''])->token();
})->throws(VaultException::class);

it('throws when login is rejected', function () {
    Http::fake([
        '*/v1/auth/approle/login' => Http::response('invalid role or secret id', 400),
    ]);

    authenticator()->token();
})->throws(VaultException::class);
