#!/usr/bin/env bash
# Sets up the Gobo marketing site on a WordPress install that has WP-CLI.
#
#   ./site/setup.sh /path/to/wordpress            build or update the site
#   ./site/setup.sh /path/to/wordpress --reset    also wipe and reload the demo's sample tour
#                                                  (run nightly from cron to clear visitors' RSVPs and votes)
#
# Optional, as environment variables:
#   GOBO_LITE_ZIP, GOBO_PRO_ZIP   install these release zips instead of the repo folders (recommended)
#   GOBO_REPO                     another checkout of the plugins
# Site settings (also editable later in Appearance > Customize > Gobo site):
#   GOBOSITE_SUPPORT_EMAIL, GOBOSITE_FS_PRODUCT_ID, GOBOSITE_FS_PUBLIC_KEY, GOBOSITE_FS_PLAN_ID, GOBOSITE_WPORG_URL
set -euo pipefail

WP_PATH="${1:?Give the WordPress folder, e.g. ./site/setup.sh ~/public_html}"
RESET="${2:-}"
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO="${GOBO_REPO:-$(dirname "$HERE")}"
WP="${WP_BIN:-wp} --path=$WP_PATH"
[ "$(id -u)" = "0" ] && WP="$WP --allow-root"

CONTENT="$($WP eval 'echo WP_CONTENT_DIR;')"
echo "Installing into $CONTENT"

# Copy a folder over, replacing the old copy (uploads and settings live elsewhere, so they're kept).
copy() {
	if command -v rsync >/dev/null; then
		rsync -a --delete --exclude tools --exclude node_modules "$1/" "$2/"
	else
		rm -rf "$2" && mkdir -p "$2" && cp -R "$1/." "$2/" && rm -rf "$2/tools" "$2/node_modules"
	fi
}

copy "$HERE/gobo-site" "$CONTENT/themes/gobo-site"

# Plugins: the release zips if given (best for the live site), otherwise this repo's folders.
if [ -n "${GOBO_LITE_ZIP:-}" ]; then
	$WP plugin install "$GOBO_LITE_ZIP" --force
else
	copy "$REPO/gobo-tour-dates" "$CONTENT/plugins/gobo-tour-dates"
fi
if [ -n "${GOBO_PRO_ZIP:-}" ]; then
	$WP plugin install "$GOBO_PRO_ZIP" --force
elif [ -d "$REPO/gobo-tour-dates-pro" ]; then
	copy "$REPO/gobo-tour-dates-pro" "$CONTENT/plugins/gobo-tour-dates-pro"
fi

$WP theme activate gobo-site
$WP plugin activate gobo-tour-dates
[ -d "$CONTENT/plugins/gobo-tour-dates-pro" ] && $WP plugin activate gobo-tour-dates-pro

if [ "$RESET" = "--reset" ]; then
	$WP gobo-site reset
else
	$WP gobo-site setup
fi
