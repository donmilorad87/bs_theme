#!/usr/bin/env bash
# Deploys WordPress + the Blazing Sun theme + the bs-* plugins (bundle from scripts/build-release.sh) to production over SSH:
#   1. checks the server (WP-CLI present); downloads WordPress core if the folder has none yet
#   2. wp-config.php: created on first deploy (fresh salts), DB credentials re-synced from GitHub secrets every deploy
#   3. is WordPress installed? (only after step 2 proved the DB credentials — never reinstalls over a bad password)
#   4. installed: maintenance mode on + core update to the latest release
#      first deploy: wp core install (admin from secrets); every deploy: pretty permalinks + .htaccess if missing
#   5. rsync of the theme and the bs-* plugins: only changed files are sent, files removed from them are deleted
#   6. first deploy: theme activated; every deploy: static page cache emptied, core update-db
#   7. maintenance mode off, then docker/smoke-test.sh against the live site
# Only wp-content/themes/blazing-sun and wp-content/plugins/bs-* are ever overwritten: uploads, other plugins and
# themes are never touched. The theme's translations/ (edited in wp-admin → Languages) only receives files it
# does not have yet. Plugins are switched on in wp-admin (Blazing Sun Theme → Add-ons), not here.
# If a step after maintenance-on fails, the site stays in maintenance (WordPress itself lifts it after 10 minutes).
#
# Env: SSH_HOST SSH_PORT SSH_USER DEPLOY_PATH SSH_KEY_FILE DB_NAME DB_USER DB_PASSWORD [DB_HOST=localhost]
#      first deploy also: WP_ADMIN_USER WP_ADMIN_PASSWORD WP_ADMIN_EMAIL
#      optional: SITE_URL WP_CLI RELEASE_DIR KNOWN_HOSTS_FILE
set -euo pipefail
cd "$(dirname "$0")/.."

: "${SSH_HOST:?missing}" "${SSH_PORT:?missing}" "${SSH_USER:?missing}" "${DEPLOY_PATH:?missing}" "${SSH_KEY_FILE:?missing}"
: "${DB_NAME:?missing}" "${DB_USER:?missing}" "${DB_PASSWORD:?missing}"
DB_HOST="${DB_HOST:-localhost}"
SITE_URL="${SITE_URL:-https://wordpress.blazingsun.space}"
WP_CLI="${WP_CLI:-wp}"
RELEASE_DIR="${RELEASE_DIR:-release}"
KNOWN_HOSTS_FILE="${KNOWN_HOSTS_FILE:-$PWD/deploy/known_hosts}"
theme=blazing-sun
summary="${GITHUB_STEP_SUMMARY:-/dev/null}"

[[ -f "$RELEASE_DIR/themes/$theme/style.css" && -f "$RELEASE_DIR/themes/$theme/vendor/autoload.php" ]] \
	|| { echo "No release bundle in $RELEASE_DIR — run scripts/build-release.sh first" >&2; exit 1; }
