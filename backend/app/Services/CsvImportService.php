<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\CsvImport;
use App\Models\Party;
use App\Models\Property;
use App\Models\User;
use App\Support\FieldSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Importación de contratos desde CSV (Excel): vista previa con errores por fila,
 * aplicación (contratos con datos validados, source=user, sin PDF) y rollback.
 */
class CsvImportService
{
    /** Columnas de la plantilla => campo interno. */
    public const COLUMNS = [
        'tipo_contrato' => 'contract_type',
        'direccion' => 'property.address_line',
        'unidad' => 'property.unit',
        'ciudad' => 'property.city',
        'provincia' => 'property.province',
        'locador_nombre' => 'locador.full_name',
        'locador_tipo_doc' => 'locador.document_type',
        'locador_doc' => 'locador.document_number',
        'locatario_nombre' => 'locatario.full_name',
        'locatario_tipo_doc' => 'locatario.document_type',
        'locatario_doc' => 'locatario.document_number',
        'garante_nombre' => 'garante.full_name',
        'garante_tipo_doc' => 'garante.document_type',
        'garante_doc' => 'garante.document_number',
        'fecha_firma' => 'signed_date',
        'fecha_inicio' => 'start_date',
        'fecha_fin' => 'end_date',
        'plazo_meses' => 'duration_months',
        'monto' => 'rent_amount',
        'moneda' => 'rent_currency',
        'dia_pago' => 'payment_day',
        'tipo_ajuste' => 'adjustment_type',
        'indice' => 'adjustment_index',
        'frecuencia_ajuste_meses' => 'adjustment_frequency_months',
        'porcentaje_ajuste' => 'adjustment_pct',
        'deposito' => 'deposit_amount',
        'preaviso_dias' => 'notice_days',
        'tipo_garantia' => 'guarantee_type',
        'poliza_numero' => 'insurance_policy_number',
        'poliza_vencimiento' => 'insurance_end_date',
        'responsable_email' => 'responsible_email',
        'activar' => 'activate',
    ];

    public const REQUIRED = ['direccion', 'locatario_nombre', 'fecha_inicio', 'fecha_fin', 'monto', 'moneda'];

    /** Alias en castellano para valores enumerados. */
    private const ALIASES = [
        'rent_currency' => ['pesos' => 'ARS', 'ars' => 'ARS', '$' => 'ARS', 'dolares' => 'USD', 'dólares' => 'USD', 'usd' => 'USD', 'us$' => 'USD'],
        'adjustment_type' => ['sin ajuste' => 'none', 'ninguno' => 'none', 'indice' => 'index', 'índice' => 'index', 'porcentaje' => 'fixed_pct', 'porcentaje fijo' => 'fixed_pct', 'otro' => 'other'],
        'adjustment_index' => ['casa propia' => 'casa_propia'],
        'guarantee_type' => ['seguro de caucion' => 'seguro_caucion', 'seguro de caución' => 'seguro_caucion', 'caucion' => 'seguro_caucion', 'recibo de sueldo' => 'recibo_sueldo', 'fianza' => 'fianza_personal'],
    ];

    public function __construct(private ContractWriter $writer, private ContractActivator $activator)
    {
    }

    public function template(): string
    {
        $example = [
            'vivienda', 'Calle Ejemplo 123', '2° A', 'Villa Ficción', 'Provincia Ejemplo',
            'Ana Ficticia', 'DNI', '20.123.456', 'Bruno Inventado', 'DNI', '30.111.222', '', '', '',
            '20/02/2026', '01/03/2026', '28/02/2028', '24', '650000,00', 'ARS', '10',
            'index', 'ICL', '6', '', '650000,00', '30', 'propietaria', '', '', '', 'si',
        ];

        return "\u{FEFF}".implode(';', array_keys(self::COLUMNS))."\r\n".implode(';', $example)."\r\n";
    }

    /** Guarda el archivo y arma la vista previa con errores por fila. */
    public function preview(User $user, UploadedFile $file): CsvImport
    {
        $path = 'csv_imports/'.$user->company_id.'/'.Str::uuid().'.csv';
        DocumentStore::disk()->put($path, (string) file_get_contents($file->getRealPath()));

        return $this->previewFromPath($user, $path, $file->getClientOriginalName());
    }

