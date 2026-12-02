import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { User } from './models';

const TOKEN_KEY = 'gc_token';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private http = inject(HttpClient);
  private router = inject(Router);

  readonly user = signal<User | null>(null);
  readonly isOwner = computed(() => this.user()?.role === 'owner');

  get token(): string | null {
    try {
      return localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  }

  private setToken(token: string | null): void {
    try {
      if (token) localStorage.setItem(TOKEN_KEY, token);
      else localStorage.removeItem(TOKEN_KEY);
    } catch {
      /* almacenamiento no disponible */
    }
  }

  login(email: string, password: string): Observable<{ token: string; user: User }> {
    return this.http
      .post<{ token: string; user: User }>('/api/v1/auth/login', { email, password })
      .pipe(tap((r) => this.onAuth(r)));
  }

  register(payload: Record<string, unknown>): Observable<{ token: string; user: User }> {
    return this.http
      .post<{ token: string; user: User }>('/api/v1/auth/register', payload)
      .pipe(tap((r) => this.onAuth(r)));
  }

  /** Carga el usuario actual si hay token (usado por el guard). */
  loadMe(): Observable<{ user: User }> {
    return this.http.get<{ user: User }>('/api/v1/auth/me').pipe(tap((r) => this.user.set(r.user)));
  }

  logout(): void {
    const done = () => {
      this.clear();
      this.router.navigate(['/login']);
    };
    if (this.token) {
      this.http.post('/api/v1/auth/logout', {}).subscribe({ next: done, error: done });
    } else {
      done();
    }
  }

  clear(): void {
    this.setToken(null);
    this.user.set(null);
  }

  private onAuth(r: { token: string; user: User }): void {
    this.setToken(r.token);
    this.user.set(r.user);
  }
}
