import { Component, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { ContractPayload, ContractsService } from '../../core/contracts.service';
import { NotifyService } from '../../shared/notify.service';
import { apiErrorMessage } from '../../shared/errors';
import { ContractFormComponent } from './contract-form.component';

@Component({
  selector: 'app-contract-new',
  standalone: true,
  imports: [RouterLink, MatButtonModule, ContractFormComponent],
  template: `
    <div class="page narrow">
      <div class="page-header">
        <h1>Alta manual de contrato</h1>
        <a mat-button routerLink="/contratos">Volver</a>
      </div>
      <p class="muted">Los datos que cargues acá quedan validados por vos. Después podés adjuntar el PDF y activar el contrato.</p>
      @if (error()) { <div class="error-box">{{ error() }}</div> }
      <app-contract-form [saving]="saving()" submitLabel="Crear contrato" (submitted)="save($event)" />
    </div>
  `,
  styles: `.narrow { max-width: 1000px; }`,
})
export class ContractNewComponent {
  private svc = inject(ContractsService);
  private router = inject(Router);
  private notify = inject(NotifyService);
  saving = signal(false);
  error = signal('');

  save(payload: ContractPayload): void {
    this.saving.set(true);
    this.error.set('');
    this.svc.create(payload).subscribe({
      next: (c) => {
        this.notify.ok('Contrato creado.');
        this.router.navigate(['/contratos', c.id]);
      },
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.saving.set(false);
      },
    });
  }
}
