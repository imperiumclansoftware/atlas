# Atlas — serveur de cartes OpenStreetMap

Atlas sert des **tuiles vectorielles OpenStreetMap** (schéma OpenMapTiles, format PMTiles) et des **styles MapLibre**
prêts à l'emploi, pour les régions de votre choix. Tout se pilote depuis une **console web** intégrée : choix des
régions Geofabrik, génération et mises à jour automatiques, accès public ou par clé, aperçu de la carte et extraits de
code pour MapLibre, Leaflet, OpenLayers et QGIS. Une **visionneuse** plein écran permet de parcourir les jeux publiés :
choix du style, inspection des objets OpenMapTiles, couches de données à afficher ou masquer, limites des tuiles, lien
partageable vers une position.

La **documentation d'intégration** (Angular, PHP, React, Vue, Python, Node.js, C#, WPF, UWP, MAUI, Qt, Android, iOS…)
est servie par Atlas à l'adresse `/documentation/`, avec des exemples réglés sur le serveur.

Une seule image Docker : FrankenPHP (Caddy + PHP 8.4) pour la console, l'API et les tuiles ; Planetiler (Java 25) et
osmium pour la génération.

## Démarrer

```sh
docker compose up -d            # ou : docker run -d -p 8080:8080 -v atlas-data:/data iemperor/atlas
docker compose logs atlas       # jeton d'installation
```

1. Ouvrir http://localhost:8080 : la page **Installation** demande le jeton affiché dans les journaux et crée le premier
   administrateur.
2. **Réglages** : vérifier l'adresse publique (elle sert à construire les URL des TileJSON et des styles) et les origines
   autorisées.
3. **Jeux de tuiles → Nouveau jeu** : choisir une ou plusieurs régions, puis **Générer**. Commencer petit (Monaco, un
   département) : la première génération télécharge aussi les données mondiales de Planetiler (~850 Mo, une seule fois).

| Région | Extrait OSM | Durée indicative (8 cœurs) | Archive | Mémoire conseillée |
| --- | --- | --- | --- | --- |
| Monaco | 0,7 Mo | quelques secondes | 0,4 Mo | 1 Go |
| Une région française | 200 – 600 Mo | 5 – 15 min | 0,3 – 1 Go | 2 – 4 Go |
| France métropolitaine | 4,5 Go | 1 – 2 h | 6 – 8 Go | 8 Go et plus |
| Europe | 33 Go | plusieurs heures | plusieurs dizaines de Go | 32 Go **libres** et plus |

Planetiler a besoin d'un tas Java et de cache système, chacun d'environ la moitié de la taille de l'extrait. Par défaut
Atlas donne au tas la moitié de la mémoire libre au lancement ; le journal de génération indique la mémoire disponible et
prévient si la zone est trop grande. Un arrêt « code 137 » signifie que le système a tué Java faute de mémoire.

## Fichier Docker Compose

