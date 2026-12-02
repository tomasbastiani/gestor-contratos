import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatTabsModule } from '@angular/material/tabs';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatMenuModule } from '@angular/material/menu';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatTooltipModule } from '@angular/material/tooltip';
import { AuthService } from '../../core/auth.service';
import { AssertionItem, ContractDetail, ContractSchema, ContractsService } from '../../core/contracts.service';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, DateTimeArPipe, LabelPipe, MoneyPipe } from '../../shared/pipes';
import { EVENT_LABELS, ROLE_LABELS, STATUS_LABELS, TYPE_LABELS, daysUntil } from '../../shared/format';
import { displayValue } from '../../shared/field-labels';
import { PdfViewerComponent } from '../../shared/pdf-viewer.component';
import { ContractEditDialogComponent } from './contract-edit-dialog.component';
import { TerminateDialogComponent } from './terminate-dialog.component';
import { ContractActionsService } from './contract-actions.service';

@Component({
  selector: 'app-contract-detail',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatTabsModule, MatButtonModule, MatIconModule, MatMenuModule, MatFormFieldModule, MatInputModule,
    MatSelectModule, MatProgressBarModule, MatDialogModule, MatTooltipModule, LabelPipe, DateArPipe, DateTimeArPipe, MoneyPipe,
    PdfViewerComponent,
  ],
  templateUrl: './contract-detail.component.html',
  styleUrl: './contract-detail.component.scss',
})
export class ContractDetailComponent implements OnInit {
  private svc = inject(ContractsService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  private router = inject(Router);
  actions = inject(ContractActionsService);
  auth = inject(AuthService);

  id = input.required<string>();
  c = signal<ContractDetail | null>(null);
  schema = signal<ContractSchema | null>(null);
  loading = signal(true);
  selectedDocId = signal<number | null>(null);
  viewerPage = signal(1);
  viewerQuote = signal<string | null>(null);
  tabIndex = signal(0);
  noteText = '';
  attachKind = 'contract';

  statusLabels = STATUS_LABELS;
  typeLabels = TYPE_LABELS;
  roleLabels = ROLE_LABELS;
  eventLabels = EVENT_LABELS;
  reasonLabels: Record<string, string> = { initial: 'Inicial', adjustment: 'Ajuste', addendum: 'Adenda', manual: 'Manual' };
  sourceLabels: Record<string, string> = { ai: 'IA', rule: 'Reglas', user: 'Usuario' };
  assertionStatus: Record<string, string> = { suggested: 'Sugerido', validated: 'Validado', corrected: 'Corregido', rejected: 'Rechazado' };
  kindLabels: Record<string, string> = { contract: 'Contrato', addendum: 'Adenda', insurance: 'Póliza', other: 'Otro' };

  selectedDoc = computed(() => this.c()?.documents.find((d) => d.id === this.selectedDocId()) ?? null);
  isLive = computed(() => ['active', 'ending_soon'].includes(this.c()?.status ?? ''));
  summaryGroups = computed(() => {
    const s = this.schema();
    const c = this.c();
    if (!s || !c) return [];
    const groups = ['term', 'rent', 'adjustment', 'deposit', 'termination', 'other'].map((g) => ({
      label: s.groups[g],
      items: Object.entries(s.fields)
        .filter(([, d]) => d.group === g)
        .map(([key, def]) => ({
          key,
          label: def.label,
          text: displayValue(key, def, c.fields[key], key === 'deposit_amount' ? (c.fields['deposit_currency'] as string) : c.rent_currency),
          empty: c.fields[key] === null || c.fields[key] === undefined || c.fields[key] === '',
        }))
        .filter((it) => !it.empty),
    }));
    return groups.filter((g) => g.items.length);
  });

  constructor() {
    this.svc.schema().subscribe((s) => this.schema.set(s));
  }

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.svc.get(+this.id()).subscribe({
      next: (c) => {
        this.c.set(c);
        if (!this.selectedDocId() || !c.documents.some((d) => d.id === this.selectedDocId())) {
          this.selectedDocId.set(c.documents[0]?.id ?? null);
        }
        this.loading.set(false);
      },
      error: (e) => {
        this.notify.error(e);
        this.loading.set(false);
        this.router.navigate(['/contratos']);
      },
    });
  }

  daysLeft(): number | null {
    return daysUntil(this.c()?.end_date);
  }

  edit(): void {
    this.dialog.open(ContractEditDialogComponent, { data: this.c(), width: '1000px', maxWidth: '96vw', maxHeight: '92vh' })
      .afterClosed().subscribe((r) => {
        if (r) {
          this.notify.ok('Datos guardados.');
          this.c.set(r);
        }
      });
  }

  adjust(): void {
    this.actions.adjust(this.c()!).subscribe((r) => {
      if (r) {
        this.notify.ok('Ajuste registrado.');
        this.c.set(r);
      }
    });
  }

  terminate(): void {
    this.dialog.open(TerminateDialogComponent, { data: this.c()!.id, width: '480px' }).afterClosed().subscribe((r) => {
      if (r) {
        this.notify.ok('Rescisión registrada.');
        this.c.set(r);
      }
    });
  }

  remove(): void {
    if (!confirm('¿Eliminar este contrato y sus documentos? Esta acción no se puede deshacer.')) return;
    this.svc.remove(this.c()!.id).subscribe({
      next: () => {
        this.notify.ok('Contrato eliminado.');
        this.router.navigate(['/contratos']);
      },
      error: (e) => this.notify.error(e),
    });
  }

  selectDoc(id: number): void {
    this.selectedDocId.set(id);
    this.viewerQuote.set(null);
    this.viewerPage.set(1);
  }

  showQuote(a: AssertionItem): void {
    if (!a.document_id) return;
    this.selectedDocId.set(a.document_id);
    this.viewerPage.set(a.page_number ?? 1);
    this.viewerQuote.set(a.quote);
    this.tabIndex.set(4);
  }

  attach(ev: Event, kind: string): void {
    const file = (ev.target as HTMLInputElement).files?.[0];
    (ev.target as HTMLInputElement).value = '';
    if (!file) return;
    this.svc.attachDocument(this.c()!.id, file, kind).subscribe({
      next: (c) => {
        this.notify.ok('PDF adjuntado.');
        this.c.set(c);
        this.selectedDocId.set(c.documents[c.documents.length - 1]?.id ?? null);
      },
      error: (e) => this.notify.error(e),
    });
  }

  deleteDoc(docId: number): void {
    if (!confirm('¿Eliminar el PDF original? Los datos validados se conservan. Esta acción no se puede deshacer.')) return;
    this.svc.deleteDocument(this.c()!.id, docId).subscribe({
      next: () => {
        this.notify.ok('PDF eliminado.');
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }

  addNote(): void {
    const body = this.noteText.trim();
    if (!body) return;
    this.svc.addNote(this.c()!.id, body).subscribe({
      next: () => {
        this.noteText = '';
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }

  deleteNote(id: number): void {
    if (!confirm('¿Eliminar la nota?')) return;
    this.svc.deleteNote(this.c()!.id, id).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
  }

  confidenceClass(v: string | number): string {
    const n = +v;
    return n >= 0.85 ? 'ok' : n >= 0.5 ? 'warn' : 'bad';
  }

  pct(v: string | number): string {
    return `${Math.round(+v * 100)} %`;
  }
}
