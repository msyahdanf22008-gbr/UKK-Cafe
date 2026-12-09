@extends('layouts.cafe')

@section('title', 'Kasir - Kedai Kopi Senja')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">OPERASIONAL</p><h1>Kasir</h1><p class="muted">Catat pesanan dan teruskan ke barista.</p></div>
    <div class="date-label">{{ now()->translatedFormat('l, d F Y') }}</div>
</div>

<div class="two-column">
    <section class="panel">
        <h2>Pesanan baru</h2>
        <form method="post" action="{{ route('cashier.orders.store') }}">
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
                            <input type="number" name="items[{{ $menu->id }}]" min="0" max="50" value="{{ old('items.'.$menu->id, 0) }}" @disabled(! $available)>
                        </label>
                    </div>
                @empty
                    <p class="muted">Belum ada menu.</p>
                @endforelse
            </div>
            <div class="form-grid">
                <label>Meja (opsional)<input type="number" name="table_number" min="1" max="10" value="{{ old('table_number') }}"></label>
                <label>Metode bayar
                    <select name="payment_method" required>
                        <option value="Tunai">Tunai</option><option value="QRIS" @selected(old('payment_method') === 'QRIS')>QRIS</option>
                    </select>
                </label>
            </div>
            <button class="button button-primary">Buat pesanan</button>
        </form>
    </section>

    <section class="panel">
        <h2>Pesanan berjalan</h2>
        @forelse ($orders as $order)
            <article class="order-card">
                <div class="order-title">
                    <strong>#{{ $order->id }} · {{ $order->customer?->name ?? 'Pesanan kasir' }}</strong>
                    <span class="status">{{ $order->status }}</span>
                </div>
                <p class="muted">{{ $order->items->map(fn ($item) => $item->menu_name.' × '.$item->quantity)->join(', ') }}</p>
                <p>Rp{{ number_format($order->total, 0, ',', '.') }} · {{ $order->payment_method }}</p>
                <div class="button-row">
                    <a class="button button-light" href="{{ route('cashier.receipt', $order) }}">Lihat struk</a>
                    @if ($order->status === 'Baru')
                        <form method="post" action="{{ route('cashier.orders.status', $order) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="Diproses"><button class="button button-primary">Mulai proses</button></form>
                        <form method="post" action="{{ route('cashier.orders.cancel', $order) }}" onsubmit="return confirm('Batalkan pesanan dan kembalikan stok?')">@csrf @method('PATCH')<button class="button button-danger">Batalkan</button></form>
                    @else
                        <form method="post" action="{{ route('cashier.orders.status', $order) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="Selesai"><button class="button button-primary">Tandai selesai</button></form>
                    @endif
                </div>
            </article>
        @empty
            <p class="muted">Tidak ada pesanan yang sedang berjalan.</p>
        @endforelse
    </section>
</div>

<section class="panel">
    <h2>Reset password pelanggan</h2>
    <p class="muted">Password sementara hanya ditampilkan setelah reset. Pelanggan wajib menggantinya saat masuk.</p>
    <div class="customer-list">
        @forelse ($customers as $customer)
            <div class="customer-row">
                <span>{{ $customer->name }} · {{ $customer->phone }}</span>
                <form method="post" action="{{ route('cashier.customers.reset', $customer) }}" onsubmit="return confirm('Reset password pelanggan ini?')">
                    @csrf<button class="button button-light">Reset password</button>
                </form>
            </div>
        @empty
            <p class="muted">Belum ada akun pelanggan.</p>
        @endforelse
    </div>
</section>
@endsection
