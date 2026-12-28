<?php
/**
 * Saved styles: keep several looks under names, switch between them, or give one page
 * a different look (for example to compare two styles side by side).
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Saved styles.
 */
class LAMTD_Styles {

	const OPTION = 'lamtd_styles';

	/**
	 * The settings that make up a style: everything about the look, nothing about content.
	 *
	 * @return array
	 */
	public static function keys() {
		return array( 'preset', 'colors', 'font_head', 'font_body', 'font_btn', 'font_files', 'style', 'soldout', 'play_label', 'play_pos' );
	}

	/**
	 * The look settings from a full settings array.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function pick( $settings ) {
		return array_intersect_key( (array) $settings, array_flip( self::keys() ) );
	}

	/**
	 * All saved styles, id => [ name, saved, data, fonts ].
	 *
	 * @return array
	 */
	public static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Find a style by its id or name (any case).
	 *
	 * @param string $ref Id or name.
	 * @return array|null Style with its id under 'id'.
	 */
	public static function find( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return null;
		}
		$all = self::all();
		$id  = sanitize_title( $ref );
		if ( isset( $all[ $id ] ) ) {
			return array( 'id' => $id ) + $all[ $id ];
		}
		foreach ( $all as $k => $st ) {
			if ( 0 === strcasecmp( $st['name'], $ref ) || sanitize_title( $st['name'] ) === $id ) {
				return array( 'id' => $k ) + $st;
			}
		}
		return null;
	}

	/**
	 * A name for a new style when none was typed: Style A, Style B, ...
	 *
	 * @return string
	 */
	private static function next_name() {
		$all = self::all();
		foreach ( range( 'A', 'Z' ) as $l ) {
			/* translators: %s: a letter, A to Z */
			$name = sprintf( __( 'Style %s', 'laminate-tour-dates' ), $l );
			if ( ! self::find( $name ) ) {
				return $name;
			}
		}
		/* translators: %d: number of saved styles */
		return sprintf( __( 'Style %d', 'laminate-tour-dates' ), count( $all ) + 1 );
	}

	/**
	 * Save a look under a name. The same name updates that style.
	 *
	 * @param string $name     Name (empty picks the next free "Style A/B/...").
	 * @param array  $settings Sanitized settings.
	 * @return string The style's id.
	 */
	public static function store( $name, $settings ) {
		$name = mb_substr( sanitize_text_field( $name ), 0, 40 );
		$name = '' === $name ? self::next_name() : $name;
		$all  = self::all();
		$have = self::find( $name );
		$id   = $have ? $have['id'] : sanitize_title( $name );
		if ( ! $have ) {
			$id   = '' === $id ? 'style' : $id;
			$base = $id;
			$n    = 2;
			while ( isset( $all[ $id ] ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
		}
		$data       = self::pick( $settings );
		$all[ $id ] = array(
			'name'  => $name,
			'saved' => time(),
			'data'  => $data,
			'fonts' => self::fetch_fonts( $data ),
		);
		update_option( self::OPTION, $all, false );
		return $id;
	}

	/**
	 * Change a saved style's look, keeping its name.
	 *
	 * @param string $id   Style id.
	 * @param array  $data Sanitized look settings.
	 */
	public static function update( $id, $data ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return;
		}
		$all[ $id ]['data']  = self::pick( $data );
		$all[ $id ]['saved'] = time();
		$all[ $id ]['fonts'] = self::fetch_fonts( $all[ $id ]['data'] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Rename a style.
	 *
	 * @param string $id   Style id.
	 * @param string $name New name.
	 * @return bool False when the name is empty or taken.
	 */
	public static function rename( $id, $name ) {
		$all   = self::all();
		$name  = mb_substr( sanitize_text_field( $name ), 0, 40 );
		$other = self::find( $name );
		if ( '' === $name || ! isset( $all[ $id ] ) || ( $other && $other['id'] !== $id ) ) {
			return false;
		}
		$all[ $id ]['name'] = $name;
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Delete a style. Lists that used it show the main style.
	 *
	 * @param string $id Style id.
	 */
	public static function delete( $id ) {
		$all = self::all();
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * When fonts are hosted on the site, download this style's Google fonts now,
	 * so a page using the style needs nothing from Google.
	 *
	 * @param array $data Style data.
	 * @return string Stylesheet URL, or '' when not hosted.
	 */
	private static function fetch_fonts( $data ) {
		// Always the site's current font setting, never a value stored with the style.
		$s                 = array_merge( LAMTD_Settings::get(), $data );
		$s['google_fonts'] = (int) LAMTD_Settings::value( 'google_fonts' );
		if ( LAMTD_Fonts::LOCAL !== $s['google_fonts'] ) {
			return '';
		}
		$fams = LAMTD_Fonts::families( $s );
		if ( ! $fams ) {
			return '';
		}
		$res = LAMTD_Fonts::download( $fams );
		return empty( $res['url'] ) ? '' : $res['url'];
	}

	/**
	 * Options for block and widget pickers: '' => main style, then every saved style.
	 *
	 * @return array value => label.
	 */
	public static function choices() {
		$out = array( '' => __( 'Main style (from Settings)', 'laminate-tour-dates' ) );
		foreach ( self::all() as $id => $st ) {
			$out[ $id ] = $st['name'];
		}
		return $out;
	}

	/**
	 * Render something in a saved style. Unknown names fall back to the main style.
	 *
	 * @param string   $ref    Style id or name.
	 * @param callable $render Returns the HTML.
	 * @return string
	 */
	public static function wrap( $ref, $render ) {
		$st = self::find( $ref );
		if ( ! $st ) {
			return call_user_func( $render );
		}
		LAMTD_Render::enqueue();
		LAMTD_Settings::use_style( $st['id'], $st['data'] );
		$scope = '.lamtd.lamtd-s-' . $st['id'];
		$css   = LAMTD_Settings::font_face_css() . $scope . '{' . LAMTD_Settings::css_vars() . '}';
		self::enqueue_fonts( $st );
		$html = call_user_func( $render );
		LAMTD_Settings::use_style( null, null );
		$handle = 'lamtd-s-' . $st['id'];
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array( 'lamtd' ), LAMTD_VERSION );
			wp_add_inline_style( $handle, wp_strip_all_tags( $css ) );
		}
		wp_enqueue_style( $handle );
		return $html;
	}

	/**
	 * Load a saved style's Google fonts.
	 *
	 * @param array $st Style.
	 */
	public static function enqueue_fonts( $st ) {
		$s    = LAMTD_Settings::get();
		$fams = LAMTD_Fonts::families( $s );
		if ( ! $fams ) {
			return;
		}
		$mode = (int) $s['google_fonts'];
		if ( LAMTD_Fonts::GOOGLE === $mode ) {
			wp_enqueue_style( 'lamtd-fonts-' . $st['id'], LAMTD_Fonts::google_url( $fams ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's URL is versioned by its query.
		} elseif ( LAMTD_Fonts::LOCAL === $mode && ! empty( $st['fonts'] ) ) {
			wp_enqueue_style( 'lamtd-fonts-' . $st['id'], $st['fonts'], array(), (string) $st['saved'] );
		}
	}
}
