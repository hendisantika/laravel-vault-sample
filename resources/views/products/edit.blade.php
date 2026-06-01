@extends('layouts.app')

@section('title', 'Edit product')

@section('content')
    <h1 class="text-2xl font-semibold mb-6">Edit {{ $product->name }}</h1>

    <form action="{{ route('products.update', $product) }}" method="POST" class="bg-white rounded shadow p-6">
        @csrf
        @method('PUT')
        @include('products._form')
    </form>
@endsection
