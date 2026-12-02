import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { MatTableModule } from '@angular/material/table';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Subject, debounceTime } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Property } from '../../core/models';
import { PropertiesService } from '../../core/resources.service';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, LabelPipe, MoneyPipe } from '../../shared/pipes';
import { STATUS_LABELS, TYPE_LABELS } from '../../shared/format';
import { PropertyDialogComponent } from './property-dialog.component';

@Component({
  selector: 'app-properties',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatTableModule, MatPaginatorModule, MatButtonModule, MatIconModule, MatFormFieldModule,
    MatInputModule, MatDialogModule, MatProgressBarModule, LabelPipe, DateArPipe, MoneyPipe,
  ],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Inmuebles</h1>
        <mat-form-field class="search">
          <mat-label>Buscar por dirección o ciudad</mat-label>
          <input matInput [ngModel]="q()" (ngModelChange)="search$.next($event)" />
          <mat-icon matSuffix>search</mat-icon>
        </mat-form-field>
        <button mat-flat-button color="primary" (click)="edit(null)"><mat-icon>add</mat-icon>Nuevo inmueble</button>
      </div>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      <div class="table-wrap">
        <table mat-table [dataSource]="rows()">
          <ng-container matColumnDef="address">
            <th mat-header-cell *matHeaderCellDef>Dirección</th>
            <td mat-cell *matCellDef="let p">{{ p.address_line }}@if (p.unit) { – {{ p.unit }} }</td>
          </ng-container>
          <ng-container matColumnDef="type">
            <th mat-header-cell *matHeaderCellDef>Tipo</th>
            <td mat-cell *matCellDef="let p">{{ p.type | label: typeLabels }}</td>
          </ng-container>
          <ng-container matColumnDef="city">
            <th mat-header-cell *matHeaderCellDef>Ciudad</th>
            <td mat-cell *matCellDef="let p">{{ p.city || '—' }}</td>
          </ng-container>
          <ng-container matColumnDef="contracts">
            <th mat-header-cell *matHeaderCellDef>Contratos</th>
            <td mat-cell *matCellDef="let p">{{ p.contracts_count }}</td>
          </ng-container>
          <ng-container matColumnDef="actions">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let p" class="actions">
              <button mat-icon-button (click)="toggle(p); $event.stopPropagation()" aria-label="Ver contratos"><mat-icon>{{ expanded()?.id === p.id ? 'expand_less' : 'expand_more' }}</mat-icon></button>
              <button mat-icon-button (click)="edit(p); $event.stopPropagation()" aria-label="Editar"><mat-icon>edit</mat-icon></button>
              <button mat-icon-button (click)="remove(p); $event.stopPropagation()" aria-label="Eliminar"><mat-icon>delete</mat-icon></button>
            </td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols" class="clickable" (click)="toggle(row)"></tr>
        </table>
        @if (!loading() && rows().length === 0) { <div class="empty">No hay inmuebles cargados.</div> }
        <mat-paginator [length]="total()" [pageSize]="25" [pageIndex]="page() - 1" (page)="onPage($event)" [hidePageSize]="true" />
      </div>

      @if (expanded(); as p) {
        <div class="card detail">
          <h3>Contratos de {{ p.address_line }}@if (p.unit) { – {{ p.unit }} }</h3>
          @if (p.contracts?.length) {
            <ul>
              @for (c of p.contracts; track c.id) {
                <li><a [routerLink]="['/contratos', c.id]">{{ c.tenant || 'Contrato #' + c.id }}</a>
                  · {{ c.status | label: statusLabels }} · {{ c.start_date | dateAr }} al {{ c.end_date | dateAr }}
                  · {{ c.rent_amount | money: c.rent_currency }}</li>
              }
            </ul>
          } @else { <p class="muted">Sin contratos asociados.</p> }
        </div>
      }
    </div>
  `,
  styles: `
    .search { min-width: 260px; }
    .actions { text-align: right; white-space: nowrap; }
    .detail { margin-top: 16px; }
    .detail h3 { margin-top: 0; }
  `,
})
export class PropertiesComponent {
  private svc = inject(PropertiesService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  cols = ['address', 'type', 'city', 'contracts', 'actions'];
  typeLabels = TYPE_LABELS;
  statusLabels = STATUS_LABELS;
  rows = signal<Property[]>([]);
  total = signal(0);
  page = signal(1);
  q = signal('');
  loading = signal(false);
  expanded = signal<Property | null>(null);
  search$ = new Subject<string>();

  constructor() {
    this.search$.pipe(debounceTime(300), takeUntilDestroyed()).subscribe((v) => {
      this.q.set(v);
      this.page.set(1);
      this.load();
    });
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.svc.list({ q: this.q(), page: this.page() }).subscribe({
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

  onPage(e: PageEvent): void {
    this.page.set(e.pageIndex + 1);
    this.load();
  }

  toggle(p: Property): void {
    if (this.expanded()?.id === p.id) {
      this.expanded.set(null);
      return;
    }
    this.svc.get(p.id).subscribe({ next: (full) => this.expanded.set(full), error: (e) => this.notify.error(e) });
  }

  edit(p: Property | null): void {
    this.dialog.open(PropertyDialogComponent, { data: p, width: '640px', maxWidth: '95vw' }).afterClosed().subscribe((r) => {
      if (r) {
        this.notify.ok('Inmueble guardado.');
        this.load();
      }
    });
  }

  remove(p: Property): void {
    if (!confirm(`¿Eliminar el inmueble ${p.address_line}?`)) return;
    this.svc.remove(p.id).subscribe({
      next: () => {
        this.notify.ok('Inmueble eliminado.');
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }
}
