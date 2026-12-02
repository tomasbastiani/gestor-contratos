import { ADJUSTMENT_LABELS, CURRENCY_LABELS, GUARANTEE_LABELS, INDEX_LABELS, TYPE_LABELS, formatDate, formatMoney } from './format';
import { FieldDef } from '../core/contracts.service';

export const ENUM_LABELS: Record<string, Record<string, string>> = {
  contract_type: TYPE_LABELS,
  rent_currency: CURRENCY_LABELS,
  deposit_currency: CURRENCY_LABELS,
  adjustment_type: ADJUSTMENT_LABELS,
  adjustment_index: INDEX_LABELS,
  guarantee_type: GUARANTEE_LABELS,
};

export function enumLabel(field: string, value: string): string {
  return ENUM_LABELS[field]?.[value] ?? value;
}

/** Texto legible de un valor de campo. */
export function displayValue(field: string, def: FieldDef | undefined, value: unknown, currency?: string | null): string {
  if (value === null || value === undefined || value === '') return 'No informado';
  switch (def?.type) {
    case 'date':
      return formatDate(String(value));
    case 'money':
      return formatMoney(String(value), currency ?? 'ARS');
    case 'enum':
      return enumLabel(field, String(value));
    case 'pct':
      return `${String(value).replace(/\.?0+$/, '').replace('.', ',')} %`;
    default:
      return String(value);
  }
}
