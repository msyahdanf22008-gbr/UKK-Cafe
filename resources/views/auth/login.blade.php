@extends('layouts.cafe')

@section('title', 'Masuk - Kedai Kopi Senja')

@section('content')
<section class="auth-box">
    <p class="eyebrow">KEDAI KOPI SENJA</p>
    <h1>Masuk ke sistem</h1>
    <p class="muted">Gunakan akun kasir, manajer, atau pelanggan.</p>
    <form method="post" action="{{ route('login.store') }}" class="stack-form">
        @csrf
        <label>Email atau nomor HP
            <input name="identifier" value="{{ old('identifier') }}" autocomplete="username" required autofocus>
        </label>
        <label>Password
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="button button-primary">Masuk</button>
    </form>
    <p class="muted">Belum punya akun pelanggan? <a href="{{ route('register') }}">Daftar di sini</a>.</p>
</section>
@endsection
