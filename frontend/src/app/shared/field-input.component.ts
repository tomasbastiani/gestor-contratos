import { Component, computed, input, model } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { FieldDef } from '../core/contracts.service';
import { ENUM_LABELS } from './field-labels';
import { fromIsoDate, toIsoDate } from './format';

/**
 * Entrada de un campo del contrato según su tipo. El valor se maneja como
 * string ISO (fechas) o string decimal (montos); nunca como float.
 */
@Component({
  selector: 'app-field-input',
  standalone: true,
  imports: [FormsModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatDatepickerModule],
  template: `
    @switch (def().type) {
      @case ('date') {
        <mat-form-field class="full">
          <mat-label>{{ label() || def().label }}</mat-label>
          <input matInput [matDatepicker]="dp" [ngModel]="dateValue()" (ngModelChange)="setDate($event)" placeholder="dd/mm/aaaa" />
          <mat-datepicker-toggle matIconSuffix [for]="dp" />
          <mat-datepicker #dp />
          @if (error()) { <mat-error>{{ error() }}</mat-error> }
        </mat-form-field>
      }
      @case ('enum') {
        <mat-form-field class="full">
          <mat-label>{{ label() || def().label }}</mat-label>
          <mat-select [ngModel]="value()" (ngModelChange)="value.set($event)">
            <mat-option [value]="null">No informado</mat-option>
            @for (o of def().options ?? []; track o) { <mat-option [value]="o">{{ optionLabel(o) }}</mat-option> }
          </mat-select>
        </mat-form-field>
      }
      @case ('text') {
        <mat-form-field class="full">
          <mat-label>{{ label() || def().label }}</mat-label>
          <textarea matInput rows="2" [ngModel]="value()" (ngModelChange)="value.set($event)"></textarea>
        </mat-form-field>
      }
      @case ('int') {
        <mat-form-field class="full">
          <mat-label>{{ label() || def().label }}</mat-label>
          <input matInput type="number" step="1" min="0" [ngModel]="value()" (ngModelChange)="value.set($event === '' ? null : $event)" />
        </mat-form-field>
      }
      @default {
        <mat-form-field class="full">
          <mat-label>{{ label() || def().label }}</mat-label>
          @if (def().type === 'money') { <span matTextPrefix>{{ currency() === 'USD' ? 'US$' : '$' }}&nbsp;</span> }
          <input matInput inputmode="decimal" [ngModel]="value()" (ngModelChange)="value.set($event)"
                 [placeholder]="def().type === 'pct' ? 'ej: 8' : 'ej: 650000.00 o 650.000,00'" />
          @if (def().type === 'pct') { <span matTextSuffix>%</span> }
        </mat-form-field>
      }
    }
  `,
})
export class FieldInputComponent {
  field = input.required<string>();
  def = input.required<FieldDef>();
  label = input<string>('');
  currency = input<string | null>('ARS');
  error = input<string>('');
  value = model<string | number | null>(null);

  dateValue = computed(() => fromIsoDate(this.value() as string | null));

  setDate(d: Date | null): void {
    this.value.set(d ? toIsoDate(d) : null);
  }

  optionLabel(o: string): string {
    return ENUM_LABELS[this.field()]?.[o] ?? o;
  }
}
