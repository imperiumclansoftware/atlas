#!/bin/sh
# Démarrage du conteneur : secret, base de données, configuration du serveur de tuiles, jeton d'installation, worker.
set -eu
cd /app
DATA=/data
mkdir -p "$DATA/tiles" "$DATA/sources" "$DATA/tmp" "$DATA/logs" "$DATA/runtime" "$DATA/share" "$DATA/cache"

# APP_SECRET : variable d'environnement, sinon secret aléatoire généré une fois et conservé dans le volume.
# Il est aussi écrit dans /data/.env.prod.local (lien /app/.env.prod.local), que Symfony lit dans TOUS les
# processus (un « docker exec … php bin/console » ne passe pas par ce script). Une vraie variable reste prioritaire.
if [ -z "${APP_SECRET:-}" ]; then
	if [ ! -s "$DATA/.app_secret" ]; then
		(umask 077 && php -r 'echo bin2hex(random_bytes(32));' > "$DATA/.app_secret")
	fi
	APP_SECRET="$(cat "$DATA/.app_secret")"
	export APP_SECRET
	(umask 077 && printf 'APP_SECRET=%s\n' "$APP_SECRET" > "$DATA/.env.prod.local")
else
	rm -f "$DATA/.env.prod.local"
fi

if [ "$#" -gt 0 ] && [ "$1" != "frankenphp" ]; then
	exec "$@" # ex. : docker exec … php bin/console app:user:create …
fi

# Console servie sous un sous-chemin (reverse proxy qui retire le préfixe) : ATLAS_BASE_PATH=/cartes/.
BASE_PATH="${ATLAS_BASE_PATH:-/}"
case "$BASE_PATH" in
	/*/ | /) ;;
	*) echo "ATLAS_BASE_PATH doit commencer et finir par « / » (ex. /cartes/)." >&2; exit 1 ;;
esac
if ! printf '%s' "$BASE_PATH" | grep -Eq '^[A-Za-z0-9/._~-]+$'; then
	echo "ATLAS_BASE_PATH contient des caractères non admis." >&2
	exit 1
fi
sed "s#<base href=\"[^\"]*\">#<base href=\"$BASE_PATH\">#" /app/spa/index.template.html > /app/spa/index.html

php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console app:runtime:write --no-interaction
php bin/console app:setup:token --no-interaction --url "${APP_URL:-}"

if [ "${DISABLE_WORKER:-0}" != "1" ]; then
	/usr/local/bin/atlas-worker &
fi

exec "$@"
