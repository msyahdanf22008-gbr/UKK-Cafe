@extends('layouts.cafe')

@section('title', 'Struk pesanan #'.$order->id)

@section('content')
<section class="receipt panel">
    <p class="eyebrow">KEDAI KOPI SENJA</p>
    <h1>Struk pesanan #{{ $order->id }}</h1>
    <p class="muted">{{ $order->created_at->format('d/m/Y H:i') }} · {{ $order->payment_method }} · {{ $order->status }}</p>
    @if ($order->table_number)<p>Meja {{ $order->table_number }}</p>@endif
    <table class="data-table">
        <thead><tr><th>Menu</th><th>Jumlah</th><th>Harga</th><th>Total</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr><td>{{ $item->menu_name }}</td><td>{{ $item->quantity }}</td><td>Rp{{ number_format($item->unit_price, 0, ',', '.') }}</td><td>Rp{{ number_format($item->line_total, 0, ',', '.') }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <div class="totals">
        <div><span>Subtotal</span><strong>Rp{{ number_format($order->subtotal, 0, ',', '.') }}</strong></div>
        <div><span>Service charge (5%)</span><strong>Rp{{ number_format($order->service_charge, 0, ',', '.') }}</strong></div>
        <div><span>Pajak (10%)</span><strong>Rp{{ number_format($order->tax, 0, ',', '.') }}</strong></div>
        <div class="grand-total"><span>Total</span><strong>Rp{{ number_format($order->total, 0, ',', '.') }}</strong></div>
    </div>
    <p class="muted">Metode pembayaran dicatat di sistem; penerimaan pembayaran dilakukan di luar sistem.</p>
    <button class="button button-light" onclick="window.print()">Cetak struk</button>
    @if (auth()->user()->role === 'customer')
        <a class="button button-light" href="{{ route('customer.home') }}">Kembali ke pesanan</a>
    @else
        <a class="button button-light" href="{{ route('cashier.home') }}">Kembali ke kasir</a>
    @endif
</section>
@endsection
