<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A credit card or loan the shop pays back. What is owed comes from DebtService. */
class Debt extends Model
{
    public const KINDS = ['card', 'loan'];

    protected $fillable = ['shop_id', 'kind', 'name', 'opening_owed', 'instalment', 'next_due_on', 'note'];

    protected $casts = [
        'opening_owed' => 'decimal:2',
        'instalment' => 'decimal:2',
        'next_due_on' => 'date:Y-m-d',
    ];

    public function entries()
    {
        return $this->hasMany(CashEntry::class);
    }

    /** Whether anything was ever recorded on it, so it must stay on record. */
    public function isUsed(): bool
    {
        return $this->entries()->withTrashed()->exists();
    }
}
