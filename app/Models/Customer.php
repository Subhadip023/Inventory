<?php

namespace App\Models;

use App\Support\GstState;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    protected $table = 'customers';

    protected $fillable = [
        'shop_id',
        'name',
        'phone',
        'address',
        'state_code',
        'gst_number',
        'dl_number',
        'credit_limit',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
    ];

    protected $appends = [
        'current_balance',
    ];

    protected static function booted(): void
    {
        // A GSTIN belongs to one state, so it decides over a state picked by hand.
        static::saving(function (Customer $customer) {
            $customer->state_code = GstState::fromGstin($customer->gst_number) ?? $customer->state_code;
        });
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /** Phone orders in the order book. */
    public function requests()
    {
        return $this->hasMany(CustomerRequest::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'customer_id');
    }

    public function ledgerEntries()
    {
        return $this->hasMany(CustomerLedger::class, 'customer_id');
    }

    /**
     * Derived current balance: sum of ledger entries.
     * Positive = customer owes money, Negative = customer paid extra / in credit.
     */
    public function getCurrentBalanceAttribute(): float
    {
        // Use the pre-loaded sum (withSum('ledgerEntries', 'amount')) when present
        // to avoid one query per customer in listings.
        if (array_key_exists('ledger_entries_sum_amount', $this->attributes)) {
            return round((float) $this->attributes['ledger_entries_sum_amount'], 2);
        }

        return round((float) $this->ledgerEntries()->sum('amount'), 2);
    }

    public function scopeForShop($query, int $shopId)
    {
        return $query->where('shop_id', $shopId);
    }
}
