@extends('layouts.cafe')

@section('title', 'Daftar pelanggan - Kedai Kopi Senja')

@section('content')
<section class="auth-box">
    <p class="eyebrow">AKUN PELANGGAN</p>
    <h1>Daftar pelanggan</h1>
    <p class="muted">Nomor HP harus 10–15 angka. Password minimal 8 karakter.</p>
    <form method="post" action="{{ route('register.store') }}" class="stack-form">
        @csrf
        <label>Nama
            <input name="name" value="{{ old('name') }}" required maxlength="120">
        </label>
        <label>Nomor HP
            <input name="phone" value="{{ old('phone') }}" inputmode="numeric" required pattern="[0-9]{10,15}">
        </label>
        <label>Password
            <input type="password" name="password" required minlength="8">
        </label>
        <label>Ulangi password
            <input type="password" name="password_confirmation" required minlength="8">
        </label>
        <button class="button button-primary">Buat akun</button>
    </form>
    <p class="muted">Sudah terdaftar? <a href="{{ route('login') }}">Masuk</a>.</p>
</section>
@endsection
