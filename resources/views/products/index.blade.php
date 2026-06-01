@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <h1 class="text-2xl font-semibold mb-6">Products</h1>

    @if ($products->isEmpty())
        <div class="bg-white rounded shadow p-8 text-center text-gray-500">
            No products yet. <a href="{{ route('products.create') }}" class="text-emerald-600 hover:underline">Create the first one</a>.
        </div>
    @else
        <div class="bg-white rounded shadow overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3 text-right">Price</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($products as $product)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium">
                                <a href="{{ route('products.show', $product) }}" class="hover:underline">{{ $product->name }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $product->sku }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format((float) $product->price, 2) }}</td>
                            <td class="px-4 py-3 text-right space-x-3">
                                <a href="{{ route('products.edit', $product) }}" class="text-indigo-600 hover:underline">Edit</a>
                                <form action="{{ route('products.destroy', $product) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Delete this product and its Vault secret?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $products->links() }}
        </div>
    @endif
@endsection
