<?php
/**
 * The street map on upcoming show pages: "Getting there", the Map layout and the Ticket layout.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * A venue's street map.
 */
class LAMTDP_Street {

	/**
	 * How well a show's place is known: "venue", "city", or "" when that was never noted.
	 */
	const META = '_lamtdp_geo';

	const HOOK = 'lamtdp_street_check';

	/**
	 * Goes through the upcoming shows placed before we noted how well.
	 */
	const SWEEP = 'lamtdp_street_sweep';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'lamtd_show_looks', array( __CLASS__, 'looks' ) );
		add_filter( 'lamtd_show_coords', array( __CLASS__, 'coords' ), 10, 2 );
		add_filter( 'lamtd_show_map', array( __CLASS__, 'section' ), 10, 3 );
		add_filter( 'lamtd_show_picture', array( __CLASS__, 'picture' ), 10, 3 );
		add_filter( 'lamtd_show_halves', array( __CLASS__, 'halves' ) );
		add_filter( 'lamtd_layout_sections', array( __CLASS__, 'bits' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
		add_action( self::SWEEP, array( __CLASS__, 'sweep' ) );
		if ( ! get_option( 'lamtdp_street_swept' ) && ! wp_next_scheduled( self::SWEEP ) ) {
			wp_schedule_single_event( time(), self::SWEEP );
		}
	}

	/**
	 * Register the map's script and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-street', LAMTDP_URL . 'assets/css/street.css', array(), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-street', LAMTDP_URL . 'assets/js/street.js', array(), LAMTDP_VERSION, true );
	}

	/**
	 * Add the Map layout.
	 *
	 * @param array $looks key => label.
	 * @return array
	 */
	public static function looks( $looks ) {
		$at = array_search( 'ticket', array_keys( $looks ), true );
		return array_merge( array_slice( $looks, 0, (int) $at ), array( 'map' => __( 'Map: a big street map on top', 'laminate-tour-dates-pro' ) ), array_slice( $looks, (int) $at ) );
	}

	/**
	 * Songs can sit beside another short section.
	 *
	 * @param string[] $ids Sections.
	 * @return string[]
	 */
	public static function halves( $ids ) {
		return array_merge( $ids, array( 'songbook' ) );
	}

	/**
	 * The map's switches, with "Getting there" in Look > Layout.
	 *
	 * @param array $known Sections.
	 * @return array
	 */
	public static function bits( $known ) {
		if ( isset( $known['venue'] ) ) {
			$known['venue']['bits'] = array_merge( array( 'show_map', 'show_map_zoom' ), $known['venue']['bits'] );
		}
		return $known;
	}

	/**
	 * Where a show is, when we know the building.
	 *
	 * @param array|null $at Coordinates.
	 * @param array      $s  Show.
	 * @return array|null
	 */
	public static function coords( $at, $s ) {
		$here = self::place( $s );
		return $here && 'venue' === $here[2] ? array( $here[0], $here[1] ) : $at;
	}

	/**
	 * A show's coordinates and how well they're known.
	 *
	 * @param array $s Show.
	 * @return array|null [ latitude, longitude, "venue" or "city" ].
	 */
	private static function place( $s ) {
		$lat = get_post_meta( $s['id'], '_lamtdp_lat', true );
		$lng = get_post_meta( $s['id'], '_lamtdp_lng', true );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		$how = (string) get_post_meta( $s['id'], self::META, true );
		if ( '' === $how ) {
			// Placed before we noted this. Look once more in the background, and show the area until then.
			if ( ! wp_next_scheduled( self::HOOK, array( (int) $s['id'] ) ) ) {
				wp_schedule_single_event( time() + 5 + wp_rand( 0, 90 ), self::HOOK, array( (int) $s['id'] ) );
			}
			$how = 'city';
		}
		return array( (float) $lat, (float) $lng, $how );
	}

	/**
	 * Check every show placed by an older version, a few at a time, so its page doesn't have to wait for a visit.
	 */
	public static function sweep() {
		$after = (int) get_option( 'lamtdp_street_at', 0 );
		$ids   = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => array( 'publish', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- runs once, in the background.
				'meta_query'     => array(
					array(
						'key'     => '_lamtdp_lat',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => self::META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$ids = array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $after ) {
					return $id > $after;
				}
			)
		);
		foreach ( array_slice( $ids, 0, 8 ) as $i => $id ) {
			if ( $i ) {
				sleep( 1 );
			}
			self::check( $id );
			update_option( 'lamtdp_street_at', $id, false );
		}
		if ( count( $ids ) > 8 ) {
			wp_schedule_single_event( time() + 15, self::SWEEP );
			return;
		}
		delete_option( 'lamtdp_street_at' );
		update_option( 'lamtdp_street_swept', 1 );
	}

	/**
	 * Find out whether a show's coordinates are its venue's or only its city's.
	 *
	 * @param int $id Show.
	 */
	public static function check( $id ) {
		$lat = get_post_meta( $id, '_lamtdp_lat', true );
		if ( ! is_numeric( $lat ) || '' !== (string) get_post_meta( $id, self::META, true ) ) {
			return;
		}
		$s    = LAMTD_Show::get( $id );
		$city = LAMTDP_Map::geocode( implode( ', ', array_filter( array( $s['city'], $s['country'] ) ) ) );
		if ( ! $city ) {
			return;
		}
		$lng  = (float) get_post_meta( $id, '_lamtdp_lng', true );
		$same = abs( (float) $lat - $city[0] ) < 0.0005 && abs( $lng - $city[1] ) < 0.0005;
		if ( $same && LAMTDP_Map::locate( $id ) ) {
			// Only the city was known. That looked for the venue once more and noted what it found.
			return;
		}
		update_post_meta( $id, self::META, $same ? 'city' : 'venue' );
	}

	/**
	 * The map in "Getting there". The Map layout has it on top already.
	 *
	 * @param string $html HTML.
	 * @param array  $s    Show.
	 * @param string $look Layout.
	 * @return string
	 */
	public static function section( $html, $s, $look ) {
		return 'map' === $look ? $html : $html . self::map( $s );
	}

	/**
	 * The big map of the Map layout.
	 *
	 * @param string $html HTML.
	 * @param string $look Layout.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function picture( $html, $look, $s ) {
		return 'map' === $look ? self::map( $s, true ) : $html;
	}

	/**
	 * The map.
	 *
	 * @param array $s   Show.
	 * @param bool  $big Made for the top of the page.
	 * @return string
	 */
	private static function map( $s, $big = false ) {
		$at    = LAMTD_Elements::on( 'show_map' ) && ! LAMTD_Notices::is_off( $s ) ? self::place( $s ) : null;
		$tiles = $at ? LAMTDP_Map::tiles_attr() : '';
		if ( ! $tiles ) {
			return '';
		}
		wp_enqueue_style( 'lamtdp-street' );
		wp_enqueue_script( 'lamtdp-street' );
		$near = 'city' === $at[2];
		$name = html_entity_decode( $s['title'], ENT_QUOTES, 'UTF-8' );
		/* translators: %s: venue or city */
		$label = sprintf( __( 'Street map around %s', 'laminate-tour-dates-pro' ), $near ? $s['city'] : $name );
		$zoom  = '<div class="lamtdp-street__zoom"><button type="button" data-z="1" aria-label="' . esc_attr__( 'Zoom in', 'laminate-tour-dates-pro' ) . '"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button><button type="button" data-z="-1" aria-label="' . esc_attr__( 'Zoom out', 'laminate-tour-dates-pro' ) . '"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></div>';
		return '<div class="lamtdp-street' . ( $big ? ' is-big' : '' ) . '" data-lamtdp-street data-lat="' . esc_attr( $at[0] ) . '" data-lng="' . esc_attr( $at[1] ) . '" data-zoom="' . ( $near ? 13 : 16 ) . '"' . ( $near ? ' data-near' : '' ) . $tiles . LAMTDP_Map::look_attrs( LAMTDP_Map::look() ) . '>'
			. '<canvas role="img" aria-label="' . esc_attr( $label ) . '"></canvas>' . $zoom . '<a class="lamtdp-street__by" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener"></a></div>';
	}
}
