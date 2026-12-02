import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map, shareReplay } from 'rxjs';
import { Paginated } from './models';
import { toParams } from './resources.service';

export interface ContractRow {
  id: number;
  label: string;
  status: string;
  relation: string;
  contract_type: string | null;
  property: { id: number; label: string } | null;
  tenant: string | null;
  start_date: string | null;
  end_date: string | null;
  rent_amount: string | null;
  rent_currency: string | null;
  adjustment_type: string | null;
  adjustment_index: string | null;
  next_adjustment_date: string | null;
  responsible: { id: number; name: string } | null;
  requires_manual_entry: boolean;
}

export interface AssertionItem {
  id: number;
  field: string;
  label: string;
  group: string;
  value: unknown;
  value_display: string | null;
  previous_value: unknown;
  page_number: number | null;
  document_id: number | null;
  quote: string | null;
  quote_verified: boolean;
  confidence: string;
  source: 'ai' | 'rule' | 'user';
  status: 'suggested' | 'validated' | 'corrected' | 'rejected';
}

export interface ContractParty {
  id: number;
  role: string;
  full_name: string;
  kind: string;
  document_type: string | null;
  document_number: string | null;
  email: string | null;
  phone: string | null;
}

export interface ContractDoc {
  id: number;
  kind: string;
  original_name: string;
  size: number | null;
  pages: number | null;
  has_text: boolean;
  has_file: boolean;
  created_at: string;
}

export interface ContractEventItem {
  id: number;
  type: string;
  due_date: string;
  title: string;
  status: string;
  notes: string | null;
  details: Record<string, unknown> | null;
}

export interface RentHistoryItem {
  id: number;
  amount: string;
  currency: string;
  valid_from: string;
  reason: string;
  index_name: string | null;
  index_from_value: string | null;
  index_to_value: string | null;
  pct_applied: string | null;
  notes: string | null;
  created_by: string | null;
}

export interface CriticalStatus {
  key: string;
  label: string;
  ok: boolean;
}

export interface ContractDetail extends ContractRow {
  fields: Record<string, string | number | null>;
  parent: { id: number; label: string; status: string } | null;
  children: { id: number; relation: string; status: string }[];
  responsible_user_id: number | null;
  parties: ContractParty[];
  property_detail: { id: number; address_line: string; unit: string | null; city: string | null; province: string | null; type: string } | null;
  documents: ContractDoc[];
  assertions: AssertionItem[];
  rent_history: RentHistoryItem[];
  events: ContractEventItem[];
  notes: { id: number; body: string; user: string | null; user_id: number; created_at: string }[];
  status_history: { from: string | null; to: string; user: string; comment: string | null; at: string }[];
  extraction: { driver: string | null; version: string | null; overall_confidence: string | null; error: string | null; warnings: string[]; tokens_in: number | null; tokens_out: number | null };
  warnings?: string[];
  critical?: CriticalStatus[];
  missing_critical?: string[];
  scanned?: boolean;
  validate_all_threshold?: number;
  terminated_at: string | null;
  termination_reason: string | null;
  activated_at: string | null;
}

export interface FieldDef {
  type: 'date' | 'money' | 'int' | 'enum' | 'text' | 'pct';
  group: string;
  label: string;
  description: string;
  options?: string[];
}

export interface ContractSchema {
  groups: Record<string, string>;
  fields: Record<string, FieldDef>;
  party_roles: string[];
  statuses: string[];
}

export interface UploadBatch {
  id: number;
  files_total: number;
  files_done: number;
  files_failed: number;
  status: string;
  items: { index: number; name: string; contract_id: number; state: string; message: string | null }[];
}

export interface ContractPayload {
  fields?: Record<string, unknown>;
  parties?: { role: string; full_name: string; document_type?: string | null; document_number?: string | null; kind?: string }[];
  property?: { id?: number; address_line?: string; unit?: string | null; city?: string | null; province?: string | null } | null;
  responsible_user_id?: number | null;
}

@Injectable({ providedIn: 'root' })
export class ContractsService {
  private http = inject(HttpClient);
  private base = '/api/v1/contracts';
  private schema$?: Observable<ContractSchema>;

  list(q: Record<string, string | number | null | undefined> = {}): Observable<Paginated<ContractRow>> {
    return this.http.get<Paginated<ContractRow>>(this.base, { params: toParams(q) });
  }

