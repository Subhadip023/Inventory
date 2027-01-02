<?php

use App\Http\Controllers\DebtController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\CountryStateCityController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\OrderBookController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ExpiryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IssueReportController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderReturnController;
use App\Http\Controllers\PricingFormulaController;
use App\Http\Controllers\OwnProductController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffRoleController;
use App\Http\Controllers\StoreDashboardController;
use App\Http\Controllers\UniversalProductController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserSettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
// Public: Google asks for it before the backup's Drive connection can be published.
Route::inertia('/privacy', 'Privacy')->name('privacy');

/*
| Everything below requires an authenticated user.
| NOTE: middleware must be applied BEFORE ->group(); calling ->middleware()
| on the return value of group() silently does nothing.
*/
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        log_user_activity('dashboard', 'User visited dashboard');
        if (auth()->user()->isSuperAdmin()) {
            return redirect()->route('superadmin.dashboard');
        }
        if (auth()->user()->shops()->count() == 0) {
            return redirect()->route('home')->with('warning', 'Please add a shop first.');
        }

        return redirect('/');
    })->middleware('verified')->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Orders are created and deleted; there is no edit screen.
    // Before the resource, so 'invoices' is not taken as an order id.
    Route::get('orders/invoices', [OrderController::class, 'invoices'])->name('orders.invoices');
    Route::resource('orders', OrderController::class)->except(['edit', 'update', 'destroy']);
    Route::post('orders/{order}/returns', [OrderReturnController::class, 'store'])->name('orders.returns.store');
    Route::get('orders/returns/{orderReturn}', [OrderReturnController::class, 'show'])->name('orders.returns.show');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::get('orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');

    // Customers of the active shop, with purchase/payment history.
    Route::resource('customers', CustomerController::class)->except(['create', 'edit']);
    Route::post('customers/{customer}/payments', [CustomerController::class, 'storePayment'])->name('customers.payments.store');
    // Phone orders. 'buying' comes before the {customerRequest} routes.
    Route::get('order-book/buying', [OrderBookController::class, 'buying'])->name('order-book.buying');
    Route::resource('order-book', OrderBookController::class)->parameters(['order-book' => 'customerRequest'])->except('destroy');
    Route::post('order-book/{customerRequest}/cancel', [OrderBookController::class, 'cancel'])->name('order-book.cancel');
    // Buying: the owner, or a role with purchases.manage.
    Route::resource('suppliers', SupplierController::class)->except(['create', 'edit']);
    Route::post('suppliers/{supplier}/payments', [SupplierController::class, 'storePayment'])->name('suppliers.payments.store');
    Route::delete('suppliers/{supplier}/payments/{payment}', [SupplierController::class, 'destroyPayment'])->name('suppliers.payments.destroy');
    Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');

    // The shop's money: the owner, or a role with finance.manage.
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('expenses', [FinanceController::class, 'expenses'])->name('expenses');
        Route::get('profit', [FinanceController::class, 'profit'])->name('profit');
        Route::get('dues', [FinanceController::class, 'dues'])->name('dues');
        Route::resource('loans', DebtController::class)->parameters(['loans' => 'debt'])->except(['create', 'edit']);
        Route::post('loans/{debt}/borrow', [DebtController::class, 'borrow'])->name('loans.borrow');
        Route::post('loans/{debt}/repay', [DebtController::class, 'repay'])->name('loans.repay');
        Route::post('book', [FinanceController::class, 'saveBook'])->name('book');
        Route::post('count', [FinanceController::class, 'count'])->name('count');
        Route::post('entries', [FinanceController::class, 'store'])->name('entries.store');
        Route::put('entries/{entry}', [FinanceController::class, 'update'])->name('entries.update');
        Route::delete('entries/{entry}', [FinanceController::class, 'destroy'])->name('entries.destroy');
    });

    Route::resource('users', UserController::class)->except(['create', 'show']);
    Route::post('users-add-profile', [UserController::class, 'addProfile'])->name('user.profile.add');
    Route::post('users-status-change', [UserController::class, 'statusChange'])->name('user.status.change');

    Route::post('/getCity', [CountryStateCityController::class, 'getCity'])->name('getCity');

    Route::resource('shops', ShopController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::post('setShop', [ShopController::class, 'setShop'])->name('setShop');
    Route::post('/editShopeImage', [ShopController::class, 'editShopeImage'])->name('editShopeImage');

    Route::get('store/dashboard', StoreDashboardController::class)->name('shop.dashboard');
    Route::prefix('store')->group(function () {
        // Products are added to a shop with their first stock batch (Stock / Batches).
        Route::resource('products', ProductController::class)->except(['show', 'create', 'store']);
        // Owner only: products the catalogue doesn't have, private to the shop.
        Route::resource('own-products', OwnProductController::class)->only(['create', 'store', 'update'])
            ->parameters(['own-products' => 'universalProduct'])->middleware('throttle:60,1');
        Route::resource('batches', BatchController::class)->only(['index', 'store', 'update', 'destroy']);
        // Owner only: formulas that price wholesale batches without a rate.
        Route::post('pricing-formulas/preview', [PricingFormulaController::class, 'preview'])->name('pricing-formulas.preview');
        Route::post('pricing-formulas/deactivate', [PricingFormulaController::class, 'deactivate'])->name('pricing-formulas.deactivate');
        Route::post('pricing-formulas/{pricingFormula}/activate', [PricingFormulaController::class, 'activate'])->name('pricing-formulas.activate');
        Route::resource('pricing-formulas', PricingFormulaController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['pricing-formulas' => 'pricingFormula']);
        // Owner only: who works here and what they may do.
        Route::resource('staff', StaffController::class)->parameters(['staff' => 'user'])->only(['index', 'store', 'update', 'destroy']);
        Route::resource('staff-roles', StaffRoleController::class)->parameters(['staff-roles' => 'role'])->only(['store', 'update', 'destroy']);
        Route::get('expiry', [ExpiryController::class, 'index'])->name('expiry.index');
    });

    Route::prefix('user')->group(function () {
        Route::resource('settings', UserSettingController::class)->only(['index', 'store']);
    });

    Route::post('search-universal-product', [UniversalProductController::class, 'search'])
        ->middleware('throttle:60,1')
        ->name('products.search');
    Route::post('issue-report', [IssueReportController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('issue.report');
});

require __DIR__.'/auth.php';
require __DIR__.'/superadmin.php';
