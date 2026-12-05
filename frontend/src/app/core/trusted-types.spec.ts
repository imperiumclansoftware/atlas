import { MAPLIBRE_WORKER_PATH, installMaplibreWorkerPolicy } from './trusted-types';

interface Rules {
  createScriptURL: (input: string) => string | null;
}


describe('installMaplibreWorkerPolicy', () => {
  let created: { name: string; rules: Rules } | null;

  beforeEach(() => {
    created = null;
    (globalThis as { trustedTypes?: unknown }).trustedTypes = {
      createPolicy: (name: string, rules: Rules) => (created = { name, rules }),
    };
  });

  afterEach(() => delete (globalThis as { trustedTypes?: unknown }).trustedTypes);

  it('n’autorise que l’URL du worker MapLibre de la console', () => {
    installMaplibreWorkerPolicy();
    if (!created) {
      throw new Error('Aucune politique créée');
    }
    const rules = created.rules;
    const worker = new URL(MAPLIBRE_WORKER_PATH, document.baseURI).href;

    expect(created.name).toBe('default');
    expect(rules.createScriptURL(worker + '?v=6.18.0')).toBe(worker + '?v=6.18.0');
    expect(rules.createScriptURL('https://evil.example/' + MAPLIBRE_WORKER_PATH)).toBeNull();
    expect(rules.createScriptURL('blob:https://x/123')).toBeNull();
    expect(rules.createScriptURL('/autre.js')).toBeNull();
  });
});
