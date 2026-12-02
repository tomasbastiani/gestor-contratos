import { Component, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';

@Component({
  selector: 'app-root',
  standalone: true,
  template: `<h1>Gestor de Contratos</h1><p>API: {{ status() }}</p>`,
})
export class AppComponent {
  private http = inject(HttpClient);
  status = signal('consultando…');

  constructor() {
    this.http.get<{ status: string }>('/api/v1/health').subscribe({
      next: (r) => this.status.set(r.status),
      error: () => this.status.set('sin conexión'),
    });
  }
}
