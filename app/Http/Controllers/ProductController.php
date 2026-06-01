<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly VaultClient $vault) {}

    public function index(): View
    {
        $products = Product::latest()->paginate(10);

        return view('products.index', compact('products'));
    }

    public function create(): View
    {
        return view('products.create', ['product' => new Product]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $secret = $data['secret'] ?? null;
        unset($data['secret']);

        $product = Product::create($data);

        if (filled($secret)) {
            try {
                $this->vault->writeSecret($product->vaultPath(), ['secret' => $secret]);
            } catch (VaultException $e) {
                return $this->redirectWithVaultWarning($product, $e, 'created');
            }
        }

        return redirect()
            ->route('products.show', $product)
            ->with('status', 'Product created and its secret was stored in Vault.');
    }

    public function show(Product $product): View
    {
        $this->hydrateSecret($product);

        return view('products.show', compact('product'));
    }

    public function edit(Product $product): View
    {
        $this->hydrateSecret($product);

        return view('products.edit', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $secret = $data['secret'] ?? null;
        unset($data['secret']);

        $product->update($data);

        if (filled($secret)) {
            try {
                $this->vault->writeSecret($product->vaultPath(), ['secret' => $secret]);
            } catch (VaultException $e) {
                return $this->redirectWithVaultWarning($product, $e, 'updated');
            }
        }

        return redirect()
            ->route('products.show', $product)
            ->with('status', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        try {
            $this->vault->deleteSecret($product->vaultPath());
        } catch (VaultException $e) {
            Log::warning('Failed to delete Vault secret for product '.$product->getKey(), ['exception' => $e]);
        }

        $product->delete();

        return redirect()
            ->route('products.index')
            ->with('status', 'Product deleted and its Vault secret removed.');
    }

    /**
     * Populate the product's transient secret from Vault, tolerating outages.
     */
    private function hydrateSecret(Product $product): void
    {
        try {
            $product->secret = $this->vault->readSecret($product->vaultPath())['secret'] ?? null;
        } catch (VaultException $e) {
            Log::warning('Failed to read Vault secret for product '.$product->getKey(), ['exception' => $e]);
            session()->flash('warning', 'The product was saved, but its secret could not be read from Vault.');
        }
    }

    private function redirectWithVaultWarning(Product $product, VaultException $e, string $action): RedirectResponse
    {
        Log::warning("Failed to store Vault secret for product {$product->getKey()}", ['exception' => $e]);

        return redirect()
            ->route('products.show', $product)
            ->with('warning', "Product {$action}, but the secret could not be saved to Vault: {$e->getMessage()}");
    }
}
