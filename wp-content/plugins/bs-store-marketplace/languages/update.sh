#!/usr/bin/env bash
# Re-extracts every translatable string of BS Marketplace into bs-store-marketplace.pot,
# merges it into each bs-store-marketplace-<locale>.po (existing translations are kept,
# new strings arrive empty) and compiles the .mo files.
# Run from anywhere; needs the Docker stack (for WP-CLI) and gettext.
# No JSON files are built: the plugin's JavaScript does not use wp.i18n.
set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "$dir/../../../.." && pwd)"

# WP-CLI runs as root in the container; hand the POT back to the host user.
(cd "$root" && docker compose exec -T wordpress bash -lc \
	"cd /var/www/html/wp-content/plugins/bs-store-marketplace && wp --allow-root i18n make-pot . languages/bs-store-marketplace.pot --domain=bs-store-marketplace --exclude=vendor,node_modules,tests --skip-audit && chown $(id -u):$(id -g) languages/bs-store-marketplace.pot")

for po in "$dir"/bs-store-marketplace-*.po; do
	[ -e "$po" ] || continue
	msgmerge --update --backup=none --no-fuzzy-matching --quiet "$po" "$dir/bs-store-marketplace.pot"
	msgfmt --check-format -o "${po%.po}.mo" "$po"
	echo "$(basename "$po"): $(msgfmt --statistics -o /dev/null "$po" 2>&1)"
done
