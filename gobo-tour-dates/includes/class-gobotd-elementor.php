<?php
/**
 * Elementor widgets. Loaded only when Elementor is active.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Gobo widgets with Elementor.
 */
class GOBOTD_Elementor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
	}

	/**
	 * Add an "Gobo" widget category.
	 *
	 * @param object $manager Elementor elements manager.
	 */
	public static function category( $manager ) {
		$manager->add_category(
			'gobo',
			array(
				'title' => __( 'Gobo', 'gobo-tour-dates' ),
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Register widgets.
	 *
	 * @param object $widgets Elementor widgets manager.
	 */
	public static function register( $widgets ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once GOBOTD_DIR . 'includes/elementor/class-gobotd-widget-tour-dates.php';
		require_once GOBOTD_DIR . 'includes/elementor/class-gobotd-widget-merch.php';
		$widgets->register( new GOBOTD_Widget_Tour_Dates() );
		$widgets->register( new GOBOTD_Widget_Merch() );
	}
}
