# ADR 0005 — Tuiles PMTiles servies par un point d'entrée PHP hors noyau Symfony

- Statut : accepté
- Date : 2026-12-01

## Contexte
Il faut servir des tuiles vectorielles OpenStreetMap, générées à la demande pour des régions choisies, dans une image
Docker unique, avec contrôle d'accès (jeux publics ou à clé, origines autorisées) piloté par la console.

## Décision
- **Génération** : Planetiler (profil OpenMapTiles) à partir des extraits Geofabrik, fusionnés par osmium s'il y en a
  plusieurs. Sortie : une archive **PMTiles v3** par jeu, remplacée atomiquement (`rename`) à chaque génération.
- **Service** : `public/tiles.php` + `App\Tiles\TileServer`, sans démarrer Symfony (autoload + lecture de fichier).
  Lecteur PMTiles maison (`App\Tiles\PmTiles`), répertoires décodés mis en cache dans APCu. Les tuiles gzip sont
  transmises telles quelles (`Content-Encoding: gzip`).
- **Configuration** : la console écrit `<données>/runtime/config.json` (écriture atomique) à chaque changement ; le
  serveur de tuiles la relit (cache APCu indexé sur la date du fichier). Les clés n'y figurent que par empreinte SHA-256.
- **Aperçu console** : jetons signés HMAC-SHA256 (1 h, un seul jeu), secret propre à l'instance.
- **Base** : SQLite (WAL, `busy_timeout`) dans le volume, partagée par l'API et le worker ; migrations Doctrine au démarrage.
- **Worker** : `app:worker`, une génération à la fois (verrou `symfony/lock`), relancé par l'entrypoint.

## Alternatives écartées
- Martin / tileserver-gl : un binaire de plus, rechargement à chaud de la configuration et contrôle d'accès par clé à
  réécrire ou à confier à un proxy.
- Rendu raster : coût CPU et disque bien supérieurs, inutile pour MapLibre / OpenLayers / QGIS.

## Conséquences
- Une seule image (FrankenPHP Debian + JRE 25 + Planetiler + osmium + polices), environ 1,6 Go décompressée.
- Le débit dépend de PHP : suffisant pour un usage interne ou modéré ; derrière un CDN, les tuiles publiques sont
  cachables (`Cache-Control: public`, URL versionnées `?v=`).
- Le format OpenMapTiles impose l'attribution « © OpenMapTiles © OpenStreetMap contributors », ajoutée au TileJSON.
- HTTPS : pas de redirection côté Symfony (`forced_ssl` retiré) ; Caddy redirige en mode HTTPS automatique
  (`SERVER_NAME=domaine`), sinon c'est au reverse proxy de le faire. HSTS est posé par Caddy sur toutes les réponses.
- Sous-chemin : la console n'utilise que des URL relatives à `<base href>`, réglée au démarrage par `ATLAS_BASE_PATH`.
