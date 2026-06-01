@extends('layouts.app')

@section('title', 'New product')

@section('content')
    <h1 class="text-2xl font-semibold mb-6">New product</h1>

    <form action="{{ route('products.store') }}" method="POST" class="bg-white rounded shadow p-6">
        @csrf
        @include('products._form')
    </form>
@endsection
