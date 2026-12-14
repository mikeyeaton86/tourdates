<?php
/**
 * Plugin Name:       Gobo Tour Dates
 * Description:       Beautiful tour dates for bands, comedians and theatre companies: named tours, festivals, ticket badges, filters, show pages and past shows.
 * Version:           0.1.7
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Gobo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gobo-tour-dates
 * Domain Path:       /languages
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

define( 'GOBOTD_VERSION', '0.1.7' );
define( 'GOBOTD_FILE', __FILE__ );
define( 'GOBOTD_DIR', plugin_dir_path( __FILE__ ) );
define( 'GOBOTD_URL', plugin_dir_url( __FILE__ ) );

require_once GOBOTD_DIR . 'includes/class-gobotd-kses.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-settings.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-post-types.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-show.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-admin.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-render.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-rest.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-schema.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-calendar.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-blocks.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-merch.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-elementor.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-sample.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-fonts.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-styles.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-cutout.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-elements.php';
require_once GOBOTD_DIR . 'includes/class-gobotd-outlets.php';

GOBOTD_Settings::init();
GOBOTD_Post_Types::init();
GOBOTD_Admin::init();
GOBOTD_Render::init();
GOBOTD_REST::init();
GOBOTD_Schema::init();
GOBOTD_Calendar::init();
GOBOTD_Blocks::init();
GOBOTD_Merch::init();
GOBOTD_Elementor::init();
GOBOTD_Sample::init();
GOBOTD_Fonts::init();
GOBOTD_Styles::init();
GOBOTD_Cutout::init();
GOBOTD_Outlets::init();

register_activation_hook( __FILE__, array( 'GOBOTD_Post_Types', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Lets an add-on (such as Gobo Pro) know the base plugin is loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		do_action( 'gobotd_loaded' );
	}
);
