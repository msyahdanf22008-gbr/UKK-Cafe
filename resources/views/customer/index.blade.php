@extends('layouts.cafe')

@section('title', 'Pesan menu - Kedai Kopi Senja')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">PELANGGAN</p><h1>Selamat datang, {{ auth()->user()->name }}</h1><p class="muted">Pilih menu dan nomor meja untuk membuat pesanan.</p></div>
</div>

<div class="two-column">
    <section class="panel">
        <h2>Buat pesanan</h2>
        <form method="post" action="{{ route('customer.orders.store') }}">
            @csrf
            <div class="menu-list">
                @forelse ($menus as $menu)
                    @php($available = $menu->canBeOrdered())
                    <div class="menu-row">
                        <div>
                            <strong>{{ $menu->name }}</strong>
                            <span class="muted">{{ $menu->category }} · Rp{{ number_format($menu->price, 0, ',', '.') }}</span>
                            @unless ($available)<span class="status status-empty">{{ $menu->ingredients->isEmpty() ? 'Belum ada resep' : 'Habis' }}</span>@endunless
                        </div>
                        <label class="quantity-field">Jumlah
                            <input type="number" name="items[{{ $menu->id }}]" min="0" max="50" value="0" @disabled(! $available)>
                        </label>
                    </div>
                @empty <p class="muted">Belum ada menu aktif yang dapat dipesan.</p> @endforelse
            </div>
            <div class="form-grid">
                <label>Nomor meja
                    <select name="table_number" required><option value="">Pilih meja</option>@for ($table = 1; $table <= 10; $table++)<option value="{{ $table }}" @selected(old('table_number') == $table)>Meja {{ $table }}</option>@endfor</select>
                </label>
                <label>Metode bayar
                    <select name="payment_method" required><option value="Tunai">Tunai</option><option value="QRIS" @selected(old('payment_method') === 'QRIS')>QRIS</option></select>
                </label>
            </div>
            <button class="button button-primary">Kirim pesanan</button>
            <p class="muted small-note">Pembayaran dicatat sebagai Tunai atau QRIS. Untuk pembatalan, hubungi kasir.</p>
        </form>
    </section>

    <section class="panel">
        <h2>Riwayat dan status pesanan</h2>
        @forelse ($orders as $order)
            <article class="order-card">
                <div class="order-title"><strong>Pesanan #{{ $order->id }}</strong><span class="status {{ $order->status === 'Selesai' ? 'status-done' : '' }}">{{ $order->status }}</span></div>
                <p class="muted">{{ $order->created_at->format('d/m/Y H:i') }} · Meja {{ $order->table_number }}</p>
                <p>{{ $order->items->map(fn ($item) => $item->menu_name.' × '.$item->quantity)->join(', ') }}</p>
                <strong>Rp{{ number_format($order->total, 0, ',', '.') }}</strong>
                <p><a class="button button-light" href="{{ route('customer.orders.show', $order->id) }}">Lihat status dan struk</a></p>
            </article>
        @empty <p class="muted">Belum ada pesanan.</p> @endforelse
    </section>
</div>
@endsection
