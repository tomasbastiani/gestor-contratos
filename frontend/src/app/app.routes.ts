import { Routes } from '@angular/router';
import { authGuard, guestGuard } from './core/guards';
import { ShellComponent } from './layout/shell.component';
import { LoginComponent } from './pages/auth/login.component';
import { RegisterComponent } from './pages/auth/register.component';

export const routes: Routes = [
  { path: 'login', component: LoginComponent, canActivate: [guestGuard], title: 'Ingresar · Gestor de Contratos' },
  { path: 'registro', component: RegisterComponent, canActivate: [guestGuard], title: 'Registro · Gestor de Contratos' },
  {
    path: '',
    component: ShellComponent,
    canActivate: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'inmuebles' },
      {
        path: 'inmuebles',
        title: 'Inmuebles',
        loadComponent: () => import('./pages/properties/properties.component').then((m) => m.PropertiesComponent),
      },
      {
        path: 'personas',
        title: 'Personas',
        loadComponent: () => import('./pages/parties/parties.component').then((m) => m.PartiesComponent),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
