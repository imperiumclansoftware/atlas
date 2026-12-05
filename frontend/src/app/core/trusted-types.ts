/**
 * Trusted Types : la CSP exige des valeurs « de confiance » pour les puits de script (require-trusted-types-for).
 * MapLibre 6 démarre son Web Worker avec `new Worker(url)` sur une chaîne : sans politique, le navigateur refuse.
 *
 * On déclare donc une politique `default` minimale qui n'accepte QUE l'URL exacte du worker MapLibre servi par
 * la console (même origine, chemin figé) et refuse tout le reste : HTML et scripts restent interdits.
 * Voir docs/adr/0004-trusted-types-maplibre.md.
 */
/** Relatif à la balise <base> (la console peut être servie sous un sous-chemin). */
export const MAPLIBRE_WORKER_PATH = 'maplibre/maplibre-gl-worker.mjs';

interface TrustedTypePolicyFactoryLike {
  createPolicy(name: string, rules: { createScriptURL?: (input: string) => string | null }): unknown;
  defaultPolicy?: unknown;
}

export function maplibreWorkerUrl(): string {
  return new URL(MAPLIBRE_WORKER_PATH, document.baseURI).href;
}

export function installMaplibreWorkerPolicy(): void {
  const factory = (globalThis as { trustedTypes?: TrustedTypePolicyFactoryLike }).trustedTypes;
  if (!factory || factory.defaultPolicy) {
    return;
  }
  const allowed = maplibreWorkerUrl();
  factory.createPolicy('default', {
    createScriptURL: (input: string) => {
      // MapLibre ajoute « ?v=<version> » : seule l'URL du worker, sur cette origine, est admise.
      const url = new URL(input, document.baseURI);
      url.search = '';
      return url.href === allowed ? input : null;
    },
  });
}
