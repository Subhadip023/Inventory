<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Application;
use App\Models\UserSetting;
use App\Models\MedicineCategory;
use App\Models\UniversalProduct;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Shop;
use App\Models\User;

class HomeController extends Controller
{
    public function index(){

        if (auth()->check()) {
            $stores = auth()->user()->shops()->get();
            $setting=UserSetting::where('user_id', auth()->user()->id)->select('theme')->first();
            
            session()->put('theme_mode', $setting->theme ?? 'light');   
            log_user_activity('welcome', 'User visited home page');
     
        }
        
        return Inertia::render('Welcome', ['stores' => $stores ?? []]);
    }

    public function superadminDashboard()
    {
        log_user_activity('dashboard', 'User visited dashboard');

        $today = now()->startOfDay();
        $last30 = now()->subDays(29)->startOfDay();
        $revenueSince = fn ($from) => round((float) Order::notCancelled()->where('created_at', '>=', $from)->sum('net_amount')
            - (float) OrderReturn::where('created_at', '>=', $from)->sum('net_amount'), 2);

        $stats = [
            'shops' => Shop::count(),
            'active_shops' => Shop::where('status', Shop::STATUS_ACTIVE)->count(),
            'suspended_shops' => Shop::where('status', Shop::STATUS_INACTIVE)->count(),
            'retail_shops' => Shop::where('type', Shop::TYPE_RETAIL)->count(),
            'wholesale_shops' => Shop::where('type', Shop::TYPE_WHOLESALE)->count(),
            'users' => User::count(),
            'super_admins' => User::where('is_super_admin', true)->count(),
            'new_users_30d' => User::where('created_at', '>=', $last30)->count(),
            'universal_products' => UniversalProduct::count(),
            'unverified_products' => UniversalProduct::where('verified', false)->count(),
            'medicine_categories' => MedicineCategory::count(),
            'orders' => Order::notCancelled()->count(),
            'orders_today' => Order::notCancelled()->where('created_at', '>=', $today)->count(),
            'revenue_today' => $revenueSince($today),
            'revenue_30d' => $revenueSince($last30),
        ];

        $topShops = Shop::query()
            ->select('id', 'name', 'type', 'status')
            ->withCount(['orders' => fn ($q) => $q->notCancelled()->where('created_at', '>=', $last30)])
            ->withSum(['orders as revenue' => fn ($q) => $q->notCancelled()->where('created_at', '>=', $last30)], 'net_amount')
            ->withSum(['orderReturns as returned' => fn ($q) => $q->where('created_at', '>=', $last30)], 'net_amount')
            ->get()
            ->each(fn (Shop $s) => $s->revenue = round((float) $s->revenue - (float) $s->returned, 2))
            ->sortByDesc('revenue')
            ->take(5)
            ->values();

        return Inertia::render('SuperAdmin/Dashboard', [
            'stats' => $stats,
            'topShops' => $topShops,
            'recentShops' => Shop::with('owner:id,name')->latest()->take(5)
                ->get(['id', 'name', 'type', 'status', 'user_id', 'created_at']),
            'recentUsers' => User::latest()->take(5)
                ->get(['id', 'name', 'email', 'is_super_admin', 'created_at']),
        ]);
    }
}
