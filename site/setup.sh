#!/usr/bin/env bash
# Sets up the Laminate marketing site on a WordPress install that has WP-CLI.
#
#   ./site/setup.sh /path/to/wordpress            build or update the site
#   ./site/setup.sh /path/to/wordpress --reset    also wipe and reload the demo's sample tour
#                                                  (run nightly from cron to clear visitors' RSVPs and votes)
#
# Optional, as environment variables:
#   LAMINATE_LITE_ZIP, LAMINATE_PRO_ZIP   install these release zips instead of the repo folders (recommended)
#   LAMINATE_REPO                     another checkout of the plugins
# Site settings (also editable later in Appearance > Customize > Laminate site):
#   LAMSITE_SUPPORT_EMAIL, LAMSITE_FS_PRODUCT_ID, LAMSITE_FS_PUBLIC_KEY, LAMSITE_FS_PLAN_ID, LAMSITE_WPORG_URL
set -euo pipefail

WP_PATH="${1:?Give the WordPress folder, e.g. ./site/setup.sh ~/public_html}"
RESET="${2:-}"
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO="${LAMINATE_REPO:-$(dirname "$HERE")}"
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

copy "$HERE/laminate-site" "$CONTENT/themes/laminate-site"

# Plugins: the release zips if given (best for the live site), otherwise this repo's folders.
if [ -n "${LAMINATE_LITE_ZIP:-}" ]; then
	$WP plugin install "$LAMINATE_LITE_ZIP" --force
else
	copy "$REPO/laminate-tour-dates" "$CONTENT/plugins/laminate-tour-dates"
fi
if [ -n "${LAMINATE_PRO_ZIP:-}" ]; then
	$WP plugin install "$LAMINATE_PRO_ZIP" --force
elif [ -d "$REPO/laminate-tour-dates-pro" ]; then
	copy "$REPO/laminate-tour-dates-pro" "$CONTENT/plugins/laminate-tour-dates-pro"
fi

$WP theme activate laminate-site
$WP plugin activate laminate-tour-dates
[ -d "$CONTENT/plugins/laminate-tour-dates-pro" ] && $WP plugin activate laminate-tour-dates-pro

if [ "$RESET" = "--reset" ]; then
	$WP laminate-site reset
else
	$WP laminate-site setup
fi
