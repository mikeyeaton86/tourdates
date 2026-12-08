<?php
/**
 * The Arc tour dates block.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the server-rendered block.
 */
class ARCTD_Blocks {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the block from block.json.
	 */
	public static function register() {
		register_block_type(
			ARCTD_DIR . 'blocks/tour-dates',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Render the block.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public static function render( $attrs ) {
		$attrs = wp_parse_args(
			$attrs,
			array(
				'tour'    => '',
				'when'    => 'upcoming',
				'limit'   => 0,
				'filters' => true,
				'chips'   => true,
			)
		);
		return ARCTD_Render::tour_list(
			array(
				'tour'    => sanitize_title( $attrs['tour'] ),
				'when'    => in_array( $attrs['when'], array( 'upcoming', 'past', 'all' ), true ) ? $attrs['when'] : 'upcoming',
				'limit'   => absint( $attrs['limit'] ),
				'filters' => (bool) $attrs['filters'],
				'chips'   => (bool) $attrs['chips'],
			)
		);
	}
}
