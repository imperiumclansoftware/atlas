# ADR 0004 — Politique Trusted Types « default » limitée au worker MapLibre

- Statut : accepté
- Date : 2026-12-01

## Contexte
La CSP de la console impose `require-trusted-types-for 'script'`. MapLibre GL JS 6 démarre son Web Worker avec
`new Worker(url)` sur une chaîne : sans politique, le navigateur refuse et l'aperçu de carte ne s'affiche pas.
MapLibre manipule cette URL comme une chaîne (`endsWith`…), on ne peut donc pas lui passer un `TrustedScriptURL`.

## Décision
- Le worker (`maplibre-gl-worker.mjs`) est copié par le build dans `/maplibre/` et servi par la console (même origine).
- `installMaplibreWorkerPolicy()` (`frontend/src/app/core/trusted-types.ts`) crée la politique `default` avec seulement
  `createScriptURL`, qui n'accepte QUE cette URL (paramètres de requête ignorés) et renvoie `null` pour tout le reste.
  Pas de `createHTML` ni `createScript` : HTML et scripts restent refusés.
- CSP : `trusted-types angular angular#bundler default`, `worker-src 'self'`.
- Le contrôle d'attribution de MapLibre (qui écrit du HTML) est désactivé ; l'attribution est affichée par Angular.

## Conséquences
- Toute autre création de worker ou de script par URL est bloquée, comme avant.
- Test unitaire : `trusted-types.spec.ts`. À revoir si MapLibre accepte un jour un `TrustedScriptURL`.
