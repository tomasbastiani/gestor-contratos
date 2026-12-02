import { Injectable } from '@angular/core';
import { MatDateFormats, NativeDateAdapter } from '@angular/material/core';

/** Adaptador de fechas dd/mm/aaaa. */
@Injectable()
export class ArDateAdapter extends NativeDateAdapter {
  override parse(value: unknown): Date | null {
    if (typeof value === 'string') {
      const m = /^\s*(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})\s*$/.exec(value);
      if (m) {
        const d = new Date(+m[3], +m[2] - 1, +m[1]);
        return d.getMonth() === +m[2] - 1 ? d : this.invalid();
      }
      return value.trim() ? this.invalid() : null;
    }
    return super.parse(value);
  }

  override format(date: Date, displayFormat: object): string {
    if ((displayFormat as { custom?: string }).custom === 'dd/mm/yyyy') {
      const p = (n: number) => String(n).padStart(2, '0');
      return `${p(date.getDate())}/${p(date.getMonth() + 1)}/${date.getFullYear()}`;
    }
    return super.format(date, displayFormat);
  }

  override getFirstDayOfWeek(): number {
    return 1;
  }
}

export const AR_DATE_FORMATS: MatDateFormats = {
  parse: { dateInput: { custom: 'dd/mm/yyyy' } },
  display: {
    dateInput: { custom: 'dd/mm/yyyy' },
    monthYearLabel: { year: 'numeric', month: 'short' },
    dateA11yLabel: { year: 'numeric', month: 'long', day: 'numeric' },
    monthYearA11yLabel: { year: 'numeric', month: 'long' },
  },
};
