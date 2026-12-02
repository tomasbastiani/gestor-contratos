<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Formato de dinero es-AR: "$ 1.234,56" / "US$ 1.234,56" (sin float). */
class Money
{
    public static function format(mixed $amount, ?string $currency = 'ARS'): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }
        $d = BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HALF_UP);
        $negative = $d->isNegative();
        [$int, $dec] = explode('.', (string) $d->abs());
        $int = strrev(implode('.', str_split(strrev($int), 3)));
        $symbol = $currency === 'USD' ? 'US$' : '$';

        return ($negative ? '-' : '').$symbol.' '.$int.','.$dec;
    }
}
