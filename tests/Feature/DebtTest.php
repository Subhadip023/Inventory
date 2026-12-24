<?php

namespace Tests\Feature;

use App\Models\CashEntry;
use App\Models\Debt;
use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Credit cards and loans, and what they do to the cash book and profit. */
class DebtTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 06:00:00');
        $this->owner = User::factory()->create();
        $this->shop = $this->makeShop($this->owner);
        $this->in()->post('/finance/book', ['starts_on' => '2026-12-01', 'opening_cash' => 1000, 'opening_bank' => 5000]);
    }

    private function makeShop(User $owner): Shop
    {
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);

        return $shop;
    }

    private function in(?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->withSession(['current_shop' => $this->shop->id]);
    }

    private function debt(array $attrs = []): Debt
    {
        $this->in()->post('/finance/loans', $attrs + ['kind' => 'loan', 'name' => 'SBI'])->assertSessionHasNoErrors();

        return Debt::latest('id')->firstOrFail();
    }

    private function move(string $action, Debt $debt, float $amount, array $attrs = [])
    {
        return $this->in()->post("/finance/loans/{$debt->id}/{$action}", $attrs + ['amount' => $amount, 'account' => 'bank', 'entry_on' => '2026-12-24']);
    }

    private function expense(array $attrs)
    {
        return $this->in()->post('/finance/entries', $attrs + ['kind' => 'expense', 'category' => 'Rent', 'amount' => 100, 'account' => 'cash', 'entry_on' => '2026-12-24']);
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->in()->get($url)->assertOk()->viewData('page')['props']), true);
    }

    private function closing(): array
    {
        return array_map(fn ($a) => (float) $a['closing'], $this->props('/finance')['summary']);
    }

    public function test_a_loan_adds_to_the_bank_and_only_its_interest_is_a_cost(): void
    {
        $loan = $this->debt(['next_due_on' => '2026-12-31', 'instalment' => 1200]);
        $this->move('borrow', $loan, 10000)->assertSessionHasNoErrors();
        $this->assertEquals(['cash' => 1000, 'bank' => 15000], $this->closing());

        $this->move('repay', $loan, 1200, ['interest' => 200.5, 'next_due_on' => '2027-01-31'])->assertSessionHasNoErrors();
        $this->assertEquals(['cash' => 1000, 'bank' => 13800], $this->closing());
        $props = $this->props('/finance/loans');
        $this->assertEquals([9000.5, 200.5, '2027-01-31', 38, '2027-02-28'], array_map(fn ($k) => $props['debts'][0][$k], ['owed', 'interest_paid', 'next_due_on', 'days_left', 'due_after']));
        $profit = $this->props('/finance/profit')['current'];
        $this->assertEquals([['category' => 'Loan and card interest', 'total' => 200.5, 'why_not' => null]], $profit['expenses']);
        $this->assertEquals(-200.5, $profit['profit']);
        $this->assertSame(['Loan or card payment', 'Borrowed money'], array_column($this->props('/finance')['rows']['data'], 'title'));

        // Paid off: nothing more is due.
        $this->move('repay', $loan, 9000.5, ['next_due_on' => '2027-02-28'])->assertSessionHasNoErrors();
        $this->assertNull($loan->fresh()->next_due_on);
        $this->assertEquals(0, $this->props('/finance/loans')['debts'][0]['owed']);
    }

    public function test_an_expense_on_a_card_counts_once_and_moves_money_only_when_paid(): void
    {
        $card = $this->debt(['kind' => 'card', 'name' => 'HDFC', 'opening_owed' => 500]);
        $this->expense(['amount' => 300, 'account' => 'debt', 'debt_id' => $card->id])->assertSessionHas('success');
        $this->assertEquals(['cash' => 1000, 'bank' => 5000], $this->closing());
        $this->assertSame(0, $this->props('/finance')['rows']['total']);
        $expense = $this->props('/finance/expenses')['expenses']['data'][0];
        $this->assertEquals([300, 'HDFC'], [$expense['amount'], $expense['debt']]);

        $this->move('repay', $card, 800, ['account' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEquals(['cash' => 200, 'bank' => 5000], $this->closing());
        $this->assertEquals([0, -300], [$this->props('/finance/loans')['debts'][0]['owed'], $this->props('/finance/profit')['current']['profit']]);

        // Corrected: it was paid in cash after all, so the card is 300 overpaid.
        $this->in()->put('/finance/entries/'.$expense['id'], ['kind' => 'expense', 'category' => 'Rent', 'amount' => 300, 'account' => 'cash', 'debt_id' => $card->id, 'entry_on' => '2026-12-24'])->assertSessionHasNoErrors();
        $this->assertNull(CashEntry::find($expense['id'])->debt_id);
        $this->assertEquals([-300, -100], [$this->props("/finance/loans/{$card->id}")['debt']['owed'], $this->closing()['cash']]);
    }

    public function test_history_adds_up_to_what_is_owed_and_removing_an_entry_undoes_it(): void
    {
        $loan = $this->debt(['opening_owed' => 50]);
        $this->move('borrow', $loan, 1000);
        $this->move('repay', $loan, 250, ['interest' => 40]);
        $this->expense(['account' => 'debt', 'debt_id' => $loan->id]);

        $page = $this->props("/finance/loans/{$loan->id}");
        $this->assertEquals([940, 890], [$page['debt']['owed'], array_sum(array_column($page['entries']['data'], 'added'))]);
        $this->assertFalse($page['canDelete']);
        $this->in()->delete('/finance/entries/'.CashEntry::where('kind', 'repayment')->value('id'))->assertSessionHas('success');
        $this->assertEquals([1150, 6000], [$this->props('/finance/loans')['debts'][0]['owed'], $this->closing()['bank']]);

        $this->in()->delete("/finance/loans/{$loan->id}")->assertSessionHas('error');
        $this->in()->delete('/finance/loans/'.$this->debt()->id)->assertSessionHas('success');
        $this->assertSame(1, Debt::count());
    }

    public function test_wrong_amounts_are_refused(): void
    {
        $loan = $this->debt(['opening_owed' => 100]);
        $this->move('repay', $loan, 150)->assertSessionHasErrors('amount');
        $this->move('repay', $loan, 50, ['interest' => 60])->assertSessionHasErrors('interest');
        $this->move('repay', $loan, 50, ['entry_on' => '2026-12-25'])->assertSessionHasErrors('entry_on');
        $this->move('borrow', $loan, 0)->assertSessionHasErrors('amount');
        $this->move('borrow', $loan, 5, ['account' => 'debt'])->assertSessionHasErrors('account');
        $this->expense(['account' => 'debt'])->assertSessionHasErrors('debt_id');
        $this->expense(['kind' => 'owner_in', 'account' => 'debt', 'debt_id' => $loan->id])->assertSessionHasErrors('account');
        $this->assertSame(0, CashEntry::count());
        $this->move('repay', $loan, 150, ['interest' => 50])->assertSessionHasNoErrors();
    }

    public function test_payments_due_within_a_week_show_on_the_cash_book(): void
    {
        foreach (['Late' => '2026-12-20', 'Soon' => '2026-12-31', 'Later' => '2027-01-01'] as $name => $day) {
            $this->debt(['name' => $name, 'opening_owed' => 10, 'next_due_on' => $day]);
        }
        $this->debt(['name' => 'Paid', 'next_due_on' => '2026-12-24']);

        $due = $this->props('/finance')['dueSoon'];
        $this->assertSame([['Late', -4], ['Soon', 7]], array_map(fn ($d) => [$d['name'], $d['days_left']], $due));
    }

    public function test_only_this_shops_owner_reaches_its_debts(): void
    {
        $loan = $this->debt(['opening_owed' => 100]);
        $staff = User::factory()->create();
        $this->shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);
        $other = User::factory()->create();
        $otherShop = $this->makeShop($other);
        $data = ['kind' => 'loan', 'name' => 'X', 'amount' => 1, 'account' => 'cash', 'entry_on' => '2026-12-24'];

        foreach ([[$staff, $this->shop, 403], [$other, $otherShop, 404]] as [$user, $shop, $status]) {
            $as = fn () => $this->actingAs($user)->withSession(['current_shop' => $shop->id]);
            $as()->get("/finance/loans/{$loan->id}")->assertStatus($status);
            $as()->put("/finance/loans/{$loan->id}", $data)->assertStatus($status);
            $as()->delete("/finance/loans/{$loan->id}")->assertStatus($status);
            $as()->post("/finance/loans/{$loan->id}/borrow", $data)->assertStatus($status);
            $as()->post("/finance/loans/{$loan->id}/repay", $data)->assertStatus($status);
        }
        $this->in($staff)->get('/finance/loans')->assertForbidden();
        $this->actingAs($other)->withSession(['current_shop' => $otherShop->id])->get('/finance/loans')->assertInertia(fn (Assert $p) => $p->where('debts', []));
        $this->actingAs($other)->withSession(['current_shop' => $otherShop->id])->post('/finance/entries', ['kind' => 'expense', 'category' => 'Rent', 'account' => 'debt', 'debt_id' => $loan->id] + $data)->assertSessionHasErrors('debt_id');
        $this->assertSame(0, CashEntry::count());
    }
}
