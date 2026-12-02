import { Component, OnInit, inject, signal } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialogModule } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ContractsService } from '../../core/contracts.service';
import { DateArPipe, LabelPipe } from '../../shared/pipes';
import { EVENT_LABELS } from '../../shared/format';

/** Confirma la activación mostrando los eventos que se van a generar. */
@Component({
  selector: 'app-activate-dialog',
  standalone: true,
  imports: [MatDialogModule, MatButtonModule, MatProgressBarModule, DateArPipe, LabelPipe],
  template: `
    <h2 mat-dialog-title>{{ data.addendum ? 'Aplicar adenda' : 'Activar contrato' }}</h2>
    <mat-dialog-content>
      @if (data.addendum) {
        <p>Los cambios validados de la adenda se aplicarán al contrato original y se recalcularán sus eventos.</p>
      } @else {
        <p>Al activarlo, el contrato empieza a generar avisos. Se van a crear estos eventos:</p>
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        @if (!loading() && events().length === 0) { <p class="muted">No hay eventos para generar con los datos validados.</p> }
        <ul class="events">
          @for (e of events(); track $index) {
            <li><strong>{{ e.due_date | dateAr }}</strong> · {{ e.type | label: labels }} — {{ e.title }}</li>
          }
        </ul>
      }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button [mat-dialog-close]="false">Cancelar</button>
      <button mat-flat-button color="primary" [mat-dialog-close]="true">{{ data.addendum ? 'Aplicar adenda' : 'Activar' }}</button>
    </mat-dialog-actions>
  `,
  styles: `.events { max-height: 50vh; overflow: auto; padding-left: 18px; font-size: 13px; } .events li { margin-bottom: 4px; }`,
})
export class ActivateDialogComponent implements OnInit {
  data = inject<{ id: number; addendum: boolean }>(MAT_DIALOG_DATA);
  private svc = inject(ContractsService);
  labels = EVENT_LABELS;
  loading = signal(true);
  events = signal<{ type: string; due_date: string; title: string }[]>([]);

  ngOnInit(): void {
    if (this.data.addendum) {
      this.loading.set(false);
      return;
    }
    this.svc.activationPreview(this.data.id).subscribe({
      next: (e) => {
        this.events.set(e);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }
}
