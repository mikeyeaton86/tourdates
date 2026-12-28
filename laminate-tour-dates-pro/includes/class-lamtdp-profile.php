<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Fan profile: one place for a fan's shows, squads, super-fan level, perks,
 * photos and memories. Fans sign in with a link sent to their email (no
 * password) and stay signed in on that device. Everything is kept in this
 * site's own database.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fan profiles.
 */
class LAMTDP_Profile {

	/**
	 * True once [laminate_fan_profile] has been drawn on this page.
	 *
	 * @var bool
	 */
	public static $shown = false;


	const DB_VER = 1;
	const OPTION = 'lamtdp_profile';
	const FLAG   = 'lamtdp_in';
	const TTL    = 1800;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'login_link' ), 4 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'laminate_fan_profile', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_sync' ), 30 );
		add_action( 'lamtdp_alerts_page_after', array( __CLASS__, 'admin_section' ), 6 );
		add_action( 'admin_post_lamtdp_profile', array( __CLASS__, 'save_settings' ) );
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
		return $wpdb->prefix . 'lamtdp_profiles';
	}

	/**
	 * Create the table.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'lamtdp_profile_db' ) >= self::DB_VER ) {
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
		update_option( 'lamtdp_profile_db', self::DB_VER );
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
			if ( $id && LAMTD_Post_Types::SHOW === get_post_type( $id ) ) {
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
		LAMTDP_Club::remember( (int) $fan );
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
			setcookie( LAMTDP_Club::COOKIE, '', time() - HOUR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
			setcookie( self::FLAG, '', time() - HOUR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), false );
		}
		unset( $_COOKIE[ LAMTDP_Club::COOKIE ] );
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
			return new WP_Error( 'lamtdp_off', __( 'Fan profiles are switched off.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return rest_ensure_response( array( 'state' => 'sent' ) );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'lamtdp_email', __( 'Please check your email address.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		foreach ( array(
			'ip' => array( $ip, 6 ),
			'em' => array( strtolower( $email ), 3 ),
		) as $k => $lim ) {
			$rl = 'lamtdp_rl_pl_' . $k . substr( wp_hash( $lim[0] ), 0, 14 );
			$n  = (int) get_transient( $rl );
			if ( $n >= $lim[1] ) {
				return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before trying again.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
			}
			set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
		}
		$t   = LAMTDP_Alerts::tables();
		$fan = LAMTDP_Alerts::fan( $email );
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
			$fan = LAMTDP_Alerts::fan( $email );
		}
		if ( ! $fan ) {
			return new WP_Error( 'lamtdp_failed', __( 'That didn\'t go through. Please try again.', 'laminate-tour-dates-pro' ), array( 'status' => 500 ) );
		}
		$key = wp_generate_password( 40, false );
		set_transient(
			'lamtdp_pl_' . hash( 'sha256', $key ),
			array(
				'fan'    => (int) $fan->id,
				'alerts' => $req->get_param( 'alerts' ) ? 1 : 0,
				'back'   => wp_validate_redirect( esc_url_raw( (string) $req->get_param( 'back' ) ), '' ),
				// The link often opens in another browser (the mail app's), so bring this device's squads and shows along.
				'squads' => self::valid_squads( (array) $req->get_param( 'squads' ) ),
				'going'  => self::shows( array_slice( (array) $req->get_param( 'going' ), 0, 200 ) ),
			),
			self::TTL
		);
		$link = add_query_arg( 'lamtdp_login', $key, home_url( '/' ) );
		$html = LAMTDP_Alerts::render(
			$fan,
			__( 'Your fan profile', 'laminate-tour-dates-pro' ),
			__( 'Tap the button to sign in on this device. The link works once, for 30 minutes.', 'laminate-tour-dates-pro' ) . "\n\n" . __( 'If you didn\'t ask for this, you can ignore this email.', 'laminate-tour-dates-pro' ),
			null,
			array( __( 'Sign in', 'laminate-tour-dates-pro' ), $link ),
			'',
			/* translators: %s: site address */
			sprintf( __( 'You asked for a sign-in link on %s.', 'laminate-tour-dates-pro' ), wp_parse_url( home_url(), PHP_URL_HOST ) )
		);
		LAMTDP_Alerts::mail( $fan, __( 'Your sign-in link', 'laminate-tour-dates-pro' ), $html );
		return rest_ensure_response( array( 'state' => 'sent' ) );
	}

	/**
	 * A sign-in link from the inbox.
	 */
	public static function login_link() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the one-time key is the proof.
		if ( empty( $_GET['lamtdp_login'] ) ) {
			return;
		}
		$key = sanitize_text_field( wp_unslash( $_GET['lamtdp_login'] ) );
		// phpcs:enable
		$tk   = 'lamtdp_pl_' . hash( 'sha256', $key );
		$data = strlen( $key ) >= 30 ? get_transient( $tk ) : false;
		$to   = self::page_url();
		if ( ! is_array( $data ) ) {
			wp_safe_redirect( add_query_arg( 'lamtdp_profile', 'expired', $to ) . '#lamtdp-profile' );
			exit;
		}
		delete_transient( $tk );
		global $wpdb;
		$t   = LAMTDP_Alerts::tables();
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
				/** This action is documented in includes/class-lamtdp-alerts.php */
				do_action( 'lamtdp_fan_confirmed', $fan );
			} elseif ( 'pending' === $fan->status ) {
				$wpdb->update( $t['fans'], array( 'status' => 'profile' ), array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			self::sign_in( (int) $fan->id );
			self::row( (int) $fan->id );
			if ( ! empty( $data['squads'] ) || ! empty( $data['going'] ) ) {
				self::attach( (int) $fan->id, isset( $data['squads'] ) ? (array) $data['squads'] : array(), isset( $data['going'] ) ? (array) $data['going'] : array() );
			}
		}
		$to = $data['back'] ? $data['back'] : $to;
		wp_safe_redirect( add_query_arg( 'lamtdp_profile', $fan ? 'in' : 'expired', remove_query_arg( 'lamtdp_profile', $to ) ) . '#lamtdp-profile' );
		exit;
	}

	/* ---------------------------------------------------------------- REST */

	/**
	 * REST routes.
	 */
	public static function routes() {
		$open = '__return_true';
		register_rest_route(
			'laminate-pro/v1',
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
				'laminate-pro/v1',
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
		$fan = self::settings()['on'] ? LAMTDP_Club::current() : null;
		return $fan ? $fan : new WP_Error( 'lamtdp_out', __( 'Please sign in again.', 'laminate-tour-dates-pro' ), array( 'status' => 401 ) );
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
		$row   = self::row( (int) $fan->id );
		$going = self::shows( json_decode( (string) $row->going, true ) );
		$shows = array();
		foreach ( $going as $id ) {
			$s = LAMTD_Show::get( $id );
			if ( ! $s ) {
				continue;
			}
			$shows[] = array(
				'id'    => (int) $s['id'],
				'title' => $s['title'],
				'city'  => trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ),
				'date'  => $s['date'],
				'day'   => wp_date( 'j', LAMTD_Show::ts( $s['date'] ) ),
				'mon'   => wp_date( 'M', LAMTD_Show::ts( $s['date'] ) ),
				'when'  => lamtdp_date( $s['date'], 'D j M Y' ),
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
		$club = LAMTDP_Club::settings()['on'] ? LAMTDP_Club::pass_data( $fan ) : null;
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
			$sq = LAMTDP_Squads::summary( $code, $token );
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
				'type'       => LAMTDP_Fans::TYPE,
				'status'     => 'all',
				'number'     => 30,
				'meta_key'   => '_lamtdp_fan', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $fan, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out  = array();
		foreach ( $list as $c ) {
			if ( 'trash' === $c->comment_approved || 'spam' === $c->comment_approved ) {
				continue;
			}
			$s      = LAMTD_Show::get( (int) $c->comment_post_ID );
			$photos = array();
			foreach ( get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'posts_per_page' => 6,
					'fields'         => 'ids',
					'meta_key'       => '_lamtdp_fan', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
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
		return method_exists( 'LAMTDP_Giveaways', 'entered' ) ? LAMTDP_Giveaways::entered( $fan ) : array();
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
			$set['ig'] = LAMTD_Admin::ig( (string) $req->get_param( 'ig' ) );
		}
		if ( null !== $req->get_param( 'hue' ) ) {
			$set['hue'] = absint( $req->get_param( 'hue' ) ) % 360;
		}
		if ( $set ) {
			self::save( (int) $fan->id, $set );
		}
		$t   = LAMTDP_Alerts::tables();
		$upd = array();
		if ( null !== $req->get_param( 'city' ) ) {
			$city = self::clean( $req->get_param( 'city' ), 120 );
			if ( $city !== $fan->city ) {
				$upd['city'] = $city;
				$hit         = $city ? LAMTDP_Map::geocode( $city ) : null;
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
				/** This action is documented in includes/class-lamtdp-alerts.php */
				do_action( 'lamtdp_fan_confirmed', $fan );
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
		self::attach( (int) $fan->id, (array) $req->get_param( 'squads' ), (array) $req->get_param( 'going' ) );
		$row = self::row( (int) $fan->id );
		return self::answer(
			array(
				'going'  => self::shows( (array) json_decode( (string) $row->going, true ) ),
				'squads' => self::squads( $row ),
				'name'   => $row->name,
			)
		);
	}

	/**
	 * Squads only the device's own squads the profile should keep: code => private token pairs,
	 * each checked against its squad.
	 *
	 * @param array $squads Code => token.
	 * @return array
	 */
	private static function valid_squads( $squads ) {
		$out = array();
		foreach ( (array) $squads as $code => $token ) {
			$code  = preg_replace( '/[^A-Za-z0-9]/', '', (string) $code );
			$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
			if ( $code && $token && count( $out ) < 60 && LAMTDP_Squads::summary( $code, $token ) ) {
				$out[ $code ] = $token;
			}
		}
		return $out;
	}

	/**
	 * Add squads and shows to a profile (never removes any).
	 *
	 * @param int   $id     Fan id.
	 * @param array $squads Code => token.
	 * @param array $going  Show ids.
	 */
	public static function attach( $id, $squads, $going = array() ) {
		$row  = self::row( (int) $id );
		$keep = json_decode( (string) $row->squads, true );
		$keep = is_array( $keep ) ? $keep : array();
		foreach ( self::valid_squads( $squads ) as $code => $token ) {
			if ( isset( $keep[ $code ] ) || count( $keep ) < 60 ) {
				$keep[ $code ] = $token;
			}
		}
		self::save(
			(int) $id,
			array(
				'going'  => wp_json_encode( self::shows( array_merge( (array) json_decode( (string) $row->going, true ), (array) $going ) ) ),
				'squads' => wp_json_encode( (object) $keep ),
			)
		);
	}

	/**
	 * A fan who is signed in joined or started a squad: it goes straight onto their profile.
	 *
	 * @param string $code  Squad code.
	 * @param string $token The fan's private token in that squad.
	 */
	public static function squad_joined( $code, $token ) {
		$fan = self::settings()['on'] ? LAMTDP_Club::current() : null;
		if ( $fan ) {
			self::attach( (int) $fan->id, array( $code => $token ) );
		}
	}

	/**
	 * A signed-in fan left a squad: take it off their profile.
	 *
	 * @param string $code Squad code.
	 */
	public static function squad_left( $code ) {
		$fan = self::settings()['on'] ? LAMTDP_Club::current() : null;
		if ( ! $fan ) {
			return;
		}
		$row  = self::row( (int) $fan->id );
		$keep = json_decode( (string) $row->squads, true );
		if ( is_array( $keep ) && isset( $keep[ $code ] ) ) {
			unset( $keep[ $code ] );
			self::save( (int) $fan->id, array( 'squads' => wp_json_encode( (object) $keep ) ) );
		}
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
			return new WP_Error( 'lamtdp_confirm', __( 'Please confirm.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		self::erase( $fan->email );
		LAMTDP_Alerts::erase( $fan->email );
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
		$e['lamtdp-profile'] = array(
			'exporter_friendly_name' => __( 'Laminate fan profile', 'laminate-tour-dates-pro' ),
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
		$fan  = LAMTDP_Alerts::fan( $email );
		$data = array();
		if ( $fan ) {
			$row  = self::row( (int) $fan->id );
			$data = array(
				array(
					'group_id'    => 'lamtdp-profile',
					'group_label' => __( 'Fan profile', 'laminate-tour-dates-pro' ),
					'item_id'     => 'lamtdp-profile-' . $fan->id,
					'data'        => array(
						array(
							'name'  => __( 'Name', 'laminate-tour-dates-pro' ),
							'value' => $row->name,
						),
						array(
							'name'  => __( 'Instagram', 'laminate-tour-dates-pro' ),
							'value' => $row->ig,
						),
						array(
							'name'  => __( 'Shows going to', 'laminate-tour-dates-pro' ),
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
		$e['lamtdp-profile'] = array(
			'eraser_friendly_name' => __( 'Laminate fan profile', 'laminate-tour-dates-pro' ),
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
		// Shared by the privacy eraser and the Fan insights "Delete profile" button.
		global $wpdb;
		$fan = LAMTDP_Alerts::fan( $email );
		if ( $fan ) {
			$wpdb->delete( self::table(), array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->prefix . 'lamtdp_points', array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'items_removed'  => (bool) $fan,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/* ---------------------------------------------------------------- Fan insights */

	/**
	 * Profiles for the Fan insights screen.
	 *
	 * @param string $q    Search.
	 * @param int    $page Page (from 1).
	 * @param int    $per  Per page.
	 * @return array { rows, total, active, going, named }
	 */
	public static function admin_rows( $q = '', $page = 1, $per = 20 ) {
		global $wpdb;
		$t     = self::table();
		$fans  = LAMTDP_Alerts::tables()['fans'];
		$pts   = $wpdb->prefix . 'lamtdp_points';
		$where = '1=1';
		$args  = array();
		if ( '' !== $q ) {
			$like  = '%' . $wpdb->esc_like( $q ) . '%';
			$where = '(p.name LIKE %s OR p.ig LIKE %s OR f.email LIKE %s OR f.city LIKE %s)';
			$args  = array( $like, $like, $like, $like );
		}
		$base  = "FROM {$t} p INNER JOIN {$fans} f ON f.id = p.fan_id WHERE {$where}";
		$count = "SELECT COUNT(*) {$base}";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count, $args ) ) : $wpdb->get_var( $count ) );
		$sql   = "SELECT p.*, f.email, f.city, f.status, f.created, (SELECT COALESCE(SUM(x.pts),0) FROM {$pts} x WHERE x.fan_id = p.fan_id) AS points {$base} ORDER BY p.updated DESC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( (int) $per, max( 0, ( (int) $page - 1 ) * (int) $per ) ) ) ) );
		$all   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} p INNER JOIN {$fans} f ON f.id = p.fan_id" );
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$act   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} p INNER JOIN {$fans} f ON f.id = p.fan_id WHERE p.updated >= %s", $since ) );
		$named = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} p INNER JOIN {$fans} f ON f.id = p.fan_id WHERE p.name <> ''" );
		// phpcs:enable
		return array(
			'rows'   => $rows ? $rows : array(),
			'total'  => $total,
			'all'    => $all,
			'active' => $act,
			'named'  => $named,
		);
	}

	/**
	 * Display name for a row, made from the email when the fan has not set one.
	 *
	 * @param object $r Row with name and email.
	 * @return string
	 */
	private static function admin_name( $r ) {
		if ( '' !== (string) $r->name ) {
			return (string) $r->name;
		}
		return (string) strtok( (string) $r->email, '@' );
	}

	/**
	 * Avatar circle (initial on the fan's colour).
	 *
	 * @param string $name Name.
	 * @param int    $hue  Hue.
	 * @param string $cls  Extra class.
	 * @return string
	 */
	private static function admin_avatar( $name, $hue, $cls = '' ) {
		$i = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
		return '<span class="lamtdp-pf__av ' . esc_attr( $cls ) . '" style="--h:' . esc_attr( (int) $hue ) . '" aria-hidden="true">' . esc_html( $i ) . '</span>';
	}

	/**
	 * Card on the Fan insights screen: every fan profile, searchable.
	 *
	 * @param string $base URL of the insights screen.
	 */
	public static function admin_card( $base ) {
		$q    = isset( $_GET['pq'] ) ? sanitize_text_field( wp_unslash( $_GET['pq'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['pp'] ) ? max( 1, absint( $_GET['pp'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per  = 20;
		$d    = self::admin_rows( $q, $page, $per );
		$on   = self::settings()['on'];
		$club = LAMTDP_Club::settings()['on'];
		?>
		<div class="lamtdp-card lamtdp-pf" id="profiles">
			<div class="lamtdp-card__head">
				<h2><?php esc_html_e( 'Fan profiles', 'laminate-tour-dates-pro' ); ?></h2>
				<span class="lamtdp-since">
				<?php
				/* translators: 1: number of profiles, 2: number active in the last 30 days */
				echo esc_html( sprintf( __( '%1$s profiles · %2$s active in the last 30 days', 'laminate-tour-dates-pro' ), number_format_i18n( $d['all'] ), number_format_i18n( $d['active'] ) ) );
				?>
				</span>
			</div>
			<?php if ( ! $on ) : ?>
				<p class="lamtdp-in__none">
				<?php
				printf(
					/* translators: %s: link to the settings */
					esc_html__( 'Fan profiles are off. Turn them on in %s so fans can sign in with an emailed link.', 'laminate-tour-dates-pro' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=lamtdp-alerts#profiles' ) ) . '">' . esc_html__( 'Fans > Profiles', 'laminate-tour-dates-pro' ) . '</a>'
				);
				?>
				</p>
			<?php endif; ?>
			<?php if ( $d['all'] || '' !== $q ) : ?>
			<form class="lamtdp-pf__search" method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( LAMTD_Post_Types::SHOW ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( LAMTDP_Insights::PAGE ); ?>">
				<label class="screen-reader-text" for="lamtdp-pq"><?php esc_html_e( 'Search profiles', 'laminate-tour-dates-pro' ); ?></label>
				<input type="search" id="lamtdp-pq" name="pq" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, Instagram, email or city', 'laminate-tour-dates-pro' ); ?>">
				<button class="button"><?php esc_html_e( 'Search', 'laminate-tour-dates-pro' ); ?></button>
				<?php if ( '' !== $q ) : ?>
					<a class="button-link" href="<?php echo esc_url( $base . '#profiles' ); ?>"><?php esc_html_e( 'Clear', 'laminate-tour-dates-pro' ); ?></a>
				<?php endif; ?>
			</form>
			<?php endif; ?>
			<?php if ( ! $d['rows'] ) : ?>
				<p class="lamtdp-in__none"><?php echo esc_html( '' !== $q ? __( 'No profiles match that search.', 'laminate-tour-dates-pro' ) : __( 'No fan profiles yet. They appear here when fans sign in on your profile page.', 'laminate-tour-dates-pro' ) ); ?></p>
			<?php else : ?>
			<div class="lamtdp-in__scroll">
			<table class="lamtdp-table lamtdp-pf__table">
				<thead><tr>
					<th><?php esc_html_e( 'Fan', 'laminate-tour-dates-pro' ); ?></th>
					<th><?php esc_html_e( 'City', 'laminate-tour-dates-pro' ); ?></th>
					<?php if ( $club ) : ?>
					<th><?php esc_html_e( 'Level', 'laminate-tour-dates-pro' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Going', 'laminate-tour-dates-pro' ); ?></th>
					<th><?php esc_html_e( 'Squads', 'laminate-tour-dates-pro' ); ?></th>
					<th><?php esc_html_e( 'Alerts', 'laminate-tour-dates-pro' ); ?></th>
					<th><?php esc_html_e( 'Last active', 'laminate-tour-dates-pro' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $d['rows'] as $r ) :
					$name   = self::admin_name( $r );
					$going  = json_decode( (string) $r->going, true );
					$squads = json_decode( (string) $r->squads, true );
					$link   = add_query_arg( 'fan', (int) $r->fan_id, $base );
					$tier   = $club ? LAMTDP_Club::tier( (int) $r->points ) : null;
					?>
					<tr>
						<td>
							<a class="lamtdp-pf__who" href="<?php echo esc_url( $link ); ?>">
								<?php echo self::admin_avatar( $name, (int) $r->hue ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in admin_avatar(). ?>
								<span><b><?php echo esc_html( $name ); ?></b>
								<small><?php echo esc_html( $r->ig ? '@' . $r->ig : $r->email ); ?></small></span>
							</a>
						</td>
						<td><?php echo esc_html( $r->city ? $r->city : '–' ); ?></td>
						<?php if ( $club ) : ?>
						<td><span class="lamtdp-pf__tier" data-level="<?php echo esc_attr( $tier[0] ); ?>"><?php echo esc_html( $tier[1]['name'] ); ?></span> <small class="lamtdp-in__sub">
							<?php
							/* translators: %s: points */
							echo esc_html( sprintf( _n( '%s point', '%s points', (int) $r->points, 'laminate-tour-dates-pro' ), number_format_i18n( (int) $r->points ) ) );
							?>
						</small></td>
						<?php endif; ?>
						<td><?php echo esc_html( number_format_i18n( is_array( $going ) ? count( $going ) : 0 ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( is_array( $squads ) ? count( $squads ) : 0 ) ); ?></td>
						<td><?php echo 'confirmed' === $r->status ? '<span class="lamtdp-pf__yes">' . esc_html__( 'On', 'laminate-tour-dates-pro' ) . '</span>' : '<span class="lamtdp-pf__no">' . esc_html__( 'Off', 'laminate-tour-dates-pro' ) . '</span>'; ?></td>
						<td>
						<?php
						/* translators: %s: time ago */
						echo esc_html( sprintf( __( '%s ago', 'laminate-tour-dates-pro' ), human_time_diff( strtotime( $r->updated . ' UTC' ) ) ) );
						?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
				<?php
				$pages = (int) ceil( $d['total'] / $per );
				if ( $pages > 1 ) :
					?>
				<div class="lamtdp-pf__pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'pp', '%#%', $q ? add_query_arg( 'pq', rawurlencode( $q ), $base ) : $base ) . '#profiles',
								'format'  => '',
								'current' => $page,
								'total'   => $pages,
							)
						)
					);
					?>
				</div>
				<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Fans make a profile by signing in with an emailed link. Open one to see their shows, squads, photos and giveaways. Only admins see emails.', 'laminate-tour-dates-pro' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One fan's profile, for admins.
	 *
	 * @param int    $id   Fan ID.
	 * @param string $base URL of the insights screen.
	 */
	public static function admin_detail( $id, $base ) {
		global $wpdb;
		$fans = LAMTDP_Alerts::tables()['fans'];
		$fan  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$fans} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$t    = self::table();
		$has  = $fan ? $wpdb->get_var( $wpdb->prepare( "SELECT fan_id FROM {$t} WHERE fan_id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		echo '<div class="wrap lamtdp-wrap lamtdp-in lamtdp-pfd">';
		echo '<p><a class="lamtdp-pfd__back" href="' . esc_url( $base . '#profiles' ) . '">&larr; ' . esc_html__( 'Fan insights', 'laminate-tour-dates-pro' ) . '</a></p>';
		if ( ! $fan || ! $has ) {
			echo '<h1>' . esc_html__( 'Profile not found', 'laminate-tour-dates-pro' ) . '</h1><p>' . esc_html__( 'This fan may have deleted their profile.', 'laminate-tour-dates-pro' ) . '</p></div>';
			return;
		}
		$p    = self::data( $fan );
		$row  = self::row( (int) $fan->id );
		$name = '' !== $row->name ? $row->name : (string) strtok( (string) $fan->email, '@' );
		$del  = wp_nonce_url( admin_url( 'admin-post.php?action=lamtdp_profile_delete&fan=' . (int) $fan->id ), 'lamtdp_profile_delete_' . (int) $fan->id );
		$exp  = admin_url( 'export-personal-data.php' );
		?>
		<div class="lamtdp-pfd__head">
			<?php echo self::admin_avatar( $name, (int) $row->hue, 'is-big' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in admin_avatar(). ?>
			<div>
				<h1><?php echo esc_html( $name ); ?></h1>
				<p>
					<a href="<?php echo esc_url( 'mailto:' . $fan->email ); ?>"><?php echo esc_html( $fan->email ); ?></a>
					<?php if ( $row->ig ) : ?>
						· <a href="<?php echo esc_url( 'https://www.instagram.com/' . rawurlencode( $row->ig ) . '/' ); ?>" target="_blank" rel="noopener">@<?php echo esc_html( $row->ig ); ?></a>
					<?php endif; ?>
					<?php if ( $fan->city ) : ?>
						· <?php echo esc_html( $fan->city ); ?>
					<?php endif; ?>
				</p>
				<p class="lamtdp-in__sub">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: month and year, 2: on or off */
						__( 'On your list since %1$s · Tour alerts %2$s', 'laminate-tour-dates-pro' ),
						$p['since'],
						$p['alerts'] ? __( 'on', 'laminate-tour-dates-pro' ) : __( 'off', 'laminate-tour-dates-pro' )
					)
				);
				?>
				</p>
			</div>
			<div class="lamtdp-pfd__acts">
				<a class="button" href="<?php echo esc_url( $exp ); ?>"><?php esc_html_e( 'Export their data', 'laminate-tour-dates-pro' ); ?></a>
				<a class="button lamtdp-pfd__del" href="<?php echo esc_url( $del ); ?>" data-lamtd-ask="<?php esc_attr_e( 'Delete this profile?', 'laminate-tour-dates-pro' ); ?>" data-lamtd-text="<?php esc_attr_e( 'Their name, Instagram, shows, squads list and points are removed. They stay on your email list until they unsubscribe.', 'laminate-tour-dates-pro' ); ?>"><?php esc_html_e( 'Delete profile', 'laminate-tour-dates-pro' ); ?></a>
			</div>
		</div>

		<?php if ( $p['club'] ) : ?>
		<div class="lamtdp-stats">
			<div class="lamtdp-stat"><b><?php echo esc_html( $p['club']['tier'] ); ?></b><span><?php esc_html_e( 'Super-fan level', 'laminate-tour-dates-pro' ); ?></span></div>
			<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( $p['club']['points'] ) ); ?></b><span><?php esc_html_e( 'Points', 'laminate-tour-dates-pro' ); ?></span></div>
			<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( count( $p['shows'] ) ) ); ?></b><span><?php esc_html_e( 'Shows going to', 'laminate-tour-dates-pro' ); ?></span></div>
			<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( count( $p['posts'] ) ) ); ?></b><span><?php esc_html_e( 'Photos and memories', 'laminate-tour-dates-pro' ); ?></span></div>
		</div>
		<?php endif; ?>

		<div class="lamtdp-cols">
			<div class="lamtdp-card">
				<div class="lamtdp-card__head"><h2><?php esc_html_e( 'Shows', 'laminate-tour-dates-pro' ); ?></h2></div>
				<?php if ( ! $p['shows'] ) : ?>
					<p class="lamtdp-in__none"><?php esc_html_e( 'No shows yet.', 'laminate-tour-dates-pro' ); ?></p>
				<?php else : ?>
				<ul class="lamtdp-pfd__list">
					<?php foreach ( $p['shows'] as $s ) : ?>
					<li class="<?php echo $s['past'] ? 'is-past' : ''; ?>"><span class="lamtdp-pfd__date"><b><?php echo esc_html( $s['day'] ); ?></b><?php echo esc_html( $s['mon'] ); ?></span>
						<span><a href="<?php echo esc_url( get_edit_post_link( $s['id'] ) ); ?>"><?php echo esc_html( $s['city'] ? $s['city'] : $s['title'] ); ?></a><small class="lamtdp-in__sub"><?php echo esc_html( $s['when'] . ( $s['past'] ? ' · ' . __( 'was there', 'laminate-tour-dates-pro' ) : '' ) ); ?></small></span></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</div>
			<div class="lamtdp-card">
				<div class="lamtdp-card__head"><h2><?php esc_html_e( 'Squads', 'laminate-tour-dates-pro' ); ?></h2></div>
				<?php if ( ! $p['squads'] ) : ?>
					<p class="lamtdp-in__none"><?php esc_html_e( 'Not in a squad.', 'laminate-tour-dates-pro' ); ?></p>
				<?php else : ?>
				<ul class="lamtdp-pfd__list">
					<?php foreach ( $p['squads'] as $sq ) : ?>
					<li><span><b><?php echo esc_html( $sq['name'] ); ?></b><small class="lamtdp-in__sub">
						<?php
						/* translators: 1: city or show, 2: date, 3: number of people */
						echo esc_html( sprintf( _n( '%1$s, %2$s · %3$s person', '%1$s, %2$s · %3$s people', (int) $sq['count'], 'laminate-tour-dates-pro' ), $sq['city'] ? $sq['city'] : $sq['show'], $sq['when'], number_format_i18n( (int) $sq['count'] ) ) );
						?>
					</small></span></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
				<?php if ( $p['gives'] ) : ?>
				<h2 class="lamtdp-mt"><?php esc_html_e( 'Giveaways', 'laminate-tour-dates-pro' ); ?></h2>
				<ul class="lamtdp-pfd__list">
					<?php foreach ( $p['gives'] as $g ) : ?>
					<li><span><b><?php echo esc_html( $g['title'] ); ?></b><small class="lamtdp-in__sub">
						<?php
						/* translators: %s: number of entries */
						echo esc_html( ! empty( $g['won'] ) ? __( 'Winner', 'laminate-tour-dates-pro' ) : sprintf( _n( 'Entered (%s entry)', 'Entered (%s entries)', (int) $g['entries'], 'laminate-tour-dates-pro' ), number_format_i18n( (int) $g['entries'] ) ) );
						?>
					</small></span></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $p['posts'] ) : ?>
		<div class="lamtdp-card">
			<div class="lamtdp-card__head"><h2><?php esc_html_e( 'Photos and memories', 'laminate-tour-dates-pro' ); ?></h2></div>
			<div class="lamtdp-pfd__posts">
				<?php foreach ( $p['posts'] as $m ) : ?>
				<figure>
					<?php foreach ( array_slice( $m['photos'], 0, 1 ) as $src ) : ?>
						<img src="<?php echo esc_url( $src ); ?>" alt="" loading="lazy">
					<?php endforeach; ?>
					<figcaption><b><?php echo esc_html( $m['city'] ? $m['city'] : $m['show'] ); ?></b><?php echo $m['live'] ? '' : ' <em>' . esc_html__( 'Waiting for approval', 'laminate-tour-dates-pro' ) . '</em>'; ?><?php echo $m['text'] ? '<span>' . esc_html( $m['text'] ) . '</span>' : ''; ?></figcaption>
				</figure>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Delete a profile from Fan insights.
	 */
	public static function admin_delete() {
		$id = isset( $_GET['fan'] ) ? absint( $_GET['fan'] ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'lamtdp_profile_delete_' . $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		global $wpdb;
		$fans = LAMTDP_Alerts::tables()['fans'];
		$mail = $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$fans} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $mail ) {
			self::erase( $mail );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . LAMTDP_Insights::PAGE . '&deleted=1#profiles' ) );
		exit;
	}

	/* ---------------------------------------------------------------- Front end */

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-profile', LAMTDP_URL . 'assets/css/profile.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-profile', LAMTDP_URL . 'assets/js/profile.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-profile',
			'LAMTDP_ME',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'page' => esc_url_raw( self::page_url() ),
				'i18n' => array(
					/* translators: %s: fan name */
					'hi'       => __( 'Hi, %s', 'laminate-tour-dates-pro' ),
					/* translators: %s: month and year */
					'since'    => __( 'Fan since %s', 'laminate-tour-dates-pro' ),
					'edit'     => __( 'Edit profile', 'laminate-tour-dates-pro' ),
					'save'     => __( 'Save', 'laminate-tour-dates-pro' ),
					'cancel'   => __( 'Cancel', 'laminate-tour-dates-pro' ),
					'name'     => __( 'Your name', 'laminate-tour-dates-pro' ),
					'ig'       => __( 'Your Instagram', 'laminate-tour-dates-pro' ),
					'city'     => __( 'Your city', 'laminate-tour-dates-pro' ),
					'colour'   => __( 'Your colour', 'laminate-tour-dates-pro' ),
					'alerts'   => __( 'Email me tour alerts (new dates near me, tickets on sale)', 'laminate-tour-dates-pro' ),
					'shows'    => __( 'Your shows', 'laminate-tour-dates-pro' ),
					'next'     => __( 'Coming up', 'laminate-tour-dates-pro' ),
					'been'     => __( 'You were there', 'laminate-tour-dates-pro' ),
					'noShows'  => __( 'Tap "I\'m going" on any date and it shows up here, on every device.', 'laminate-tour-dates-pro' ),
					'browse'   => __( 'See all dates', 'laminate-tour-dates-pro' ),
					'squads'   => __( 'Your squads', 'laminate-tour-dates-pro' ),
					'noSquads' => __( 'Start a squad for a show and invite your friends.', 'laminate-tour-dates-pro' ),
					'open'     => __( 'Open', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of people */
					'in'       => __( '%d in', 'laminate-tour-dates-pro' ),
					'unread'   => __( 'new', 'laminate-tour-dates-pro' ),
					'level'    => __( 'Super-fan level', 'laminate-tour-dates-pro' ),
					'pts'      => __( 'points', 'laminate-tour-dates-pro' ),
					/* translators: 1: points, 2: tier name */
					'need'     => __( '%1$d points to %2$s', 'laminate-tour-dates-pro' ),
					'top'      => __( 'Top tier. Thank you!', 'laminate-tour-dates-pro' ),
					'perks'    => __( 'Your perks', 'laminate-tour-dates-pro' ),
					'code'     => __( 'Your code', 'laminate-tour-dates-pro' ),
					'copy'     => __( 'Copy', 'laminate-tour-dates-pro' ),
					'copied'   => __( 'Copied', 'laminate-tour-dates-pro' ),
					'posts'    => __( 'Your photos and memories', 'laminate-tour-dates-pro' ),
					'waiting'  => __( 'Waiting for approval', 'laminate-tour-dates-pro' ),
					'gives'    => __( 'Giveaways you entered', 'laminate-tour-dates-pro' ),
					'won'      => __( 'You won!', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of entries */
					'entries'  => __( '%d entries', 'laminate-tour-dates-pro' ),
					'out'      => __( 'Sign out', 'laminate-tour-dates-pro' ),
					'del'      => __( 'Delete my profile', 'laminate-tour-dates-pro' ),
					'delAsk'   => __( 'Delete your profile, points, shows and email sign-up? This can\'t be undone.', 'laminate-tour-dates-pro' ),
					'kick'     => __( 'Fan profile', 'laminate-tour-dates-pro' ),
					'head'     => __( 'All your shows in one place', 'laminate-tour-dates-pro' ),
					'pitch'    => __( 'Your shows, squads, super-fan level, perks and photos, on every device. No password: we email you a link.', 'laminate-tour-dates-pro' ),
					'email'    => __( 'Your email', 'laminate-tour-dates-pro' ),
					'send'     => __( 'Email me a sign-in link', 'laminate-tour-dates-pro' ),
					'sent'     => __( 'Check your inbox. The link works once, for 30 minutes.', 'laminate-tour-dates-pro' ),
					'expired'  => __( 'That sign-in link has expired or was already used. Send a new one.', 'laminate-tour-dates-pro' ),
					'welcome'  => __( 'You\'re signed in.', 'laminate-tour-dates-pro' ),
					'privacy'  => __( 'We keep your details on this site only, and you can delete them any time.', 'laminate-tour-dates-pro' ),
					'failed'   => __( 'That didn\'t go through. Please try again.', 'laminate-tour-dates-pro' ),
					'me'       => __( 'My profile', 'laminate-tour-dates-pro' ),
					'join'     => __( 'Join', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * On every page, signed-in fans keep "I'm going" and squads in step with their profile.
	 */
	public static function maybe_sync() {
		if ( self::settings()['on'] && ! empty( $_COOKIE[ self::FLAG ] ) ) {
			wp_enqueue_script( 'lamtdp-profile' );
		}
	}

	/**
	 * [laminate_fan_profile]. The fan's own details load by script, so the page stays cacheable.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( ! self::settings()['on'] ) {
			return '';
		}
		self::$shown = true;
		LAMTD_Render::enqueue();
		wp_enqueue_style( 'lamtdp-profile' );
		wp_enqueue_script( 'lamtdp-profile' );
		$tiers = LAMTDP_Club::settings()['tiers'];
		$names = array();
		foreach ( $tiers as $t ) {
			$names[] = array( $t['name'], (int) $t['at'] );
		}
		return '<div class="lamtd lamtdp-me-wrap ' . esc_attr( LAMTD_Settings::style_classes() ) . '"><section class="lamtdp-me" id="lamtdp-profile" data-lamtdp-me data-tiers="' . esc_attr( wp_json_encode( $names ) ) . '" data-tour="' . esc_url( LAMTD_Settings::value( 'tour_page' ) ? get_permalink( (int) LAMTD_Settings::value( 'tour_page' ) ) : home_url( '/' ) ) . '" aria-live="polite"><div class="lamtdp-me__load" aria-hidden="true"><i></i><i></i><i></i></div></section></div>';
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Settings on the Fans & alerts screen.
	 */
	public static function admin_section() {
		global $wpdb;
		$set   = self::settings();
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		echo '<div class="lamtdp-card" data-lamtd-key="profiles" data-lamtd-tab="' . esc_attr__( 'Profiles', 'laminate-tour-dates-pro' ) . '"><h2>' . esc_html__( 'Fan profiles', 'laminate-tour-dates-pro' ) . '</h2>';
		/* translators: %d: number of profiles */
		echo '<p>' . esc_html( sprintf( _n( '%d fan has a profile.', '%d fans have a profile.', $count, 'laminate-tour-dates-pro' ), $count ) ) . ' ' . esc_html__( 'Fans sign in with a link sent to their email; there are no passwords. Put [laminate_fan_profile] on a page and choose it below.', 'laminate-tour-dates-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'lamtdp_profile' );
		echo '<input type="hidden" name="action" value="lamtdp_profile">';
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Fan profiles', 'laminate-tour-dates-pro' ) . '</th><td><label><input type="checkbox" name="on" value="1"' . checked( $set['on'], 1, false ) . '> ' . esc_html__( 'Let fans sign in and keep a profile', 'laminate-tour-dates-pro' ) . '</label></td></tr>';
		echo '<tr><th><label for="lamtdp-profile-page">' . esc_html__( 'Profile page', 'laminate-tour-dates-pro' ) . '</label></th><td>';
		wp_dropdown_pages(
			array(
				'name'              => 'page',
				'id'                => 'lamtdp-profile-page',
				'selected'          => (int) $set['page'],
				'show_option_none'  => esc_html__( 'Choose a page', 'laminate-tour-dates-pro' ),
				'option_none_value' => 0,
			)
		);
		echo '<p class="description">' . esc_html__( 'Sign-in links open this page.', 'laminate-tour-dates-pro' ) . '</p></td></tr></table>';
		submit_button( __( 'Save profile settings', 'laminate-tour-dates-pro' ) );
		echo '</form></div>';
	}

	/**
	 * Save settings.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_profile' );
		update_option(
			self::OPTION,
			array(
				'on'   => empty( $_POST['on'] ) ? 0 : 1,
				'page' => isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 0,
			)
		);
		wp_safe_redirect( LAMTDP_Alerts::url( array( 'saved' => 1 ) ) );
		exit;
	}
}
