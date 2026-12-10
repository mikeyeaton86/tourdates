<?php
/**
 * Fan profile: one place for a fan's shows, squads, super-fan level, perks,
 * photos and memories. Fans sign in with a link sent to their email (no
 * password) and stay signed in on that device. Everything is kept in this
 * site's own database.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fan profiles.
 */
class GOBOTDP_Profile {

	const DB_VER = 1;
	const OPTION = 'gobotdp_profile';
	const FLAG   = 'gobotdp_in';
	const TTL    = 1800;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'login_link' ), 4 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'gobo_fan_profile', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_sync' ), 30 );
		add_action( 'gobotdp_alerts_page_after', array( __CLASS__, 'admin_section' ), 6 );
		add_action( 'admin_post_gobotdp_profile', array( __CLASS__, 'save_settings' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'eraser' ) );
	}

	/* ---------------------------------------------------------------- Data */

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'gobotdp_profiles';
	}

	/**
	 * Create the table.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'gobotdp_profile_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				fan_id bigint(20) unsigned NOT NULL,
				name varchar(40) NOT NULL DEFAULT '',
				ig varchar(40) NOT NULL DEFAULT '',
				hue smallint(5) unsigned NOT NULL DEFAULT 0,
				going longtext NULL,
				squads longtext NULL,
				updated datetime NOT NULL,
				PRIMARY KEY  (fan_id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'gobotdp_profile_db', self::DB_VER );
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'on'   => 1,
				'page' => 0,
			)
		);
	}

	/**
	 * The profile page, where sign-in links land.
	 *
	 * @return string
	 */
	public static function page_url() {
		$p = (int) self::settings()['page'];
		return $p && 'publish' === get_post_status( $p ) ? get_permalink( $p ) : home_url( '/' );
	}

	/**
	 * A fan's profile row (made on first use).
	 *
	 * @param int $fan Fan ID.
	 * @return object
	 */
	public static function row( $fan ) {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE fan_id = %d", $fan ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			$row = (object) array(
				'fan_id'  => (int) $fan,
				'name'    => '',
				'ig'      => '',
				'hue'     => wp_rand( 0, 359 ),
				'going'   => '[]',
				'squads'  => '{}',
				'updated' => current_time( 'mysql', true ),
			);
			$wpdb->insert( $t, (array) $row, array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $row;
	}

	/**
	 * Save fields on a profile.
	 *
	 * @param int   $fan Fan.
	 * @param array $set Fields.
	 */
	private static function save( $fan, $set ) {
		global $wpdb;
		self::row( $fan );
		$set['updated'] = current_time( 'mysql', true );
		$fmt            = array();
		foreach ( $set as $k => $v ) {
			$fmt[] = 'hue' === $k ? '%d' : '%s';
		}
		$wpdb->update( self::table(), $set, array( 'fan_id' => (int) $fan ), $fmt, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Clean text from a fan.
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Length.
	 * @return string
	 */
	private static function clean( $v, $max ) {
		$v = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/**
	 * Show IDs from JSON, kept to real shows.
	 *
	 * @param mixed $ids IDs.
	 * @return int[]
	 */
	private static function shows( $ids ) {
		$out = array();
		foreach ( (array) $ids as $id ) {
			$id = absint( $id );
			if ( $id && GOBOTD_Post_Types::SHOW === get_post_type( $id ) ) {
				$out[ $id ] = $id;
			}
		}
		return array_values( array_slice( $out, 0, 300 ) );
	}

	/* ---------------------------------------------------------------- Sign in */

	/**
	 * Mark this device as signed in, and tell scripts (a flag cookie without the key).
	 *
	 * @param int $fan Fan.
	 */
	private static function sign_in( $fan ) {
		GOBOTDP_Club::remember( (int) $fan );
		if ( ! headers_sent() ) {
			setcookie( self::FLAG, '1', time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}
	}

	/**
	 * Sign this device out.
	 */
	private static function sign_out() {
		if ( ! headers_sent() ) {
			$path = COOKIEPATH ? COOKIEPATH : '/';
			setcookie( GOBOTDP_Club::COOKIE, '', time() - HOUR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
			setcookie( self::FLAG, '', time() - HOUR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), false );
		}
		unset( $_COOKIE[ GOBOTDP_Club::COOKIE ] );
	}

	/**
	 * Email a one-time sign-in link. New emails get a profile; they join tour
	 * alerts only if they ticked the box (and confirm by using the link).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send_link( $req ) {
		global $wpdb;
		if ( ! self::settings()['on'] ) {
			return new WP_Error( 'gobotdp_off', __( 'Fan profiles are switched off.', 'gobo-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return rest_ensure_response( array( 'state' => 'sent' ) );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'gobotdp_email', __( 'Please check your email address.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		foreach ( array( 'ip' => array( $ip, 6 ), 'em' => array( strtolower( $email ), 3 ) ) as $k => $lim ) {
			$rl = 'gobotdp_rl_pl_' . $k . substr( wp_hash( $lim[0] ), 0, 14 );
			$n  = (int) get_transient( $rl );
			if ( $n >= $lim[1] ) {
				return new WP_Error( 'gobotdp_slow_down', __( 'Please wait a little before trying again.', 'gobo-tour-dates-pro' ), array( 'status' => 429 ) );
			}
			set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
		}
		$t   = GOBOTDP_Alerts::tables();
		$fan = GOBOTDP_Alerts::fan( $email );
		if ( ! $fan ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t['fans'],
				array(
					'email'   => $email,
					'status'  => 'profile',
					'token'   => wp_generate_password( 32, false ),
					'source'  => substr( esc_url_raw( (string) $req->get_header( 'referer' ) ), 0, 255 ),
					'created' => current_time( 'mysql', true ),
				)
			);
			$fan = GOBOTDP_Alerts::fan( $email );
		}
		if ( ! $fan ) {
			return new WP_Error( 'gobotdp_failed', __( 'That didn\'t go through. Please try again.', 'gobo-tour-dates-pro' ), array( 'status' => 500 ) );
		}
		$key = wp_generate_password( 40, false );
		set_transient(
			'gobotdp_pl_' . hash( 'sha256', $key ),
			array(
				'fan'    => (int) $fan->id,
				'alerts' => $req->get_param( 'alerts' ) ? 1 : 0,
				'back'   => wp_validate_redirect( esc_url_raw( (string) $req->get_param( 'back' ) ), '' ),
			),
			self::TTL
		);
		$link = add_query_arg( 'gobotdp_login', $key, home_url( '/' ) );
		$html = GOBOTDP_Alerts::render(
			$fan,
			__( 'Your fan profile', 'gobo-tour-dates-pro' ),
			__( 'Tap the button to sign in on this device. The link works once, for 30 minutes.', 'gobo-tour-dates-pro' ) . "\n\n" . __( 'If you didn\'t ask for this, you can ignore this email.', 'gobo-tour-dates-pro' ),
			null,
			array( __( 'Sign in', 'gobo-tour-dates-pro' ), $link )
		);
		GOBOTDP_Alerts::mail( $fan, __( 'Your sign-in link', 'gobo-tour-dates-pro' ), $html );
		return rest_ensure_response( array( 'state' => 'sent' ) );
	}

	/**
	 * A sign-in link from the inbox.
	 */
	public static function login_link() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the one-time key is the proof.
		if ( empty( $_GET['gobotdp_login'] ) ) {
			return;
		}
		$key = sanitize_text_field( wp_unslash( $_GET['gobotdp_login'] ) );
		// phpcs:enable
		$tk   = 'gobotdp_pl_' . hash( 'sha256', $key );
		$data = strlen( $key ) >= 30 ? get_transient( $tk ) : false;
		$to   = self::page_url();
		if ( ! is_array( $data ) ) {
			wp_safe_redirect( add_query_arg( 'gobotdp_profile', 'expired', $to ) . '#gobotdp-profile' );
			exit;
		}
		delete_transient( $tk );
		global $wpdb;
		$t   = GOBOTDP_Alerts::tables();
		$fan = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['fans']} WHERE id = %d", $data['fan'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $fan ) {
			if ( $data['alerts'] && 'confirmed' !== $fan->status ) {
				// Using the link proves the address, so this is the double opt-in.
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t['fans'],
					array(
						'status'    => 'confirmed',
						'confirmed' => current_time( 'mysql', true ),
					),
					array( 'id' => $fan->id )
				);
				$fan->status = 'confirmed';
				/** This action is documented in includes/class-gobotdp-alerts.php */
				do_action( 'gobotdp_fan_confirmed', $fan );
			} elseif ( 'pending' === $fan->status ) {
				$wpdb->update( $t['fans'], array( 'status' => 'profile' ), array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			self::sign_in( (int) $fan->id );
			self::row( (int) $fan->id );
		}
		$to = $data['back'] ? $data['back'] : $to;
		wp_safe_redirect( add_query_arg( 'gobotdp_profile', $fan ? 'in' : 'expired', remove_query_arg( 'gobotdp_profile', $to ) ) . '#gobotdp-profile' );
		exit;
	}

	/* ---------------------------------------------------------------- REST */

	/**
	 * REST routes.
	 */
	public static function routes() {
		$open = '__return_true';
		register_rest_route(
			'gobo-pro/v1',
			'/me',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'me' ),
					'permission_callback' => $open,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => $open,
				),
			)
		);
		foreach ( array(
			'link'   => 'send_link',
			'sync'   => 'sync',
			'going'  => 'going',
			'out'    => 'out',
			'delete' => 'delete',
		) as $path => $cb ) {
			register_rest_route(
				'gobo-pro/v1',
				'/me/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $cb ),
					'permission_callback' => $open,
				)
			);
		}
	}

	/**
	 * A private answer.
	 *
	 * @param array $data Data.
	 * @return WP_REST_Response
	 */
	private static function answer( $data ) {
		$res = rest_ensure_response( $data );
		$res->header( 'Cache-Control', 'private, no-store' );
		return $res;
	}

	/**
	 * The signed-in fan, or an error.
	 *
	 * @return object|WP_Error
	 */
	private static function fan() {
		$fan = self::settings()['on'] ? GOBOTDP_Club::current() : null;
		return $fan ? $fan : new WP_Error( 'gobotdp_out', __( 'Please sign in again.', 'gobo-tour-dates-pro' ), array( 'status' => 401 ) );
	}

	/**
	 * Everything on the profile.
	 *
	 * @return WP_REST_Response
	 */
	public static function me() {
		$fan = self::fan();
		if ( is_wp_error( $fan ) ) {
			return self::answer( array( 'in' => false ) );
		}
		return self::answer( self::data( $fan ) );
	}

	/**
	 * Build the profile.
	 *
	 * @param object $fan Fan.
	 * @return array
	 */
	public static function data( $fan ) {
		$row    = self::row( (int) $fan->id );
		$going  = self::shows( json_decode( (string) $row->going, true ) );
		$shows  = array();
		foreach ( $going as $id ) {
			$s = GOBOTD_Show::get( $id );
			if ( ! $s ) {
				continue;
			}
			$shows[] = array(
				'id'    => (int) $s['id'],
				'title' => $s['title'],
				'city'  => trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ),
				'date'  => $s['date'],
				'day'   => wp_date( 'j', strtotime( $s['date'] . ' 12:00' ) ),
				'mon'   => wp_date( 'M', strtotime( $s['date'] . ' 12:00' ) ),
				'when'  => wp_date( 'D j M Y', strtotime( $s['date'] . ' 12:00' ) ),
				'url'   => $s['url'],
				'past'  => (bool) $s['past'],
			);
		}
		usort(
			$shows,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		$club = GOBOTDP_Club::settings()['on'] ? GOBOTDP_Club::pass_data( $fan ) : null;
		$name = $row->name;
		if ( '' === $name ) {
			$name = (string) strtok( (string) $fan->email, '@' );
			$name = ucfirst( preg_replace( '/[._\-+0-9]+/', ' ', $name ) );
			$name = trim( (string) strtok( $name, ' ' ) );
		}
		return array(
			'in'     => true,
			'name'   => $name,
			'named'  => '' !== $row->name,
			'ig'     => $row->ig,
			'hue'    => (int) $row->hue,
			'email'  => self::mask( $fan->email ),
			'city'   => (string) $fan->city,
			'alerts' => 'confirmed' === $fan->status,
			'since'  => wp_date( 'M Y', strtotime( $fan->created . ' UTC' ) ),
			'shows'  => $shows,
			'squads' => self::squads( $row ),
			'club'   => $club,
			'posts'  => self::posts( (int) $fan->id ),
			'gives'  => self::gives( $fan ),
		);
	}

	/**
	 * Show part of an email.
	 *
	 * @param string $e Email.
	 * @return string
	 */
	private static function mask( $e ) {
		$p = explode( '@', (string) $e, 2 );
		if ( 2 !== count( $p ) ) {
			return '';
		}
		return substr( $p[0], 0, 2 ) . str_repeat( '•', max( 1, min( 6, strlen( $p[0] ) - 2 ) ) ) . '@' . $p[1];
	}

	/**
	 * The fan's squads, checked against each squad.
	 *
	 * @param object $row Profile.
	 * @return array
	 */
	private static function squads( $row ) {
		$keep = json_decode( (string) $row->squads, true );
		$out  = array();
		foreach ( is_array( $keep ) ? $keep : array() as $code => $token ) {
			$sq = GOBOTDP_Squads::summary( $code, $token );
			if ( $sq ) {
				$sq['token'] = $token;
				$out[]       = $sq;
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['ts'] <=> $b['ts'];
			}
		);
		return $out;
	}

	/**
	 * Photos and memories the fan shared (tagged when they posted while signed in).
	 *
	 * @param int $fan Fan.
	 * @return array
	 */
	private static function posts( $fan ) {
		$list = get_comments(
			array(
				'type'       => GOBOTDP_Fans::TYPE,
				'status'     => 'all',
				'number'     => 30,
				'meta_key'   => '_gobotdp_fan', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $fan, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out  = array();
		foreach ( $list as $c ) {
			if ( 'trash' === $c->comment_approved || 'spam' === $c->comment_approved ) {
				continue;
			}
			$s      = GOBOTD_Show::get( (int) $c->comment_post_ID );
			$photos = array();
			foreach ( get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'posts_per_page' => 6,
					'fields'         => 'ids',
					'meta_key'       => '_gobotdp_fan', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => (int) $c->comment_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			) as $aid ) {
				$src = wp_get_attachment_image_url( $aid, 'medium' );
				if ( $src ) {
					$photos[] = $src;
				}
			}
			$out[] = array(
				'show'   => $s ? $s['title'] : '',
				'city'   => $s ? $s['city'] : '',
				'url'    => $s ? $s['url'] : '',
				'text'   => wp_trim_words( (string) $c->comment_content, 40 ),
				'photos' => $photos,
				'live'   => '1' === (string) $c->comment_approved,
			);
		}
		return $out;
	}

	/**
	 * Giveaways the fan entered.
	 *
	 * @param object $fan Fan.
	 * @return array
	 */
	private static function gives( $fan ) {
		return method_exists( 'GOBOTDP_Giveaways', 'entered' ) ? GOBOTDP_Giveaways::entered( $fan ) : array();
	}

	/**
	 * Edit name, Instagram, colour, city and tour alerts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( $req ) {
		global $wpdb;
		$fan = self::fan();
		if ( is_wp_error( $fan ) ) {
			return $fan;
		}
		$set = array();
		if ( null !== $req->get_param( 'name' ) ) {
			$set['name'] = self::clean( $req->get_param( 'name' ), 40 );
		}
		if ( null !== $req->get_param( 'ig' ) ) {
			$set['ig'] = GOBOTD_Admin::ig( (string) $req->get_param( 'ig' ) );
		}
		if ( null !== $req->get_param( 'hue' ) ) {
			$set['hue'] = absint( $req->get_param( 'hue' ) ) % 360;
		}
		if ( $set ) {
			self::save( (int) $fan->id, $set );
		}
		$t   = GOBOTDP_Alerts::tables();
		$upd = array();
		if ( null !== $req->get_param( 'city' ) ) {
			$city = self::clean( $req->get_param( 'city' ), 120 );
			if ( $city !== $fan->city ) {
				$upd['city'] = $city;
				$hit         = $city ? GOBOTDP_Map::geocode( $city ) : null;
				$upd['lat']  = $hit ? $hit[0] : null;
				$upd['lng']  = $hit ? $hit[1] : null;
			}
		}
		if ( null !== $req->get_param( 'alerts' ) ) {
			$on = rest_sanitize_boolean( $req->get_param( 'alerts' ) );
			if ( $on && 'confirmed' !== $fan->status ) {
				// Signed in through their inbox, so the address is already proven.
				$upd['status']    = 'confirmed';
				$upd['confirmed'] = current_time( 'mysql', true );
			} elseif ( ! $on && 'confirmed' === $fan->status ) {
				$upd['status'] = 'profile';
				$wpdb->delete( $t['watch'], array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		if ( $upd ) {
			$wpdb->update( $t['fans'], $upd, array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$was = $fan->status;
			foreach ( $upd as $k => $v ) {
				$fan->$k = $v;
			}
			if ( 'confirmed' === $fan->status && 'confirmed' !== $was ) {
				/** This action is documented in includes/class-gobotdp-alerts.php */
				do_action( 'gobotdp_fan_confirmed', $fan );
			}
		}
		return self::answer( self::data( $fan ) );
	}

	/**
	 * Bring this device's shows and squads into the profile, and send back the
	 * profile's, so every device matches.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function sync( $req ) {
		$fan = self::fan();
		if ( is_wp_error( $fan ) ) {
			return $fan;
		}
		$row   = self::row( (int) $fan->id );
		$going = self::shows( array_merge( (array) json_decode( (string) $row->going, true ), (array) $req->get_param( 'going' ) ) );
		$keep  = json_decode( (string) $row->squads, true );
		$keep  = is_array( $keep ) ? $keep : array();
		foreach ( (array) $req->get_param( 'squads' ) as $code => $token ) {
			$code  = preg_replace( '/[^A-Za-z0-9]/', '', (string) $code );
			$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
			if ( $code && $token && count( $keep ) < 60 && GOBOTDP_Squads::summary( $code, $token ) ) {
				$keep[ $code ] = $token;
			}
		}
		self::save(
			(int) $fan->id,
			array(
				'going'  => wp_json_encode( $going ),
				'squads' => wp_json_encode( (object) $keep ),
			)
		);
		$row = self::row( (int) $fan->id );
		return self::answer(
			array(
				'going'  => $going,
				'squads' => self::squads( $row ),
				'name'   => $row->name,
			)
		);
	}

	/**
	 * "I'm going" pressed or undone on this device.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function going( $req ) {
		$fan = self::fan();
		if ( is_wp_error( $fan ) ) {
			return $fan;
		}
		$row   = self::row( (int) $fan->id );
		$going = self::shows( json_decode( (string) $row->going, true ) );
		$id    = absint( $req->get_param( 'id' ) );
		$going = array_values( array_diff( $going, array( $id ) ) );
		if ( rest_sanitize_boolean( $req->get_param( 'on' ) ) ) {
			$going[] = $id;
		}
		self::save( (int) $fan->id, array( 'going' => wp_json_encode( self::shows( $going ) ) ) );
		return self::answer( array( 'ok' => true ) );
	}

	/**
	 * Sign out on this device.
	 *
	 * @return WP_REST_Response
	 */
	public static function out() {
		self::sign_out();
		return self::answer( array( 'in' => false ) );
	}

	/**
	 * Delete the profile and everything linked to the email.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( $req ) {
		$fan = self::fan();
		if ( is_wp_error( $fan ) ) {
			return $fan;
		}
		if ( 'delete' !== (string) $req->get_param( 'confirm' ) ) {
			return new WP_Error( 'gobotdp_confirm', __( 'Please confirm.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		self::erase( $fan->email );
		GOBOTDP_Alerts::erase( $fan->email );
		self::sign_out();
		return self::answer( array( 'in' => false ) );
	}

	/* ---------------------------------------------------------------- Privacy */

	/**
	 * Register the exporter.
	 *
	 * @param array $e Exporters.
	 * @return array
	 */
	public static function exporter( $e ) {
		$e['gobotdp-profile'] = array(
			'exporter_friendly_name' => __( 'Gobo fan profile', 'gobo-tour-dates-pro' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $e;
	}

	/**
	 * Export one profile.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$fan  = GOBOTDP_Alerts::fan( $email );
		$data = array();
		if ( $fan ) {
			$row  = self::row( (int) $fan->id );
			$data = array(
				array(
					'group_id'    => 'gobotdp-profile',
					'group_label' => __( 'Fan profile', 'gobo-tour-dates-pro' ),
					'item_id'     => 'gobotdp-profile-' . $fan->id,
					'data'        => array(
						array(
							'name'  => __( 'Name', 'gobo-tour-dates-pro' ),
							'value' => $row->name,
						),
						array(
							'name'  => __( 'Instagram', 'gobo-tour-dates-pro' ),
							'value' => $row->ig,
						),
						array(
							'name'  => __( 'Shows going to', 'gobo-tour-dates-pro' ),
							'value' => implode( ', ', array_map( 'get_the_title', self::shows( json_decode( (string) $row->going, true ) ) ) ),
						),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $e Erasers.
	 * @return array
	 */
	public static function eraser( $e ) {
		$e['gobotdp-profile'] = array(
			'eraser_friendly_name' => __( 'Gobo fan profile', 'gobo-tour-dates-pro' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $e;
	}

	/**
	 * Erase one profile (the email list entry is erased by the alerts eraser).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		global $wpdb;
		$fan = GOBOTDP_Alerts::fan( $email );
		if ( $fan ) {
			$wpdb->delete( self::table(), array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->prefix . 'gobotdp_points', array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'items_removed'  => (bool) $fan,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/* ---------------------------------------------------------------- Front end */

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'gobotdp-profile', GOBOTDP_URL . 'assets/css/profile.css', array( 'gobotd' ), GOBOTDP_VERSION );
		wp_register_script( 'gobotdp-profile', GOBOTDP_URL . 'assets/js/profile.js', array(), GOBOTDP_VERSION, true );
		wp_localize_script(
			'gobotdp-profile',
			'GOBOTDP_ME',
			array(
				'rest' => esc_url_raw( rest_url( 'gobo-pro/v1/' ) ),
				'page' => esc_url_raw( self::page_url() ),
				'i18n' => array(
					'hi'       => __( 'Hi, %s', 'gobo-tour-dates-pro' ),
					'since'    => __( 'Fan since %s', 'gobo-tour-dates-pro' ),
					'edit'     => __( 'Edit profile', 'gobo-tour-dates-pro' ),
					'save'     => __( 'Save', 'gobo-tour-dates-pro' ),
					'cancel'   => __( 'Cancel', 'gobo-tour-dates-pro' ),
					'name'     => __( 'Your name', 'gobo-tour-dates-pro' ),
					'ig'       => __( 'Your Instagram', 'gobo-tour-dates-pro' ),
					'city'     => __( 'Your city', 'gobo-tour-dates-pro' ),
					'colour'   => __( 'Your colour', 'gobo-tour-dates-pro' ),
					'alerts'   => __( 'Email me tour alerts (new dates near me, tickets on sale)', 'gobo-tour-dates-pro' ),
					'shows'    => __( 'Your shows', 'gobo-tour-dates-pro' ),
					'next'     => __( 'Coming up', 'gobo-tour-dates-pro' ),
					'been'     => __( 'You were there', 'gobo-tour-dates-pro' ),
					'noShows'  => __( 'Tap "I\'m going" on any date and it shows up here, on every device.', 'gobo-tour-dates-pro' ),
					'browse'   => __( 'See all dates', 'gobo-tour-dates-pro' ),
					'squads'   => __( 'Your squads', 'gobo-tour-dates-pro' ),
					'noSquads' => __( 'Start a squad for a show and invite your friends.', 'gobo-tour-dates-pro' ),
					'open'     => __( 'Open', 'gobo-tour-dates-pro' ),
					'in'       => __( '%d in', 'gobo-tour-dates-pro' ),
					'unread'   => __( 'new', 'gobo-tour-dates-pro' ),
					'level'    => __( 'Super-fan level', 'gobo-tour-dates-pro' ),
					'pts'      => __( 'points', 'gobo-tour-dates-pro' ),
					'need'     => __( '%1$d points to %2$s', 'gobo-tour-dates-pro' ),
					'top'      => __( 'Top tier. Thank you!', 'gobo-tour-dates-pro' ),
					'perks'    => __( 'Your perks', 'gobo-tour-dates-pro' ),
					'code'     => __( 'Your code', 'gobo-tour-dates-pro' ),
					'copy'     => __( 'Copy', 'gobo-tour-dates-pro' ),
					'copied'   => __( 'Copied', 'gobo-tour-dates-pro' ),
					'posts'    => __( 'Your photos and memories', 'gobo-tour-dates-pro' ),
					'waiting'  => __( 'Waiting for approval', 'gobo-tour-dates-pro' ),
					'gives'    => __( 'Giveaways you entered', 'gobo-tour-dates-pro' ),
					'won'      => __( 'You won!', 'gobo-tour-dates-pro' ),
					'entries'  => __( '%d entries', 'gobo-tour-dates-pro' ),
					'out'      => __( 'Sign out', 'gobo-tour-dates-pro' ),
					'del'      => __( 'Delete my profile', 'gobo-tour-dates-pro' ),
					'delAsk'   => __( 'Delete your profile, points, shows and email sign-up? This can\'t be undone.', 'gobo-tour-dates-pro' ),
					'kick'     => __( 'Fan profile', 'gobo-tour-dates-pro' ),
					'head'     => __( 'All your shows in one place', 'gobo-tour-dates-pro' ),
					'pitch'    => __( 'Your shows, squads, super-fan level, perks and photos, on every device. No password: we email you a link.', 'gobo-tour-dates-pro' ),
					'email'    => __( 'Your email', 'gobo-tour-dates-pro' ),
					'send'     => __( 'Email me a sign-in link', 'gobo-tour-dates-pro' ),
					'sent'     => __( 'Check your inbox. The link works once, for 30 minutes.', 'gobo-tour-dates-pro' ),
					'expired'  => __( 'That sign-in link has expired or was already used. Send a new one.', 'gobo-tour-dates-pro' ),
					'welcome'  => __( 'You\'re signed in.', 'gobo-tour-dates-pro' ),
					'privacy'  => __( 'We keep your details on this site only, and you can delete them any time.', 'gobo-tour-dates-pro' ),
					'failed'   => __( 'That didn\'t go through. Please try again.', 'gobo-tour-dates-pro' ),
					'me'       => __( 'My profile', 'gobo-tour-dates-pro' ),
					'join'     => __( 'Join', 'gobo-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * On every page, signed-in fans keep "I'm going" and squads in step with their profile.
	 */
	public static function maybe_sync() {
		if ( self::settings()['on'] && ! empty( $_COOKIE[ self::FLAG ] ) ) {
			wp_enqueue_script( 'gobotdp-profile' );
		}
	}

	/**
	 * [gobo_fan_profile]. The fan's own details load by script, so the page stays cacheable.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( ! self::settings()['on'] ) {
			return '';
		}
		GOBOTD_Render::enqueue();
		wp_enqueue_style( 'gobotdp-profile' );
		wp_enqueue_script( 'gobotdp-profile' );
		$tiers = GOBOTDP_Club::settings()['tiers'];
		$names = array();
		foreach ( $tiers as $t ) {
			$names[] = array( $t['name'], (int) $t['at'] );
		}
		return '<div class="gobotd gobotdp-me-wrap ' . esc_attr( GOBOTD_Settings::style_classes() ) . '"><section class="gobotdp-me" id="gobotdp-profile" data-gobotdp-me data-tiers="' . esc_attr( wp_json_encode( $names ) ) . '" data-tour="' . esc_url( GOBOTD_Settings::value( 'tour_page' ) ? get_permalink( (int) GOBOTD_Settings::value( 'tour_page' ) ) : home_url( '/' ) ) . '" aria-live="polite"><div class="gobotdp-me__load" aria-hidden="true"><i></i><i></i><i></i></div></section></div>';
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Settings on the Fans & alerts screen.
	 */
	public static function admin_section() {
		global $wpdb;
		$set   = self::settings();
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		echo '<h2>' . esc_html__( 'Fan profiles', 'gobo-tour-dates-pro' ) . '</h2>';
		/* translators: %d: number of profiles */
		echo '<p>' . esc_html( sprintf( _n( '%d fan has a profile.', '%d fans have a profile.', $count, 'gobo-tour-dates-pro' ), $count ) ) . ' ' . esc_html__( 'Fans sign in with a link sent to their email; there are no passwords. Put [gobo_fan_profile] on a page and choose it below.', 'gobo-tour-dates-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gobotdp_profile' );
		echo '<input type="hidden" name="action" value="gobotdp_profile">';
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Fan profiles', 'gobo-tour-dates-pro' ) . '</th><td><label><input type="checkbox" name="on" value="1"' . checked( $set['on'], 1, false ) . '> ' . esc_html__( 'Let fans sign in and keep a profile', 'gobo-tour-dates-pro' ) . '</label></td></tr>';
		echo '<tr><th><label for="gobotdp-profile-page">' . esc_html__( 'Profile page', 'gobo-tour-dates-pro' ) . '</label></th><td>';
		wp_dropdown_pages(
			array(
				'name'              => 'page',
				'id'                => 'gobotdp-profile-page',
				'selected'          => (int) $set['page'],
				'show_option_none'  => esc_html__( 'Choose a page', 'gobo-tour-dates-pro' ),
				'option_none_value' => 0,
			)
		);
		echo '<p class="description">' . esc_html__( 'Sign-in links open this page.', 'gobo-tour-dates-pro' ) . '</p></td></tr></table>';
		submit_button( __( 'Save profile settings', 'gobo-tour-dates-pro' ) );
		echo '</form>';
	}

	/**
	 * Save settings.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates-pro' ) );
		}
		check_admin_referer( 'gobotdp_profile' );
		update_option(
			self::OPTION,
			array(
				'on'   => empty( $_POST['on'] ) ? 0 : 1,
				'page' => isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 0,
			)
		);
		wp_safe_redirect( GOBOTDP_Alerts::url( array( 'saved' => 1 ) ) );
		exit;
	}
}