Enregistrer ce fichier sous `compose.yaml`, puis `docker compose up -d` et `docker compose logs atlas` (jeton
d'installation).

```yaml
# Atlas — serveur de cartes OpenStreetMap
services:
  atlas:
    image: iemperor/atlas:0.1.0        # version figée ; « latest » suit la dernière publication
    container_name: atlas
    restart: unless-stopped
    ports:
      - '8080:8080'                    # HTTP ; derrière un reverse proxy, '127.0.0.1:8080:8080' suffit
    volumes:
      - atlas-data:/data               # base, tuiles, extraits OSM, journaux, secret, certificats
    environment:
      TZ: Europe/Paris
      # Adresse publique : affichée avec le lien d'installation (à régler aussi dans Réglages).
      APP_URL: https://cartes.exemple.fr
      # Reverse proxy (Nginx, Traefik, Caddy…) qui termine TLS : ses adresses, pour les en-têtes X-Forwarded-*.
      TRUSTED_PROXIES: '127.0.0.1,172.16.0.0/12'
      # Jeton d'installation fixe (facultatif ; sinon un jeton est généré et affiché dans les journaux).
      # SETUP_TOKEN: un-long-jeton-aleatoire
      # Console servie sous un sous-chemin par le reverse proxy (qui retire le préfixe).
      # ATLAS_BASE_PATH: /cartes/
    # Les générations ont besoin de mémoire (voir le tableau ci-dessus) : ne pas plafonner sous ce besoin.
    stop_grace_period: 30s
    logging:
      driver: json-file
      options: { max-size: 10m, max-file: '3' }

volumes:
  atlas-data:
```

**Sans reverse proxy, en HTTPS automatique** (certificat Let's Encrypt conservé dans `/data`) : le nom de domaine
doit pointer sur le serveur et les ports 80 et 443 être libres.

```yaml
    ports:
      - '80:80'
      - '443:443'
      - '443:443/udp'                  # HTTP/3
    environment:
      SERVER_NAME: cartes.exemple.fr
      APP_URL: https://cartes.exemple.fr
```

**Séparer la génération du service des tuiles** (deux conteneurs sur le même volume) : `DISABLE_WORKER: '1'` sur le
conteneur exposé, et un second service identique sans `ports` qui exécute les générations.

Mise à jour : changer le numéro de version de `image`, puis `docker compose pull && docker compose up -d` ; les
migrations de la base s'appliquent au démarrage.

## Ce que sert Atlas

| URL | Contenu |
| --- | --- |
| `/tiles/index.json` | Catalogue des jeux accessibles |
| `/tiles/{jeu}.json` | TileJSON 3.0 |
| `/tiles/{jeu}/{z}/{x}/{y}.pbf` | Tuile vectorielle (MVT, gzip) ; 204 si vide |
| `/styles/{style}/{jeu}.json` | Style MapLibre : `bright`, `positron`, `dark-matter` ; `?lang=fr` ou `?lang=local` |
| `/styles/{style}/sprite[@2x].{json,png}` | Sprites |
| `/fonts/{police}/{début}-{fin}.pbf` | Glyphes (Noto Sans, Metropolis) |

Jeu « Clé requise » : ajouter `?key=atl_…` (ou l'en-tête `X-Api-Key`). La clé se propage dans les URL du TileJSON et du
style. Une clé peut être limitée à certains jeux et à certaines origines (`https://site.fr`, `https://*.site.fr`).

Toute carte doit afficher **« © OpenMapTiles © contributeurs OpenStreetMap »** (données ODbL, schéma CC-BY).

## Variables d'environnement

| Variable | Défaut | Rôle |
| --- | --- | --- |
| `SERVER_NAME` | `:8080` | `:8080` derrière un reverse proxy ; un nom de domaine active HTTPS automatique (80/443) |
| `TRUSTED_PROXIES` | — | IP ou plages du reverse proxy (en-têtes `X-Forwarded-*`) |
| `APP_SECRET` | généré dans `/data` | Secret Symfony |
| `SETUP_TOKEN` | généré au démarrage | Jeton d'installation fixe (sinon affiché dans les journaux) |
| `APP_URL` | — | Adresse publique, pour afficher le lien d'installation complet |
| `ATLAS_BASE_PATH` | `/` | Sous-chemin de la console derrière un reverse proxy qui retire le préfixe (ex. `/cartes/`) ; régler aussi l'adresse publique |
| `DISABLE_WORKER` | `0` | `1` : ne pas lancer le processus de génération dans ce conteneur |

Volume `/data` : base SQLite, archives `tiles/`, extraits `sources/`, journaux `logs/`, configuration `runtime/`.
Prévoir l'espace disque : environ 3 fois la taille des extraits pendant une génération.

Créer un administrateur en ligne de commande (mot de passe oublié, accès de secours) :
`docker exec -it atlas php bin/console app:user:create admin@exemple.fr`.

## Développement

Backend (`backend/`, Symfony 8.1, PHP 8.4) :

```sh
composer install
bin/fetch-assets.sh                                # styles, sprites, polices dans var/assets
php bin/console doctrine:migrations:migrate -n
php -S 127.0.0.1:8020 bin/dev-router.php           # API + serveur de tuiles
php bin/console app:worker                         # générations (Java + planetiler.jar + osmium : ATLAS_PLANETILER_JAR, ATLAS_JAVA_BIN)
```

Frontend (`frontend/`, Angular 22, IC Angular UiKit) : `npm ci && npx ng serve` (http://localhost:4200, `/api`,
`/tiles`, `/styles`, `/fonts` relayés vers :8020).

Vérifications : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`,
`php bin/phpunit` ; `npm audit`, `npx ng lint`, `npx ng test --watch=false`, `npx ng build`.

## Architecture

- `backend/src/Tiles/` — serveur de tuiles (sans noyau Symfony), lecteur PMTiles, styles, configuration d'exécution.
- `backend/src/Build/` — pipeline de génération (téléchargement vérifié MD5, osmium, Planetiler, publication atomique) et worker.
- `backend/src/Controller/Admin/` — API de la console (`ROLE_ADMIN`).
- `frontend/src/app/` — console : tableau de bord, jeux, visionneuse, générations, clés, réglages, comptes.
- Décisions : `docs/adr/` (UUID v7, session, rôle unique, Trusted Types et MapLibre, serveur de tuiles).

Sécurité : guidelines de l'équipe (skill `symfony-angular-security`) — Argon2id, session `HttpOnly` + CSRF double submit,
refus par défaut, DTO validés, CSP stricte avec Trusted Types, clés stockées en SHA-256, jetons d'aperçu HMAC.

## Licences des données et ressources

- Données © contributeurs OpenStreetMap, ODbL ; extraits Geofabrik.
- Schéma OpenMapTiles CC-BY 4.0 ; styles OSM Bright, Positron, Dark Matter (BSD-3-Clause / CC-BY 4.0).
- Polices Noto Sans et Metropolis (SIL OFL) ; Planetiler (Apache-2.0) ; MapLibre GL JS (BSD-3-Clause).
