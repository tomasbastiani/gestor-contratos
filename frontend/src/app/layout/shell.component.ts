import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { BreakpointObserver } from '@angular/cdk/layout';
import { toSignal } from '@angular/core/rxjs-interop';
import { map } from 'rxjs';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatToolbarModule } from '@angular/material/toolbar';
import { MatListModule } from '@angular/material/list';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatMenuModule } from '@angular/material/menu';
import { AuthService } from '../core/auth.service';
import { NotificationsBellComponent } from './notifications-bell.component';
import { LEGAL_NOTICE } from '../shared/legal';

interface NavItem {
  path: string;
  label: string;
  icon: string;
  owner?: boolean;
}

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [
    RouterOutlet, RouterLink, RouterLinkActive, MatSidenavModule, MatToolbarModule, MatListModule,
    MatIconModule, MatButtonModule, MatMenuModule, NotificationsBellComponent,
  ],
  template: `
    <mat-sidenav-container class="container">
      <mat-sidenav #nav [mode]="isMobile() ? 'over' : 'side'" [opened]="!isMobile()" class="sidenav">
        <div class="brand">
          <mat-icon>description</mat-icon>
          <div>
            <div class="brand-name">Gestor de Contratos</div>
            <div class="brand-company">{{ auth.user()?.company?.name }}</div>
          </div>
        </div>
        <mat-nav-list>
          @for (item of visibleItems(); track item.path) {
            <a mat-list-item [routerLink]="item.path" routerLinkActive="active-link"
               [routerLinkActiveOptions]="{ exact: item.path === '/' }"
               (click)="isMobile() && nav.close()">
              <mat-icon matListItemIcon>{{ item.icon }}</mat-icon>
              <span matListItemTitle>{{ item.label }}</span>
            </a>
          }
        </mat-nav-list>
      </mat-sidenav>
      <mat-sidenav-content class="content">
        <mat-toolbar color="primary" class="toolbar">
          @if (isMobile()) {
            <button mat-icon-button (click)="nav.toggle()" aria-label="Menú"><mat-icon>menu</mat-icon></button>
          }
          <span class="spacer"></span>
          <a mat-icon-button routerLink="/buscar" aria-label="Buscar"><mat-icon>search</mat-icon></a>
          <app-notifications-bell />
          <button mat-button [matMenuTriggerFor]="userMenu">
            <mat-icon>account_circle</mat-icon>
            <span class="user-name">{{ auth.user()?.name }}</span>
          </button>
          <mat-menu #userMenu="matMenu">
            <div class="menu-info">{{ auth.user()?.email }} · {{ auth.isOwner() ? 'Dueño/a' : 'Operador/a' }}</div>
            <button mat-menu-item (click)="auth.logout()"><mat-icon>logout</mat-icon>Cerrar sesión</button>
          </mat-menu>
        </mat-toolbar>
        <main class="main">
          <router-outlet />
        </main>
        <footer class="legal">{{ legal }}</footer>
      </mat-sidenav-content>
    </mat-sidenav-container>
  `,
  styles: `
    .container { height: 100vh; }
    .sidenav { width: 240px; border-right: 1px solid var(--border); }
    .brand { display: flex; gap: 10px; align-items: center; padding: 16px; border-bottom: 1px solid var(--border); color: #283593; }
    .brand-name { font-weight: 600; }
    .brand-company { font-size: 12px; color: var(--muted); }
    .active-link { background: #e8eaf6 !important; }
    .toolbar { position: sticky; top: 0; z-index: 5; }
    .user-name { margin-left: 6px; }
    .content { display: flex; flex-direction: column; min-height: 100%; }
    .main { flex: 1; }
    .legal { font-size: 12px; color: var(--muted); text-align: center; padding: 12px 16px; border-top: 1px solid var(--border); background: #fff; }
    .menu-info { padding: 8px 16px; font-size: 12px; color: var(--muted); }
    @media (max-width: 600px) { .user-name { display: none; } }
  `,
})
export class ShellComponent {
  auth = inject(AuthService);
  legal = LEGAL_NOTICE;
  private bp = inject(BreakpointObserver);
  isMobile = toSignal(this.bp.observe('(max-width: 900px)').pipe(map((r) => r.matches)), { initialValue: false });

  private items = signal<NavItem[]>([
    { path: '/', label: 'Tablero', icon: 'dashboard' },
    { path: '/contratos', label: 'Contratos', icon: 'article' },
    { path: '/carga', label: 'Cargar contratos', icon: 'upload_file' },
    { path: '/agenda', label: 'Agenda', icon: 'event' },
    { path: '/buscar', label: 'Búsqueda', icon: 'search' },
    { path: '/inmuebles', label: 'Inmuebles', icon: 'home_work' },
    { path: '/personas', label: 'Personas', icon: 'people' },
    { path: '/configuracion', label: 'Configuración', icon: 'settings', owner: true },
  ]);

  visibleItems = computed(() => this.items().filter((i) => !i.owner || this.auth.isOwner()));
}
