import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiTextField } from 'ic-angular-uikit';
import { AtlasApi } from '../../core/api';
import { AuthService } from '../../core/auth.service';
import { apiError } from '../../core/format';

/** Première installation : création du premier administrateur avec le jeton affiché dans les journaux du conteneur. */
@Component({
  selector: 'app-setup',
  imports: [ReactiveFormsModule, UiCard, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <main class="centre">
      <ui-card appearance="outlined" class="boite">
        <div class="titre">
          <img src="favicon.svg" alt="" width="40" height="40" />
          <h1>Installer Atlas</h1>
        </div>
        @if (done()) {
          <ui-alert tone="info" [autoHide]="false">Cette instance est déjà installée.</ui-alert>
          <button uiButton (click)="goLogin()">Aller à la connexion</button>
        } @else {
          <p class="muted">
            Créer le premier compte administrateur. Le jeton d’installation est affiché dans les journaux du conteneur
            (<code>docker logs atlas</code>) ; il change à chaque démarrage tant que l’installation n’est pas faite.
          </p>
          <form [formGroup]="form" (ngSubmit)="submit()">
            <ui-text-field label="Jeton d’installation" formControlName="token" autocomplete="off" required />
            <ui-text-field label="Adresse e-mail" type="email" formControlName="email" autocomplete="username" required />
            <ui-text-field
              label="Mot de passe"
              type="password"
              formControlName="password"
              autocomplete="new-password"
              hint="12 caractères minimum ; une phrase de passe est idéale."
              required
            />
            @if (error()) {
              <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
            }
            <button uiButton type="submit" [block]="true" [loading]="pending()" [disabled]="form.invalid">Créer le compte et ouvrir la console</button>
          </form>
        }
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
      width: min(30rem, 100%);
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
export class Setup {
  private readonly api = inject(AtlasApi);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly done = signal(false);
  protected readonly error = signal('');
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    token: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(12)]],
  });

  constructor() {
    this.api.setupRequired().subscribe((required) => this.done.set(!required));
  }

  protected submit(): void {
    const { token, email, password } = this.form.getRawValue();
    this.pending.set(true);
    this.error.set('');
    this.api.setup(token.trim(), email, password).subscribe({
      next: () => this.auth.refresh().subscribe(() => void this.router.navigate(['/reglages'])),
      error: (e: unknown) => {
        this.error.set(apiError(e, 'Installation impossible.'));
        this.pending.set(false);
      },
    });
  }

  protected goLogin(): void {
    void this.router.navigate(['/connexion']);
  }
}
