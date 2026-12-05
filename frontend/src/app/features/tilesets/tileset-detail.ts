import { ChangeDetectionStrategy, Component, DestroyRef, OnInit, computed, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiDialog, UiDialogFooter, UiTab, UiTabs } from 'ic-angular-uikit';
import { AtlasApi, Job, MapStyle, Region, Tileset } from '../../core/api';
import { apiError, formatBytes, formatDate, formatDay, formatDuration, LANGUAGES, SCHEDULES } from '../../core/format';
import { CopyButton } from '../../shared/copy-button';
import { JobStatusView } from '../../shared/job-status';
import { MapPreview } from '../../shared/map-preview';
import { JobLogDialog } from '../jobs/job-log-dialog';

interface Snippet {
  readonly label: string;
  readonly code: string;
}

@Component({
  selector: 'app-tileset-detail',
  imports: [RouterLink, UiCard, UiCardHeader, UiBadge, UiButton, UiAlert, UiTabs, UiTab, UiDialog, UiDialogFooter, CopyButton, JobStatusView, MapPreview, JobLogDialog],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      @if (tileset(); as t) {
        <div class="page-head">
          <h1>{{ t.name }}</h1>
          <ui-badge [tone]="t.access === 'key' ? 'warning' : 'success'" [icon]="t.access === 'key' ? 'lucide:key-round' : 'lucide:globe'">
            {{ t.access === 'key' ? 'Clé requise' : 'Public' }}
          </ui-badge>
          <div class="actions">
            <button uiButton icon="lucide:play" [loading]="starting()" [disabled]="!!t.activeJob" (click)="build()">
              {{ t.published ? 'Régénérer' : 'Générer' }}
            </button>
            @if (t.published) {
              <a uiButton variant="outline" icon="lucide:map" routerLink="/visionneuse" [queryParams]="{ jeu: t.slug }">Visionneuse</a>
            }
            <a uiButton variant="outline" icon="lucide:pencil" [routerLink]="['/jeux', t.id, 'modifier']">Modifier</a>
            <button uiButton variant="ghost" icon="lucide:trash-2" (click)="confirmDelete.set(true)">Supprimer</button>
          </div>
        </div>
        @if (t.description) {
          <p class="muted intro">{{ t.description }}</p>
        }
        @if (message()) {
          <ui-alert [tone]="messageTone()" [autoHide]="false" [dismissible]="true" (dismissed)="message.set('')">{{ message() }}</ui-alert>
        }

        @if (t.activeJob; as job) {
          <ui-card appearance="outlined">
            <div class="en-cours">
              <app-job-status [job]="job" />
              <div class="actions">
                <button uiButton variant="ghost" size="sm" icon="lucide:file-text" (click)="logJob.set(job)">Journal</button>
                @if (!job.cancelRequested) {
                  <button uiButton variant="outline" size="sm" icon="lucide:ban" (click)="cancel(job)">Annuler</button>
                } @else {
                  <span class="muted">Annulation demandée…</span>
                }
              </div>
            </div>
            @if (!t.published) {
              <p class="muted">
                La première génération télécharge aussi les données mondiales de Planetiler (océans, lacs, Natural Earth) :
                compter quelques minutes de plus.
              </p>
            }
          </ui-card>
        }

        <div class="deux">
          <ui-card appearance="outlined">
            <h2 uiCardHeader>Caractéristiques</h2>
            <dl class="facts">
              <dt>Identifiant</dt>
              <dd><code>{{ t.slug }}</code></dd>
              <dt>Régions</dt>
              <dd>{{ regionNames() }}</dd>
              <dt>Zooms</dt>
              <dd>0 à {{ t.maxZoom }}</dd>
              <dt>Libellés</dt>
              <dd>{{ language(t.language) }}</dd>
              <dt>Mise à jour</dt>
              <dd>
                {{ schedule(t) }}
                @if (t.nextRunAt) {
                  <span class="muted">(prochaine : {{ formatDate(t.nextRunAt) }})</span>
                }
              </dd>
            </dl>
          </ui-card>
          <ui-card appearance="outlined">
            <h2 uiCardHeader>Version publiée</h2>
            @if (t.published) {
              <dl class="facts">
                <dt>Version</dt>
                <dd>{{ t.version }}</dd>
                <dt>Générée le</dt>
                <dd>{{ formatDate(t.builtAt) }}</dd>
                <dt>Données OSM du</dt>
                <dd>{{ formatDay(t.dataDate) }}</dd>
                <dt>Taille</dt>
                <dd>{{ formatBytes(t.fileSize) }} · {{ t.tileCount?.toLocaleString('fr-FR') }} tuiles</dd>
              </dl>
            } @else {
              <p class="muted">Pas encore généré. Lancer « Générer » : téléchargement des régions, puis génération par Planetiler.</p>
            }
          </ui-card>
        </div>

        @if (t.published) {
          <ui-card appearance="outlined">
            <h2 uiCardHeader>Aperçu</h2>
            <app-map-preview [tileset]="t" [styles]="styles()" />
          </ui-card>

          <ui-card appearance="outlined">
            <h2 uiCardHeader>Intégration</h2>
            <dl class="facts urls">
              <dt>TileJSON</dt>
              <dd><code>{{ t.urls.tilejson }}</code> <app-copy-button [text]="t.urls.tilejson" /></dd>
              <dt>Tuiles</dt>
              <dd><code>{{ t.urls.tiles }}</code> <app-copy-button [text]="t.urls.tiles" /></dd>
              @for (style of styles(); track style.id) {
                <dt>Style {{ style.name }}</dt>
                <dd><code>{{ styleUrl(t, style) }}</code> <app-copy-button [text]="styleUrl(t, style)" /></dd>
              }
            </dl>
            @if (t.access === 'key') {
              <p class="muted">Ajouter <code>?key=VOTRE_CLÉ</code> à ces adresses (clés dans « Clés d’accès »).</p>
            }
            <ui-tabs ariaLabel="Exemples d’intégration" appearance="pills">
              @for (snippet of snippets(); track snippet.label) {
                <ui-tab [label]="snippet.label">
                  <div class="extrait">
                    <app-copy-button [text]="snippet.code" />
                    <pre class="code-block">{{ snippet.code }}</pre>
                  </div>
                </ui-tab>
              }
            </ui-tabs>
            <p class="muted petit">Les cartes doivent afficher « © OpenMapTiles © contributeurs OpenStreetMap » (licences ODbL et CC-BY).</p>
            <p class="petit">
              <a [href]="'documentation/?jeu=' + t.slug" target="_blank" rel="noopener">Documentation d’intégration</a> : Angular, PHP, React,
              Python, C#, bureau et mobile, avec les exemples réglés sur ce jeu.
            </p>
          </ui-card>
        }

        <ui-card appearance="outlined">
          <h2 uiCardHeader>Générations</h2>
          @if (jobs().length === 0) {
            <p class="muted">Aucune génération.</p>
          }
          <ul class="liste">
            @for (job of jobs(); track job.id) {
              <li>
                <app-job-status [job]="job" />
                <span class="muted">{{ formatDate(job.queuedAt) }} · {{ formatDuration(job.startedAt, job.finishedAt) }}</span>
                <span class="message">{{ job.status === 'running' ? '' : job.message }}</span>
                <button uiButton variant="ghost" size="sm" icon="lucide:file-text" (click)="logJob.set(job)">Journal</button>
              </li>
            }
          </ul>
        </ui-card>

        <ui-dialog [open]="confirmDelete()" (closed)="confirmDelete.set(false)" title="Supprimer ce jeu de tuiles ?" size="sm">
          <p>
            « {{ t.name }} » ne sera plus servi et son archive sera effacée. Les extraits OSM téléchargés sont conservés.
            Les applications qui l’utilisent afficheront une carte vide.
          </p>
          <div uiDialogFooter>
            <button uiButton variant="ghost" (click)="confirmDelete.set(false)">Annuler</button>
            <button uiButton variant="danger" icon="lucide:trash-2" (click)="remove()">Supprimer</button>
          </div>
        </ui-dialog>
        <app-job-log-dialog [job]="logJob()" (closed)="logJob.set(null)" />
      } @else if (error()) {
        <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
      }
    </div>
  `,
  styles: `
    h2 {
      font-size: 1.1rem;
      margin: 0;
    }
    .intro {
      margin: 0;
    }
    .deux {
      display: grid;
      gap: 1rem;
      grid-template-columns: repeat(auto-fit, minmax(22rem, 1fr));
    }
    .en-cours {
      display: flex;
      flex-wrap: wrap;
      gap: 1rem;
      justify-content: space-between;
      align-items: center;
      app-job-status {
        flex: 1 1 20rem;
      }
    }
    .urls dd {
      display: flex;
      flex-wrap: wrap;
      gap: 0.25rem 0.5rem;
      align-items: center;
    }
    .extrait {
      display: grid;
      gap: 0.5rem;
      justify-items: end;
      margin-top: 0.75rem;
      pre {
        width: 100%;
      }
    }
    .liste {
      list-style: none;
      padding: 0;
      margin: 0;
      display: grid;
      gap: 0.75rem;
      li {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem 1rem;
        align-items: center;
      }
    }
    .message {
      flex: 1 1 12rem;
    }
    .petit {
      font-size: 0.85rem;
    }
  `,
})
export class TilesetDetail implements OnInit {
  readonly id = input.required<string>();

  private readonly api = inject(AtlasApi);
  private readonly router = inject(Router);
  protected readonly tileset = signal<Tileset | null>(null);
  protected readonly jobs = signal<Job[]>([]);
  protected readonly styles = signal<MapStyle[]>([]);
  protected readonly regions = signal<Region[]>([]);
  protected readonly error = signal('');
  protected readonly message = signal('');
  protected readonly messageTone = signal<'success' | 'danger'>('success');
  protected readonly starting = signal(false);
  protected readonly confirmDelete = signal(false);
  protected readonly logJob = signal<Job | null>(null);

  protected readonly formatBytes = formatBytes;
  protected readonly formatDate = formatDate;
  protected readonly formatDay = formatDay;
  protected readonly formatDuration = formatDuration;

  private readonly destroyRef = inject(DestroyRef);

  protected readonly regionNames = computed(() => {
    const t = this.tileset();
    const names = new Map(this.regions().map((r) => [r.id, r.name]));
    return t ? t.regions.map((id) => names.get(id) ?? id).join(', ') : '';
  });

  protected readonly snippets = computed<Snippet[]>(() => {
    const t = this.tileset();
    const style = this.styles()[0];
    if (!t || !style) {
      return [];
    }
    const key = t.access === 'key' ? '?key=VOTRE_CLÉ' : '';
    const styleUrl = this.styleUrl(t, style) + key;
    const center = t.center ?? [0, 0, 2];
    const view = `[${center[0].toFixed(4)}, ${center[1].toFixed(4)}]`;
    return [
      {
        label: 'MapLibre GL JS',
        code: `<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@5.24.1/dist/maplibre-gl.css">
<script src="https://unpkg.com/maplibre-gl@5.24.1/dist/maplibre-gl.js"></script>
<div id="carte" style="height: 480px"></div>
<script>
  new maplibregl.Map({
    container: 'carte',
    style: '${styleUrl}',
    center: ${view},
    zoom: ${Math.round(center[2] ?? 8)}
  });
</script>`,
      },
      {
        label: 'Leaflet',
        code: `<!-- Leaflet + extension maplibre-gl-leaflet (rendu vectoriel) -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@5.24.1/dist/maplibre-gl.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/maplibre-gl@5.24.1/dist/maplibre-gl.js"></script>
<script src="https://unpkg.com/@maplibre/maplibre-gl-leaflet@0.1.3/leaflet-maplibre-gl.js"></script>
<div id="carte" style="height: 480px"></div>
<script>
  const carte = L.map('carte').setView([${center[1].toFixed(4)}, ${center[0].toFixed(4)}], ${Math.round(center[2] ?? 8)});
  L.maplibreGL({ style: '${styleUrl}' }).addTo(carte);
</script>`,
      },
      {
        label: 'OpenLayers',
        code: `import Map from 'ol/Map';
import { apply } from 'ol-mapbox-style';

const carte = new Map({ target: 'carte' });
apply(carte, '${styleUrl}');`,
      },
      {
        label: 'QGIS',
        code: `Couche > Ajouter une couche > Tuiles vectorielles > Nouvelle connexion générique
  URL : ${t.urls.tiles}${key}
  Zoom max : ${t.maxZoom}
  URL du style : ${styleUrl}`,
      },
    ];
  });

  ngOnInit(): void {
    this.api.styles().subscribe((s) => this.styles.set(s));
    this.api.regions().subscribe({ next: (r) => this.regions.set(r.items), error: () => undefined });
    this.load();
    const timer = setInterval(() => this.load(), 3000);
    this.destroyRef.onDestroy(() => clearInterval(timer));
  }

  protected styleUrl(t: Tileset, style: MapStyle): string {
    return t.urls.style.replace('{style}', encodeURIComponent(style.id));
  }

  protected language(code: string): string {
    return LANGUAGES.find((l) => l.value === code)?.label ?? code;
  }

  protected schedule(t: Tileset): string {
    return SCHEDULES.find((s) => s.value === t.schedule)?.label ?? t.schedule;
  }

  protected build(): void {
    this.starting.set(true);
    this.api.build(this.id()).subscribe({
      next: () => {
        this.starting.set(false);
        this.notify('Génération mise en file d’attente.', 'success');
        this.load();
      },
      error: (e: unknown) => {
        this.starting.set(false);
        this.notify(apiError(e, 'Lancement impossible.'), 'danger');
      },
    });
  }

  protected cancel(job: Job): void {
    this.api.cancelJob(job.id).subscribe({ next: () => this.load(), error: (e: unknown) => this.notify(apiError(e), 'danger') });
  }

  protected remove(): void {
    this.api.deleteTileset(this.id()).subscribe({
      next: () => void this.router.navigate(['/jeux']),
      error: (e: unknown) => {
        this.confirmDelete.set(false);
        this.notify(apiError(e, 'Suppression impossible.'), 'danger');
      },
    });
  }

  private notify(text: string, tone: 'success' | 'danger'): void {
    this.messageTone.set(tone);
    this.message.set(text);
  }

  private load(): void {
    this.api.tileset(this.id()).subscribe({
      next: (t) => {
        // Ne remplace l'objet (et donc ne recharge l'aperçu) que si la version publiée a changé.
        const current = this.tileset();
        if (!current || current.version !== t.version || JSON.stringify(current) !== JSON.stringify(t)) {
          this.tileset.set(t);
        }
      },
      error: (e: unknown) => this.error.set(apiError(e, 'Jeu de tuiles introuvable.')),
    });
    this.api.jobs(this.id(), 10).subscribe((jobs) => this.jobs.set(jobs));
  }
}
