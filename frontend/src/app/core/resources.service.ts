import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { Paginated, Party, Property } from './models';

type Query = Record<string, string | number | boolean | null | undefined>;

export function toParams(q: Query = {}): HttpParams {
  let p = new HttpParams();
  for (const [k, v] of Object.entries(q)) {
    if (v !== null && v !== undefined && v !== '') p = p.set(k, String(v));
  }
  return p;
}

/** CRUD genérico para recursos REST simples. */
abstract class CrudService<T> {
  protected http = inject(HttpClient);
  protected abstract base: string;

  list(q: Query = {}): Observable<Paginated<T>> {
    return this.http.get<Paginated<T>>(this.base, { params: toParams(q) });
  }

  get(id: number): Observable<T> {
    return this.http.get<{ data: T }>(`${this.base}/${id}`).pipe(map((r) => r.data));
  }

  create(body: Partial<T>): Observable<T> {
    return this.http.post<{ data: T }>(this.base, body).pipe(map((r) => r.data));
  }

  update(id: number, body: Partial<T>): Observable<T> {
    return this.http.put<{ data: T }>(`${this.base}/${id}`, body).pipe(map((r) => r.data));
  }

  remove(id: number): Observable<unknown> {
    return this.http.delete(`${this.base}/${id}`);
  }
}

@Injectable({ providedIn: 'root' })
export class PropertiesService extends CrudService<Property> {
  protected base = '/api/v1/properties';
}

export interface PartyContract {
  id: number;
  label: string;
  status: string;
  role: string;
  start_date: string | null;
  end_date: string | null;
}

@Injectable({ providedIn: 'root' })
export class PartiesService extends CrudService<Party> {
  protected base = '/api/v1/parties';

  contracts(id: number): Observable<PartyContract[]> {
    return this.http.get<{ data: PartyContract[] }>(`${this.base}/${id}/contracts`).pipe(map((r) => r.data));
  }
}

export interface CompanyUser {
  id: number;
  name: string;
  email: string;
  role: 'owner' | 'agent';
  is_active: boolean;
  daily_digest: boolean;
}

@Injectable({ providedIn: 'root' })
export class UsersService {
  private http = inject(HttpClient);

  list(): Observable<CompanyUser[]> {
    return this.http.get<{ data: CompanyUser[] }>('/api/v1/users').pipe(map((r) => r.data));
  }

  options(): Observable<{ id: number; name: string; role: string }[]> {
    return this.http.get<{ data: { id: number; name: string; role: string }[] }>('/api/v1/users/options').pipe(map((r) => r.data));
  }

  create(body: Partial<CompanyUser> & { password: string }): Observable<CompanyUser> {
    return this.http.post<{ data: CompanyUser }>('/api/v1/users', body).pipe(map((r) => r.data));
  }

  update(id: number, body: Partial<CompanyUser> & { password?: string }): Observable<CompanyUser> {
    return this.http.put<{ data: CompanyUser }>(`/api/v1/users/${id}`, body).pipe(map((r) => r.data));
  }

  deactivate(id: number): Observable<unknown> {
    return this.http.delete(`/api/v1/users/${id}`);
  }
}

export interface CompanySettings {
  id: number;
  name: string;
  cuit: string | null;
  address: string | null;
  phone: string | null;
  email: string | null;
  timezone: string;
  ai_enabled: boolean;
  ai_available: boolean;
  alert_settings: Record<string, number[]>;
  critical_fields: string[];
  available_critical_fields: string[];
  agents_see_only_assigned: boolean;
  validate_all_threshold: number;
  legal_notice: string;
}

@Injectable({ providedIn: 'root' })
export class CompanyService {
  private http = inject(HttpClient);

  get(): Observable<CompanySettings> {
    return this.http.get<{ data: CompanySettings }>('/api/v1/company').pipe(map((r) => r.data));
  }

  update(body: Partial<CompanySettings>): Observable<CompanySettings> {
    return this.http.put<{ data: CompanySettings }>('/api/v1/company', body).pipe(map((r) => r.data));
  }
}