  get(id: number): Observable<ContractDetail> {
    return this.http.get<{ data: ContractDetail }>(`${this.base}/${id}`).pipe(map((r) => r.data));
  }

  schema(): Observable<ContractSchema> {
    this.schema$ ??= this.http.get<ContractSchema>(`${this.base}/schema`).pipe(shareReplay(1));
    return this.schema$;
  }

  create(body: ContractPayload): Observable<ContractDetail> {
    return this.http.post<{ data: ContractDetail }>(this.base, body).pipe(map((r) => r.data));
  }

  update(id: number, body: ContractPayload): Observable<ContractDetail> {
    return this.http.put<{ data: ContractDetail }>(`${this.base}/${id}`, body).pipe(map((r) => r.data));
  }

  remove(id: number): Observable<unknown> {
    return this.http.delete(`${this.base}/${id}`);
  }

  upload(files: File[], relation: 'original' | 'addendum' = 'original', parentId?: number | null): Observable<UploadBatch> {
    const fd = new FormData();
    files.forEach((f) => fd.append('files[]', f, f.name));
    fd.append('relation', relation);
    if (parentId) fd.append('parent_contract_id', String(parentId));
    return this.http.post<{ data: UploadBatch }>(`${this.base}/upload`, fd).pipe(map((r) => r.data));
  }

  batch(id: number): Observable<UploadBatch> {
    return this.http.get<{ data: UploadBatch }>(`/api/v1/upload-batches/${id}`).pipe(map((r) => r.data));
  }

  attachDocument(id: number, file: File, kind: string): Observable<ContractDetail> {
    const fd = new FormData();
    fd.append('file', file, file.name);
    fd.append('kind', kind);
    return this.http.post<{ data: ContractDetail }>(`${this.base}/${id}/documents`, fd).pipe(map((r) => r.data));
  }

  /** Descarga el PDF como blob (con el token, sin exponerlo en la URL). */
  documentBlob(id: number, docId: number, download = false): Observable<Blob> {
    return this.http.get(`${this.base}/${id}/documents/${docId}`, {
      params: download ? { download: 1 } : {},
      responseType: 'blob',
    });
  }

  documentPages(id: number, docId: number): Observable<{ page_number: number; text: string; needs_ocr: boolean }[]> {
    return this.http
      .get<{ data: { page_number: number; text: string; needs_ocr: boolean }[] }>(`${this.base}/${id}/documents/${docId}/pages`)
      .pipe(map((r) => r.data));
  }

  deleteDocument(id: number, docId: number): Observable<unknown> {
    return this.http.delete(`${this.base}/${id}/documents/${docId}`);
  }

  terminate(id: number, date: string, reason: string): Observable<ContractDetail> {
    return this.http.post<{ data: ContractDetail }>(`${this.base}/${id}/terminate`, { date, reason }).pipe(map((r) => r.data));
  }

  reviewAssertion(assertionId: number, status: 'validated' | 'corrected' | 'rejected', value?: unknown): Observable<{ data: AssertionItem; contract: ContractDetail }> {
    const body: Record<string, unknown> = { status };
    if (value !== undefined) body['value'] = value;
    return this.http.patch<{ data: AssertionItem; contract: ContractDetail }>(`/api/v1/assertions/${assertionId}`, body);
  }

  validateAll(id: number): Observable<{ validated: number; data: ContractDetail }> {
    return this.http.post<{ validated: number; data: ContractDetail }>(`${this.base}/${id}/assertions/validate-all`, {});
  }

  activate(id: number): Observable<ContractDetail> {
    return this.http.post<{ data: ContractDetail }>(`${this.base}/${id}/activate`, {}).pipe(map((r) => r.data));
  }

  activationPreview(id: number): Observable<{ type: string; due_date: string; title: string }[]> {
    return this.http
      .get<{ data: { type: string; due_date: string; title: string }[] }>(`${this.base}/${id}/activate/preview`)
      .pipe(map((r) => r.data));
  }

  reextract(id: number): Observable<ContractDetail> {
    return this.http.post<{ data: ContractDetail }>(`${this.base}/${id}/extract`, {}).pipe(map((r) => r.data));
  }

  addNote(id: number, body: string): Observable<unknown> {
    return this.http.post(`${this.base}/${id}/notes`, { body });
  }

  deleteNote(id: number, noteId: number): Observable<unknown> {
    return this.http.delete(`${this.base}/${id}/notes/${noteId}`);
  }
}
