<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Super-fan tiers: fans on the email list earn points for what they do
 * (going to shows, I was there, memories, votes) and climb tiers with perks.
 *
 * A fan is recognised by a signed cookie set when they confirm their email,
 * or from a "fan pass" link sent to their inbox on another device.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fan club.
 */
class LAMTDP_Club {

	const DB_VER = 1;
	const COOKIE = 'lamtdp_fan';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'pass_link' ), 5 );
		add_action( 'lamtdp_fan_confirmed', array( __CLASS__, 'confirmed' ) );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after_rest' ), 10, 3 );
		add_action( 'wp_insert_comment', array( __CLASS__, 'tag_memory' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'memory_status' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'laminate_fan_pass', array( __CLASS__, 'shortcode' ) );
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'list_output' ), 35, 2 );
		add_filter( 'lamtd_single_top', array( __CLASS__, 'single' ), 5, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'lamtdp_alerts_page_after', array( __CLASS__, 'admin_section' ), 5 );
		add_action( 'admin_post_lamtdp_club', array( __CLASS__, 'save_settings' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lamtdp_points';
	}

	/**
	 * Create the table.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'lamtdp_club_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				fan_id bigint(20) unsigned NOT NULL,
				kind varchar(20) NOT NULL,
				ref varchar(40) NOT NULL,
				pts smallint(5) NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (fan_id,kind,ref),
				KEY fan_id (fan_id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lamtdp_club_db', self::DB_VER );
	}

	/* ---------------------------------------------------------------- Settings */

	/**
	 * Default tiers.
	 *
	 * @return array
	 */
	private static function default_tiers() {
		return array(
			array(
				'name'  => __( 'Fan', 'laminate-tour-dates-pro' ),
				'at'    => 0,
				'perks' => __( 'Tour alerts before anyone else', 'laminate-tour-dates-pro' ),
				'code'  => '',
			),
			array(
				'name'  => __( 'Regular', 'laminate-tour-dates-pro' ),
				'at'    => 50,
				'perks' => __( "Presale codes for every show\n10% off tour merch", 'laminate-tour-dates-pro' ),
				'code'  => '',
			),
			array(
				'name'  => __( 'Super-fan', 'laminate-tour-dates-pro' ),
				'at'    => 150,
				'perks' => __( "Presale codes for every show\n15% off tour merch\nEntry to the soundcheck draw", 'laminate-tour-dates-pro' ),
				'code'  => '',
			),
			array(
				'name'  => __( 'Inner circle', 'laminate-tour-dates-pro' ),
				'at'    => 400,
				'perks' => __( "Everything above\n25% off tour merch\nA signed poster each tour", 'laminate-tour-dates-pro' ),
				'code'  => '',
			),
		);
	}

	/**
	 * Club settings.
	 *
	 * @return array { on, tiers[], pts{} }
	 */
	public static function settings() {
		$all      = get_option( LAMTDP_Map::OPTION, array() );
		$c        = is_array( $all ) && isset( $all['club'] ) && is_array( $all['club'] ) ? $all['club'] : array();
		$c        = wp_parse_args(
			$c,
			array(
				'on'    => 1,
				'tiers' => self::default_tiers(),
				'pts'   => array(),
			)
		);
		$c['pts'] = wp_parse_args( (array) $c['pts'], self::default_points() );
		return $c;
	}

	/**
	 * Points for each thing a fan does.
	 *
	 * @return array kind => points.
	 */
	private static function default_points() {
		return array(
			'join'   => 10,
			'going'  => 10,
			'there'  => 25,
			'memory' => 15,
			'songs'  => 5,
			'city'   => 2,
		);
	}

	/**
	 * Labels for the things fans earn points for.
	 *
	 * @return array
	 */
	private static function kinds() {
		return array(
			'join'   => __( 'Joining the list', 'laminate-tour-dates-pro' ),
			'going'  => __( 'Saying you\'re going to a show', 'laminate-tour-dates-pro' ),
			'there'  => __( 'I was there', 'laminate-tour-dates-pro' ),
			'memory' => __( 'A memory or photos (once approved)', 'laminate-tour-dates-pro' ),
			'songs'  => __( 'Picking songs for a show', 'laminate-tour-dates-pro' ),
			'city'   => __( 'Voting for your city', 'laminate-tour-dates-pro' ),
		);
	}

	/* ---------------------------------------------------------------- Who */

	/**
	 * Signed cookie value for a fan.
	 *
	 * @param int $id Fan.
	 * @return string
	 */
	private static function sign( $id ) {
		return $id . '.' . substr( hash_hmac( 'sha256', 'lamtdp_fan|' . $id, wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * Remember a fan on this device.
	 *
	 * @param int $id Fan.
	 */
	public static function remember( $id ) {
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, self::sign( $id ), time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE[ self::COOKIE ] = self::sign( $id );
	}

	/**
	 * The confirmed fan on this device, if any.
	 *
	 * @return object|null Fan row.
	 */
	public static function current() {
		static $fan = false;
		if ( false !== $fan ) {
			return $fan;
		}
		$fan = null;
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$id  = (int) strtok( $raw, '.' );
		if ( $id && hash_equals( self::sign( $id ), $raw ) ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}lamtdp_fans WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			// Members on the email list, and fans with a profile who signed in by email link.
			$fan = $row && in_array( $row->status, array( 'confirmed', 'profile' ), true ) ? $row : null;
		}
		return $fan;
	}

	/**
	 * A fan confirmed their email: remember them here and give the joining points.
	 *
	 * @param object $fan Fan.
	 */
	public static function confirmed( $fan ) {
		self::remember( (int) $fan->id );
		self::award( (int) $fan->id, 'join', 'list' );
	}

	/**
	 * A fan pass link from the inbox signs this device in.
	 */
	public static function pass_link() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the proof.
		if ( empty( $_GET['lamtdp_pass'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['lamtdp_pass'] ) );
		// phpcs:enable
		global $wpdb;
		$fan = strlen( $token ) >= 20 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}lamtdp_fans WHERE token = %s AND status = 'confirmed'", $token ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $fan ) {
			self::remember( (int) $fan->id );
		}
		$to = $fan && $fan->source && wp_validate_redirect( $fan->source, false ) ? $fan->source : home_url( '/' );
		wp_safe_redirect( remove_query_arg( 'lamtdp_pass', $to ) . '#lamtdp-pass' );
		exit;
	}

	/* ---------------------------------------------------------------- Points */

	/**
	 * Give a fan points, once per thing.
	 *
	 * @param int    $fan  Fan.
	 * @param string $kind What they did.
	 * @param string $ref  Which one (show ID, day…).
	 * @param int    $pts  Points (defaults to the setting for $kind).
	 */
	public static function award( $fan, $kind, $ref, $pts = null ) {
		$set = self::settings();
		if ( ! $fan || ! $set['on'] ) {
			return;
		}
		global $wpdb;
		$t   = self::table();
		$pts = null === $pts ? (int) $set['pts'][ $kind ] : (int) $pts;
		$has = $wpdb->get_var( $wpdb->prepare( "SELECT pts FROM {$t} WHERE fan_id = %d AND kind = %s AND ref = %s", $fan, $kind, $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( null !== $has || $pts <= 0 ) {
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'fan_id'  => $fan,
				'kind'    => $kind,
				'ref'     => substr( $ref, 0, 40 ),
				'pts'     => $pts,
				'created' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Take points back (a fan un-taps "I'm going").
	 *
	 * @param int    $fan  Fan.
	 * @param string $kind What.
	 * @param string $ref  Which.
	 */
	public static function revoke( $fan, $kind, $ref ) {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'fan_id' => $fan,
				'kind'   => $kind,
				'ref'    => $ref,
			)
		);
	}

	/**
	 * A fan's points.
	 *
	 * @param int $fan Fan.
	 * @return int
	 */
	public static function points( $fan ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(pts) FROM {$t} WHERE fan_id = %d", $fan ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Tier for some points: [ index, tier, next tier or null ].
	 *
	 * @param int $pts Points.
	 * @return array
	 */
	public static function tier( $pts ) {
		$tiers = self::settings()['tiers'];
		$at    = 0;
		foreach ( $tiers as $i => $t ) {
			if ( $pts >= (int) $t['at'] ) {
				$at = $i;
			}
		}
		return array( $at, $tiers[ $at ], isset( $tiers[ $at + 1 ] ) ? $tiers[ $at + 1 ] : null );
	}

	/**
	 * Points for actions that run through the REST API.
	 *
	 * @param WP_REST_Response|WP_Error $res     Response.
	 * @param array                     $handler Handler.
	 * @param WP_REST_Request           $req     Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function after_rest( $res, $handler, $req ) {
		if ( is_wp_error( $res ) || ! ( $res instanceof WP_REST_Response ) || $res->get_status() >= 300 ) {
			return $res;
		}
		$route = $req->get_route();
		if ( ! preg_match( '#^/(laminate/v1/going|laminate-pro/v1/(there|vote|setlist))#', $route ) ) {
			return $res;
		}
		$fan = self::current();
		if ( ! $fan ) {
			return $res;
		}
		$d      = $res->get_data();
		$f      = (int) $fan->id;
		$before = self::points( $f );
		if ( preg_match( '#^/laminate/v1/going/(\d+)#', $route, $m ) ) {
			if ( empty( $d['going'] ) ) {
				self::revoke( $f, 'going', $m[1] );
			} else {
				self::award( $f, 'going', $m[1] );
			}
		} elseif ( preg_match( '#^/laminate-pro/v1/there/(\d+)#', $route, $m ) ) {
			self::award( $f, 'there', $m[1] );
		} elseif ( 0 === strpos( $route, '/laminate-pro/v1/vote' ) && empty( $d['again'] ) && ! empty( $d['key'] ) ) {
			self::award( $f, 'city', gmdate( 'Ymd' ) . $d['key'] );
		} elseif ( 0 === strpos( $route, '/laminate-pro/v1/setlist' ) && empty( $d['again'] ) ) {
			self::award( $f, 'songs', (string) absint( $req->get_param( 'show' ) ) );
		}
		if ( is_array( $d ) ) {
			$d['club']         = self::pass_data( $fan );
			$d['club']['gain'] = $d['club']['points'] - $before;
			$d['club']['was']  = self::tier( $before )[0];
			$res->set_data( $d );
		}
		return $res;
	}

	/**
	 * Note who wrote a memory, so they get points once it's approved.
	 *
	 * @param int        $id      Comment.
	 * @param WP_Comment $comment Comment.
	 */
	public static function tag_memory( $id, $comment ) {
		$fan = self::current();
		if ( $fan && LAMTDP_Fans::TYPE === $comment->comment_type ) {
			update_comment_meta( $id, '_lamtdp_fan', (int) $fan->id );
		}
	}

	/**
	 * A memory was approved (or taken down).
	 *
	 * @param string     $to      New status.
	 * @param string     $old     Old status.
	 * @param WP_Comment $comment Comment.
	 */
	public static function memory_status( $to, $old, $comment ) {
		$fan = (int) get_comment_meta( $comment->comment_ID, '_lamtdp_fan', true );
		if ( ! $fan || LAMTDP_Fans::TYPE !== $comment->comment_type ) {
			return;
		}
		if ( 'approved' === $to ) {
			self::award( $fan, 'memory', (string) $comment->comment_ID );
		} else {
			self::revoke( $fan, 'memory', (string) $comment->comment_ID );
		}
	}

	/* ---------------------------------------------------------------- Fans */

	/**
	 * What the fan pass card shows.
	 *
	 * @param object $fan Fan.
	 * @return array
	 */
	public static function pass_data( $fan ) {
		$pts               = self::points( (int) $fan->id );
		list( $i, $t, $n ) = self::tier( $pts );
		$from              = (int) $t['at'];
		return array(
			'in'     => true,
			'points' => $pts,
			'level'  => $i,
			'tier'   => $t['name'],
			'perks'  => array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $t['perks'] ) ) ) ),
			'code'   => (string) $t['code'],
			'next'   => $n ? $n['name'] : '',
			'need'   => $n ? max( 0, (int) $n['at'] - $pts ) : 0,
			'pct'    => $n ? (int) round( 100 * ( $pts - $from ) / max( 1, (int) $n['at'] - $from ) ) : 100,
			'city'   => (string) $fan->city,
		);
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-club', LAMTDP_URL . 'assets/css/club.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-club', LAMTDP_URL . 'assets/js/club.js', array(), LAMTDP_VERSION, true );
		$set  = self::settings();
		$earn = array();
		foreach ( self::kinds() as $k => $label ) {
			if ( (int) $set['pts'][ $k ] > 0 ) {
				$earn[] = array( $label, (int) $set['pts'][ $k ] );
			}
		}
		wp_localize_script(
			'lamtdp-club',
			'LAMTDP_CLUB',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'earn' => $earn,
				'i18n' => array(
					'pts'    => __( 'points', 'laminate-tour-dates-pro' ),
					/* translators: 1: points, 2: tier */
					'need'   => __( '%1$d points to %2$s', 'laminate-tour-dates-pro' ),
					'top'    => __( 'You\'re at the top tier. Thank you!', 'laminate-tour-dates-pro' ),
					'perks'  => __( 'Your perks', 'laminate-tour-dates-pro' ),
					'code'   => __( 'Your code', 'laminate-tour-dates-pro' ),
					'copy'   => __( 'Copy', 'laminate-tour-dates-pro' ),
					'copied' => __( 'Copied', 'laminate-tour-dates-pro' ),
					'earn'   => __( 'How to earn points', 'laminate-tour-dates-pro' ),
					'up'     => __( 'Level up!', 'laminate-tour-dates-pro' ),
					/* translators: %d: points */
					'plus'   => __( '+%d points', 'laminate-tour-dates-pro' ),
					'sent'   => __( 'If that email is on our list, your pass link is on its way.', 'laminate-tour-dates-pro' ),
					'failed' => __( 'That didn\'t go through. Please try again.', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * The fan pass under the tour list.
	 *
	 * @param string $html List.
	 * @param array  $atts Attributes.
	 * @return string
	 */
	public static function list_output( $html, $atts ) {
		if ( ! self::settings()['on'] || ! LAMTDP_Alerts::settings()['alerts'] || ( isset( $atts['club'] ) && 'no' === $atts['club'] ) || ( isset( $atts['when'] ) && 'past' === $atts['when'] ) || self::profile_here() ) {
			return $html;
		}
		$cls = preg_match( '/<div class="lamtd lamtd-list([^"]*)"/', $html, $m ) ? $m[1] : '';
		return LAMTDP_Look::place( $html, 'club', self::box( $cls ) );
	}

	/**
	 * On show pages, load the script so fans see the points they earn there.
	 *
	 * @param string $html Sections.
	 * @return string
	 */
	public static function single( $html ) {
		if ( self::settings()['on'] && self::current() ) {
			wp_enqueue_style( 'lamtdp-club' );
			wp_enqueue_script( 'lamtdp-club' );
		}
		return $html;
	}

	/**
	 * [laminate_fan_pass].
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::settings()['on'] && ! self::profile_here() ? self::box( ' ' . LAMTD_Settings::style_classes() ) : '';
	}

	/**
	 * Does this page show the fan profile? It already has the tier ladder and the
	 * sign-up, so the pass stays out of the way rather than showing them twice.
	 *
	 * @return bool
	 */
	public static function profile_here() {
		if ( ! class_exists( 'LAMTDP_Profile' ) || ! LAMTDP_Profile::settings()['on'] ) {
			return false;
		}
		if ( LAMTDP_Profile::$shown ) {
			return true;
		}
		$id = get_queried_object_id();
		if ( ! $id || ! is_singular() ) {
			return false;
		}
		if ( (int) LAMTDP_Profile::settings()['page'] === $id ) {
			return true;
		}
		$post = get_post( $id );
		return $post && has_shortcode( $post->post_content, 'laminate_fan_profile' );
	}

	/**
	 * The pass. The fan's own details load by script, so cached pages stay cacheable.
	 *
	 * @param string $cls Style classes.
	 * @return string
	 */
	private static function box( $cls ) {
		wp_enqueue_style( 'lamtdp-club' );
		wp_enqueue_script( 'lamtdp-club' );
		$tiers = self::settings()['tiers'];
		$names = array();
		foreach ( $tiers as $t ) {
			$names[] = array( $t['name'], (int) $t['at'] );
		}
		$out      = '<div class="lamtd lamtdp-club-wrap' . esc_attr( $cls ) . '"><section class="lamtdp-club" id="lamtdp-pass" data-lamtdp-club data-tiers="' . esc_attr( wp_json_encode( $names ) ) . '" aria-labelledby="lamtdp-club-h">';
		$out     .= '<div class="lamtdp-club__out" data-out>';
		$out     .= '<div class="lamtdp-club__intro"><p class="lamtdp-club__kick">' . esc_html__( 'Fan club', 'laminate-tour-dates-pro' ) . '</p><h2 class="lamtdp-club__h" id="lamtdp-club-h">' . esc_html( LAMTDP_Look::name( 'club', __( 'Become a super-fan', 'laminate-tour-dates-pro' ) ) ) . '</h2>';
		$profiles = class_exists( 'LAMTDP_Profile' ) && LAMTDP_Profile::settings()['on'];
		$out     .= '<p class="lamtdp-club__s">' . ( $profiles ? esc_html__( 'Join with your email, then earn points every time you say you\'re going, vote or share a memory. Higher tiers unlock presale codes, merch discounts and more. No password needed.', 'laminate-tour-dates-pro' ) : esc_html__( 'Join our tour alerts, then earn points every time you say you\'re going, vote or share a memory. Higher tiers unlock presale codes, merch discounts and more.', 'laminate-tour-dates-pro' ) ) . '</p></div>';
		$out     .= '<ol class="lamtdp-club__ladder">';
		foreach ( $tiers as $i => $t ) {
			/* translators: %d: points */
			$out .= '<li style="--i:' . (int) $i . '"><b>' . esc_html( $t['name'] ) . '</b><span>' . esc_html( $t['at'] ? sprintf( __( '%d pts', 'laminate-tour-dates-pro' ), $t['at'] ) : __( 'Join', 'laminate-tour-dates-pro' ) ) . '</span></li>';
		}
		$out .= '</ol>';
		$out .= '<div class="lamtdp-club__cta">';
		if ( class_exists( 'LAMTDP_Profile' ) && LAMTDP_Profile::settings()['on'] ) {
			// One step: an email, then a sign-in link. Using the link makes them a member.
			wp_enqueue_style( 'lamtdp-profile' );
			wp_enqueue_script( 'lamtdp-profile' );
			$out .= '<div data-lamtdp-join data-label="' . esc_attr__( 'Join the fan club', 'laminate-tour-dates-pro' ) . '"></div>';
		} elseif ( LAMTDP_Alerts::settings()['alerts_list'] ) {
			$out .= '<a class="lamtd-btn" href="#lamtdp-alerts" data-join>' . esc_html__( 'Join with tour alerts', 'laminate-tour-dates-pro' ) . '</a>';
		}
		$out .= class_exists( 'LAMTDP_Profile' ) && LAMTDP_Profile::settings()['on'] ? '' : '<details class="lamtdp-club__back"><summary>' . esc_html__( 'Already a member? Get your pass', 'laminate-tour-dates-pro' ) . '</summary><form data-link novalidate><label class="screen-reader-text" for="lamtdp-club-e">' . esc_html__( 'Email', 'laminate-tour-dates-pro' ) . '</label><input id="lamtdp-club-e" class="lamtd-input" type="email" name="email" autocomplete="email" placeholder="' . esc_attr__( 'Your email', 'laminate-tour-dates-pro' ) . '" required><button class="lamtd-btn lamtd-btn--line" type="submit">' . esc_html__( 'Email my pass', 'laminate-tour-dates-pro' ) . '</button></form><p data-link-msg role="status"></p></details>';
		$out .= '</div></div>';
		$out .= '<div class="lamtdp-club__in" data-in hidden></div>';
		$out .= '</section></div>';
		return $out;
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/pass',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'pass' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'send_pass' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * This device's fan pass.
	 *
	 * @return WP_REST_Response
	 */
	public static function pass() {
		$fan = self::current();
		$res = rest_ensure_response( $fan && self::settings()['on'] ? self::pass_data( $fan ) : array( 'in' => false ) );
		$res->header( 'Cache-Control', 'private, no-store' );
		return $res;
	}

	/**
	 * Email a fan their pass link, for another device.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send_pass( $req ) {
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'lamtdp_email', __( 'Please check your email address.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rl = 'lamtdp_rl_pass_' . substr( wp_hash( $ip ), 0, 16 );
		$n  = (int) get_transient( $rl );
		if ( $n >= 5 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before trying again.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
		$fan = LAMTDP_Alerts::fan( $email );
		// The same answer either way, so the form can't be used to check who's on the list.
		if ( $fan && 'confirmed' === $fan->status ) {
			$link = add_query_arg( 'lamtdp_pass', $fan->token, home_url( '/' ) );
			$html = LAMTDP_Alerts::render( $fan, __( 'Your fan pass', 'laminate-tour-dates-pro' ), __( 'Tap the button to open your fan pass on this device. Your points and perks come with you.', 'laminate-tour-dates-pro' ), null, array( __( 'Open my fan pass', 'laminate-tour-dates-pro' ), $link ), '', sprintf( /* translators: %s: site address */ __( 'You asked for your fan pass link on %s.', 'laminate-tour-dates-pro' ), wp_parse_url( home_url(), PHP_URL_HOST ) ) );
			LAMTDP_Alerts::mail( $fan, __( 'Your fan pass link', 'laminate-tour-dates-pro' ), $html );
		}
		return rest_ensure_response( array( 'state' => 'sent' ) );
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Tiers, points and top fans on the Fans & alerts screen.
	 */
	public static function admin_section() {
		$set = self::settings();
		global $wpdb;
		$t   = self::table();
		$top = $wpdb->get_results( "SELECT p.fan_id, SUM(p.pts) AS pts, f.email, f.city FROM {$t} p JOIN {$wpdb->prefix}lamtdp_fans f ON f.id = p.fan_id WHERE f.status = 'confirmed' GROUP BY p.fan_id, f.email, f.city ORDER BY pts DESC LIMIT 10" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		?>
		<form class="lamtdp-card lamtdp-fanset" data-lamtd-key="super" data-lamtd-tab="<?php esc_attr_e( 'Super-fans', 'laminate-tour-dates-pro' ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Super-fan tiers', 'laminate-tour-dates-pro' ); ?></h2>
			<input type="hidden" name="action" value="lamtdp_club">
			<?php wp_nonce_field( 'lamtdp_club' ); ?>
			<label><input type="checkbox" name="club[on]" value="1" <?php checked( $set['on'] ); ?>> <?php esc_html_e( 'Give fans on the list points and tiers (shown under the tour list, or anywhere with [laminate_fan_pass]). On a page with the fan profile, the profile shows them instead, so they never appear twice', 'laminate-tour-dates-pro' ); ?></label>
			<div class="lamtdp-tiers">
				<?php foreach ( $set['tiers'] as $i => $tier ) : ?>
					<div class="lamtdp-tier">
						<div class="lamtdp-tier__top">
							<label><span><?php esc_html_e( 'Tier', 'laminate-tour-dates-pro' ); ?></span><input type="text" name="club[tiers][<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $tier['name'] ); ?>"></label>
							<label><span><?php esc_html_e( 'From points', 'laminate-tour-dates-pro' ); ?></span><input type="number" min="0" name="club[tiers][<?php echo (int) $i; ?>][at]" value="<?php echo esc_attr( $tier['at'] ); ?>" <?php disabled( 0 === $i ); ?>></label>
						</div>
						<label><span><?php esc_html_e( 'Perks, one per line', 'laminate-tour-dates-pro' ); ?></span><textarea rows="4" name="club[tiers][<?php echo (int) $i; ?>][perks]"><?php echo esc_textarea( $tier['perks'] ); ?></textarea></label>
						<label><span><?php esc_html_e( 'Code shown to this tier (optional)', 'laminate-tour-dates-pro' ); ?></span><input type="text" name="club[tiers][<?php echo (int) $i; ?>][code]" value="<?php echo esc_attr( $tier['code'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. MERCH15', 'laminate-tour-dates-pro' ); ?>"></label>
					</div>
				<?php endforeach; ?>
			</div>
			<h3><?php esc_html_e( 'Points', 'laminate-tour-dates-pro' ); ?></h3>
			<div class="lamtdp-fanset__row">
				<?php foreach ( self::kinds() as $k => $label ) : ?>
					<label><?php echo esc_html( $label ); ?> <input type="number" min="0" max="500" class="small-text" name="club[pts][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $set['pts'][ $k ] ); ?>"></label>
				<?php endforeach; ?>
			</div>
			<p class="description"><?php esc_html_e( 'Fans are recognised on their device once they confirm their email, or by a pass link they can email themselves. Each show, memory or vote counts once.', 'laminate-tour-dates-pro' ); ?></p>
			<p><button class="button button-primary"><?php esc_html_e( 'Save tiers', 'laminate-tour-dates-pro' ); ?></button></p>
			<?php if ( $top ) : ?>
				<h3><?php esc_html_e( 'Top fans', 'laminate-tour-dates-pro' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Fan', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'City', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Points', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Tier', 'laminate-tour-dates-pro' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $top as $row ) : ?>
						<tr><td><?php echo esc_html( $row->email ); ?></td><td><?php echo esc_html( $row->city ); ?></td><td><?php echo esc_html( (int) $row->pts ); ?></td><td><?php echo esc_html( self::tier( (int) $row->pts )[1]['name'] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Fans who have reached a tier.
	 *
	 * @param int $i Tier number.
	 * @return int[] Fan IDs.
	 */
	public static function above( $i ) {
		global $wpdb;
		$tiers = self::settings()['tiers'];
		$t     = self::table();
		return isset( $tiers[ $i ] ) ? array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT fan_id FROM {$t} GROUP BY fan_id HAVING SUM(pts) >= %d", (int) $tiers[ $i ]['at'] ) ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Save tiers and points.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_club' );
		$in    = isset( $_POST['club'] ) && is_array( $_POST['club'] ) ? wp_unslash( $_POST['club'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
		$tiers = array();
		foreach ( self::default_tiers() as $i => $d ) {
			$t       = isset( $in['tiers'][ $i ] ) && is_array( $in['tiers'][ $i ] ) ? $in['tiers'][ $i ] : array();
			$name    = isset( $t['name'] ) ? sanitize_text_field( $t['name'] ) : '';
			$tiers[] = array(
				'name'  => '' !== $name ? $name : $d['name'],
				'at'    => 0 === $i ? 0 : ( isset( $t['at'] ) ? absint( $t['at'] ) : $d['at'] ),
				'perks' => isset( $t['perks'] ) ? sanitize_textarea_field( $t['perks'] ) : '',
				'code'  => isset( $t['code'] ) ? sanitize_text_field( $t['code'] ) : '',
			);
		}
		// Tiers climb in order.
		for ( $i = 1, $n = count( $tiers ); $i < $n; $i++ ) {
			$tiers[ $i ]['at'] = max( $tiers[ $i ]['at'], $tiers[ $i - 1 ]['at'] + 1 );
		}
		$pts = array();
		foreach ( self::default_points() as $k => $v ) {
			$pts[ $k ] = isset( $in['pts'][ $k ] ) ? min( 500, absint( $in['pts'][ $k ] ) ) : $v;
		}
		$all         = get_option( LAMTDP_Map::OPTION, array() );
		$all         = is_array( $all ) ? $all : array();
		$all['club'] = array(
			'on'    => empty( $in['on'] ) ? 0 : 1,
			'tiers' => $tiers,
			'pts'   => $pts,
		);
		update_option( LAMTDP_Map::OPTION, $all );
		wp_safe_redirect( add_query_arg( 'done', 'settings', wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}
}
