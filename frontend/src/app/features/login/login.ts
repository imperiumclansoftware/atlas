import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiTextField } from 'ic-angular-uikit';
import { AtlasApi } from '../../core/api';
import { AuthService } from '../../core/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule, UiCard, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <main class="centre">
      <ui-card appearance="outlined" class="boite">
        <div class="titre">
          <img src="favicon.svg" alt="" width="40" height="40" />
          <h1>Atlas</h1>
        </div>
        <p class="muted">Console d’administration du serveur de cartes.</p>
        <form [formGroup]="form" (ngSubmit)="submit()">
          <ui-text-field label="Adresse e-mail" type="email" formControlName="email" autocomplete="username" required />
          <ui-text-field label="Mot de passe" type="password" formControlName="password" autocomplete="current-password" required />
          @if (error()) {
            <!-- Message générique : ne révèle pas si le compte existe -->
            <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
          }
          <button uiButton type="submit" [block]="true" [loading]="pending()" [disabled]="form.invalid">Se connecter</button>
        </form>
      </ui-card>
    </main>
  `,
  styles: `
    .centre {
      min-height: 100dvh;
      display: grid;
      place-items: center;
      padding: 1rem;
    }
    .boite {
      width: min(26rem, 100%);
    }
    .titre {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      h1 {
        margin: 0;
      }
    }
    form {
      display: grid;
      gap: 1rem;
    }
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly api = inject(AtlasApi);
  private readonly router = inject(Router);

  protected readonly error = signal('');
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  constructor() {
    // Instance neuve : pas de compte, on va directement à l'installation (simple confort, l'API décide).
    this.api.setupRequired().subscribe((required) => {
      if (required) {
        void this.router.navigate(['/installation']);
      }
    });
  }

  protected submit(): void {
    const { email, password } = this.form.getRawValue();
    this.pending.set(true);
    this.error.set('');
    this.auth.login(email, password).subscribe({
      next: () => void this.router.navigate(['/']),
      error: (e: unknown) => {
        const status = (e as { status?: number }).status;
        this.error.set(status === 429 ? 'Trop de tentatives : réessayer dans quelques minutes.' : 'Identifiants invalides.');
        this.pending.set(false);
        this.form.controls.password.reset();
      },
    });
  }
}
