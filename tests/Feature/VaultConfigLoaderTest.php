<?php

use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultConfigLoader;
use App\Services\Vault\VaultException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('vault.auth.method', 'token');
    config()->set('vault.auth.token', 'test-token');
    config()->set('vault.path_prefix', 'laravel-vault-sample');
    config()->set('vault.config.path', 'config');
    config()->set('vault.config.cache_ttl', 300);
    config()->set('vault.config.strict', false);
    config()->set('vault.config.map', [
        'app_key' => 'app.key',
        'db_password' => 'database.connections.mysql.password',
        'mail_password' => 'mail.mailers.smtp.password',
    ]);
});

function makeLoader(): VaultConfigLoader
{
    return new VaultConfigLoader(
        VaultClient::fromConfig(),
        app('config'),
        cache()->store('array'),
    );
}

it('merges secrets from Vault into config', function () {
    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response([
            'data' => ['data' => [
                'app_key' => 'base64:dmF1bHRfc3VwcGxpZWRfa2V5XzAwMDAwMDAwMDA=',
                'db_password' => 's3cret-db-pass',
                'mail_password' => 'mail-pass',
            ]],
        ], 200),
    ]);

    $applied = makeLoader()->load();

    expect($applied)->toBe(3)
        ->and(config('app.key'))->toBe('base64:dmF1bHRfc3VwcGxpZWRfa2V5XzAwMDAwMDAwMDA=')
        ->and(config('database.connections.mysql.password'))->toBe('s3cret-db-pass')
        ->and(config('mail.mailers.smtp.password'))->toBe('mail-pass');
});

it('maps redis and aws credentials to their config keys', function () {
    config()->set('vault.config.map', [
        'redis_password' => 'database.redis.default.password',
        'redis_cache_password' => 'database.redis.cache.password',
        'aws_access_key_id' => 'filesystems.disks.s3.key',
        'aws_secret_access_key' => 'filesystems.disks.s3.secret',
    ]);

    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response([
            'data' => ['data' => [
                'redis_password' => 'redis-secret',
                'redis_cache_password' => 'redis-secret',
                'aws_access_key_id' => 'AKIAEXAMPLE',
                'aws_secret_access_key' => 'aws-secret',
            ]],
        ], 200),
    ]);

    $applied = makeLoader()->load();

    expect($applied)->toBe(4)
        ->and(config('database.redis.default.password'))->toBe('redis-secret')
        ->and(config('database.redis.cache.password'))->toBe('redis-secret')
        ->and(config('filesystems.disks.s3.key'))->toBe('AKIAEXAMPLE')
        ->and(config('filesystems.disks.s3.secret'))->toBe('aws-secret');
});

it('only applies keys present in the bundle', function () {
    config()->set('database.connections.mysql.password', 'original');

    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response([
            'data' => ['data' => ['mail_password' => 'only-mail']],
        ], 200),
    ]);

    $applied = makeLoader()->load();

    expect($applied)->toBe(1)
        ->and(config('mail.mailers.smtp.password'))->toBe('only-mail')
        ->and(config('database.connections.mysql.password'))->toBe('original');
});

it('caches the bundle and does not refetch within the TTL', function () {
    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response([
            'data' => ['data' => ['mail_password' => 'cached-pass']],
        ], 200),
    ]);

    $loader = makeLoader();
    $loader->load();
    $loader->load();

    // token auth makes no login call, so the single request is the KV read.
    Http::assertSentCount(1);
});

it('refetches after refresh clears the cache', function () {
    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response([
            'data' => ['data' => ['mail_password' => 'p']],
        ], 200),
    ]);

    $loader = makeLoader();
    $loader->load();
    $loader->refresh();

    Http::assertSentCount(2);
});

it('falls back to existing config when Vault fails and strict is off', function () {
    config()->set('mail.mailers.smtp.password', 'env-pass');

    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response('boom', 500),
    ]);

    $applied = makeLoader()->load();

    expect($applied)->toBe(0)
        ->and(config('mail.mailers.smtp.password'))->toBe('env-pass');
});

it('aborts when Vault fails and strict is on', function () {
    config()->set('vault.config.strict', true);

    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response('boom', 500),
    ]);

    makeLoader()->load();
})->throws(VaultException::class);

it('seeds Vault from current config via vault:config-push', function () {
    config()->set('app.key', 'base64:current-app-key');
    config()->set('database.connections.mysql.password', 'current-db');
    config()->set('mail.mailers.smtp.password', ''); // empty -> skipped

    Http::fake([
        '*/v1/secret/data/laravel-vault-sample/config' => Http::response(['data' => []], 200),
    ]);

    $this->artisan('vault:config-push')
        ->assertSuccessful();

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/secret/data/laravel-vault-sample/config')
            && $request['data'] === [
                'app_key' => 'base64:current-app-key',
                'db_password' => 'current-db',
            ];
    });
});
