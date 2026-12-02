import { MatPaginatorIntl } from '@angular/material/paginator';

export function paginatorIntlEs(): MatPaginatorIntl {
  const intl = new MatPaginatorIntl();
  intl.itemsPerPageLabel = 'Por página';
  intl.nextPageLabel = 'Siguiente';
  intl.previousPageLabel = 'Anterior';
  intl.firstPageLabel = 'Primera';
  intl.lastPageLabel = 'Última';
  intl.getRangeLabel = (page, size, length) => {
    if (length === 0) return '0 de 0';
    const start = page * size + 1;
    const end = Math.min(start + size - 1, length);
    return `${start}–${end} de ${length}`;
  };
  return intl;
}
