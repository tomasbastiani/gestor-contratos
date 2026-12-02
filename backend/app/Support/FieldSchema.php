<?php

namespace App\Support;

use App\Models\Contract;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;

/**
 * Definición única de los campos de un contrato: tipo, grupo, etiqueta y
 * descripción (usada en la UI, en la validación y en el esquema de extracción).
 */
class FieldSchema
{
    public const GROUPS = [
        'parties' => 'Partes',
        'property' => 'Inmueble',
        'term' => 'Plazo',
        'rent' => 'Alquiler',
        'adjustment' => 'Ajuste',
        'deposit' => 'Depósito y garantía',
        'termination' => 'Rescisión y preaviso',
        'other' => 'Otros',
    ];

    /** @return array<string, array{type:string, group:string, label:string, description:string, options?:array}> */
    public static function fields(): array
    {
        return [
            'contract_type' => ['type' => 'enum', 'group' => 'other', 'label' => 'Tipo de contrato', 'options' => Contract::TYPES,
                'description' => 'Destino del inmueble: vivienda, comercial, cochera u otro.'],
            'signed_date' => ['type' => 'date', 'group' => 'term', 'label' => 'Fecha de firma', 'description' => 'Fecha en que se firmó el contrato.'],
            'start_date' => ['type' => 'date', 'group' => 'term', 'label' => 'Fecha de inicio', 'description' => 'Fecha de inicio de la locación.'],
            'end_date' => ['type' => 'date', 'group' => 'term', 'label' => 'Fecha de fin', 'description' => 'Fecha de finalización de la locación.'],
            'duration_months' => ['type' => 'int', 'group' => 'term', 'label' => 'Plazo (meses)', 'description' => 'Duración del contrato en meses.'],
            'rent_amount' => ['type' => 'money', 'group' => 'rent', 'label' => 'Monto del alquiler', 'description' => 'Monto mensual inicial del alquiler, como número decimal.'],
            'rent_currency' => ['type' => 'enum', 'group' => 'rent', 'label' => 'Moneda', 'options' => Contract::CURRENCIES, 'description' => 'ARS para pesos, USD para dólares.'],
            'payment_day' => ['type' => 'int', 'group' => 'rent', 'label' => 'Día de pago', 'description' => 'Día del mes (1 a 31) hasta el que se paga el alquiler.'],
            'payment_method_text' => ['type' => 'text', 'group' => 'rent', 'label' => 'Forma de pago', 'description' => 'Cómo y dónde se paga.'],
            'adjustment_type' => ['type' => 'enum', 'group' => 'adjustment', 'label' => 'Tipo de ajuste', 'options' => Contract::ADJUSTMENT_TYPES,
                'description' => 'none (sin ajuste), index (por índice), fixed_pct (porcentaje fijo), fixed_amount_schedule (montos escalonados), other.'],
            'adjustment_index' => ['type' => 'enum', 'group' => 'adjustment', 'label' => 'Índice', 'options' => Contract::ADJUSTMENT_INDEXES,
                'description' => 'ICL, IPC, CVS, CER, UVA, casa_propia u otro.'],
            'adjustment_frequency_months' => ['type' => 'int', 'group' => 'adjustment', 'label' => 'Frecuencia del ajuste (meses)', 'description' => 'Cada cuántos meses se ajusta el alquiler.'],
            'adjustment_pct' => ['type' => 'pct', 'group' => 'adjustment', 'label' => 'Porcentaje de ajuste', 'description' => 'Porcentaje fijo de cada ajuste (solo fixed_pct).'],
            'adjustment_text' => ['type' => 'text', 'group' => 'adjustment', 'label' => 'Cláusula de ajuste', 'description' => 'Resumen de la cláusula de ajuste.'],
            'first_adjustment_date' => ['type' => 'date', 'group' => 'adjustment', 'label' => 'Primer ajuste', 'description' => 'Fecha del primer ajuste si el contrato la indica.'],
            'deposit_amount' => ['type' => 'money', 'group' => 'deposit', 'label' => 'Depósito', 'description' => 'Monto del depósito en garantía.'],
            'deposit_currency' => ['type' => 'enum', 'group' => 'deposit', 'label' => 'Moneda del depósito', 'options' => Contract::CURRENCIES, 'description' => 'ARS o USD.'],
            'deposit_return_text' => ['type' => 'text', 'group' => 'deposit', 'label' => 'Devolución del depósito', 'description' => 'Condiciones de devolución del depósito.'],
            'guarantee_type' => ['type' => 'enum', 'group' => 'deposit', 'label' => 'Tipo de garantía', 'options' => Contract::GUARANTEE_TYPES,
                'description' => 'propietaria, seguro_caucion, recibo_sueldo, fianza_personal, otra o ninguna.'],
            'guarantee_text' => ['type' => 'text', 'group' => 'deposit', 'label' => 'Detalle de la garantía', 'description' => 'Descripción de la garantía.'],
            'insurance_policy_number' => ['type' => 'text', 'group' => 'deposit', 'label' => 'Número de póliza', 'description' => 'Número de póliza del seguro de caución.'],
            'insurance_end_date' => ['type' => 'date', 'group' => 'deposit', 'label' => 'Vencimiento de la póliza', 'description' => 'Fecha de vencimiento de la póliza de caución.'],
            'early_termination_text' => ['type' => 'text', 'group' => 'termination', 'label' => 'Rescisión anticipada', 'description' => 'Condiciones de rescisión anticipada.'],
            'notice_days' => ['type' => 'int', 'group' => 'termination', 'label' => 'Preaviso (días)', 'description' => 'Días de preaviso para notificar la no renovación o la rescisión.'],
            'early_termination_penalty_text' => ['type' => 'text', 'group' => 'termination', 'label' => 'Penalidad por rescisión', 'description' => 'Indemnización o penalidad por rescindir.'],
            'late_interest_text' => ['type' => 'text', 'group' => 'other', 'label' => 'Punitorios', 'description' => 'Intereses por mora.'],
            'expenses_text' => ['type' => 'text', 'group' => 'other', 'label' => 'Expensas, impuestos y servicios', 'description' => 'Quién paga expensas, impuestos y servicios.'],
            'jurisdiction' => ['type' => 'text', 'group' => 'other', 'label' => 'Jurisdicción', 'description' => 'Tribunales competentes.'],
            'renewal_text' => ['type' => 'text', 'group' => 'other', 'label' => 'Renovación', 'description' => 'Condiciones de renovación.'],
            'special_clauses_text' => ['type' => 'text', 'group' => 'other', 'label' => 'Cláusulas especiales', 'description' => 'Otras cláusulas relevantes (mascotas, subalquiler, etc.).'],
        ];
    }

