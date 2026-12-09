<?php

namespace App\Http\Controllers;

use App\Models\CafeOrder;
use App\Models\Menu;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $menus = Menu::query()->with('ingredients')->where('is_active', true)->orderBy('category')->orderBy('name')->get();
        $orders = CafeOrder::query()
            ->where('customer_id', $request->user()->id)
            ->with('items')
            ->latest()
            ->limit(20)
            ->get();

        return view('customer.index', compact('menus', 'orders'));
    }

    public function storeOrder(Request $request, OrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:50'],
            'payment_method' => ['required', 'in:Tunai,QRIS'],
            'table_number' => ['required', 'integer', 'between:1,10'],
        ]);
        $order = $orders->create($request->user(), $data['items'], $data['payment_method'], $data['table_number']);

        return redirect()->route('customer.orders.show', $order->id)->with('success', 'Pesanan berhasil dibuat.');
    }

    public function showOrder(Request $request, int $order): View
    {
        $order = CafeOrder::query()
            ->where('customer_id', $request->user()->id)
            ->with('items')
            ->findOrFail($order);

        return view('orders.receipt', compact('order'));
    }
}
