<?php

namespace App\Casts;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * Decimal como string con escala fija, calculado con brick/math (nunca float).
 * Uso: DecimalString::class.':2'
 */
class DecimalString implements CastsAttributes
{
    public function __construct(private int $scale = 2)
    {
    }

    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) BigDecimal::of(self::normalize($value))->toScale($this->scale, RoundingMode::HALF_UP);
    }

    public function set($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) BigDecimal::of(self::normalize($value))->toScale($this->scale, RoundingMode::HALF_UP);
    }

    private static function normalize(mixed $value): string
    {
        if ($value instanceof BigDecimal) {
            return (string) $value;
        }
        if (is_float($value)) {
            // Solo ocurre con drivers que devuelven float (SQLite en tests).
            return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }

        return trim((string) $value);
    }
}
