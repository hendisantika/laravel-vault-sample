<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Products') &middot; Laravel + Vault</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800 min-h-screen">
    <header class="bg-gray-900 text-white">
        <div class="max-w-4xl mx-auto px-4 py-4 flex items-center justify-between">
            <a href="{{ route('products.index') }}" class="text-lg font-semibold flex items-center gap-2">
                <span>🔐</span> Products <span class="text-gray-400 font-normal text-sm">+ HashiCorp Vault</span>
            </a>
            <a href="{{ route('products.create') }}"
               class="bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-medium px-3 py-2 rounded">
                + New product
            </a>
        </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 py-8">
        @if (session('status'))
            <div class="mb-4 rounded bg-emerald-100 border border-emerald-300 text-emerald-800 px-4 py-3">
                {{ session('status') }}
            </div>
        @endif

        @if (session('warning'))
            <div class="mb-4 rounded bg-amber-100 border border-amber-300 text-amber-800 px-4 py-3">
                {{ session('warning') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-4 rounded bg-red-100 border border-red-300 text-red-800 px-4 py-3">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
