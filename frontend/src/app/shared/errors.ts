import { HttpErrorResponse } from '@angular/common/http';

/** Mensaje legible a partir de un error de la API (incluye 422 de Laravel). */
export function apiErrorMessage(err: unknown, fallback = 'Ocurrió un error. Intentá de nuevo.'): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'No hay conexión con el servidor.';
    const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
    if (body?.errors) {
      const first = Object.values(body.errors)[0];
      if (first?.length) return first[0];
    }
    if (body?.message) return body.message;
  }
  return fallback;
}

export function fieldErrors(err: unknown): Record<string, string> {
  const out: Record<string, string> = {};
  if (err instanceof HttpErrorResponse && err.status === 422 && err.error?.errors) {
    for (const [k, v] of Object.entries(err.error.errors as Record<string, string[]>)) out[k] = v[0];
  }
  return out;
}
