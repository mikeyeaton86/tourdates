<?php
/**
 * Plugin Name:       Gobo Tour Dates Pro
 * Description:       Pro add-on for Gobo Tour Dates: 3D tour map, tour alerts and email list, fan profiles and fan club, fan photos and memories, Songbook, giveaways, squads, social wall, fan insights, import and merch sync. Removes all Gobo branding.
 * Version:           0.1.3
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  gobo-tour-dates
 * Author:            Gobo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gobo-tour-dates-pro
 * Domain Path:       /languages
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

define( 'GOBOTDP_VERSION', '0.1.3' );
define( 'GOBOTDP_FILE', __FILE__ );
define( 'GOBOTDP_DIR', plugin_dir_path( __FILE__ ) );
define( 'GOBOTDP_URL', plugin_dir_url( __FILE__ ) );

// Licences and updates (Freemius). Loaded first, as Freemius asks.
require_once GOBOTDP_DIR . 'includes/gobotdp-freemius.php';

require_once GOBOTDP_DIR . 'includes/class-gobotdp-sections.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-ab.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-map.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-fans.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-alerts.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-showday.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-presale.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-vip.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-votes.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-setlist.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-club.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-near.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-insights.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-import.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-merch-sync.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-social.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-songbook.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-giveaways.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-squads.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-profile.php';
require_once GOBOTDP_DIR . 'includes/class-gobotdp-elements.php';

register_activation_hook( __FILE__, array( 'GOBOTDP_AB', 'install' ) );
register_activation_hook( __FILE__, array( 'GOBOTDP_Alerts', 'install' ) );
register_deactivation_hook( __FILE__, 'gobotdp_deactivate' );

/**
 * Start once Gobo Tour Dates (Lite) has loaded. Pro builds on it and does nothing without it.
 */
function gobotdp_boot() {
	if ( ! class_exists( 'GOBOTD_Settings' ) || ! class_exists( 'GOBOTD_Styles' ) ) {
		add_action( 'admin_notices', 'gobotdp_needs_lite' );
		return;
	}
	// Tells Lite that Pro is here: Lite then hides its upgrade prompts and Gobo branding.
	add_action( 'gobotd_pro_loaded', '__return_true' );
	add_filter( 'gobotd_share_mark', '__return_false' );
	GOBOTDP_Sections::init();
	GOBOTDP_AB::init();
	GOBOTDP_Map::init();
	GOBOTDP_Fans::init();
	GOBOTDP_Alerts::init();
	GOBOTDP_Showday::init();
	GOBOTDP_Presale::init();
	GOBOTDP_Vip::init();
	GOBOTDP_Votes::init();
	GOBOTDP_Setlist::init();
	GOBOTDP_Club::init();
	GOBOTDP_Near::init();
	GOBOTDP_Insights::init();
	GOBOTDP_Import::init();
	GOBOTDP_Merch_Sync::init();
	GOBOTDP_Social::init();
	GOBOTDP_Songbook::init();
	GOBOTDP_Giveaways::init();
	GOBOTDP_Squads::init();
	GOBOTDP_Profile::init();
	GOBOTDP_Elements::init();
}
add_action( 'plugins_loaded', 'gobotdp_boot', 20 );

/**
 * Translations: WordPress's own language folder first, then the plugin's languages/ folder.
 */
function gobotdp_textdomain() {
	// Pro is sold outside WordPress.org, so WordPress won't load its translations by itself.
	load_plugin_textdomain( 'gobo-tour-dates-pro', false, dirname( plugin_basename( GOBOTDP_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
}
add_action( 'init', 'gobotdp_textdomain', 1 );

/**
 * Notice when Lite is missing.
 */
function gobotdp_needs_lite() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Gobo Tour Dates Pro needs the free Gobo Tour Dates plugin. Install and activate it, and Pro switches on.', 'gobo-tour-dates-pro' ) . '</p></div>';
}

/**
 * Stop scheduled sends when Pro is switched off.
 */
function gobotdp_deactivate() {
	wp_clear_scheduled_hook( 'gobotdp_alerts_hourly' );
	wp_clear_scheduled_hook( 'gobotdp_alerts_tick' );
}

/**
 * Fan-facing REST answers change per fan and per minute, so host page caches
 * (SiteGround, Varnish, WP Rocket and the like) must never store them.
 *
 * @param WP_REST_Response|WP_HTTP_Response|mixed $res Response.
 * @param WP_REST_Server                         $server Server.
 * @param WP_REST_Request                        $req Request.
 * @return mixed
 */
function gobotdp_rest_no_store( $res, $server, $req ) {
	if ( $res instanceof WP_HTTP_Response && 0 === strpos( $req->get_route(), '/gobo-pro/v1' ) ) {
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
	}
	return $res;
}
add_filter( 'rest_post_dispatch', 'gobotdp_rest_no_store', 10, 3 );
