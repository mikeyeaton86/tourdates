<?php
/**
 * Plugin Name:       Laminate Tour Dates
 * Description:       Beautiful tour dates for bands, comedians and theatre companies: named tours, festivals, ticket badges, filters, show pages and past shows.
 * Version:           0.1.26
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Plugin URI:        https://laminatetourdates.com/
 * Author:            Laminate
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       laminate-tour-dates
 * Domain Path:       /languages
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

define( 'LAMTD_VERSION', '0.1.26' );
define( 'LAMTD_FILE', __FILE__ );
define( 'LAMTD_DIR', plugin_dir_path( __FILE__ ) );
define( 'LAMTD_URL', plugin_dir_url( __FILE__ ) );

require_once LAMTD_DIR . 'includes/class-lamtd-kses.php';
require_once LAMTD_DIR . 'includes/class-lamtd-settings.php';
require_once LAMTD_DIR . 'includes/class-lamtd-dates.php';
require_once LAMTD_DIR . 'includes/class-lamtd-post-types.php';
require_once LAMTD_DIR . 'includes/class-lamtd-show.php';
require_once LAMTD_DIR . 'includes/class-lamtd-running.php';
require_once LAMTD_DIR . 'includes/class-lamtd-notices.php';
require_once LAMTD_DIR . 'includes/class-lamtd-admin.php';
require_once LAMTD_DIR . 'includes/class-lamtd-render.php';
require_once LAMTD_DIR . 'includes/class-lamtd-showpage.php';
require_once LAMTD_DIR . 'includes/class-lamtd-rest.php';
require_once LAMTD_DIR . 'includes/class-lamtd-schema.php';
require_once LAMTD_DIR . 'includes/class-lamtd-calendar.php';
require_once LAMTD_DIR . 'includes/class-lamtd-blocks.php';
require_once LAMTD_DIR . 'includes/class-lamtd-merch.php';
require_once LAMTD_DIR . 'includes/class-lamtd-elementor.php';
require_once LAMTD_DIR . 'includes/class-lamtd-sample.php';
require_once LAMTD_DIR . 'includes/class-lamtd-fonts.php';
require_once LAMTD_DIR . 'includes/class-lamtd-styles.php';
require_once LAMTD_DIR . 'includes/class-lamtd-cutout.php';
require_once LAMTD_DIR . 'includes/class-lamtd-elements.php';
require_once LAMTD_DIR . 'includes/class-lamtd-outlets.php';
require_once LAMTD_DIR . 'includes/class-lamtd-layout.php';
require_once LAMTD_DIR . 'includes/class-lamtd-look.php';
require_once LAMTD_DIR . 'includes/class-lamtd-prefs.php';
require_once LAMTD_DIR . 'includes/class-lamtd-goods.php';
require_once LAMTD_DIR . 'includes/class-lamtd-more.php';
require_once LAMTD_DIR . 'includes/class-lamtd-customize.php';
require_once LAMTD_DIR . 'includes/class-lamtd-backstage.php';
require_once LAMTD_DIR . 'includes/class-lamtd-shell.php';

LAMTD_Settings::init();
LAMTD_Dates::init();
LAMTD_Post_Types::init();
LAMTD_Admin::init();
LAMTD_Render::init();
LAMTD_Showpage::init();
LAMTD_REST::init();
LAMTD_Schema::init();
LAMTD_Calendar::init();
LAMTD_Blocks::init();
LAMTD_Merch::init();
LAMTD_Elementor::init();
LAMTD_Sample::init();
LAMTD_Fonts::init();
LAMTD_Cutout::init();
LAMTD_Outlets::init();
LAMTD_Layout::init();
LAMTD_Look::init();
LAMTD_Prefs::init();
LAMTD_Goods::init();
LAMTD_More::init();
LAMTD_Customize::init();
LAMTD_Backstage::init();
LAMTD_Shell::init();

register_activation_hook( __FILE__, array( 'LAMTD_Post_Types', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/**
 * Lets an add-on (such as Laminate Pro) know the base plugin is loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		do_action( 'lamtd_loaded' );
	}
);
