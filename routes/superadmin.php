<?php

use App\Http\Controllers\UserActivityController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\SuperAdmin\ShopController as SuperAdminShopController;
use App\Http\Controllers\SuperAdmin\UserController as SuperAdminUserController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\UniversalProductController;
use App\Http\Controllers\MedicineCategoryController;
use App\Http\Controllers\UserStatusController;

Route::prefix('superadmin')
    ->middleware(['auth', 'superadmin'])
    ->group(function () {
        // These pages add and edit in a pop-up, so there are no create/edit pages.
        Route::resource('role',  RoleController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('permission', PermissionController::class)->only(['store', 'update', 'destroy']);
        // CSV import (before the resource so "import" isn't read as a product id).
        Route::get('universal-products/import/template', [\App\Http\Controllers\UniversalProductImportController::class, 'template'])->name('universal-products.import.template');
        Route::post('universal-products/import/preview', [\App\Http\Controllers\UniversalProductImportController::class, 'preview'])->name('universal-products.import.preview');
        Route::post('universal-products/import', [\App\Http\Controllers\UniversalProductImportController::class, 'import'])->name('universal-products.import');
        Route::resource('universal-products', UniversalProductController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('universal-products/{universalProduct}/approve', [UniversalProductController::class, 'approve'])->name('universal-products.approve');
        Route::post('universal-products-search', [UniversalProductController::class, 'search'])->name('universal-products.search');
        Route::post('universal-products-change-status', [UniversalProductController::class, 'changeVarifyStatus'])->name('universal-products.changeVarifyStatus');
        Route::resource('medicine-categories', MedicineCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
});


Route::prefix('superadmin')
    ->middleware(['auth', 'superadmin'])
    ->name('superadmin.')
    ->group(function () {
        Route::get('dashboard', [HomeController::class, 'superadminDashboard'])->name('dashboard');
        Route::resource('users', SuperAdminUserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('shops', [SuperAdminShopController::class, 'index'])->name('shops.index');
        Route::patch('shops/{shop}/status', [SuperAdminShopController::class, 'updateStatus'])->name('shops.status');
        Route::resource('users-status',UserStatusController::class)->only(['index', 'store', 'update', 'destroy']);
        // "search" before the resource so it isn't read as a manufacturer id.
        Route::get('manufacturers/search', [\App\Http\Controllers\SuperAdmin\ManufacturerController::class, 'search'])->name('manufacturers.search');
        Route::patch('manufacturers/{manufacturer}/toggle', [\App\Http\Controllers\SuperAdmin\ManufacturerController::class, 'toggle'])->name('manufacturers.toggle');
        Route::post('manufacturers/{manufacturer}/merge', [\App\Http\Controllers\SuperAdmin\ManufacturerController::class, 'merge'])->name('manufacturers.merge');
        Route::resource('manufacturers', \App\Http\Controllers\SuperAdmin\ManufacturerController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('user-activity',[UserActivityController::class,'allActivity'])->name('all-activity');
        Route::get('user-activity/{id}',[UserActivityController::class,'user_all_activity'])->name('all-activity-user');
        Route::resource('tax',TaxController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('issues', [\App\Http\Controllers\IssueReportController::class, 'index'])->name('issues.index');

        // GST rate by HSN: rules, suggestion for the product form, bulk update of the catalogue.
        Route::get('gst-rates/suggest', [\App\Http\Controllers\HsnGstRateController::class, 'suggest'])->name('gst-rates.suggest');
        Route::get('gst-rates/{hsnGstRate}/preview', [\App\Http\Controllers\HsnGstRateController::class, 'preview'])->name('gst-rates.preview');
        Route::post('gst-rates/{hsnGstRate}/apply', [\App\Http\Controllers\HsnGstRateController::class, 'apply'])->name('gst-rates.apply');
        Route::resource('gst-rates', \App\Http\Controllers\HsnGstRateController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['gst-rates' => 'hsnGstRate']);
});
