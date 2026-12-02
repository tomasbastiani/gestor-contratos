import { Component, inject, signal } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { ContractDetail, ContractPayload, ContractsService } from '../../core/contracts.service';
import { apiErrorMessage } from '../../shared/errors';
import { ContractFormComponent } from './contract-form.component';

@Component({
  selector: 'app-contract-edit-dialog',
  standalone: true,
  imports: [MatDialogModule, MatButtonModule, ContractFormComponent],
  template: `
    <h2 mat-dialog-title>Editar datos del contrato</h2>
    <mat-dialog-content>
      <p class="muted small">Los cambios quedan registrados como datos validados por vos. Si el contrato está activo, se recalculan los eventos.</p>
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      <app-contract-form [initial]="data" [saving]="saving()" (submitted)="save($event)">
        <button mat-button mat-dialog-close>Cancelar</button>
      </app-contract-form>
    </mat-dialog-content>
  `,
})
export class ContractEditDialogComponent {
  data = inject<ContractDetail>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<ContractEditDialogComponent>);
  private svc = inject(ContractsService);
  saving = signal(false);
  error = signal('');

  save(payload: ContractPayload): void {
    this.saving.set(true);
    this.svc.update(this.data.id, payload).subscribe({
      next: (c) => this.ref.close(c),
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.saving.set(false);
      },
    });
  }
}
