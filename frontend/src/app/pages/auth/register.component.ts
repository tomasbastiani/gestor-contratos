import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuthService } from '../../core/auth.service';
import { apiErrorMessage } from '../../shared/errors';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, MatCardModule, MatFormFieldModule, MatInputModule, MatButtonModule, MatProgressBarModule],
  template: `
    <div class="auth-page">
      <mat-card class="auth-card">
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        <mat-card-header>
          <mat-card-title>Registrar inmobiliaria</mat-card-title>
          <mat-card-subtitle>Creá tu empresa y tu usuario dueño/a</mat-card-subtitle>
        </mat-card-header>
        <mat-card-content>
          @if (error()) { <div class="error-box">{{ error() }}</div> }
          <form [formGroup]="form" (ngSubmit)="submit()">
            <mat-form-field class="full"><mat-label>Nombre de la empresa</mat-label><input matInput formControlName="company_name" /></mat-form-field>
            <mat-form-field class="full"><mat-label>CUIT (opcional)</mat-label><input matInput formControlName="company_cuit" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Tu nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Email</mat-label><input matInput type="email" formControlName="email" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Contraseña (mínimo 8)</mat-label><input matInput type="password" formControlName="password" autocomplete="new-password" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Repetí la contraseña</mat-label><input matInput type="password" formControlName="password_confirmation" autocomplete="new-password" /></mat-form-field>
            <button mat-flat-button color="primary" class="full" type="submit" [disabled]="form.invalid || loading()">Crear cuenta</button>
          </form>
          <p class="muted small">¿Ya tenés cuenta? <a routerLink="/login">Ingresá</a></p>
        </mat-card-content>
      </mat-card>
    </div>
  `,
  styles: `
    .auth-page { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box; }
    .auth-card { width: 100%; max-width: 440px; }
    mat-form-field { margin-bottom: 10px; }
    form { margin-top: 12px; }
  `,
})
export class RegisterComponent {
  private fb = inject(FormBuilder);
  private auth = inject(AuthService);
  private router = inject(Router);
  loading = signal(false);
  error = signal('');

  form = this.fb.nonNullable.group({
    company_name: ['', Validators.required],
    company_cuit: [''],
    name: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(8)]],
    password_confirmation: ['', Validators.required],
  });

  submit(): void {
    if (this.form.invalid) return;
    this.loading.set(true);
    this.error.set('');
    this.auth.register(this.form.getRawValue()).subscribe({
      next: () => this.router.navigate(['/']),
      error: (e) => {
        this.error.set(apiErrorMessage(e));
        this.loading.set(false);
      },
    });
  }
}
