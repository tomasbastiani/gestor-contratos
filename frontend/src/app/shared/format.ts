/** Formatos es-AR sin pasar el dinero por float. */

export function formatMoney(amount: string | number | null | undefined, currency: string | null | undefined = 'ARS'): string {
  if (amount === null || amount === undefined || amount === '') return '—';
  let s = String(amount).trim();
  let negative = false;
  if (s.startsWith('-')) {
    negative = true;
    s = s.slice(1);
  }
  const [intPartRaw, decRaw = ''] = s.split('.');
  const intPart = (intPartRaw || '0').replace(/^0+(?=\d)/, '');
  const dec = (decRaw + '00').slice(0, 2);
  const withThousands = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const symbol = currency === 'USD' ? 'US$' : '$';
  return `${negative ? '-' : ''}${symbol} ${withThousands},${dec}`;
}

/** '2026-03-01' → '01/03/2026'. */
export function formatDate(value: string | null | undefined): string {
  if (!value) return '—';
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
  if (!m) return value;
  return `${m[3]}/${m[2]}/${m[1]}`;
}

/** Fecha y hora local: '2026-03-01T10:20:00-03:00' → '01/03/2026 10:20'. */
export function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  const d = new Date(value);
  if (isNaN(d.getTime())) return value;
  const p = (n: number) => String(n).padStart(2, '0');
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
}

/** Date → 'YYYY-MM-DD' (sin zona horaria). */
export function toIsoDate(d: Date | string | null | undefined): string | null {
  if (!d) return null;
  if (typeof d === 'string') return d.slice(0, 10);
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

/** 'YYYY-MM-DD' → Date local. */
export function fromIsoDate(s: string | null | undefined): Date | null {
  if (!s) return null;
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s);
  return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
}

/** Días entre hoy y una fecha ISO (negativo si ya pasó). */
export function daysUntil(iso: string | null | undefined, today: Date = new Date()): number | null {
  const d = fromIsoDate(iso);
  if (!d) return null;
  const t = new Date(today.getFullYear(), today.getMonth(), today.getDate());
  return Math.round((d.getTime() - t.getTime()) / 86400000);
}

export const STATUS_LABELS: Record<string, string> = {
  draft: 'Borrador',
  extracting: 'Extrayendo',
  to_validate: 'A validar',
  active: 'Activo',
  ending_soon: 'Por vencer',
  expired: 'Vencido',
  terminated: 'Rescindido',
  renewed: 'Renovado',
};

export const TYPE_LABELS: Record<string, string> = {
  vivienda: 'Vivienda',
  comercial: 'Comercial',
  cochera: 'Cochera',
  oficina: 'Oficina',
  otro: 'Otro',
};

export const EVENT_LABELS: Record<string, string> = {
  end_of_contract: 'Vencimiento',
  notice_deadline: 'Preaviso',
  adjustment_due: 'Ajuste',
  insurance_expiry: 'Póliza',
  deposit_return: 'Devolución de depósito',
};

export const ADJUSTMENT_LABELS: Record<string, string> = {
  none: 'Sin ajuste',
  index: 'Por índice',
  fixed_pct: 'Porcentaje fijo',
  fixed_amount_schedule: 'Montos escalonados',
  other: 'Otro',
};

export const INDEX_LABELS: Record<string, string> = {
  ICL: 'ICL',
  IPC: 'IPC',
  CVS: 'CVS',
  CER: 'CER',
  UVA: 'UVA',
  casa_propia: 'Casa Propia',
  otro: 'Otro',
};

export const GUARANTEE_LABELS: Record<string, string> = {
  propietaria: 'Garantía propietaria',
  seguro_caucion: 'Seguro de caución',
  recibo_sueldo: 'Recibo de sueldo',
  fianza_personal: 'Fianza personal',
  otra: 'Otra',
  ninguna: 'Ninguna',
};

export const ROLE_LABELS: Record<string, string> = {
  locador: 'Locador',
  locatario: 'Locatario',
  garante: 'Garante',
  apoderado: 'Apoderado',
  administrador: 'Administrador',
};

export const CURRENCY_LABELS: Record<string, string> = { ARS: 'Pesos ($)', USD: 'Dólares (US$)' };
