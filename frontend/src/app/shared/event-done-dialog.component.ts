import { Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

/** Pide una nota opcional al marcar un evento como hecho o descartado. */
@Component({
  selector: 'app-event-done-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule],
  template: `
    <h2 mat-dialog-title>{{ data.status === 'done' ? 'Marcar como hecho' : 'Descartar evento' }}</h2>
    <mat-dialog-content>
      <p class="muted">{{ data.title }}</p>
      <mat-form-field class="full"><mat-label>Nota (opcional)</mat-label><textarea matInput rows="3" [(ngModel)]="notes"></textarea></mat-form-field>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button [mat-dialog-close]="null">Cancelar</button>
      <button mat-flat-button color="primary" [mat-dialog-close]="{ notes: notes }">{{ data.status === 'done' ? 'Marcar hecho' : 'Descartar' }}</button>
    </mat-dialog-actions>
  `,
})
export class EventDoneDialogComponent {
  data = inject<{ status: string; title: string }>(MAT_DIALOG_DATA);
  notes = '';
}