[[ "$DEPLOY_PATH" != /* && "$DEPLOY_PATH" != *..* ]] \
	|| { echo "DEPLOY_PATH must be relative to the SSH home and contain no '..' (got: $DEPLOY_PATH)" >&2; exit 1; }

ssh_opts=(-p "$SSH_PORT" -i "$SSH_KEY_FILE" -o BatchMode=yes -o IdentitiesOnly=yes
	-o StrictHostKeyChecking=yes -o UserKnownHostsFile="$KNOWN_HOSTS_FILE" -o ConnectTimeout=30 -o ConnectionAttempts=4)
# remote <script>: runs a bash script in DEPLOY_PATH on the server. The script travels over stdin,
# so secrets inside it never appear on a command line on this machine.
remote() {
	ssh "${ssh_opts[@]}" "$SSH_USER@$SSH_HOST" "cd $(printf '%q' "$DEPLOY_PATH") && bash -euo pipefail -s" <<< "$1"
}
q() { printf '%q' "$1"; } # shell-quotes a value for the remote script
wp="$WP_CLI --skip-plugins --skip-themes" # never let a broken plugin/theme stop the deploy itself

echo "▶ Checking the server"
remote "command -v $WP_CLI > /dev/null || { echo 'WP-CLI ($WP_CLI) not found on the server' >&2; exit 1; }"

echo "▶ WordPress core files"
remote "
	if [[ ! -f wp-load.php ]]; then
		rm -f default.php # the hosting panel's placeholder page
		$wp core download
	else
		echo '  present'
	fi
"

# Before the "installed?" check, so a rotated DB password (or a fix after a failed deploy) is picked up first.
# The credentials are tested before anything is written: a typo in a GitHub secret must not take the live site down.
echo "▶ wp-config.php"
remote "
	export BS_DB_NAME=$(q "$DB_NAME") BS_DB_USER=$(q "$DB_USER") BS_DB_PASSWORD=$(q "$DB_PASSWORD") BS_DB_HOST=$(q "$DB_HOST")
	php -r '
		mysqli_report(MYSQLI_REPORT_OFF);
		[\$host, \$port] = array_pad(explode(\":\", getenv(\"BS_DB_HOST\"), 2), 2, 3306);
		\$db = @new mysqli(\$host, getenv(\"BS_DB_USER\"), getenv(\"BS_DB_PASSWORD\"), getenv(\"BS_DB_NAME\"), (int) \$port);
		if (\$db->connect_errno) { fwrite(STDERR, \"Cannot connect with the DB_* settings: \" . \$db->connect_error . PHP_EOL); exit(1); }
		echo \"  DB credentials work\", PHP_EOL;
	'
	if [[ ! -f wp-config.php ]]; then
		$wp config create --dbname=$(q "$DB_NAME") --dbuser=$(q "$DB_USER") --dbpass=$(q "$DB_PASSWORD") --dbhost=$(q "$DB_HOST") --extra-php <<'PHP'
define('DISALLOW_FILE_EDIT', true);
define('WP_ENVIRONMENT_TYPE', 'production');
PHP
		chmod 600 wp-config.php
		echo '  created (new salts)'
	else
		# Re-sync from GitHub secrets so a rotated DB password only needs a redeploy. Salts stay as they are.
		$wp config set DB_NAME $(q "$DB_NAME") --quiet
		$wp config set DB_USER $(q "$DB_USER") --quiet
		$wp config set DB_PASSWORD $(q "$DB_PASSWORD") --quiet
		$wp config set DB_HOST $(q "$DB_HOST") --quiet
		echo '  DB credentials synced'
	fi
"

# The DB connection was proven just above (the step stops otherwise), so "not installed" really means no WordPress tables.
# (Not `wp db query`: the host disables proc_open, so WP-CLI cannot run the mysql client.)
state=$(remote "$wp core is-installed > /dev/null 2>&1 && echo installed || echo not-installed" \
	| tail -n 1) # last line only: PHP notices from WP-CLI must not change the answer
echo "  WordPress on the server: $state"
if [[ "$state" == not-installed ]]; then
	: "${WP_ADMIN_USER:?missing (needed to install WordPress)}" "${WP_ADMIN_PASSWORD:?missing}" "${WP_ADMIN_EMAIL:?missing}"
fi

maintenance=off
on_exit() {
	local status=$?
	if (( status != 0 )) && [[ "$maintenance" == on ]]; then
		echo "::error title=Deploy failed — site left in maintenance mode::Fix the cause and redeploy, or run: cd $DEPLOY_PATH && wp maintenance-mode deactivate"
		echo "### ❌ Deploy failed — the site is in **maintenance mode** until a redeploy or \`wp maintenance-mode deactivate\` (WordPress lifts it by itself after 10 minutes)" >> "$summary"
	fi
}
trap on_exit EXIT

if [[ "$state" == installed ]]; then
	echo "▶ Maintenance mode on"
	remote "$wp maintenance-mode activate"
	maintenance=on

	echo "▶ WordPress core update"
	# `wp core update` removes .maintenance itself when it installs a release: switch it back on for the file sync.
	remote "$wp core update && $wp core version --extra && { $wp maintenance-mode is-active || $wp maintenance-mode activate; }"
else
	echo "▶ Installing WordPress (first deploy)"
	remote "
		$wp core install --url=$(q "$SITE_URL") --title='Blazing Sun' --admin_user=$(q "$WP_ADMIN_USER") \
			--admin_password=$(q "$WP_ADMIN_PASSWORD") --admin_email=$(q "$WP_ADMIN_EMAIL") --skip-email
	"
fi

# /wp-json/ needs pretty permalinks + the WordPress block in .htaccess. Checked every deploy, changed only when missing.
# Not `wp rewrite structure`: it re-launches WP-CLI, and the host disables proc_open. wp-cli.yml tells WP-CLI the host
# runs mod_rewrite, so `rewrite flush --hard` writes .htaccess.
echo "▶ Permalinks (.htaccess), uploads never run as PHP"
remote "
	[[ -f wp-cli.yml ]] || printf 'apache_modules:\n  - mod_rewrite\n' > wp-cli.yml
	if [[ -z \"\$($wp option get permalink_structure 2> /dev/null | tail -n 1)\" ]] || ! grep -q 'BEGIN WordPress' .htaccess 2> /dev/null; then
		$wp option update permalink_structure '/%postname%/'
		$wp rewrite flush --hard
	else
		echo '  already set'
	fi
	mkdir -p wp-content/uploads
	[[ -f wp-content/uploads/.htaccess ]] || printf '<FilesMatch \"\\.(php|phtml|phar)\$\">\n\tRequire all denied\n</FilesMatch>\n' > wp-content/uploads/.htaccess
"

echo "▶ Uploading the theme and the bs-* plugins (rsync)"
started=$SECONDS
remote "mkdir -p wp-content/themes/$theme/translations wp-content/plugins"
rsync_code=(rsync -rlz --checksum --delete --omit-dir-times --no-perms --no-owner --no-group '--chmod=D755,F644'
	--itemize-changes --stats -e "ssh ${ssh_opts[*]}")
target="$SSH_USER@$SSH_HOST:$DEPLOY_PATH/wp-content"
# No trailing slash on the sources: --delete then only cleans inside blazing-sun/ and each bs-*/, never their neighbours.
"${rsync_code[@]}" --exclude="/$theme/translations/" "$RELEASE_DIR/themes/$theme" "$target/themes/" > rsync.log
"${rsync_code[@]}" "$RELEASE_DIR"/plugins/bs-* "$target/plugins/" >> rsync.log
# Translations are edited on the live site: add new files, never overwrite or delete.
rsync -rlz --ignore-existing --no-perms --chmod=D755,F644 --itemize-changes -e "ssh ${ssh_opts[*]}" \
	"$RELEASE_DIR/themes/$theme/translations/" "$target/themes/$theme/translations/" >> rsync.log
grep -m 300 -E '^(<f|\*deleting)' rsync.log || true # only shows the list; rsync's own status is checked above
transferred=$(grep -c '^<f' rsync.log || true)
deleted=$(grep -c '^\*deleting' rsync.log || true)
echo "  $transferred files sent, $deleted deleted in $((SECONDS - started))s"

echo "▶ Theme, page cache, database upgrade"
remote "
	$([[ "$state" == not-installed ]] && echo "$wp theme activate $theme")
	rm -rf wp-content/cache/bs-static # pages saved with the previous release's assets; rebuilt on the next visit
	$wp core update-db
"

if [[ "$maintenance" == on ]]; then
	echo "▶ Maintenance mode off"
	remote "if $wp maintenance-mode is-active; then $wp maintenance-mode deactivate; fi"
	maintenance=off
fi

echo "▶ Smoke test $SITE_URL"
BASE_URL="$SITE_URL" docker/smoke-test.sh
config_body=$(curl --silent --max-time 30 "$SITE_URL/wp-config.php" || true)
[[ "$config_body" != *DB_PASSWORD* ]] \
	|| { echo "::error title=wp-config.php is public::$SITE_URL/wp-config.php shows its source — PHP is not running" >&2; exit 1; }

core_version=$(remote "$wp core version" | tail -n 1) # last line only: skip PHP notices
{
	echo "### 🚀 Deployed to $SITE_URL"
	echo "- WordPress **$core_version**, files sent: **$transferred**, deleted: **$deleted** ($((SECONDS - started))s)"
	echo "- Smoke test passed (\`docker/smoke-test.sh\`), \`wp-config.php\` not readable"
	[[ "$state" == not-installed ]] && echo "- First deploy: WordPress installed (admin user \`$WP_ADMIN_USER\`), theme activated"
	echo
} >> "$summary"
