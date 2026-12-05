import type { MapGeoJSONFeature } from 'maplibre-gl';
import { ViewerPage } from './viewer';
import { rewriteMapUrl } from '../../shared/map-support';

function feature(sourceLayer: string, properties: Record<string, unknown>, layerId = 'l'): MapGeoJSONFeature {
  return { id: 1, sourceLayer, properties, layer: { id: layerId }, geometry: { type: 'Point', coordinates: [0, 0] } } as unknown as MapGeoJSONFeature;
}

describe('ViewerPage helpers', () => {
  it('lit une position « zoom/lat/lng » valide et refuse le reste', () => {
    expect(ViewerPage.parsePosition('12.5/43.73/7.42')).toEqual({ center: [7.42, 43.73], zoom: 12.5 });
    expect(ViewerPage.parsePosition('12/95/7')).toBeNull();
    expect(ViewerPage.parsePosition('abc')).toBeNull();
    expect(ViewerPage.parsePosition(null)).toBeNull();
  });

  it('dédoublonne les objets dessinés par plusieurs couches et met le nom en tête', () => {
    const picked = ViewerPage.pick([
      feature('poi', { class: 'cafe', name: 'Café de Paris' }, 'poi-1'),
      feature('poi', { class: 'cafe', name: 'Café de Paris' }, 'poi-2'),
      feature('building', { render_height: 12 }),
    ]);
    expect(picked.length).toBe(2);
    expect(picked[0]?.properties[0]).toEqual(['name', 'Café de Paris']);
    expect(picked[0]?.geometry).toBe('point');
  });
});

describe('rewriteMapUrl', () => {
  it('ramène l’adresse publique vers la console et remplace la clé par le jeton courant', () => {
    const base = 'https://cartes.exemple.fr';
    const out = rewriteMapUrl(`${base}/tiles/prive/1/2/3.pbf?key=atp_old`, base, 'atp_new');
    expect(out).toBe(new URL('tiles/prive/1/2/3.pbf?key=atp_new', document.baseURI).href);
    expect(rewriteMapUrl('https://ailleurs.test/x.pbf', base, 'atp_new')).toBe('https://ailleurs.test/x.pbf');
  });
});
