@extends('layouts.cafe')

@section('title', 'Manajer - Kedai Kopi Senja')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">RINGKASAN USAHA</p><h1>Manajer</h1><p class="muted">Kelola bahan, menu, stok, dan pantau hasil penjualan.</p></div>
    <div class="date-label">{{ now()->translatedFormat('l, d F Y') }}</div>
</div>

<section class="summary-grid">
    <div class="summary-card"><span>Jumlah bahan</span><strong>{{ $ingredients->count() }}</strong></div>
    <div class="summary-card"><span>Menu aktif</span><strong>{{ $menus->where('is_active', true)->count() }}</strong></div>
    <div class="summary-card"><span>Bahan menipis</span><strong>{{ $lowStock->count() }}</strong></div>
    <div class="summary-card"><span>Harga Supplier terakhir</span><strong class="small-value">{{ $lastPriceUpdate ? \Illuminate\Support\Carbon::parse($lastPriceUpdate)->format('d/m/Y H:i') : 'Belum ada' }}</strong></div>
</section>

<div class="two-column">
    <section class="panel">
        <h2>Tambah bahan</h2>
        <form method="post" action="{{ route('manager.ingredients.store') }}" class="stack-form">
            @csrf
            <label>Nama bahan<input name="name" value="{{ old('name') }}" required maxlength="120"></label>
            <div class="form-grid">
                <label>Satuan dasar
                    <select name="base_unit" required><option value="g">g</option><option value="ml">ml</option><option value="pcs">pcs</option></select>
                </label>
                <label>Stok awal<input type="number" step="0.001" min="0" name="stock" value="{{ old('stock', 0) }}" required></label>
                <label>Batas minimum<input type="number" step="0.001" min="0" name="minimum_stock" value="{{ old('minimum_stock', 0) }}" required></label>
                <label>Harga per satuan dasar (Rp)<input type="number" step="0.01" min="0" name="price_per_unit" value="{{ old('price_per_unit', 0) }}" required></label>
            </div>
            <button class="button button-primary">Simpan bahan</button>
        </form>
    </section>

    <section class="panel">
        <h2>Stok masuk</h2>
        <p class="muted">Jumlah dicatat menggunakan satuan dasar bahan.</p>
        <form method="post" action="{{ route('manager.purchases.store') }}" class="stack-form">
            @csrf
            <label>Bahan
                <select name="ingredient_id" required>
                    @foreach ($ingredients as $ingredient)<option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>@endforeach
                </select>
            </label>
            <div class="form-grid">
                <label>Tanggal<input type="date" name="purchased_on" value="{{ old('purchased_on', now()->toDateString()) }}" required></label>
                <label>Jumlah masuk<input type="number" step="0.001" min="0.001" name="quantity" required></label>
            </div>
            <button class="button button-primary">Catat pembelian</button>
        </form>
    </section>
</div>

