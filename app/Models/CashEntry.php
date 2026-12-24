<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money in or out that no bill or payment records. `amount` is what it does to `account`. */
class CashEntry extends Model
{
    use SoftDeletes;

    public const ACCOUNTS = ['cash', 'bank'];

    public const EXPENSE = 'expense';
    public const OWNER_IN = 'owner_in';
    public const OWNER_OUT = 'owner_out';
    public const TRANSFER = 'transfer'; // from `account` to the other one
    public const COUNT = 'count'; // `amount` is what was extra or short

    public const CATEGORIES = [
        'Rent', 'Salary', 'Transport', 'Electricity', 'Phone and internet', 'Packing and stationery', 'Repairs',
        'Licence and fees', 'Bank charges', 'Tax', 'Furniture and equipment', 'Security deposit', 'Other',
    ];

    protected $fillable = ['shop_id', 'created_by', 'kind', 'category', 'account', 'amount', 'counted_amount', 'entry_on', 'paid_to', 'note', 'deleted_by'];

    protected $casts = [
        'amount' => 'decimal:2',
        'counted_amount' => 'decimal:2',
        'entry_on' => 'date:Y-m-d',
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
