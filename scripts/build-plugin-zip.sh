#!/usr/bin/env bash
# Builds the installable plugin zip: a fresh production build and only the
# files the plugin needs. The zip holds one folder, circleone-puhuri/.
set -euo pipefail
cd "$(dirname "$0")/.."

slug="circleone-puhuri"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT

# Always package a fresh production build: a running dev watcher can leave
# development-mode files in build/ that break the frontend when shipped.
npm run build

mkdir "$stage/$slug"
cp "$slug.php" readme.txt LICENSE "$stage/$slug/"
cp -R build includes languages "$stage/$slug/"

# The icons are inlined in the built stylesheet, so their license goes along.
cp src/listen/icons/LICENSE-phosphor.txt "$stage/$slug/"

# Translation sources are not needed on a site, only the compiled files.
rm -f "$stage/$slug"/languages/*.po "$stage/$slug"/languages/*.pot

for needed in "$slug.php" build/blocks-manifest.php build/listen/block.json build/listen/render.php build/listen/view.js build/listen/style-index.css includes/class-github-updater.php "languages/$slug-fi.mo" LICENSE LICENSE-phosphor.txt readme.txt; do
	if [ ! -s "$stage/$slug/$needed" ]; then
		echo "ERROR: $needed is missing from the package" >&2
		exit 1
	fi
done

rm -f "$slug.zip"
( cd "$stage" && zip -r -q -X "$OLDPWD/$slug.zip" "$slug" )

unzip -l "$slug.zip"
