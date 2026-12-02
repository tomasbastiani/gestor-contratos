import { Injectable, inject } from '@angular/core';
import { MatDialog } from '@angular/material/dialog';
import { Observable, filter, switchMap } from 'rxjs';
import { ActivityService, AgendaEvent } from '../core/activity.service';
import { EventDoneDialogComponent } from './event-done-dialog.component';

@Injectable({ providedIn: 'root' })
export class EventActionsService {
  private dialog = inject(MatDialog);
  private activity = inject(ActivityService);

  /** Marca hecho/descartado pidiendo una nota. Emite el evento actualizado. */
  close(e: AgendaEvent, status: 'done' | 'dismissed'): Observable<AgendaEvent> {
    return this.dialog
      .open(EventDoneDialogComponent, { data: { status, title: e.title }, width: '460px' })
      .afterClosed()
      .pipe(
        filter((r): r is { notes: string } => !!r),
        switchMap((r) => this.activity.updateEvent(e.id, status, r.notes || null)),
      );
  }
}
