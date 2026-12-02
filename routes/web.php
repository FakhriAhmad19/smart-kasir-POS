<?php

use App\Http\Controllers\CafeTableController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ModifierGroupController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RawMaterialController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TableOrderController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockInController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect(auth()->user()->homeUrl());
    }
    return redirect()->route('login');
});

Route::get('/home', function () {
    return auth()->check() ? redirect(auth()->user()->homeUrl()) : redirect()->route('login');
});

// Guest self-order from a table's QR code (no login; paid later at the cashier)
Route::get('/order/{token}', [TableOrderController::class, 'guest'])->name('table-order.show');
Route::get('/order/{token}/status', [TableOrderController::class, 'guestStatus'])->name('table-order.status')
    ->middleware('throttle:qr-status');
Route::post('/order/{token}', [TableOrderController::class, 'guestStore'])->name('table-order.store')
    ->middleware('throttle:qr-order');

Route::middleware(['auth'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')
        ->middleware('can:view-dashboard');

    // My Profile (available to every authenticated user)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update')
        ->middleware('throttle:10,1'); // limits guessing the current password from an open session

    // Receipts: cashiers print their own, the owner/admin open them from reports.
    // Access is checked per transaction in PosController::authorizeReceipt().
    Route::get('/pos/receipt/{transaction}', [PosController::class, 'showReceipt'])->name('pos.receipt');
    Route::get('/pos/receipt/{transaction}/download', [PosController::class, 'downloadReceipt'])->name('pos.receipt.download');

    // POS Cashier Interface (require open shift for main actions)
    Route::middleware('can:process-transaction')->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index')
            ->middleware('ensure.shift.open');
        Route::get('/pos/search', [PosController::class, 'search'])->name('pos.search')
            ->middleware('ensure.shift.open');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout')
            ->middleware('ensure.shift.open');
        Route::get('/pos/stocks', [PosController::class, 'stocks'])->name('pos.stocks');

        // Open bills (bayar nanti)
        Route::middleware('ensure.shift.open')->prefix('pos/bills')->name('pos.bills.')->group(function () {
            Route::get('/', [PosController::class, 'openBills'])->name('index');
            Route::post('/', [PosController::class, 'storeBill'])->name('store');
            Route::get('/{bill}', [PosController::class, 'showBill'])->name('show');
            Route::post('/{bill}/items', [PosController::class, 'addBillItems'])->name('items');
            Route::post('/{bill}/pay', [PosController::class, 'payBill'])->name('pay');
            Route::post('/{bill}/cancel', [PosController::class, 'cancelBill'])->name('cancel');
            Route::post('/{bill}/items/{detail}/remove', [PosController::class, 'removeBillItem'])->name('items.remove');
        });
    });

    // Waiter order screen: orders go to the table's open bill and the
    // kitchen/bar tickets; payment is taken later at the cashier.
    Route::middleware('can:take-orders')->group(function () {
        Route::get('/waiter', [TableOrderController::class, 'waiter'])->name('waiter.index');
        Route::post('/waiter/orders', [TableOrderController::class, 'waiterStore'])->name('waiter.orders.store');
        Route::get('/waiter/tables', [TableOrderController::class, 'waiterTables'])->name('waiter.tables');
        Route::post('/waiter/served', [TableOrderController::class, 'waiterServe'])->name('waiter.served');
    });

    // Table reservations with a mandatory deposit (kasir & admin; owner may view)
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/{reservation}/receipt', [ReservationController::class, 'receipt'])->name('reservations.receipt');
    Route::middleware('can:process-transaction')->prefix('reservations')->name('reservations.')->group(function () {
        Route::post('/', [ReservationController::class, 'store'])->name('store');
        Route::put('/{reservation}', [ReservationController::class, 'update'])->name('update');
        Route::post('/{reservation}/seat', [ReservationController::class, 'seat'])->name('seat');
        Route::post('/{reservation}/no-show', [ReservationController::class, 'noShow'])->name('no_show');
        Route::post('/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('cancel');
    });

    // Shift Management
    Route::middleware('can:manage-shifts')->group(function () {
        Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::get('/shifts/open', [ShiftController::class, 'openForm'])->name('shifts.open_form');
        Route::post('/shifts/open', [ShiftController::class, 'open'])->name('shifts.open');
        Route::get('/shifts/close', [ShiftController::class, 'closeForm'])->name('shifts.close_form');
        Route::post('/shifts/close', [ShiftController::class, 'close'])->name('shifts.close');
    });

    // Category Management
    Route::resource('categories', CategoryController::class)->except(['create', 'show', 'edit'])
        ->middleware('can:manage-categories');

    // Product Management
    Route::resource('products', ProductController::class)->except(['show'])
        ->middleware('can:manage-products');

    Route::resource('raw-materials', RawMaterialController::class)->except(['show'])
        ->parameters(['raw-materials' => 'rawMaterial'])
        ->middleware('can:manage-products');

    Route::get('/tickets/{station}', [TicketController::class, 'index'])
        ->whereIn('station', ['barista', 'kitchen'])
        ->name('tickets.index');
    Route::patch('/tickets/{station}/{detail}/status', [TicketController::class, 'updateStatus'])
        ->whereIn('station', ['barista', 'kitchen'])
        ->name('tickets.status');

    // Menu Modifiers & Variants (size, sugar level, toppings, ...)
    Route::resource('modifiers', ModifierGroupController::class)->except(['show'])
        ->middleware('can:manage-products');

    // Cafe Tables (dine-in orders are delivered to a table)
    Route::middleware('can:manage-products')->group(function () {
        Route::post('/tables/bulk', [CafeTableController::class, 'bulkStore'])->name('tables.bulk');
        Route::get('/tables/qr', [CafeTableController::class, 'qrSheet'])->name('tables.qr');
        Route::post('/tables/{table}/qr', [CafeTableController::class, 'regenerateQr'])->name('tables.qr.regenerate');
        Route::resource('tables', CafeTableController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // Stock In (Supplier Restock)
    Route::resource('stock-ins', StockInController::class)->only(['index', 'create', 'store'])
        ->middleware('can:manage-stock-in');

    // Stock Opname & Adjustments
    Route::resource('adjustments', StockAdjustmentController::class)->only(['index', 'create', 'store'])
        ->middleware('can:manage-adjustments');

    // Operational Expenses
    Route::resource('expenses', ExpenseController::class)->only(['index', 'store', 'destroy'])
        ->middleware('can:manage-expenses');

    // Reports & Reconciliation
    Route::middleware('can:view-financial-reports')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/reconciliation', [ReportController::class, 'reconciliation'])->name('reports.reconciliation');
        Route::get('/reports/export-csv', [ReportController::class, 'exportCsv'])->name('reports.export_csv');
        Route::get('/reports/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.export_pdf');
        Route::get('/reports/shift-pdf/{shift}', [ReportController::class, 'exportShiftPdf'])->name('reports.shift_pdf');
    });

    Route::middleware('can:manage-refunds')->group(function () {
        Route::post('/transactions/{transaction}/refund', [RefundController::class, 'refund'])->name('transactions.refund');
        Route::post('/transaction-details/{detail}/void', [RefundController::class, 'voidItem'])->name('transaction-details.void');
    });

    // User Management
    Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy'])
        ->middleware('can:manage-users');

    // Store Settings
    Route::middleware('can:manage-settings')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    });
});

// Local-only: 2×2 monitor (kasir / waiter / bar / kitchen) for role-play
// simulations. Each role runs on its own *.restoku.localhost host so the
// four logins keep separate sessions.
if (app()->isLocal()) {
    Route::get('/simulasi', function () {
        $table = \App\Models\CafeTable::where('is_active', true)->where('name', 'Meja 3')->first()
            ?? \App\Models\CafeTable::where('is_active', true)->ordered()->firstOrFail();

        return view('dev.simulasi', [
            'qrUrl' => 'http://restoku.localhost:' . request()->getPort() . '/order/' . $table->qr_token,
            'qrTable' => $table->name,
        ]);
    });
}
