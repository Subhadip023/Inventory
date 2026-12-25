<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Repositories\CountryRepository;
use App\Repositories\CityRepository;
use App\Repositories\StateRepository;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\UserStatus;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;


    protected $dates = ['deleted_at'];
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone_number',
        'country',
        'state',
        'city',
        'pincode',
        'profile_image',
        'landmark',
        'street_number',
        'street_name',
        'added_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_activity_at' => 'datetime',
            'is_super_admin' => 'boolean',

        ];
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

   protected $appends = ['full_address'];

    public function getFullAddressAttribute(): string
    {
        if ($this->street_number == null || $this->street_name == null || $this->landmark == null || $this->city == null || $this->state == null || $this->country == null || $this->pincode == null) {
            return '';
        }
        return "\n"
    . "House No. {$this->street_number}, {$this->street_name}\n"
    . "{$this->landmark}\n"
    . CityRepository::get_city_name($this->city) . " {$this->pincode}\n"
    . StateRepository::get_state_name($this->state) . "\n"
    . CountryRepository::get_country_name($this->country);

    }

    public function ownedShops()
    {
        return $this->hasMany(Shop::class, 'user_id');
    }

    public function shops()
    {
        return $this->belongsToMany(Shop::class, 'shop_user')
                    ->using(ShopUser::class)
                    ->withPivot('role')
                    ->withTimestamps();
    }

    /**
     * Shop role (owner/manager/staff) this user holds in the given shop, or null.
     */
    public function roleInShop(int $shopId): ?int
    {
        $shop = $this->shops()->where('shops.id', $shopId)->first();

        return $shop ? (int) $shop->pivot->role : null;
    }

    public function belongsToShop(int $shopId): bool
    {
        return $this->roleInShop($shopId) !== null;
    }

    public function ownsShop(int $shopId): bool
    {
        return $this->roleInShop($shopId) === ShopUser::Shop_ROLES['owner'];
    }

    /**
     * The owner may do everything; a worker what their role in this shop allows.
     * Roles are read for the current shop: see SetPermissionsTeam.
     *
     * @param  string  $permission  one of ShopPermissions::ALL
     */
    private function mayInShop(int $shopId, string $permission): bool
    {
        return $this->ownsShop($shopId) || ($this->belongsToShop($shopId) && $this->checkPermissionTo($permission));
    }

    /** Add, correct and delete stock, products and selling prices. */
    public function canManageStock(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'stock.manage');
    }

    /** See profit on bills and approve selling below cost. */
    public function canManageProfit(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'orders.manage_profit');
    }

    /** See purchase prices. Purchase bills show them too. */
    public function canSeeCost(int $shopId): bool
    {
        return $this->canManageProfit($shopId) || $this->canManagePurchases($shopId);
    }

    /** Set credit limits and bill a customer over theirs. */
    public function canOverrideCredit(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'orders.override_credit');
    }

    /** Take back sold items. */
    public function canReturnItems(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'orders.return_items');
    }

    /** Suppliers and purchase bills. */
    public function canManagePurchases(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'purchases.manage');
    }

    /** Cash book, expenses, monthly profit, dues and loans. */
    public function canManageFinance(int $shopId): bool
    {
        return $this->mayInShop($shopId, 'finance.manage');
    }

    /** Pricing formulas: the owner or a super admin. */
    public function canManagePricing(Shop $shop): bool
    {
        return $this->isSuperAdmin() || $this->ownsShop($shop->id);
    }

    public function status(){
        return $this->belongsTo(UserStatus::class,'user_status_id');
    }

    public function manualStatus()
    {
        return $this->belongsTo(UserStatus::class, 'manual_status_id');
    }

    public function isSuperAdmin(): bool
    {
        // Never derive privileges from user-controlled data such as the email.
        // `is_super_admin` is deliberately NOT in $fillable.
        return (bool) $this->is_super_admin;
    }
}