@extends('layouts.cafe')

@section('title', 'Ganti password - Kedai Kopi Senja')

@section('content')
<section class="auth-box">
    <p class="eyebrow">KEAMANAN AKUN</p>
    <h1>Ganti password</h1>
    <form method="post" action="{{ route('password.update') }}" class="stack-form">
        @csrf
        @method('PUT')
        <label>Password saat ini
            <input type="password" name="current_password" required autocomplete="current-password">
        </label>
        <label>Password baru (minimal 8 karakter)
            <input type="password" name="password" required minlength="8" autocomplete="new-password">
        </label>
        <label>Ulangi password baru
            <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        </label>
        <button class="button button-primary">Simpan password</button>
    </form>
</section>
@endsection
