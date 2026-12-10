<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\ForcePasswordController;
use App\Http\Controllers\CashDrawerController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DailySheetController;
use App\Http\Controllers\DamagedItemController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountPresetController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExchangeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LowStockController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentEvidenceController;
use App\Http\Controllers\PaymentTypeController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockRequestController;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// First-login password change (must be logged in, but NOT blocked by the check below)
Route::middleware('auth')->group(function () {
    Route::get('/account/password', [ForcePasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [ForcePasswordController::class, 'update'])->name('account.password.update');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', EnsurePasswordChanged::class, 'role:admin|employee'])
    ->name('dashboard');

Route::middleware(['auth', EnsurePasswordChanged::class])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Account settings
    Route::get('/account', [AccountController::class, 'index'])->name('account.index');
    Route::patch('/account/details', [AccountController::class, 'details'])->name('account.details');
    Route::put('/account/change-password', [AccountController::class, 'password'])->name('account.change-password');
    Route::post('/account/avatar', [AccountController::class, 'avatar'])->name('account.avatar');
    Route::post('/account/theme', [AccountController::class, 'theme'])->name('account.theme');
});

Route::middleware(['auth', EnsurePasswordChanged::class, 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/reset-pin', [UserController::class, 'resetPin'])->name('users.reset-pin');
        Route::patch('/users/{user}/archive', [UserController::class, 'archive'])->name('users.archive');
        Route::patch('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');
        Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

Route::get('/ui/{page}', function (string $page) {
    return view('ui.'.$page);
})->where('page', '[a-z0-9-]+')->middleware(['auth', EnsurePasswordChanged::class, 'role:admin|employee']);

Route::middleware(['auth', EnsurePasswordChanged::class, 'role:admin|employee'])->group(function () {
    Route::get('/products/lookup', [ProductController::class, 'lookup'])->name('products.lookup');
    Route::post('/products/{product}/add-stock', [ProductController::class, 'addStock'])->name('products.add-stock');
    Route::patch('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
    Route::patch('/products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
    Route::resource('products', ProductController::class)->except('show');
    Route::get('/products/{product}/label', [LabelController::class, 'show'])->name('products.label');
    Route::patch('/categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
    Route::patch('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');
    Route::resource('categories', CategoryController::class)->except('show');

    Route::post('/payment-evidence', [PaymentEvidenceController::class, 'store'])->middleware('throttle:30,1')->name('payment-evidence.store');
    Route::get('/payment-evidence/{paymentEvidence}', [PaymentEvidenceController::class, 'show'])->name('payment-evidence.show');

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/catalog', [PosController::class, 'catalog'])->name('pos.catalog');
    Route::get('/pos/products', [PosController::class, 'search'])->name('pos.search');
    Route::post('/pos/checkout', [PosController::class, 'store'])->name('pos.checkout');
    Route::post('/pos/void/{sale}', [PosController::class, 'void'])->name('pos.void');
    Route::get('/pos/receipts/{sale}', [PosController::class, 'receipt'])->name('pos.receipt');

    // Receipts list and reprints
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');

    // Exchange (no refunds, exact price match only)
    Route::get('/exchange', [ExchangeController::class, 'index'])->name('exchange.index');
    Route::post('/exchange', [ExchangeController::class, 'store'])->name('exchange.store');
    Route::get('/exchange/{exchange}/memo', [ExchangeController::class, 'memo'])->name('exchange.memo'); // ADDED MEMO ROUTE

    // Cash drawer: opening balance window and remittance
    Route::post('/cash/open', [CashDrawerController::class, 'open'])->name('cash.open');
    Route::post('/cash/remit', [CashDrawerController::class, 'remit'])->name('cash.remit');

    Route::get('/low-stock', [LowStockController::class, 'index'])->name('low-stock.index');

    Route::get('/expense-requests', [\App\Http\Controllers\ExpenseRequestController::class, 'index'])->middleware('role:employee')->name('expense-requests.index');
    Route::post('/expense-requests', [\App\Http\Controllers\ExpenseRequestController::class, 'store'])->middleware('role:employee')->name('expense-requests.store');

    Route::patch('/expense-requests/{expenseRequest}/cancel', [\App\Http\Controllers\ExpenseRequestController::class, 'cancel'])->middleware('role:employee')->name('expense-requests.cancel');

    // Stock requests (employees see their own, admins see all)
    Route::get('/stock-requests', [StockRequestController::class, 'index'])->name('stock-requests.index');

    // Damaged products
    Route::get('/damaged', [DamagedItemController::class, 'index'])->name('damaged.index');
    Route::post('/damaged', [DamagedItemController::class, 'store'])->name('damaged.store');
    Route::patch('/damaged/{damagedItem}/archive', [DamagedItemController::class, 'archive'])->name('damaged.archive');
    Route::patch('/damaged/{damagedItem}/restore', [DamagedItemController::class, 'restore'])->name('damaged.restore');
    Route::delete('/damaged/{damagedItem}', [DamagedItemController::class, 'destroy'])->name('damaged.destroy');

    // Activity (employees see their own, admins can pick anyone)
    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    // Notification bell
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/seen', [NotificationController::class, 'seen'])->name('notifications.seen');
});

Route::middleware(['auth', EnsurePasswordChanged::class, 'role:admin'])->group(function () {
    Route::patch('/stock-requests/{stockRequest}/approve', [StockRequestController::class, 'approve'])->name('stock-requests.approve');
    Route::patch('/stock-requests/{stockRequest}/reject', [StockRequestController::class, 'reject'])->name('stock-requests.reject');

    Route::get('/admin/expense-approvals', [\App\Http\Controllers\ExpenseRequestController::class, 'approvals'])->name('admin.expense-approvals.index');
    Route::patch('/expense-requests/{expenseRequest}/approve', [\App\Http\Controllers\ExpenseRequestController::class, 'approve'])->name('expense-requests.approve');
    Route::patch('/expense-requests/{expenseRequest}/reject', [\App\Http\Controllers\ExpenseRequestController::class, 'reject'])->name('expense-requests.reject');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::patch('/expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');

    Route::post('/account/payment-types', [PaymentTypeController::class, 'store'])->name('payment-types.store');
    Route::patch('/account/payment-types/{key}/archive', [PaymentTypeController::class, 'archive'])->name('payment-types.archive');
    Route::patch('/account/payment-types/{key}/restore', [PaymentTypeController::class, 'restore'])->name('payment-types.restore');
    Route::delete('/account/payment-types/{key}', [PaymentTypeController::class, 'destroy'])->name('payment-types.destroy');

    // Discount shortcuts shown in the POS discount window
    Route::get('/discounts', [DiscountPresetController::class, 'index'])->name('discounts.index');
    Route::post('/discounts', [DiscountPresetController::class, 'store'])->name('discounts.store');
    Route::patch('/discounts/{discount}/toggle', [DiscountPresetController::class, 'toggle'])->name('discounts.toggle');
    Route::patch('/discounts/{discount}/archive', [DiscountPresetController::class, 'archive'])->name('discounts.archive');
    Route::patch('/discounts/{discount}/restore', [DiscountPresetController::class, 'restore'])->name('discounts.restore');
    Route::delete('/discounts/{discount}', [DiscountPresetController::class, 'destroy'])->name('discounts.destroy');

    // Store events (price events like "all items 99")
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::patch('/events/{event}/toggle', [EventController::class, 'toggle'])->name('events.toggle');
    Route::patch('/events/{event}/archive', [EventController::class, 'archive'])->name('events.archive');
    Route::patch('/events/{event}/restore', [EventController::class, 'restore'])->name('events.restore');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/daily-sheet', [DailySheetController::class, 'download'])->name('reports.daily-sheet');
    Route::post('/reports/daily-sheet', [DailySheetController::class, 'download'])->name('reports.daily-sheet.counted');
});

require __DIR__.'/auth.php';


