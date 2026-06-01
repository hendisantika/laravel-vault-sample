@extends('layouts.app')

@section('title', $product->name)

@section('content')
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold">{{ $product->name }}</h1>
        <div class="space-x-3">
            <a href="{{ route('products.edit', $product) }}"
               class="bg-indigo-500 hover:bg-indigo-600 text-white text-sm font-medium px-3 py-2 rounded">Edit</a>
            <a href="{{ route('products.index') }}" class="text-gray-600 hover:underline">Back</a>
        </div>
    </div>

    <div class="bg-white rounded shadow divide-y divide-gray-100">
        <div class="px-6 py-4 flex justify-between">
            <span class="text-gray-500">SKU</span>
            <span class="font-medium">{{ $product->sku }}</span>
        </div>
        <div class="px-6 py-4 flex justify-between">
            <span class="text-gray-500">Price</span>
            <span class="font-medium">{{ number_format((float) $product->price, 2) }}</span>
        </div>
        <div class="px-6 py-4">
            <span class="text-gray-500 block mb-1">Description</span>
            <p>{{ $product->description ?: '—' }}</p>
        </div>
        <div class="px-6 py-4 bg-indigo-50">
            <span class="text-indigo-700 block mb-1 flex items-center gap-2">🔐 Secret (from HashiCorp Vault)</span>
            @if (filled($product->secret))
                <code class="block bg-white border border-indigo-200 rounded px-3 py-2 font-mono text-sm break-all">{{ $product->secret }}</code>
            @else
                <p class="text-gray-500 italic">No secret stored in Vault for this product.</p>
            @endif
        </div>
    </div>
@endsection
