<?php
/**
 * The Gobo tour dates block.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the server-rendered block.
 */
class GOBOTD_Blocks {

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
			GOBOTD_DIR . 'blocks/tour-dates',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
		// Saved styles for the block's Style picker.
		$opts = array();
		foreach ( GOBOTD_Styles::choices() as $v => $l ) {
			$opts[] = array(
				'value' => (string) $v,
				'label' => $l,
			);
		}
		wp_add_inline_script( generate_block_asset_handle( 'gobo/tour-dates', 'editorScript' ), 'window.gobotdStyles = ' . wp_json_encode( $opts ) . ';', 'before' );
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
				'look'    => '',
			)
		);
		$html  = GOBOTD_Styles::wrap(
			(string) $attrs['look'],
			function () use ( $attrs ) {
				return GOBOTD_Render::tour_list(
					array(
						'tour'    => sanitize_title( $attrs['tour'] ),
						'when'    => in_array( $attrs['when'], array( 'upcoming', 'past', 'all' ), true ) ? $attrs['when'] : 'upcoming',
						'limit'   => absint( $attrs['limit'] ),
						'filters' => (bool) $attrs['filters'],
						'chips'   => (bool) $attrs['chips'],
					)
				);
			}
		);
		/** This filter is documented in includes/class-gobotd-render.php */
		return apply_filters( 'gobotd_tour_list_output', $html, $attrs );
	}
}
