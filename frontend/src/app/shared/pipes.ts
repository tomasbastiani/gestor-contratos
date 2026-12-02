import { Pipe, PipeTransform } from '@angular/core';
import { formatDate, formatDateTime, formatMoney } from './format';

@Pipe({ name: 'money', standalone: true })
export class MoneyPipe implements PipeTransform {
  transform(v: string | number | null | undefined, currency?: string | null): string {
    return formatMoney(v, currency ?? 'ARS');
  }
}

@Pipe({ name: 'dateAr', standalone: true })
export class DateArPipe implements PipeTransform {
  transform(v: string | null | undefined): string {
    return formatDate(v);
  }
}

@Pipe({ name: 'dateTimeAr', standalone: true })
export class DateTimeArPipe implements PipeTransform {
  transform(v: string | null | undefined): string {
    return formatDateTime(v);
  }
}

@Pipe({ name: 'label', standalone: true })
export class LabelPipe implements PipeTransform {
  transform(v: string | null | undefined, dict: Record<string, string>): string {
    if (v === null || v === undefined || v === '') return '—';
    return dict[v] ?? v;
  }
}
