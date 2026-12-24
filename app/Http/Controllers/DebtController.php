<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesFinance;
use App\Http\Requests\DebtEntryRequest;
use App\Http\Requests\DebtRequest;
use App\Models\Batch;
use App\Models\CashEntry;
use App\Models\Debt;
use App\Services\CashBookService;
use App\Services\DebtService;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Credit cards and loans. */
class DebtController extends Controller
{
    use ManagesFinance;

    public function __construct(private DebtService $debts)
    {
    }

    public function index()
    {
        return Inertia::render('Finance/Loans', [
            'debts' => $this->debts->all($this->shop()->id),
            'today' => Batch::today()->toDateString(),
        ]);
    }

    public function show(Debt $debt)
    {
        $shop = $this->shop($debt);

        return Inertia::render('Finance/Loan', [
            'debt' => $this->debts->all($shop->id)->firstWhere('id', $debt->id),
            'entries' => $debt->entries()->with('createdBy:id,name')->orderByDesc('entry_on')->orderByDesc('id')->paginate(50)
                ->through(fn (CashEntry $e) => [
                    'id' => $e->id, 'day' => $e->entry_on->toDateString(), 'title' => CashBookService::title($e), 'note' => $e->note, 'paid_to' => $e->paid_to,
                    'by' => $e->createdBy?->name, 'account' => $e->account, 'amount' => (float) $e->amount, 'interest' => (float) $e->interest,
                    'added' => $e->owedChange(),
                ]),
            'today' => Batch::today()->toDateString(),
            'canDelete' => ! $debt->isUsed(),
        ]);
    }

    public function store(DebtRequest $request)
    {
        Debt::create($request->validated() + ['shop_id' => $this->shop()->id]);

        return back()->with('success', 'Saved.');
    }

    public function update(DebtRequest $request, Debt $debt)
    {
        $this->shop($debt);
        $debt->update($request->validated());

        return back()->with('success', 'Saved.');
    }

    public function destroy(Debt $debt)
    {
        $this->shop($debt);
        if ($debt->isUsed()) {
            return back()->with('error', 'It has entries, so it must be kept.');
        }
        $debt->delete();

        return redirect()->route('finance.loans.index')->with('success', 'Removed.');
    }

    public function borrow(DebtEntryRequest $request, Debt $debt)
    {
        $this->shop($debt);
        $this->debts->borrow($debt, $request->user(), $request->validated());

        return back()->with('success', 'Saved.');
    }

    public function repay(DebtEntryRequest $request, Debt $debt)
    {
        $this->shop($debt);
        try {
            $this->debts->repay($debt, $request->user(), $request->validated());
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment saved.');
    }
}
