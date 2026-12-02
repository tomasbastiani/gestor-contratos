import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { toParams } from './resources.service';

export interface AgendaEvent {
  id: number;
  type: string;
  due_date: string;
  title: string;
  status: 'pending' | 'done' | 'dismissed';
  notes: string | null;
  details: Record<string, unknown> | null;
  overdue?: boolean;
  contract: { id: number; label: string; status: string; adjustment_type: string | null; responsible: { id: number; name: string } | null };
}

export interface Dashboard {
  cards: Record<string, number>;
  week: AgendaEvent[];
  rent_totals: { currency: string; amount: string }[];
  with_warnings: { id: number; label: string; status: string; warnings: string[] }[];
  today: string;
}

export interface SearchResult {
  contract_id: number;
  label: string;
  status: string;
  source: 'document' | 'data';
  document_id: number | null;
  page: number | null;
  snippet: { before: string; match: string; after: string };
}

export interface AppNotification {
  id: string;
  read: boolean;
  created_at: string;
  data: { event_id: number; contract_id: number; type: string; type_label: string; title: string; due_date: string; days_left: number; late: boolean };
}

@Injectable({ providedIn: 'root' })
export class ActivityService {
  private http = inject(HttpClient);
  readonly unread = signal(0);

  dashboard(): Observable<Dashboard> {
    return this.http.get<{ data: Dashboard }>('/api/v1/dashboard').pipe(map((r) => r.data));
  }

  events(q: Record<string, string | number | null | undefined>): Observable<AgendaEvent[]> {
    return this.http.get<{ data: AgendaEvent[] }>('/api/v1/events', { params: toParams(q) }).pipe(map((r) => r.data));
  }

  updateEvent(id: number, status: 'pending' | 'done' | 'dismissed', notes?: string | null): Observable<AgendaEvent> {
    return this.http.patch<{ data: AgendaEvent }>(`/api/v1/events/${id}`, { status, notes }).pipe(map((r) => r.data));
  }

  search(q: string): Observable<SearchResult[]> {
    return this.http.get<{ data: SearchResult[] }>('/api/v1/search', { params: { q } }).pipe(map((r) => r.data));
  }

  notifications(): Observable<AppNotification[]> {
    return this.http.get<{ data: AppNotification[]; unread: number }>('/api/v1/notifications').pipe(
      tap((r) => this.unread.set(r.unread)),
      map((r) => r.data),
    );
  }

  markRead(ids?: string[]): Observable<unknown> {
    return this.http.post<{ unread: number }>('/api/v1/notifications/read', { ids }).pipe(tap((r) => this.unread.set(r.unread)));
  }
}
