import { Component, OnInit, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatExpansionModule } from '@angular/material/expansion';
import { Subject, debounceTime, switchMap } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ContractDetail, ContractPayload, ContractSchema, ContractsService, FieldDef } from '../../core/contracts.service';
import { PropertiesService, UsersService } from '../../core/resources.service';
import { Property } from '../../core/models';
import { FieldInputComponent } from '../../shared/field-input.component';
import { ROLE_LABELS } from '../../shared/format';

interface PartyRow {
  role: string;
  full_name: string;
  document_type: string | null;
  document_number: string | null;
  kind: string;
}

/**
 * Formulario de carga manual / edición directa de un contrato.
 * Todo lo que se guarda desde acá queda como dato validado por una persona.
 */
@Component({
  selector: 'app-contract-form',
  standalone: true,
  imports: [
    FormsModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule,
    MatAutocompleteModule, MatExpansionModule, FieldInputComponent,
  ],
  template: `
    @if (schema(); as s) {
      <mat-accordion multi>
        <mat-expansion-panel [expanded]="true">
          <mat-expansion-panel-header><mat-panel-title>Partes</mat-panel-title></mat-expansion-panel-header>
          @for (p of parties(); track p; let i = $index) {
            <div class="party-row">
              <mat-form-field class="role">
                <mat-label>Rol</mat-label>
                <mat-select [(ngModel)]="p.role">
                  @for (r of s.party_roles; track r) { <mat-option [value]="r">{{ roleLabels[r] }}</mat-option> }
                </mat-select>
              </mat-form-field>
              <mat-form-field class="name"><mat-label>Nombre</mat-label><input matInput [(ngModel)]="p.full_name" /></mat-form-field>
              <mat-form-field class="doc-type">
                <mat-label>Doc.</mat-label>
                <mat-select [(ngModel)]="p.document_type">
                  @for (t of docTypes; track t) { <mat-option [value]="t">{{ t }}</mat-option> }
                </mat-select>
              </mat-form-field>
              <mat-form-field class="doc"><mat-label>Número</mat-label><input matInput [(ngModel)]="p.document_number" /></mat-form-field>
              <button mat-icon-button (click)="removeParty(i)" aria-label="Quitar parte"><mat-icon>close</mat-icon></button>
            </div>
          }
          <button mat-stroked-button (click)="addParty()"><mat-icon>person_add</mat-icon>Agregar parte</button>
        </mat-expansion-panel>

        <mat-expansion-panel [expanded]="true">
          <mat-expansion-panel-header><mat-panel-title>Inmueble</mat-panel-title></mat-expansion-panel-header>
          <div class="grid-2">
            <mat-form-field>
              <mat-label>Dirección</mat-label>
              <input matInput [(ngModel)]="property.address_line" [matAutocomplete]="auto" (ngModelChange)="onAddress($event)" />
              <mat-autocomplete #auto="matAutocomplete" [displayWith]="displayProp" (optionSelected)="pickProperty($event.option.value)">
                @for (o of propertyOptions(); track o.id) {
                  <mat-option [value]="o">{{ o.address_line }}@if (o.unit) { – {{ o.unit }} } <span class="muted small">(existente)</span></mat-option>
                }
              </mat-autocomplete>
            </mat-form-field>
            <mat-form-field><mat-label>Piso / depto</mat-label><input matInput [(ngModel)]="property.unit" (ngModelChange)="property.id = undefined" /></mat-form-field>
            <mat-form-field><mat-label>Ciudad</mat-label><input matInput [(ngModel)]="property.city" (ngModelChange)="property.id = undefined" /></mat-form-field>
            <mat-form-field><mat-label>Provincia</mat-label><input matInput [(ngModel)]="property.province" (ngModelChange)="property.id = undefined" /></mat-form-field>
          </div>
        </mat-expansion-panel>

        @for (g of groupKeys; track g) {
          <mat-expansion-panel [expanded]="g === 'term' || g === 'rent' || g === 'adjustment'">
            <mat-expansion-panel-header><mat-panel-title>{{ s.groups[g] }}</mat-panel-title></mat-expansion-panel-header>
            <div class="grid-2">
              @for (f of fieldsOf(g); track f.key) {
                <app-field-input [field]="f.key" [def]="f.def" [(value)]="values[f.key]"
                  [currency]="f.key === 'deposit_amount' ? values['deposit_currency'] + '' : values['rent_currency'] + ''" />
              }
            </div>
          </mat-expansion-panel>
        }
      </mat-accordion>

      <div class="grid-2 resp">
        <mat-form-field>
          <mat-label>Responsable</mat-label>
          <mat-select [(ngModel)]="responsibleId">
            <mat-option [value]="null">Sin responsable</mat-option>
            @for (u of users(); track u.id) { <mat-option [value]="u.id">{{ u.name }}</mat-option> }
          </mat-select>
        </mat-form-field>
      </div>

      <div class="actions">
        <ng-content />
        <button mat-flat-button color="primary" (click)="emit()" [disabled]="saving()">{{ submitLabel() }}</button>
      </div>
    }
  `,
  styles: `
    .party-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-start; }
    .party-row .role { width: 150px; }
    .party-row .name { flex: 1; min-width: 180px; }
    .party-row .doc-type { width: 110px; }
    .party-row .doc { width: 160px; }
    mat-form-field { margin-bottom: 6px; }
    .resp { margin-top: 16px; }
    .actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; }
  `,
})
export class ContractFormComponent implements OnInit {
  private contracts = inject(ContractsService);
  private propertiesSvc = inject(PropertiesService);
  private usersSvc = inject(UsersService);

