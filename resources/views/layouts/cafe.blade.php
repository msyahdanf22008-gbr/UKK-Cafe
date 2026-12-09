<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Kedai Kopi Senja')</title>
    <link rel="stylesheet" href="{{ asset('css/cafe.css') }}">
</head>
<body>
    @auth
        <header class="topbar">
            <a class="brand" href="{{ route('login') }}">KEDAI KOPI SENJA</a>
            <nav>
                @if (auth()->user()->role === 'cashier')
                    <a href="{{ route('cashier.home') }}">Kasir</a>
                @elseif (auth()->user()->role === 'manager')
                    <a href="{{ route('manager.home') }}">Manajer</a>
                @else
                    <a href="{{ route('customer.home') }}">Pesanan</a>
                @endif
                <a href="{{ route('password.edit') }}">Ganti password</a>
                <span>{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="nav-button">Keluar</button></form>
            </nav>
        </header>
    @endauth

    <main class="page">
        @if (session('success')) <div class="notice notice-success">{{ session('success') }}</div> @endif
        @if (session('warning')) <div class="notice notice-warning">{{ session('warning') }}</div> @endif
        @if (session('error')) <div class="notice notice-error">{{ session('error') }}</div> @endif
        @if (session('temporary_password')) <div class="notice notice-warning"><strong>{{ session('temporary_password') }}</strong></div> @endif
        @if ($errors->any())
            <div class="notice notice-error">
                <strong>Periksa kembali data berikut:</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
