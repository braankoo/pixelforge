<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Money
{
    public const SCALE = 9;

    public const NANOS_PER_USD = 1_000_000_000;

    public static function toNanos(BigDecimal|string|int $usd): int
    {
        return BigDecimal::of($usd)
            ->toScale(self::SCALE, RoundingMode::Unnecessary)
            ->getUnscaledValue()
            ->toInt();
    }

    public static function toDecimal(int $nanos): BigDecimal
    {
        return BigDecimal::ofUnscaledValue($nanos, self::SCALE);
    }

    public static function toDecimalString(int $nanos): string
    {
        return (string) self::toDecimal($nanos);
    }

    public static function format(int $nanos, int $minDecimals = 2): string
    {
        $sign = $nanos < 0 ? '-' : '';
        [$whole, $fraction] = explode('.', (string) self::toDecimal(abs($nanos)));

        $fraction = rtrim($fraction, '0');
        $fraction = str_pad($fraction, $minDecimals, '0');

        return $sign.'$'.number_format((int) $whole).'.'.$fraction;
    }
}
