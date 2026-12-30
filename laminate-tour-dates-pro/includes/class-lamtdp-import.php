<?php
/**
 * Import tour dates from a CSV file, Bandsintown or Songkick.
 *
 * Every source becomes the same list of dates. The artist sees that list first (new, changed or
 * already on the site) and picks what to bring in. Bandsintown and Songkick can also sync every
 * day: new dates are added and cancelled ones are marked, without touching anything else the
 * artist has edited.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tour date import and sync.
 */
class LAMTDP_Import {

	const PAGE   = 'lamtdp-import';
	const OPTION = 'lamtdp_import';
	const CRON   = 'lamtdp_import_sync';
	const LOCATE = 'lamtdp_import_locate';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_lamtdp_import', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_lamtdp_import_template', array( __CLASS__, 'template' ) );
		add_action( self::CRON, array( __CLASS__, 'sync' ) );
		add_action( self::LOCATE, array( __CLASS__, 'locate_queue' ) );
		$auto = self::settings()['auto'];
		if ( $auto && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		} elseif ( ! $auto && wp_next_scheduled( self::CRON ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * Saved settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'bit_artist' => '',
				'bit_app'    => '',
				'sk_artist'  => '',
				'sk_key'     => '',
				'auto'       => 0,
				'publish'    => 1,
				'tour'       => '',
				'last'       => array(),
			)
		);
	}

	/**
	 * Admin menu entry.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Import dates', 'laminate-tour-dates-pro' ), __( 'Import dates', 'laminate-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Styles on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		wp_enqueue_style( 'lamtdp-import', LAMTDP_URL . 'assets/css/import.css', array( 'lamtdp-admin' ), LAMTDP_VERSION );
	}

	/**
	 * Screen URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE ) );
	}

	/* ---------------------------------------------------------------- Countries */

	/**
	 * Country list from the map data: code => [ name, continent ].
	 *
	 * @return array
	 */
	private static function countries() {
		static $c = null;
		if ( null === $c ) {
			$c    = array();
			$file = LAMTDP_DIR . 'assets/data/regions/index.json';
			$j    = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			foreach ( ( is_array( $j ) && isset( $j['countries'] ) ? $j['countries'] : array() ) as $row ) {
				$c[ $row[0] ] = array( $row[1], $row[2] );
			}
		}
		return $c;
	}

	/**
	 * A country code from a code or a name ("United Kingdom", "UK", "us", "Deutschland" stays as given).
	 *
	 * @param string $v Country.
	 * @return string Two-letter code (UK for Britain, as Lite uses), or the text as given.
	 */
	public static function country( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		$up    = strtoupper( $v );
		$alias = array(
			'GB'                       => 'UK',
			'UK'                       => 'UK',
			'GREAT BRITAIN'            => 'UK',
			'ENGLAND'                  => 'UK',
			'SCOTLAND'                 => 'UK',
			'WALES'                    => 'UK',
			'NORTHERN IRELAND'         => 'UK',
			'USA'                      => 'US',
			'UNITED STATES OF AMERICA' => 'US',
			'U.S.'                     => 'US',
			'SOUTH KOREA'              => 'KR',
			'KOREA'                    => 'KR',
			'RUSSIA'                   => 'RU',
			'CZECHIA'                  => 'CZ',
			'CZECH REPUBLIC'           => 'CZ',
			'HOLLAND'                  => 'NL',
		);
		if ( isset( $alias[ $up ] ) ) {
			return $alias[ $up ];
		}
		$all = self::countries();
		if ( 2 === strlen( $up ) && isset( $all[ $up ] ) ) {
			return 'GB' === $up ? 'UK' : $up;
		}
		foreach ( $all as $code => $row ) {
			if ( 0 === strcasecmp( remove_accents( $row[0] ), remove_accents( $v ) ) ) {
				return 'GB' === $code ? 'UK' : $code;
			}
		}
		return $v;
	}

	/**
	 * Lite's region for a country code.
	 *
	 * @param string $code Country code.
	 * @return string eu|na|la|as|oc|af or ''.
	 */
	public static function region( $code ) {
		$code = 'UK' === $code ? 'GB' : $code;
		if ( in_array( $code, array( 'US', 'CA' ), true ) ) {
			return 'na';
		}
		$all = self::countries();
		if ( ! isset( $all[ $code ] ) ) {
			return '';
		}
		$map = array(
			'EU' => 'eu',
			'NA' => 'la',
			'SA' => 'la',
			'AS' => 'as',
			'OC' => 'oc',
			'AF' => 'af',
		);
		return isset( $map[ $all[ $code ][1] ] ) ? $map[ $all[ $code ][1] ] : '';
	}

	/* ---------------------------------------------------------------- Sources */

	/**
	 * Ticket status from free text ("Sold out", "few left", "on sale").
	 *
	 * @param string $v Text.
	 * @return string Lite status.
	 */
	public static function status( $v ) {
		$v = strtolower( trim( (string) $v ) );
		$v = str_replace( array( '_', '-' ), ' ', $v );
		$m = array(
			'sold out'    => 'out',
			'soldout'     => 'out',
			'out'         => 'out',
			'cancel'      => 'cancelled',
			'postpone'    => 'cancelled',
			'coming soon' => 'soon',
			'soon'        => 'soon',
			'not on sale' => 'soon',
			'pre'         => 'pre',
			'few'         => 'near',
			'nearly'      => 'near',
			'low'         => 'near',
			'limited'     => 'near',
			'near'        => 'near',
		);
		foreach ( $m as $k => $s ) {
			if ( false !== strpos( $v, $k ) ) {
				return $s;
			}
		}
		return 'on';
	}

	/**
	 * A date as Y-m-d.
	 *
	 * @param string $v      Date text.
	 * @param string $format auto|dmy|mdy.
	 * @return string Empty when it can't be read.
	 */
	public static function date( $v, $format = 'auto' ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m ) ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] ) : '';
		}
		if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $v, $m ) ) {
			$y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
			$a = (int) $m[1];
			$b = (int) $m[2];
			if ( 'mdy' === $format || ( 'auto' === $format && $b > 12 ) ) {
				list( $a, $b ) = array( $b, $a );
			}
			return checkdate( $b, $a, $y ) ? sprintf( '%04d-%02d-%02d', $y, $b, $a ) : '';
		}
		$t = strtotime( $v );
		return $t ? gmdate( 'Y-m-d', $t ) : '';
	}

	/**
	 * A time as H:i.
	 *
	 * @param string $v Time text ("7:30pm", "19:30").
	 * @return string
	 */
	public static function time( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		$t = strtotime( '2000-01-01 ' . $v );
		return $t ? gmdate( 'H:i', $t ) : '';
	}

	/**
	 * One empty date, the shape every source fills.
	 *
	 * @return array
	 */
	private static function blank() {
		return array(
			'key'        => '',
			'title'      => '',
			'type'       => 'show',
			'date'       => '',
			'end_date'   => '',
			'time'       => '',
			'doors'      => '',
			'city'       => '',
			'country'    => '',
			'region'     => '',
			'status'     => 'on',
			'ticket_url' => '',
			'price'      => '',
			'onsale'     => '',
			'tour'       => '',
			'lat'        => null,
			'lng'        => null,
		);
	}

	/**
	 * CSV column names the importer understands, and other names people use for them.
	 *
	 * @return array field => aliases.
	 */
	public static function columns() {
		return array(
			'date'       => array( 'date', 'show date', 'start date', 'day', 'event date' ),
			'end_date'   => array( 'end date', 'end', 'until', 'last day' ),
			'time'       => array( 'time', 'show time', 'start time', 'on stage', 'set time' ),
			'doors'      => array( 'doors', 'doors open', 'door time' ),
			'title'      => array( 'venue', 'venue name', 'title', 'name', 'event', 'festival' ),
			'city'       => array( 'city', 'town', 'location' ),
			'country'    => array( 'country', 'country code' ),
			'status'     => array( 'status', 'ticket status', 'availability' ),
			'ticket_url' => array( 'tickets', 'ticket url', 'ticket link', 'url', 'link', 'tickets url' ),
			'price'      => array( 'price', 'prices', 'from' ),
			'type'       => array( 'type', 'event type' ),
			'tour'       => array( 'tour', 'tour name' ),
			'onsale'     => array( 'on sale', 'onsale', 'on sale date', 'general sale' ),
		);
	}

	/**
	 * Read a CSV file.
	 *
	 * @param string $file   Path.
	 * @param string $format Date format: auto|dmy|mdy.
	 * @return array|WP_Error Dates.
	 */
	public static function from_csv( $file, $format = 'auto' ) {
		$h = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading an upload.
		if ( ! $h ) {
			return new WP_Error( 'csv', __( 'That file could not be read.', 'laminate-tour-dates-pro' ) );
		}
		$first = fgets( $h );
		$sep   = substr_count( (string) $first, ';' ) > substr_count( (string) $first, ',' ) ? ';' : ( false !== strpos( (string) $first, "\t" ) ? "\t" : ',' );
		rewind( $h );
		$head = fgetcsv( $h, 0, $sep );
		if ( ! $head ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'csv', __( 'That file is empty.', 'laminate-tour-dates-pro' ) );
		}
		$map = array();
		foreach ( $head as $i => $name ) {
			$n = strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $name ) ) );
			foreach ( self::columns() as $field => $names ) {
				if ( in_array( $n, $names, true ) && ! in_array( $field, $map, true ) ) {
					$map[ $i ] = $field;
				}
			}
		}
		if ( ! in_array( 'date', $map, true ) ) {
			fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'csv', __( 'The file needs a Date column. Download the template to see the columns.', 'laminate-tour-dates-pro' ) );
		}
		$out = array();
		$row = 0;
		while ( ( $r = fgetcsv( $h, 0, $sep ) ) !== false && $row < 1000 ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$row;
			$d = self::blank();
			foreach ( $map as $i => $field ) {
				$d[ $field ] = isset( $r[ $i ] ) ? trim( (string) $r[ $i ] ) : '';
			}
			$d['date'] = self::date( $d['date'], $format );
			if ( ! $d['date'] ) {
				continue;
			}
			$d['end_date']   = self::date( $d['end_date'], $format );
			$d['time']       = self::time( $d['time'] );
			$d['doors']      = self::time( $d['doors'] );
			$d['status']     = self::status( $d['status'] );
			$d['type']       = false !== stripos( $d['type'], 'fest' ) || ( $d['end_date'] && $d['end_date'] > $d['date'] ) ? 'festival' : 'show';
			$d['country']    = self::country( $d['country'] );
			$d['region']     = self::region( $d['country'] );
			$d['ticket_url'] = esc_url_raw( $d['ticket_url'] );
			$on              = $d['onsale'] ? strtotime( $d['onsale'] ) : 0;
			$d['onsale']     = $on ? gmdate( 'Y-m-d\TH:i', $on ) : '';
			$d['key']        = 'csv:' . md5( $d['date'] . '|' . strtolower( $d['title'] . '|' . $d['city'] ) );
			$out[]           = $d;
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $out;
	}

	/**
	 * Fetch JSON.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	private static function get_json( $url ) {
		$r = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code || ! is_array( $j ) ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'http', sprintf( __( 'The service answered with an error (%d). Check the name and key.', 'laminate-tour-dates-pro' ), $code ) );
		}
		return $j;
	}

	/**
	 * Upcoming dates from Bandsintown.
	 *
	 * @param string $artist Artist name as on Bandsintown.
	 * @param string $app    App ID from Bandsintown for Artists.
	 * @return array|WP_Error
	 */
	public static function from_bandsintown( $artist, $app ) {
		if ( '' === trim( $artist ) || '' === trim( $app ) ) {
			return new WP_Error( 'setup', __( 'Add your artist name and app ID first.', 'laminate-tour-dates-pro' ) );
		}
		$j = self::get_json( 'https://rest.bandsintown.com/artists/' . rawurlencode( trim( $artist ) ) . '/events?date=upcoming&app_id=' . rawurlencode( trim( $app ) ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		if ( isset( $j['errorMessage'] ) || isset( $j['error'] ) ) {
			return new WP_Error( 'bit', __( 'Bandsintown did not recognise that artist or app ID.', 'laminate-tour-dates-pro' ) );
		}
		$out = array();
		foreach ( $j as $e ) {
			if ( ! is_array( $e ) || empty( $e['datetime'] ) ) {
				continue;
			}
			$v            = isset( $e['venue'] ) && is_array( $e['venue'] ) ? $e['venue'] : array();
			$d            = self::blank();
			$d['key']     = 'bit:' . ( isset( $e['id'] ) ? $e['id'] : md5( $e['datetime'] ) );
			$d['date']    = substr( $e['datetime'], 0, 10 );
			$t            = substr( $e['datetime'], 11, 5 );
			$d['time']    = '00:00' === $t ? '' : $t;
			$d['title']   = isset( $v['name'] ) ? $v['name'] : ( isset( $e['title'] ) ? $e['title'] : '' );
			$d['city']    = isset( $v['city'] ) ? $v['city'] : '';
			$d['country'] = self::country( isset( $v['country'] ) ? $v['country'] : '' );
			$d['region']  = self::region( $d['country'] );
			if ( isset( $v['latitude'], $v['longitude'] ) && is_numeric( $v['latitude'] ) ) {
				$d['lat'] = (float) $v['latitude'];
				$d['lng'] = (float) $v['longitude'];
			}
			foreach ( isset( $e['offers'] ) && is_array( $e['offers'] ) ? $e['offers'] : array() as $o ) {
				if ( ! empty( $o['url'] ) && '' === $d['ticket_url'] ) {
					$d['ticket_url'] = esc_url_raw( $o['url'] );
					$d['status']     = self::status( isset( $o['status'] ) ? $o['status'] : '' );
				}
			}
			if ( '' === $d['ticket_url'] && ! empty( $e['url'] ) ) {
				$d['ticket_url'] = esc_url_raw( $e['url'] );
			}
			if ( ! empty( $e['on_sale_datetime'] ) && strtotime( $e['on_sale_datetime'] ) > time() ) {
				$d['onsale'] = substr( $e['on_sale_datetime'], 0, 16 );
				$d['status'] = 'soon';
			}
			if ( ! empty( $e['festival_start_date'] ) ) {
				$d['type']     = 'festival';
				$d['title']    = ! empty( $e['title'] ) ? $e['title'] : $d['title'];
				$d['date']     = substr( $e['festival_start_date'], 0, 10 );
				$d['end_date'] = ! empty( $e['festival_end_date'] ) ? substr( $e['festival_end_date'], 0, 10 ) : '';
			}
			$out[] = $d;
		}
		return $out;
	}

	/**
	 * Upcoming dates from Songkick.
	 *
	 * @param string $artist Songkick artist ID (the number in the artist page address).
	 * @param string $key    Songkick API key.
	 * @return array|WP_Error
	 */
	public static function from_songkick( $artist, $key ) {
		$id = preg_match( '/(\d{3,})/', (string) $artist, $m ) ? $m[1] : '';
		if ( '' === $id || '' === trim( $key ) ) {
			return new WP_Error( 'setup', __( 'Add your Songkick artist ID (or artist page address) and API key first.', 'laminate-tour-dates-pro' ) );
		}
		$out = array();
		for ( $page = 1; $page <= 5; $page++ ) {
			$j = self::get_json( 'https://api.songkick.com/api/3.0/artists/' . $id . '/calendar.json?per_page=50&page=' . $page . '&apikey=' . rawurlencode( trim( $key ) ) );
			if ( is_wp_error( $j ) ) {
				return $out ? $out : $j;
			}
			$ev = isset( $j['resultsPage']['results']['event'] ) ? (array) $j['resultsPage']['results']['event'] : array();
			foreach ( $ev as $e ) {
				$d            = self::blank();
				$v            = isset( $e['venue'] ) && is_array( $e['venue'] ) ? $e['venue'] : array();
				$d['key']     = 'sk:' . ( isset( $e['id'] ) ? $e['id'] : md5( wp_json_encode( $e ) ) );
				$d['date']    = isset( $e['start']['date'] ) ? $e['start']['date'] : '';
				$d['time']    = isset( $e['start']['time'] ) && $e['start']['time'] ? substr( $e['start']['time'], 0, 5 ) : '';
				$d['title']   = isset( $v['displayName'] ) && 'Unknown venue' !== $v['displayName'] ? $v['displayName'] : '';
				$loc          = isset( $e['location']['city'] ) ? $e['location']['city'] : '';
				$bits         = array_map( 'trim', explode( ',', $loc ) );
				$d['city']    = $bits ? $bits[0] : '';
				$ctry         = isset( $v['metroArea']['country']['displayName'] ) ? $v['metroArea']['country']['displayName'] : ( count( $bits ) > 1 ? end( $bits ) : '' );
				$d['country'] = self::country( $ctry );
				$d['region']  = self::region( $d['country'] );
				$lat          = isset( $v['lat'] ) && is_numeric( $v['lat'] ) ? $v['lat'] : ( isset( $e['location']['lat'] ) ? $e['location']['lat'] : null );
				$lng          = isset( $v['lng'] ) && is_numeric( $v['lng'] ) ? $v['lng'] : ( isset( $e['location']['lng'] ) ? $e['location']['lng'] : null );
				if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
					$d['lat'] = (float) $lat;
					$d['lng'] = (float) $lng;
				}
				$d['ticket_url'] = isset( $e['uri'] ) ? esc_url_raw( $e['uri'] ) : '';
				$st              = isset( $e['status'] ) ? $e['status'] : 'ok';
				$d['status']     = 'cancelled' === $st || 'postponed' === $st ? 'cancelled' : 'on';
				if ( isset( $e['type'] ) && 'Festival' === $e['type'] ) {
					$d['type']     = 'festival';
					$d['title']    = isset( $e['series']['displayName'] ) ? $e['series']['displayName'] : preg_replace( '/\s+\d{4}$/', '', (string) ( isset( $e['displayName'] ) ? $e['displayName'] : $d['title'] ) );
					$d['end_date'] = isset( $e['end']['date'] ) ? $e['end']['date'] : '';
				}
				if ( $d['date'] ) {
					$out[] = $d;
				}
			}
			$total = isset( $j['resultsPage']['totalEntries'] ) ? (int) $j['resultsPage']['totalEntries'] : 0;
			if ( $page * 50 >= $total ) {
				break;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------- Matching */

	/**
	 * The show already on the site for an imported date, if any.
	 *
	 * @param array $d Date.
	 * @return int Post ID or 0.
	 */
	public static function match( $d ) {
		$ids = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtdp_ext', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'     => $d['key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			)
		);
		if ( $ids ) {
			return (int) $ids[0];
		}
		$same = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending' ),
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'     => $d['date'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			)
		);
		$norm = function ( $s ) {
			return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) );
		};
		foreach ( $same as $id ) {
			$t = $norm( get_the_title( $id ) );
			$c = $norm( get_post_meta( $id, '_lamtd_city', true ) );
			if ( ( '' !== $t && $t === $norm( $d['title'] ) ) || ( '' !== $c && $c === $norm( $d['city'] ) ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * What would change for one date: new, update (with the fields), same, or past.
	 *
	 * @param array $d Date.
	 * @return array state, id, changes.
	 */
	public static function diff( $d ) {
		if ( ( $d['end_date'] ? $d['end_date'] : $d['date'] ) < LAMTD_Show::today() ) {
			return array(
				'state'   => 'past',
				'id'      => 0,
				'changes' => array(),
			);
		}
		$id = self::match( $d );
		if ( ! $id ) {
			return array(
				'state'   => 'new',
				'id'      => 0,
				'changes' => array(),
			);
		}
		$s       = LAMTD_Show::get( $id );
		$changes = array();
		foreach ( array( 'date', 'end_date', 'time', 'doors', 'city', 'status', 'ticket_url', 'price' ) as $f ) {
			// Songkick links to its own event page: only use it when the show has no ticket link.
			if ( 'ticket_url' === $f && 0 === strpos( $d['key'], 'sk:' ) && '' !== (string) $s[ $f ] ) {
				continue;
			}
			if ( '' !== (string) $d[ $f ] && (string) $d[ $f ] !== (string) $s[ $f ] ) {
				$changes[] = $f;
			}
		}
		return array(
			'state'   => $changes ? 'update' : 'same',
			'id'      => $id,
			'changes' => $changes,
		);
	}

	/**
	 * Create or update one show.
	 *
	 * @param array $d    Date.
	 * @param int   $id   Existing show, or 0.
	 * @param array $only Fields to change on an existing show (empty = all given).
	 * @return int Post ID, or 0.
	 */
	public static function save( $d, $id = 0, $only = array() ) {
		$set    = self::settings();
		$fields = LAMTD_Post_Types::fields();
		if ( ! $id ) {
			$id = wp_insert_post(
				array(
					'post_type'   => LAMTD_Post_Types::SHOW,
					'post_status' => $set['publish'] ? 'publish' : 'draft',
					'post_title'  => '' !== $d['title'] ? $d['title'] : ( $d['city'] ? $d['city'] : __( 'New show', 'laminate-tour-dates-pro' ) ),
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				return 0;
			}
			$only = array();
			update_post_meta( $id, '_lamtdp_ext', $d['key'] );
			$tour = '' !== $d['tour'] ? $d['tour'] : $set['tour'];
			if ( '' !== $tour && 'festival' !== $d['type'] ) {
				$term = term_exists( $tour, LAMTD_Post_Types::TOUR );
				$term = $term ? $term : wp_insert_term( $tour, LAMTD_Post_Types::TOUR );
				if ( ! is_wp_error( $term ) ) {
					wp_set_object_terms( $id, (int) $term['term_id'], LAMTD_Post_Types::TOUR );
				}
			}
		} elseif ( '' === (string) get_post_meta( $id, '_lamtdp_ext', true ) ) {
			update_post_meta( $id, '_lamtdp_ext', $d['key'] );
		}
		foreach ( array( 'type', 'date', 'end_date', 'time', 'doors', 'city', 'country', 'region', 'status', 'ticket_url', 'price', 'onsale' ) as $f ) {
			if ( $only && ! in_array( $f, $only, true ) ) {
				continue;
			}
			if ( '' === (string) $d[ $f ] ) {
				continue;
			}
			update_post_meta( $id, '_lamtd_' . $f, LAMTD_Post_Types::sanitize( $d[ $f ], $fields[ $f ] ) );
		}
		if ( 'festival' === $d['type'] && ! $only && ! get_post_meta( $id, '_lamtd_play_date', true ) ) {
			update_post_meta( $id, '_lamtd_play_date', $d['date'] );
		}
		if ( null !== $d['lat'] && ( ! $only || in_array( 'city', $only, true ) || '' === get_post_meta( $id, '_lamtdp_lat', true ) ) ) {
			update_post_meta( $id, '_lamtdp_lat', (string) round( $d['lat'], 5 ) );
			update_post_meta( $id, '_lamtdp_lng', (string) round( $d['lng'], 5 ) );
			delete_post_meta( $id, LAMTDP_Street::META );
		} elseif ( '' === get_post_meta( $id, '_lamtdp_lat', true ) ) {
			self::locate_later( $id );
		}
		return (int) $id;
	}

	/**
	 * Put a show in line to be found on the map in the background.
	 *
	 * @param int $id Show.
	 */
	public static function locate_later( $id ) {
		$q   = get_option( 'lamtdp_locate_queue', array() );
		$q   = is_array( $q ) ? $q : array();
		$q[] = (int) $id;
		update_option( 'lamtdp_locate_queue', array_values( array_unique( $q ) ), false );
		if ( ! wp_next_scheduled( self::LOCATE ) ) {
			wp_schedule_single_event( time() + 10, self::LOCATE );
		}
	}

	/**
	 * Find map coordinates for imported shows, a few at a time (the free geocoder allows one a second).
	 */
	public static function locate_queue() {
		$q = get_option( 'lamtdp_locate_queue', array() );
		$q = is_array( $q ) ? $q : array();
		if ( ! $q || ! class_exists( 'LAMTDP_Map' ) ) {
			return;
		}
		$batch = array_splice( $q, 0, 20 );
		foreach ( $batch as $id ) {
			LAMTDP_Map::locate( (int) $id );
			sleep( 1 );
		}
		update_option( 'lamtdp_locate_queue', $q, false );
		if ( $q ) {
			wp_schedule_single_event( time() + 30, self::LOCATE );
		}
	}

	/**
	 * Daily sync: add new dates and mark cancelled ones, nothing else.
	 */
	public static function sync() {
		$set  = self::settings();
		$list = array();
		if ( $set['bit_artist'] && $set['bit_app'] ) {
			$r = self::from_bandsintown( $set['bit_artist'], $set['bit_app'] );
			if ( ! is_wp_error( $r ) ) {
				$list = array_merge( $list, $r );
			}
		}
		if ( $set['sk_artist'] && $set['sk_key'] ) {
			$r = self::from_songkick( $set['sk_artist'], $set['sk_key'] );
			if ( ! is_wp_error( $r ) ) {
				$list = array_merge( $list, $r );
			}
		}
		$added = 0;
		foreach ( $list as $d ) {
			$diff = self::diff( $d );
			if ( 'new' === $diff['state'] ) {
				$added += self::save( $d ) ? 1 : 0;
			} elseif ( 'update' === $diff['state'] && in_array( 'status', $diff['changes'], true ) && 'cancelled' === $d['status'] ) {
				self::save( $d, $diff['id'], array( 'status' ) );
			}
		}
		$set['last'] = array(
			'time'  => time(),
			'added' => $added,
		);
		update_option( self::OPTION, $set, false );
	}

	/* ---------------------------------------------------------------- Screen */

	/**
	 * Where the preview list waits between the two steps.
	 *
	 * @return string Transient name.
	 */
	private static function slot() {
		return 'lamtdp_import_' . get_current_user_id();
	}

	/**
	 * Save settings, fetch a preview, or import the picked dates.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_import' );
		$set = self::settings();
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$src = isset( $_POST['src'] ) ? sanitize_key( wp_unslash( $_POST['src'] ) ) : 'csv';

		foreach ( array( 'bit_artist', 'bit_app', 'sk_artist', 'sk_key', 'tour' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$set[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		if ( isset( $_POST['opts'] ) ) {
			$set['auto']    = empty( $_POST['auto'] ) ? 0 : 1;
			$set['publish'] = empty( $_POST['publish'] ) ? 0 : 1;
		}
		update_option( self::OPTION, $set, false );

		if ( 'import' === $do ) {
			$list = get_transient( self::slot() );
			$pick = isset( $_POST['pick'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['pick'] ) ) : array();
			$n    = array(
				'added'   => 0,
				'updated' => 0,
			);
			if ( is_array( $list ) ) {
				foreach ( $pick as $i ) {
					if ( ! isset( $list[ $i ] ) ) {
						continue;
					}
					$diff = self::diff( $list[ $i ] );
					if ( 'new' === $diff['state'] && self::save( $list[ $i ] ) ) {
						++$n['added'];
					} elseif ( 'update' === $diff['state'] && self::save( $list[ $i ], $diff['id'], $diff['changes'] ) ) {
						++$n['updated'];
					}
				}
			}
			delete_transient( self::slot() );
			wp_safe_redirect(
				self::url(
					array(
						'src'  => $src,
						'done' => $n['added'] . '-' . $n['updated'],
					)
				)
			);
			exit;
		}

		if ( 'fetch' === $do ) {
			if ( 'bit' === $src ) {
				$list = self::from_bandsintown( $set['bit_artist'], $set['bit_app'] );
			} elseif ( 'sk' === $src ) {
				$list = self::from_songkick( $set['sk_artist'], $set['sk_key'] );
			} else {
				$file   = isset( $_FILES['csv']['tmp_name'] ) ? sanitize_text_field( $_FILES['csv']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- checked below.
				$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'auto';
				$list   = $file && is_uploaded_file( $file ) ? self::from_csv( $file, $format ) : new WP_Error( 'csv', __( 'Choose a CSV file first.', 'laminate-tour-dates-pro' ) );
			}
			if ( is_wp_error( $list ) ) {
				set_transient( self::slot() . '_err', $list->get_error_message(), 120 );
				wp_safe_redirect( self::url( array( 'src' => $src ) ) );
				exit;
			}
			usort(
				$list,
				function ( $a, $b ) {
					return strcmp( $a['date'], $b['date'] );
				}
			);
			set_transient( self::slot(), $list, HOUR_IN_SECONDS );
			wp_safe_redirect(
				self::url(
					array(
						'src'    => $src,
						'review' => 1,
					)
				)
			);
			exit;
		}
		wp_safe_redirect(
			self::url(
				array(
					'src'   => $src,
					'saved' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Template CSV with the columns and two example rows.
	 */
	public static function template() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_import_template' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=tour-dates-template.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'Date', 'End date', 'Doors', 'Time', 'Venue', 'City', 'Country', 'Status', 'Tickets', 'Price', 'Type', 'Tour', 'On sale' ) );
		fputcsv( $out, array( '2027-03-14', '', '18:00', '19:30', 'Example Arena', 'London', 'UK', 'On sale', 'https://example.com/tickets', 'From £45', 'Show', 'World Tour', '' ) );
		fputcsv( $out, array( '2027-06-25', '2027-06-27', '', '', 'Example Festival', 'Lisbon', 'PT', 'Few left', 'https://example.com/festival', '', 'Festival', '', '' ) );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Import screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$set  = self::settings();
		$src  = isset( $_GET['src'] ) ? sanitize_key( wp_unslash( $_GET['src'] ) ) : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view only.
		$src  = in_array( $src, array( 'csv', 'bit', 'sk' ), true ) ? $src : 'csv';
		$list = ! empty( $_GET['review'] ) ? get_transient( self::slot() ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$err  = get_transient( self::slot() . '_err' );
		if ( $err ) {
			delete_transient( self::slot() . '_err' );
		}
		$tabs   = array(
			'csv' => array( __( 'CSV file', 'laminate-tour-dates-pro' ), __( 'From a spreadsheet', 'laminate-tour-dates-pro' ) ),
			'bit' => array( 'Bandsintown', __( 'Sync with your artist page', 'laminate-tour-dates-pro' ) ),
			'sk'  => array( 'Songkick', __( 'Sync with your artist page', 'laminate-tour-dates-pro' ) ),
		);
		$labels = array(
			'new'    => __( 'New', 'laminate-tour-dates-pro' ),
			'update' => __( 'Changed', 'laminate-tour-dates-pro' ),
			'same'   => __( 'Already here', 'laminate-tour-dates-pro' ),
			'past'   => __( 'Past', 'laminate-tour-dates-pro' ),
		);
		$names  = array(
			'date'       => __( 'date', 'laminate-tour-dates-pro' ),
			'end_date'   => __( 'end date', 'laminate-tour-dates-pro' ),
			'time'       => __( 'time', 'laminate-tour-dates-pro' ),
			'doors'      => __( 'doors', 'laminate-tour-dates-pro' ),
			'city'       => __( 'city', 'laminate-tour-dates-pro' ),
			'status'     => __( 'ticket status', 'laminate-tour-dates-pro' ),
			'ticket_url' => __( 'ticket link', 'laminate-tour-dates-pro' ),
			'price'      => __( 'price', 'laminate-tour-dates-pro' ),
		);
		?>
		<div class="wrap lamtdp-wrap lamtdp-im">
			<h1><?php esc_html_e( 'Import dates', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Bring your dates in from a spreadsheet, Bandsintown or Songkick. You see every date before it is added, and nothing you edited by hand is overwritten unless you tick it.', 'laminate-tour-dates-pro' ); ?></p>
			<?php if ( $err ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>
			<?php
			if ( ! empty( $_GET['done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$bits = array_map( 'absint', explode( '-', sanitize_text_field( wp_unslash( $_GET['done'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				?>
				<div class="notice notice-success lamtdp-im__done"><p>
				<?php
				/* translators: 1: dates added, 2: dates updated */
				echo esc_html( sprintf( __( 'Done. %1$s added, %2$s updated. Map pins for new venues are found in the background.', 'laminate-tour-dates-pro' ), number_format_i18n( $bits[0] ), number_format_i18n( isset( $bits[1] ) ? $bits[1] : 0 ) ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW ) ); ?>"><?php esc_html_e( 'See all shows', 'laminate-tour-dates-pro' ); ?></a></p></div>
			<?php endif; ?>

			<nav class="lamtdp-im__src" aria-label="<?php esc_attr_e( 'Import from', 'laminate-tour-dates-pro' ); ?>">
				<?php foreach ( $tabs as $k => $t ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'src' => $k ) ) ); ?>" class="lamtdp-im__tab is-<?php echo esc_attr( $k ); ?><?php echo $src === $k ? ' is-on' : ''; ?>"<?php echo $src === $k ? ' aria-current="page"' : ''; ?>>
						<i aria-hidden="true"></i><b><?php echo esc_html( $t[0] ); ?></b><span><?php echo esc_html( $t[1] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( is_array( $list ) ) : ?>
				<?php
				$rows = array();
				$cnt  = array_fill_keys( array_keys( $labels ), 0 );
				foreach ( $list as $i => $d ) {
					$diff = self::diff( $d );
					++$cnt[ $diff['state'] ];
					$rows[ $i ] = array( $d, $diff );
				}
				?>
				<form class="lamtdp-card lamtdp-im__review" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'lamtdp_import' ); ?>
					<input type="hidden" name="action" value="lamtdp_import">
					<input type="hidden" name="do" value="import">
					<input type="hidden" name="src" value="<?php echo esc_attr( $src ); ?>">
					<div class="lamtdp-card__head">
						<h2>
						<?php
						/* translators: %s: number of dates */
						echo esc_html( sprintf( _n( '%s date found', '%s dates found', count( $list ), 'laminate-tour-dates-pro' ), number_format_i18n( count( $list ) ) ) );
						?>
						</h2>
						<span class="lamtdp-im__sum">
						<?php foreach ( $cnt as $k => $n ) : ?>
							<?php if ( $n ) : ?>
								<span class="lamtdp-im__tag is-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( number_format_i18n( $n ) . ' ' . $labels[ $k ] ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
						</span>
					</div>
					<div class="lamtdp-in__scroll">
					<table class="lamtdp-table lamtdp-im__table">
						<thead><tr>
							<th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Import', 'laminate-tour-dates-pro' ); ?></span></th>
							<th><?php esc_html_e( 'Date', 'laminate-tour-dates-pro' ); ?></th>
							<th><?php esc_html_e( 'Venue', 'laminate-tour-dates-pro' ); ?></th>
							<th><?php esc_html_e( 'City', 'laminate-tour-dates-pro' ); ?></th>
							<th><?php esc_html_e( 'Tickets', 'laminate-tour-dates-pro' ); ?></th>
							<th><?php esc_html_e( 'What happens', 'laminate-tour-dates-pro' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $rows as $i => $r ) : ?>
							<?php
							list( $d, $diff ) = $r;
							$can              = in_array( $diff['state'], array( 'new', 'update' ), true );
							?>
							<tr class="is-<?php echo esc_attr( $diff['state'] ); ?>">
								<td><input type="checkbox" name="pick[]" value="<?php echo esc_attr( $i ); ?>" <?php checked( $can ); ?> <?php disabled( ! $can ); ?> aria-label="<?php esc_attr_e( 'Import this date', 'laminate-tour-dates-pro' ); ?>"></td>
								<td class="lamtdp-im__date"><?php echo esc_html( wp_date( 'D j M Y', LAMTD_Show::ts( $d['date'] ) ) . ( $d['end_date'] && $d['end_date'] !== $d['date'] ? ' – ' . wp_date( 'j M', LAMTD_Show::ts( $d['end_date'] ) ) : '' ) ); ?><?php echo $d['time'] ? '<small>' . esc_html( $d['time'] ) . '</small>' : ''; ?></td>
								<td><b><?php echo esc_html( $d['title'] ? $d['title'] : '–' ); ?></b><?php echo 'festival' === $d['type'] ? ' <span class="lamtdp-pill">' . esc_html__( 'Festival', 'laminate-tour-dates-pro' ) . '</span>' : ''; ?></td>
								<td><?php echo esc_html( trim( $d['city'] . ( $d['country'] ? ', ' . $d['country'] : '' ), ', ' ) ); ?></td>
								<td><?php echo esc_html( LAMTD_Show::statuses()[ $d['status'] ] ?? $d['status'] ); ?></td>
								<td>
									<span class="lamtdp-im__tag is-<?php echo esc_attr( $diff['state'] ); ?>"><?php echo esc_html( $labels[ $diff['state'] ] ); ?></span>
									<?php if ( 'update' === $diff['state'] ) : ?>
										<small class="lamtdp-im__what">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: list of fields */
												__( 'Updates the %s', 'laminate-tour-dates-pro' ),
												implode(
													', ',
													array_map(
														function ( $f ) use ( $names ) {
															return $names[ $f ];
														},
														$diff['changes']
													)
												)
											)
										); // phpcs:ignore Generic.Formatting.MultipleStatementAlignment
										?>
										</small>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					</div>
					<div class="lamtdp-im__acts">
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Import ticked dates', 'laminate-tour-dates-pro' ); ?></button>
						<a class="button" href="<?php echo esc_url( self::url( array( 'src' => $src ) ) ); ?>"><?php esc_html_e( 'Cancel', 'laminate-tour-dates-pro' ); ?></a>
					</div>
				</form>
			<?php else : ?>
				<form class="lamtdp-card lamtdp-im__form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'lamtdp_import' ); ?>
					<input type="hidden" name="action" value="lamtdp_import">
					<input type="hidden" name="src" value="<?php echo esc_attr( $src ); ?>">
					<?php if ( 'csv' === $src ) : ?>
						<h2><?php esc_html_e( 'Import a CSV file', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'Export your dates from Excel, Numbers or Google Sheets as CSV. Only a Date column is needed; Venue, City, Country, Doors, Time, Status, Tickets, Price, Type, Tour and End date are read when they are there.', 'laminate-tour-dates-pro' ); ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lamtdp_import_template' ), 'lamtdp_import_template' ) ); ?>"><?php esc_html_e( 'Download the template', 'laminate-tour-dates-pro' ); ?></a></p>
						<label class="lamtdp-im__drop">
							<input type="file" name="csv" accept=".csv,text/csv,.tsv,text/tab-separated-values" required>
							<b><?php esc_html_e( 'Choose a CSV file', 'laminate-tour-dates-pro' ); ?></b>
							<span><?php esc_html_e( 'or drop it here', 'laminate-tour-dates-pro' ); ?></span>
						</label>
						<script>
						document.querySelectorAll( '.lamtdp-im__drop input' ).forEach( function ( i ) {
							i.addEventListener( 'change', function () {
								var f = i.files && i.files[0];
								i.parentNode.classList.toggle( 'has-file', !! f );
								if ( f ) {
									i.parentNode.querySelector( 'b' ).textContent = f.name;
								}
							} );
						} );
						</script>
						<div class="lamtdp-new__row">
							<label><?php esc_html_e( 'Dates are written', 'laminate-tour-dates-pro' ); ?>
								<select name="format">
									<option value="auto"><?php esc_html_e( 'Work it out (2027-03-14)', 'laminate-tour-dates-pro' ); ?></option>
									<option value="dmy"><?php esc_html_e( 'Day first (14/03/2027)', 'laminate-tour-dates-pro' ); ?></option>
									<option value="mdy"><?php esc_html_e( 'Month first (03/14/2027)', 'laminate-tour-dates-pro' ); ?></option>
								</select>
							</label>
							<label><?php esc_html_e( 'Tour for new dates', 'laminate-tour-dates-pro' ); ?>
								<input type="text" name="tour" value="<?php echo esc_attr( $set['tour'] ); ?>" placeholder="<?php esc_attr_e( 'Optional, e.g. World Tour', 'laminate-tour-dates-pro' ); ?>">
							</label>
						</div>
					<?php elseif ( 'bit' === $src ) : ?>
						<h2><?php esc_html_e( 'Bandsintown', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'Ask Bandsintown for Artists for an app ID (Settings > Get API key), then add your artist name exactly as it shows on Bandsintown.', 'laminate-tour-dates-pro' ); ?></p>
						<div class="lamtdp-new__row">
							<label><?php esc_html_e( 'Artist name', 'laminate-tour-dates-pro' ); ?><input type="text" name="bit_artist" value="<?php echo esc_attr( $set['bit_artist'] ); ?>" placeholder="Paper Satellites"></label>
							<label><?php esc_html_e( 'App ID', 'laminate-tour-dates-pro' ); ?><input type="text" name="bit_app" value="<?php echo esc_attr( $set['bit_app'] ); ?>" autocomplete="off"></label>
							<label><?php esc_html_e( 'Tour for new dates', 'laminate-tour-dates-pro' ); ?><input type="text" name="tour" value="<?php echo esc_attr( $set['tour'] ); ?>" placeholder="<?php esc_attr_e( 'Optional, e.g. World Tour', 'laminate-tour-dates-pro' ); ?>"></label>
						</div>
					<?php else : ?>
						<h2><?php esc_html_e( 'Songkick', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'Paste your Songkick artist page address (or just its number) and your Songkick API key. Songkick gives keys to partners, so ask them or your label if you do not have one.', 'laminate-tour-dates-pro' ); ?></p>
						<div class="lamtdp-new__row">
							<label><?php esc_html_e( 'Artist page or ID', 'laminate-tour-dates-pro' ); ?><input type="text" name="sk_artist" value="<?php echo esc_attr( $set['sk_artist'] ); ?>" placeholder="https://www.songkick.com/artists/123456"></label>
							<label><?php esc_html_e( 'API key', 'laminate-tour-dates-pro' ); ?><input type="text" name="sk_key" value="<?php echo esc_attr( $set['sk_key'] ); ?>" autocomplete="off"></label>
							<label><?php esc_html_e( 'Tour for new dates', 'laminate-tour-dates-pro' ); ?><input type="text" name="tour" value="<?php echo esc_attr( $set['tour'] ); ?>" placeholder="<?php esc_attr_e( 'Optional, e.g. World Tour', 'laminate-tour-dates-pro' ); ?>"></label>
						</div>
					<?php endif; ?>

					<div class="lamtdp-im__opts">
						<input type="hidden" name="opts" value="1">
						<label><input type="checkbox" name="publish" value="1" <?php checked( $set['publish'] ); ?>> <?php esc_html_e( 'Publish new dates straight away (untick to add them as drafts)', 'laminate-tour-dates-pro' ); ?></label>
						<?php if ( 'csv' !== $src ) : ?>
							<label><input type="checkbox" name="auto" value="1" <?php checked( $set['auto'] ); ?>> <?php esc_html_e( 'Check every day: add new dates and mark cancelled ones', 'laminate-tour-dates-pro' ); ?></label>
							<?php if ( ! empty( $set['last']['time'] ) ) : ?>
								<p class="description">
								<?php
								/* translators: 1: time ago, 2: number of dates */
								echo esc_html( sprintf( __( 'Last checked %1$s ago, %2$s new.', 'laminate-tour-dates-pro' ), human_time_diff( $set['last']['time'] ), number_format_i18n( $set['last']['added'] ) ) );
								?>
								</p>
							<?php endif; ?>
						<?php else : ?>
							<input type="hidden" name="auto" value="<?php echo esc_attr( $set['auto'] ); ?>">
						<?php endif; ?>
					</div>
					<div class="lamtdp-im__acts">
						<button type="submit" name="do" value="fetch" class="button button-primary"><?php echo esc_html( 'csv' === $src ? __( 'Read the file', 'laminate-tour-dates-pro' ) : __( 'Find my dates', 'laminate-tour-dates-pro' ) ); ?></button>
						<?php if ( 'csv' !== $src ) : ?>
							<button type="submit" name="do" value="save" class="button" formnovalidate><?php esc_html_e( 'Save settings', 'laminate-tour-dates-pro' ); ?></button>
						<?php endif; ?>
						<span class="lamtdp-since"><?php esc_html_e( 'You see the dates before anything is added.', 'laminate-tour-dates-pro' ); ?></span>
					</div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
