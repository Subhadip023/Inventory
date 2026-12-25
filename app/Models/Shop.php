<?php

namespace App\Models;

use App\Repositories\StateRepository;
use App\Support\GstState;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shop extends Model
{
    /** @use HasFactory<\Database\Factories\ShopFactory> */
    use HasFactory;

    protected $guarded = [];

    const TYPE_RETAIL = 1;
    const TYPE_WHOLESALE = 2;

    const STATUS_ACTIVE = 'active';
    const STATUS_INACTIVE = 'inactive';

    /** Default margin below MRP (excl. GST) for wholesale batches without a rate. */
    const DEFAULT_WHOLESALE_MARGIN = 20;

    /** Default markup on the purchase price, for shops that price from cost. */
    const DEFAULT_WHOLESALE_MARKUP = 10;

    /** How a wholesale batch without a rate is priced. */
    const PRICING_MRP_LESS_MARGIN = 'mrp_less_margin';
    const PRICING_COST_PLUS_MARKUP = 'cost_plus_markup';
    const PRICING_CUSTOM_FORMULA = 'custom_formula'; // one of the shop's pricing_formulas

    /** Methods any wholesale shop can pick in its settings. */
    const WHOLESALE_PRICING = [self::PRICING_MRP_LESS_MARGIN, self::PRICING_COST_PLUS_MARKUP];

    /** Start of the bill numbers of a shop that has not chosen its own. */
    const DEFAULT_BILL_PREFIX = 'INV';

    protected $casts = [
        'type' => 'integer',
        'wholesale_margin' => 'decimal:2',
        'wholesale_markup' => 'decimal:2',
    ];

    protected $appends = [
        'type_name',
    ];

    public static function getTypeOptions(): array
    {
        return [
            self::TYPE_RETAIL => 'Retail',
            self::TYPE_WHOLESALE => 'Wholesale',
        ];
    }

    public function getTypeNameAttribute(): string
    {
        return $this->type === self::TYPE_WHOLESALE ? 'Wholesale' : 'Retail';
    }

    public function isRetail(): bool
    {
        return (int) $this->type === self::TYPE_RETAIL;
    }

    /**
     * Retail shops sell at GST-inclusive prices (MRP-style); wholesale shops
     * quote GST-exclusive rates and add GST on top.
     */
    public function pricesIncludeTax(): bool
    {
        return !$this->isWholesale();
    }

    /** Only a GST-registered shop may charge GST (CGST Act, s. 32). */
    public function isGstRegistered(): bool
    {
        return filled($this->gst_number);
    }

    /** The shop's state as a GST code: from its GSTIN, else from its address. */
    public function gstStateCode(): ?string
    {
        return GstState::fromGstin($this->gst_number) ?? GstState::fromName(StateRepository::get_state_name($this->state));
    }

    /** Whether goods sent to this state leave the shop's own. Unknown counts as no. */
    public function isInterstate(?string $stateCode): bool
    {
        $own = $this->gstStateCode();

        return $own !== null && $stateCode !== null && $own !== $stateCode;
    }

    /** GST rate to charge on a product: its own rate, or 0 if the shop has no GSTIN. */
    public function chargeableGstRate(float $productGstRate): float
    {
        return $this->isGstRegistered() ? $productGstRate : 0.0;
    }

    public function isWholesale(): bool
    {
        return (int) $this->type === self::TYPE_WHOLESALE;
    }

    public function billPrefix(): string
    {
        return $this->bill_prefix ?: self::DEFAULT_BILL_PREFIX;
    }

    public function wholesaleMargin(): float
    {
        return (float) ($this->wholesale_margin ?? self::DEFAULT_WHOLESALE_MARGIN);
    }

    public function wholesaleMarkup(): float
    {
        return (float) ($this->wholesale_markup ?? self::DEFAULT_WHOLESALE_MARKUP);
    }

    public function pricesFromCost(): bool
    {
        return $this->wholesale_pricing === self::PRICING_COST_PLUS_MARKUP;
    }

    public function pricingFormulas()
    {
        return $this->hasMany(PricingFormula::class);
    }

    /** The formula picked for this shop, even while another pricing method is in use. */
    public function formula()
    {
        return $this->hasOne(PricingFormula::class)->where('is_active', true);
    }

    /** The formula wholesale rates are worked out with, if the shop uses one. */
    public function activeFormula(): ?PricingFormula
    {
        return $this->wholesale_pricing === self::PRICING_CUSTOM_FORMULA ? $this->formula : null;
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'shop_user')
                    ->using(ShopUser::class)
                    ->withPivot('role')
                    ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status !== self::STATUS_INACTIVE;
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orderReturns()
    {
        return $this->hasMany(OrderReturn::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
