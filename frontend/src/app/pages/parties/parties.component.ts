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
import { Party } from '../../core/models';
import { PartiesService, PartyContract } from '../../core/resources.service';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, LabelPipe } from '../../shared/pipes';
import { ROLE_LABELS, STATUS_LABELS } from '../../shared/format';
import { PartyDialogComponent } from './party-dialog.component';

@Component({
  selector: 'app-parties',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatTableModule, MatPaginatorModule, MatButtonModule, MatIconModule, MatFormFieldModule,
    MatInputModule, MatDialogModule, MatProgressBarModule, LabelPipe, DateArPipe,
  ],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Personas y empresas</h1>
        <mat-form-field class="search">
          <mat-label>Buscar por nombre o documento</mat-label>
          <input matInput [ngModel]="q()" (ngModelChange)="search$.next($event)" />
          <mat-icon matSuffix>search</mat-icon>
        </mat-form-field>
        <button mat-flat-button color="primary" (click)="edit(null)"><mat-icon>add</mat-icon>Nueva persona</button>
      </div>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      <div class="table-wrap">
        <table mat-table [dataSource]="rows()">
          <ng-container matColumnDef="name">
            <th mat-header-cell *matHeaderCellDef>Nombre</th>
            <td mat-cell *matCellDef="let p">{{ p.full_name }} @if (p.kind === 'company') { <span class="chip">Empresa</span> }</td>
          </ng-container>
          <ng-container matColumnDef="doc">
            <th mat-header-cell *matHeaderCellDef>Documento</th>
            <td mat-cell *matCellDef="let p">{{ p.document_type || '' }} {{ p.document_number || '—' }}</td>
          </ng-container>
          <ng-container matColumnDef="contact">
            <th mat-header-cell *matHeaderCellDef>Contacto</th>
            <td mat-cell *matCellDef="let p">{{ p.email || '' }} {{ p.phone || '' }}</td>
          </ng-container>
          <ng-container matColumnDef="contracts">
            <th mat-header-cell *matHeaderCellDef>Contratos</th>
            <td mat-cell *matCellDef="let p">{{ p.contracts_count }}</td>
          </ng-container>
          <ng-container matColumnDef="actions">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let p" class="actions">
              <button mat-icon-button (click)="edit(p); $event.stopPropagation()" aria-label="Editar"><mat-icon>edit</mat-icon></button>
              <button mat-icon-button (click)="remove(p); $event.stopPropagation()" aria-label="Eliminar"><mat-icon>delete</mat-icon></button>
            </td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols" class="clickable" (click)="select(row)"></tr>
        </table>
        @if (!loading() && rows().length === 0) { <div class="empty">No hay personas cargadas.</div> }
        <mat-paginator [length]="total()" [pageSize]="25" [pageIndex]="page() - 1" (page)="onPage($event)" [hidePageSize]="true" />
      </div>

      @if (selected(); as p) {
        <div class="card detail">
          <h3>Contratos de {{ p.full_name }}</h3>
          @if (contracts().length) {
            <ul>
              @for (c of contracts(); track c.id + c.role) {
                <li><a [routerLink]="['/contratos', c.id]">{{ c.label }}</a> · {{ c.role | label: roleLabels }}
                  · {{ c.status | label: statusLabels }} · {{ c.start_date | dateAr }} al {{ c.end_date | dateAr }}</li>
              }
            </ul>
          } @else { <p class="muted">No figura en contratos.</p> }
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
export class PartiesComponent {
  private svc = inject(PartiesService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  cols = ['name', 'doc', 'contact', 'contracts', 'actions'];
  roleLabels = ROLE_LABELS;
  statusLabels = STATUS_LABELS;
  rows = signal<Party[]>([]);
  total = signal(0);
  page = signal(1);
  q = signal('');
  loading = signal(false);
  selected = signal<Party | null>(null);
  contracts = signal<PartyContract[]>([]);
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

  select(p: Party): void {
    this.selected.set(p);
    this.svc.contracts(p.id).subscribe({ next: (c) => this.contracts.set(c), error: (e) => this.notify.error(e) });
  }

  edit(p: Party | null): void {
    this.dialog.open(PartyDialogComponent, { data: p, width: '640px', maxWidth: '95vw' }).afterClosed().subscribe((r) => {
      if (r) {
        this.notify.ok('Persona guardada.');
        this.load();
      }
    });
  }

  remove(p: Party): void {
    if (!confirm(`¿Eliminar a ${p.full_name}?`)) return;
    this.svc.remove(p.id).subscribe({
      next: () => {
        this.notify.ok('Persona eliminada.');
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }
}
