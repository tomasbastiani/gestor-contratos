import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatRadioModule } from '@angular/material/radio';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Subject, debounceTime, switchMap, catchError, of } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ContractDetail } from '../../core/contracts.service';
import { toParams } from '../../core/resources.service';
import { apiErrorMessage } from '../../shared/errors';
import { fromIsoDate, toIsoDate } from '../../shared/format';
import { DateArPipe, MoneyPipe } from '../../shared/pipes';

interface Preview {
  current: string;
  currency: string;
  new_amount: string;
  pct_applied: string | null;
  method: string;
  reminder: string | null;
  adjustment_type: string | null;
  adjustment_index: string | null;
  adjustment_pct: string | null;
  next_event: { id: number; due_date: string; title: string } | null;
}

/** Registrar ajuste: el sistema calcula el monto y el usuario confirma. */
@Component({
  selector: 'app-adjustment-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatRadioModule, MatDatepickerModule, MatProgressBarModule, MoneyPipe, DateArPipe],
  template: `
    <h2 mat-dialog-title>Registrar ajuste</h2>
    <mat-dialog-content>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      @if (base(); as b) {
        <p class="muted">Monto vigente: <strong>{{ b.current | money: b.currency }}</strong>
          @if (b.next_event) { · Próximo ajuste: {{ b.next_event.due_date | dateAr }} }</p>
      }

      <mat-radio-group [(ngModel)]="method" (change)="recalc()" class="methods">
        <mat-radio-button value="fixed_pct">Porcentaje fijo</mat-radio-button>
        <mat-radio-button value="index">Por índice</mat-radio-button>
        <mat-radio-button value="amount">Monto a mano</mat-radio-button>
      </mat-radio-group>

      @if (method === 'fixed_pct') {
        <mat-form-field class="full"><mat-label>Porcentaje</mat-label>
          <input matInput [(ngModel)]="pct" (ngModelChange)="recalc()" inputmode="decimal" /><span matTextSuffix>%</span></mat-form-field>
      }
      @if (method === 'index') {
        <div class="warn-box small">Consultá el valor oficial del índice en la fuente correspondiente. El sistema no descarga índices.</div>
        <div class="grid-2">
          <mat-form-field><mat-label>Índice al inicio del período</mat-label><input matInput [(ngModel)]="indexFrom" (ngModelChange)="recalc()" inputmode="decimal" /></mat-form-field>
          <mat-form-field><mat-label>Índice al final del período</mat-label><input matInput [(ngModel)]="indexTo" (ngModelChange)="recalc()" inputmode="decimal" /></mat-form-field>
        </div>
        <mat-form-field class="full"><mat-label>…o porcentaje publicado</mat-label>
          <input matInput [(ngModel)]="pct" (ngModelChange)="recalc()" inputmode="decimal" [disabled]="!!indexFrom" /><span matTextSuffix>%</span></mat-form-field>
      }
      @if (method === 'amount') {
        <mat-form-field class="full"><mat-label>Nuevo monto</mat-label>
          <span matTextPrefix>{{ data.rent_currency === 'USD' ? 'US$' : '$' }}&nbsp;</span>
          <input matInput [(ngModel)]="amount" (ngModelChange)="recalc()" inputmode="decimal" /></mat-form-field>
      }

      <mat-form-field class="full">
        <mat-label>Vigente desde</mat-label>
        <input matInput [matDatepicker]="dp" [(ngModel)]="validFrom" placeholder="dd/mm/aaaa" />
        <mat-datepicker-toggle matIconSuffix [for]="dp" />
        <mat-datepicker #dp />
      </mat-form-field>
      <mat-form-field class="full"><mat-label>Notas (opcional)</mat-label><input matInput [(ngModel)]="notes" /></mat-form-field>

      @if (preview(); as p) {
        <div class="ok-box result">
          Nuevo monto propuesto: <strong>{{ p.new_amount | money: p.currency }}</strong>
          @if (p.pct_applied) { <span class="muted"> ({{ formatPct(p.pct_applied) }})</span> }
        </div>
      }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="!preview() || saving()">Confirmar ajuste</button>
    </mat-dialog-actions>
  `,
  styles: `.methods { display: flex; gap: 16px; flex-wrap: wrap; margin: 8px 0 16px; } mat-form-field { margin-bottom: 8px; } .result { font-size: 15px; }`,
})
export class AdjustmentDialogComponent implements OnInit {
  data = inject<ContractDetail>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<AdjustmentDialogComponent>);
  private http = inject(HttpClient);

  method = 'amount';
  pct = '';
  indexFrom = '';
  indexTo = '';
  amount = '';
  notes = '';
  validFrom: Date | null = new Date();
  base = signal<Preview | null>(null);
  preview = signal<Preview | null>(null);
  loading = signal(false);
  saving = signal(false);
  error = signal('');
  private recalc$ = new Subject<void>();

  constructor() {
    this.recalc$
      .pipe(
        debounceTime(300),
        switchMap(() => {
          this.loading.set(true);
          return this.http
            .get<{ data: Preview }>(`/api/v1/contracts/${this.data.id}/rent-adjustments/preview`, { params: toParams(this.params()) })
            .pipe(catchError((e) => {
              this.error.set(apiErrorMessage(e));
              return of(null);
            }));
        }),
        takeUntilDestroyed(),
      )
      .subscribe((r) => {
        this.loading.set(false);
        if (r) {
          this.error.set('');
          this.preview.set(r.data);
        } else {
          this.preview.set(null);
        }
      });
  }

  ngOnInit(): void {
    const t = this.data.fields['adjustment_type'];
    this.method = t === 'fixed_pct' ? 'fixed_pct' : t === 'index' ? 'index' : 'amount';
    if (this.method === 'fixed_pct') this.pct = String(this.data.fields['adjustment_pct'] ?? '').replace(/\.?0+$/, '');
    const nextAdj = this.data.events.find((e) => e.type === 'adjustment_due' && e.status === 'pending');
    if (nextAdj) this.validFrom = fromIsoDate(nextAdj.due_date);
    this.http.get<{ data: Preview }>(`/api/v1/contracts/${this.data.id}/rent-adjustments/preview`, { params: { method: 'amount', amount: String(this.data.rent_amount ?? '1') } })
      .subscribe({ next: (r) => this.base.set(r.data), error: () => undefined });
    if (this.method === 'fixed_pct') this.recalc();
  }

  private params(): Record<string, string> {
    const p: Record<string, string> = { method: this.method };
    if (this.method === 'fixed_pct') p['pct'] = this.pct;
    if (this.method === 'index') {
      if (this.indexFrom || this.indexTo) {
        p['index_from'] = this.indexFrom;
        p['index_to'] = this.indexTo;
      } else p['pct'] = this.pct;
    }
    if (this.method === 'amount') p['amount'] = this.amount;
    return p;
  }

  recalc(): void {
    this.preview.set(null);
    const p = this.params();
    const ready = this.method === 'fixed_pct' ? !!this.pct : this.method === 'amount' ? !!this.amount : (!!p['index_from'] && !!p['index_to']) || !!p['pct'];
    if (ready) this.recalc$.next();
  }

  formatPct(v: string): string {
    return `${v.replace(/\.?0+$/, '').replace('.', ',')} %`;
  }

  save(): void {
    this.saving.set(true);
    const nextAdj = this.data.events.find((e) => e.type === 'adjustment_due' && e.status === 'pending');
    const body = { ...this.params(), valid_from: toIsoDate(this.validFrom), notes: this.notes || null, contract_event_id: nextAdj?.id ?? null };
    this.http.post<{ data: ContractDetail }>(`/api/v1/contracts/${this.data.id}/rent-adjustments`, body).subscribe({
      next: (r) => this.ref.close(r.data),
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.saving.set(false);
      },
    });
  }
}
