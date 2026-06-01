@php($isEdit = $product->exists)

<div class="space-y-5">
    <div>
        <label for="name" class="block text-sm font-medium mb-1">Name</label>
        <input type="text" name="name" id="name"
               value="{{ old('name', $product->name) }}"
               class="w-full rounded border-gray-300 shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
               required>
    </div>

    <div>
        <label for="sku" class="block text-sm font-medium mb-1">SKU</label>
        <input type="text" name="sku" id="sku"
               value="{{ old('sku', $product->sku) }}"
               class="w-full rounded border-gray-300 shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
               required>
    </div>

    <div>
        <label for="price" class="block text-sm font-medium mb-1">Price</label>
        <input type="number" step="0.01" min="0" name="price" id="price"
               value="{{ old('price', $product->price) }}"
               class="w-full rounded border-gray-300 shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
               required>
    </div>

    <div>
        <label for="description" class="block text-sm font-medium mb-1">Description</label>
        <textarea name="description" id="description" rows="3"
                  class="w-full rounded border-gray-300 shadow-sm focus:ring-emerald-500 focus:border-emerald-500">{{ old('description', $product->description) }}</textarea>
    </div>

    <div class="rounded border border-dashed border-indigo-300 bg-indigo-50 p-4">
        <label for="secret" class="block text-sm font-medium mb-1 flex items-center gap-2">
            🔐 Secret / Supplier API key
            <span class="text-xs font-normal text-indigo-600">stored in HashiCorp Vault, never in the database</span>
        </label>
        <input type="text" name="secret" id="secret"
               value="{{ old('secret', $product->secret) }}"
               placeholder="{{ $isEdit ? 'Leave blank to keep the current secret' : 'e.g. sk_live_...' }}"
               class="w-full rounded border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
    </div>

    <div class="flex items-center gap-3">
        <button type="submit"
                class="bg-emerald-500 hover:bg-emerald-600 text-white font-medium px-4 py-2 rounded">
            {{ $isEdit ? 'Update product' : 'Create product' }}
        </button>
        <a href="{{ route('products.index') }}" class="text-gray-600 hover:underline">Cancel</a>
    </div>
</div>
