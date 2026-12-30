<?php
/**
 * Plugin Name:       Laminate Tour Dates Pro
 * Description:       Pro add-on for Laminate Tour Dates: 3D tour map, tour alerts and email list, fan profiles and fan club, fan photos and memories, Songbook, giveaways, squads, social wall, fan insights, import and merch sync.
 * Version:           0.1.26
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  laminate-tour-dates
 * Author:            Laminate
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       laminate-tour-dates-pro
 * Domain Path:       /languages
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

define( 'LAMTDP_VERSION', '0.1.26' );
define( 'LAMTDP_FILE', __FILE__ );
define( 'LAMTDP_DIR', plugin_dir_path( __FILE__ ) );
define( 'LAMTDP_URL', plugin_dir_url( __FILE__ ) );

// Licences and updates (Freemius). Loaded first, as Freemius asks.
require_once LAMTDP_DIR . 'includes/lamtdp-freemius.php';

require_once LAMTDP_DIR . 'includes/class-lamtdp-sections.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-ab.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-map.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-street.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-fans.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-alerts.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-showday.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-presale.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-vip.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-votes.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-setlist.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-club.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-near.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-insights.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-import.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-merch-sync.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-social.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-streaming.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-songbook.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-giveaways.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-squads.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-profile.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-elements.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-backstage.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-look.php';
require_once LAMTDP_DIR . 'includes/class-lamtdp-mail.php';

register_activation_hook( __FILE__, array( 'LAMTDP_AB', 'install' ) );
register_activation_hook( __FILE__, array( 'LAMTDP_Alerts', 'install' ) );
register_deactivation_hook( __FILE__, 'lamtdp_deactivate' );

/**
 * A show date for fans, in the date format the artist picked in Laminate settings (Lite 0.1.13 and later).
 *
 * @param string|int $date Y-m-d, or a timestamp.
 * @param string     $std  Standard PHP date format here, e.g. "D j M Y".
 * @return string
 */
function lamtdp_date( $date, $std ) {
	$ts = is_int( $date ) ? $date : LAMTD_Show::ts( $date );
	return class_exists( 'LAMTD_Dates' ) ? LAMTD_Dates::text( $ts, $std ) : wp_date( $std, $ts );
}

/**
 * A show's city and country for fans (Lite 0.1.23 and later write Canada out).
 *
 * @param array $s Show.
 * @return string
 */
function lamtdp_place( $s ) {
	return method_exists( 'LAMTD_Show', 'place' ) ? LAMTD_Show::place( $s ) : trim( $s['city'] . ', ' . $s['country'], ', ' );
}

/**
 * Start once Laminate Tour Dates (Lite) has loaded. Pro builds on it and does nothing without it.
 */
function lamtdp_boot() {
	if ( ! class_exists( 'LAMTD_Settings' ) || ! class_exists( 'LAMTD_Styles' ) ) {
		add_action( 'admin_notices', 'lamtdp_needs_lite' );
		return;
	}
	// Tells Lite that Pro is here: Lite then hides its upgrade page.
	add_action( 'lamtd_pro_loaded', '__return_true' );
	LAMTDP_Sections::init();
	LAMTDP_AB::init();
	LAMTDP_Map::init();
	LAMTDP_Street::init();
	LAMTDP_Fans::init();
	LAMTDP_Alerts::init();
	LAMTDP_Showday::init();
	LAMTDP_Presale::init();
	LAMTDP_Vip::init();
	LAMTDP_Votes::init();
	LAMTDP_Setlist::init();
	LAMTDP_Club::init();
	LAMTDP_Near::init();
	LAMTDP_Insights::init();
	LAMTDP_Import::init();
	LAMTDP_Merch_Sync::init();
	LAMTDP_Social::init();
	LAMTDP_Streaming::init();
	LAMTDP_Songbook::init();
	LAMTDP_Giveaways::init();
	LAMTDP_Squads::init();
	LAMTDP_Profile::init();
	LAMTDP_Elements::init();
	LAMTDP_Backstage::init();
	LAMTDP_Look::init();
	LAMTDP_Mail::init();
}
add_action( 'plugins_loaded', 'lamtdp_boot', 20 );

/**
 * Translations: WordPress's own language folder first, then the plugin's languages/ folder.
 */
function lamtdp_textdomain() {
	// Pro is sold outside WordPress.org, so WordPress won't load its translations by itself.
	load_plugin_textdomain( 'laminate-tour-dates-pro', false, dirname( plugin_basename( LAMTDP_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
}
add_action( 'init', 'lamtdp_textdomain', 1 );

/**
 * Notice when Lite is missing.
 */
function lamtdp_needs_lite() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Laminate Tour Dates Pro needs the free Laminate Tour Dates plugin. Install and activate it, and Pro switches on.', 'laminate-tour-dates-pro' ) . '</p></div>';
}

/**
 * Stop scheduled sends when Pro is switched off.
 */
function lamtdp_deactivate() {
	wp_clear_scheduled_hook( 'lamtdp_alerts_hourly' );
	wp_clear_scheduled_hook( 'lamtdp_alerts_tick' );
}

/**
 * Fan-facing REST answers change per fan and per minute, so host page caches
 * (SiteGround, Varnish, WP Rocket and the like) must never store them.
 *
 * @param WP_REST_Response|WP_HTTP_Response|mixed $res Response.
 * @param WP_REST_Server                          $server Server.
 * @param WP_REST_Request                         $req Request.
 * @return mixed
 */
function lamtdp_rest_no_store( $res, $server, $req ) {
	if ( $res instanceof WP_HTTP_Response && 0 === strpos( $req->get_route(), '/laminate-pro/v1' ) ) {
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
	}
	return $res;
}
add_filter( 'rest_post_dispatch', 'lamtdp_rest_no_store', 10, 3 );
