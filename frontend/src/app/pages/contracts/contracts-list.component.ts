import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { MatTableModule } from '@angular/material/table';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { Subject, debounceTime } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ContractRow, ContractsService } from '../../core/contracts.service';
import { UsersService } from '../../core/resources.service';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, LabelPipe, MoneyPipe } from '../../shared/pipes';
import { INDEX_LABELS, STATUS_LABELS, TYPE_LABELS, daysUntil } from '../../shared/format';

@Component({
  selector: 'app-contracts-list',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatTableModule, MatPaginatorModule, MatButtonModule, MatIconModule, MatFormFieldModule,
    MatInputModule, MatSelectModule, MatProgressBarModule, MatTooltipModule, LabelPipe, DateArPipe, MoneyPipe,
  ],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Contratos</h1>
        <a mat-stroked-button routerLink="/contratos/nuevo"><mat-icon>edit_note</mat-icon>Alta manual</a>
        <a mat-flat-button color="primary" routerLink="/carga"><mat-icon>upload_file</mat-icon>Subir PDFs</a>
      </div>

      <div class="filters">
        <mat-form-field class="q">
          <mat-label>Buscar (nombre, dirección, documento, cláusula)</mat-label>
          <input matInput [ngModel]="f.q" (ngModelChange)="f.q = $event; search$.next()" />
          <mat-icon matSuffix>search</mat-icon>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Estado</mat-label>
          <mat-select [(ngModel)]="f.status" (selectionChange)="reload()">
            <mat-option [value]="null">Todos</mat-option>
            @for (s of statusKeys; track s) { <mat-option [value]="s">{{ statusLabels[s] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Tipo</mat-label>
          <mat-select [(ngModel)]="f.contract_type" (selectionChange)="reload()">
            <mat-option [value]="null">Todos</mat-option>
            @for (t of typeKeys; track t) { <mat-option [value]="t">{{ typeLabels[t] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Moneda</mat-label>
          <mat-select [(ngModel)]="f.currency" (selectionChange)="reload()">
            <mat-option [value]="null">Todas</mat-option>
            <mat-option value="ARS">Pesos</mat-option>
            <mat-option value="USD">Dólares</mat-option>
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Índice</mat-label>
          <mat-select [(ngModel)]="f.adjustment_index" (selectionChange)="reload()">
            <mat-option [value]="null">Todos</mat-option>
            @for (i of indexKeys; track i) { <mat-option [value]="i">{{ indexLabels[i] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Responsable</mat-label>
          <mat-select [(ngModel)]="f.responsible_user_id" (selectionChange)="reload()">
            <mat-option [value]="null">Todos</mat-option>
            @for (u of users(); track u.id) { <mat-option [value]="u.id">{{ u.name }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Vence en</mat-label>
          <mat-select [(ngModel)]="f.ends" (selectionChange)="reload()">
            <mat-option [value]="null">Cualquier fecha</mat-option>
            <mat-option [value]="30">Próximos 30 días</mat-option>
            <mat-option [value]="60">Próximos 60 días</mat-option>
            <mat-option [value]="90">Próximos 90 días</mat-option>
          </mat-select>
        </mat-form-field>
      </div>

      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      <div class="table-wrap">
        <table mat-table [dataSource]="rows()">
          <ng-container matColumnDef="property">
            <th mat-header-cell *matHeaderCellDef>Inmueble</th>
            <td mat-cell *matCellDef="let c">
              <a [routerLink]="['/contratos', c.id]">{{ c.property?.label || c.label }}</a>
              @if (c.relation === 'addendum') { <span class="chip info">Adenda</span> }
              @if (c.relation === 'renewal') { <span class="chip info">Renovación</span> }
            </td>
          </ng-container>
          <ng-container matColumnDef="tenant">
            <th mat-header-cell *matHeaderCellDef>Locatario</th>
            <td mat-cell *matCellDef="let c">{{ c.tenant || '—' }}</td>
          </ng-container>
          <ng-container matColumnDef="type">
            <th mat-header-cell *matHeaderCellDef>Tipo</th>
            <td mat-cell *matCellDef="let c">{{ c.contract_type | label: typeLabels }}</td>
          </ng-container>
          <ng-container matColumnDef="status">
            <th mat-header-cell *matHeaderCellDef>Estado</th>
            <td mat-cell *matCellDef="let c"><span class="chip status-{{ c.status }}">{{ c.status | label: statusLabels }}</span></td>
          </ng-container>
          <ng-container matColumnDef="end">
            <th mat-header-cell *matHeaderCellDef>Vencimiento</th>
            <td mat-cell *matCellDef="let c">
              {{ c.end_date | dateAr }}
              @if (c.end_date && (c.status === 'active' || c.status === 'ending_soon')) {
                <span class="chip {{ daysClass(c.end_date) }}">{{ daysText(c.end_date) }}</span>
              }
            </td>
          </ng-container>
          <ng-container matColumnDef="rent">
            <th mat-header-cell *matHeaderCellDef>Monto vigente</th>
            <td mat-cell *matCellDef="let c" class="num">{{ c.rent_amount | money: c.rent_currency }}</td>
          </ng-container>
          <ng-container matColumnDef="adjustment">
            <th mat-header-cell *matHeaderCellDef>Próximo ajuste</th>
            <td mat-cell *matCellDef="let c">{{ c.next_adjustment_date | dateAr }} @if (c.adjustment_index) { <span class="muted small">{{ c.adjustment_index | label: indexLabels }}</span> }</td>
          </ng-container>
          <ng-container matColumnDef="responsible">
            <th mat-header-cell *matHeaderCellDef>Responsable</th>
            <td mat-cell *matCellDef="let c">{{ c.responsible?.name || '—' }}</td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols" class="clickable" (click)="open(row)"></tr>
        </table>
        @if (!loading() && rows().length === 0) {
          <div class="empty">No hay contratos con esos filtros. <a routerLink="/carga">Subí tus PDFs</a> o hacé un <a routerLink="/contratos/nuevo">alta manual</a>.</div>
        }
        <mat-paginator [length]="total()" [pageSize]="25" [pageIndex]="page() - 1" (page)="onPage($event)" [hidePageSize]="true" />
      </div>
    </div>
  `,
  styles: `
    .filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px; }
    .filters mat-form-field { width: 160px; }
    .filters .q { flex: 1; min-width: 240px; }
    .num { white-space: nowrap; }
    td .chip { margin-left: 4px; }
  `,
})
export class ContractsListComponent {
  private svc = inject(ContractsService);
  private usersSvc = inject(UsersService);
  private notify = inject(NotifyService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  cols = ['property', 'tenant', 'type', 'status', 'end', 'rent', 'adjustment', 'responsible'];
  statusLabels = STATUS_LABELS;
  typeLabels = TYPE_LABELS;
  indexLabels = INDEX_LABELS;
  statusKeys = Object.keys(STATUS_LABELS);
  typeKeys = ['vivienda', 'comercial', 'cochera', 'otro'];
  indexKeys = Object.keys(INDEX_LABELS);
  rows = signal<ContractRow[]>([]);
  users = signal<{ id: number; name: string }[]>([]);
  total = signal(0);
  page = signal(1);
  loading = signal(false);
  search$ = new Subject<void>();
  f: { q: string; status: string | null; contract_type: string | null; currency: string | null; adjustment_index: string | null; responsible_user_id: number | null; ends: number | null } = {
    q: '', status: null, contract_type: null, currency: null, adjustment_index: null, responsible_user_id: null, ends: null,
  };

  constructor() {
    const qp = this.route.snapshot.queryParamMap;
    this.f.status = qp.get('status');
    this.f.q = qp.get('q') ?? '';
    const ends = qp.get('ends');
    this.f.ends = ends ? +ends : null;
    this.search$.pipe(debounceTime(350), takeUntilDestroyed()).subscribe(() => this.reload());
    this.usersSvc.options().subscribe((u) => this.users.set(u));
    this.load();
  }

  reload(): void {
    this.page.set(1);
    this.load();
  }

  load(): void {
    this.loading.set(true);
    const today = new Date();
    let endsFrom: string | null = null;
    let endsTo: string | null = null;
    if (this.f.ends) {
      const to = new Date(today.getFullYear(), today.getMonth(), today.getDate() + this.f.ends);
      endsFrom = this.iso(today);
      endsTo = this.iso(to);
    }
    this.svc
      .list({
        q: this.f.q, status: this.f.status, contract_type: this.f.contract_type, currency: this.f.currency,
        adjustment_index: this.f.adjustment_index, responsible_user_id: this.f.responsible_user_id,
        ends_from: endsFrom, ends_to: endsTo, page: this.page(),
      })
      .subscribe({
        next: (r) => {
          this.rows.set(r.data);
          this.total.set(r.total);
          this.loading.set(false);
        },
        error: (e) => {
          this.notify.error(e);
          this.loading.set(false);
        },
      });
  }

  private iso(d: Date): string {
    const p = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
  }

  onPage(e: PageEvent): void {
    this.page.set(e.pageIndex + 1);
    this.load();
  }

  open(c: ContractRow): void {
    this.router.navigate(['/contratos', c.id]);
  }

  daysText(end: string): string {
    const d = daysUntil(end) ?? 0;
    if (d < 0) return `hace ${-d} días`;
    if (d === 0) return 'hoy';
    return `en ${d} días`;
  }

  daysClass(end: string): string {
    const d = daysUntil(end) ?? 999;
    if (d <= 30) return 'bad';
    if (d <= 90) return 'warn';
    return 'ok';
  }
}
