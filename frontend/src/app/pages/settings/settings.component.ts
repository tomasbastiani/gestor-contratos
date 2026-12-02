import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { MatTabsModule } from '@angular/material/tabs';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { CompanySettings, CompanyService, CompanyUser, UsersService } from '../../core/resources.service';
import { Paginated } from '../../core/models';
import { NotifyService } from '../../shared/notify.service';
import { apiErrorMessage } from '../../shared/errors';
import { DateTimeArPipe } from '../../shared/pipes';
import { EVENT_LABELS } from '../../shared/format';

const CRITICAL_LABELS: Record<string, string> = {
  'parties.locador': 'Locador (al menos uno)',
  'parties.locatario': 'Locatario (al menos uno)',
  'parties.garante': 'Garante (al menos uno)',
  'property.address_line': 'Inmueble (dirección)',
  contract_type: 'Tipo de contrato',
  signed_date: 'Fecha de firma',
  start_date: 'Fecha de inicio',
  end_date: 'Fecha de fin',
  duration_months: 'Plazo (meses)',
  rent_amount: 'Monto del alquiler',
  rent_currency: 'Moneda',
  payment_day: 'Día de pago',
  adjustment_type: 'Tipo de ajuste (y sus datos)',
  deposit_amount: 'Depósito',
  guarantee_type: 'Tipo de garantía',
  insurance_end_date: 'Vencimiento de la póliza',
  notice_days: 'Preaviso (días)',
};

interface AccessLogRow {
  id: number;
  action: string;
  user: string | null;
  contract_id: number | null;
  contract_label: string | null;
  created_at: string;
}

@Component({
  selector: 'app-settings',
  standalone: true,
  imports: [
    FormsModule, RouterLink, MatTabsModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule, MatCheckboxModule,
    MatButtonModule, MatIconModule, MatProgressBarModule, MatPaginatorModule, DateTimeArPipe,
  ],
  templateUrl: './settings.component.html',
  styleUrl: './settings.component.scss',
})
export class SettingsComponent implements OnInit {
  private companySvc = inject(CompanyService);
  private usersSvc = inject(UsersService);
  private http = inject(HttpClient);
  private notify = inject(NotifyService);

  s = signal<CompanySettings | null>(null);
  users = signal<CompanyUser[]>([]);
  logs = signal<AccessLogRow[]>([]);
  logsTotal = signal(0);
  saving = signal(false);
  error = signal('');
  alertText: Record<string, string> = {};
  eventLabels = EVENT_LABELS;
  eventTypes = Object.keys(EVENT_LABELS);
  criticalLabels = CRITICAL_LABELS;
  actionLabels: Record<string, string> = { view_document: 'Vio el PDF', download_document: 'Descargó el PDF', export: 'Exportó' };
  newUser = { name: '', email: '', password: '', role: 'agent' as 'agent' | 'owner' };
  userError = signal('');

  ngOnInit(): void {
    this.companySvc.get().subscribe({
      next: (s) => this.setSettings(s),
      error: (e) => this.notify.error(e),
    });
    this.loadUsers();
    this.loadLogs(1);
  }

  private setSettings(s: CompanySettings): void {
    for (const t of this.eventTypes) this.alertText[t] = (s.alert_settings[t] ?? []).join(', ');
    this.s.set({ ...s, critical_fields: [...s.critical_fields] });
  }

  isCritical(key: string): boolean {
    return this.s()?.critical_fields.includes(key) ?? false;
  }

  toggleCritical(key: string, on: boolean): void {
    const s = this.s()!;
    s.critical_fields = on ? [...s.critical_fields, key] : s.critical_fields.filter((k) => k !== key);
  }

  save(): void {
    const s = this.s()!;
    const alert_settings: Record<string, number[]> = {};
    for (const t of this.eventTypes) {
      const parts = (this.alertText[t] ?? '').split(/[,;\s]+/).filter((x) => x !== '');
      if (parts.some((p) => !/^\d+$/.test(p))) {
        this.error.set(`Las anticipaciones de "${this.eventLabels[t]}" deben ser números de días separados por coma.`);
        return;
      }
      alert_settings[t] = [...new Set(parts.map(Number))].sort((a, b) => b - a);
    }
    this.saving.set(true);
    this.error.set('');
    this.companySvc
      .update({
        name: s.name, cuit: s.cuit, address: s.address, phone: s.phone, email: s.email,
        ai_enabled: s.ai_enabled, agents_see_only_assigned: s.agents_see_only_assigned,
        validate_all_threshold: +s.validate_all_threshold, critical_fields: s.critical_fields, alert_settings,
      })
      .subscribe({
        next: (r) => {
          this.setSettings(r);
          this.notify.ok('Configuración guardada.');
          this.saving.set(false);
        },
        error: (e) => {
          this.error.set(apiErrorMessage(e));
          this.saving.set(false);
        },
      });
  }

  loadUsers(): void {
    this.usersSvc.list().subscribe({ next: (u) => this.users.set(u), error: (e) => this.notify.error(e) });
  }

  createUser(): void {
    this.userError.set('');
    this.usersSvc.create(this.newUser).subscribe({
      next: () => {
        this.newUser = { name: '', email: '', password: '', role: 'agent' };
        this.notify.ok('Usuario creado.');
        this.loadUsers();
      },
      error: (e) => this.userError.set(apiErrorMessage(e)),
    });
  }

  updateUser(u: CompanyUser, patch: Partial<CompanyUser>): void {
    this.usersSvc.update(u.id, patch).subscribe({ next: () => this.loadUsers(), error: (e) => this.notify.error(e) });
  }

  loadLogs(page: number): void {
    this.http.get<Paginated<AccessLogRow>>('/api/v1/access-logs', { params: { page } }).subscribe({
      next: (r) => {
        this.logs.set(r.data);
        this.logsTotal.set(r.total);
      },
      error: (e) => this.notify.error(e),
    });
  }

  onLogsPage(e: PageEvent): void {
    this.loadLogs(e.pageIndex + 1);
  }
}
