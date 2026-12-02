import { findQuote, normalizeText } from './text-match';

describe('text-match', () => {
  it('normaliza tildes, mayúsculas y espacios', () => {
    expect(normalizeText('  Índice   para\nContratos ')).toBe('indice para contratos');
  });

  it('encuentra la cita y devuelve el rango original', () => {
    const text = 'El alquiler se actualizará  cada cuatro (4) meses conforme el IPC.';
    const r = findQuote(text, 'se actualizara cada cuatro (4) meses');
    expect(r).not.toBeNull();
    expect(text.slice(r![0], r![1])).toBe('se actualizará  cada cuatro (4) meses');
  });

  it('devuelve null si la cita no está', () => {
    expect(findQuote('texto cualquiera', 'otra cosa')).toBeNull();
  });
});
