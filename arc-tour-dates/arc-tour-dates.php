<?php
/**
 * Plugin Name:       Arc Tour Dates
 * Plugin URI:        https://example.com/arc
 * Description:       Beautiful tour dates for bands, comedians and theatre companies: named tours, festivals, ticket badges, filters, show pages and past shows.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Arc
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       arc-tour-dates
 * Domain Path:       /languages
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

define( 'ARCTD_VERSION', '0.1.0' );
define( 'ARCTD_FILE', __FILE__ );
define( 'ARCTD_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARCTD_URL', plugin_dir_url( __FILE__ ) );

require_once ARCTD_DIR . 'includes/class-arctd-settings.php';
require_once ARCTD_DIR . 'includes/class-arctd-post-types.php';
require_once ARCTD_DIR . 'includes/class-arctd-show.php';
require_once ARCTD_DIR . 'includes/class-arctd-admin.php';
require_once ARCTD_DIR . 'includes/class-arctd-render.php';
require_once ARCTD_DIR . 'includes/class-arctd-rest.php';
require_once ARCTD_DIR . 'includes/class-arctd-schema.php';
require_once ARCTD_DIR . 'includes/class-arctd-calendar.php';
require_once ARCTD_DIR . 'includes/class-arctd-blocks.php';
require_once ARCTD_DIR . 'includes/class-arctd-merch.php';
require_once ARCTD_DIR . 'includes/class-arctd-elementor.php';

ARCTD_Settings::init();
ARCTD_Post_Types::init();
ARCTD_Admin::init();
ARCTD_Render::init();
ARCTD_REST::init();
ARCTD_Schema::init();
ARCTD_Calendar::init();
ARCTD_Blocks::init();
ARCTD_Merch::init();
ARCTD_Elementor::init();

register_activation_hook( __FILE__, array( 'ARCTD_Post_Types', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Lets an add-on (such as Arc Pro) know the base plugin is loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		do_action( 'arctd_loaded' );
	}
);
