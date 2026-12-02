import { daysUntil, formatDate, formatMoney, toIsoDate } from './format';

describe('format', () => {
  it('formatea pesos y dólares en es-AR sin perder decimales', () => {
    expect(formatMoney('1234.56', 'ARS')).toBe('$ 1.234,56');
    expect(formatMoney('650000.00', 'ARS')).toBe('$ 650.000,00');
    expect(formatMoney('800', 'USD')).toBe('US$ 800,00');
    expect(formatMoney('12345678901.5', 'ARS')).toBe('$ 12.345.678.901,50');
    expect(formatMoney(null)).toBe('—');
  });

  it('formatea fechas dd/mm/aaaa', () => {
    expect(formatDate('2026-03-01')).toBe('01/03/2026');
    expect(formatDate(null)).toBe('—');
  });

  it('convierte Date a ISO sin zona horaria', () => {
    expect(toIsoDate(new Date(2028, 1, 29))).toBe('2028-02-29');
  });

  it('calcula días restantes', () => {
    expect(daysUntil('2026-03-11', new Date(2026, 2, 1))).toBe(10);
    expect(daysUntil('2026-02-27', new Date(2026, 2, 1))).toBe(-2);
  });
});
