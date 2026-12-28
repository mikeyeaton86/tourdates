<?php
/**
 * The Laminate tour dates block.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the server-rendered block.
 */
class LAMTD_Blocks {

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
			LAMTD_DIR . 'blocks/tour-dates',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
		// Saved styles for the block's Style picker.
		$opts = array();
		foreach ( LAMTD_Styles::choices() as $v => $l ) {
			$opts[] = array(
				'value' => (string) $v,
				'label' => $l,
			);
		}
		wp_add_inline_script( generate_block_asset_handle( 'laminate/tour-dates', 'editorScript' ), 'window.lamtdStyles = ' . wp_json_encode( $opts ) . ';', 'before' );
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
		$html  = LAMTD_Styles::wrap(
			(string) $attrs['look'],
			function () use ( $attrs ) {
				return LAMTD_Render::tour_list(
					array(
						'tour'    => sanitize_title( $attrs['tour'] ),
						'when'    => in_array( $attrs['when'], array( 'upcoming', 'past', 'all' ), true ) ? $attrs['when'] : 'upcoming',
						'limit'   => absint( $attrs['limit'] ),
						'filters' => (bool) $attrs['filters'],
						'chips'   => (bool) $attrs['chips'],
						'parts'   => true,
					)
				);
			}
		);
		/** This filter is documented in includes/class-lamtd-render.php */
		return LAMTD_Kses::clean( apply_filters( 'lamtd_tour_list_output', $html, $attrs ) );
	}
}
