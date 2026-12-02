import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { Property } from '../../core/models';
import { PropertiesService } from '../../core/resources.service';
import { apiErrorMessage } from '../../shared/errors';
import { TYPE_LABELS } from '../../shared/format';

@Component({
  selector: 'app-property-dialog',
  standalone: true,
  imports: [ReactiveFormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>{{ data?.id ? 'Editar inmueble' : 'Nuevo inmueble' }}</h2>
    <mat-dialog-content>
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      <form [formGroup]="form" class="grid-2">
        <mat-form-field>
          <mat-label>Tipo</mat-label>
          <mat-select formControlName="type">
            @for (t of types; track t) { <mat-option [value]="t">{{ typeLabels[t] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field><mat-label>Dirección</mat-label><input matInput formControlName="address_line" /></mat-form-field>
        <mat-form-field><mat-label>Piso / depto</mat-label><input matInput formControlName="unit" /></mat-form-field>
        <mat-form-field><mat-label>Ciudad</mat-label><input matInput formControlName="city" /></mat-form-field>
        <mat-form-field><mat-label>Provincia</mat-label><input matInput formControlName="province" /></mat-form-field>
        <mat-form-field><mat-label>Código postal</mat-label><input matInput formControlName="postal_code" /></mat-form-field>
        <mat-form-field class="full"><mat-label>Notas</mat-label><textarea matInput rows="3" formControlName="notes"></textarea></mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="form.invalid || saving()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: `mat-form-field { margin-bottom: 8px; }`,
})
export class PropertyDialogComponent {
  data = inject<Property | null>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<PropertyDialogComponent>);
  private svc = inject(PropertiesService);
  private fb = inject(FormBuilder);
  types = ['vivienda', 'comercial', 'cochera', 'oficina', 'otro'];
  typeLabels = TYPE_LABELS;
  saving = signal(false);
  error = signal('');

  form = this.fb.group({
    type: [this.data?.type ?? 'vivienda', Validators.required],
    address_line: [this.data?.address_line ?? '', Validators.required],
    unit: [this.data?.unit ?? ''],
    city: [this.data?.city ?? ''],
    province: [this.data?.province ?? ''],
    postal_code: [this.data?.postal_code ?? ''],
    notes: [this.data?.notes ?? ''],
  });

  save(): void {
    this.saving.set(true);
    const body = this.form.getRawValue() as Partial<Property>;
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
