import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ActivityService, AgendaEvent, Dashboard } from '../../core/activity.service';
import { ContractActionsService } from '../contracts/contract-actions.service';
import { EventActionsService } from '../../shared/event-actions.service';
import { NotifyService } from '../../shared/notify.service';
import { DateArPipe, LabelPipe, MoneyPipe } from '../../shared/pipes';
import { EVENT_LABELS, STATUS_LABELS, daysUntil } from '../../shared/format';

interface Card {
  key: string;
  label: string;
  icon: string;
  link: string;
  query?: Record<string, string | number>;
  tone?: string;
}

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [RouterLink, MatButtonModule, MatIconModule, MatProgressBarModule, DateArPipe, LabelPipe, MoneyPipe],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Tablero</h1>
        <a mat-flat-button color="primary" routerLink="/carga"><mat-icon>upload_file</mat-icon>Cargar contratos</a>
      </div>
      @if (!d()) { <mat-progress-bar mode="indeterminate" /> }
      @if (d(); as d) {
        <div class="cards">
          @for (card of cards; track card.key) {
            <a class="card kpi {{ card.tone || '' }}" [routerLink]="card.link" [queryParams]="card.query">
              <mat-icon>{{ card.icon }}</mat-icon>
              <div>
                <div class="num">{{ d.cards[card.key] }}</div>
                <div class="lbl">{{ card.label }}</div>
              </div>
            </a>
          }
        </div>

        <div class="cols">
          <section class="card week">
            <h2>Esta semana</h2>
            @for (e of d.week; track e.id) {
              <div class="ev" [class.overdue]="e.overdue">
                <div class="date">
                  <div>{{ e.due_date | dateAr }}</div>
                  <div class="small" [class.bad-text]="e.overdue">{{ whenText(e.due_date) }}</div>
                </div>
                <div class="info">
                  <span class="chip">{{ e.type | label: eventLabels }}</span>
                  <a [routerLink]="['/contratos', e.contract.id]">{{ e.title }}</a>
                  @if (e.contract.responsible) { <div class="muted small">Responsable: {{ e.contract.responsible.name }}</div> }
                </div>
                <div class="act">
                  @if (e.type === 'adjustment_due') {
                    <button mat-stroked-button color="primary" (click)="adjust(e)">Registrar ajuste</button>
                  }
                  <button mat-button (click)="done(e)">Marcar hecho</button>
                </div>
              </div>
            } @empty {
              <div class="empty">No hay eventos para los próximos 7 días.</div>
            }
            <a mat-button routerLink="/agenda">Ver agenda completa</a>
          </section>

          <div class="side">
            <section class="card">
              <h2>Alquileres vigentes por mes</h2>
              @for (t of d.rent_totals; track t.currency) {
                <div class="total"><span>{{ t.currency === 'USD' ? 'Dólares' : 'Pesos' }}</span><strong>{{ t.amount | money: t.currency }}</strong></div>
              } @empty { <div class="muted">Sin contratos vigentes.</div> }
            </section>
            <section class="card">
              <h2>Contratos con advertencias</h2>
              @for (w of d.with_warnings; track w.id) {
                <div class="warn-item">
                  <a [routerLink]="w.status === 'to_validate' ? ['/contratos', w.id, 'validar'] : ['/contratos', w.id]">{{ w.label }}</a>
                  <span class="chip status-{{ w.status }}">{{ w.status | label: statusLabels }}</span>
                  <ul>@for (x of w.warnings; track x) { <li class="small">{{ x }}</li> }</ul>
                </div>
              } @empty { <div class="muted">Sin advertencias de consistencia.</div> }
            </section>
          </div>
        </div>
      }
    </div>
  `,
  styles: `
    .cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .kpi { display: flex; gap: 12px; align-items: center; text-decoration: none; color: inherit; transition: box-shadow .15s; }
    .kpi:hover { box-shadow: 0 2px 8px rgba(0,0,0,.12); }
    .kpi mat-icon { color: #3949ab; font-size: 30px; width: 30px; height: 30px; }
    .kpi.warn mat-icon { color: var(--warn); }
    .kpi.bad mat-icon { color: var(--bad); }
    .num { font-size: 26px; font-weight: 500; line-height: 1; }
    .lbl { font-size: 12px; color: var(--muted); margin-top: 4px; }
    .cols { display: grid; grid-template-columns: minmax(0, 2fr) minmax(260px, 1fr); gap: 16px; }
    h2 { font-size: 16px; margin: 0 0 12px; font-weight: 500; }
    .ev { display: flex; gap: 12px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border); flex-wrap: wrap; }
    .ev.overdue { background: #fff8f7; }
    .date { width: 96px; font-weight: 500; }
    .info { flex: 1; min-width: 200px; }
    .info a { margin-left: 6px; }
    .act { display: flex; gap: 4px; }
    .side { display: flex; flex-direction: column; gap: 16px; }
    .total { display: flex; justify-content: space-between; padding: 6px 0; font-size: 15px; }
    .warn-item { border-bottom: 1px solid var(--border); padding: 6px 0; }
    .warn-item ul { margin: 4px 0 0; padding-left: 18px; color: var(--warn); }
    .bad-text { color: var(--bad); }
    @media (max-width: 900px) { .cols { grid-template-columns: 1fr; } }
  `,
})
export class DashboardComponent implements OnInit {
  private activity = inject(ActivityService);
  private actions = inject(ContractActionsService);
  private eventActions = inject(EventActionsService);
  private notify = inject(NotifyService);
  d = signal<Dashboard | null>(null);
  eventLabels = EVENT_LABELS;
  statusLabels = STATUS_LABELS;

  cards: Card[] = [
    { key: 'active', label: 'Contratos activos', icon: 'task', link: '/contratos', query: { status: 'active,ending_soon' } },
    { key: 'ending_30', label: 'Vencen en 30 días', icon: 'alarm', link: '/contratos', query: { ends: 30 }, tone: 'bad' },
    { key: 'ending_60', label: 'Vencen en 60 días', icon: 'schedule', link: '/contratos', query: { ends: 60 }, tone: 'warn' },
    { key: 'ending_90', label: 'Vencen en 90 días', icon: 'event_upcoming', link: '/contratos', query: { ends: 90 } },
    { key: 'adjustments_this_month', label: 'Ajustes de este mes', icon: 'trending_up', link: '/agenda', query: { type: 'adjustment_due' } },
    { key: 'notices_upcoming', label: 'Preavisos próximos', icon: 'campaign', link: '/agenda', query: { type: 'notice_deadline' } },
    { key: 'policies_expiring', label: 'Pólizas por vencer', icon: 'verified_user', link: '/agenda', query: { type: 'insurance_expiry' } },
    { key: 'pending_validation', label: 'Pendientes de validar', icon: 'fact_check', link: '/contratos', query: { status: 'draft,extracting,to_validate' }, tone: 'warn' },
  ];

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.activity.dashboard().subscribe({ next: (d) => this.d.set(d), error: (e) => this.notify.error(e) });
  }

  whenText(iso: string): string {
    const n = daysUntil(iso) ?? 0;
    if (n < 0) return `vencido hace ${-n} días`;
    if (n === 0) return 'hoy';
    if (n === 1) return 'mañana';
    return `en ${n} días`;
  }

  adjust(e: AgendaEvent): void {
    this.actions.adjustById(e.contract.id, () => this.load());
  }

  done(e: AgendaEvent): void {
    this.eventActions.close(e, 'done').subscribe({
      next: () => {
        this.notify.ok('Evento marcado como hecho.');
        this.load();
      },
      error: (err) => this.notify.error(err),
    });
  }
}
