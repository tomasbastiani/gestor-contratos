import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { ActivityService, AgendaEvent } from '../../core/activity.service';
import { UsersService } from '../../core/resources.service';
import { EventActionsService } from '../../shared/event-actions.service';
import { NotifyService } from '../../shared/notify.service';
import { ContractActionsService } from '../contracts/contract-actions.service';
import { DateArPipe, LabelPipe } from '../../shared/pipes';
import { EVENT_LABELS, toIsoDate } from '../../shared/format';

const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

@Component({
  selector: 'app-agenda',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatButtonModule, MatButtonToggleModule, MatIconModule, MatFormFieldModule, MatSelectModule,
    MatProgressBarModule, MatTooltipModule, DateArPipe, LabelPipe,
  ],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Agenda</h1>
        <mat-button-toggle-group [(ngModel)]="view" (change)="load()">
          <mat-button-toggle value="month"><mat-icon>calendar_month</mat-icon> Mes</mat-button-toggle>
          <mat-button-toggle value="list"><mat-icon>list</mat-icon> Lista</mat-button-toggle>
        </mat-button-toggle-group>
      </div>

      <div class="filters">
        <button mat-icon-button (click)="move(-1)" aria-label="Mes anterior"><mat-icon>chevron_left</mat-icon></button>
        <strong class="month">{{ monthLabel() }}</strong>
        <button mat-icon-button (click)="move(1)" aria-label="Mes siguiente"><mat-icon>chevron_right</mat-icon></button>
        <button mat-button (click)="goToday()">Hoy</button>
        <span class="spacer"></span>
        <mat-form-field>
          <mat-label>Tipo</mat-label>
          <mat-select [(ngModel)]="type" (selectionChange)="load()">
            <mat-option [value]="null">Todos</mat-option>
            @for (t of typeKeys; track t) { <mat-option [value]="t">{{ eventLabels[t] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Responsable</mat-label>
          <mat-select [(ngModel)]="responsible" (selectionChange)="load()">
            <mat-option [value]="null">Todos</mat-option>
            @for (u of users(); track u.id) { <mat-option [value]="u.id">{{ u.name }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Estado</mat-label>
          <mat-select [(ngModel)]="status" (selectionChange)="load()">
            <mat-option value="pending">Pendientes</mat-option>
            <mat-option value="done,dismissed">Hechos / descartados</mat-option>
            <mat-option [value]="null">Todos</mat-option>
          </mat-select>
        </mat-form-field>
      </div>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }

      @if (view === 'month') {
        <div class="cal">
          @for (w of weekdays; track w) { <div class="wd">{{ w }}</div> }
          @for (day of days(); track day.iso) {
            <div class="day" [class.out]="!day.inMonth" [class.today]="day.iso === todayIso">
              <div class="dn">{{ day.date.getDate() }}</div>
              @for (e of day.events; track e.id) {
                <a class="ev type-{{ e.type }}" [class.closed]="e.status !== 'pending'" [routerLink]="['/contratos', e.contract.id]" [matTooltip]="e.title">
                  {{ e.type | label: shortLabels }} · {{ e.contract.label }}
                </a>
              }
            </div>
          }
        </div>
      } @else {
        <div class="table-wrap">
          @for (e of events(); track e.id) {
            <div class="row-ev" [class.closed]="e.status !== 'pending'">
              <div class="date">{{ e.due_date | dateAr }}</div>
              <span class="chip type-{{ e.type }}">{{ e.type | label: eventLabels }}</span>
              <div class="grow">
                <a [routerLink]="['/contratos', e.contract.id]">{{ e.title }}</a>
                @if (e.notes) { <div class="muted small">{{ e.notes }}</div> }
                @if (e.contract.responsible) { <div class="muted small">Responsable: {{ e.contract.responsible.name }}</div> }
              </div>
              @if (e.status === 'pending') {
                @if (e.type === 'adjustment_due') { <button mat-stroked-button color="primary" (click)="adjust(e)">Registrar ajuste</button> }
                <button mat-button (click)="close(e, 'done')">Hecho</button>
                <button mat-button (click)="close(e, 'dismissed')">Descartar</button>
              } @else {
                <span class="muted small">{{ e.status === 'done' ? 'Hecho' : 'Descartado' }}</span>
                <button mat-button (click)="reopen(e)">Reabrir</button>
              }
            </div>
          } @empty { <div class="empty">No hay eventos en este mes con esos filtros.</div> }
        </div>
      }
    </div>
  `,
  styles: `
    .filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .filters mat-form-field { width: 170px; }
    .month { font-size: 16px; min-width: 150px; text-align: center; text-transform: capitalize; }
    .cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 1px; background: var(--border); border: 1px solid var(--border); border-radius: 8px; overflow: hidden; }
    .wd { background: #fafafa; padding: 6px; font-size: 12px; color: var(--muted); text-align: center; }
    .day { background: #fff; min-height: 96px; padding: 4px; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .day.out { background: #fafafa; color: #aaa; }
    .day.today .dn { background: #3949ab; color: #fff; border-radius: 50%; width: 22px; text-align: center; }
    .dn { font-size: 12px; font-weight: 500; }
    .ev { font-size: 11px; padding: 2px 4px; border-radius: 3px; background: #e8eaf6; color: #1a237e; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ev.closed { opacity: .5; text-decoration: line-through; }
    .type-end_of_contract { background: #fdecea !important; color: #b71c1c !important; }
    .type-notice_deadline { background: #fff4e0 !important; color: #8a4b00 !important; }
    .type-adjustment_due { background: #e3f2fd !important; color: #0d47a1 !important; }
    .type-insurance_expiry { background: #f3e5f5 !important; color: #4a148c !important; }
    .type-deposit_return { background: #e8f5e9 !important; color: #1b5e20 !important; }
    .row-ev { display: flex; gap: 10px; align-items: center; padding: 10px 12px; border-bottom: 1px solid var(--border); flex-wrap: wrap; }
    .row-ev.closed { opacity: .65; }
    .date { width: 90px; font-weight: 500; }
    .grow { flex: 1; min-width: 200px; }
    @media (max-width: 700px) { .day { min-height: 60px; } .ev { font-size: 9px; } }
  `,
})
export class AgendaComponent implements OnInit {
  private activity = inject(ActivityService);
  private usersSvc = inject(UsersService);
  private eventActions = inject(EventActionsService);
  private contractActions = inject(ContractActionsService);
  private notify = inject(NotifyService);
  private route = inject(ActivatedRoute);

  view: 'month' | 'list' = 'month';
  type: string | null = null;
  responsible: number | null = null;
  status: string | null = 'pending';
  cursor = signal(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
  events = signal<AgendaEvent[]>([]);
  users = signal<{ id: number; name: string }[]>([]);
  loading = signal(false);
  eventLabels = EVENT_LABELS;
  shortLabels: Record<string, string> = { end_of_contract: 'Vence', notice_deadline: 'Preaviso', adjustment_due: 'Ajuste', insurance_expiry: 'Póliza', deposit_return: 'Depósito' };
  typeKeys = Object.keys(EVENT_LABELS);
  weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
  todayIso = toIsoDate(new Date())!;

  monthLabel = computed(() => `${MONTHS[this.cursor().getMonth()]} ${this.cursor().getFullYear()}`);
  days = computed(() => {
    const first = this.cursor();
    const start = new Date(first);
    start.setDate(1 - ((first.getDay() + 6) % 7));
    const byDate = new Map<string, AgendaEvent[]>();
    for (const e of this.events()) byDate.set(e.due_date, [...(byDate.get(e.due_date) ?? []), e]);
    const out: { date: Date; iso: string; inMonth: boolean; events: AgendaEvent[] }[] = [];
    for (let i = 0; i < 42; i++) {
      const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
      const iso = toIsoDate(d)!;
      out.push({ date: d, iso, inMonth: d.getMonth() === first.getMonth(), events: byDate.get(iso) ?? [] });
    }
    return out;
  });

  ngOnInit(): void {
    const t = this.route.snapshot.queryParamMap.get('type');
    if (t) {
      this.type = t;
      this.view = 'list';
    }
    this.usersSvc.options().subscribe((u) => this.users.set(u));
    this.load();
  }

  load(): void {
    const c = this.cursor();
    let from = new Date(c.getFullYear(), c.getMonth(), 1);
    let to = new Date(c.getFullYear(), c.getMonth() + 1, 0);
    if (this.view === 'month') {
      from = new Date(from.getFullYear(), from.getMonth(), 1 - ((from.getDay() + 6) % 7));
      to = new Date(from.getFullYear(), from.getMonth(), from.getDate() + 41);
    }
    this.loading.set(true);
    this.activity
      .events({ from: toIsoDate(from), to: toIsoDate(to), type: this.type, status: this.status, responsible_user_id: this.responsible })
      .subscribe({
        next: (e) => {
          this.events.set(e);
          this.loading.set(false);
        },
        error: (err) => {
          this.notify.error(err);
          this.loading.set(false);
        },
      });
  }

  move(delta: number): void {
    const c = this.cursor();
    this.cursor.set(new Date(c.getFullYear(), c.getMonth() + delta, 1));
    this.load();
  }

  goToday(): void {
    const t = new Date();
    this.cursor.set(new Date(t.getFullYear(), t.getMonth(), 1));
    this.load();
  }

  close(e: AgendaEvent, status: 'done' | 'dismissed'): void {
    this.eventActions.close(e, status).subscribe({
      next: () => {
        this.notify.ok(status === 'done' ? 'Evento marcado como hecho.' : 'Evento descartado.');
        this.load();
      },
      error: (err) => this.notify.error(err),
    });
  }

  reopen(e: AgendaEvent): void {
    this.activity.updateEvent(e.id, 'pending').subscribe({ next: () => this.load(), error: (err) => this.notify.error(err) });
  }

  adjust(e: AgendaEvent): void {
    this.contractActions.adjustById(e.contract.id, () => this.load());
  }
}
