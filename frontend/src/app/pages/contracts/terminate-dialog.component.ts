import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { ContractsService } from '../../core/contracts.service';
import { apiErrorMessage } from '../../shared/errors';
import { toIsoDate } from '../../shared/format';

@Component({
  selector: 'app-terminate-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatDatepickerModule],
  template: `
    <h2 mat-dialog-title>Registrar rescisión</h2>
    <mat-dialog-content>
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      <mat-form-field class="full">
        <mat-label>Fecha de rescisión</mat-label>
        <input matInput [matDatepicker]="dp" [(ngModel)]="date" placeholder="dd/mm/aaaa" />
        <mat-datepicker-toggle matIconSuffix [for]="dp" />
        <mat-datepicker #dp />
      </mat-form-field>
      <mat-form-field class="full">
        <mat-label>Motivo</mat-label>
        <textarea matInput rows="3" [(ngModel)]="reason"></textarea>
      </mat-form-field>
      <p class="muted small">Los avisos pendientes del contrato se descartan (salvo la devolución del depósito).</p>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="warn" (click)="save()" [disabled]="!date || !reason.trim() || saving()">Registrar rescisión</button>
    </mat-dialog-actions>
  `,
})
export class TerminateDialogComponent {
  private id = inject<number>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<TerminateDialogComponent>);
  private svc = inject(ContractsService);
  date: Date | null = new Date();
  reason = '';
  saving = signal(false);
  error = signal('');

  save(): void {
    this.saving.set(true);
    this.svc.terminate(this.id, toIsoDate(this.date)!, this.reason).subscribe({
      next: (c) => this.ref.close(c),
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.saving.set(false);
      },
    });
  }
}
