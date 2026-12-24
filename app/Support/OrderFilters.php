<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filters of the Orders list, read from the page address. Values that make no
 * sense are ignored rather than refused, so an old bookmark still opens.
 * Dates are whole days on the shop's calendar; bills are stored in UTC.
 */
class OrderFilters
{
    public const STATUSES = ['paid', 'due', 'returned', 'cancelled'];

    private function __construct(
        public readonly string $search,
        public readonly ?string $from,
        public readonly ?string $to,
        public readonly ?string $status,
        public readonly ?int $staff,
    ) {
    }

    /** @param array<string, mixed> $input */
    public static function from(array $input): self
    {
        $text = fn (string $key) => is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
        $from = self::date($text('from'));
        $to = self::date($text('to'));
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return new self(
            mb_substr($text('search'), 0, 100),
            $from,
            $to,
            in_array($text('status'), self::STATUSES, true) ? $text('status') : null,
            ctype_digit($text('staff')) && (int) $text('staff') > 0 ? (int) $text('staff') : null,
        );
    }

    /**
     * Whether the address asks for nothing, so the list shows today's bills.
     * ?all=1 asks for every bill.
     */
    public static function isDefaultView(array $input): bool
    {
        return array_intersect_key($input, array_flip(['all', 'search', 'from', 'to', 'status', 'staff'])) === [];
    }

    public static function today(): self
    {
        [$from, $to] = self::presets()['Today'];

        return self::from(['from' => $from, 'to' => $to]);
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /** Only the filters in use. */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn ($v) => $v !== null && $v !== '');
    }

    public function apply(Builder $orders): Builder
    {
        return $this->applyBill($this->applyDates($orders));
    }

    /** Returns made in the chosen dates, on bills that match the other filters. */
    public function applyToReturns(Builder $returns): Builder
    {
        return $this->applyDates($returns)->whereHas('order', fn ($q) => $this->applyBill($q));
    }

    private function applyDates(Builder $q): Builder
    {
        return $q
            ->when($this->from, fn ($q) => $q->where('created_at', '>=', self::startOfDay($this->from)))
            ->when($this->to, fn ($q) => $q->where('created_at', '<', self::startOfDay($this->to, 1)));
    }

    private function applyBill(Builder $orders): Builder
    {
        return $orders
            ->when($this->staff, fn ($q) => $q->where('created_by', $this->staff))
            ->when($this->status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
            ->when($this->status === 'returned', fn ($q) => $q->where('returned_amount', '>', 0))
            ->when($this->status === 'paid', fn ($q) => $q->notCancelled()->where('payment_status', 'paid'))
            ->when($this->status === 'due', fn ($q) => $q->notCancelled()->where('payment_status', '!=', 'paid'))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $this->applySearch($q)));
    }

    /**
     * Part of a customer's name or phone, or a bill number: 12 and #12 find the
     * twelfth bill of any year, and the old bill 12; INV/26-27/0012 only that one.
     */
    private function applySearch(Builder $q): void
    {
        $like = '%'.$this->search.'%';
        $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $like)
            // Short numbers are bill numbers; they would match far too many phones.
            ->when(strlen($this->search) >= 4, fn ($c) => $c->orWhere('phone', 'like', $like)));

        if (preg_match('/^#?\s*(\d{1,9})$/', $this->search, $m)) {
            $q->orWhere('bill_seq', (int) $m[1])
                ->orWhere(fn ($q) => $q->whereNull('bill_seq')->where('id', (int) $m[1]));
        } elseif (preg_match('/^INV-?\s*(\d{1,9})$/i', $this->search, $m)) {
            $q->orWhere('bill_no', sprintf('INV-%06d', $m[1]));
        } elseif (preg_match('/\d/', $this->search) && str_contains($this->search, '/')) {
            $q->orWhere('bill_no', 'like', $like);
        }
    }

    /** First moment of a day on the shop's calendar, in UTC as the database has it. */
    public static function startOfDay(string $date, int $addDays = 0): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $date, self::timezone())->addDays($addDays)->utc();
    }

    /** The shop's calendar day of a moment stored in UTC. */
    public static function dayOf(string|\DateTimeInterface $utc): string
    {
        return Carbon::parse($utc, 'UTC')->setTimezone(self::timezone())->toDateString();
    }

    /** Ready-made date ranges: name => [from, to]. */
    public static function presets(): array
    {
        $today = Carbon::now(self::timezone())->startOfDay();
        $day = fn (Carbon $d) => $d->toDateString();

        return [
            'Today' => [$day($today), $day($today)],
            'Yesterday' => [$day($today->copy()->subDay()), $day($today->copy()->subDay())],
            'Last 7 days' => [$day($today->copy()->subDays(6)), $day($today)],
            'This month' => [$day($today->copy()->startOfMonth()), $day($today)],
            'Last month' => [$day($today->copy()->subMonthNoOverflow()->startOfMonth()), $day($today->copy()->subMonthNoOverflow()->endOfMonth())],
        ];
    }

    private static function date(string $value): ?string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    private static function timezone(): string
    {
        return config('app.business_timezone', 'Asia/Kolkata');
    }
}
