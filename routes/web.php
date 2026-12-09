<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ManagerController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    return match (Auth::user()->role) {
        'manager' => redirect()->route('manager.home'),
        'cashier' => redirect()->route('cashier.home'),
        default => redirect()->route('customer.home'),
    };
});

Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');
Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->name('register.store');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/password', [AuthController::class, 'passwordForm'])->name('password.edit');
    Route::put('/password', [AuthController::class, 'updatePassword'])->name('password.update');

    Route::middleware('role:cashier')->prefix('kasir')->name('cashier.')->group(function () {
        Route::get('/', [CashierController::class, 'index'])->name('home');
        Route::post('/pesanan', [CashierController::class, 'storeOrder'])->name('orders.store');
        Route::get('/pesanan/{order}/struk', [CashierController::class, 'receipt'])->name('receipt');
        Route::patch('/pesanan/{order}/status', [CashierController::class, 'updateStatus'])->name('orders.status');
        Route::patch('/pesanan/{order}/batal', [CashierController::class, 'cancel'])->name('orders.cancel');
        Route::post('/pelanggan/{customer}/reset-password', [CashierController::class, 'resetCustomerPassword'])
            ->name('customers.reset');
    });

    Route::middleware('role:manager')->prefix('manajer')->name('manager.')->group(function () {
        Route::get('/', [ManagerController::class, 'index'])->name('home');
        Route::post('/bahan', [ManagerController::class, 'storeIngredient'])->name('ingredients.store');
        Route::put('/bahan/{ingredient}', [ManagerController::class, 'updateIngredient'])->name('ingredients.update');
        Route::delete('/bahan/{ingredient}', [ManagerController::class, 'deleteIngredient'])->name('ingredients.destroy');
        Route::post('/menu', [ManagerController::class, 'storeMenu'])->name('menus.store');
        Route::put('/menu/{menu}', [ManagerController::class, 'updateMenu'])->name('menus.update');
        Route::post('/stok-masuk', [ManagerController::class, 'storePurchase'])->name('purchases.store');
        Route::post('/supplier/sinkronisasi', [ManagerController::class, 'refreshSupplierPrices'])
            ->name('supplier.refresh');
    });

    Route::middleware('role:customer')->prefix('pelanggan')->name('customer.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('home');
        Route::post('/pesanan', [CustomerController::class, 'storeOrder'])->name('orders.store');
        Route::get('/pesanan/{order}', [CustomerController::class, 'showOrder'])->name('orders.show');
    });
});
