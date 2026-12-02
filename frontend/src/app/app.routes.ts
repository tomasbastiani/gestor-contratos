import { Routes } from '@angular/router';
import { authGuard, guestGuard, ownerGuard } from './core/guards';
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
      {
        path: '',
        pathMatch: 'full',
        title: 'Tablero',
        loadComponent: () => import('./pages/dashboard/dashboard.component').then((m) => m.DashboardComponent),
      },
      {
        path: 'agenda',
        title: 'Agenda',
        loadComponent: () => import('./pages/agenda/agenda.component').then((m) => m.AgendaComponent),
      },
      {
        path: 'buscar',
        title: 'Búsqueda',
        loadComponent: () => import('./pages/search/search.component').then((m) => m.SearchComponent),
      },
      {
        path: 'contratos',
        title: 'Contratos',
        loadComponent: () => import('./pages/contracts/contracts-list.component').then((m) => m.ContractsListComponent),
      },
      {
        path: 'contratos/nuevo',
        title: 'Alta manual',
        loadComponent: () => import('./pages/contracts/contract-new.component').then((m) => m.ContractNewComponent),
      },
      {
        path: 'contratos/:id/validar',
        title: 'Validar contrato',
        loadComponent: () => import('./pages/validation/validation.component').then((m) => m.ValidationComponent),
      },
      {
        path: 'contratos/:id',
        title: 'Contrato',
        loadComponent: () => import('./pages/contracts/contract-detail.component').then((m) => m.ContractDetailComponent),
      },
      {
        path: 'carga',
        title: 'Cargar contratos',
        loadComponent: () => import('./pages/upload/upload.component').then((m) => m.UploadComponent),
      },
      {
        path: 'configuracion',
        title: 'Configuración',
        canActivate: [ownerGuard],
        loadComponent: () => import('./pages/settings/settings.component').then((m) => m.SettingsComponent),
      },
      {
        path: 'importar',
        title: 'Importar CSV',
        canActivate: [ownerGuard],
        loadComponent: () => import('./pages/csv-import/csv-import.component').then((m) => m.CsvImportComponent),
      },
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
