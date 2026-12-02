<?php

namespace App\Support;

use Carbon\Carbon;

/** Fechas y números escritos en castellano. */
class SpanishText
{
    public const MONTHS = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    ];

    public const NUMBERS = [
        'un' => 1, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
        'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'quince' => 15, 'dieciocho' => 18,
        'veinte' => 20, 'veinticuatro' => 24, 'treinta' => 30, 'treinta y seis' => 36, 'cuarenta y ocho' => 48,
        'sesenta' => 60, 'noventa' => 90,
    ];

    /** "1 de marzo de 2026" (sin el día de la semana). */
    public static function longDate(Carbon $d): string
    {
        $months = array_flip(array_filter(self::MONTHS, fn ($k) => $k !== 'setiembre', ARRAY_FILTER_USE_KEY));

        return $d->day.' de '.$months[$d->month].' de '.$d->year;
    }

    /** Regex para "1 de marzo de 2026", "1º de marzo de 2026" y "01/03/2026". */
    public static function dateRegex(): string
    {
        $months = implode('|', array_keys(self::MONTHS));

        return '(?:(\d{1,2})\s*(?:º|°|o)?\s+de\s+('.$months.')\s+(?:de|del)\s+(\d{4})|(\d{1,2})\/(\d{1,2})\/(\d{4}))';
    }

    /** Convierte las capturas de dateRegex() en ISO. */
    public static function dateFromMatch(array $m, int $offset = 1): ?string
    {
        if (! empty($m[$offset]) && ! empty($m[$offset + 1])) {
            $day = (int) $m[$offset];
            $month = self::MONTHS[mb_strtolower($m[$offset + 1])] ?? null;
            $year = (int) $m[$offset + 2];
        } else {
            $day = (int) ($m[$offset + 3] ?? 0);
            $month = (int) ($m[$offset + 4] ?? 0);
            $year = (int) ($m[$offset + 5] ?? 0);
        }
        if (! $month || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** "veinticuatro (24)" → 24; "4" → 4; "cuatro" → 4. */
    public static function number(string $s): ?int
    {
        if (preg_match('/\((\d+)\)/', $s, $m) || preg_match('/^\s*(\d+)\s*$/', $s, $m)) {
            return (int) $m[1];
        }
        $k = mb_strtolower(trim($s));

        return self::NUMBERS[$k] ?? null;
    }

    /** Número en letras (para los contratos de ejemplo). Solo cubre lo necesario. */
    public static function words(int $n): string
    {
        $flip = [];
        foreach (self::NUMBERS as $w => $v) {
            $flip[$v] ??= $w === 'un' ? 'uno' : $w;
        }

        return $flip[$n] ?? (string) $n;
    }
}
