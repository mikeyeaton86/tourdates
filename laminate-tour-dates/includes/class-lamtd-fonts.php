<?php
/**
 * Google Fonts: the full font list, the right weights for each family, and
 * optional hosting of the font files on the artist's own site (no requests to Google from visitors).
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Font helpers.
 */
class LAMTD_Fonts {

	const NONE   = 0;
	const GOOGLE = 1;
	const LOCAL  = 2;
	const OPTION = 'lamtd_local_fonts';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_option_' . LAMTD_Settings::OPTION, array( __CLASS__, 'on_save' ), 10, 0 );
		add_action( 'update_option_' . LAMTD_Settings::OPTION, array( __CLASS__, 'on_save' ), 10, 0 );
		add_action( 'admin_init', array( __CLASS__, 'retry' ) );
	}

	/**
	 * Saving unchanged settings doesn't fire the update hook, so retry a failed download
	 * whenever the settings page reloads after a save.
	 */
	public static function retry() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which page loaded.
		if ( isset( $_GET['page'], $_GET['settings-updated'] ) && 'lamtd-settings' === $_GET['page'] && current_user_can( 'manage_options' ) ) {
			self::on_save();
		}
	}

	/**
	 * Every Google font: [ family, category, weights ].
	 *
	 * @return array
	 */
	public static function all() {
		static $list = null;
		if ( null === $list ) {
			$raw  = file_get_contents( LAMTD_DIR . 'assets/data/google-fonts.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled file.
			$list = array();
			foreach ( (array) json_decode( (string) $raw, true ) as $f ) {
				$list[ $f[0] ] = $f;
			}
		}
		return $list;
	}

	/**
	 * URL of the font list for the admin picker.
	 *
	 * @return string
	 */
	public static function list_url() {
		return LAMTD_URL . 'assets/data/google-fonts.json';
	}

	/**
	 * Weights to request for a family, e.g. "400;600;700".
	 *
	 * @param string $family Family.
	 * @return string Empty if it is not a Google font.
	 */
	public static function weights( $family ) {
		$all = self::all();
		if ( ! isset( $all[ $family ] ) ) {
			return '';
		}
		$have = explode( ',', $all[ $family ][2] );
		$want = array_values( array_intersect( array( '400', '500', '600', '700', '800', '900' ), $have ) );
		return implode( ';', $want ? $want : $have );
	}

	/**
	 * Google families the settings use (skipping any font with an uploaded file).
	 *
	 * @param array|null $s Settings.
	 * @return array
	 */
	public static function families( $s = null ) {
		$s    = $s ? $s : LAMTD_Settings::get();
		$fams = array();
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			$f = isset( $s[ 'font_' . $k ] ) ? $s[ 'font_' . $k ] : '';
			if ( $f && empty( $s['font_files'][ $k ] ) && self::weights( $f ) ) {
				$fams[ $f ] = self::weights( $f );
			}
		}
		return $fams;
	}

	/**
	 * Google Fonts stylesheet URL.
	 *
	 * @param array $fams family => weights.
	 * @return string
	 */
	public static function google_url( $fams ) {
		$q = array();
		foreach ( $fams as $f => $w ) {
			$q[] = 'family=' . str_replace( '%20', '+', rawurlencode( $f ) ) . ':wght@' . $w;
		}
		return 'https://fonts.googleapis.com/css2?' . implode( '&', $q ) . '&display=swap';
	}

	/**
	 * Load the fonts on the front end, from Google or from the site's uploads.
	 */
	public static function enqueue() {
		$s    = LAMTD_Settings::get();
		$fams = self::families( $s );
		if ( ! $fams ) {
			return;
		}
		$mode = (int) $s['google_fonts'];
		if ( self::GOOGLE === $mode ) {
			wp_enqueue_style( 'lamtd-fonts', self::google_url( $fams ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's URL is versioned by its query.
		} elseif ( self::LOCAL === $mode ) {
			$local = get_option( self::OPTION );
			if ( is_array( $local ) && ! empty( $local['url'] ) && self::key( $fams ) === $local['key'] ) {
				wp_enqueue_style( 'lamtd-fonts', $local['url'], array(), $local['key'] );
			}
		}
	}

	/**
	 * A key for a set of families, so files are only fetched again when the fonts change.
	 *
	 * @param array $fams family => weights.
	 * @return string
	 */
	private static function key( $fams ) {
		ksort( $fams );
		return substr( md5( wp_json_encode( $fams ) ), 0, 12 );
	}

	/**
	 * After settings are saved: download the font files if the artist chose to host them.
	 */
	public static function on_save() {
		$s = LAMTD_Settings::get();
		if ( self::LOCAL !== (int) $s['google_fonts'] ) {
			return;
		}
		$fams = self::families( $s );
		if ( ! $fams ) {
			return;
		}
		$local = get_option( self::OPTION );
		if ( is_array( $local ) && self::key( $fams ) === $local['key'] && ! empty( $local['url'] ) ) {
			return;
		}
		$result = self::download( $fams );
		update_option( self::OPTION, $result, false );
	}

	/**
	 * Fetch the stylesheet and its woff2 files (Latin and Latin Extended) into uploads/laminate-fonts.
	 *
	 * @param array $fams family => weights.
	 * @return array key, url, error.
	 */
	public static function download( $fams ) {
		$key  = self::key( $fams );
		$fail = array(
			'key'   => $key,
			'url'   => '',
			'error' => __( 'Laminate could not download the fonts from Google, so it is using your theme\'s fonts for now. Save the settings again to retry, or choose "Load from Google".', 'laminate-tour-dates' ),
		);
		$res  = wp_remote_get(
			self::google_url( $fams ),
			array(
				'timeout'    => 20,
				// Google sends woff2 files to modern browsers only.
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return $fail;
		}
		$css = (string) wp_remote_retrieve_body( $res );
		// Keep only the Latin blocks; most sites never need the other scripts.
		preg_match_all( '#/\*\s*([a-z\-\[\]0-9]+)\s*\*/\s*(@font-face\s*\{[^}]*\})#i', $css, $blocks, PREG_SET_ORDER );
		if ( ! $blocks ) {
			return $fail;
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'laminate-fonts/' . $key;
		$url = trailingslashit( $up['baseurl'] ) . 'laminate-fonts/' . $key;
		if ( ! wp_mkdir_p( $dir ) ) {
			return $fail;
		}
		$out = "/* Fonts from Google Fonts, hosted on this site by Laminate Tour Dates. */\n";
		foreach ( $blocks as $b ) {
			if ( ! in_array( strtolower( $b[1] ), array( 'latin', 'latin-ext' ), true ) ) {
				continue;
			}
			$face = $b[2];
			if ( ! preg_match( '#url\((https://fonts\.gstatic\.com/[^)\s]+\.woff2)\)#', $face, $m ) ) {
				continue;
			}
			$name = sanitize_file_name( md5( $m[1] ) . '.woff2' );
			$file = $dir . '/' . $name;
			if ( ! file_exists( $file ) ) {
				$font = wp_remote_get( $m[1], array( 'timeout' => 20 ) );
				if ( is_wp_error( $font ) || 200 !== wp_remote_retrieve_response_code( $font ) ) {
					return $fail;
				}
				file_put_contents( $file, wp_remote_retrieve_body( $font ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing into uploads.
			}
			$out .= '/* ' . $b[1] . ' */ ' . str_replace( $m[1], $url . '/' . $name, $face ) . "\n";
		}
		file_put_contents( $dir . '/fonts.css', $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing into uploads.
		return array(
			'key'   => $key,
			'url'   => $url . '/fonts.css',
			'error' => '',
		);
	}
}