    /** Campos críticos que, si se validan, deben tener valor (no admiten "no informado"). */
    public const REQUIRED_VALUE = ['contract_type', 'start_date', 'end_date', 'rent_amount', 'rent_currency', 'adjustment_type', 'adjustment_index', 'adjustment_frequency_months', 'adjustment_pct'];

    public static function has(string $field): bool
    {
        return array_key_exists($field, self::fields());
    }

    public static function type(string $field): ?string
    {
        return self::fields()[$field]['type'] ?? null;
    }

    public static function label(string $field): string
    {
        if (str_starts_with($field, 'parties')) {
            return 'Parte';
        }
        if ($field === 'property') {
            return 'Inmueble';
        }

        return self::fields()[$field]['label'] ?? $field;
    }

    /**
     * Normaliza un valor según su tipo. Lanza \InvalidArgumentException si no es válido.
     */
    public static function normalize(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $def = self::fields()[$field] ?? null;
        if (! $def) {
            throw new \InvalidArgumentException("Campo desconocido: $field");
        }

        switch ($def['type']) {
            case 'date':
                $s = trim((string) $value);
                if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $s, $m)) {
                    $s = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                }
                if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    throw new \InvalidArgumentException('Fecha inválida.');
                }

                return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            case 'money':
                return (string) self::decimal($value)->toScale(2, RoundingMode::HALF_UP);
            case 'pct':
                return (string) self::decimal($value)->toScale(4, RoundingMode::HALF_UP);
            case 'int':
                if (! is_numeric($value) || (int) $value != $value) {
                    throw new \InvalidArgumentException('Debe ser un número entero.');
                }
                $int = (int) $value;
                if ($field === 'payment_day' && ($int < 1 || $int > 31)) {
                    throw new \InvalidArgumentException('El día de pago debe estar entre 1 y 31.');
                }
                if ($int < 0) {
                    throw new \InvalidArgumentException('No puede ser negativo.');
                }

                return $int;
            case 'enum':
                $v = (string) $value;
                if (! in_array($v, $def['options'], true)) {
                    throw new \InvalidArgumentException('Valor no válido.');
                }

                return $v;
            default:
                return mb_substr(trim((string) $value), 0, 5000);
        }
    }

    /** Acepta "650000.00", "650.000,50", "650000" y BigDecimal. */
    public static function decimal(mixed $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        $s = trim((string) $value);
        $s = str_replace(['U$S', 'US$', 'US', '$', ' ', "\u{a0}"], '', $s);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s) || preg_match('/^\d+,\d+$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            throw new \InvalidArgumentException('Monto inválido.');
        }

        return BigDecimal::of($s);
    }

    /** Texto legible en es-AR. */
    public static function display(string $field, mixed $value, ?string $currency = null): ?string
    {
        if ($value === null || $value === '') {
            return 'No informado';
        }
        if (str_starts_with($field, 'parties')) {
            $role = ucfirst($value['role'] ?? 'parte');
            $doc = ! empty($value['document_number']) ? ' ('.($value['document_type'] ?? 'Doc.').' '.$value['document_number'].')' : '';

            return "$role: ".($value['full_name'] ?? '¿?').$doc;
        }
        if ($field === 'property') {
            return trim(($value['address_line'] ?? '').(! empty($value['unit']) ? ' – '.$value['unit'] : '').(! empty($value['city']) ? ', '.$value['city'] : ''));
        }
        $type = self::type($field);

        return match ($type) {
            'date' => Carbon::parse($value)->format('d/m/Y'),
            'money' => Money::format($value, $currency ?? 'ARS'),
            'pct' => rtrim(rtrim(str_replace('.', ',', (string) $value), '0'), ',').' %',
            'enum' => Labels::enum($field, (string) $value),
            'int' => (string) $value,
            default => (string) $value,
        };
    }
}
