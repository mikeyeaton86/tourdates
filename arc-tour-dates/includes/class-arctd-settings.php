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
				'grad1'   => '#FF6B6B',
				'grad2'   => '#FFC93C',
				'grad3'   => '#4CC9F0',
				'grad4'   => '#7B3FD6',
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
				'grad1'   => '#FF3D8B',
				'grad2'   => '#6D3BF5',
				'grad3'   => '#22D3EE',
				'grad4'   => '#22D3EE',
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
				'grad1'   => '#8C6A2E',
				'grad2'   => '#D9B26A',
				'grad3'   => '#F6EBDD',
				'grad4'   => '#8C6A2E',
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
				'grad1'   => '#E4322B',
				'grad2'   => '#E4322B',
				'grad3'   => '#1F4BD8',
				'grad4'   => '#1F4BD8',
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
				'grad1'   => '#FFB38A',
				'grad2'   => '#F59AB5',
				'grad3'   => '#B9A2F0',
				'grad4'   => '#B9A2F0',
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
			'artist'         => get_bloginfo( 'name' ),
			'preset'         => 'stadium',
			'colors'         => array(),
			'font_head'      => '',
			'font_body'      => '',
			'font_btn'       => '',
			'font_files'     => array(),
			'style'          => array(),
			'google_fonts'   => 0,
			'soldout'        => 'stamp',
			'passcode'       => '',
			'going'          => 1,
			'filters'        => array_keys( self::filter_list() ),
			'currency'       => '£',
			'badge'          => 0,
			'merch_discount' => 'percent',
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
	 * Every colour a user can change, grouped for the settings screen.
	 * Keys map to CSS variables: bg => --arctd-bg, btn_bg => --arctd-btn-bg.
	 *
	 * @return array group label => [ key => label ].
	 */
	public static function color_groups() {
		return array(
			__( 'Page', 'arc-tour-dates' )          => array(
				'bg'      => __( 'Background', 'arc-tour-dates' ),
				'surface' => __( 'Panels and menus', 'arc-tour-dates' ),
				'text'    => __( 'Text', 'arc-tour-dates' ),
				'muted'   => __( 'Quiet text', 'arc-tour-dates' ),
				'line'    => __( 'Lines and borders', 'arc-tour-dates' ),
				'accent'  => __( 'Highlights (months, links)', 'arc-tour-dates' ),
				'accent2' => __( 'Focus ring', 'arc-tour-dates' ),
			),
			__( 'Buttons', 'arc-tour-dates' )       => array(
				'btn_bg'       => __( 'Main button', 'arc-tour-dates' ),
				'btn_text'     => __( 'Main button text', 'arc-tour-dates' ),
				'btn_line_bg'  => __( 'Second button fill', 'arc-tour-dates' ),
				'btn_line_txt' => __( 'Second button text', 'arc-tour-dates' ),
				'grad1'        => __( 'Outline colour 1', 'arc-tour-dates' ),
				'grad2'        => __( 'Outline colour 2', 'arc-tour-dates' ),
				'grad3'        => __( 'Outline colour 3', 'arc-tour-dates' ),
				'grad4'        => __( 'Outline colour 4', 'arc-tour-dates' ),
				'chip_bg'      => __( 'Selected tour button', 'arc-tour-dates' ),
				'chip_text'    => __( 'Selected tour button text', 'arc-tour-dates' ),
			),
			__( 'Ticket badges', 'arc-tour-dates' ) => array(
				'st_on'        => __( 'On sale', 'arc-tour-dates' ),
				'st_pre'       => __( 'Pre-sale', 'arc-tour-dates' ),
				'st_soon'      => __( 'Coming soon', 'arc-tour-dates' ),
				'st_near'      => __( 'Nearly sold out', 'arc-tour-dates' ),
				'st_fill'      => __( '% left bar fill', 'arc-tour-dates' ),
				'st_out'       => __( 'Sold out (quiet badge)', 'arc-tour-dates' ),
				'st_stamp'     => __( 'Sold out stamp', 'arc-tour-dates' ),
				'st_cancelled' => __( 'Cancelled', 'arc-tour-dates' ),
			),
			__( 'Festivals, merch and extras', 'arc-tour-dates' ) => array(
				'fest'      => __( 'Festival colour', 'arc-tour-dates' ),
				'fest_text' => __( 'Text on "We play" day', 'arc-tour-dates' ),
				'secret'    => __( 'Secret shows', 'arc-tour-dates' ),
				'merch_bg'  => __( 'Merch photo background', 'arc-tour-dates' ),
				'sale'      => __( 'Merch discount tag', 'arc-tour-dates' ),
				'sale_text' => __( 'Merch discount tag text', 'arc-tour-dates' ),
			),
		);
	}

	/**
	 * Button and type options with their choices.
	 *
	 * @return array key => [ label, choices ].
	 */
	public static function style_options() {
		return array(
			'btn_shape'   => array(
				__( 'Button shape', 'arc-tour-dates' ),
				array(
					'pill'    => __( 'Pill', 'arc-tour-dates' ),
					'rounded' => __( 'Rounded', 'arc-tour-dates' ),
					'square'  => __( 'Square', 'arc-tour-dates' ),
				),
			),
			'btn_line'    => array(
				__( 'Second button style', 'arc-tour-dates' ),
				array(
					'gradient' => __( 'Gradient outline', 'arc-tour-dates' ),
					'solid'    => __( 'Plain outline', 'arc-tour-dates' ),
					'filled'   => __( 'Filled', 'arc-tour-dates' ),
				),
			),
			'btn_size'    => array(
				__( 'Button size', 'arc-tour-dates' ),
				array(
					's' => __( 'Small', 'arc-tour-dates' ),
					'm' => __( 'Medium', 'arc-tour-dates' ),
					'l' => __( 'Large', 'arc-tour-dates' ),
				),
			),
			'btn_width'   => array(
				__( 'Button width', 'arc-tour-dates' ),
				array(
					'equal' => __( 'All the same width', 'arc-tour-dates' ),
					'auto'  => __( 'Fit the text', 'arc-tour-dates' ),
				),
			),
			'btn_case'    => array(
				__( 'Button text', 'arc-tour-dates' ),
				array(
					'none'  => __( 'As written', 'arc-tour-dates' ),
					'upper' => __( 'CAPITALS', 'arc-tour-dates' ),
				),
			),
			'btn_weight'  => array(
				__( 'Button text weight', 'arc-tour-dates' ),
				array(
					'500' => __( 'Regular', 'arc-tour-dates' ),
					'600' => __( 'Semibold', 'arc-tour-dates' ),
					'700' => __( 'Bold', 'arc-tour-dates' ),
					'800' => __( 'Extra bold', 'arc-tour-dates' ),
				),
			),
			'btn_hover'   => array(
				__( 'Hover effect', 'arc-tour-dates' ),
				array(
					'lift' => __( 'Lift and shine', 'arc-tour-dates' ),
					'glow' => __( 'Glow', 'arc-tour-dates' ),
					'none' => __( 'None', 'arc-tour-dates' ),
				),
			),
			'badge_fill'  => array(
				__( 'Badge style', 'arc-tour-dates' ),
				array(
					'outline' => __( 'Outline', 'arc-tour-dates' ),
					'filled'  => __( 'Filled', 'arc-tour-dates' ),
				),
			),
			'radius'      => array(
				__( 'Corners', 'arc-tour-dates' ),
				array(
					'round' => __( 'Round', 'arc-tour-dates' ),
					'soft'  => __( 'Soft', 'arc-tour-dates' ),
					'sharp' => __( 'Sharp', 'arc-tour-dates' ),
				),
			),
			'head_case'   => array(
				__( 'Headlines', 'arc-tour-dates' ),
				array(
					'none'  => __( 'As written', 'arc-tour-dates' ),
					'upper' => __( 'CAPITALS', 'arc-tour-dates' ),
				),
			),
			'head_weight' => array(
				__( 'Headline weight', 'arc-tour-dates' ),
				array(
					'400' => __( 'Regular', 'arc-tour-dates' ),
					'600' => __( 'Semibold', 'arc-tour-dates' ),
					'700' => __( 'Bold', 'arc-tour-dates' ),
					'800' => __( 'Extra bold', 'arc-tour-dates' ),
					'900' => __( 'Black', 'arc-tour-dates' ),
				),
			),
			'tracking'    => array(
				__( 'Headline spacing', 'arc-tour-dates' ),
				array(
					'tight'  => __( 'Tight', 'arc-tour-dates' ),
					'normal' => __( 'Normal', 'arc-tour-dates' ),
					'wide'   => __( 'Wide', 'arc-tour-dates' ),
				),
			),
		);
	}

	/**
	 * Default style options.
	 *
	 * @return array
	 */
	public static function style_defaults() {
		return array(
			'btn_shape'   => 'pill',
			'btn_line'    => 'gradient',
			'btn_size'    => 'm',
			'btn_width'   => 'equal',
			'btn_case'    => 'none',
			'btn_weight'  => '700',
			'btn_hover'   => 'lift',
			'badge_fill'  => 'outline',
			'radius'      => 'round',
			'head_case'   => 'none',
			'head_weight' => '700',
			'tracking'    => 'tight',
			'size_venue'  => 22,
			'size_date'   => 34,
			'size_body'   => 15,
		);
	}

	/**
	 * Final colours: preset, derived defaults, then the user's overrides.
	 *
	 * @param string|null $preset    Preset key, or null for the saved one.
	 * @param array|null  $overrides Colour overrides, or null for the saved ones.
	 * @return array key => hex.
	 */
	public static function palette( $preset = null, $overrides = null ) {
		$s         = self::get();
		$presets   = self::presets();
		$preset    = null === $preset ? $s['preset'] : $preset;
		$overrides = null === $overrides ? (array) $s['colors'] : $overrides;
		$p         = isset( $presets[ $preset ] ) ? $presets[ $preset ] : $presets['stadium'];
		$base      = array(
			'bg'           => $p['bg'],
			'surface'      => $p['surface'],
			'text'         => $p['text'],
			'muted'        => $p['muted'],
			'line'         => $p['line'],
			'accent'       => $p['accent'],
			'accent2'      => $p['accent2'],
			'btn_bg'       => $p['accent'],
			'btn_text'     => $p['bg'],
			'btn_line_bg'  => $p['bg'],
			'btn_line_txt' => $p['text'],
			'grad1'        => $p['grad1'],
			'grad2'        => $p['grad2'],
			'grad3'        => $p['grad3'],
			'grad4'        => $p['grad4'],
			'chip_bg'      => $p['text'],
			'chip_text'    => $p['bg'],
			'st_on'        => $p['accent'],
			'st_pre'       => '#9D6BF0',
			'st_soon'      => $p['muted'],
			'st_near'      => '#FF6B6B',
			'st_fill'      => '#FF6B6B',
			'st_out'       => $p['muted'],
			'st_stamp'     => '#FF6B6B',
			'st_cancelled' => '#FF6B6B',
			'fest'         => '#7AE582',
			'fest_text'    => '#0A1033',
			'secret'       => '#C9A8FF',
			'merch_bg'     => $p['surface'],
			'sale'         => '#FF6B6B',
			'sale_text'    => '#FFFFFF',
		);
		foreach ( $overrides as $k => $v ) {
			if ( isset( $base[ $k ] ) && sanitize_hex_color( $v ) ) {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * CSS variables for the current design.
	 *
	 * @return string
	 */
	public static function css_vars() {
		$s   = self::get();
		$pal = self::palette();
		$st  = wp_parse_args( (array) $s['style'], self::style_defaults() );
		$css = '';
		foreach ( $pal as $k => $v ) {
			$css .= '--arctd-' . str_replace( '_', '-', $k ) . ':' . $v . ';';
		}
		$css   .= '--arctd-grad:linear-gradient(120deg,' . $pal['grad1'] . ',' . $pal['grad2'] . ' 35%,' . $pal['grad3'] . ' 70%,' . $pal['grad4'] . ');';
		$radius = array(
			'pill'    => '999px',
			'rounded' => '12px',
			'square'  => '0px',
		);
		$size   = array(
			's' => '38px',
			'm' => '44px',
			'l' => '52px',
		);
		$corner = array(
			'round' => '20px',
			'soft'  => '10px',
			'sharp' => '0px',
		);
		$track  = array(
			'tight'  => '-.035em',
			'normal' => '0',
			'wide'   => '.04em',
		);
		$css   .= '--arctd-btn-radius:' . $radius[ $st['btn_shape'] ] . ';';
		$css   .= '--arctd-btn-h:' . $size[ $st['btn_size'] ] . ';';
		$css   .= '--arctd-btn-minw:' . ( 'equal' === $st['btn_width'] ? '150px' : '0px' ) . ';';
		$css   .= '--arctd-btn-case:' . ( 'upper' === $st['btn_case'] ? 'uppercase' : 'none' ) . ';';
		$css   .= '--arctd-btn-weight:' . (int) $st['btn_weight'] . ';';
		$css   .= '--arctd-radius:' . $corner[ $st['radius'] ] . ';';
		$css   .= '--arctd-head-case:' . ( 'upper' === $st['head_case'] ? 'uppercase' : 'none' ) . ';';
		$css   .= '--arctd-head-weight:' . (int) $st['head_weight'] . ';';
		$css   .= '--arctd-tracking:' . $track[ $st['tracking'] ] . ';';
		$css   .= '--arctd-size-venue:' . (int) $st['size_venue'] . 'px;';
		$css   .= '--arctd-size-date:' . (int) $st['size_date'] . 'px;';
		$css   .= '--arctd-size-body:' . (int) $st['size_body'] . 'px;';
		foreach ( array(
			'head' => 'font_head',
			'body' => 'font_body',
			'btn'  => 'font_btn',
		) as $var => $key ) {
			if ( $s[ $key ] ) {
				$css .= '--arctd-font-' . $var . ":'" . $s[ $key ] . "',sans-serif;";
			}
		}
		return $css;
	}

	/**
	 * Body classes for style switches that CSS variables can't express.
	 *
	 * @return string
	 */
	public static function style_classes() {
		$st = wp_parse_args( (array) self::value( 'style' ), self::style_defaults() );
		return 'arctd--line-' . $st['btn_line'] . ' arctd--hover-' . $st['btn_hover'] . ' arctd--badge-' . $st['badge_fill'];
	}

	/**
	 * Font-face rules for uploaded fonts.
	 *
	 * @return string
	 */
	public static function font_face_css() {
		$s   = self::get();
		$css = '';
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			$url  = isset( $s['font_files'][ $k ] ) ? $s['font_files'][ $k ] : '';
			$name = $s[ 'font_' . $k ];
			if ( $url && $name ) {
				$fmt  = preg_match( '/\.woff2$/i', $url ) ? 'woff2' : ( preg_match( '/\.woff$/i', $url ) ? 'woff' : ( preg_match( '/\.otf$/i', $url ) ? 'opentype' : 'truetype' ) );
				$css .= "@font-face{font-family:'" . $name . "';src:url('" . esc_url_raw( $url ) . "') format('" . $fmt . "');font-weight:100 900;font-display:swap;}";
			}
		}
		return $css;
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

		$out['artist']         = isset( $in['artist'] ) ? sanitize_text_field( $in['artist'] ) : $out['artist'];
		$out['preset']         = isset( $in['preset'] ) && array_key_exists( $in['preset'], self::presets() ) ? $in['preset'] : 'stadium';
		$out['font_head']      = isset( $in['font_head'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_head'] ) : '';
		$out['font_body']      = isset( $in['font_body'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_body'] ) : '';
		$out['google_fonts']   = empty( $in['google_fonts'] ) ? 0 : 1;
		$out['soldout']        = isset( $in['soldout'] ) && 'badge' === $in['soldout'] ? 'badge' : 'stamp';
		$out['passcode']       = isset( $in['passcode'] ) ? sanitize_text_field( $in['passcode'] ) : '';
		$out['going']          = empty( $in['going'] ) ? 0 : 1;
		$out['currency']       = isset( $in['currency'] ) ? mb_substr( sanitize_text_field( $in['currency'] ), 0, 3 ) : '£';
		$out['badge']          = empty( $in['badge'] ) ? 0 : 1;
		$out['merch_discount'] = isset( $in['merch_discount'] ) && in_array( $in['merch_discount'], array( 'percent', 'amount', 'off' ), true ) ? $in['merch_discount'] : 'percent';
		$out['filters']        = isset( $in['filters'] ) ? array_values( array_intersect( array_keys( self::filter_list() ), (array) $in['filters'] ) ) : array();

		$out['font_btn'] = isset( $in['font_btn'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_btn'] ) : '';

		$out['font_files'] = array();
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			if ( ! empty( $in['font_files'][ $k ] ) ) {
				$url = esc_url_raw( $in['font_files'][ $k ] );
				if ( preg_match( '/\.(woff2?|ttf|otf)(\?.*)?$/i', $url ) ) {
					$out['font_files'][ $k ] = $url;
				}
			}
		}

		$out['style'] = self::style_defaults();
		foreach ( self::style_options() as $k => $opt ) {
			if ( isset( $in['style'][ $k ] ) && array_key_exists( (string) $in['style'][ $k ], $opt[1] ) ) {
				$out['style'][ $k ] = (string) $in['style'][ $k ];
			}
		}
		foreach ( array(
			'size_venue' => array( 14, 48 ),
			'size_date'  => array( 20, 72 ),
			'size_body'  => array( 12, 22 ),
		) as $k => $range ) {
			if ( isset( $in['style'][ $k ] ) && '' !== $in['style'][ $k ] ) {
				$out['style'][ $k ] = max( $range[0], min( $range[1], absint( $in['style'][ $k ] ) ) );
			}
		}

		$out['colors'] = array();
		$keys          = array();
		foreach ( self::color_groups() as $group ) {
			$keys = array_merge( $keys, array_keys( $group ) );
		}
		if ( isset( $in['colors'] ) && is_array( $in['colors'] ) ) {
			foreach ( $keys as $k ) {
				if ( ! empty( $in['colors'][ $k ] ) && sanitize_hex_color( $in['colors'][ $k ] ) ) {
					$out['colors'][ $k ] = sanitize_hex_color( $in['colors'][ $k ] );
				}
			}
		}
		return $out;
	}
}
