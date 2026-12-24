<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money in or out that no bill or payment records. `amount` is what it does to `account`. */
class CashEntry extends Model
{
    use SoftDeletes;

    public const ACCOUNTS = ['cash', 'bank'];

    /** An expense not paid yet: it is on the card or loan in debt_id. */
    public const ON_CREDIT = 'debt';

    public const EXPENSE = 'expense';
    public const OWNER_IN = 'owner_in';
    public const OWNER_OUT = 'owner_out';
    public const TRANSFER = 'transfer'; // from `account` to the other one
    public const COUNT = 'count'; // `amount` is what was extra or short

    public const BORROWED = 'borrowed'; // on the card or loan in debt_id
    public const REPAYMENT = 'repayment'; // of it; `interest` is part of `amount`

    public const CATEGORIES = [
        'Rent', 'Salary', 'Transport', 'Electricity', 'Phone and internet', 'Packing and stationery', 'Repairs',
        'Licence and fees', 'Bank charges', 'Tax', 'Furniture and equipment', 'Security deposit', 'Other',
    ];

    protected $fillable = ['shop_id', 'created_by', 'kind', 'category', 'debt_id', 'account', 'amount', 'interest', 'counted_amount', 'entry_on', 'paid_to', 'note', 'deleted_by'];

    protected $casts = [
        'amount' => 'decimal:2',
        'interest' => 'decimal:2',
        'counted_amount' => 'decimal:2',
        'entry_on' => 'date:Y-m-d',
    ];

    public function debt()
    {
        return $this->belongsTo(Debt::class);
    }

    /** What it does to the debt it is on. Same sum as DebtService::all(). */
    public function owedChange(): float
    {
        return round($this->kind === self::EXPENSE ? -1 * (float) $this->amount : (float) $this->amount + (float) $this->interest, 2);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
