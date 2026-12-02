export type Role = 'owner' | 'agent';

export interface CompanyRef {
  id: number;
  name: string;
  ai_enabled: boolean;
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: Role;
  daily_digest: boolean;
  company: CompanyRef;
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface Property {
  id: number;
  type: string;
  address_line: string;
  unit: string | null;
  city: string | null;
  province: string | null;
  postal_code: string | null;
  notes: string | null;
  contracts_count?: number;
  contracts?: { id: number; status: string; start_date: string | null; end_date: string | null; tenant: string | null; rent_amount: string | null; rent_currency: string | null }[];
}

export interface Party {
  id: number;
  kind: 'person' | 'company';
  full_name: string;
  document_type: string | null;
  document_number: string | null;
  email: string | null;
  phone: string | null;
  address: string | null;
  notes: string | null;
  contracts_count?: number;
}
