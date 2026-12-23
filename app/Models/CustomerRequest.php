<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A customer's phone order in the order book. */
class CustomerRequest extends Model
{
    public const OPEN = ['waiting', 'partial'];

    public const STATUSES = ['waiting', 'partial', 'supplied', 'cancelled'];

    protected $fillable = ['shop_id', 'customer_id', 'created_by', 'number', 'needed_by', 'note', 'status', 'cancel_reason'];

    protected $casts = ['needed_by' => 'date:Y-m-d', 'number' => 'integer'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(CustomerRequestItem::class)->orderBy('id');
    }

    /** Bills made for it. */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn($this->qualifyColumn('status'), self::OPEN);
    }
}
