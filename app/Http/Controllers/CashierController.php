<?php

namespace App\Http\Controllers;

use App\Models\CafeOrder;
use App\Models\Menu;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashierController extends Controller
{
    public function index(): View
    {
        $menus = Menu::query()->with('ingredients')->orderBy('category')->orderBy('name')->get();
        $orders = CafeOrder::query()
            ->with(['items', 'customer'])
            ->whereIn('status', ['Baru', 'Diproses'])
            ->latest()
            ->get();
        $customers = User::query()->where('role', 'customer')->orderBy('name')->get();

        return view('cashier.index', compact('menus', 'orders', 'customers'));
    }

    public function storeOrder(Request $request, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:50'],
            'payment_method' => ['required', 'in:Tunai,QRIS'],
            'table_number' => ['nullable', 'integer', 'between:1,10'],
        ]);

        $order = $orders->create(
            $request->user(),
            $data['items'],
            $data['payment_method'],
            $data['table_number'] ?? null,
        );

        return redirect()->route('cashier.receipt', $order)->with('success', 'Pesanan berhasil dicatat.');
    }

    public function updateStatus(Request $request, CafeOrder $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:Diproses,Selesai']]);
        $orders->updateStatus($order, $data['status']);

        return redirect()->route('cashier.home')->with('success', 'Status pesanan diperbarui.');
    }

    public function cancel(CafeOrder $order, OrderService $orders): RedirectResponse
    {
        $orders->cancel($order);

        return redirect()->route('cashier.home')->with('success', 'Pesanan dibatalkan dan stok dikembalikan.');
    }

    public function receipt(CafeOrder $order): View
    {
        $order->load(['items', 'customer']);

        return view('orders.receipt', compact('order'));
    }

    public function resetCustomerPassword(User $customer): RedirectResponse
    {
        if ($customer->role !== 'customer') {
            throw ValidationException::withMessages(['customer' => 'Akun yang dipilih bukan pelanggan.']);
        }

        $temporaryPassword = Str::password(12);
        $customer->forceFill([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
        ])->save();

        return redirect()->route('cashier.home')->with(
            'temporary_password',
            "Password sementara {$customer->name}: {$temporaryPassword}"
        );
    }
}
