<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DailyItemController;
use App\Http\Controllers\Web\DeliveryAddressController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\ExpenseController;
use App\Http\Controllers\Web\ItemAnalyticsController;
use App\Http\Controllers\Web\ItemController;
use App\Http\Controllers\Web\MenuController;
use App\Http\Controllers\Web\PaymentController;
use App\Http\Controllers\Web\PushSubscriptionController;
use App\Http\Controllers\Web\TransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/delivery-addresses', [DeliveryAddressController::class, 'index'])->name('delivery-addresses.index');

Route::middleware(['no-store', 'guest'])->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.attempt');
});

Route::middleware(['no-store', 'auth'])->group(function () {
    // Every role: the dashboard (it looks different for each role) and signing out.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Every role: turning push notifications on or off for this browser.
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');

    // Admin and cashier: the transaction list, its details, taking an order, cancelling one
    // (a duplicate entry, say) and the orders that still have to be paid for.
    // The payments list (what came in, by method and day) is here too.
    // (The cashier takes orders from the dashboard.)
    Route::middleware('role:admin,cashier')->group(function () {
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->whereNumber('transaction')->name('transactions.show');
        Route::patch('/transactions/{transaction}/cancel', [TransactionController::class, 'cancel'])->name('transactions.cancel');
        Route::get('/pending-payments', [DashboardController::class, 'pendingPayments'])->name('pending-payments');
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    });

    // Everyone who collects money: adding a payment to an order.
    Route::middleware('role:admin,cashier,rider')->group(function () {
        Route::post('/transactions/{transaction}/payments', [TransactionController::class, 'addPayment'])->name('transactions.payments.store');
    });

    // Admin and rider: marking deliveries (the pending orders).
    Route::middleware('role:admin,rider')->group(function () {
        Route::patch('/transactions/{transaction}/delivery', [TransactionController::class, 'markDelivered'])->name('transactions.deliver');
    });

    // Admin only.
    Route::middleware('role:admin')->group(function () {
        Route::get('/menu', [MenuController::class, 'index'])->name('menu');
        Route::get('/items', [ItemController::class, 'index'])->name('items.index');
        Route::post('/items', [ItemController::class, 'store'])->name('items.store');
        Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::patch('/items/{item}/active', [ItemController::class, 'toggleActive'])->name('items.toggle-active');
        Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::get('/transactions/create', [TransactionController::class, 'create'])->name('transactions.create');
        Route::get('/transactions/{transaction}/edit', [TransactionController::class, 'edit'])->whereNumber('transaction')->name('transactions.edit');
        Route::put('/transactions/{transaction}', [TransactionController::class, 'update'])->whereNumber('transaction')->name('transactions.update');
        Route::patch('/transactions/{transaction}/refund', [TransactionController::class, 'refund'])->name('transactions.refund');
        Route::get('/analytics/items', [ItemAnalyticsController::class, 'index'])->name('analytics.items');
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::post('/daily-items', [DailyItemController::class, 'store'])->name('daily-items.store');
        Route::post('/daily-items/batch', [DailyItemController::class, 'storeMany'])->name('daily-items.store-many');
        Route::put('/daily-items/{dailyItem}', [DailyItemController::class, 'update'])->name('daily-items.update');
        Route::delete('/daily-items/{dailyItem}', [DailyItemController::class, 'destroy'])->name('daily-items.destroy');
    });
});
