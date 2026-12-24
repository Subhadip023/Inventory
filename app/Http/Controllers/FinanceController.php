<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesFinance;
use App\Http\Requests\CashBookRequest;
use App\Http\Requests\CashCountRequest;
use App\Http\Requests\StoreCashEntryRequest;
use App\Models\Batch;
use App\Models\CashBook;
use App\Models\CashEntry;
use App\Models\Shop;
use App\Services\CashBookService;
use App\Services\DebtService;
use App\Services\DuesService;
use App\Services\MonthlyProfitService;
use App\Support\OrderFilters;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Cash and bank book, expenses, monthly profit and dues: the owner, or a role with finance.manage. */
class FinanceController extends Controller
{
    use ManagesFinance;

    private const PER_PAGE = 50;

    public function __construct(private CashBookService $cash, private DebtService $debts)
    {
    }

    public function index(Request $request)
    {
        $shop = $this->shop();
        $book = $this->cash->book($shop);
        $today = Batch::today()->toDateString();
        $filters = OrderFilters::from($request->query());
        $from = $filters->from ?? $filters->to ?? $today;
        $to = $filters->to ?? $today;
        // A year at most, so the page stays quick.
        $from = max($from, Carbon::parse($to)->subYear()->toDateString());

        $rows = null;
        if ($book) {
            $all = $this->cash->movements($book, $from, $to);
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = new LengthAwarePaginator(
                $this->cash->describe($all->forPage($page, self::PER_PAGE)->values(), $request->user()->canManagePurchases($shop->id)),
                $all->count(), self::PER_PAGE, $page
            );
        }

        return Inertia::render('Finance/CashBook', [
            'book' => $book ? ['starts_on' => $book->starts_on->toDateString()] + $book->only(['opening_cash', 'opening_bank']) : null,
            'rows' => $rows,
            'summary' => $book ? $this->cash->summary($book, $from, $to) : null,
            // What the drawer should hold now, whatever dates are shown.
            'cashNow' => $book ? $this->cash->balance($book, 'cash') : null,
            'lastCount' => CashEntry::where('shop_id', $shop->id)->where('kind', CashEntry::COUNT)->latest('id')->value('created_at'),
            'filters' => ['from' => $from, 'to' => $to],
            'debts' => $this->debts->all($shop->id),
            'dueSoon' => $this->debts->dueSoon($shop->id),
            'presets' => OrderFilters::presets(),
            'today' => $today,
            'categories' => CashEntry::CATEGORIES,
        ]);
    }

    public function expenses(Request $request)
    {
        $shop = $this->shop();
        $filters = OrderFilters::from($request->query());
        [$from, $to] = $filters->from || $filters->to || $request->boolean('all')
            ? [$filters->from, $filters->to]
            : OrderFilters::presets()['This month'];
        $category = in_array($request->query('category'), CashEntry::CATEGORIES, true) ? $request->query('category') : null;

        $inDates = CashEntry::where('shop_id', $shop->id)->where('kind', CashEntry::EXPENSE)
            ->when($from, fn ($q) => $q->whereDate('entry_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_on', '<=', $to));

        return Inertia::render('Finance/Expenses', [
            'expenses' => (clone $inDates)->when($category, fn ($q) => $q->where('category', $category))
                ->with(['createdBy:id,name', 'debt:id,name'])->orderByDesc('entry_on')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (CashEntry $e) => [
                    'id' => $e->id, 'day' => $e->entry_on->toDateString(), 'category' => $e->category, 'account' => $e->account,
                    'debt_id' => $e->debt_id, 'debt' => $e->debt?->name,
                    'amount' => -1 * (float) $e->amount, 'paid_to' => $e->paid_to, 'note' => $e->note, 'by' => $e->createdBy?->name,
                ]),
            'totals' => $inDates->groupBy('category')->selectRaw('category, -SUM(amount) as total')->toBase()->get()
                ->map(fn ($t) => ['category' => $t->category, 'total' => round((float) $t->total, 2)])->sortByDesc('total')->values(),
            'debts' => $this->debts->all($shop->id),
            'filters' => (object) array_filter(['from' => $from, 'to' => $to, 'category' => $category]),
            'presets' => OrderFilters::presets(),
            'today' => Batch::today()->toDateString(),
            'categories' => CashEntry::CATEGORIES,
        ]);
    }

    public function profit(Request $request, MonthlyProfitService $profit)
    {
        $shop = $this->shop();
        $months = $profit->months($shop);
        $month = in_array($request->query('month'), $months, true) ? $request->query('month') : $months[0];
        // The chosen month first, then the ones before it to compare with.
        $shown = array_map(fn ($m) => $profit->forMonth($shop, $m), MonthlyProfitService::back($month, 6, end($months)));

        return Inertia::render('Finance/Profit', [
            'months' => $months,
            'current' => $shown[0],
            'history' => array_map(fn ($m) => ['month' => $m['month'], 'sales' => $m['bills']['sales'], 'bill_profit' => $m['bills']['profit'],
                'costs' => round($m['expenses_total'] - $m['count_difference'], 2), 'profit' => $m['profit']], $shown),
            'expiredStock' => $profit->expiredStock($shop, $month),
            'isThisMonth' => $month === MonthlyProfitService::current(),
            'gstRegistered' => $shop->isGstRegistered(),
        ]);
    }

    public function dues(Request $request, DuesService $dues)
    {
        $shop = $this->shop();

        return Inertia::render('Finance/Dues', [
            'customers' => $dues->customers($shop->id),
            'suppliers' => $dues->suppliers($shop->id),
            'customerAdvances' => $dues->customerAdvances($shop->id),
            'canOpenSuppliers' => $request->user()->canManagePurchases($shop->id),
        ]);
    }

    /** Set or correct where the book starts. */
    public function saveBook(CashBookRequest $request)
    {
        CashBook::updateOrCreate(['shop_id' => $this->shop()->id], $request->validated());

        return back()->with('success', 'Opening balance saved.');
    }

    public function store(StoreCashEntryRequest $request)
    {
        $shop = $this->shop();
        $entry = $this->cash->add($shop, $request->user(), $request->validated());

        return $this->saved($shop, $entry);
    }

    /** Correct an expense. */
    public function update(StoreCashEntryRequest $request, CashEntry $entry)
    {
        $shop = $this->shop($entry);
        abort_unless($entry->kind === CashEntry::EXPENSE, 404);
        $this->cash->change($entry, $request->user(), $request->validated());

        return $this->saved($shop, $entry->refresh());
    }

    private function saved(Shop $shop, CashEntry $entry)
    {
        $book = $this->cash->book($shop);

        // Kept as an expense either way, but the opening balance already allows for it.
        return $book && $entry->account !== CashEntry::ON_CREDIT && $entry->entry_on < $book->starts_on
            ? back()->with('info', 'Saved. It is from before your cash book starts, so your cash and bank balance do not change.')
            : back()->with('success', 'Saved.');
    }

    public function count(CashCountRequest $request)
    {
        $book = $this->cash->book($this->shop());
        abort_unless((bool) $book, 404);

        try {
            $entry = $this->cash->count($book, $request->user(), (float) $request->validated('counted'), $request->validated('note'));
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['note' => $e->getMessage()]);
        }

        return back()->with('success', CashBookService::title($entry).'.');
    }

    /** Take a wrong entry out of the book. */
    public function destroy(Request $request, CashEntry $entry)
    {
        $this->shop($entry);
        $entry->update(['deleted_by' => $request->user()->id]);
        $entry->delete();

        return back()->with('success', 'Entry removed.');
    }
}
