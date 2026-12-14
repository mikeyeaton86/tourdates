<?php
/**
 * "Near me" and "My shows" filters for the tour list.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Near me and My shows.
 */
class LAMTDP_Near {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'lamtd_row_attr', array( __CLASS__, 'row_attr' ), 10, 2 );
		add_filter( 'lamtd_filter_bar', array( __CLASS__, 'bar' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-near', LAMTDP_URL . 'assets/css/near.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-near', LAMTDP_URL . 'assets/js/near.js', array( 'lamtd' ), LAMTDP_VERSION, true );
		$unit = LAMTDP_Map::settings()['map_unit'];
		wp_localize_script(
			'lamtdp-near',
			'LAMTDP_NEAR',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'unit' => 'mi' === $unit ? 'mi' : 'km',
				'i18n' => array(
					'near'    => __( 'Near me', 'laminate-tour-dates-pro' ),
					/* translators: %s: distance such as "100 km" */
					'within'  => __( 'Within %s', 'laminate-tour-dates-pro' ),
					/* translators: %s: distance such as "120 km" */
					'away'    => __( '%s away', 'laminate-tour-dates-pro' ),
					'finding' => __( 'Finding you…', 'laminate-tour-dates-pro' ),
					'ask'     => __( 'Your town or city', 'laminate-tour-dates-pro' ),
					'go'      => __( 'Find shows', 'laminate-tour-dates-pro' ),
					'useLoc'  => __( 'Use my location', 'laminate-tour-dates-pro' ),
					'nohit'   => __( 'We couldn\'t find that place. Try a bigger town nearby.', 'laminate-tour-dates-pro' ),
					'off'     => __( 'Turn off', 'laminate-tour-dates-pro' ),
					/* translators: %s: place */
					'from'    => __( 'From %s', 'laminate-tour-dates-pro' ),
					'here'    => __( 'your location', 'laminate-tour-dates-pro' ),
					'mineNo'  => __( 'Tap "I\'m going" on a show and it shows up here.', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * Which of the two filters are on.
	 *
	 * @return array
	 */
	private static function enabled() {
		$s = LAMTDP_Alerts::settings();
		return array(
			'near' => ! isset( $s['f_near'] ) || $s['f_near'],
			'mine' => ( ! isset( $s['f_mine'] ) || $s['f_mine'] ) && LAMTD_Settings::value( 'going' ),
		);
	}

	/**
	 * Coordinates on each row, for distance.
	 *
	 * @param array $attr Attributes.
	 * @param array $s    Show.
	 * @return array
	 */
	public static function row_attr( $attr, $s ) {
		$lat = get_post_meta( $s['id'], '_lamtdp_lat', true );
		$lng = get_post_meta( $s['id'], '_lamtdp_lng', true );
		if ( '' !== $lat && '' !== $lng ) {
			$attr['lat'] = $lat;
			$attr['lng'] = $lng;
		}
		return $attr;
	}

	/**
	 * The two buttons in the filter bar.
	 *
	 * @param string $html  Earlier buttons.
	 * @param array  $shows Shows.
	 * @return string
	 */
	public static function bar( $html, $shows ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$on = self::enabled();
		if ( ! $on['near'] && ! $on['mine'] ) {
			return $html;
		}
		wp_enqueue_style( 'lamtdp-near' );
		wp_enqueue_script( 'lamtdp-near' );
		$pin = '<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>';
		if ( $on['near'] ) {
			$km    = (int) LAMTDP_Alerts::settings()['alerts_km'];
			$html .= '<div class="lamtd-dd lamtdp-near" data-lamtdp-near data-km="' . esc_attr( $km ) . '"><button type="button" class="lamtd-ddbtn lamtdp-near__btn" aria-expanded="false" aria-pressed="false">' . $pin . ' <b data-label>' . esc_html__( 'Near me', 'laminate-tour-dates-pro' ) . '</b></button>';
			$html .= '<div class="lamtd-ddmenu lamtdp-near__menu" hidden><div data-where></div><p class="lamtd-ddhead">' . esc_html__( 'Distance', 'laminate-tour-dates-pro' ) . '</p><div class="lamtdp-near__r" data-radii></div></div></div>';
		}
		if ( $on['mine'] ) {
			$html .= '<button type="button" class="lamtd-ddbtn lamtdp-mine" data-lamtdp-mine aria-pressed="false"><svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> ' . esc_html__( 'My shows', 'laminate-tour-dates-pro' ) . ' <b data-n hidden></b></button>';
		}
		return $html;
	}

	/**
	 * REST: find a typed place.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/place',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'place' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Look up a town or city.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function place( $req ) {
		$q = trim( sanitize_text_field( (string) $req->get_param( 'q' ) ) );
		if ( strlen( $q ) < 2 || strlen( $q ) > 80 ) {
			return new WP_Error( 'lamtdp_place', __( 'Type your town or city.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rl = 'lamtdp_rl_place_' . substr( wp_hash( $ip ), 0, 16 );
		$n  = (int) get_transient( $rl );
		if ( $n >= 20 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before trying again.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
		$hit = LAMTDP_Map::geocode( $q );
		if ( ! $hit ) {
			return new WP_Error( 'lamtdp_nohit', __( 'We couldn\'t find that place. Try a bigger town nearby.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'lat'  => (float) $hit[0],
				'lng'  => (float) $hit[1],
				'name' => $q,
			)
		);
	}
}
