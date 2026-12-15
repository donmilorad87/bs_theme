#!/usr/bin/env bash
# Re-extracts every translatable string of the theme into blazing-sun.pot,
# merges it into each <locale>.po (existing translations are kept, new
# strings arrive empty) and compiles the .mo files.
# Run from anywhere; needs the Docker stack (for WP-CLI) and gettext.
set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "$dir/../../../.." && pwd)"

(cd "$root" && docker compose exec -T wordpress bash -lc \
	'cd /var/www/html/wp-content/themes/blazing-sun && wp --allow-root i18n make-pot . languages/blazing-sun.pot --domain=blazing-sun --exclude=vendor,node_modules,tests,"assets/*/vite",assets/_shared,assets/_admin-shared --skip-audit')

for po in "$dir"/*.po; do
	msgmerge --update --backup=none --no-fuzzy-matching --quiet "$po" "$dir/blazing-sun.pot"
	msgfmt --check-format -o "${po%.po}.mo" "$po"
	echo "$(basename "$po"): $(msgfmt --statistics -o /dev/null "$po" 2>&1)"
done
