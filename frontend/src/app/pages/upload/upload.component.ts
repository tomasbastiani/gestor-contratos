import { Component, OnDestroy, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Subject, Subscription, debounceTime, switchMap, timer } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ContractRow, ContractsService, UploadBatch } from '../../core/contracts.service';
import { NotifyService } from '../../shared/notify.service';
import { AuthService } from '../../core/auth.service';
import { apiErrorMessage } from '../../shared/errors';

const STATE_LABELS: Record<string, string> = {
  uploaded: 'Subido',
  extracting: 'Extrayendo…',
  ready: 'Listo para validar',
  manual: 'Requiere carga manual',
  error: 'Error',
  duplicate: 'Duplicado',
};

@Component({
  selector: 'app-upload',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatButtonModule, MatIconModule, MatCheckboxModule, MatFormFieldModule, MatInputModule,
    MatAutocompleteModule, MatProgressBarModule,
  ],
  template: `
    <div class="page narrow">
      <div class="page-header">
        <h1>Cargar contratos</h1>
        @if (auth.isOwner()) { <a mat-stroked-button routerLink="/importar"><mat-icon>table_view</mat-icon>Importar desde Excel (CSV)</a> }
      </div>

      <div class="drop card" [class.over]="dragOver()" (dragover)="$event.preventDefault(); dragOver.set(true)"
           (dragleave)="dragOver.set(false)" (drop)="onDrop($event)" (click)="input.click()" (keydown.enter)="input.click()" tabindex="0">
        <mat-icon class="big-icon">cloud_upload</mat-icon>
        <div><strong>Arrastrá uno o varios PDFs acá</strong> o hacé clic para elegirlos.</div>
        <div class="muted small">Solo PDF, hasta {{ maxMb }} MB cada uno. Los archivos se guardan en forma privada.</div>
        <input #input type="file" accept="application/pdf" multiple hidden (change)="onPick($event)" />
      </div>

      @if (files().length) {
        <div class="card files">
          @for (f of files(); track f.name + f.size) {
            <div class="file-row"><mat-icon>picture_as_pdf</mat-icon><span class="name">{{ f.name }}</span>
              <span class="muted small">{{ (f.size / 1024 / 1024).toFixed(1) }} MB</span>
              <button mat-icon-button (click)="removeFile(f)" aria-label="Quitar"><mat-icon>close</mat-icon></button></div>
          }
          <div class="addendum">
            <mat-checkbox [(ngModel)]="isAddendum">Es una adenda de…</mat-checkbox>
            @if (isAddendum) {
              <mat-form-field class="parent">
                <mat-label>Contrato (buscá por dirección o locatario)</mat-label>
                <input matInput [ngModel]="parentText" (ngModelChange)="parentText = $event; parentSearch$.next($event)" [matAutocomplete]="auto" />
                <mat-autocomplete #auto="matAutocomplete" (optionSelected)="pickParent($event.option.value)">
                  @for (o of parentOptions(); track o.id) { <mat-option [value]="o">#{{ o.id }} · {{ o.label }} · {{ o.tenant || '' }}</mat-option> }
                </mat-autocomplete>
              </mat-form-field>
            }
          </div>
          @if (error()) { <div class="error-box">{{ error() }}</div> }
          <button mat-flat-button color="primary" (click)="upload()" [disabled]="uploading() || (isAddendum && !parentId)">
            <mat-icon>upload</mat-icon>Subir {{ files().length }} {{ files().length === 1 ? 'archivo' : 'archivos' }}
          </button>
        </div>
      }

      @if (uploading()) { <mat-progress-bar mode="indeterminate" /> }

      @if (batch(); as b) {
        <div class="card batch">
          <div class="row">
            <h3>Lote #{{ b.id }}</h3>
            <span class="spacer"></span>
            <span class="muted small">{{ b.files_done }} de {{ b.files_total }} procesados @if (b.files_failed) { · {{ b.files_failed }} con problemas }</span>
          </div>
          <mat-progress-bar mode="determinate" [value]="b.files_total ? (b.files_done + countDup(b)) / b.files_total * 100 : 0" />
          @for (it of b.items; track it.index) {
            <div class="item">
              <mat-icon class="state-{{ it.state }}">{{ icon(it.state) }}</mat-icon>
              <div class="grow">
                <div>{{ it.name }}</div>
                @if (it.message) { <div class="small muted">{{ it.message }}</div> }
              </div>
              <span class="chip state-chip-{{ it.state }}">{{ stateLabels[it.state] || it.state }}</span>
              @if (it.contract_id && it.state !== 'uploaded' && it.state !== 'extracting') {
                <a mat-button [routerLink]="it.state === 'duplicate' ? ['/contratos', it.contract_id] : ['/contratos', it.contract_id, 'validar']">
                  {{ it.state === 'duplicate' ? 'Ver contrato' : 'Validar' }}
                </a>
              }
            </div>
          }
        </div>
      }
    </div>
  `,
  styles: `
    .narrow { max-width: 900px; }
    .drop { text-align: center; padding: 40px 16px; border: 2px dashed #9fa8da; cursor: pointer; outline: none; }
    .drop.over, .drop:focus { background: #e8eaf6; }
    .big-icon { font-size: 48px; width: 48px; height: 48px; color: #3949ab; }
    .files, .batch { margin-top: 16px; }
    .file-row, .item { display: flex; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid var(--border); }
    .name, .grow { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
    .addendum { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin: 12px 0; }
    .parent { flex: 1; min-width: 280px; }
    .batch h3 { margin: 0 0 8px; }
    .state-ready { color: var(--ok); }
    .state-manual, .state-duplicate { color: var(--warn); }
    .state-error { color: var(--bad); }
    .state-chip-ready { background: var(--ok-bg); color: var(--ok); }
    .state-chip-manual, .state-chip-duplicate { background: var(--warn-bg); color: var(--warn); }
    .state-chip-error { background: var(--bad-bg); color: var(--bad); }
  `,
})
export class UploadComponent implements OnDestroy {
  private svc = inject(ContractsService);
  private notify = inject(NotifyService);
  private route = inject(ActivatedRoute);
  auth = inject(AuthService);
  maxMb = 20;
  stateLabels = STATE_LABELS;
  files = signal<File[]>([]);
  dragOver = signal(false);
  uploading = signal(false);
  error = signal('');
  batch = signal<UploadBatch | null>(null);
  parentOptions = signal<ContractRow[]>([]);
  isAddendum = false;
  parentId: number | null = null;
  parentText = '';
  parentSearch$ = new Subject<string>();
  private poll?: Subscription;

