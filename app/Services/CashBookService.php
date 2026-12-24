<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\CashBook;
use App\Models\CashEntry;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Shop;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\OrderFilters;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A shop's cash and bank. Money on bills, payments to suppliers and refunds is
 * read from those records every time, never copied, so the book can't drift from
 * them. Anything not paid in cash counts as bank.
 *
 * Days are the shop's calendar days, both ends included.
 */
class CashBookService
{
    public function book(Shop $shop): ?CashBook
    {
        return CashBook::firstWhere('shop_id', $shop->id);
    }

    /**
     * Opening balance, money in, money out and closing balance of each account.
     *
     * @return array<string, array{opening: float, in: float, out: float, closing: float}>
     */
    public function summary(CashBook $book, string $from, string $to): array
    {
        $start = $book->starts_on->toDateString();
        $from = max($from, $start);
        $before = $from > $start ? $this->totals($book, $start, Carbon::parse($from)->subDay()->toDateString()) : collect();
        $during = $from <= $to ? $this->totals($book, $from, $to) : collect();

        $summary = [];
        foreach (CashEntry::ACCOUNTS as $account) {
            $earlier = $before->get($account);
            $opening = round((float) $book->{"opening_{$account}"} + (float) $earlier?->money_in - (float) $earlier?->money_out, 2);
            $in = round((float) $during->get($account)?->money_in, 2);
            $out = round((float) $during->get($account)?->money_out, 2);
            $summary[$account] = ['opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => round($opening + $in - $out, 2)];
        }

        return $summary;
    }

    /** What an account should hold now. */
    public function balance(CashBook $book, string $account): float
    {
        $today = Batch::today()->toDateString();

        return $this->summary($book, $today, $today)[$account]['closing'];
    }

    /** Every movement in these days, newest first, as plain rows (see describe()). */
    public function movements(CashBook $book, string $from, string $to): Collection
    {
        return $this->union($book, max($from, $book->starts_on->toDateString()), $to)->get()
            ->each(fn ($m) => $m->day = $m->day ? substr($m->day, 0, 10) : OrderFilters::dayOf($m->at))
            ->sort(fn ($a, $b) => [$b->day, $b->at, $b->id] <=> [$a->day, $a->at, $a->id])
            ->values();
    }

    /**
     * Words and links for some movements.
     *
     * @param  bool  $linkSuppliers  whether the reader may open supplier pages
     */
    public function describe(Collection $movements, bool $linkSuppliers): Collection
    {
        $ids = fn (string $source) => $movements->where('source', $source)->pluck('id');
        $records = [
            'payment' => Payment::with(['order:id,bill_no', 'customer:id,name'])->findMany($ids('payment'))->keyBy('id'),
            'cancelled' => Order::with('customer:id,name')->findMany($ids('cancelled'))->keyBy('id'),
            'return' => OrderReturn::with(['order:id,bill_no,customer_id', 'order.customer:id,name'])->findMany($ids('return'))->keyBy('id'),
            'supplier' => SupplierPayment::with(['supplier:id,name', 'purchase:id,bill_no'])->findMany($ids('supplier'))->keyBy('id'),
            'entry' => CashEntry::with(['createdBy:id,name', 'debt:id,name'])->findMany($ids('entry'))->keyBy('id'),
        ];
        $join = fn (?string ...$parts) => implode(' · ', array_filter($parts));

        return $movements->map(function ($m) use ($records, $join, $linkSuppliers) {
            $r = $records[$m->source]->get($m->id);
            [$title, $detail, $url] = match ($m->source) {
                'payment' => ["Bill {$r?->order?->bill_no}", $join($r?->customer?->name ?? 'Guest', $r?->reference_no), $r ? route('orders.show', $r->order_id, false) : null],
                'cancelled' => ["Refund, cancelled bill {$r?->bill_no}", $r?->customer?->name ?? 'Guest', $r ? route('orders.show', $r->id, false) : null],
                'return' => ["Refund, return {$r?->label}", $join($r?->order?->customer?->name ?? 'Guest', "bill {$r?->order?->bill_no}"), $r ? route('orders.show', $r->order_id, false) : null],
                'supplier' => ["Paid {$r?->supplier?->name}", $join($r?->purchase ? "with bill {$r->purchase->bill_no}" : null, $r?->mode === 'cheque' ? 'cheque' : null, $r?->reference_no),
                    $r && $linkSuppliers ? route('suppliers.show', $r->supplier_id, false) : null],
                'entry' => [$r ? self::title($r) : 'Entry', $join($r?->debt?->name, (float) $r?->interest > 0 ? 'interest ₹'.number_format((float) $r->interest, 2) : null, $r?->paid_to, $r?->note, $r?->createdBy ? "by {$r->createdBy->name}" : null),
                    $r?->debt_id ? route('finance.loans.show', $r->debt_id, false) : null],
            };

            return ['key' => "{$m->source}-{$m->id}-{$m->account}", 'day' => $m->day, 'account' => $m->account, 'amount' => (float) $m->amount,
                'title' => $title, 'detail' => $detail, 'url' => $url, 'entry_id' => $m->source === 'entry' ? $m->id : null];
        });
    }

    public static function title(CashEntry $entry): string
    {
        $difference = (float) $entry->amount;

        return match ($entry->kind) {
            CashEntry::EXPENSE => (string) $entry->category,
            CashEntry::OWNER_IN => 'Owner put money in',
            CashEntry::OWNER_OUT => 'Owner took money out',
            CashEntry::BORROWED => 'Borrowed money',
            CashEntry::REPAYMENT => 'Loan or card payment',
            CashEntry::TRANSFER => $entry->account === 'cash' ? 'Cash put in the bank' : 'Cash taken from the bank',
            CashEntry::COUNT => 'Cash counted: ₹'.number_format((float) $entry->counted_amount, 2)
                .($difference == 0 ? ', matches' : ($difference < 0 ? ', short' : ', extra')),
        };
    }

    /** @param  array  $data  validated by StoreCashEntryRequest, with a positive amount */
    public function add(Shop $shop, User $by, array $data): CashEntry
    {
        $sign = $data['kind'] === CashEntry::OWNER_IN ? 1 : -1;

        return CashEntry::create([...$data, 'amount' => $sign * $data['amount'], 'shop_id' => $shop->id, 'created_by' => $by->id]);
    }

    /** Correct an expense. What it said before is kept as a removed entry, with who changed it. */
    public function change(CashEntry $expense, User $by, array $data): void
    {
        DB::transaction(function () use ($expense, $by, $data) {
            $expense = CashEntry::lockForUpdate()->findOrFail($expense->id);
            $before = $expense->replicate();
            $expense->fill([...$data, 'amount' => -1 * $data['amount']]);
            if (! $expense->isDirty()) {
                return;
            }
            $before->forceFill(['created_at' => $expense->created_at, 'deleted_by' => $by->id, 'deleted_at' => now()])->save();
            $expense->save();
        });
    }

    /**
     * Record what is really in the drawer now. Any difference is written into the
     * book, so tomorrow starts from the real amount.
     *
     * @throws \DomainException when it differs and no reason is given
     */
    public function count(CashBook $book, User $by, float $counted, ?string $note): CashEntry
    {
        return DB::transaction(function () use ($book, $by, $counted, $note) {
            // Locked so two counts at once can't both write the same difference.
            $book = CashBook::lockForUpdate()->findOrFail($book->id);
            $difference = round($counted - $this->balance($book, 'cash'), 2);
            if ($difference != 0 && blank($note)) {
                throw new \DomainException('Cash is '.($difference < 0 ? 'short' : 'extra').' by ₹'.number_format(abs($difference), 2).'. Look for a missed entry first. If you find none, write what you think happened.');
            }

            return CashEntry::create([
                'shop_id' => $book->shop_id, 'created_by' => $by->id, 'kind' => CashEntry::COUNT, 'account' => 'cash',
                'amount' => $difference, 'counted_amount' => $counted, 'entry_on' => Batch::today()->toDateString(), 'note' => $note,
            ]);
        });
    }

    /** Money in and out per account. */
    private function totals(CashBook $book, string $from, string $to): Collection
    {
        return DB::query()->fromSub($this->union($book, $from, $to), 'm')->groupBy('account')
            ->selectRaw('account, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as money_in, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as money_out')
            ->get()->keyBy('account');
    }

    /** Every place money moves. `day` is null where only the exact time is stored. */
    private function union(CashBook $book, string $from, string $to): Builder
    {
        $timed = fn (Builder $q, string $column) => $q->where($column, '>=', OrderFilters::startOfDay($from))->where($column, '<', OrderFilters::startOfDay($to, 1));
        $dated = fn (Builder $q, string $column) => $q->whereDate($column, '>=', $from)->whereDate($column, '<=', $to)->whereNull('deleted_at');
        $account = fn (string $mode) => "CASE WHEN {$mode} = 'cash' THEN 'cash' ELSE 'bank' END as account";
        $table = fn (string $name) => DB::table($name)->where('shop_id', $book->shop_id);

        $sources = [
            // On the bill, or later against what the customer owed.
            $timed($table('payments'), 'created_at')->selectRaw("'payment' as source, id, created_at as at, NULL as day, {$account('mode')}, amount"),
            $timed($table('orders')->where('refund_amount', '>', 0), 'cancelled_at')->selectRaw("'cancelled' as source, id, cancelled_at as at, NULL as day, {$account('refund_mode')}, -refund_amount as amount"),
            $timed($table('order_returns')->where('refund_amount', '>', 0), 'created_at')->selectRaw("'return' as source, id, created_at as at, NULL as day, {$account('refund_mode')}, -refund_amount as amount"),
            $dated($table('supplier_payments'), 'paid_on')->selectRaw("'supplier' as source, id, created_at as at, paid_on as day, {$account('mode')}, -amount as amount"),
            // Expenses on a card or loan move no money until it is paid back.
            $dated($table('cash_entries')->whereIn('account', CashEntry::ACCOUNTS), 'entry_on')->selectRaw("'entry' as source, id, created_at as at, entry_on as day, account, amount"),
            // The other side of a transfer.
            $dated($table('cash_entries')->where('kind', CashEntry::TRANSFER), 'entry_on')
                ->selectRaw("'entry' as source, id, created_at as at, entry_on as day, CASE WHEN account = 'cash' THEN 'bank' ELSE 'cash' END as account, -amount as amount"),
        ];

        return collect($sources)->reduce(fn (?Builder $all, Builder $q) => $all ? $all->unionAll($q) : $q);
    }
}
