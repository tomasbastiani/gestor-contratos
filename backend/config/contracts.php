<?php

/*
|--------------------------------------------------------------------------
| Configuración del gestor de contratos
|--------------------------------------------------------------------------
| Valores por defecto para empresas nuevas. Cada empresa puede cambiarlos
| desde Configuración (se guardan en la tabla companies).
*/

return [

    // Anticipaciones (en días) de los avisos por tipo de evento.
    'default_alert_settings' => [
        'end_of_contract' => [90, 60, 30],
        'notice_deadline' => [30, 7],
        'adjustment_due' => [15, 0],
        'insurance_expiry' => [30],
        'deposit_return' => [0],
    ],

    // Campos críticos por defecto (sección 6.3 de SPEC.md).
    // Los campos condicionales del ajuste se agregan según adjustment_type.
    'default_critical_fields' => [
        'parties.locador',
        'parties.locatario',
        'property.address_line',
        'start_date',
        'end_date',
        'rent_amount',
        'rent_currency',
        'adjustment_type',
        'notice_days',
    ],

    // Todos los campos críticos que se pueden elegir en la configuración.
    'available_critical_fields' => [
        'parties.locador',
        'parties.locatario',
        'parties.garante',
        'property.address_line',
        'contract_type',
        'signed_date',
        'start_date',
        'end_date',
        'duration_months',
        'rent_amount',
        'rent_currency',
        'payment_day',
        'adjustment_type',
        'deposit_amount',
        'guarantee_type',
        'insurance_end_date',
        'notice_days',
    ],

    // Umbral de confianza para "Validar todo lo verificado con alta confianza".
    'validate_all_threshold' => (float) env('VALIDATE_ALL_THRESHOLD', 0.85),

    // Confianza máxima cuando la cita no se encuentra en el documento.
    'unverified_quote_max_confidence' => 0.4,

    // Tolerancia (meses) entre duration_months y las fechas.
    'duration_tolerance_months' => 1,

    // Subida de archivos.
    'upload_max_kb' => (int) env('UPLOAD_MAX_KB', 20480),

    // Hora del job diario de avisos.
    'daily_alerts_time' => env('DAILY_ALERTS_TIME', '08:00'),

    // Versión del esquema de extracción.
    'schema_version' => '1.0',

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4200'),

    'legal_notice' => 'Esta herramienta organiza la información de tus contratos. No constituye asesoramiento legal.',

    // IA externa.
    'ai' => [
        'driver' => env('AI_DRIVER', 'anthropic'),
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('AI_MODEL'),
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
            'version' => env('ANTHROPIC_VERSION', '2026-10-21'),
            'max_tokens' => (int) env('AI_MAX_TOKENS', 16000),
            'effort' => env('AI_EFFORT', 'medium'),
            // Fallback del lado del servidor ante rechazos ("default" o vacío para desactivar).
            'fallbacks' => env('AI_FALLBACKS', 'default'),
            'timeout' => (int) env('AI_TIMEOUT', 300),
            // Límites de PDF como documento (verificar en la documentación oficial).
            'pdf_max_pages' => (int) env('AI_PDF_MAX_PAGES', 600),
            'pdf_max_mb' => (int) env('AI_PDF_MAX_MB', 24), // el límite de 32 MB es por request (base64 suma ~33 %)
        ],
        // Precios en USD por millón de tokens (para estimar costos).
        'price_input_per_mtok' => env('AI_PRICE_INPUT_PER_MTOK', '4'),
        'price_output_per_mtok' => env('AI_PRICE_OUTPUT_PER_MTOK', '20'),
    ],
];
