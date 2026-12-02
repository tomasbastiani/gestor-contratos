import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { AuthService } from './auth.service';

describe('AuthService', () => {
  let svc: AuthService;
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    svc = TestBed.inject(AuthService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('guarda el token y el usuario al ingresar', () => {
    svc.login('owner@demo.test', 'password').subscribe();
    const req = http.expectOne('/api/v1/auth/login');
    expect(req.request.method).toBe('POST');
    req.flush({ token: 'abc', user: { id: 1, name: 'X', email: 'x', role: 'owner', daily_digest: true, company: { id: 1, name: 'C', ai_enabled: false } } });
    expect(svc.token).toBe('abc');
    expect(svc.isOwner()).toBeTrue();
  });

  it('limpia la sesión', () => {
    localStorage.setItem('gc_token', 'abc');
    svc.clear();
    expect(svc.token).toBeNull();
    expect(svc.user()).toBeNull();
  });
});
