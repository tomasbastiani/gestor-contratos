import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { AssertionItem, ContractDetail, ContractPayload, ContractSchema, ContractsService } from '../../core/contracts.service';
import { NotifyService } from '../../shared/notify.service';
import { PdfViewerComponent } from '../../shared/pdf-viewer.component';
import { STATUS_LABELS } from '../../shared/format';
import { LabelPipe } from '../../shared/pipes';
import { ContractFormComponent } from '../contracts/contract-form.component';
import { AssertionRowComponent, ReviewEvent } from './assertion-row.component';
import { ActivateDialogComponent } from './activate-dialog.component';

interface Group {
  key: string;
  label: string;
  items: AssertionItem[];
  missing: { key: string; label: string }[];
}

@Component({
  selector: 'app-validation',
  standalone: true,
  imports: [
    RouterLink, MatButtonModule, MatIconModule, MatProgressBarModule, MatTooltipModule, MatDialogModule, PdfViewerComponent,
    AssertionRowComponent, ContractFormComponent, LabelPipe,
  ],
  templateUrl: './validation.component.html',
  styleUrl: './validation.component.scss',
})
export class ValidationComponent implements OnInit {
  private svc = inject(ContractsService);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  private router = inject(Router);

  id = input.required<string>();
  c = signal<ContractDetail | null>(null);
  schema = signal<ContractSchema | null>(null);
  busy = signal(false);
  viewerPage = signal(1);
  viewerQuote = signal<string | null>(null);
  showManual = signal(false);
  statusLabels = STATUS_LABELS;

  doc = computed(() => {
    const c = this.c();
    return c?.documents.find((d) => d.kind === 'contract' || d.kind === 'addendum') ?? c?.documents[0] ?? null;
  });
  isAddendum = computed(() => this.c()?.relation === 'addendum');
  pending = computed(() => this.c()?.assertions.filter((a) => a.status === 'suggested').length ?? 0);
  missing = computed(() => this.c()?.missing_critical ?? []);
  criticalKeys = computed(() => new Set((this.c()?.critical ?? []).map((c) => c.key)));
  editable = computed(() => ['draft', 'to_validate'].includes(this.c()?.status ?? ''));

  groups = computed<Group[]>(() => {
    const c = this.c();
    const s = this.schema();
    if (!c || !s) return [];
    const order = ['parties', 'property', 'term', 'rent', 'adjustment', 'deposit', 'termination', 'other'];
    const labels: Record<string, string> = { ...s.groups };
    const critical = c.critical ?? [];
    return order
      .map((g) => {
        const items = c.assertions.filter((a) => a.group === g);
        const present = new Set(items.map((a) => a.field));
        const missing = critical
          .filter((cr) => !cr.ok)
          .filter((cr) => this.groupOfCritical(cr.key, s) === g)
          .filter((cr) => !present.has(cr.key) || cr.key.includes('.'))
          .map((cr) => ({ key: cr.key, label: cr.label }));
        return { key: g, label: labels[g], items, missing };
      })
      .filter((g) => g.items.length || g.missing.length);
  });

  ngOnInit(): void {
    this.svc.schema().subscribe((s) => this.schema.set(s));
    this.load();
  }

  load(): void {
    this.svc.get(+this.id()).subscribe({
      next: (c) => {
        this.c.set(c);
        if (c.requires_manual_entry && c.assertions.length === 0) this.showManual.set(true);
      },
      error: (e) => {
        this.notify.error(e);
        this.router.navigate(['/contratos']);
      },
    });
  }

  private groupOfCritical(key: string, s: ContractSchema): string {
    if (key.startsWith('parties.')) return 'parties';
    if (key.startsWith('property.')) return 'property';
    if (key === 'addendum.changes') return 'term';
    return s.fields[key]?.group ?? 'other';
  }

  isCritical(a: AssertionItem): boolean {
    const keys = this.criticalKeys();
    if (a.field.startsWith('parties[')) return keys.has(`parties.${(a.value as { role?: string })?.role}`);
    if (a.field === 'property') return keys.has('property.address_line');
    return keys.has(a.field);
  }

  showQuote(a: AssertionItem): void {
    this.viewerPage.set(a.page_number ?? 1);
    this.viewerQuote.set(a.quote);
  }

  onReview(ev: ReviewEvent): void {
    this.busy.set(true);
    this.svc.reviewAssertion(ev.assertion.id, ev.status, ev.value).subscribe({
      next: (r) => {
        this.c.set(r.contract);
        this.busy.set(false);
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }

  validateAll(): void {
    this.busy.set(true);
    this.svc.validateAll(this.c()!.id).subscribe({
      next: (r) => {
        this.c.set(r.data);
        this.notify.ok(r.validated ? `Se validaron ${r.validated} datos.` : 'No hay datos verificados con alta confianza para validar.');
        this.busy.set(false);
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }

  /** Carga directa de un campo crítico que no se encontró ("No figura" = null). */
  saveManual(payload: ContractPayload): void {
    this.busy.set(true);
    this.svc.update(this.c()!.id, payload).subscribe({
      next: (c) => {
        this.c.set(c);
        this.notify.ok('Datos guardados como validados.');
        this.busy.set(false);
        this.showManual.set(false);
      },
      error: (e) => {
        this.notify.error(e);
        this.busy.set(false);
      },
    });
  }

  markNotInformed(key: string): void {
    this.saveManual({ fields: { [key]: null } });
  }

  activate(): void {
    const c = this.c()!;
    this.dialog.open(ActivateDialogComponent, { data: { id: c.id, addendum: this.isAddendum() }, width: '560px' })
      .afterClosed().subscribe((ok) => {
        if (!ok) return;
        this.busy.set(true);
        this.svc.activate(c.id).subscribe({
          next: (r) => {
            this.notify.ok(this.isAddendum() ? 'Adenda aplicada al contrato.' : 'Contrato activado.');
            this.router.navigate(['/contratos', this.isAddendum() && r.parent ? r.parent.id : r.id]);
          },
          error: (e) => {
            this.notify.error(e);
            this.busy.set(false);
          },
        });
      });
  }

  reextract(): void {
    if (!confirm('¿Volver a extraer los datos? Se reemplazan las sugerencias pendientes (los datos ya validados se conservan).')) return;
    this.svc.reextract(this.c()!.id).subscribe({
      next: () => {
        this.notify.ok('Extracción en curso. Actualizá en unos segundos.');
        setTimeout(() => this.load(), 3000);
      },
      error: (e) => this.notify.error(e),
    });
  }
}
