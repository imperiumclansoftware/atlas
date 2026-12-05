import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  afterNextRender,
  computed,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { Location } from '@angular/common';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import type { LayerSpecification, Map as MapLibreMap, MapGeoJSONFeature } from 'maplibre-gl';
import { UiAlert, UiBadge, UiButton, UiCheckbox, UiSelect, UiSelectOption, UiSwitch } from 'ic-angular-uikit';
import { AtlasApi, MapStyle, Tileset } from '../../core/api';
import { formatDay } from '../../core/format';
import { ATTRIBUTION, consoleBase, isBenignMapError, loadMapLibre, rewriteMapUrl } from '../../shared/map-support';

/** Couche de données OpenMapTiles (« source-layer ») et les couches du style qui la dessinent. */
interface DataLayer {
  readonly name: string;
  readonly label: string;
  readonly styleLayers: readonly string[];
}

/** Objet cliqué en mode inspection. */
interface PickedFeature {
  readonly key: string;
  readonly layer: string;
  readonly geometry: string;
  readonly properties: readonly (readonly [string, string])[];
}

const LAYER_LABELS: Readonly<Record<string, string>> = {
  water: 'Eau',
  waterway: 'Cours d’eau',
  landcover: 'Couverture du sol',
  landuse: 'Occupation du sol',
  mountain_peak: 'Sommets',
  park: 'Parcs et espaces protégés',
  boundary: 'Frontières',
  aeroway: 'Aéroports',
  transportation: 'Voies (routes, rails…)',
  building: 'Bâtiments',
  water_name: 'Noms des eaux',
  transportation_name: 'Noms des voies',
  place: 'Lieux (villes, quartiers…)',
  housenumber: 'Numéros de rue',
  poi: 'Points d’intérêt',
  aerodrome_label: 'Noms des aérodromes',
};

const GEOMETRY_LABELS: Readonly<Record<string, string>> = {
  Point: 'point',
  MultiPoint: 'points',
  LineString: 'ligne',
  MultiLineString: 'lignes',
  Polygon: 'surface',
  MultiPolygon: 'surfaces',
};

const MAX_PICKED = 25;
/** Les jetons d'aperçu valent 1 h : renouvellement bien avant. */
const TOKEN_REFRESH_MS = 40 * 60 * 1000;

/**
 * Visionneuse : petite application cliente intégrée à la console pour parcourir les jeux de tuiles publiés,
 * en plein écran, avec leurs styles. Inspection des objets (attributs OpenMapTiles), couches de données affichées ou
 * masquées, limites des tuiles. Position, jeu et style sont reportés dans l'URL (lien partageable entre administrateurs).
 * Les jeux protégés sont lus avec un jeton d'aperçu signé, comme l'aperçu de la page d'un jeu.
 */