<section class="panel">
    <div class="section-heading"><div><h2>Daftar bahan</h2><p class="muted">Nama bahan tidak boleh berbeda hanya karena kapital atau spasi.</p></div>
        <form method="post" action="{{ route('manager.supplier.refresh') }}">@csrf<button class="button button-light">Perbarui harga Supplier</button></form>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Bahan</th><th>Stok</th><th>Minimum</th><th>Harga/satuan</th><th>Pembaruan harga</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse ($ingredients as $ingredient)
                <tr>
                    <td><strong>{{ $ingredient->name }}</strong><br><span class="muted">{{ $ingredient->base_unit }}</span>
                        @if ((float) $ingredient->stock <= (float) $ingredient->minimum_stock)<span class="status status-empty">Menipis</span>@endif
                    </td>
                    <td>{{ number_format($ingredient->stock, 3, ',', '.') }}</td>
                    <td>{{ number_format($ingredient->minimum_stock, 3, ',', '.') }}</td>
                    <td>Rp{{ number_format($ingredient->price_per_unit, 2, ',', '.') }}</td>
                    <td>{{ $ingredient->price_updated_at?->format('d/m/Y H:i') ?? 'Belum diperbarui' }}</td>
                    <td>
                        <details class="inline-details"><summary>Ubah</summary>
                            <form method="post" action="{{ route('manager.ingredients.update', $ingredient) }}" class="stack-form compact-form">
                                @csrf @method('PUT')
                                <label>Nama<input name="name" value="{{ $ingredient->name }}" required></label>
                                <label>Satuan
                                    <select name="base_unit"><option value="g" @selected($ingredient->base_unit === 'g')>g</option><option value="ml" @selected($ingredient->base_unit === 'ml')>ml</option><option value="pcs" @selected($ingredient->base_unit === 'pcs')>pcs</option></select>
                                </label>
                                <label>Batas minimum<input type="number" step="0.001" min="0" name="minimum_stock" value="{{ $ingredient->minimum_stock }}" required></label>
                                <label>Harga per satuan<input type="number" step="0.01" min="0" name="price_per_unit" value="{{ $ingredient->price_per_unit }}" required></label>
                                <button class="button button-primary">Simpan</button>
                            </form>
                        </details>
                        <form method="post" action="{{ route('manager.ingredients.destroy', $ingredient) }}" class="inline-form" onsubmit="return confirm('Hapus bahan ini?')">
                            @csrf @method('DELETE')<button class="text-button text-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty <tr><td colspan="6">Belum ada bahan.</td></tr> @endforelse
            </tbody>
        </table>
    </div>
</section>

<div class="two-column">
    <section class="panel">
        <h2>Tambah menu dan resep</h2>
        <form method="post" action="{{ route('manager.menus.store') }}" class="stack-form recipe-form">
            @csrf
            <label>Nama menu<input name="name" required maxlength="120"></label>
            <div class="form-grid">
                <label>Kategori<input name="category" value="Minuman" required maxlength="60"></label>
                <label>Harga jual (Rp)<input type="number" step="0.01" min="0" name="price" required></label>
            </div>
            <label class="check-label"><input type="checkbox" name="is_active" value="1" checked> Menu aktif</label>
            <div class="recipe-rows">
                <label>Bahan resep
                    <select name="ingredients[0][ingredient_id]" required>
                        @foreach ($ingredients as $ingredient)<option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>@endforeach
                    </select>
                </label>
                <label>Takaran<input type="number" step="0.001" min="0.001" name="ingredients[0][quantity]" required></label>
            </div>
            <button type="button" class="button button-light add-recipe-row">Tambah bahan resep</button>
            <button class="button button-primary">Simpan menu</button>
        </form>
    </section>

    <section class="panel">
        <h2>Bahan menipis</h2>
        @forelse ($lowStock as $ingredient)
            <div class="simple-row"><span>{{ $ingredient->name }}</span><strong>{{ number_format($ingredient->stock, 3, ',', '.') }} / {{ number_format($ingredient->minimum_stock, 3, ',', '.') }} {{ $ingredient->base_unit }}</strong></div>
        @empty <p class="muted">Tidak ada bahan di bawah batas minimum.</p> @endforelse
        <h3 class="subheading">Stok masuk terakhir</h3>
        @forelse ($purchases as $purchase)
            <div class="simple-row"><span>{{ $purchase->ingredient->name }} · {{ $purchase->purchased_on->format('d/m/Y') }}</span><strong>+{{ number_format($purchase->quantity, 3, ',', '.') }}</strong></div>
        @empty <p class="muted">Belum ada transaksi stok masuk.</p> @endforelse
    </section>
</div>

