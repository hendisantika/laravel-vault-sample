<?php

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Authenticate via AppRole (the default) with faked credentials.
    config()->set('vault.auth.approle.role_id', 'test-role-id');
    config()->set('vault.auth.approle.secret_id', 'test-secret-id');

    // Default: AppRole login succeeds and every KV call succeeds, reading
    // back a known secret.
    Http::fake([
        '*/v1/auth/approle/login' => Http::response([
            'auth' => ['client_token' => 'hvs.test-token', 'lease_duration' => 3600],
        ], 200),
        '*/v1/secret/data/*' => Http::response(['data' => ['data' => ['secret' => 'sk_live_seeded']]], 200),
        '*/v1/secret/metadata/*' => Http::response('', 204),
    ]);
});

it('lists products', function () {
    $product = Product::factory()->create();

    $this->get(route('products.index'))
        ->assertOk()
        ->assertSee($product->name);
});

it('creates a product and stores its secret in Vault', function () {
    $response = $this->post(route('products.store'), [
        'name' => 'Widget',
        'sku' => 'SKU-0001-ABC',
        'description' => 'A widget',
        'price' => 19.99,
        'secret' => 'sk_live_topsecret',
    ]);

    $product = Product::firstWhere('sku', 'SKU-0001-ABC');

    $response->assertRedirect(route('products.show', $product));
    $this->assertDatabaseHas('products', ['sku' => 'SKU-0001-ABC', 'name' => 'Widget']);
    $this->assertDatabaseMissing('products', ['name' => 'sk_live_topsecret']);

    Http::assertSent(function ($request) use ($product) {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), "/v1/secret/data/laravel-vault-sample/products/{$product->id}")
            && $request->hasHeader('X-Vault-Token', 'hvs.test-token') // token issued by AppRole login
            && $request['data'] === ['secret' => 'sk_live_topsecret'];
    });
});

it('validates required fields on create', function () {
    $this->post(route('products.store'), [])
        ->assertSessionHasErrors(['name', 'sku', 'price']);
});

it('shows a product with its secret hydrated from Vault', function () {
    $product = Product::factory()->create();

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertSee('sk_live_seeded');
});

it('updates a product and rewrites the secret in Vault', function () {
    $product = Product::factory()->create(['name' => 'Old name']);

    $response = $this->put(route('products.update', $product), [
        'name' => 'New name',
        'sku' => $product->sku,
        'price' => 42,
        'secret' => 'sk_live_rotated',
    ]);

    $response->assertRedirect(route('products.show', $product));
    $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'New name']);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), '/v1/secret/data/')
        && $request['data'] === ['secret' => 'sk_live_rotated']);
});

it('deletes a product and removes its Vault secret', function () {
    $product = Product::factory()->create();

    $this->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'));

    $this->assertDatabaseMissing('products', ['id' => $product->id]);

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), "/v1/secret/metadata/laravel-vault-sample/products/{$product->id}"));
});
