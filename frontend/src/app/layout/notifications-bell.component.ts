import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { MatBadgeModule } from '@angular/material/badge';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatMenuModule } from '@angular/material/menu';
import { Subscription, switchMap, timer } from 'rxjs';
import { ActivityService, AppNotification } from '../core/activity.service';
import { DateArPipe } from '../shared/pipes';

/** Campana de notificaciones internas (se actualiza cada minuto). */
@Component({
  selector: 'app-notifications-bell',
  standalone: true,
  imports: [MatBadgeModule, MatButtonModule, MatIconModule, MatMenuModule, DateArPipe],
  template: `
    <button mat-icon-button [matMenuTriggerFor]="menu" aria-label="Notificaciones">
      <mat-icon [matBadge]="activity.unread() || null" matBadgeColor="warn" matBadgeSize="small" aria-hidden="false">notifications</mat-icon>
    </button>
    <mat-menu #menu="matMenu" class="notif-menu" xPosition="before">
      <div class="head" (click)="$event.stopPropagation()" (keydown.enter)="$event.stopPropagation()" tabindex="-1">
        <strong>Notificaciones</strong>
        @if (activity.unread()) { <button mat-button (click)="markAll()">Marcar todas como leídas</button> }
      </div>
      @for (n of items(); track n.id) {
        <button mat-menu-item (click)="open(n)" [class.unread]="!n.read">
          <div class="n-title">{{ n.data.type_label }} · {{ n.data.due_date | dateAr }}@if (n.data.late) { · atrasado }</div>
          <div class="n-sub">{{ n.data.title }}</div>
        </button>
      } @empty {
        <div class="empty-n">No tenés notificaciones.</div>
      }
    </mat-menu>
  `,
  styles: `
    .head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 4px 12px; min-width: 300px; }
    .n-title { font-size: 13px; font-weight: 500; line-height: 1.3; }
    .n-sub { font-size: 12px; color: var(--muted); white-space: normal; line-height: 1.3; }
    .unread { background: #e8eaf6; }
    .empty-n { padding: 16px; color: var(--muted); font-size: 13px; }
    ::ng-deep .notif-menu .mat-mdc-menu-item { height: auto; min-height: 56px; padding-top: 6px; padding-bottom: 6px; }
    ::ng-deep .notif-menu { max-width: 380px !important; }
  `,
})
export class NotificationsBellComponent implements OnInit, OnDestroy {
  activity = inject(ActivityService);
  private router = inject(Router);
  items = signal<AppNotification[]>([]);
  private sub?: Subscription;

  ngOnInit(): void {
    this.sub = timer(0, 60000)
      .pipe(switchMap(() => this.activity.notifications()))
      .subscribe({ next: (n) => this.items.set(n), error: () => undefined });
  }

  ngOnDestroy(): void {
    this.sub?.unsubscribe();
  }

  open(n: AppNotification): void {
    if (!n.read) this.activity.markRead([n.id]).subscribe();
    this.items.update((list) => list.map((x) => (x.id === n.id ? { ...x, read: true } : x)));
    this.router.navigate(['/contratos', n.data.contract_id]);
  }

  markAll(): void {
    this.activity.markRead().subscribe(() => this.items.update((list) => list.map((x) => ({ ...x, read: true }))));
  }
}
