import { maplibreWorkerUrl } from '../core/trusted-types';

/** Fonctions communes aux cartes MapLibre de la console (aperçu d'un jeu, visionneuse). */

type MapLibreModule = typeof import('maplibre-gl');

let loading: Promise<MapLibreModule> | null = null;

/** Charge MapLibre (~1 Mo) à la demande, une seule fois, avec le worker autorisé par la politique Trusted Types. */
export function loadMapLibre(): Promise<MapLibreModule> {
  loading ??= import('maplibre-gl').then((maplibre) => {
    maplibre.setWorkerUrl(maplibreWorkerUrl());
    return maplibre;
  });
  return loading;
}

/** Adresse de la console telle que le navigateur la voit (origine + sous-chemin éventuel), sans « / » final. */
export function consoleBase(): string {
  return new URL('.', document.baseURI).href.replace(/\/$/, '');
}

/**
 * Réécrit une URL de l'adresse publique (TileJSON, tuiles, styles…) vers l'adresse de la console, pour rester sous la
 * CSP « connect-src 'self' ». Si l'URL porte déjà une clé (jeu protégé), elle est remplacée par le jeton d'aperçu courant :
 * un jeton renouvelé est ainsi pris en compte sans recharger le style.
 */
export function rewriteMapUrl(url: string, publicBase: string, token: string): string {
  if (!publicBase || !url.startsWith(publicBase + '/')) {
    return url;
  }
  const rewritten = new URL(consoleBase() + url.slice(publicBase.length));
  if (token && rewritten.searchParams.has('key')) {
    rewritten.searchParams.set('key', token);
  }
  return rewritten.href;
}

/** Erreurs MapLibre sans conséquence : couche du style sans données dans la région (pas d'aéroport…), requête annulée. */
export function isBenignMapError(message: string): boolean {
  return /AbortError|does not exist on source/.test(message);
}

/** Le contrôle d'attribution de MapLibre écrit du HTML (innerHTML), interdit par la CSP : l'attribution est affichée à part. */
export const ATTRIBUTION = '© OpenMapTiles · © contributeurs OpenStreetMap';
