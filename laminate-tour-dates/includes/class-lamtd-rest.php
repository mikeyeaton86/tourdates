<?php
/**
 * Small REST endpoints for fans: unlock secret shows and "I'm going".
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes under laminate/v1.
 */
class LAMTD_REST {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			'laminate/v1',
			'/unlock',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'unlock' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'code' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/going/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'going' ),
				'permission_callback' => array( __CLASS__, 'can_see_show' ),
				'args'                => array(
					'undo' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * "I'm going" is public, but only for shows the visitor can see: a published show with
	 * "I'm going" switched on, and for a secret show, a valid unlock cookie.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return bool|WP_Error
	 */
	public static function can_see_show( $req ) {
		$id   = (int) $req['id'];
		$post = get_post( $id );
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type || 'publish' !== $post->post_status || ! LAMTD_Settings::value( 'going' ) ) {
			return new WP_Error( 'lamtd_not_found', __( 'Show not found.', 'laminate-tour-dates' ), array( 'status' => 404 ) );
		}
		$show = LAMTD_Show::get( $id );
		if ( ! $show || ( $show['secret'] && ! $show['past'] && ! LAMTD_Show::unlocked() ) ) {
			return new WP_Error( 'lamtd_not_found', __( 'Show not found.', 'laminate-tour-dates' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * The signed value of a visitor's "I'm going" cookie for one show.
	 *
	 * @param int $id Show ID.
	 * @return string
	 */
	private static function going_token( $id ) {
		return wp_hash( 'lamtd-going|' . (int) $id );
	}

	/**
	 * Basic rate limit by hashed IP.
	 *
	 * @param string $bucket Name.
	 * @param int    $max    Max hits per 10 minutes.
	 * @return bool True if allowed.
	 */
	private static function allow( $bucket, $max ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'lamtd_rl_' . $bucket . '_' . md5( wp_salt() . $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Check a passcode and set the unlock cookie.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function unlock( $req ) {
		if ( ! self::allow( 'unlock', 10 ) ) {
			return new WP_Error( 'lamtd_slow_down', __( 'Too many tries. Please wait a few minutes.', 'laminate-tour-dates' ), array( 'status' => 429 ) );
		}
		$code = trim( (string) LAMTD_Settings::value( 'passcode' ) );
		$try  = trim( (string) $req->get_param( 'code' ) );
		if ( '' === $code || 0 !== strcasecmp( $code, $try ) ) {
			return new WP_Error( 'lamtd_wrong_code', __( 'That code didn\'t work. Check it and try again.', 'laminate-tour-dates' ), array( 'status' => 403 ) );
		}
		setcookie(
			'lamtd_unlock',
			LAMTD_Show::unlock_token(),
			array(
				'expires'  => time() + 90 * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Add or remove one "I'm going".
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function going( $req ) {
		$id = (int) $req['id'];
		if ( ! self::allow( 'going', 30 ) ) {
			return new WP_Error( 'lamtd_slow_down', __( 'Please wait a few minutes.', 'laminate-tour-dates' ), array( 'status' => 429 ) );
		}
		$cookie = 'lamtd_going_' . $id;
		$has    = isset( $_COOKIE[ $cookie ] ) && hash_equals( self::going_token( $id ), sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) );
		$n      = (int) get_post_meta( $id, '_lamtd_going', true );
		if ( $req->get_param( 'undo' ) ) {
			if ( $has ) {
				$n = max( 0, $n - 1 );
				update_post_meta( $id, '_lamtd_going', $n );
				setcookie( $cookie, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
			return rest_ensure_response(
				array(
					'going' => false,
					'count' => $n,
				)
			);
		}
		if ( ! $has ) {
			++$n;
			update_post_meta( $id, '_lamtd_going', $n );
			setcookie( $cookie, self::going_token( $id ), time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		return rest_ensure_response(
			array(
				'going' => true,
				'count' => $n,
			)
		);
	}
}
