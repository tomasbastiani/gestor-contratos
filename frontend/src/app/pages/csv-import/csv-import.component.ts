import { Component, OnInit, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, DateTimeArPipe, MoneyPipe } from '../../shared/pipes';

interface CsvImportView {
  id: number;
  original_name: string | null;
  status: 'preview' | 'applied' | 'rolled_back' | 'failed';
  rows_total: number;
  rows_ok: number;
  rows_error: number;
  errors: { row: number; errors: string[] }[];
  created_contracts: number;
  created_at: string;
  rows: { row: number; address: string; tenant: string; start_date: string | null; end_date: string | null; rent_amount: string | null; rent_currency: string | null; errors: string[] }[];
}

const STATUS: Record<string, string> = { preview: 'Vista previa', applied: 'Aplicada', rolled_back: 'Revertida', failed: 'Con error' };

/** Importación de contratos desde Excel/CSV con vista previa y rollback. */
@Component({
  selector: 'app-csv-import',
  standalone: true,
  imports: [RouterLink, MatButtonModule, MatIconModule, MatProgressBarModule, DateArPipe, DateTimeArPipe, MoneyPipe],
  template: `
    <div class="page narrow">
      <div class="page-header">
        <h1>Importar contratos desde Excel (CSV)</h1>
        <button mat-stroked-button (click)="downloadTemplate()"><mat-icon>download</mat-icon>Descargar plantilla</button>
      </div>
      <p class="muted">Guardá tu planilla como CSV (separado por punto y coma o coma) con las columnas de la plantilla. Fechas dd/mm/aaaa, montos como 650.000,00.
        Los contratos importados quedan con datos validados y sin PDF; podés adjuntarlo después desde el contrato.</p>

      <div class="card upload">
        <input #f type="file" accept=".csv,text/csv" hidden (change)="pick($event)" />
        <button mat-flat-button color="primary" (click)="f.click()" [disabled]="busy()"><mat-icon>upload_file</mat-icon>Elegir archivo CSV</button>
        @if (busy()) { <mat-progress-bar mode="indeterminate" /> }
      </div>

      @if (current(); as imp) {
        <div class="card result">
          <h3>{{ imp.original_name || 'Importación #' + imp.id }} · {{ statusLabels[imp.status] }}</h3>
          <p>{{ imp.rows_total }} filas · <span class="ok-text">{{ imp.rows_ok }} correctas</span> · <span class="bad-text">{{ imp.rows_error }} con errores</span></p>
          @if (imp.errors.length) {
            <div class="error-box">
              <strong>Filas con errores (no se importan):</strong>
              <ul>@for (e of imp.errors; track e.row) { <li>Fila {{ e.row }}: {{ e.errors.join(' ') }}</li> }</ul>
            </div>
          }
          @if (imp.rows.length) {
            <div class="table-wrap">
              <table class="simple">
                <thead><tr><th>Fila</th><th>Inmueble</th><th>Locatario</th><th>Vigencia</th><th>Monto</th><th></th></tr></thead>
                <tbody>
                  @for (r of imp.rows; track r.row) {
                    <tr [class.err]="r.errors.length">
                      <td>{{ r.row }}</td><td>{{ r.address }}</td><td>{{ r.tenant }}</td>
                      <td>{{ r.start_date | dateAr }} – {{ r.end_date | dateAr }}</td>
                      <td>{{ r.rent_amount | money: r.rent_currency }}</td>
                      <td>@if (r.errors.length) { <span class="chip bad">Error</span> } @else { <span class="chip ok">OK</span> }</td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>
          }
          <div class="row actions">
            @if (imp.status === 'preview') {
              <button mat-flat-button color="primary" (click)="apply(imp)" [disabled]="busy() || imp.rows_ok === 0">Importar {{ imp.rows_ok }} contratos</button>
            }
            @if (imp.status === 'applied') {
              <a mat-stroked-button routerLink="/contratos">Ver contratos</a>
              <button mat-button color="warn" (click)="rollback(imp)" [disabled]="busy()">Revertir importación</button>
            }
          </div>
        </div>
      }

      <h2>Importaciones anteriores</h2>
      <div class="table-wrap">
        <table class="simple">
          <thead><tr><th>Fecha</th><th>Archivo</th><th>Estado</th><th>Filas</th><th>Contratos</th><th></th></tr></thead>
          <tbody>
            @for (i of history(); track i.id) {
              <tr>
                <td>{{ i.created_at | dateTimeAr }}</td><td>{{ i.original_name }}</td><td>{{ statusLabels[i.status] }}</td>
                <td>{{ i.rows_ok }}/{{ i.rows_total }}</td><td>{{ i.created_contracts }}</td>
                <td>@if (i.status === 'applied') { <button mat-button color="warn" (click)="rollback(i)">Revertir</button> }</td>
              </tr>
            } @empty { <tr><td colspan="6" class="muted">Sin importaciones.</td></tr> }
          </tbody>
        </table>
      </div>
    </div>
  `,
  styles: `
    .narrow { max-width: 1100px; }
    .upload, .result { margin: 12px 0; }
    .actions { margin-top: 12px; gap: 8px; }
    h2 { font-size: 16px; font-weight: 500; margin-top: 24px; }
    table.simple { width: 100%; border-collapse: collapse; font-size: 13px; }
    table.simple th, table.simple td { text-align: left; padding: 6px 10px; border-bottom: 1px solid var(--border); }
    tr.err td { background: #fff8f7; }
    .ok-text { color: var(--ok); } .bad-text { color: var(--bad); }
  `,
})
export class CsvImportComponent implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(NotifyService);
  current = signal<CsvImportView | null>(null);
  history = signal<CsvImportView[]>([]);
  busy = signal(false);
  statusLabels = STATUS;

  ngOnInit(): void {
    this.loadHistory();
  }

  loadHistory(): void {
    this.http.get<{ data: CsvImportView[] }>('/api/v1/csv-imports').subscribe({ next: (r) => this.history.set(r.data), error: (e) => this.notify.error(e) });
  }

  downloadTemplate(): void {
    this.http.get('/api/v1/csv-imports/template', { responseType: 'blob' }).subscribe((b) => {
      const url = URL.createObjectURL(b);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'plantilla-contratos.csv';
      a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
  }

  pick(ev: Event): void {
    const input = ev.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file, file.name);
    this.busy.set(true);
    this.http.post<{ data: CsvImportView }>('/api/v1/csv-imports', fd).subscribe({
      next: (r) => {
        this.current.set(r.data);
        this.busy.set(false);
        this.loadHistory();
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }

  apply(imp: CsvImportView): void {
    this.busy.set(true);
    this.http.post<{ data: CsvImportView }>(`/api/v1/csv-imports/${imp.id}/apply`, {}).subscribe({
      next: (r) => {
        this.current.set({ ...r.data, rows: [] });
        this.notify.ok(`Se importaron ${r.data.created_contracts} contratos.`);
        this.busy.set(false);
        this.loadHistory();
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }

  rollback(imp: CsvImportView): void {
    if (!confirm(`¿Revertir la importación? Se eliminan los ${imp.created_contracts} contratos creados y sus eventos.`)) return;
    this.busy.set(true);
    this.http.post<{ data: CsvImportView }>(`/api/v1/csv-imports/${imp.id}/rollback`, {}).subscribe({
      next: (r) => {
        if (this.current()?.id === imp.id) this.current.set({ ...r.data, rows: [] });
        this.notify.ok('Importación revertida.');
        this.busy.set(false);
        this.loadHistory();
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }
}
