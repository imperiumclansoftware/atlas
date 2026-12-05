import { ChangeDetectionStrategy, Component, computed, inject, input, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiSegment, UiSegmentedControl, UiSelect, UiSelectOption, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { Access, AtlasApi, Region, Schedule, TilesetInput } from '../../core/api';
import { apiError, LANGUAGES, SCHEDULES } from '../../core/format';
import { RegionPicker } from './region-picker';

/** Création (/jeux/nouveau) ou modification (/jeux/:id/modifier) d'un jeu de tuiles. */
@Component({
  selector: 'app-tileset-form',
  imports: [ReactiveFormsModule, RouterLink, UiCard, UiTextField, UiTextarea, UiSelect, UiSegmentedControl, UiSegment, UiButton, UiAlert, RegionPicker],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>{{ id() ? 'Modifier le jeu de tuiles' : 'Nouveau jeu de tuiles' }}</h1>
        <a uiButton variant="ghost" [routerLink]="id() ? ['/jeux', id()] : ['/jeux']">Annuler</a>
      </div>

      <form [formGroup]="form" (ngSubmit)="save()" class="formulaire">
        <ui-card appearance="outlined">
          <div class="form-grid">
            <ui-text-field label="Nom" formControlName="name" required (valueChange)="suggestSlug($event)" />
            <ui-text-field
              label="Identifiant d’URL"
              formControlName="slug"
              [readonly]="!!id()"
              hint="Minuscules, chiffres et tirets ; fixé à la création. Servi sous /tiles/<identifiant>."
            />
          </div>
          <ui-textarea label="Description (facultative)" formControlName="description" [rows]="2" [autoResize]="true" />
        </ui-card>

        @if (regionsError()) {
          <ui-alert tone="danger" [autoHide]="false">{{ regionsError() }}</ui-alert>
        } @else if (regions().length === 0) {
          <p class="muted">Chargement du catalogue Geofabrik…</p>
        } @else {
          <app-region-picker [regions]="regions()" [selected]="selectedRegions()" (selectedChange)="selectedRegions.set($event)" />
        }

        <ui-card appearance="outlined">
          <div class="form-grid">
            <ui-select label="Zoom maximal" formControlName="maxZoom" [options]="zoomOptions" hint="14 suffit : MapLibre agrandit au-delà. 15 alourdit nettement." />
            <ui-select label="Langue des libellés" formControlName="language" [options]="languageOptions" />
            <ui-select label="Mise à jour automatique" formControlName="schedule" [options]="scheduleOptions" hint="Ne régénère que si Geofabrik a publié de nouvelles données." />
          </div>
          <ui-segmented-control label="Accès" formControlName="access" class="acces">
            <ui-segment value="public" label="Public" icon="lucide:globe" />
            <ui-segment value="key" label="Clé requise" icon="lucide:key-round" />
          </ui-segmented-control>
          <p class="muted">
            @if (form.controls.access.value === 'key') {
              Les applications devront fournir une clé d’accès (<code>?key=…</code>), à créer dans « Clés d’accès ».
            } @else {
              Tout le monde peut afficher ce jeu, sous réserve des origines autorisées dans les réglages.
            }
          </p>
        </ui-card>

        @if (error()) {
          <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
        }
        <div class="actions">
          <button uiButton type="submit" icon="lucide:save" [loading]="pending()" [disabled]="form.invalid || selectedRegions().length === 0">
            {{ id() ? 'Enregistrer' : 'Créer le jeu' }}
          </button>
          @if (!id()) {
            <span class="muted">La génération se lance ensuite depuis la page du jeu.</span>
          }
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
    .acces {
      margin-top: 1rem;
      display: block;
    }
  `,
})
export class TilesetForm implements OnInit {
  /** Paramètre de route (modification) ; absent en création. */
  readonly id = input<string>();

  private readonly api = inject(AtlasApi);
  private readonly router = inject(Router);

  protected readonly regions = signal<Region[]>([]);
  protected readonly regionsError = signal('');
  protected readonly selectedRegions = signal<readonly string[]>([]);
  protected readonly error = signal('');
  protected readonly pending = signal(false);
  private slugTouched = false;

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(120)]],
    slug: ['', [Validators.pattern(/^[a-z0-9][a-z0-9-]{0,62}$/)]],
    description: [''],
    maxZoom: [14],
    language: ['fr'],
    access: ['public' as Access],
    schedule: ['none' as Schedule],
  });

  protected readonly zoomOptions: UiSelectOption<number>[] = [10, 11, 12, 13, 14, 15].map((z) => ({ value: z, label: `${z}` }));
  protected readonly languageOptions: UiSelectOption<string>[] = LANGUAGES;
  protected readonly scheduleOptions: UiSelectOption<Schedule>[] = SCHEDULES;
  protected readonly editing = computed(() => !!this.id());

  ngOnInit(): void {
    this.api.regions().subscribe({
      next: (r) => this.regions.set(r.items),
      error: (e: unknown) => this.regionsError.set(apiError(e, 'Catalogue Geofabrik indisponible.')),
    });
    const id = this.id();
    if (id) {
      this.slugTouched = true;
      this.api.tileset(id).subscribe((t) => {
        this.form.patchValue({ name: t.name, slug: t.slug, description: t.description, maxZoom: t.maxZoom, language: t.language, access: t.access, schedule: t.schedule });
        this.selectedRegions.set(t.regions);
      });
    }
    this.form.controls.slug.valueChanges.subscribe(() => {
      if (this.form.controls.slug.dirty) {
        this.slugTouched = true;
      }
    });
  }

  /** Propose un identifiant d'URL à partir du nom, tant qu'il n'a pas été saisi à la main. */
  protected suggestSlug(name: string): void {
    if (this.slugTouched) {
      return;
    }
    const slug = name
      .normalize('NFD')
      .replace(/\p{Diacritic}/gu, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 63);
    this.form.controls.slug.setValue(slug);
  }

  protected save(): void {
    const value = this.form.getRawValue();
    const input: TilesetInput = { ...value, maxZoom: Number(value.maxZoom), regions: this.selectedRegions() };
    const id = this.id();
    this.pending.set(true);
    this.error.set('');
    (id ? this.api.updateTileset(id, input) : this.api.createTileset(input)).subscribe({
      next: (t) => void this.router.navigate(['/jeux', t.id]),
      error: (e: unknown) => {
        this.error.set(apiError(e, 'Enregistrement impossible.'));
        this.pending.set(false);
      },
    });
  }
}
