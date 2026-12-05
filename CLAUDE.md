# Atlas

Serveur de cartes OpenStreetMap (tuiles vectorielles PMTiles / OpenMapTiles générées par Planetiler à partir de Geofabrik)
avec console d'administration web. Basé sur secure-skeleton (Symfony 8.1 / PHP 8.4 + Angular 22, IC Angular UiKit).
Interface en français. Avant toute modification, appliquer la skill `symfony-angular-security` (règles DOIT / DEVRAIT).

- Backend : `backend/` — vérifs : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit`
- Frontend : `frontend/` — vérifs : `npx ng lint`, `npx ng test --watch=false`, `npx ng build`
- Image : `docker build -t atlas:dev .` (Dockerfile à la racine, `docker/` : Caddyfile, entrypoint, worker)
- Décisions d'architecture : `docs/adr/`
- Le serveur de tuiles (`public/tiles.php`, `src/Tiles/`) ne charge PAS le noyau Symfony : pas de service, pas de Doctrine.
  Toute donnée dont il a besoin passe par `RuntimeConfigWriter` → `<données>/runtime/config.json`.
- Schéma : migrations Doctrine (SQLite), jamais `schema:update`.
