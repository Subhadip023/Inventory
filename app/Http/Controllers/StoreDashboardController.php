<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Batch;
use App\Models\Shop;
use App\Services\BackupStatusService;
use App\Services\ExpiryReportService;
class StoreDashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, ExpiryReportService $expiry, BackupStatusService $backup)
    {
        $curent_shop_id=session()->get('current_shop');
        if(empty($curent_shop_id) || !$request->user()->belongsToShop((int) $curent_shop_id)){
            session()->forget('current_shop');
            return redirect()->route('home');
        }
        $curent_shop = Shop::findOrFail($curent_shop_id);
        $shopId = (int) $curent_shop->id;
        $showCost = $request->user()->canSeeCost($shopId);
        $summary = $expiry->summary($shopId, $showCost);

        $isInCharge = $request->user()->isSuperAdmin() || $request->user()->ownsShop($shopId);

        return Inertia::render('Shop/DashBoard', [
            // The markup would give the cost away.
            'curent_shop' => $showCost ? $curent_shop : $curent_shop->makeHidden('wholesale_markup'),
            // Same rule as ShopController: the owner or a super admin.
            'can_edit_shop' => $isInCharge,
            'backup' => $isInCharge ? $backup->current() : null,
            'expiry' => [
                'summary' => $summary,
                'missing' => $expiry->missingExpiryCount($shopId),
                // Expired and next-30-days batches, soonest first.
                'soonest' => $expiry->batches($shopId, null, null, 10, $showCost)
                    ->filter(fn ($b) => $b['days_left'] <= Batch::EXPIRY_BUCKETS['30'][1])
                    ->take(10)
                    ->values(),
            ],
        ]);
    }
}