<section class="panel">
    <h2>Menu, resep, HPP, dan margin</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Menu</th><th>Resep</th><th>Harga jual</th><th>HPP</th><th>Margin</th><th>Status</th><th>Kelola</th></tr></thead>
            <tbody>
            @forelse ($menus as $menu)
                <tr>
                    <td><strong>{{ $menu->name }}</strong><br><span class="muted">{{ $menu->category }}</span></td>
                    <td>{{ $menu->ingredients->map(fn ($ingredient) => $ingredient->name.' '.$ingredient->pivot->quantity.' '.$ingredient->base_unit)->join(', ') ?: 'Belum ada resep' }}</td>
                    <td>Rp{{ number_format($menu->price, 0, ',', '.') }}</td>
                    <td>Rp{{ number_format($menu->cost, 0, ',', '.') }}</td>
                    <td>Rp{{ number_format($menu->margin, 0, ',', '.') }}</td>
                    <td>{{ $menu->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                    <td>
                        <details class="inline-details"><summary>Ubah menu/resep</summary>
                            <form method="post" action="{{ route('manager.menus.update', $menu) }}" class="stack-form compact-form recipe-form">
                                @csrf @method('PUT')
                                <label>Nama<input name="name" value="{{ $menu->name }}" required></label>
                                <label>Kategori<input name="category" value="{{ $menu->category }}" required></label>
                                <label>Harga jual<input type="number" step="0.01" min="0" name="price" value="{{ $menu->price }}" required></label>
                                <label class="check-label"><input type="checkbox" name="is_active" value="1" @checked($menu->is_active)> Menu aktif</label>
                                <div class="recipe-rows">
                                    @foreach ($menu->ingredients as $index => $ingredient)
                                        <label>Bahan resep
                                            <select name="ingredients[{{ $index }}][ingredient_id]" required>
                                                @foreach ($ingredients as $option)<option value="{{ $option->id }}" @selected($option->id === $ingredient->id)>{{ $option->name }} ({{ $option->base_unit }})</option>@endforeach
                                            </select>
                                        </label>
                                        <label>Takaran<input type="number" step="0.001" min="0.001" name="ingredients[{{ $index }}][quantity]" value="{{ $ingredient->pivot->quantity }}" required></label>
                                    @endforeach
                                </div>
                                <button type="button" class="button button-light add-recipe-row">Tambah bahan resep</button>
                                <button class="button button-primary">Simpan perubahan</button>
                            </form>
                        </details>
                    </td>
                </tr>
            @empty <tr><td colspan="7">Belum ada menu.</td></tr> @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="section-heading"><div><h2>Laporan penjualan</h2><p class="muted">Pendapatan memakai harga saat pesanan dibuat.</p></div>
        <form method="get" action="{{ route('manager.home') }}" class="filter-form">
            <label>Dari<input type="date" name="start" value="{{ $start->toDateString() }}"></label>
            <label>Sampai<input type="date" name="end" value="{{ $end->toDateString() }}"></label>
            <button class="button button-light">Tampilkan</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data-table"><thead><tr><th>Menu</th><th>Jumlah terjual</th><th>Omzet item</th></tr></thead>
            <tbody>@forelse ($sales as $name => $sale)
                <tr><td>{{ $name }}</td><td>{{ $sale['quantity'] }}</td><td>Rp{{ number_format($sale['revenue'], 0, ',', '.') }}</td></tr>
            @empty<tr><td colspan="3">Belum ada penjualan pada periode ini.</td></tr>@endforelse</tbody>
        </table>
    </div>
</section>

<script>
document.querySelectorAll('.recipe-form').forEach((form) => {
    let nextIndex = form.querySelectorAll('.recipe-rows select').length;
    form.querySelector('.add-recipe-row').addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'recipe-rows';
        row.innerHTML = `<label>Bahan resep<select name="ingredients[${nextIndex}][ingredient_id]" required>${form.querySelector('.recipe-rows select').innerHTML}</select></label><label>Takaran<input type="number" step="0.001" min="0.001" name="ingredients[${nextIndex}][quantity]" required></label>`;
        form.querySelector('.recipe-rows:last-of-type').after(row);
        nextIndex++;
    });
});
</script>
@endsection
