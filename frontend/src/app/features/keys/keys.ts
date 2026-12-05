import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import {
  UiAlert,
  UiBadge,
  UiButton,
  UiCell,
  UiCheckbox,
  UiDialog,
  UiDialogFooter,
  UiTable,
  UiTableColumn,
  UiTextField,
  UiTextarea,
} from 'ic-angular-uikit';
import { ApiKey, AtlasApi, Tileset } from '../../core/api';
import { apiError, formatDate } from '../../core/format';
import { CopyButton } from '../../shared/copy-button';

/** Clés d'accès aux jeux protégés. La clé n'est affichée qu'une fois, à la création (seule son empreinte est gardée). */
@Component({
  selector: 'app-keys',
  imports: [ReactiveFormsModule, UiTable, UiCell, UiButton, UiBadge, UiAlert, UiDialog, UiDialogFooter, UiTextField, UiTextarea, UiCheckbox, CopyButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Clés d’accès</h1>
        <button uiButton icon="lucide:plus" (click)="openCreate()">Nouvelle clé</button>
      </div>
      <p class="muted intro">
        Une clé ouvre les jeux « Clé requise » : <code>…/tiles/jeu.json?key=atl_…</code> ou l’en-tête <code>X-Api-Key</code>.
        Restreindre une clé à des origines (sites web) empêche son réemploi depuis un autre site ; une clé sans origine
        convient aux usages serveur ou SIG (QGIS).
      </p>
      @if (error()) {
        <ui-alert tone="danger" [autoHide]="false" [dismissible]="true" (dismissed)="error.set('')">{{ error() }}</ui-alert>
      }

      <ui-table [data]="keys()" [columns]="columns" [trackBy]="trackById" caption="Clés d’accès" emptyText="Aucune clé.">
        <ng-template uiCell="name" let-row>
          <strong>{{ row.name }}</strong>
          <div class="muted"><code>{{ row.hint }}…</code></div>
        </ng-template>
        <ng-template uiCell="status" let-row>
          @if (row.revokedAt) {
            <ui-badge tone="danger" icon="lucide:ban">Révoquée</ui-badge>
          } @else {
            <ui-badge tone="success" icon="lucide:circle-check">Active</ui-badge>
          }
        </ng-template>
        <ng-template uiCell="actions" let-row>
          <div class="actions">
            @if (!row.revokedAt) {
              <button uiButton variant="ghost" size="sm" icon="lucide:pencil" (click)="openEdit(row)">Modifier</button>
              <button uiButton variant="outline" size="sm" icon="lucide:ban" (click)="revoke(row)">Révoquer</button>
            } @else {
              <button uiButton variant="ghost" size="sm" icon="lucide:trash-2" (click)="remove(row)">Supprimer</button>
            }
          </div>
        </ng-template>
      </ui-table>
    </div>

    <ui-dialog [open]="editorOpen()" (closed)="closeEditor()" [title]="editing() ? 'Modifier la clé' : 'Nouvelle clé d’accès'">
      @if (secret(); as s) {
        <ui-alert tone="success" title="Clé créée" [autoHide]="false">
          Copier la clé maintenant : elle ne sera plus jamais affichée (seule son empreinte est conservée).
        </ui-alert>
        <div class="secret">
          <code>{{ s }}</code>
          <app-copy-button [text]="s" />
        </div>
      } @else {
        <form [formGroup]="form" (ngSubmit)="save()" class="formulaire" id="cle-form">
          <ui-text-field label="Nom" formControlName="name" hint="Par ex. le site ou l’application qui l’utilise." required />
          <fieldset>
            <legend>Jeux de tuiles accessibles</legend>
            <ui-checkbox [checked]="allTilesets()" (changed)="allTilesets.set($event)">Tous les jeux, y compris ceux créés plus tard</ui-checkbox>
            @if (!allTilesets()) {
              @for (t of protectedTilesets(); track t.id) {
                <ui-checkbox [checked]="scope().includes(t.slug)" (changed)="toggleScope(t.slug, $event)">{{ t.name }}</ui-checkbox>
              } @empty {
                <p class="muted">Aucun jeu en « Clé requise » pour l’instant.</p>
              }
            }
          </fieldset>
          <ui-textarea
            label="Origines autorisées (une par ligne)"
            formControlName="origins"
            [rows]="3"
            placeholder="https://www.mon-site.fr&#10;https://*.mon-site.fr"
            hint="Vide : utilisable partout (liste globale des réglages pour les navigateurs)."
          />
        </form>
        @if (formError()) {
          <ui-alert tone="danger" [autoHide]="false">{{ formError() }}</ui-alert>
        }
      }
      <div uiDialogFooter>
        @if (secret()) {
          <button uiButton (click)="closeEditor()">J’ai copié la clé</button>
        } @else {
          <button uiButton variant="ghost" (click)="closeEditor()">Annuler</button>
          <button uiButton type="submit" form="cle-form" icon="lucide:save" [loading]="pending()" [disabled]="form.invalid">
            {{ editing() ? 'Enregistrer' : 'Créer la clé' }}
          </button>
        }
      </div>
    </ui-dialog>
  `,
  styles: `
    .intro {
      margin: 0;
      max-width: 60rem;
    }
    .formulaire {
      display: grid;
      gap: 1rem;
    }
    fieldset {
      border: 1px solid var(--ui-color-border);
      border-radius: 0.5rem;
      padding: 0.75rem 1rem;
      display: grid;
      gap: 0.5rem;
    }
    .secret {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
      align-items: center;
      margin-top: 1rem;
      code {
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--ui-color-border);
        border-radius: 0.375rem;
        background: var(--ui-color-surface-sunken);
        overflow-wrap: anywhere;
      }
    }
  `,
})
export class KeysPage {
  private readonly api = inject(AtlasApi);
  protected readonly keys = signal<ApiKey[]>([]);
  protected readonly tilesets = signal<Tileset[]>([]);
  protected readonly error = signal('');
  protected readonly formError = signal('');
  protected readonly pending = signal(false);
  protected readonly editorOpen = signal(false);
  protected readonly editing = signal<ApiKey | null>(null);
  protected readonly secret = signal<string | null>(null);
  protected readonly allTilesets = signal(true);
  protected readonly scope = signal<string[]>([]);
  protected readonly trackById = (row: ApiKey) => row.id;

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    origins: [''],
  });

  protected readonly columns: UiTableColumn<ApiKey>[] = [
    { key: 'name', header: 'Clé', value: (k) => k.name },
    { key: 'tilesets', header: 'Jeux', value: (k) => (k.tilesets === null ? 'Tous' : k.tilesets.join(', ') || 'Aucun') },
    { key: 'origins', header: 'Origines', value: (k) => (k.origins.length ? k.origins.join(', ') : 'Toutes') },
    { key: 'createdAt', header: 'Créée le', value: (k) => formatDate(k.createdAt) },
    { key: 'status', header: 'État', value: (k) => (k.revokedAt ? 'Révoquée' : 'Active') },
    { key: 'actions', header: 'Actions', exportable: false, searchable: false },
  ];

  constructor() {
    this.load();
    this.api.tilesets().subscribe((t) => this.tilesets.set(t));
  }

  protected protectedTilesets(): Tileset[] {
    return this.tilesets().filter((t) => t.access === 'key');
  }

  protected toggleScope(slug: string, checked: boolean): void {
    this.scope.update((s) => (checked ? [...new Set([...s, slug])] : s.filter((x) => x !== slug)));
  }

  protected openCreate(): void {
    this.editing.set(null);
    this.secret.set(null);
    this.formError.set('');
    this.form.reset({ name: '', origins: '' });
    this.allTilesets.set(true);
    this.scope.set([]);
    this.editorOpen.set(true);
  }

  protected openEdit(key: ApiKey): void {
    this.editing.set(key);
    this.secret.set(null);
    this.formError.set('');
    this.form.reset({ name: key.name, origins: key.origins.join('\n') });
    this.allTilesets.set(key.tilesets === null);
    this.scope.set([...(key.tilesets ?? [])]);
    this.editorOpen.set(true);
  }

  protected closeEditor(): void {
    this.editorOpen.set(false);
    this.secret.set(null);
  }

  protected save(): void {
    const { name, origins } = this.form.getRawValue();
    const input = {
      name: name.trim(),
      tilesets: this.allTilesets() ? null : this.scope(),
      origins: origins
        .split(/\s+/)
        .map((o) => o.trim())
        .filter(Boolean),
    };
    const editing = this.editing();
    this.pending.set(true);
    this.formError.set('');
    (editing ? this.api.updateKey(editing.id, input) : this.api.createKey(input)).subscribe({
      next: (key) => {
        this.pending.set(false);
        this.load();
        if (key.secret) {
          this.secret.set(key.secret);
        } else {
          this.closeEditor();
        }
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.formError.set(apiError(e, 'Enregistrement impossible.'));
      },
    });
  }

  protected revoke(key: ApiKey): void {
    this.api.revokeKey(key.id).subscribe({ next: () => this.load(), error: (e: unknown) => this.error.set(apiError(e)) });
  }

  protected remove(key: ApiKey): void {
    this.api.deleteKey(key.id).subscribe({ next: () => this.load(), error: (e: unknown) => this.error.set(apiError(e)) });
  }

  private load(): void {
    this.api.keys().subscribe((k) => this.keys.set(k));
  }
}