  constructor() {
    this.parentSearch$
      .pipe(debounceTime(300), switchMap((q) => this.svc.list({ q, per_page: 10, relation: 'original' })), takeUntilDestroyed())
      .subscribe((r) => this.parentOptions.set(r.data));
    const parent = this.route.snapshot.queryParamMap.get('adenda');
    if (parent) {
      this.isAddendum = true;
      this.parentId = +parent;
      this.parentText = `Contrato #${parent}`;
    }
  }

  ngOnDestroy(): void {
    this.poll?.unsubscribe();
  }

  onDrop(ev: DragEvent): void {
    ev.preventDefault();
    this.dragOver.set(false);
    this.addFiles(Array.from(ev.dataTransfer?.files ?? []));
  }

  onPick(ev: Event): void {
    const input = ev.target as HTMLInputElement;
    this.addFiles(Array.from(input.files ?? []));
    input.value = '';
  }

  private addFiles(list: File[]): void {
    const pdfs = list.filter((f) => f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf'));
    if (pdfs.length < list.length) this.notify.ok('Se ignoraron archivos que no son PDF.');
    const tooBig = pdfs.filter((f) => f.size > this.maxMb * 1024 * 1024);
    if (tooBig.length) this.notify.ok(`Se ignoraron ${tooBig.length} archivo(s) de más de ${this.maxMb} MB.`);
    this.files.update((cur) => [...cur, ...pdfs.filter((f) => f.size <= this.maxMb * 1024 * 1024)]);
  }

  removeFile(f: File): void {
    this.files.update((cur) => cur.filter((x) => x !== f));
  }

  pickParent(c: ContractRow): void {
    this.parentId = c.id;
    this.parentText = `#${c.id} · ${c.label}`;
  }

  upload(): void {
    this.uploading.set(true);
    this.error.set('');
    this.svc.upload(this.files(), this.isAddendum ? 'addendum' : 'original', this.isAddendum ? this.parentId : null).subscribe({
      next: (b) => {
        this.batch.set(b);
        this.files.set([]);
        this.uploading.set(false);
        this.startPolling(b.id);
      },
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.uploading.set(false);
      },
    });
  }

  private startPolling(id: number): void {
    this.poll?.unsubscribe();
    this.poll = timer(1500, 2000)
      .pipe(switchMap(() => this.svc.batch(id)))
      .subscribe({
        next: (b) => {
          this.batch.set(b);
          if (b.status !== 'processing') this.poll?.unsubscribe();
        },
        error: () => this.poll?.unsubscribe(),
      });
  }

  countDup(b: UploadBatch): number {
    return b.items.filter((i) => i.state === 'duplicate').length;
  }

  icon(state: string): string {
    return { uploaded: 'schedule', extracting: 'hourglass_top', ready: 'check_circle', manual: 'edit_note', error: 'error', duplicate: 'content_copy' }[state] ?? 'help';
  }
}
