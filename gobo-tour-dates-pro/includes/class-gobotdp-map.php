<?php
/**
 * The tour map: a tilted 3D globe of land dots above the tour list, with a pin standing up
 * for every show, the tour's route arcing between them, and "Play the tour". It follows the list: pick a tour or a filter
 * and the map shows just those dates.
 *
 * The globe's land dots ship with the plugin (Natural Earth, public domain), so no map service is
 * contacted when fans view it. Show locations are looked up once, when a show is saved,
 * using OpenStreetMap's Nominatim service.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tour map.
 */
class GOBOTDP_Map {

	const OPTION = 'gobotdp_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . GOBOTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20, 2 );
		add_filter( 'shortcode_atts_gobo_tour_dates', array( __CLASS__, 'shortcode_atts' ), 10, 3 );
		add_filter( 'gobotd_tour_list_output', array( __CLASS__, 'output' ), 20, 2 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'block_args' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_gobotdp_locate', array( __CLASS__, 'locate_all' ) );
	}

	/**
	 * Pro settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'map' => 1,
			)
		);
	}

	/**
	 * Shortcode: map="no" hides the map on one list.
	 *
	 * @param array $out   Parsed.
	 * @param array $pairs Defaults.
	 * @param array $atts  Raw.
	 * @return array
	 */
	public static function shortcode_atts( $out, $pairs, $atts ) {
		$out['map'] = isset( $atts['map'] ) ? sanitize_key( $atts['map'] ) : '';
		return $out;
	}

	/**
	 * Block setting: show the map.
	 *
	 * @param array  $args Args.
	 * @param string $name Block.
	 * @return array
	 */
	public static function block_args( $args, $name ) {
		if ( 'gobo/tour-dates' === $name ) {
			$args['attributes']            = isset( $args['attributes'] ) ? $args['attributes'] : array();
			$args['attributes']['showMap'] = array(
				'type'    => 'boolean',
				'default' => true,
			);
		}
		return $args;
	}

	/**
	 * Map location box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'gobotdp-map', __( 'Map location', 'gobo-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), GOBOTD_Post_Types::SHOW, 'side' );
	}

	/**
	 * Map location fields.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'gobotdp_map', 'gobotdp_map_nonce' );
		$lat = get_post_meta( $post->ID, '_gobotdp_lat', true );
		$lng = get_post_meta( $post->ID, '_gobotdp_lng', true );
		?>
		<p><label><?php esc_html_e( 'Latitude', 'gobo-tour-dates-pro' ); ?><br><input type="text" class="widefat" name="gobotdp_lat" value="<?php echo esc_attr( $lat ); ?>" inputmode="decimal"></label></p>
		<p><label><?php esc_html_e( 'Longitude', 'gobo-tour-dates-pro' ); ?><br><input type="text" class="widefat" name="gobotdp_lng" value="<?php echo esc_attr( $lng ); ?>" inputmode="decimal"></label></p>
		<p class="description"><?php esc_html_e( 'Leave both empty and Gobo finds the venue from its name, city and country when you save.', 'gobo-tour-dates-pro' ); ?></p>
		<?php
	}

	/**
	 * Save the location, looking it up when empty.
	 *
	 * @param int     $post_id Show.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( isset( $_POST['gobotdp_map_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['gobotdp_map_nonce'] ) ), 'gobotdp_map' ) && current_user_can( 'edit_post', $post_id ) ) {
			$lat = isset( $_POST['gobotdp_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['gobotdp_lat'] ) ) : '';
			$lng = isset( $_POST['gobotdp_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['gobotdp_lng'] ) ) : '';
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				update_post_meta( $post_id, '_gobotdp_lat', (string) round( (float) $lat, 5 ) );
				update_post_meta( $post_id, '_gobotdp_lng', (string) round( (float) $lng, 5 ) );
				return;
			}
			delete_post_meta( $post_id, '_gobotdp_lat' );
			delete_post_meta( $post_id, '_gobotdp_lng' );
		}
		if ( 'publish' === $post->post_status && '' === get_post_meta( $post_id, '_gobotdp_lat', true ) ) {
			self::locate( $post_id );
		}
	}

	/**
	 * Find a show's coordinates from its venue, city and country.
	 *
	 * @param int $post_id Show.
	 * @return bool Found.
	 */
	public static function locate( $post_id ) {
		$s = GOBOTD_Show::get( $post_id );
		if ( ! $s['city'] ) {
			return false;
		}
		$tries = array(
			implode( ', ', array_filter( array( $s['title'], $s['city'], $s['country'] ) ) ),
			implode( ', ', array_filter( array( $s['city'], $s['country'] ) ) ),
		);
		foreach ( $tries as $q ) {
			$hit = self::geocode( $q );
			if ( $hit ) {
				update_post_meta( $post_id, '_gobotdp_lat', (string) $hit[0] );
				update_post_meta( $post_id, '_gobotdp_lng', (string) $hit[1] );
				return true;
			}
		}
		return false;
	}

