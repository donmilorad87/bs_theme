#!/usr/bin/env bash
# Builds the production bundle into $RELEASE_DIR:
#   themes/blazing-sun     the theme
#   plugins/bs-*           every bs-* plugin
# Only files known to git (never vendor/, node_modules/ or other ignored files), minus tests, docs and the
# sources of the asset builds (the built js/ and css/ next to them are committed and are what the site loads),
# plus `composer install --no-dev` from the committed composer.lock files.
# Env: RELEASE_DIR (default: release), RELEASE_VERSION (e.g. 1.2.3: written into the theme's style.css)
set -euo pipefail
cd "$(dirname "$0")/.."

release_dir="${RELEASE_DIR:-release}"
theme_src=wp-content/themes/blazing-sun
theme="$release_dir/themes/blazing-sun"
# Development-only paths, relative to the theme's or a plugin's folder.
dev_only='^(tests/|Documentation/|docs/|wp-content/|\.phpunit\.cache/|phpunit\.xml$|package(-lock)?\.json$|vitest\.config\.js$|\.gitignore$|assets/[^/]+/vite/|assets/_(admin-)?shared/|assets/(package[^/]*\.json|eslint\.config\.mjs|tsconfig\.base\.json|\.stylelintrc\.json)$)'

[[ -f "$theme_src/composer.lock" ]] || { echo "$theme_src/composer.lock is missing: run composer install there and commit it" >&2; exit 1; }
[[ -f "$theme_src/assets/frontend/js/app.js" ]] || { echo "Built assets are missing ($theme_src/assets/frontend/js/app.js): build and commit them" >&2; exit 1; }

rm -rf "$release_dir"
mkdir -p "$theme" "$release_dir/plugins"

# copy_code <source dir> <target dir>: tracked + new-but-not-ignored files, so a local build matches CI's.
copy_code() {
	git -C "$1" ls-files --cached --others --exclude-standard -z \
		| { grep -zvE "$dev_only" || true; } \
		| rsync -a --from0 --ignore-missing-args --files-from=- "$1/" "$2/"
}

# install_vendor <dir>: runtime dependencies only; vendor/ is never served over HTTP.
install_vendor() {
	composer install --working-dir="$1" --no-dev --optimize-autoloader --no-interaction --no-progress
	rm -f "$1/composer.json" "$1/composer.lock"
	printf 'Require all denied\n' > "$1/vendor/.htaccess"
}

copy_code "$theme_src" "$theme"
install_vendor "$theme"
if [[ -n "${RELEASE_VERSION:-}" ]]; then
	[[ "$RELEASE_VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "RELEASE_VERSION must look like 1.2.3" >&2; exit 1; }
	sed -i -E "s/^Version:.*/Version: $RELEASE_VERSION/" "$theme/style.css"
	grep -qx "Version: $RELEASE_VERSION" "$theme/style.css" || { echo "style.css has no Version: line to stamp" >&2; exit 1; }
fi

for plugin_src in wp-content/plugins/bs-*/; do
	plugin="$release_dir/plugins/$(basename "$plugin_src")"
	mkdir -p "$plugin"
	copy_code "${plugin_src%/}" "$plugin"
	if [[ -f "$plugin/composer.lock" ]]; then
		install_vendor "$plugin"
	fi
	rm -f "$plugin/composer.json" # plugins without dependencies keep theirs only for development
done

# Self-check: what must be in the bundle, and what must never be.
[[ -f "$theme/vendor/autoload.php" && -f "$theme/functions.php" && -f "$theme/assets/frontend/css/app.css" ]] \
	|| { echo "Bundle is incomplete: theme code, vendor/ or built assets are missing" >&2; exit 1; }
[[ -f "$release_dir/plugins/bs-store/vendor/autoload.php" ]] || { echo "Bundle is incomplete: bs-store/vendor is missing" >&2; exit 1; }
leaked="$(find "$release_dir" \( -name node_modules -o -name tests -o -name phpunit.xml -o -name '.env*' -o -name composer.json \) \
	-not -path '*/vendor/*' -print -quit)"
[[ -z "$leaked" ]] || { echo "Development file in the bundle: $leaked" >&2; exit 1; }

echo "Bundle: $release_dir ($(find "$release_dir" -type f | wc -l) files, $(du -sh "$release_dir" | cut -f1))"