  initial = input<ContractDetail | null>(null);
  saving = input(false);
  submitLabel = input('Guardar');
  submitted = output<ContractPayload>();

  schema = signal<ContractSchema | null>(null);
  users = signal<{ id: number; name: string }[]>([]);
  parties = signal<PartyRow[]>([]);
  propertyOptions = signal<Property[]>([]);
  roleLabels = ROLE_LABELS;
  docTypes = ['DNI', 'CUIT', 'CUIL', 'PASAPORTE', 'otro'];
  groupKeys = ['term', 'rent', 'adjustment', 'deposit', 'termination', 'other'];
  values: Record<string, string | number | null> = {};
  property: { id?: number; address_line: string; unit: string | null; city: string | null; province: string | null } = {
    address_line: '', unit: null, city: null, province: null,
  };
  responsibleId: number | null = null;
  private address$ = new Subject<string>();

  constructor() {
    this.address$
      .pipe(debounceTime(250), switchMap((q) => this.propertiesSvc.list({ q, per_page: 8 })), takeUntilDestroyed())
      .subscribe((r) => this.propertyOptions.set(r.data));
  }

  ngOnInit(): void {
    this.contracts.schema().subscribe((s) => {
      const c = this.initial();
      for (const key of Object.keys(s.fields)) this.values[key] = c?.fields?.[key] ?? null;
      if (!c) {
        this.values['rent_currency'] = 'ARS';
        this.values['adjustment_type'] = 'none';
      }
      this.parties.set(
        c?.parties?.length
          ? c.parties.map((p) => ({ role: p.role, full_name: p.full_name, document_type: p.document_type, document_number: p.document_number, kind: p.kind }))
          : [this.emptyParty('locador'), this.emptyParty('locatario')],
      );
      if (c?.property_detail) {
        const p = c.property_detail;
        this.property = { id: p.id, address_line: p.address_line, unit: p.unit, city: p.city, province: p.province };
      }
      this.responsibleId = c?.responsible_user_id ?? null;
      this.schema.set(s);
    });
    this.usersSvc.options().subscribe((u) => this.users.set(u));
  }

  fieldsOf(group: string): { key: string; def: FieldDef }[] {
    const s = this.schema();
    if (!s) return [];
    return Object.entries(s.fields)
      .filter(([, d]) => d.group === group)
      .map(([key, def]) => ({ key, def }));
  }

  private emptyParty(role: string): PartyRow {
    return { role, full_name: '', document_type: 'DNI', document_number: null, kind: 'person' };
  }

  addParty(): void {
    this.parties.update((p) => [...p, this.emptyParty('garante')]);
  }

  removeParty(i: number): void {
    this.parties.update((p) => p.filter((_, idx) => idx !== i));
  }

  displayProp = (p: Property | string | null): string => (typeof p === "string" ? p : (p?.address_line ?? ""));

  onAddress(v: string): void {
    this.property.id = undefined;
    if (v && v.length >= 3) this.address$.next(v);
  }

  pickProperty(p: Property): void {
    this.property = { id: p.id, address_line: p.address_line, unit: p.unit, city: p.city, province: p.province };
  }

  emit(): void {
    const fields: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(this.values)) fields[k] = v === '' ? null : v;
    const parties = this.parties()
      .filter((p) => p.full_name.trim())
      .map((p) => ({ ...p, document_type: p.document_number ? p.document_type : null, document_number: p.document_number || null }));
    const property = this.property.id
      ? { id: this.property.id }
      : this.property.address_line.trim()
        ? { ...this.property }
        : null;
    this.submitted.emit({ fields, parties, property, responsible_user_id: this.responsibleId });
  }
}
