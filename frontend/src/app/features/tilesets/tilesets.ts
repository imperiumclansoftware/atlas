import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton, UiCard } from 'ic-angular-uikit';
import { AtlasApi, Tileset } from '../../core/api';
import { formatBytes, formatDay, SCHEDULES } from '../../core/format';
import { JobStatusView } from '../../shared/job-status';

@Component({
  selector: 'app-tilesets',
  imports: [RouterLink, UiCard, UiBadge, UiButton, UiAlert, JobStatusView],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Jeux de tuiles</h1>
        <a uiButton routerLink="/jeux/nouveau" icon="lucide:plus">Nouveau jeu</a>
      </div>
      <p class="muted intro">
        Un jeu de tuiles réunit une ou plusieurs régions OpenStreetMap (extraits Geofabrik), générées en tuiles vectorielles
        au schéma OpenMapTiles et servies sous <code>/tiles/&lt;identifiant&gt;</code>.
      </p>

      @if (error()) {
        <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
      }
      @if (loaded() && tilesets().length === 0) {
        <ui-card appearance="filled">
          <p>Aucun jeu de tuiles. Commencer par une petite région (un département, Monaco…) pour valider l’installation.</p>
          <a uiButton routerLink="/jeux/nouveau" icon="lucide:plus">Créer un premier jeu</a>
        </ui-card>
      }

      <div class="grid-cards">
        @for (t of tilesets(); track t.id) {
          <ui-card appearance="outlined" class="jeu">
            <div class="haut">
              <a [routerLink]="['/jeux', t.id]" class="nom">{{ t.name }}</a>
              <ui-badge [tone]="t.access === 'key' ? 'warning' : 'success'" [icon]="t.access === 'key' ? 'lucide:key-round' : 'lucide:globe'">
                {{ t.access === 'key' ? 'Clé requise' : 'Public' }}
              </ui-badge>
            </div>
            <code class="muted">/tiles/{{ t.slug }}</code>
            <p class="muted">{{ t.regions.length }} région(s) · zoom 0 à {{ t.maxZoom }} · {{ schedule(t) }}</p>
            @if (t.published) {
              <p>Version {{ t.version }} · {{ formatBytes(t.fileSize) }} · données du {{ formatDay(t.dataDate ?? t.builtAt) }}</p>
            } @else {
              <p><ui-badge tone="neutral">Jamais généré</ui-badge></p>
            }
            @if (t.activeJob; as job) {
              <app-job-status [job]="job" />
            } @else if (t.lastJob?.status === 'failed') {
              <ui-badge tone="danger" icon="lucide:circle-x">Dernière génération en échec</ui-badge>
            }
          </ui-card>
        }
      </div>
    </div>
  `,
  styles: `
    .intro {
      margin: 0;
      max-width: 60rem;
    }
    .jeu p {
      margin: 0.3rem 0;
    }
    .haut {
      display: flex;
      justify-content: space-between;
      gap: 0.5rem;
      align-items: start;
    }
    .nom {
      font-weight: 600;
      font-size: 1.1rem;
    }
  `,
})
export class TilesetsPage {
  private readonly api = inject(AtlasApi);
  protected readonly tilesets = signal<Tileset[]>([]);
  protected readonly loaded = signal(false);
  protected readonly error = signal('');
  protected readonly formatBytes = formatBytes;
  protected readonly formatDay = formatDay;

  constructor() {
    this.load();
    const timer = setInterval(() => this.load(), 5000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  protected schedule(t: Tileset): string {
    return t.schedule === 'none' ? 'mise à jour manuelle' : (SCHEDULES.find((s) => s.value === t.schedule)?.label.toLowerCase() ?? '');
  }

  private load(): void {
    this.api.tilesets().subscribe({
      next: (items) => {
        this.tilesets.set(items);
        this.loaded.set(true);
      },
      error: () => this.error.set('Liste des jeux indisponible.'),
    });
  }
}
