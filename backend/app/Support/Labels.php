<?php

namespace App\Support;

/** Etiquetas en español para valores enumerados. */
class Labels
{
    public const ENUMS = [
        'contract_type' => ['vivienda' => 'Vivienda', 'comercial' => 'Comercial', 'cochera' => 'Cochera', 'otro' => 'Otro'],
        'rent_currency' => ['ARS' => 'Pesos ($)', 'USD' => 'Dólares (US$)'],
        'deposit_currency' => ['ARS' => 'Pesos ($)', 'USD' => 'Dólares (US$)'],
        'adjustment_type' => [
            'none' => 'Sin ajuste', 'index' => 'Por índice', 'fixed_pct' => 'Porcentaje fijo',
            'fixed_amount_schedule' => 'Montos escalonados', 'other' => 'Otro',
        ],
        'adjustment_index' => ['ICL' => 'ICL', 'IPC' => 'IPC', 'CVS' => 'CVS', 'CER' => 'CER', 'UVA' => 'UVA', 'casa_propia' => 'Casa Propia', 'otro' => 'Otro'],
        'guarantee_type' => [
            'propietaria' => 'Garantía propietaria', 'seguro_caucion' => 'Seguro de caución', 'recibo_sueldo' => 'Recibo de sueldo',
            'fianza_personal' => 'Fianza personal', 'otra' => 'Otra', 'ninguna' => 'Ninguna',
        ],
    ];

    public const STATUSES = [
        'draft' => 'Borrador', 'extracting' => 'Extrayendo', 'to_validate' => 'A validar', 'active' => 'Activo',
        'ending_soon' => 'Por vencer', 'expired' => 'Vencido', 'terminated' => 'Rescindido', 'renewed' => 'Renovado',
    ];

    public const EVENT_TYPES = [
        'end_of_contract' => 'Vencimiento del contrato',
        'notice_deadline' => 'Fecha límite de preaviso',
        'adjustment_due' => 'Ajuste del alquiler',
        'insurance_expiry' => 'Vencimiento de la póliza',
        'deposit_return' => 'Devolución del depósito',
    ];

    public static function enum(string $field, string $value): string
    {
        return self::ENUMS[$field][$value] ?? $value;
    }

    public static function status(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }
}
