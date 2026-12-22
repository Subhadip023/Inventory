<?php

namespace App\Support\Pricing;

/**
 * An Excel-style pricing formula, e.g. ROUND(IF(MRP/COST >= 3, COST*1.18, COST*1.1), 2).
 *
 * The text is parsed into a tree and worked out here. It is never run as PHP, so
 * only the names, functions and operators below can do anything.
 */
final class Formula
{
    public const VARIABLES = ['MRP', 'COST', 'GST', 'MRP_EX_GST'];

    /** Function => [fewest, most] arguments. */
    public const FUNCTIONS = [
        'IF' => [3, 3], 'AND' => [1, 20], 'OR' => [1, 20], 'MIN' => [1, 20], 'MAX' => [1, 20],
        'ROUND' => [1, 2], 'ROUNDUP' => [1, 2], 'ROUNDDOWN' => [1, 2],
    ];

    public const MAX_LENGTH = 500;

    private const MAX_DEPTH = 40;

    private const COMPARISONS = ['>=', '<=', '<>', '>', '<', '='];

    /** Differences smaller than this are floating point noise (0.3/0.1 is 2.9999999999999996). */
    private const EPSILON = 1e-9;

    /** @var array<int, array{0: string, 1: string}> */
    private array $tokens;

    private int $pos = 0;

    private int $depth = 0;

    private array $tree;

    private function __construct(string $text)
    {
        $this->tokens = self::tokenize($text);
        $this->tree = $this->comparison();
        if ($this->peek() !== null) {
            throw new FormulaException("Unexpected \"{$this->peek()}\". Check the brackets and operators.");
        }
        if (self::isCondition($this->tree)) {
            throw new FormulaException('The formula must give a price, not a yes/no answer. Put the condition inside IF().');
        }
    }

    /** @throws FormulaException with a message the shop owner can act on */
    public static function parse(string $text): self
    {
        $text = preg_replace('/^\s*=/', '', $text);
        if (trim($text) === '') {
            throw new FormulaException('Enter a formula.');
        }
        if (strlen($text) > self::MAX_LENGTH) {
            throw new FormulaException('The formula is too long (at most '.self::MAX_LENGTH.' characters).');
        }

        return new self($text);
    }

    /**
     * @param  array<string, ?float>  $values  one per VARIABLES; null when not known
     *
     * @throws FormulaException when a value it needs is missing, or on division by zero
     */
    public function evaluate(array $values): float
    {
        $result = self::value($this->tree, $values);
        if (! is_finite($result)) {
            throw new FormulaException('The result is too large.');
        }

        return $result;
    }

    // --- Parsing ----------------------------------------------------------

