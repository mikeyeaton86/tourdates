<?php
/**
 * Elementor widgets. Loaded only when Elementor is active.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Arc widgets with Elementor.
 */
class ARCTD_Elementor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
	}

	/**
	 * Add an "Arc" widget category.
	 *
	 * @param object $manager Elementor elements manager.
	 */
	public static function category( $manager ) {
		$manager->add_category(
			'arc',
			array(
				'title' => __( 'Arc', 'arc-tour-dates' ),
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
		require_once ARCTD_DIR . 'includes/elementor/class-arctd-widget-tour-dates.php';
		require_once ARCTD_DIR . 'includes/elementor/class-arctd-widget-merch.php';
		$widgets->register( new ARCTD_Widget_Tour_Dates() );
		$widgets->register( new ARCTD_Widget_Merch() );
	}
}
