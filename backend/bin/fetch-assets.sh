#!/bin/sh
# Télécharge les ressources cartographiques embarquées (styles OpenMapTiles, sprites, polices de glyphes)
# dans le dossier donné (défaut : var/assets). Versions et empreintes SHA-256 figées : toute modification
# de l'archive en amont fait échouer le build.
#
#   bin/fetch-assets.sh [dossier]
set -eu

DEST="${1:-$(dirname "$0")/../var/assets}"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

fetch() { # url sha256 fichier
	curl -fsSL --retry 3 -o "$WORK/$3" "$1"
	echo "$2  $WORK/$3" | sha256sum -c >/dev/null || { echo "Empreinte inattendue pour $1" >&2; exit 1; }
}

mkdir -p "$DEST/styles" "$DEST/fonts"

# id | nom affiché | dépôt | version | sha256 de l'archive
while IFS='|' read -r id name repo version sum; do
	[ -n "$id" ] || continue
	fetch "https://github.com/openmaptiles/$repo/releases/download/$version/$version.zip" "$sum" "$id.zip"
	rm -rf "$DEST/styles/$id" && mkdir -p "$DEST/styles/$id"
	unzip -q -o "$WORK/$id.zip" 'style-local.json' 'sprite*' -d "$DEST/styles/$id"
	mv "$DEST/styles/$id/style-local.json" "$DEST/styles/$id/style.json"
	# Nom affiché dans la console ; les URL de source, polices et sprites sont réécrites à chaque requête.
	sed -i "0,/\"name\": *\"[^\"]*\"/s//\"name\": \"$name\"/" "$DEST/styles/$id/style.json"
	printf '{"id":"%s","name":"%s","source":"https://github.com/openmaptiles/%s","version":"%s","license":"BSD-3-Clause (code), CC-BY 4.0 (design)"}\n' \
		"$id" "$name" "$repo" "$version" > "$DEST/styles/$id/about.json"
done <<'EOF'
bright|OSM Bright|osm-bright-gl-style|v1.11|8eea49634d5a99125657162e4ddd4e4fba15b75f67512b9cc66ea7453d386d1b
positron|Positron|positron-gl-style|v1.9|df29ebd4372d10df982d8f72a7ce13f200d2daa0b1f60281c4f30cc914aba3a5
dark-matter|Dark Matter|dark-matter-gl-style|v1.9|23f8803e6010c2f159bc25fbccf0ccfc9fcbd8da1024a77767940f57e46320dc
EOF

# Polices utilisées par ces styles (OFL) : Noto Sans et Metropolis.
fetch https://github.com/openmaptiles/fonts/releases/download/v2.0/v2.0.zip \
	3a7a6c2dcd940a840aa6ffac8f39758252a667a0b329945b071fb44bf00e7f47 fonts.zip
unzip -q -o "$WORK/fonts.zip" 'Noto Sans *' 'Metropolis *' -d "$DEST/fonts"

echo "Ressources installées dans $DEST"
