<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Http\Requests\StoreShopRequest;
use App\Http\Requests\UpdateShopRequest;
use Inertia\Inertia;
use Inertia\Response;
use App\Repositories\CountryRepository;
use App\Repositories\CityRepository;
use App\Repositories\StateRepository;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ShopController extends Controller
{
    protected $countries;
    protected $states;
    protected $cities;

    public function __construct(CountryRepository $countryRepository, StateRepository $stateRepository, CityRepository $cityRepository)
    {
        $this->countries = $countryRepository;
        $this->states    = $stateRepository;
        $this->cities    = $cityRepository;
    }
    
    public function getLocationData()
    {
        $defaultCountryId = $this->countries->default_selected_id();
        $defaultStateId   = $this->states->default_selected_id();
    
        return [
            'allCountry' => $this->countries->get($defaultCountryId),
            'allState' => $this->states->get($defaultCountryId),
            'allCity' => $this->cities->get($defaultStateId),
            'defult_selected_country_id' => $defaultCountryId,
            'defult_selected_state_id' => $defaultStateId,
        ];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Shop/Create', [...$this->getLocationData()]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreShopRequest $request)
    {
        try {
            $validated = $request->validated();
            $validated['user_id'] = auth()->user()->id;
            $validated['slug'] = Str::slug($validated['name']).'-'.auth()->user()->id;
            $is_name_exists = Shop::where('slug', $validated['slug'])->exists();
            if ($is_name_exists) {
                return redirect()->back()->withInput()->withErrors(['name' => 'Shop name already exists.']);    
            }
            $validated = array_filter($validated);
            // array_filter() drops 0, which is a valid margin or markup.
            foreach (['wholesale_margin', 'wholesale_markup'] as $percent) {
                if ($request->filled($percent)) {
                    $validated[$percent] = $request->validated($percent);
                }
            }
            if ($request->hasFile('registration_certificate')) {
                $validated['registration_certificate'] = $request->file('registration_certificate')->store('shop_certificate', 'public');
            }
            if ($request->hasFile('logo')) {
                $validated['logo'] = $request->file('logo')->store('shop', 'public');
            }
            DB::transaction(function () use ($validated) {
                $shop = Shop::create($validated);
                $shop->users()->attach(auth()->id(), [
                    'role' => ShopUser::Shop_ROLES['owner']
                ]);
            });
            return redirect()->route('home')->with('success', 'Shop created successfully.');
        } catch (\Throwable $th) {
            logger()->error($th->getMessage());
            return redirect()->back()->with('error', 'Something went wrong.');
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Shop $shop)
    {
        $this->authorizeOwner($shop);
        $store = $shop;
        // Superadmins may edit any shop, but only the owner may delete it.
        $store->setAttribute('can_delete', auth()->user()->ownsShop($shop->id));

        $store->setAttribute('formula_name', $shop->formula()->value('name'));

        return Inertia::render('Shop/Edit', ['store' => $store, ...$this->getLocationData()]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateShopRequest $request, Shop $shop)
    {
        $this->authorizeOwner($shop);
        $store = $shop;

        try {
            $valData = $request->validated();
            $city = $valData['city'] ?? null;
            if (!$city) {
                $valData['country'] = null;
                $valData['state']   = null;
            }
            $valData = array_filter($valData);
            // array_filter() drops 0, which is a valid margin or markup.
            foreach (['wholesale_margin', 'wholesale_markup'] as $percent) {
                if ($request->filled($percent)) {
                    $valData[$percent] = $request->validated($percent);
                }
            }
            // array_filter() also drops blanks, but clearing the GSTIN must stick:
            // without one the shop stops charging GST.
            if ($request->has('gst_number')) {
                $valData['gst_number'] = $request->validated('gst_number');
            }
            
            $new_slug = Str::slug($valData['name']).'-'.$store->user_id;
            $old_slug = $store->slug;
            if ($new_slug != $old_slug) {
                $is_name_exists = Shop::where('slug', $new_slug)->exists();
                if ($is_name_exists) {
                    return redirect()->back()->withInput()->withErrors(['name' => 'Shop name already exists.']);    
                }
            }
            
            $valData['slug'] = $new_slug;
            unset($valData['logo'], $valData['registration_certificate']);
            if ($request->hasFile('registration_certificate')) {
                $valData['registration_certificate'] = $request->file('registration_certificate')->store('shop_certificate', 'public');
            }
            $store->update($valData);
            return redirect()->back()->with('success', 'Shop updated successfully.');
        } catch (\Throwable $th) {
            logger()->error($th->getMessage());
            return redirect()->back()->with('error', 'Something went wrong.');
        }
    }

    /**
     * Permanently delete a shop. Owner only, confirmed with the owner's
     * password. Products, batches, orders, customers, payments and staff
     * links go with it through the shop_id foreign keys (cascadeOnDelete).
     */
    public function destroy(Request $request, Shop $shop)
    {
        $user = auth()->user();
        if (!$user->ownsShop($shop->id)) {
            abort(403, 'Only the shop owner can delete this shop.');
        }

        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $files = array_filter([$shop->logo, $shop->registration_certificate]);

        DB::transaction(fn () => $shop->delete());

        if ($files) {
            Storage::disk('public')->delete($files);
        }

        if ((int) session('current_shop') === $shop->id) {
            session()->forget('current_shop');
        }

        log_user_activity('shop_deleted', 'Deleted shop: '.$shop->name);

        return redirect()->route('home')->with('success', 'Shop "'.$shop->name.'" was deleted.');
    }

    public function editShopeImage(Request $request)
    {
        $request->validate([
            'shop_id' => 'required|integer|exists:shops,id',
            'logo' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $shop = Shop::findOrFail($request->shop_id);
        $this->authorizeOwner($shop);

        if ($request->hasFile('logo')) {
            if ($shop->logo) {
                Storage::disk('public')->delete($shop->logo);
            }

            // store new logo
            $shop->logo = $request->file('logo')->store('shop', 'public');
            $shop->save();
        }

        return redirect()->back()->with('success', 'Logo updated successfully.');
    }

    public function setShop(Request $request)
    {
        $shop_id = (int) $request->shop_id;

        if (!$shop_id || !auth()->user()->belongsToShop($shop_id)) {
            return redirect()->route('home')->with('error', 'Shop Not Found');
        }
        if (Shop::whereKey($shop_id)->value('status') === Shop::STATUS_INACTIVE) {
            return redirect()->route('home')->with('error', 'This shop has been suspended. Please contact support.');
        }
        session()->put('current_shop', $shop_id);
        return redirect()->route('shop.dashboard');
    }

    /**
     * Only the shop owner (or superadmin) may change shop details.
     */
    private function authorizeOwner(Shop $shop): void
    {
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->ownsShop($shop->id)) {
            abort(403, 'You are not allowed to manage this shop.');
        }
    }
}
