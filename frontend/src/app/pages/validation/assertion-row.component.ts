import { Component, computed, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { AssertionItem, FieldDef } from '../../core/contracts.service';
import { FieldInputComponent } from '../../shared/field-input.component';
import { ROLE_LABELS } from '../../shared/format';

export interface ReviewEvent {
  assertion: AssertionItem;
  status: 'validated' | 'corrected' | 'rejected';
  value?: unknown;
}

type PartyValue = { role: string; full_name: string; document_type: string | null; document_number: string | null; kind?: string };
type PropertyValue = { address_line: string; unit: string | null; city: string | null; province: string | null };

/** Fila de un dato extraído: valor, confianza, cita y acciones. */
@Component({
  selector: 'app-assertion-row',
  standalone: true,
  imports: [FormsModule, MatButtonModule, MatIconModule, MatTooltipModule, MatFormFieldModule, MatInputModule, MatSelectModule, FieldInputComponent],
  template: `
    <div class="row-wrap" [class.accepted]="accepted()" [class.rejected]="a.status === 'rejected'">
      <div class="head">
        <div class="label">
          @if (critical()) { <mat-icon class="crit" matTooltip="Campo crítico">priority_high</mat-icon> }
          {{ a.label }}
        </div>
        <span class="chip {{ confClass() }}" matTooltip="Confianza de la extracción">{{ pct() }}</span>
        @if (a.status !== 'suggested') {
          <span class="chip {{ a.status === 'rejected' ? 'bad' : 'ok' }}">{{ statusLabel() }}</span>
        }
      </div>

      @if (!editing()) {
        <div class="value">{{ a.value_display || 'No informado' }}</div>
      } @else {
        <div class="editor">
          @if (kind() === 'field' && def()) {
            <app-field-input [field]="a.field" [def]="def()!" [(value)]="editValue" [currency]="currency()" />
          } @else if (kind() === 'party') {
            <div class="grid-2">
              <mat-form-field><mat-label>Rol</mat-label>
                <mat-select [(ngModel)]="party.role">@for (r of roles; track r) { <mat-option [value]="r">{{ roleLabels[r] }}</mat-option> }</mat-select>
              </mat-form-field>
              <mat-form-field><mat-label>Nombre</mat-label><input matInput [(ngModel)]="party.full_name" /></mat-form-field>
              <mat-form-field><mat-label>Tipo de documento</mat-label>
                <mat-select [(ngModel)]="party.document_type">@for (t of docTypes; track t) { <mat-option [value]="t">{{ t }}</mat-option> }</mat-select>
              </mat-form-field>
              <mat-form-field><mat-label>Número</mat-label><input matInput [(ngModel)]="party.document_number" /></mat-form-field>
            </div>
          } @else {
            <div class="grid-2">
              <mat-form-field><mat-label>Dirección</mat-label><input matInput [(ngModel)]="prop.address_line" /></mat-form-field>
              <mat-form-field><mat-label>Piso / depto</mat-label><input matInput [(ngModel)]="prop.unit" /></mat-form-field>
              <mat-form-field><mat-label>Ciudad</mat-label><input matInput [(ngModel)]="prop.city" /></mat-form-field>
              <mat-form-field><mat-label>Provincia</mat-label><input matInput [(ngModel)]="prop.province" /></mat-form-field>
            </div>
          }
          <div class="edit-actions">
            <button mat-button (click)="editing.set(false)">Cancelar</button>
            <button mat-flat-button color="primary" (click)="saveCorrection()">Guardar corrección</button>
          </div>
        </div>
      }

      @if (a.quote) {
        <button type="button" class="quote" (click)="quote.emit(a)" matTooltip="Ver la cita en el PDF">
          <mat-icon>format_quote</mat-icon>
          <span>“{{ a.quote }}” <span class="muted">· pág. {{ a.page_number }}</span></span>
        </button>
        @if (!a.quote_verified && a.source !== 'user') {
          <div class="cite-warn">
            <mat-icon>warning</mat-icon>
            {{ scanned() ? 'Documento escaneado: verificar visualmente.' : 'Cita no encontrada en el documento: revisar con atención.' }}
          </div>
        }
      } @else if (a.source !== 'user') {
        <div class="cite-warn"><mat-icon>warning</mat-icon> Sin cita: verificá el valor en el documento.</div>
      }

      @if (!editing() && !readonly()) {
        <div class="actions">
          @if (a.status !== 'validated' || a.source === 'user') {
            <button mat-stroked-button class="ok-btn" (click)="review.emit({ assertion: a, status: 'validated' })" [disabled]="a.status === 'validated'">
              <mat-icon>check</mat-icon>Validar
            </button>
          }
          <button mat-stroked-button (click)="startEdit()"><mat-icon>edit</mat-icon>Corregir</button>
          @if (kind() === 'field') {
            <button mat-button (click)="review.emit({ assertion: a, status: a.value === null ? 'validated' : 'corrected', value: null })"
              matTooltip="Marca el dato como no informado en el contrato">No figura en el contrato</button>
          } @else {
            <button mat-button (click)="review.emit({ assertion: a, status: 'rejected' })" [disabled]="a.status === 'rejected'">Descartar</button>
          }
        </div>
      }
    </div>
  `,
  styles: `
    .row-wrap { border: 1px solid var(--border); border-left: 4px solid #ffb300; border-radius: 6px; padding: 10px 12px; margin-bottom: 8px; background: #fff; }
    .row-wrap.accepted { border-left-color: var(--ok); }
    .row-wrap.rejected { border-left-color: #bdbdbd; opacity: .7; }
    .head { display: flex; align-items: center; gap: 6px; }
    .label { flex: 1; font-size: 12px; color: var(--muted); display: flex; align-items: center; gap: 2px; }
    .crit { font-size: 16px; width: 16px; height: 16px; color: var(--bad); }
    .value { font-size: 15px; margin: 4px 0; white-space: pre-wrap; word-break: break-word; }
    .quote { display: flex; gap: 6px; align-items: flex-start; width: 100%; border: 0; background: #f5f5ff; border-radius: 4px; padding: 6px 8px; font-size: 12px; color: #303f9f; cursor: pointer; text-align: left; font-family: inherit; }
    .quote mat-icon { font-size: 16px; width: 16px; height: 16px; flex: none; }
    .quote:hover { background: #e8eaf6; }
    .cite-warn { display: flex; align-items: center; gap: 4px; font-size: 12px; color: var(--warn); margin-top: 4px; }
    .cite-warn mat-icon { font-size: 16px; width: 16px; height: 16px; }
    .actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .ok-btn { color: var(--ok); }
    .editor { margin-top: 6px; }
    .edit-actions { display: flex; gap: 6px; justify-content: flex-end; }
  `,
})
export class AssertionRowComponent {
  assertion = input.required<AssertionItem>();
  def = input<FieldDef | null>(null);
  critical = input(false);
  scanned = input(false);
  readonly = input(false);
  currency = input<string | null>('ARS');
  review = output<ReviewEvent>();
  quote = output<AssertionItem>();

  get a(): AssertionItem {
    return this.assertion();
  }

  editing = signal(false);
  editValue: string | number | null = null;
  party: PartyValue = { role: 'locador', full_name: '', document_type: 'DNI', document_number: null };
  prop: PropertyValue = { address_line: '', unit: null, city: null, province: null };
  roles = ['locador', 'locatario', 'garante', 'apoderado', 'administrador'];
  roleLabels = ROLE_LABELS;
  docTypes = ['DNI', 'CUIT', 'CUIL', 'PASAPORTE', 'otro'];

  kind = computed(() => {
    const f = this.assertion().field;
    return f.startsWith('parties[') ? 'party' : f === 'property' ? 'property' : 'field';
  });
  accepted = computed(() => ['validated', 'corrected'].includes(this.assertion().status));
  pct = computed(() => `${Math.round(+this.assertion().confidence * 100)} %`);
  confClass = computed(() => {
    const n = +this.assertion().confidence;
    return n >= 0.85 ? 'ok' : n >= 0.5 ? 'warn' : 'bad';
  });
  statusLabel = computed(() => ({ validated: 'Validado', corrected: 'Corregido', rejected: 'Descartado', suggested: 'Sugerido' })[this.assertion().status]);

  startEdit(): void {
    const v = this.assertion().value;
    if (this.kind() === 'party') {
      this.party = { ...(v as PartyValue) };
    } else if (this.kind() === 'property') {
      this.prop = { ...(v as PropertyValue) };
    } else {
      this.editValue = (v as string | number | null) ?? null;
    }
    this.editing.set(true);
  }

  saveCorrection(): void {
    const value = this.kind() === 'party' ? this.party : this.kind() === 'property' ? this.prop : this.editValue;
    this.review.emit({ assertion: this.assertion(), status: 'corrected', value });
    this.editing.set(false);
  }
}
