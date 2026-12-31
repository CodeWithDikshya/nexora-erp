<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Decimal arithmetic. Floats never touch money or stock quantities. */
final class Money
{
    public static function of(BigDecimal|int|string|null $value): BigDecimal
    {
        return BigDecimal::of($value ?? 0);
    }

    public static function round(BigDecimal|int|string $value, int $scale = 2): string
    {
        return (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    /** $value × $percent ÷ 100, rounded to money. */
    public static function percent(BigDecimal|int|string $value, BigDecimal|int|string $percent): string
    {
        return self::round(self::of($value)->multipliedBy(self::of($percent))->dividedBy(100, 10, RoundingMode::HalfUp));
    }

    /** $value × $part ÷ $whole, rounded to money. */
    public static function share(BigDecimal|int|string $value, BigDecimal|int|string $part, BigDecimal|int|string $whole): string
    {
        return self::round(self::of($value)->multipliedBy(self::of($part))->dividedBy(self::of($whole), 10, RoundingMode::HalfUp));
    }

    /** @param iterable<BigDecimal|int|string|null> $values */
    public static function sum(iterable $values): string
    {
        $total = BigDecimal::zero();
        foreach ($values as $value) {
            $total = $total->plus(self::of($value));
        }

        return self::round($total);
    }

    /** "1234567.5" becomes "12,34,567.50", the same digit grouping the web app uses. */
    public static function display(BigDecimal|int|string|null $value): string
    {
        [$whole, $fraction] = explode('.', self::round(self::of($value)->abs()));
        $grouped = strlen($whole) > 3
            ? preg_replace('/\\B(?=(\\d{2})+$)/', ',', substr($whole, 0, -3)).','.substr($whole, -3)
            : $whole;

        return (self::of($value)->isNegative() ? '-' : '')."{$grouped}.{$fraction}";
    }
}
