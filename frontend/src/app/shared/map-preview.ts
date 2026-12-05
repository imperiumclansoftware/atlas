import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  ElementRef,
  afterNextRender,
  effect,
  inject,
  input,
  signal,
  viewChild,
} from '@angular/core';
import type { Map as MapLibreMap } from 'maplibre-gl';
import { UiAlert, UiSegment, UiSegmentedControl } from 'ic-angular-uikit';
import { AtlasApi, MapStyle, Tileset } from '../core/api';
import { ATTRIBUTION, consoleBase, isBenignMapError, loadMapLibre, rewriteMapUrl } from './map-support';

/**
 * Aperçu MapLibre d'un jeu de tuiles, avec ses styles. Fonctionne aussi pour un jeu protégé grâce à un
 * jeton d'aperçu signé (1 h) demandé à l'API. Les URL absolues (adresse publique) sont réécrites vers
 * l'adresse de la console (même origine, sous-chemin compris), pour rester sous la CSP « connect-src 'self' ».
 * MapLibre (~1 Mo) n'est chargé qu'à l'ouverture de l'aperçu.
 */
@Component({
  selector: 'app-map-preview',
  imports: [UiSegmentedControl, UiSegment, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (styles().length > 1) {
      <ui-segmented-control ariaLabel="Style de la carte" [value]="styleId()" (selectionChange)="selectStyle($event)">
        @for (style of styles(); track style.id) {
          <ui-segment [value]="style.id" [label]="style.name" />
        }
      </ui-segmented-control>
    }
    @if (error()) {
      <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
    }
    <div #container class="carte" role="region" aria-label="Aperçu de la carte"></div>
    <p class="attribution muted">{{ attribution }}</p>
  `,
  styles: `
    :host {
      display: grid;
      gap: 0.75rem;
    }
    .carte {
      height: min(32rem, 60vh);
      border-radius: 0.5rem;
      overflow: hidden;
      border: 1px solid var(--ui-color-border);
      background: var(--ui-color-surface-sunken);
    }
    .attribution {
      margin: 0;
      font-size: 0.8rem;
    }
  `,
})
export class MapPreview {
  readonly tileset = input.required<Tileset>();
  readonly styles = input.required<readonly MapStyle[]>();

  private readonly api = inject(AtlasApi);
  private readonly container = viewChild.required<ElementRef<HTMLElement>>('container');
  protected readonly styleId = signal('');
  protected readonly error = signal('');
  protected readonly attribution = ATTRIBUTION;
  private map: MapLibreMap | null = null;
  private token = '';

  constructor() {
    afterNextRender(() => void this.init());
    inject(DestroyRef).onDestroy(() => this.map?.remove());
    effect(() => {
      const first = this.styles()[0];
      if (!this.styleId() && first) {
        this.styleId.set(first.id);
      }
    });
  }

  protected selectStyle(value: unknown): void {
    if (typeof value === 'string') {
      this.styleId.set(value);
      this.map?.setStyle(this.styleUrl());
    }
  }

  private async init(): Promise<void> {
    const tileset = this.tileset();
    try {
      const [maplibre, token] = await Promise.all([
        loadMapLibre(),
        new Promise<string>((resolve, reject) => this.api.previewToken(tileset.id).subscribe({ next: (r) => resolve(r.token), error: reject })),
      ]);
      this.token = token;
      const publicBase = tileset.urls.base;
      const bounds = tileset.bounds;
      this.map = new maplibre.Map({
        container: this.container().nativeElement,
        style: this.styleUrl(),
        attributionControl: false,
        ...(bounds && bounds.length === 4 ? { bounds: [bounds[0], bounds[1], bounds[2], bounds[3]] as [number, number, number, number] } : {}),
        transformRequest: (url: string) => ({ url: rewriteMapUrl(url, publicBase, this.token) }),
      });
      this.map.addControl(new maplibre.NavigationControl({ visualizePitch: true }), 'top-right');
      this.map.addControl(new maplibre.ScaleControl({ unit: 'metric' }), 'bottom-left');
      this.map.on('error', (event) => {
        const message = event.error instanceof Error ? event.error.message : '';
        if (message && !isBenignMapError(message)) {
          this.error.set('Erreur de la carte : ' + message);
        }
      });
    } catch {
      this.error.set('Aperçu indisponible (jeton ou chargement de MapLibre en échec).');
    }
  }

  private styleUrl(): string {
    const params = new URLSearchParams({ key: this.token });
    return `${consoleBase()}/styles/${encodeURIComponent(this.styleId())}/${encodeURIComponent(this.tileset().slug)}.json?${params.toString()}`;
  }
}