    private static function tokenize(string $text): array
    {
        $tokens = [];
        $offset = 0;
        $pattern = '/\G\s*(?:(?<number>\d+(?:\.\d+)?|\.\d+)|(?<name>[A-Za-z_][A-Za-z0-9_]*)|(?<symbol>>=|<=|<>|[-+*\/%(),<>=]))/A';
        $text = rtrim($text);
        while ($offset < strlen($text)) {
            if (! preg_match($pattern, $text, $m, PREG_UNMATCHED_AS_NULL, $offset)) {
                $rest = ltrim(substr($text, $offset));
                throw new FormulaException('Cannot read "'.mb_substr(mb_scrub($rest), 0, 10).'".');
            }
            $offset += strlen($m[0]);
            $tokens[] = match (true) {
                $m['number'] !== null => ['number', $m['number']],
                $m['name'] !== null => ['name', strtoupper($m['name'])],
                default => ['symbol', $m['symbol']],
            };
        }

        return $tokens;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos][1] ?? null;
    }

    private function accept(string ...$symbols): ?string
    {
        [$type, $text] = $this->tokens[$this->pos] ?? [null, null];
        if ($type === 'symbol' && in_array($text, $symbols, true)) {
            $this->pos++;

            return $text;
        }

        return null;
    }

    private function comparison(): array
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new FormulaException('The formula has too many brackets inside brackets.');
        }
        $left = $this->sum();
        if ($op = $this->accept(...self::COMPARISONS)) {
            $left = [$op, $left, $this->sum()];
            if (in_array($this->peek(), self::COMPARISONS, true)) {
                throw new FormulaException('Compare two values at a time. Use AND() to join conditions.');
            }
        }
        $this->depth--;

        return $left;
    }

    private function sum(): array
    {
        $left = $this->product();
        while ($op = $this->accept('+', '-')) {
            $left = [$op, $left, $this->product()];
        }

        return $left;
    }

    private function product(): array
    {
        $left = $this->signed();
        while ($op = $this->accept('*', '/')) {
            $left = [$op, $left, $this->signed()];
        }

        return $left;
    }

    private function signed(): array
    {
        $negative = false;
        while ($op = $this->accept('-', '+')) {
            $negative = $negative !== ($op === '-');
        }
        $node = $this->single();
        while ($this->accept('%')) {
            $node = ['/', $node, ['number', 100.0]];
        }

        return $negative ? ['negate', $node] : $node;
    }

    private function single(): array
    {
        if ($this->accept('(')) {
            $node = $this->comparison();
            $this->expect(')');

            return $node;
        }

        [$type, $text] = $this->tokens[$this->pos] ?? [null, null];
        if ($type === null) {
            throw new FormulaException('The formula ends too early. Something is missing at the end.');
        }
        $this->pos++;
        if ($type === 'number') {
            return ['number', (float) $text];
        }
        if ($type === 'symbol') {
            throw new FormulaException("Unexpected \"{$text}\". A number or name is missing before it.");
        }
        if (isset(self::FUNCTIONS[$text])) {
            return $this->call($text);
        }
        if (in_array($text, self::VARIABLES, true)) {
            return ['variable', $text];
        }

        throw new FormulaException("\"{$text}\" is not known. Use ".implode(', ', self::VARIABLES).' or '.implode(', ', array_keys(self::FUNCTIONS)).'.');
    }

    private function call(string $name): array
    {
        if (! $this->accept('(')) {
            throw new FormulaException("{$name} needs brackets, e.g. {$name}(...).");
        }
        $args = [];
        do {
            $args[] = $this->comparison();
        } while ($this->accept(','));
        $this->expect(')');

        [$min, $max] = self::FUNCTIONS[$name];
        if (count($args) < $min || count($args) > $max) {
            $need = $min === $max ? $min : "{$min} to {$max}";
            throw new FormulaException("{$name} needs {$need} values, separated by commas.");
        }

        return ['call', $name, $args];
    }

    private function expect(string $symbol): void
    {
        if (! $this->accept($symbol)) {
            throw new FormulaException($this->peek() === null
                ? "A closing \"{$symbol}\" is missing."
                : "Expected \"{$symbol}\" before \"{$this->peek()}\".");
        }
    }

    private static function isCondition(array $node): bool
    {
        return in_array($node[0], self::COMPARISONS, true)
            || ($node[0] === 'call' && in_array($node[1], ['AND', 'OR'], true));
    }

    // --- Working it out ---------------------------------------------------

    /** Conditions are 1.0 (true) or 0.0 (false). */
    private static function value(array $node, array $values): float
    {
        $of = fn (array $n) => self::value($n, $values);

        switch ($node[0]) {
            case 'number':
                return $node[1];
            case 'variable':
                return $values[$node[1]] ?? throw new FormulaException("This batch has no {$node[1]}.");
            case 'negate':
                return -$of($node[1]);
            case 'call':
                return self::callValue($node[1], $node[2], $of);
        }

        $a = $of($node[1]);
        $b = $of($node[2]);
        $same = abs($a - $b) < self::EPSILON;

        return match ($node[0]) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => abs($b) < self::EPSILON ? throw new FormulaException('The formula divides by zero.') : $a / $b,
            '=' => (float) $same,
            '<>' => (float) ! $same,
            '>' => (float) (! $same && $a > $b),
            '<' => (float) (! $same && $a < $b),
            '>=' => (float) ($same || $a > $b),
            '<=' => (float) ($same || $a < $b),
        };
    }

    private static function callValue(string $name, array $args, \Closure $of): float
    {
        switch ($name) {
            case 'IF': // Only the chosen side is worked out, so IF can guard a division.
                return $of($args[0]) != 0.0 ? $of($args[1]) : $of($args[2]);
            case 'AND':
                foreach ($args as $arg) {
                    if ($of($arg) == 0.0) {
                        return 0.0;
                    }
                }

                return 1.0;
            case 'OR':
                foreach ($args as $arg) {
                    if ($of($arg) != 0.0) {
                        return 1.0;
                    }
                }

                return 0.0;
            case 'MIN':
                return min(array_map($of, $args));
            case 'MAX':
                return max(array_map($of, $args));
        }

        // ROUND, ROUNDUP, ROUNDDOWN. As in Excel, up and down mean away from and towards zero.
        $value = $of($args[0]);
        $digits = isset($args[1]) ? (int) max(-6, min(6, $of($args[1]))) : 0;
        if ($name === 'ROUND') {
            return round($value, $digits);
        }
        $scale = 10 ** $digits;
        $steps = round(abs($value) * $scale, 8); // drop noise: 1.1*30 is 33.000000000000004
        $steps = $name === 'ROUNDUP' ? ceil($steps) : floor($steps);

        return ($value < 0 ? -1 : 1) * $steps / $scale;
    }
}
