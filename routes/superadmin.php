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
        Route::resource('role',  RoleController::class);
        Route::resource('permission', PermissionController::class);
        Route::resource('universal-products', UniversalProductController::class);
        Route::post('universal-products-search', [UniversalProductController::class, 'search'])->name('universal-products.search');
        Route::post('universal-products-change-status', [UniversalProductController::class, 'changeVarifyStatus'])->name('universal-products.changeVarifyStatus');
        Route::resource('medicine-categories', MedicineCategoryController::class);
});


Route::prefix('superadmin')
    ->middleware(['auth', 'superadmin'])
    ->name('superadmin.')
    ->group(function () {
        Route::get('dashboard', [HomeController::class, 'superadminDashboard'])->name('dashboard');
        Route::resource('users', SuperAdminUserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('shops', [SuperAdminShopController::class, 'index'])->name('shops.index');
        Route::patch('shops/{shop}/status', [SuperAdminShopController::class, 'updateStatus'])->name('shops.status');
        Route::resource('users-status',UserStatusController::class);      
        Route::get('user-activity',[UserActivityController::class,'allActivity'])->name('all-activity');
        Route::get('user-activity/{id}',[UserActivityController::class,'user_all_activity'])->name('all-activity-user');
        Route::resource('tax',TaxController::class);
        Route::get('issues', [\App\Http\Controllers\IssueReportController::class, 'index'])->name('issues.index');
});
