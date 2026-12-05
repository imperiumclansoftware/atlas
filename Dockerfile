# syntax=docker/dockerfile:1
# Atlas — image unique : console Angular, API Symfony et serveur de tuiles servis par FrankenPHP (Caddy + PHP 8.4),
# génération des tuiles par Planetiler (Java) à partir des extraits OpenStreetMap de Geofabrik.

ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1-php8.4-trixie
ARG JRE_IMAGE=eclipse-temurin:25-jre
ARG PLANETILER_VERSION=0.11.0
ARG PLANETILER_SHA256=42d76a2ce5c07eac2cde274990fac6068ccef46b51b2a1e62b6e6cbc5a66071c

FROM ${JRE_IMAGE} AS jre

# 1. Console Angular
FROM node:24-alpine AS front
WORKDIR /src
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund --ignore-scripts
COPY frontend/ ./
RUN npx ng build --configuration production

# 2. Ressources cartographiques (styles OpenMapTiles, sprites, polices) et Planetiler, empreintes vérifiées
FROM debian:trixie-slim AS assets
ARG PLANETILER_VERSION
ARG PLANETILER_SHA256
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl unzip && rm -rf /var/lib/apt/lists/*
COPY backend/bin/fetch-assets.sh /usr/local/bin/fetch-assets
RUN fetch-assets /assets
RUN curl -fsSL --retry 3 -o /planetiler.jar \
       "https://github.com/onthegomap/planetiler/releases/download/v${PLANETILER_VERSION}/planetiler.jar" \
    && echo "${PLANETILER_SHA256}  /planetiler.jar" | sha256sum -c -

# 3. Socle PHP commun
FROM ${FRANKENPHP_IMAGE} AS php-base
RUN install-php-extensions intl pdo_sqlite opcache apcu \
    && apt-get update \
    && apt-get install -y --no-install-recommends osmium-tool tzdata \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app

# 4. Dépendances PHP (sans les outils de dev)
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction
COPY backend/bin bin/
COPY backend/config config/
COPY backend/migrations migrations/
COPY backend/public public/
COPY backend/src src/
COPY backend/.env ./
RUN rm -f bin/dev-router.php bin/phpunit \
    && composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build DATABASE_URL="sqlite:///:memory:" \
       php bin/console cache:warmup --no-interaction

# 5. Image finale
FROM php-base
ARG PLANETILER_VERSION

LABEL io.atlas.planetiler.version="${PLANETILER_VERSION}" \
      org.opencontainers.image.title="Atlas" \
      org.opencontainers.image.description="Serveur de cartes vectorielles OpenStreetMap (PMTiles, OpenMapTiles) avec console d'administration" \
      org.opencontainers.image.source="https://github.com/imperiumclansoftware/atlas" \
      org.opencontainers.image.licenses="proprietary"

# Java (Planetiler) : JRE Temurin recopié de l'image officielle.
COPY --from=jre /opt/java/openjdk /opt/java/openjdk
COPY --from=assets /planetiler.jar /opt/planetiler/planetiler.jar
COPY --from=assets /assets /app/assets

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    DATABASE_URL=sqlite:////data/atlas.db \
    ATLAS_DATA_DIR=/data \
    ATLAS_ASSETS_DIR=/app/assets \
    JAVA_HOME=/opt/java/openjdk \
    ATLAS_JAVA_BIN=/opt/java/openjdk/bin/java \
    ATLAS_PLANETILER_JAR=/opt/planetiler/planetiler.jar \
    SERVER_NAME=:8080 \
    XDG_DATA_HOME=/data \
    XDG_CONFIG_HOME=/config \
    TZ=Europe/Paris

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-atlas.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/atlas-entrypoint
COPY docker/worker.sh /usr/local/bin/atlas-worker
COPY --from=vendor /app /app
COPY --from=front /src/dist/frontend/browser /app/spa

# Utilisateur non privilégié. Données persistantes (base SQLite, tuiles, extraits OSM, journaux, certificats) : volume /data.
RUN frankenphp validate --config /etc/caddy/Caddyfile --adapter caddyfile \
    && /opt/java/openjdk/bin/java -version \
    && useradd --uid 1000 --no-create-home --shell /usr/sbin/nologin atlas \
    && mkdir -p /data /config /app/var/log \
    && rm -rf /app/var/share \
    && ln -s /data/share /app/var/share \
    && ln -s /data/.env.prod.local /app/.env.prod.local \
    && cp /app/spa/index.html /app/spa/index.template.html \
    && chown -R atlas:atlas /data /config /app/var \
    && chown atlas:atlas /app/spa/index.html

USER atlas
VOLUME ["/data"]
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8081/api/health") === false ? 1 : 0);'

ENTRYPOINT ["atlas-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