	/**
	 * Look up a place with OpenStreetMap Nominatim (cached).
	 *
	 * @param string $q Place.
	 * @return array|null [ lat, lng ].
	 */
	public static function geocode( $q ) {
		$key  = 'gobotdp_geo_' . md5( strtolower( $q ) );
		$have = get_transient( $key );
		if ( is_array( $have ) ) {
			return $have ? $have : null;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'format' => 'json',
					'limit'  => 1,
					'q'      => rawurlencode( $q ),
				),
				'https://nominatim.openstreetmap.org/search'
			),
			array(
				'timeout'    => 10,
				'user-agent' => 'GoboTourDatesPro/' . GOBOTDP_VERSION . ' (WordPress plugin)',
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$rows = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		if ( is_array( $rows ) && ! empty( $rows[0]['lat'] ) ) {
			$out = array( round( (float) $rows[0]['lat'], 5 ), round( (float) $rows[0]['lon'], 5 ) );
		}
		set_transient( $key, $out, $out ? MONTH_IN_SECONDS : DAY_IN_SECONDS );
		return $out ? $out : null;
	}

	/**
	 * Shows not on the map yet.
	 *
	 * @return int[]
	 */
	private static function missing() {
		return get_posts(
			array(
				'post_type'      => GOBOTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin only, small list.
				'meta_query'     => array(
					array(
						'key'     => '_gobotdp_lat',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Notice on the shows list when some shows have no map location.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || GOBOTD_Post_Types::SHOW !== $screen->post_type || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['gobotdp_located'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$n = absint( $_GET['gobotdp_located'] );
			/* translators: %d: number of shows */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d show added to the map.', '%d shows added to the map.', $n, 'gobo-tour-dates-pro' ), $n ) ) . '</p></div>';
		}
		$miss = self::missing();
		if ( ! $miss ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=gobotdp_locate' ), 'gobotdp_locate' );
		/* translators: %d: number of shows */
		echo '<div class="notice notice-info"><p>' . esc_html( sprintf( _n( '%d show isn\'t on the tour map yet.', '%d shows aren\'t on the tour map yet.', count( $miss ), 'gobo-tour-dates-pro' ), count( $miss ) ) ) . ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Find them on the map', 'gobo-tour-dates-pro' ) . '</a></p></div>';
	}

	/**
	 * Look up every show without a location (one per second, as Nominatim asks).
	 */
	public static function locate_all() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates-pro' ) );
		}
		check_admin_referer( 'gobotdp_locate' );
		$found = 0;
		$start = time();
		foreach ( array_slice( self::missing(), 0, 40 ) as $i => $id ) {
			if ( time() - $start > 50 ) {
				break;
			}
			if ( $i ) {
				sleep( 1 );
			}
			$found += self::locate( $id ) ? 1 : 0;
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&gobotdp_located=' . $found ) );
		exit;
	}

	/**
	 * Scripts and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'gobotdp-map', GOBOTDP_URL . 'assets/css/map.css', array(), GOBOTDP_VERSION );
		wp_register_script( 'gobotdp-map', GOBOTDP_URL . 'assets/js/map.js', array(), GOBOTDP_VERSION, true );
	}

	/**
	 * Put the map above the list.
	 *
	 * @param string $html List HTML.
	 * @param array  $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function output( $html, $atts ) {
		$on = (bool) self::settings()['map'];
		if ( isset( $atts['map'] ) && '' !== $atts['map'] ) {
			$on = 'no' !== $atts['map'];
		}
		if ( isset( $atts['showMap'] ) ) {
			$on = (bool) $atts['showMap'];
		}
		if ( ! $on || ( isset( $atts['when'] ) && 'past' === $atts['when'] ) ) {
			return $html;
		}
		$pos = strpos( $html, '<div class="gobotd gobotd-list' );
		if ( false === $pos ) {
			return $html;
		}
		// The list's own style classes, so the map uses the same colours (and A/B styles).
		preg_match( '/<div class="gobotd gobotd-list ([^"]*)"/', $html, $m );
		$shows = GOBOTD_Show::query(
			array(
				'when'  => 'upcoming',
				'tour'  => isset( $atts['tour'] ) ? sanitize_title( $atts['tour'] ) : '',
				'limit' => 0,
			)
		);
		$pins  = array();
		foreach ( $shows as $s ) {
			$lat = get_post_meta( $s['id'], '_gobotdp_lat', true );
			$lng = get_post_meta( $s['id'], '_gobotdp_lng', true );
			if ( '' === $lat || '' === $lng ) {
				continue;
			}
			$fest   = 'festival' === $s['type'];
			$pins[] = array(
				'id'      => (int) $s['id'],
				'lat'     => (float) $lat,
				'lng'     => (float) $lng,
				'city'    => $s['city'],
				'country' => $s['country'],
				'venue'   => $s['title'],
				'date'    => date_i18n( 'j M', GOBOTD_Show::ts( $fest && $s['play_date'] ? $s['play_date'] : $s['date'] ) ),
				'iso'     => $s['date'],
				'status'  => $s['status'],
				'fest'    => $fest,
				'tour'    => $fest ? '__fest' : ( $s['tour'] ? $s['tour']['slug'] : '' ),
				'url'     => $s['url'],
			);
		}
		if ( ! $pins ) {
			return $html;
		}
		wp_enqueue_style( 'gobotdp-map' );
		wp_enqueue_script( 'gobotdp-map' );
		$labels = array(
			'play'      => __( 'Play the tour', 'gobo-tour-dates-pro' ),
			'stop'      => __( 'Stop', 'gobo-tour-dates-pro' ),
			'zoomIn'    => __( 'Zoom in', 'gobo-tour-dates-pro' ),
			'zoomOut'   => __( 'Zoom out', 'gobo-tour-dates-pro' ),
			'fit'       => __( 'Show all dates', 'gobo-tour-dates-pro' ),
			'hint'      => __( 'Click the globe, then scroll or pinch to zoom', 'gobo-tour-dates-pro' ),
			'see'       => __( 'See show', 'gobo-tour-dates-pro' ),
			'map'       => __( 'Tour map', 'gobo-tour-dates-pro' ),
			'show'      => __( 'Show', 'gobo-tour-dates-pro' ),
			'shows'     => __( 'Shows', 'gobo-tour-dates-pro' ),
			'country'   => __( 'Country', 'gobo-tour-dates-pro' ),
			'countries' => __( 'Countries', 'gobo-tour-dates-pro' ),
			'next'      => __( 'Next show', 'gobo-tour-dates-pro' ),
		);
		$map    = '<div class="gobotd gobotdp-map ' . esc_attr( isset( $m[1] ) ? $m[1] : '' ) . '" data-gobotdp-map data-world="' . esc_url( GOBOTDP_URL . 'assets/data/world-dots.json?v=' . GOBOTDP_VERSION ) . '" data-pins="' . esc_attr( wp_json_encode( $pins ) ) . '" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '" role="region" aria-label="' . esc_attr( $labels['map'] ) . '"><div class="gobotdp-map__stage" data-stage></div></div>';
		return substr( $html, 0, $pos ) . $map . substr( $html, $pos );
	}
}
