#!/bin/sh
# Processus de fond : générations de tuiles et mises à jour planifiées. Relancé s'il s'arrête.
cd /app
while :; do
	php -d memory_limit=512M bin/console app:worker --no-interaction || echo "Processus de génération arrêté (code $?), relance dans 10 s" >&2
	sleep 10
done