    public function previewFromPath(User $user, string $path, ?string $name = null): CsvImport
    {
        $rows = $this->parse(DocumentStore::disk()->get($path));
        $errors = [];
        $ok = 0;
        foreach ($rows as $i => $row) {
            $rowErrors = $this->validateRow($row, $user->company_id)['errors'];
            if ($rowErrors) {
                $errors[] = ['row' => $i + 2, 'errors' => $rowErrors];
            } else {
                $ok++;
            }
        }

        return CsvImport::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'file_path' => $path,
            'original_name' => $name,
            'status' => 'preview',
            'rows_total' => count($rows),
            'rows_ok' => $ok,
            'rows_error' => count($errors),
            'errors' => $errors,
        ]);
    }

    /** Filas normalizadas para mostrar en la vista previa. */
    public function previewRows(CsvImport $import, int $limit = 100): array
    {
        $rows = $this->parse(DocumentStore::disk()->get($import->file_path));
        $out = [];
        foreach (array_slice($rows, 0, $limit) as $i => $row) {
            $v = $this->validateRow($row, $import->company_id);
            $out[] = [
                'row' => $i + 2,
                'address' => trim(($row['direccion'] ?? '').' '.($row['unidad'] ?? '')),
                'tenant' => $row['locatario_nombre'] ?? '',
                'start_date' => $v['fields']['start_date'] ?? null,
                'end_date' => $v['fields']['end_date'] ?? null,
                'rent_amount' => $v['fields']['rent_amount'] ?? null,
                'rent_currency' => $v['fields']['rent_currency'] ?? null,
                'errors' => $v['errors'],
            ];
        }

        return $out;
    }

    public function apply(CsvImport $import, User $user): CsvImport
    {
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['status' => 'Esta importación ya fue aplicada o revertida.']);
        }
        $rows = $this->parse(DocumentStore::disk()->get($import->file_path));
        $created = ['contracts' => [], 'properties' => [], 'parties' => []];
        $propsBefore = Property::withoutGlobalScopes()->where('company_id', $import->company_id)->pluck('id')->all();
        $partiesBefore = Party::withoutGlobalScopes()->where('company_id', $import->company_id)->pluck('id')->all();

        DB::transaction(function () use ($rows, $import, $user, &$created) {
            foreach ($rows as $row) {
                $v = $this->validateRow($row, $import->company_id);
                if ($v['errors']) {
                    continue;
                }
                $contract = Contract::create([
                    'company_id' => $import->company_id,
                    'status' => 'draft',
                    'relation' => 'original',
                    'responsible_user_id' => $v['responsible_id'] ?? $user->id,
                    'csv_import_id' => $import->id,
                    'extractor_driver' => 'csv',
                ]);
                $contract->statusHistory()->create(['user_id' => $user->id, 'to_status' => 'draft', 'comment' => 'Importado desde CSV']);
                $this->writer->applyUserValues($contract, $v['fields'], $v['parties'], $v['property'], $user->id);
                $contract->setStatus('to_validate', $user->id);
                $contract = $contract->fresh();
                if ($v['activate'] && ! $this->activator->missing($contract)) {
                    $this->activator->activate($contract, $user->id);
                }
                $created['contracts'][] = $contract->id;
            }
        });

        $created['properties'] = array_values(array_diff(Property::withoutGlobalScopes()->where('company_id', $import->company_id)->pluck('id')->all(), $propsBefore));
        $created['parties'] = array_values(array_diff(Party::withoutGlobalScopes()->where('company_id', $import->company_id)->pluck('id')->all(), $partiesBefore));
        $import->update(['status' => 'applied', 'created_ids' => $created]);

        return $import->fresh();
    }

    public function rollback(CsvImport $import): CsvImport
    {
        if ($import->status !== 'applied') {
            throw ValidationException::withMessages(['status' => 'Solo se pueden revertir importaciones aplicadas.']);
        }
        DB::transaction(function () use ($import) {
            $ids = $import->created_ids ?? [];
            Contract::withoutGlobalScopes()->whereIn('id', $ids['contracts'] ?? [])->where('company_id', $import->company_id)->delete();
            // Solo se borran inmuebles y personas creados por esta importación que ya no se usan.
            Property::withoutGlobalScopes()->whereIn('id', $ids['properties'] ?? [])->where('company_id', $import->company_id)
                ->whereDoesntHave('contracts', fn ($q) => $q->withoutGlobalScopes())->delete();
            Party::withoutGlobalScopes()->whereIn('id', $ids['parties'] ?? [])->where('company_id', $import->company_id)
                ->whereDoesntHave('contracts', fn ($q) => $q->withoutGlobalScopes())->delete();
            $import->update(['status' => 'rolled_back']);
        });

        return $import->fresh();
    }

    /**
     * @return array<int, array<string, string>> filas como columna => valor
     */
    public function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];
        if (! $lines) {
            return [];
        }
        $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map(fn ($h) => Str::of($h)->lower()->trim()->replace(' ', '_')->ascii()->toString(), str_getcsv($lines[0], $delimiter));
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim(str_replace($delimiter, '', $line)) === '') {
                continue;
            }
            $values = str_getcsv($line, $delimiter);
            $row = [];
            foreach ($header as $i => $h) {
                $row[$h] = isset($values[$i]) ? trim($values[$i]) : '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array{errors: string[], fields: array, parties: array, property: ?array, responsible_id: ?int, activate: bool}
     */
    public function validateRow(array $row, int $companyId): array
    {
        $errors = [];
        foreach (self::REQUIRED as $col) {
            if (($row[$col] ?? '') === '') {
                $errors[] = "Falta \"$col\".";
            }
        }
        $fields = [];
        foreach (self::COLUMNS as $col => $target) {
            if (! FieldSchema::has($target)) {
                continue;
            }
            $raw = $row[$col] ?? '';
            if ($raw === '') {
                continue;
            }
            $value = self::ALIASES[$target][mb_strtolower($raw)] ?? $raw;
            if (in_array($target, ['rent_currency', 'adjustment_index'], true)) {
                $value = $target === 'adjustment_index' && $value !== 'casa_propia' && $value !== 'otro' ? mb_strtoupper($value) : $value;
            }
            try {
                $fields[$target] = FieldSchema::normalize($target, $value);
            } catch (\InvalidArgumentException $e) {
                $errors[] = "\"$col\": ".$e->getMessage()." (valor: $raw)";
            }
        }
        // Preaviso vacío = "no informado" (dato validado).
        if (! array_key_exists('notice_days', $fields)) {
            $fields['notice_days'] = null;
        }
        if (! empty($fields['deposit_amount']) && empty($fields['deposit_currency'])) {
            $fields['deposit_currency'] = $fields['rent_currency'] ?? 'ARS';
        }
        if (! isset($fields['adjustment_type'])) {
            $fields['adjustment_type'] = 'none';
        }
        if (! isset($fields['contract_type'])) {
            $fields['contract_type'] = 'vivienda';
        }
        // Inconsistencias que impiden importar la fila.
        $blocking = array_filter(
            app(ConsistencyChecker::class)->checkValues($fields, []),
            fn ($w) => str_contains($w, 'anterior a la fecha de inicio') || str_contains($w, 'es 0')
        );
        $errors = array_merge($errors, $blocking);

        $parties = [];
        foreach (['locador', 'locatario', 'garante'] as $role) {
            $name = $row[$role.'_nombre'] ?? '';
            if ($name === '') {
                continue;
            }
            $doc = $row[$role.'_doc'] ?? '';
            $type = mb_strtoupper($row[$role.'_tipo_doc'] ?? '') ?: ($doc !== '' ? 'DNI' : null);
            if ($type && ! in_array($type, Party::DOCUMENT_TYPES, true)) {
                $errors[] = "\"{$role}_tipo_doc\" no es válido (DNI, CUIT, CUIL, PASAPORTE u otro).";
                $type = 'otro';
            }
            $parties[] = ['role' => $role, 'full_name' => $name, 'document_type' => $doc !== '' ? $type : null, 'document_number' => $doc !== '' ? $doc : null];
        }

        $property = ($row['direccion'] ?? '') !== '' ? [
            'address_line' => $row['direccion'],
            'unit' => ($row['unidad'] ?? '') ?: null,
            'city' => ($row['ciudad'] ?? '') ?: null,
            'province' => ($row['provincia'] ?? '') ?: null,
        ] : null;

        $responsibleId = null;
        if (($row['responsable_email'] ?? '') !== '') {
            $responsibleId = User::where('company_id', $companyId)->where('email', mb_strtolower($row['responsable_email']))->value('id');
            if (! $responsibleId) {
                $errors[] = 'El responsable "'.$row['responsable_email'].'" no es un usuario de la empresa.';
            }
        }
        $activate = ! in_array(mb_strtolower($row['activar'] ?? 'si'), ['no', 'n', '0', 'false'], true);

        return [
            'errors' => array_values($errors),
            'fields' => $fields,
            'parties' => $parties,
            'property' => $property,
            'responsible_id' => $responsibleId,
            'activate' => $activate,
        ];
    }
}
