import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ContractsService } from './contracts.service';

describe('ContractsService', () => {
  let svc: ContractsService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    svc = TestBed.inject(ContractsService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('sube varios PDF como multipart con la relación de adenda', () => {
    const f1 = new File(['%PDF-1'], 'a.pdf', { type: 'application/pdf' });
    const f2 = new File(['%PDF-2'], 'b.pdf', { type: 'application/pdf' });
    svc.upload([f1, f2], 'addendum', 7).subscribe();
    const req = http.expectOne('/api/v1/contracts/upload');
    const body = req.request.body as FormData;
    expect(body.getAll('files[]').length).toBe(2);
    expect(body.get('relation')).toBe('addendum');
    expect(body.get('parent_contract_id')).toBe('7');
    req.flush({ data: { id: 1, files_total: 2, files_done: 0, files_failed: 0, status: 'processing', items: [] } });
  });

  it('envía "No figura" como valor nulo explícito', () => {
    svc.reviewAssertion(5, 'corrected', null).subscribe();
    const req = http.expectOne('/api/v1/assertions/5');
    expect(req.request.method).toBe('PATCH');
    expect(req.request.body).toEqual({ status: 'corrected', value: null });
    req.flush({ data: {}, contract: {} });
  });

  it('no manda el valor al validar sin corregir', () => {
    svc.reviewAssertion(5, 'validated').subscribe();
    const req = http.expectOne('/api/v1/assertions/5');
    expect(req.request.body).toEqual({ status: 'validated' });
    req.flush({ data: {}, contract: {} });
  });

  it('descarga el PDF como blob con el token del interceptor (sin datos en la URL)', () => {
    svc.documentBlob(3, 9, true).subscribe();
    const req = http.expectOne((r) => r.url === '/api/v1/contracts/3/documents/9');
    expect(req.request.responseType).toBe('blob');
    expect(req.request.params.get('download')).toBe('1');
    req.flush(new Blob(['%PDF']));
  });
});
