import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { MatDialog } from '@angular/material/dialog';
import { Router } from '@angular/router';
import { Observable, map } from 'rxjs';
import { ContractDetail, ContractsService } from '../../core/contracts.service';
import { NotifyService } from '../../shared/notify.service';
import { AdjustmentDialogComponent } from './adjustment-dialog.component';

/** Acciones de contrato que abren diálogos (ajustes, renovaciones, adendas). */
@Injectable({ providedIn: 'root' })
export class ContractActionsService {
  private dialog = inject(MatDialog);
  private http = inject(HttpClient);
  private router = inject(Router);
  private notify = inject(NotifyService);
  private contracts = inject(ContractsService);

  /** Abre "Registrar ajuste"; devuelve el contrato actualizado o null. */
  adjust(c: ContractDetail): Observable<ContractDetail | null> {
    return this.dialog.open(AdjustmentDialogComponent, { data: c, width: '560px', maxWidth: '95vw' }).afterClosed();
  }

  /** Abre "Registrar ajuste" a partir del id (dashboard, agenda). */
  adjustById(id: number, done?: () => void): void {
    this.contracts.get(id).subscribe({
      next: (c) =>
        this.adjust(c).subscribe((r) => {
          if (r) {
            this.notify.ok('Ajuste registrado.');
            done?.();
          }
        }),
      error: (e) => this.notify.error(e),
    });
  }

  renew(id: number): void {
    if (!confirm('¿Crear la renovación? Se copian los datos del contrato y se proponen las nuevas fechas para validar.')) return;
    this.http.post<{ data: ContractDetail }>(`/api/v1/contracts/${id}/renew`, {}).pipe(map((r) => r.data)).subscribe({
      next: (c) => {
        this.notify.ok('Renovación creada. Validá las fechas y activala.');
        this.router.navigate(['/contratos', c.id, 'validar']);
      },
      error: (e) => this.notify.error(e),
    });
  }

  uploadAddendum(id: number): void {
    this.router.navigate(['/carga'], { queryParams: { adenda: id } });
  }
}
