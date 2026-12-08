<?php
/**
 * Plugin settings: presets, colours, fonts, badges, filters and branding.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings store and settings screen.
 */
class ARCTD_Settings {

	const OPTION = 'arctd_settings';

	/**
	 * Style presets. Every value can be overridden in settings.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'stadium'  => array(
				'label'   => __( 'Stadium Pop', 'arc-tour-dates' ),
				'bg'      => '#0A1033',
				'surface' => '#131B4A',
				'text'    => '#FFFFFF',
				'muted'   => '#A8B3E0',
				'accent'  => '#FFC93C',
				'accent2' => '#4CC9F0',
				'line'    => '#1E2766',
				'grad'    => 'linear-gradient(120deg,#FF6B6B,#FFC93C 30%,#7AE582 55%,#4CC9F0 78%,#7B3FD6)',
			),
			'neon'     => array(
				'label'   => __( 'Neon Arena', 'arc-tour-dates' ),
				'bg'      => '#0B0A12',
				'surface' => '#16131F',
				'text'    => '#F4F1FF',
				'muted'   => '#A9A2C0',
				'accent'  => '#FF3D8B',
				'accent2' => '#22D3EE',
				'line'    => '#2A2638',
				'grad'    => 'linear-gradient(120deg,#FF3D8B,#6D3BF5,#22D3EE)',
			),
			'velvet'   => array(
				'label'   => __( 'Velvet Playbill', 'arc-tour-dates' ),
				'bg'      => '#2A0E14',
				'surface' => '#3A161E',
				'text'    => '#F6EBDD',
				'muted'   => '#CDB79E',
				'accent'  => '#D9B26A',
				'accent2' => '#F6EBDD',
				'line'    => '#52232C',
				'grad'    => 'linear-gradient(120deg,#8C6A2E,#D9B26A,#8C6A2E)',
			),
			'poster'   => array(
				'label'   => __( 'Gig Poster', 'arc-tour-dates' ),
				'bg'      => '#F2EDE2',
				'surface' => '#FFFFFF',
				'text'    => '#111111',
				'muted'   => '#5A5650',
				'accent'  => '#E4322B',
				'accent2' => '#1F4BD8',
				'line'    => '#D8D1C2',
				'grad'    => 'linear-gradient(120deg,#E4322B,#1F4BD8)',
			),
			'daybreak' => array(
				'label'   => __( 'Daybreak', 'arc-tour-dates' ),
				'bg'      => '#FFF8F3',
				'surface' => '#FFFFFF',
				'text'    => '#2B2233',
				'muted'   => '#7A6E80',
				'accent'  => '#F07A5A',
				'accent2' => '#9C7BE0',
				'line'    => '#F0E2DA',
				'grad'    => 'linear-gradient(120deg,#FFB38A,#F59AB5,#B9A2F0)',
			),
		);
	}

	/**
	 * Filters fans can use. Pro-only filters are not part of Lite.
	 *
	 * @return array
	 */
	public static function filter_list() {
		return array(
			'location' => __( 'Location', 'arc-tour-dates' ),
			'month'    => __( 'Month', 'arc-tour-dates' ),
			'status'   => __( 'Tickets', 'arc-tour-dates' ),
			'type'     => __( 'Show type', 'arc-tour-dates' ),
			'size'     => __( 'Venue size', 'arc-tour-dates' ),
			'access'   => __( 'Accessibility', 'arc-tour-dates' ),
			'age'      => __( 'Age', 'arc-tour-dates' ),
			'price'    => __( 'Price', 'arc-tour-dates' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'artist'       => get_bloginfo( 'name' ),
			'preset'       => 'stadium',
			'colors'       => array(),
			'font_head'    => '',
			'font_body'    => '',
			'google_fonts' => 0,
			'soldout'      => 'stamp',
			'passcode'     => '',
			'going'        => 1,
			'filters'      => array_keys( self::filter_list() ),
			'currency'     => '£',
			'badge'        => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Final colours: preset plus overrides.
	 *
	 * @return array
	 */
	public static function palette() {
		$s       = self::get();
		$presets = self::presets();
		$base    = isset( $presets[ $s['preset'] ] ) ? $presets[ $s['preset'] ] : $presets['stadium'];
		foreach ( (array) $s['colors'] as $k => $v ) {
			if ( isset( $base[ $k ] ) && 'grad' !== $k && sanitize_hex_color( $v ) ) {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'arctd_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings from the form.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();

		$out['artist']       = isset( $in['artist'] ) ? sanitize_text_field( $in['artist'] ) : $out['artist'];
		$out['preset']       = isset( $in['preset'] ) && array_key_exists( $in['preset'], self::presets() ) ? $in['preset'] : 'stadium';
		$out['font_head']    = isset( $in['font_head'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_head'] ) : '';
		$out['font_body']    = isset( $in['font_body'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_body'] ) : '';
		$out['google_fonts'] = empty( $in['google_fonts'] ) ? 0 : 1;
		$out['soldout']      = isset( $in['soldout'] ) && 'badge' === $in['soldout'] ? 'badge' : 'stamp';
		$out['passcode']     = isset( $in['passcode'] ) ? sanitize_text_field( $in['passcode'] ) : '';
		$out['going']        = empty( $in['going'] ) ? 0 : 1;
		$out['currency']     = isset( $in['currency'] ) ? mb_substr( sanitize_text_field( $in['currency'] ), 0, 3 ) : '£';
		$out['badge']        = empty( $in['badge'] ) ? 0 : 1;
		$out['filters']      = isset( $in['filters'] ) ? array_values( array_intersect( array_keys( self::filter_list() ), (array) $in['filters'] ) ) : array();

		$out['colors'] = array();
		if ( isset( $in['colors'] ) && is_array( $in['colors'] ) ) {
			foreach ( array( 'bg', 'surface', 'text', 'muted', 'accent', 'accent2', 'line' ) as $k ) {
				if ( ! empty( $in['colors'][ $k ] ) && sanitize_hex_color( $in['colors'][ $k ] ) ) {
					$out['colors'][ $k ] = sanitize_hex_color( $in['colors'][ $k ] );
				}
			}
		}
		return $out;
	}
}
