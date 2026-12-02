/**
 * Normalización para buscar citas: minúsculas, sin tildes, espacios colapsados.
 * Devuelve el texto normalizado y, para cada carácter, su índice en el original.
 */
export function normalizeWithMap(text: string): { norm: string; map: number[] } {
  let norm = '';
  const map: number[] = [];
  let lastSpace = true;
  for (let i = 0; i < text.length; i++) {
    const base = text[i].normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    for (const ch of base) {
      if (/\s/.test(ch)) {
        if (lastSpace) continue;
        norm += ' ';
        map.push(i);
        lastSpace = true;
      } else {
        norm += ch;
        map.push(i);
        lastSpace = false;
      }
    }
  }
  if (norm.endsWith(' ')) {
    norm = norm.slice(0, -1);
    map.pop();
  }
  return { norm, map };
}

export function normalizeText(text: string): string {
  return normalizeWithMap(text).norm;
}

/** Rango [inicio, fin) en el texto original donde aparece la cita normalizada, o null. */
export function findQuote(text: string, quote: string): [number, number] | null {
  const q = normalizeText(quote);
  if (!q) return null;
  const { norm, map } = normalizeWithMap(text);
  const idx = norm.indexOf(q);
  if (idx < 0) return null;
  return [map[idx], map[idx + q.length - 1] + 1];
}
