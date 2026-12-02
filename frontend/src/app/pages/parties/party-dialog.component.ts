import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { Party } from '../../core/models';
import { PartiesService } from '../../core/resources.service';
import { apiErrorMessage } from '../../shared/errors';

@Component({
  selector: 'app-party-dialog',
  standalone: true,
  imports: [ReactiveFormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>{{ data?.id ? 'Editar persona' : 'Nueva persona o empresa' }}</h2>
    <mat-dialog-content>
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      <form [formGroup]="form" class="grid-2">
        <mat-form-field>
          <mat-label>Tipo</mat-label>
          <mat-select formControlName="kind">
            <mat-option value="person">Persona</mat-option>
            <mat-option value="company">Empresa</mat-option>
          </mat-select>
        </mat-form-field>
        <mat-form-field><mat-label>Nombre completo / razón social</mat-label><input matInput formControlName="full_name" /></mat-form-field>
        <mat-form-field>
          <mat-label>Tipo de documento</mat-label>
          <mat-select formControlName="document_type">
            <mat-option [value]="null">—</mat-option>
            @for (t of docTypes; track t) { <mat-option [value]="t">{{ t }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field><mat-label>Número de documento</mat-label><input matInput formControlName="document_number" /></mat-form-field>
        <mat-form-field><mat-label>Email</mat-label><input matInput type="email" formControlName="email" /></mat-form-field>
        <mat-form-field><mat-label>Teléfono</mat-label><input matInput formControlName="phone" /></mat-form-field>
        <mat-form-field class="full"><mat-label>Domicilio</mat-label><input matInput formControlName="address" /></mat-form-field>
        <mat-form-field class="full"><mat-label>Notas</mat-label><textarea matInput rows="2" formControlName="notes"></textarea></mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="form.invalid || saving()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: `mat-form-field { margin-bottom: 8px; }`,
})
export class PartyDialogComponent {
  data = inject<Party | null>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<PartyDialogComponent>);
  private svc = inject(PartiesService);
  private fb = inject(FormBuilder);
  docTypes = ['DNI', 'CUIT', 'CUIL', 'PASAPORTE', 'otro'];
  saving = signal(false);
  error = signal('');

  form = this.fb.group({
    kind: [this.data?.kind ?? 'person', Validators.required],
    full_name: [this.data?.full_name ?? '', Validators.required],
    document_type: [this.data?.document_type ?? 'DNI'],
    document_number: [this.data?.document_number ?? ''],
    email: [this.data?.email ?? '', Validators.email],
    phone: [this.data?.phone ?? ''],
    address: [this.data?.address ?? ''],
    notes: [this.data?.notes ?? ''],
  });

  save(): void {
    this.saving.set(true);
    const raw = this.form.getRawValue();
    const body = { ...raw, document_number: raw.document_number || null, document_type: raw.document_number ? raw.document_type : null } as Partial<Party>;
    const req = this.data?.id ? this.svc.update(this.data.id, body) : this.svc.create(body);
    req.subscribe({
      next: (p) => this.ref.close(p),
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.saving.set(false);
      },
    });
  }
}
