<?php
/**
 * Elementor widgets. Loaded only when Elementor is active.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Laminate widgets with Elementor.
 */
class LAMTD_Elementor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
	}

	/**
	 * Add an "Laminate" widget category.
	 *
	 * @param object $manager Elementor elements manager.
	 */
	public static function category( $manager ) {
		$manager->add_category(
			'laminate',
			array(
				'title' => __( 'Laminate', 'laminate-tour-dates' ),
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
		require_once LAMTD_DIR . 'includes/elementor/class-lamtd-widget-tour-dates.php';
		require_once LAMTD_DIR . 'includes/elementor/class-lamtd-widget-merch.php';
		$widgets->register( new LAMTD_Widget_Tour_Dates() );
		$widgets->register( new LAMTD_Widget_Merch() );
	}
}