@Component({
  selector: 'app-viewer',
  imports: [RouterLink, UiAlert, UiBadge, UiButton, UiCheckbox, UiSelect, UiSwitch],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (loaded() && tilesets().length === 0) {
      <div class="page">
        <h1>Visionneuse</h1>
        <ui-alert tone="info" [autoHide]="false">
          Aucun jeu de tuiles n’est encore publié. <a routerLink="/jeux/nouveau">Créer un jeu</a> puis lancer sa génération.
        </ui-alert>
      </div>
    } @else {
      <div class="visionneuse">
        <aside class="panneau" aria-label="Réglages de la visionneuse">
          <h1>Visionneuse</h1>
          <ui-select label="Jeu de tuiles" [options]="tilesetOptions()" [value]="current()?.slug ?? null" [required]="true" (selectionChange)="selectTileset($event?.value)" />
          @if (current(); as t) {
            <div class="meta">
              <ui-badge size="sm" [tone]="t.access === 'key' ? 'warning' : 'success'" [icon]="t.access === 'key' ? 'lucide:key-round' : 'lucide:globe'">
                {{ t.access === 'key' ? 'Clé requise' : 'Public' }}
              </ui-badge>
              <span class="muted">zooms 0–{{ t.maxZoom }} · données {{ day(t.dataDate) }}</span>
              <a [routerLink]="['/jeux', t.id]">Fiche du jeu</a>
            </div>
          }
          <ui-select label="Style" [options]="styleOptions()" [value]="styleId() || null" [required]="true" (selectionChange)="selectStyle($event?.value)" />

          <div class="outils">
            <ui-switch [checked]="inspect()" (changed)="inspect.set($event)" description="Cliquer sur la carte pour lire les attributs.">Inspecter</ui-switch>
            <ui-switch [checked]="tileBoundaries()" (changed)="setTileBoundaries($event)">Limites des tuiles</ui-switch>
            <button uiButton variant="outline" size="sm" icon="lucide:focus" (click)="fit()">Recadrer sur le jeu</button>
          </div>

          <section class="bloc">
            <h2>Position</h2>
            <p class="mono position">
              zoom {{ zoom().toFixed(2) }}<br />
              centre {{ center() }}<br />
              curseur {{ cursor() || '—' }}
            </p>
          </section>

          @if (picked().length) {
            <section class="bloc" aria-live="polite">
              <div class="titre-bloc">
                <h2>Objets ({{ picked().length }}{{ picked().length === maxPicked ? '+' : '' }})</h2>
                <button uiButton variant="ghost" size="sm" [iconOnly]="true" icon="lucide:x" aria-label="Effacer l’inspection" (click)="picked.set([])"></button>
              </div>
              @for (f of picked(); track f.key) {
                <details class="objet" [open]="$first">
                  <summary>
                    <code>{{ f.layer }}</code><span class="muted geometrie">{{ f.geometry }}</span>
                    @if (f.properties[0]; as p) {
                      — {{ p[1] }}
                    }
                  </summary>
                  <dl>
                    @for (p of f.properties; track p[0]) {
                      <dt>{{ p[0] }}</dt>
                      <dd>{{ p[1] }}</dd>
                    }
                  </dl>
                </details>
              }
            </section>
          } @else if (inspect()) {
            <p class="muted aide">Cliquer sur la carte pour afficher les objets à cet endroit.</p>
          }

          @if (dataLayers().length) {
            <section class="bloc">
              <h2>Couches de données</h2>
              @for (layer of dataLayers(); track layer.name) {
                <ui-checkbox size="sm" [checked]="!hidden().has(layer.name)" (changed)="toggleLayer(layer, $event)">
                  {{ layer.label }} <code class="muted">{{ layer.name }}</code>
                </ui-checkbox>
              }
            </section>
          }
          <p class="attribution muted">{{ attribution }}</p>
        </aside>

        <div class="zone-carte">
          @if (error()) {
            <ui-alert class="erreur" tone="danger" [autoHide]="false" [dismissible]="true" (dismissed)="error.set('')">{{ error() }}</ui-alert>
          }
          <div #container class="carte" [class.inspection]="inspect()" role="region" aria-label="Carte"></div>
        </div>
      </div>
    }
  `,
  styles: `
    .visionneuse {
      display: grid;
      grid-template-columns: 20rem minmax(0, 1fr);
      gap: 1rem;
      /* Hauteur visible sous l'en-tête de la console, marges de ui-layout déduites. */
      height: calc(100dvh - 3.6rem - 2 * var(--ui-space-6, 1.5rem));
      min-height: 28rem;
    }
    .panneau {
      display: flex;
      flex-direction: column;
      gap: 1rem;
      overflow-y: auto;
      padding-right: 0.25rem;
      min-height: 0;
    }
    h1 {
      margin: 0;
      font-size: 1.4rem;
    }
    h2 {
      margin: 0 0 0.4rem;
      font-size: 0.95rem;
    }
    .meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.4rem 0.6rem;
      font-size: 0.85rem;
      margin-top: -0.5rem;
    }
    .outils {
      display: grid;
      gap: 0.6rem;
      justify-items: start;
    }
    .bloc {
      border-top: 1px solid var(--ui-color-border);
      padding-top: 0.75rem;
      display: grid;
      gap: 0.3rem;
    }
    .titre-bloc {
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .position {
      margin: 0;
      line-height: 1.6;
    }
    .aide {
      margin: 0;
      font-size: 0.85rem;
    }
    .objet {
      border: 1px solid var(--ui-color-border);
      border-radius: 0.4rem;
      padding: 0.35rem 0.6rem;
      font-size: 0.85rem;
    }
    .objet summary {
      cursor: pointer;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    .geometrie {
      margin-left: 0.4em;
    }
    .objet dl {
      display: grid;
      grid-template-columns: auto minmax(0, 1fr);
      gap: 0.15rem 0.75rem;
      margin: 0.5rem 0 0.2rem;
    }
    .objet dt {
      font-family: ui-monospace, Menlo, Consolas, monospace;
      color: var(--ui-color-text-subtle);
    }
    .objet dd {
      margin: 0;
      overflow-wrap: anywhere;
    }
    .attribution {
      margin: auto 0 0;
      font-size: 0.8rem;
    }
    .zone-carte {
      position: relative;
      min-height: 0;
    }
    .carte {
      position: absolute;
      inset: 0;
      border-radius: 0.5rem;
      overflow: hidden;
      border: 1px solid var(--ui-color-border);
      background: var(--ui-color-surface-sunken);
    }
    .carte.inspection ::ng-deep .maplibregl-canvas {
      cursor: crosshair;
    }
    .erreur {
      position: absolute;
      z-index: 2;
      top: 0.75rem;
      left: 0.75rem;
      right: 3.5rem;
    }
    @media (max-width: 56rem) {
      .visionneuse {
        grid-template-columns: 1fr;
        grid-template-rows: 65dvh auto;
        height: auto;
      }
      .zone-carte {
        order: -1;
      }
      .panneau {
        overflow: visible;
      }
    }
  `,
})
export class ViewerPage {
  private readonly api = inject(AtlasApi);
  private readonly route = inject(ActivatedRoute);
  private readonly location = inject(Location);
  private readonly container = viewChild<ElementRef<HTMLElement>>('container');

  protected readonly attribution = ATTRIBUTION;
  protected readonly maxPicked = MAX_PICKED;
  protected readonly loaded = signal(false);
  protected readonly tilesets = signal<Tileset[]>([]);
  protected readonly styles = signal<MapStyle[]>([]);
  protected readonly current = signal<Tileset | null>(null);
  protected readonly styleId = signal('');
  protected readonly inspect = signal(true);
  protected readonly tileBoundaries = signal(false);
  protected readonly zoom = signal(0);
  protected readonly center = signal('');
  protected readonly cursor = signal('');
  protected readonly picked = signal<PickedFeature[]>([]);
  protected readonly dataLayers = signal<DataLayer[]>([]);
  protected readonly hidden = signal<ReadonlySet<string>>(new Set());
  protected readonly error = signal('');

  protected readonly tilesetOptions = computed<UiSelectOption<string>[]>(() =>
    this.tilesets().map((t) => ({ value: t.slug, label: t.access === 'key' ? `${t.name} (clé requise)` : t.name })),
  );
  protected readonly styleOptions = computed<UiSelectOption<string>[]>(() => this.styles().map((s) => ({ value: s.id, label: s.name })));

  private map: MapLibreMap | null = null;
  private token = '';
  private tokenFor = '';
  private refreshTimer: ReturnType<typeof setInterval> | undefined;
  /** Visibilité d'origine des couches du style courant (rétablie quand on réaffiche une couche de données). */
  private originalVisibility = new Map<string, 'visible' | 'none'>();

  constructor() {
    afterNextRender(() => void this.init());
    inject(DestroyRef).onDestroy(() => {
      clearInterval(this.refreshTimer);
      this.map?.remove();
    });
  }

  protected day(value: string | null): string {
    return value ? formatDay(value) : '—';
  }

  protected async selectTileset(slug: unknown): Promise<void> {
    const tileset = this.tilesets().find((t) => t.slug === slug);
    if (!tileset || tileset.slug === this.current()?.slug) {
      return;
    }
    this.current.set(tileset);
    this.picked.set([]);
    try {
      await this.ensureToken(tileset);
    } catch {
      this.error.set('Jeton d’aperçu indisponible pour ce jeu.');
      return;
    }
    this.map?.setStyle(this.styleUrl());
    this.fit();
    this.syncUrl();
  }

  protected selectStyle(id: unknown): void {
    if (typeof id === 'string' && id !== this.styleId()) {
      this.styleId.set(id);
      this.map?.setStyle(this.styleUrl());
      this.syncUrl();
    }
  }

  protected setTileBoundaries(on: boolean): void {
    this.tileBoundaries.set(on);
    if (this.map) {
      this.map.showTileBoundaries = on;
    }
  }

  protected fit(): void {
    const bounds = this.current()?.bounds;
    if (this.map && bounds && bounds.length === 4) {
      this.map.fitBounds([bounds[0], bounds[1], bounds[2], bounds[3]], { padding: 24, duration: 600 });
    }
  }

  protected toggleLayer(layer: DataLayer, visible: boolean): void {
    const hidden = new Set(this.hidden());
    if (visible) {
      hidden.delete(layer.name);
    } else {
      hidden.add(layer.name);
    }
    this.hidden.set(hidden);
    this.applyVisibility();
  }

  private async init(): Promise<void> {
    try {
      const [tilesets, styles] = await Promise.all([firstValueFrom(this.api.tilesets()), firstValueFrom(this.api.styles())]);
      this.tilesets.set(tilesets.filter((t) => t.published));
      this.styles.set(styles);
    } catch {
      this.error.set('Impossible de charger la liste des jeux de tuiles.');
    }
    this.loaded.set(true);

    const query = this.route.snapshot.queryParamMap;
    const tileset = this.tilesets().find((t) => t.slug === query.get('jeu')) ?? this.tilesets()[0];
    if (!tileset) {
      return;
    }
    this.current.set(tileset);
    const wanted = query.get('style');
    this.styleId.set(this.styles().find((s) => s.id === wanted)?.id ?? this.styles()[0]?.id ?? '');

    try {
      const [maplibre] = await Promise.all([loadMapLibre(), this.ensureToken(tileset)]);
      const container = this.container()?.nativeElement;
      if (!container) {
        return;
      }
      const position = ViewerPage.parsePosition(query.get('c'));
      const bounds = tileset.bounds;
      this.map = new maplibre.Map({
        container,
        style: this.styleUrl(),
        attributionControl: false,
        ...(position
          ? { center: position.center, zoom: position.zoom }
          : bounds && bounds.length === 4
            ? { bounds: [bounds[0], bounds[1], bounds[2], bounds[3]] as [number, number, number, number], fitBoundsOptions: { padding: 24 } }
            : {}),
        transformRequest: (url: string) => ({ url: rewriteMapUrl(url, this.current()?.urls.base ?? '', this.token) }),
      });
      this.map.addControl(new maplibre.NavigationControl({ visualizePitch: true }), 'top-right');
      this.map.addControl(new maplibre.FullscreenControl(), 'top-right');
      this.map.addControl(new maplibre.ScaleControl({ unit: 'metric' }), 'bottom-left');
      this.bindEvents(this.map);
      this.refreshTimer = setInterval(() => void this.refreshToken(), TOKEN_REFRESH_MS);
    } catch {
      this.error.set('Visionneuse indisponible (jeton ou chargement de MapLibre en échec).');
    }
  }

  private bindEvents(map: MapLibreMap): void {
    const updatePosition = (): void => {
      const c = map.getCenter();
      this.zoom.set(map.getZoom());
      this.center.set(`${c.lat.toFixed(5)}, ${c.lng.toFixed(5)}`);
    };
    map.on('move', updatePosition);
    map.on('moveend', () => this.syncUrl());
    map.on('load', () => {
      updatePosition();
      this.syncUrl();
    });
    map.on('mousemove', (e) => this.cursor.set(`${e.lngLat.lat.toFixed(5)}, ${e.lngLat.lng.toFixed(5)}`));
    map.on('mouseout', () => this.cursor.set(''));
    map.on('style.load', () => this.collectLayers(map));
    map.on('click', (e) => {
      if (this.inspect()) {
        this.picked.set(ViewerPage.pick(map.queryRenderedFeatures(e.point)));
      }
    });
    map.on('error', (event) => {
      const message = event.error instanceof Error ? event.error.message : '';
      if (message && !isBenignMapError(message)) {
        this.error.set('Erreur de la carte : ' + message);
      }
    });
  }

  /** Regroupe les couches du style par couche de données OpenMapTiles (ordre d'apparition dans le style). */
  private collectLayers(map: MapLibreMap): void {
    const groups = new Map<string, string[]>();
    this.originalVisibility = new Map();
    for (const layer of map.getStyle().layers) {
      const sourceLayer = ViewerPage.sourceLayer(layer);
      if (!sourceLayer) {
        continue;
      }
      this.originalVisibility.set(layer.id, map.getLayoutProperty(layer.id, 'visibility') === 'none' ? 'none' : 'visible');
      const ids = groups.get(sourceLayer) ?? [];
      ids.push(layer.id);
      groups.set(sourceLayer, ids);
    }
    this.dataLayers.set([...groups].map(([name, styleLayers]) => ({ name, label: LAYER_LABELS[name] ?? name, styleLayers })));
    map.showTileBoundaries = this.tileBoundaries();
    this.applyVisibility();
  }

  private applyVisibility(): void {
    const map = this.map;
    if (!map) {
      return;
    }
    const hidden = this.hidden();
    for (const layer of this.dataLayers()) {
      for (const id of layer.styleLayers) {
        map.setLayoutProperty(id, 'visibility', hidden.has(layer.name) ? 'none' : (this.originalVisibility.get(id) ?? 'visible'));
      }
    }
  }

  private async ensureToken(tileset: Tileset): Promise<void> {
    if (this.tokenFor !== tileset.id) {
      this.token = (await firstValueFrom(this.api.previewToken(tileset.id))).token;
      this.tokenFor = tileset.id;
    }
  }

  /** Nouveau jeton pour le jeu affiché : les requêtes de tuiles suivantes l'utilisent (voir rewriteMapUrl). */
  private async refreshToken(): Promise<void> {
    const tileset = this.current();
    if (tileset) {
      this.tokenFor = '';
      try {
        await this.ensureToken(tileset);
      } catch {
        this.error.set('Session expirée ? Le jeton d’aperçu n’a pas pu être renouvelé.');
      }
    }
  }

  private styleUrl(): string {
    const params = new URLSearchParams({ key: this.token });
    return `${consoleBase()}/styles/${encodeURIComponent(this.styleId())}/${encodeURIComponent(this.current()?.slug ?? '')}.json?${params.toString()}`;
  }

  /** Reporte jeu, style et position dans l'URL, sans navigation (pas d'entrée d'historique). */
  private syncUrl(): void {
    const tileset = this.current();
    if (!tileset) {
      return;
    }
    let query = new URLSearchParams({ jeu: tileset.slug, style: this.styleId() }).toString();
    if (this.map) {
      const c = this.map.getCenter();
      // Nombres seulement : les « / » restent lisibles, sans encodage.
      query += `&c=${this.map.getZoom().toFixed(2)}/${c.lat.toFixed(5)}/${c.lng.toFixed(5)}`;
    }
    this.location.replaceState('/visionneuse', query);
  }

  /** « zoom/lat/lng » (comme openstreetmap.org), bornes vérifiées. */
  static parsePosition(value: string | null): { center: [number, number]; zoom: number } | null {
    const parts = (value ?? '').split('/').map(Number);
    if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) {
      return null;
    }
    const [zoom, lat, lng] = parts as [number, number, number];
    if (zoom < 0 || zoom > 24 || Math.abs(lat) > 85.06 || Math.abs(lng) > 180) {
      return null;
    }
    return { center: [lng, lat], zoom };
  }

  /** Objets sous le clic, dédoublonnés (un même objet est souvent dessiné par plusieurs couches du style). */
  static pick(features: readonly MapGeoJSONFeature[]): PickedFeature[] {
    const seen = new Set<string>();
    const picked: PickedFeature[] = [];
    for (const feature of features) {
      const layer = feature.sourceLayer ?? feature.layer.id;
      const properties = Object.entries(feature.properties)
        .map(([k, v]) => [k, typeof v === 'object' ? JSON.stringify(v) : String(v)] as const)
        .sort(([a], [b]) => ViewerPage.propertyRank(a) - ViewerPage.propertyRank(b) || a.localeCompare(b));
      const key = `${layer}|${String(feature.id ?? '')}|${JSON.stringify(properties)}`;
      if (seen.has(key)) {
        continue;
      }
      seen.add(key);
      picked.push({ key, layer, geometry: GEOMETRY_LABELS[feature.geometry.type] ?? feature.geometry.type, properties });
      if (picked.length === MAX_PICKED) {
        break;
      }
    }
    return picked;
  }

  /** Noms d'abord, puis classe et sous-classe : les attributs les plus parlants en tête. */
  private static propertyRank(name: string): number {
    if (name === 'name') {
      return 0;
    }
    if (name.startsWith('name')) {
      return 1;
    }
    return name === 'class' ? 2 : name === 'subclass' ? 3 : 4;
  }

  private static sourceLayer(layer: LayerSpecification): string | null {
    return 'source-layer' in layer && typeof layer['source-layer'] === 'string' ? layer['source-layer'] : null;
  }
}
