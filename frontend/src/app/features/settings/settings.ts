import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiSwitch, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { AtlasApi, Settings } from '../../core/api';
import { apiError } from '../../core/format';

@Component({
  selector: 'app-settings',
  imports: [ReactiveFormsModule, UiCard, UiCardHeader, UiTextField, UiTextarea, UiSwitch, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Réglages</h1>
      </div>

      <form [formGroup]="form" (ngSubmit)="save()" class="formulaire">
        <ui-card appearance="outlined">
          <h2 uiCardHeader>Diffusion</h2>
          <ui-text-field
            label="Adresse publique du serveur"
            type="url"
            formControlName="publicUrl"
            placeholder="https://cartes.exemple.fr"
            hint="Sert à construire les URL des TileJSON et des styles (sous-chemin possible : https://exemple.fr/cartes)."
          />
          <ui-textarea
            label="Origines autorisées (navigateurs), une par ligne"
            formControlName="corsOrigins"
            [rows]="3"
            hint="« * » : tous les sites. Sinon https://site.fr ou https://*.site.fr. La console est toujours autorisée."
          />
          <div class="form-grid">
            <ui-text-field
              label="Durée de cache des tuiles (secondes)"
              type="number"
              formControlName="cacheMaxAge"
              hint="Cache navigateur et CDN ; l’URL change à chaque nouvelle version du jeu."
            />
            <ui-text-field label="Attribution supplémentaire" formControlName="attribution" hint="Ajoutée après « © OpenMapTiles © OpenStreetMap »." />
          </div>
        </ui-card>

        <ui-card appearance="outlined">
          <h2 uiCardHeader>Génération</h2>
          <div class="form-grid">
            <ui-text-field label="Miroir Geofabrik" type="url" formControlName="geofabrikUrl" hint="HTTPS. Par défaut : https://download.geofabrik.de" />
            <ui-text-field
              label="Mémoire Java de Planetiler"
              formControlName="javaMemory"
              placeholder="automatique (moitié de la mémoire libre)"
              hint="Par ex. 8g. Planetiler utilise en plus le cache du système : ne pas dépasser la moitié de la mémoire libre."
            />
            <ui-text-field label="Fils de calcul" type="number" formControlName="buildThreads" hint="0 = tous les cœurs." />
          </div>
          <ui-switch formControlName="keepSources" description="Évite de retélécharger une région inchangée ; occupe de l’espace disque.">
            Conserver les extraits OSM téléchargés
          </ui-switch>
        </ui-card>

        @if (message()) {
          <ui-alert [tone]="messageTone()" [autoHide]="messageTone() === 'success'" [dismissible]="true" (dismissed)="message.set('')">{{ message() }}</ui-alert>
        }
        <div class="actions">
          <button uiButton type="submit" icon="lucide:save" [loading]="pending()" [disabled]="form.invalid">Enregistrer</button>
        </div>
      </form>
    </div>
  `,
  styles: `
    .formulaire {
      display: grid;
      gap: 1rem;
    }
    ui-card {
      display: grid;
      gap: 1rem;
    }
    h2 {
      font-size: 1.1rem;
      margin: 0;
    }
  `,
})
export class SettingsPage {
  private readonly api = inject(AtlasApi);
  protected readonly pending = signal(false);
  protected readonly message = signal('');
  protected readonly messageTone = signal<'success' | 'danger'>('success');

  protected readonly form = inject(FormBuilder).nonNullable.group({
    publicUrl: [''],
    corsOrigins: ['*'],
    cacheMaxAge: ['86400', [Validators.required, Validators.min(0)]],
    attribution: [''],
    geofabrikUrl: ['https://download.geofabrik.de', Validators.required],
    javaMemory: [''],
    buildThreads: ['0', [Validators.min(0)]],
    keepSources: [true],
  });

  constructor() {
    this.api.settings().subscribe((s) => this.fill(s));
  }

  protected save(): void {
    const v = this.form.getRawValue();
    const settings: Settings = {
      publicUrl: v.publicUrl.trim(),
      corsOrigins: v.corsOrigins
        .split(/\s+/)
        .map((o) => o.trim())
        .filter(Boolean),
      cacheMaxAge: Number(v.cacheMaxAge),
      attribution: v.attribution,
      geofabrikUrl: v.geofabrikUrl.trim(),
      javaMemory: v.javaMemory.trim(),
      buildThreads: Number(v.buildThreads),
      keepSources: v.keepSources,
    };
    this.pending.set(true);
    this.api.saveSettings(settings).subscribe({
      next: (s) => {
        this.fill(s);
        this.pending.set(false);
        this.messageTone.set('success');
        this.message.set('Réglages enregistrés et appliqués au serveur de tuiles.');
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.messageTone.set('danger');
        this.message.set(apiError(e, 'Enregistrement impossible.'));
      },
    });
  }

  private fill(s: Settings): void {
    this.form.reset({
      publicUrl: s.publicUrl,
      corsOrigins: s.corsOrigins.join('\n'),
      cacheMaxAge: String(s.cacheMaxAge),
      attribution: s.attribution,
      geofabrikUrl: s.geofabrikUrl,
      javaMemory: s.javaMemory,
      buildThreads: String(s.buildThreads),
      keepSources: s.keepSources,
    });
  }
}
