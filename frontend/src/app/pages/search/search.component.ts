import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ActivityService, SearchResult } from '../../core/activity.service';
import { NotifyService } from '../../shared/notify.service';
import { STATUS_LABELS } from '../../shared/format';
import { LabelPipe } from '../../shared/pipes';
import { PdfViewerComponent } from '../../shared/pdf-viewer.component';
import { ContractsService } from '../../core/contracts.service';

/** Buscador global con fragmentos resaltados (texto plano, nunca HTML). */
@Component({
  selector: 'app-search',
  standalone: true,
  imports: [FormsModule, RouterLink, MatFormFieldModule, MatInputModule, MatIconModule, MatButtonModule, MatProgressBarModule, LabelPipe, PdfViewerComponent],
  template: `
    <div class="page">
      <div class="page-header"><h1>Búsqueda</h1></div>
      <form (ngSubmit)="submit()" class="search-form">
        <mat-form-field class="q">
          <mat-label>Buscá en el texto de los contratos y sus datos</mat-label>
          <input matInput name="q" [(ngModel)]="q" placeholder='Ej.: "mascotas", "Pérez", "ICL"' />
          <mat-icon matSuffix>search</mat-icon>
        </mat-form-field>
        <button mat-flat-button color="primary" type="submit" [disabled]="q.trim().length < 2">Buscar</button>
      </form>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }

      <div class="layout" [class.with-viewer]="!!open()">
        <div class="results">
          @if (searched() && !loading()) { <p class="muted">{{ results().length }} resultado(s) para “{{ lastQ }}”.</p> }
          @for (r of results(); track $index) {
            <div class="card result" [class.sel]="open() === r">
              <div class="row">
                <a [routerLink]="['/contratos', r.contract_id]"><strong>{{ r.label }}</strong></a>
                <span class="chip status-{{ r.status }}">{{ r.status | label: statusLabels }}</span>
                <span class="muted small">{{ r.source === 'document' ? 'Página ' + r.page + ' del PDF' : 'Datos del contrato' }}</span>
              </div>
              <p class="snippet">{{ r.snippet.before }}<mark class="hl">{{ r.snippet.match }}</mark>{{ r.snippet.after }}</p>
              @if (r.source === 'document') {
                <button mat-button (click)="openViewer(r)"><mat-icon>visibility</mat-icon>Ver en el PDF</button>
              }
            </div>
          }
        </div>
        @if (open(); as r) {
          <div class="viewer">
            <div class="row"><strong class="grow">{{ r.label }}</strong><button mat-icon-button (click)="open.set(null)" aria-label="Cerrar"><mat-icon>close</mat-icon></button></div>
            <app-pdf-viewer [contractId]="r.contract_id" [documentId]="r.document_id!" [hasFile]="hasFile()" [page]="r.page" [highlight]="r.snippet.match" />
          </div>
        }
      </div>
    </div>
  `,
  styles: `
    .search-form { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .q { flex: 1; min-width: 260px; }
    .layout { display: grid; grid-template-columns: 1fr; gap: 12px; }
    .layout.with-viewer { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .result { margin-bottom: 8px; }
    .result.sel { border-color: #3949ab; }
    .snippet { margin: 8px 0 0; font-size: 13px; line-height: 1.5; }
    .viewer { height: calc(100vh - 220px); display: flex; flex-direction: column; position: sticky; top: 72px; }
    .viewer app-pdf-viewer { flex: 1; min-height: 0; }
    .grow { flex: 1; }
    @media (max-width: 900px) { .layout.with-viewer { grid-template-columns: 1fr; } .viewer { position: static; height: 70vh; } }
  `,
})
export class SearchComponent implements OnInit {
  private activity = inject(ActivityService);
  private contracts = inject(ContractsService);
  private notify = inject(NotifyService);
  private route = inject(ActivatedRoute);
  private router = inject(Router);
  q = '';
  lastQ = '';
  results = signal<SearchResult[]>([]);
  loading = signal(false);
  searched = signal(false);
  open = signal<SearchResult | null>(null);
  hasFile = signal(true);
  statusLabels = STATUS_LABELS;

  ngOnInit(): void {
    this.route.queryParamMap.subscribe((p) => {
      const q = p.get('q');
      if (q && q !== this.lastQ) {
        this.q = q;
        this.run(q);
      }
    });
  }

  submit(): void {
    this.router.navigate([], { queryParams: { q: this.q.trim() } });
  }

  private run(q: string): void {
    this.loading.set(true);
    this.lastQ = q;
    this.open.set(null);
    this.activity.search(q).subscribe({
      next: (r) => {
        this.results.set(r);
        this.loading.set(false);
        this.searched.set(true);
      },
      error: (e) => {
        this.notify.error(e);
        this.loading.set(false);
      },
    });
  }

  openViewer(r: SearchResult): void {
    this.contracts.get(r.contract_id).subscribe((c) => {
      this.hasFile.set(c.documents.find((d) => d.id === r.document_id)?.has_file ?? false);
      this.open.set(r);
    });
  }
}
