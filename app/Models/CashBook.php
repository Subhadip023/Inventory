<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where a shop's cash book starts, and what it had then. See CashBookService. */
class CashBook extends Model
{
    protected $fillable = ['shop_id', 'starts_on', 'opening_cash', 'opening_bank'];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'opening_cash' => 'decimal:2',
        'opening_bank' => 'decimal:2',
    ];
}
