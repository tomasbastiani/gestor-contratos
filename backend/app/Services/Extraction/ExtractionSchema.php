<?php

namespace App\Services\Extraction;

use App\Models\Contract;
use App\Models\Party;
use App\Support\FieldSchema;

/**
 * Esquema JSON de la extracción (para structured outputs) y validación
 * de la salida de cualquier driver.
 */
class ExtractionSchema
{
    private static function nullable(array $schema): array
    {
        return ['anyOf' => [$schema, ['type' => 'null']]];
    }

    private static function located(array $extra = []): array
    {
        return [
            'page' => self::nullable(['type' => 'integer']),
            'quote' => self::nullable(['type' => 'string']),
            'confidence' => ['type' => 'number'],
        ] + $extra;
    }

    /** JSON Schema compatible con structured outputs (additionalProperties false, sin mínimos/máximos). */
    public static function jsonSchema(): array
    {
        $properties = [];
        foreach (FieldSchema::fields() as $field => $def) {
            $valueSchema = match ($def['type']) {
                'int' => self::nullable(['type' => 'integer']),
                'enum' => self::nullable(['type' => 'string', 'enum' => $def['options']]),
                default => self::nullable(['type' => 'string']),
            };
            $props = ['value' => $valueSchema] + self::located();
            $properties[$field] = [
                'type' => 'object',
                'description' => $def['description'],
                'properties' => $props,
                'required' => array_keys($props),
                'additionalProperties' => false,
            ];
        }

        $partyProps = [
            'role' => ['type' => 'string', 'enum' => Contract::PARTY_ROLES],
            'full_name' => ['type' => 'string'],
            'kind' => ['type' => 'string', 'enum' => ['person', 'company']],
            'document_type' => self::nullable(['type' => 'string', 'enum' => Party::DOCUMENT_TYPES]),
            'document_number' => self::nullable(['type' => 'string']),
        ] + self::located();
        $properties['parties'] = [
            'type' => 'array',
            'description' => 'Locadores, locatarios, garantes, apoderados y administradores que figuran en el contrato.',
            'items' => ['type' => 'object', 'properties' => $partyProps, 'required' => array_keys($partyProps), 'additionalProperties' => false],
        ];

        $propertyProps = [
            'address_line' => ['type' => 'string'],
            'unit' => self::nullable(['type' => 'string']),
            'city' => self::nullable(['type' => 'string']),
            'province' => self::nullable(['type' => 'string']),
        ] + self::located();
        $properties['property'] = self::nullable([
            'type' => 'object',
            'description' => 'Inmueble locado.',
            'properties' => $propertyProps,
            'required' => array_keys($propertyProps),
            'additionalProperties' => false,
        ]);
        $properties['warnings'] = ['type' => 'array', 'items' => ['type' => 'string']];

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /**
     * Valida la salida cruda de un driver y la normaliza.
     *
     * @throws InvalidExtractionOutput
     */
    public static function parse(mixed $raw): ExtractionOutput
    {
        if (! is_array($raw) || ($raw !== [] && array_keys($raw) === range(0, count($raw) - 1))) {
            throw new InvalidExtractionOutput('La salida no es un objeto JSON.');
        }
        $out = new ExtractionOutput();
        foreach ($raw['warnings'] ?? [] as $w) {
            if (is_string($w) && trim($w) !== '') {
                $out->warnings[] = mb_substr($w, 0, 500);
            }
        }

        foreach (FieldSchema::fields() as $field => $def) {
            if (! array_key_exists($field, $raw) || $raw[$field] === null) {
                continue;
            }
            $item = $raw[$field];
            if (! is_array($item) || ! array_key_exists('value', $item)) {
                throw new InvalidExtractionOutput("El campo $field no tiene el formato esperado.");
            }
            $value = $item['value'];
            if ($value !== null) {
                try {
                    $value = FieldSchema::normalize($field, is_string($value) ? trim($value) : $value);
                } catch (\InvalidArgumentException $e) {
                    // Índices u opciones fuera del esquema: "otro" y el texto en *_text.
                    if ($field === 'adjustment_index') {
                        $value = 'otro';
                    } else {
                        $out->warnings[] = 'Valor no válido para "'.$def['label'].'": se descartó.';
                        $value = null;
                    }
                }
            }
            if ($value === null && empty($item['quote'])) {
                continue; // no figura: no se crea sugerencia
            }
            $out->fields[$field] = self::located_item($item, $value);
        }

        foreach ($raw['parties'] ?? [] as $p) {
            if (! is_array($p) || empty($p['full_name']) || empty($p['role'])) {
                throw new InvalidExtractionOutput('Una parte no tiene nombre o rol.');
            }
            if (! in_array($p['role'], Contract::PARTY_ROLES, true)) {
                $out->warnings[] = 'Rol de parte desconocido: '.$p['role'];

                continue;
            }
            $docType = $p['document_type'] ?? null;
            $out->parties[] = self::located_item($p, null) + [
                'role' => $p['role'],
                'full_name' => mb_substr(trim($p['full_name']), 0, 255),
                'kind' => in_array($p['kind'] ?? null, ['person', 'company'], true) ? $p['kind'] : 'person',
                'document_type' => in_array($docType, Party::DOCUMENT_TYPES, true) ? $docType : (empty($p['document_number']) ? null : 'otro'),
                'document_number' => ! empty($p['document_number']) ? mb_substr(trim((string) $p['document_number']), 0, 30) : null,
            ];
        }

        if (! empty($raw['property'])) {
            $p = $raw['property'];
            if (! is_array($p) || empty($p['address_line'])) {
                throw new InvalidExtractionOutput('El inmueble no tiene dirección.');
            }
            $out->property = self::located_item($p, null) + [
                'address_line' => mb_substr(trim($p['address_line']), 0, 255),
                'unit' => ! empty($p['unit']) ? mb_substr(trim($p['unit']), 0, 50) : null,
                'city' => ! empty($p['city']) ? mb_substr(trim($p['city']), 0, 120) : null,
                'province' => ! empty($p['province']) ? mb_substr(trim($p['province']), 0, 120) : null,
            ];
        }

        return $out;
    }

    private static function located_item(array $item, mixed $value): array
    {
        $conf = is_numeric($item['confidence'] ?? null) ? (float) $item['confidence'] : 0.5;

        return [
            'value' => $value,
            'page' => is_numeric($item['page'] ?? null) ? max(1, (int) $item['page']) : null,
            'quote' => ! empty($item['quote']) && is_string($item['quote']) ? mb_substr(trim($item['quote']), 0, 400) : null,
            'confidence' => max(0.0, min(1.0, $conf)),
        ];
    }
}
