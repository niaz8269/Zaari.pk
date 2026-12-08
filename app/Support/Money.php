<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact money arithmetic with BCMath. Amounts travel as decimal strings ("1234.50"); nothing here uses floats.
 * Storage is DECIMAL(14,2). Shares of a total are split with the largest-remainder method so they add up to the paisa.
 */
final class Money
{
    public const SCALE = 2;

    /** Normalise a value to a plain decimal string, or throw. Accepts "1,234.5", 12, "12.345". */
    public static function dec(mixed $v): string
    {
        if ($v === null || $v === '') return '0';
        if (is_float($v)) $v = number_format($v, 8, '.', '');
        $s = str_replace([',', ' '], '', (string) $v);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) throw new InvalidArgumentException("Not a valid amount: {$v}");

        return $s;
    }

    /** Round half away from zero to $scale decimals (BCMath alone truncates). */
    public static function round(mixed $v, int $scale = self::SCALE): string
    {
        $v = self::dec($v);
        $half = '0.'.str_repeat('0', $scale).'5';

        return bccomp($v, '0', 12) >= 0 ? bcadd($v, $half, $scale) : bcsub($v, $half, $scale);
    }

    public static function add(mixed ...$vals): string
    {
        $sum = '0';
        foreach ($vals as $v) $sum = bcadd($sum, self::dec($v), 8);

        return self::round($sum);
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return self::round(bcsub(self::dec($a), self::dec($b), 8));
    }

    /** Multiply and round to 2 decimals, e.g. a foreign price by an exchange rate. */
    public static function mul(mixed $a, mixed $b): string
    {
        return self::round(bcmul(self::dec($a), self::dec($b), 10));
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::dec($a), self::dec($b), self::SCALE + 4);
    }

    public static function isZero(mixed $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function toPaisa(mixed $v): int
    {
        return (int) bcmul(self::round($v), '100', 0);
    }

    public static function fromPaisa(int|string $paisa): string
    {
        return bcdiv((string) $paisa, '100', 2);
    }

    /** "Rs. 12,345.50" */
    public static function format(mixed $v, bool $symbol = true): string
    {
        $n = number_format((float) self::round($v), 2, '.', ',');

        return $symbol ? 'Rs. '.$n : $n;
    }

    /**
     * Split $total across weighted parts. Returns shares (same keys) whose sum is exactly $total.
     * Remainder paisa go to the parts with the largest fractional remainder; ties go to the earlier part.
     *
     * @param  array<int|string,int|string>  $weights  positive weights (integers or decimals)
     * @return array<int|string,string>
     */
    public static function allocate(mixed $total, array $weights): array
    {
        if (! $weights) return [];
        $totalPaisa = self::toPaisa($total);
        // Weights become integers (6 decimal places) so the maths stays exact.
        $w = [];
        foreach ($weights as $k => $weight) {
            $weight = self::dec($weight);
            if (bccomp($weight, '0', 6) < 0) throw new InvalidArgumentException('Weights cannot be negative.');
            $w[$k] = bcmul($weight, '1000000', 0);
        }
        $sumW = '0';
        foreach ($w as $x) $sumW = bcadd($sumW, $x, 0);
        if (bccomp($sumW, '0', 0) === 0) throw new InvalidArgumentException('Weights add up to zero.');

        $shares = []; $rems = []; $given = 0;
        foreach ($w as $k => $weight) {
            $num = bcmul((string) $totalPaisa, $weight, 0);
            $q = (int) bcdiv($num, $sumW, 0);
            $shares[$k] = $q;
            $rems[$k] = bcmod($num, $sumW);
            $given += $q;
        }
        $left = $totalPaisa - $given;
        if ($left > 0) {
            $order = array_keys($w);
            usort($order, fn ($a, $b) => bccomp($rems[$b], $rems[$a], 0) ?: array_search($a, array_keys($w)) <=> array_search($b, array_keys($w)));
            foreach (array_slice($order, 0, $left) as $k) $shares[$k]++;
        }

        return array_map(fn ($p) => self::fromPaisa($p), $shares);
    }
}
