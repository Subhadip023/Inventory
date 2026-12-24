<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\CashEntry;
use App\Models\Debt;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the shop owes on cards and loans. Always worked out from the entries:
 * money borrowed and things bought on credit add to it, repayments take off
 * all but their interest.
 */
class DebtService
{
    /** The shop's cards and loans with what is owed, those due first on top and paid ones last. */
    public function all(int $shopId): Collection
    {
        $debts = Debt::where('shop_id', $shopId)->orderBy('name')->get();
        $sums = CashEntry::whereIn('debt_id', $debts->pluck('id'))->groupBy('debt_id')
            ->selectRaw("debt_id, SUM(interest) as interest, SUM(CASE WHEN kind = 'expense' THEN -amount ELSE amount + interest END) as added")
            ->toBase()->get()->keyBy('debt_id');
        $today = Carbon::parse(Batch::today()->toDateString());

        return $debts->toBase()->map(fn (Debt $d) => [
            ...$d->only(['id', 'kind', 'name', 'opening_owed', 'instalment', 'note']),
            'owed' => round((float) $d->opening_owed + (float) $sums->get($d->id)?->added, 2),
            'interest_paid' => round((float) $sums->get($d->id)?->interest, 2),
            'next_due_on' => $d->next_due_on?->toDateString(),
            'days_left' => $d->next_due_on ? (int) $today->diffInDays($d->next_due_on->toDateString()) : null,
            // Suggested when this instalment is paid.
            'due_after' => $d->next_due_on?->copy()->addMonthNoOverflow()->toDateString(),
        ])->sortBy([fn ($a, $b) => ($a['owed'] <= 0) <=> ($b['owed'] <= 0), fn ($a, $b) => ($a['next_due_on'] ?? '9999') <=> ($b['next_due_on'] ?? '9999')])->values();
    }

    public function owed(Debt $debt): float
    {
        return $this->all((int) $debt->shop_id)->firstWhere('id', $debt->id)['owed'];
    }

    /** Payments to make within a week, or already late. */
    public function dueSoon(int $shopId): Collection
    {
        return $this->all($shopId)->filter(fn ($d) => $d['owed'] > 0 && $d['days_left'] !== null && $d['days_left'] <= 7)->values();
    }

    /** Money from the lender that reached the shop's cash or bank. */
    public function borrow(Debt $debt, User $by, array $data): void
    {
        $this->record($debt, $by, CashEntry::BORROWED, (float) $data['amount'], $data);
    }

    /**
     * Pay an instalment or a card bill.
     *
     * @throws \DomainException when it pays back more than is owed
     */
    public function repay(Debt $debt, User $by, array $data): void
    {
        DB::transaction(function () use ($debt, $by, $data) {
            // Locked so two clicks can't pay the same debt twice over.
            $debt = Debt::lockForUpdate()->findOrFail($debt->id);
            $interest = round((float) ($data['interest'] ?? 0), 2);
            $left = round($this->owed($debt) - ((float) $data['amount'] - $interest), 2);
            if ($left < 0) {
                throw new \DomainException('This pays back ₹'.number_format(-$left, 2).' more than you owe. If part of it is interest or fees, enter that below.');
            }
            $this->record($debt, $by, CashEntry::REPAYMENT, -1 * (float) $data['amount'], $data + ['interest' => $interest]);
            $debt->update(['next_due_on' => $left > 0 ? ($data['next_due_on'] ?? null) : null]);
        });
    }

    private function record(Debt $debt, User $by, string $kind, float $amount, array $data): void
    {
        CashEntry::create([
            'shop_id' => $debt->shop_id, 'debt_id' => $debt->id, 'created_by' => $by->id, 'kind' => $kind, 'account' => $data['account'],
            'amount' => $amount, 'interest' => $data['interest'] ?? 0, 'entry_on' => $data['entry_on'], 'note' => $data['note'] ?? null,
        ]);
    }
}
