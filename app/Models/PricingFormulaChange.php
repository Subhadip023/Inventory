<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One entry in a shop's pricing formula history. Never edited. */
class PricingFormulaChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['shop_id', 'user_id', 'action', 'name', 'expression'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
