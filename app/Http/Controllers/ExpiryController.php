<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Services\ExpiryReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ExpiryController extends Controller
{
    public function __construct(private ExpiryReportService $expiry)
    {
    }

    private function currentShopId(): int
    {
        $shopId = (int) session()->get('current_shop');
        if (!$shopId || !auth()->user()->belongsToShop($shopId)) {
            abort(403, 'Unauthorized. No active store session selected.');
        }

        return $shopId;
    }

    public function index(Request $request)
    {
        $shopId = $this->currentShopId();

        $validated = $request->validate([
            'bucket' => ['nullable', Rule::in(array_keys(Batch::EXPIRY_BUCKETS))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $bucket = $validated['bucket'] ?? null;
        $search = trim((string) ($validated['search'] ?? '')) ?: null;

        $showCost = $request->user()->canSeeCost($shopId);

        return Inertia::render('Expiry/Index', [
            'summary' => $this->expiry->summary($shopId, $showCost),
            'missingExpiry' => $this->expiry->missingExpiryCount($shopId),
            'batches' => $this->expiry->batches($shopId, $bucket, $search, showCost: $showCost),
            'showCost' => $showCost,
            'filters' => ['bucket' => $bucket, 'search' => $search],
            'today' => Batch::today()->toDateString(),
        ]);
    }
}
