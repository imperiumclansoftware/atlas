import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiCell, UiTable, UiTableColumn, UiTextField } from 'ic-angular-uikit';
import { AdminUser, AtlasApi } from '../../core/api';
import { AuthService } from '../../core/auth.service';
import { apiError, formatDate } from '../../core/format';

@Component({
  selector: 'app-users',
  imports: [ReactiveFormsModule, UiCard, UiCardHeader, UiTable, UiCell, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Comptes administrateurs</h1>
      </div>
      @if (message()) {
        <ui-alert [tone]="messageTone()" [autoHide]="messageTone() === 'success'" [dismissible]="true" (dismissed)="message.set('')">{{ message() }}</ui-alert>
      }

      <ui-table [data]="users()" [columns]="columns" [trackBy]="trackById" caption="Comptes de la console">
        <ng-template uiCell="actions" let-row>
          @if (row.id !== auth.currentUser()?.id) {
            <button uiButton variant="ghost" size="sm" icon="lucide:trash-2" (click)="remove(row)">Supprimer</button>
          } @else {
            <span class="muted">Vous</span>
          }
        </ng-template>
      </ui-table>

      <div class="deux">
        <ui-card appearance="outlined">
          <h2 uiCardHeader>Ajouter un administrateur</h2>
          <form [formGroup]="addForm" (ngSubmit)="add()" class="formulaire">
            <ui-text-field label="Adresse e-mail" type="email" formControlName="email" autocomplete="off" required />
            <ui-text-field label="Mot de passe initial" type="password" formControlName="password" autocomplete="new-password" hint="12 caractères minimum." required />
            <button uiButton type="submit" icon="lucide:plus" [disabled]="addForm.invalid">Ajouter</button>
          </form>
        </ui-card>
        <ui-card appearance="outlined">
          <h2 uiCardHeader>Changer mon mot de passe</h2>
          <form [formGroup]="passwordForm" (ngSubmit)="changePassword()" class="formulaire">
            <ui-text-field label="Mot de passe actuel" type="password" formControlName="current" autocomplete="current-password" required />
            <ui-text-field label="Nouveau mot de passe" type="password" formControlName="password" autocomplete="new-password" hint="12 caractères minimum." required />
            <button uiButton type="submit" icon="lucide:save" [disabled]="passwordForm.invalid">Changer</button>
          </form>
        </ui-card>
      </div>
    </div>
  `,
  styles: `
    .deux {
      display: grid;
      gap: 1rem;
      grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr));
    }
    .formulaire {
      display: grid;
      gap: 1rem;
      justify-items: start;
      ui-text-field {
        width: 100%;
      }
    }
    h2 {
      font-size: 1.1rem;
      margin: 0;
    }
  `,
})
export class UsersPage {
  private readonly api = inject(AtlasApi);
  protected readonly auth = inject(AuthService);
  protected readonly users = signal<AdminUser[]>([]);
  protected readonly message = signal('');
  protected readonly messageTone = signal<'success' | 'danger'>('success');
  protected readonly trackById = (row: AdminUser) => row.id;

  protected readonly columns: UiTableColumn<AdminUser>[] = [
    { key: 'email', header: 'Adresse e-mail' },
    { key: 'createdAt', header: 'Créé le', value: (u) => formatDate(u.createdAt) },
    { key: 'actions', header: 'Actions', exportable: false, searchable: false },
  ];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(12)]],
  });
  protected readonly passwordForm = this.fb.group({
    current: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(12)]],
  });

  constructor() {
    this.load();
  }

  protected add(): void {
    const { email, password } = this.addForm.getRawValue();
    this.api.createUser(email, password).subscribe({
      next: () => {
        this.addForm.reset();
        this.notify('Administrateur ajouté.', 'success');
        this.load();
      },
      error: (e: unknown) => this.notify(apiError(e, 'Ajout impossible.'), 'danger'),
    });
  }

  protected remove(user: AdminUser): void {
    this.api.deleteUser(user.id).subscribe({ next: () => this.load(), error: (e: unknown) => this.notify(apiError(e), 'danger') });
  }

  protected changePassword(): void {
    const { current, password } = this.passwordForm.getRawValue();
    this.api.changePassword(current, password).subscribe({
      next: () => {
        this.passwordForm.reset();
        this.notify('Mot de passe changé.', 'success');
      },
      error: (e: unknown) => this.notify(apiError(e, 'Changement impossible.'), 'danger'),
    });
  }

  private notify(text: string, tone: 'success' | 'danger'): void {
    this.messageTone.set(tone);
    this.message.set(text);
  }

  private load(): void {
    this.api.users().subscribe((u) => this.users.set(u));
  }
}
