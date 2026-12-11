<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Squad up: a fan starts a private group for a show and sends friends the link.
 * The group page shows who's in and who has tickets, and has its own chat.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Squads.
 */
class GOBOTDP_Squads {

	const DB_VER = 1;
	const OPTION = 'gobotdp_squads';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_shortcode( 'gobo_squads', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 32 );
		add_action( 'admin_post_gobotdp_squads', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'room_shell' ) );
		if ( class_exists( 'GOBOTDP_Sections' ) ) {
			GOBOTDP_Sections::add( 'squad', __( 'Squad up: groups and chat for friends going together (Pro)', 'gobo-tour-dates-pro' ), array( __CLASS__, 'section' ), 'end', 4 );
		}
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $o ) ? $o : array(),
			array(
				'on'    => 1,
				'max'   => 20,
				'block' => '',
				'page'  => 0,
			)
		);
	}

	/**
	 * Table names.
	 *
	 * @return array
	 */
	private static function t() {
		global $wpdb;
		return array(
			'sq'  => $wpdb->prefix . 'gobotdp_squads',
			'pp'  => $wpdb->prefix . 'gobotdp_squad_people',
			'msg' => $wpdb->prefix . 'gobotdp_squad_msgs',
		);
	}

	/**
	 * Create the tables.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'gobotdp_squads_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::t();
		$c = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t['sq']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				show_id bigint(20) unsigned NOT NULL,
				code varchar(12) NOT NULL,
				name varchar(60) NOT NULL,
				created datetime NOT NULL,
				active datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code),
				KEY show_id (show_id)
			) {$c};"
		);
		dbDelta(
			"CREATE TABLE {$t['pp']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				squad_id bigint(20) unsigned NOT NULL,
				name varchar(40) NOT NULL,
				token char(64) NOT NULL,
				hue smallint(5) unsigned NOT NULL DEFAULT 0,
				tickets tinyint(1) NOT NULL DEFAULT 0,
				owner tinyint(1) NOT NULL DEFAULT 0,
				joined datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY squad_id (squad_id),
				KEY token (token)
			) {$c};"
		);
		dbDelta(
			"CREATE TABLE {$t['msg']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				squad_id bigint(20) unsigned NOT NULL,
				person_id bigint(20) unsigned NOT NULL,
				body text NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'ok',
				flags smallint(5) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY squad_msg (squad_id, id)
			) {$c};"
		);
		update_option( 'gobotdp_squads_db', self::DB_VER );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'gobotdp-squad', GOBOTDP_URL . 'assets/css/squads.css', array( 'gobotd' ), GOBOTDP_VERSION );
		wp_register_script( 'gobotdp-squad', GOBOTDP_URL . 'assets/js/squads.js', array(), GOBOTDP_VERSION, true );
		wp_localize_script(
			'gobotdp-squad',
			'GOBOTDP_SQUAD',
			array(
				'rest' => esc_url_raw( rest_url( 'gobo-pro/v1/' ) ),
				'max'  => (int) self::settings()['max'],
				'i18n' => array(
					'you'      => __( 'You', 'gobo-tour-dates-pro' ),
					'owner'    => __( 'Started the squad', 'gobo-tour-dates-pro' ),
					'tickets'  => __( 'Got tickets', 'gobo-tour-dates-pro' ),
					'noTix'    => __( 'No tickets yet', 'gobo-tour-dates-pro' ),
					'iHave'    => __( 'I\'ve got my ticket', 'gobo-tour-dates-pro' ),
					/* translators: 1: people, 2: with tickets */
					'count'    => __( '%1$s going · %2$s with tickets', 'gobo-tour-dates-pro' ),
					'invite'   => __( 'Invite friends', 'gobo-tour-dates-pro' ),
					'copied'   => __( 'Invite link copied', 'gobo-tour-dates-pro' ),
					/* translators: %s: squad name */
					'shareMsg' => __( 'Join my squad for %s', 'gobo-tour-dates-pro' ),
					'say'      => __( 'Say something to the squad…', 'gobo-tour-dates-pro' ),
					'send'     => __( 'Send', 'gobo-tour-dates-pro' ),
					'empty'    => __( 'No messages yet. Sort out where to meet, who\'s driving, what to wear.', 'gobo-tour-dates-pro' ),
					/* translators: %s: squad name */
					'joinT'    => __( 'You\'re invited to %s', 'gobo-tour-dates-pro' ),
					'joinB'    => __( 'Add your name to join the squad and the chat.', 'gobo-tour-dates-pro' ),
					'yourName' => __( 'Your name', 'gobo-tour-dates-pro' ),
					'join'     => __( 'Join the squad', 'gobo-tour-dates-pro' ),
					'leave'    => __( 'Leave squad', 'gobo-tour-dates-pro' ),
					'report'   => __( 'Report', 'gobo-tour-dates-pro' ),
					'reported' => __( 'Thanks, the band will take a look.', 'gobo-tour-dates-pro' ),
					'held'     => __( 'Your message is waiting for the band to check it.', 'gobo-tour-dates-pro' ),
					'gone'     => __( 'This squad has closed.', 'gobo-tour-dates-pro' ),
					'full'     => __( 'This squad is full.', 'gobo-tour-dates-pro' ),
					'failed'   => __( 'That didn\'t work. Please try again.', 'gobo-tour-dates-pro' ),
					'close'    => __( 'Close', 'gobo-tour-dates-pro' ),
					'now'      => __( 'now', 'gobo-tour-dates-pro' ),
					/* translators: %d: number of minutes (short) */
					'min'      => __( '%dm', 'gobo-tour-dates-pro' ),
					/* translators: %d: number of hours (short) */
					'hr'       => __( '%dh', 'gobo-tour-dates-pro' ),
					/* translators: %d: number of days (short) */
					'day'      => __( '%dd', 'gobo-tour-dates-pro' ),
					'open'     => __( 'Open', 'gobo-tour-dates-pro' ),
					'toGo'     => __( 'to go', 'gobo-tour-dates-pro' ),
					'sure'     => __( 'Tap again to leave', 'gobo-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * The page's address, if the artist made one.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) self::settings()['page'];
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * The squad room lives once per page, filled in by the script.
	 */
	public static function room_shell() {
		if ( wp_script_is( 'gobotdp-squad', 'enqueued' ) ) {
			echo '<div class="gobotd gobotdp-sq-layer ' . esc_attr( GOBOTD_Settings::style_classes() ) . '" data-gobotdp-squad-layer></div>';
		}
	}

	/**
	 * The start-a-squad card.
	 *
	 * @param array $s      Show.
	 * @param bool  $picker Offer a show picker instead of a fixed show.
	 * @return string
	 */
	private static function starter( $s, $picker = false ) {
		$city = $s ? $s['city'] : '';
		/* translators: %s: city */
		$def = $city ? sprintf( __( '%s crew', 'gobo-tour-dates-pro' ), $city ) : '';
		$o   = '<form class="gobotdp-sq__start" data-sq-start hidden>';
		if ( $picker ) {
			$o .= '<label><span>' . esc_html__( 'Show', 'gobo-tour-dates-pro' ) . '</span><select name="show" required>';
			foreach ( self::upcoming() as $x ) {
				/* translators: %s: city */
				$o .= '<option value="' . (int) $x['id'] . '" data-crew="' . esc_attr( sprintf( __( '%s crew', 'gobo-tour-dates-pro' ), $x['city'] ) ) . '">' . esc_html( wp_date( 'j M', strtotime( $x['date'] . ' 12:00' ) ) . ' · ' . $x['city'] . ' · ' . $x['title'] ) . '</option>';
			}
			$o .= '</select></label>';
		} else {
			$o .= '<input type="hidden" name="show" value="' . (int) $s['id'] . '">';
		}
		$o .= '<div class="gobotdp-sq__two"><label><span>' . esc_html__( 'Squad name', 'gobo-tour-dates-pro' ) . '</span><input name="name" maxlength="40" required value="' . esc_attr( $def ) . '" data-sq-crew></label>';
		$o .= '<label><span>' . esc_html__( 'Your name', 'gobo-tour-dates-pro' ) . '</span><input name="you" maxlength="30" autocomplete="given-name" required></label></div>';
		$o .= '<input type="text" name="website" class="gobotdp-hp" tabindex="-1" autocomplete="off" aria-hidden="true">';
		$o .= '<p class="gobotdp-sq__fine">' . esc_html__( 'Only people with the link can see the squad. Be kind: the band can remove messages.', 'gobo-tour-dates-pro' ) . '</p>';
		$o .= '<button type="submit" class="gobotd-btn">' . esc_html__( 'Start the squad', 'gobo-tour-dates-pro' ) . '</button><p class="gobotdp-sq__msg" role="status"></p></form>';
		return $o;
	}

	/**
	 * Upcoming shows for the picker.
	 *
	 * @return array
	 */
	private static function upcoming() {
		$ids = get_posts(
			array(
				'post_type'      => GOBOTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_gobotd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_gobotd_date',
						'value'   => GOBOTD_Show::today(),
						'compare' => '>=',
					),
				),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$s = GOBOTD_Show::get( $id );
			if ( 'cancelled' !== $s['status'] && ( ! $s['secret'] || GOBOTD_Show::unlocked() ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/**
	 * How many squads a show has, for a little social proof.
	 *
	 * @param int $show Show.
	 * @return int
	 */
	private static function count_for( $show ) {
		global $wpdb;
		$t = self::t();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['sq']} WHERE show_id = %d", $show ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Show page section.
	 *
	 * @param string $html Unused.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		if ( ! self::settings()['on'] || $s['past'] || 'cancelled' === $s['status'] ) {
			return '';
		}
		wp_enqueue_style( 'gobotdp-squad' );
		wp_enqueue_script( 'gobotdp-squad' );
		$n  = self::count_for( $s['id'] );
		$o  = '<section class="gobotdp-sq" data-gobotdp-squad data-show="' . (int) $s['id'] . '" aria-labelledby="gobotdp-sq-' . (int) $s['id'] . '">';
		$o .= '<div class="gobotdp-sq__card"><div class="gobotdp-sq__faces" aria-hidden="true"><i style="--h:12"></i><i style="--h:200"></i><i style="--h:280"></i><i class="is-plus">+</i></div>';
		$o .= '<div class="gobotdp-sq__copy"><h2 class="gobotdp-sq__h" id="gobotdp-sq-' . (int) $s['id'] . '">' . esc_html__( 'Squad up', 'gobo-tour-dates-pro' ) . '</h2>';
		$o .= '<p class="gobotdp-sq__lede">' . esc_html__( 'Going with friends? Start a squad for this show: one link for everyone, a group chat, and a list of who\'s in and who has tickets.', 'gobo-tour-dates-pro' ) . '</p>';
		if ( $n > 1 ) {
			/* translators: %d: squads */
			$o .= '<p class="gobotdp-sq__proof">' . esc_html( sprintf( __( '%d squads already going to this show', 'gobo-tour-dates-pro' ), $n ) ) . '</p>';
		}
		$o .= '<div class="gobotdp-sq__mine" data-sq-mine hidden></div>';
		$o .= '<button type="button" class="gobotd-btn" data-sq-new aria-expanded="false">' . esc_html__( 'Start a squad', 'gobo-tour-dates-pro' ) . '</button>';
		$o .= self::starter( $s ) . '</div></div></section>';
		return $o;
	}

	/**
	 * [gobo_squads]: the fan's squads, and start one for any show.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'style' => '',
				'title' => __( 'Squad up', 'gobo-tour-dates-pro' ),
			),
			$atts,
			'gobo_squads'
		);
		if ( ! self::settings()['on'] ) {
			return '';
		}
		return GOBOTD_Styles::wrap(
			$atts['style'],
			function () use ( $atts ) {
				GOBOTD_Render::enqueue();
				wp_enqueue_style( 'gobotdp-squad' );
				wp_enqueue_script( 'gobotdp-squad' );
				$o  = '<div class="gobotd gobotdp-sq gobotdp-sq--page ' . esc_attr( GOBOTD_Settings::style_classes() ) . '" data-gobotdp-squad>';
				$o .= '<header class="gobotdp-sq__head"><h2 class="gobotdp-sq__title">' . esc_html( sanitize_text_field( $atts['title'] ) ) . '</h2>';
				$o .= '<p class="gobotdp-sq__lede">' . esc_html__( 'Get your friends together for a show. Start a squad, send everyone the link, and plan the night in the squad chat.', 'gobo-tour-dates-pro' ) . '</p></header>';
				$o .= '<div class="gobotdp-sq__steps"><div><b>1</b><span>' . esc_html__( 'Pick a show and name your squad', 'gobo-tour-dates-pro' ) . '</span></div><div><b>2</b><span>' . esc_html__( 'Send friends the invite link', 'gobo-tour-dates-pro' ) . '</span></div><div><b>3</b><span>' . esc_html__( 'Chat, tick off tickets, meet up', 'gobo-tour-dates-pro' ) . '</span></div></div>';
				$o .= '<div class="gobotdp-sq__mine" data-sq-mine hidden></div>';
				$o .= '<div class="gobotdp-sq__card is-page"><button type="button" class="gobotd-btn" data-sq-new aria-expanded="false">' . esc_html__( 'Start a squad', 'gobo-tour-dates-pro' ) . '</button>' . self::starter( null, true ) . '</div>';
				return $o . '</div>';
			}
		);
	}

	/* ------------------------------------------------------------------ REST */

	/**
	 * Routes.
	 */
	public static function routes() {
		$open = '__return_true';
		register_rest_route(
			'gobo-pro/v1',
			'/squads',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => $open,
			)
		);
		register_rest_route(
			'gobo-pro/v1',
			'/squads/(?P<code>[a-z0-9]{6,12})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => $open,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'act' ),
					'permission_callback' => $open,
				),
			)
		);
	}

	/**
	 * Slow down one address.
	 *
	 * @param string $what Bucket.
	 * @param int    $max  Per hour.
	 * @return bool Allowed.
	 */
	private static function allow( $what, $max ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'gobotdp_rl_sq_' . $what . '_' . substr( wp_hash( $ip ), 0, 14 );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Clean a name.
	 *
	 * @param string $v   Value.
	 * @param int    $max Length.
	 * @return string
	 */
	private static function clean( $v, $max ) {
		$v = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/**
	 * Add a person; returns [ id, token ].
	 *
	 * @param int    $squad Squad.
	 * @param string $name  Name.
	 * @param bool   $owner Started it.
	 * @return array
	 */
	private static function add_person( $squad, $name, $owner ) {
		global $wpdb;
		$t     = self::t();
		$token = wp_generate_password( 40, false );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t['pp'],
			array(
				'squad_id' => $squad,
				'name'     => $name,
				'token'    => hash( 'sha256', $token ),
				'hue'      => random_int( 0, 359 ),
				'owner'    => $owner ? 1 : 0,
				'joined'   => current_time( 'mysql', true ),
			)
		);
		return array( (int) $wpdb->insert_id, $token );
	}

	/**
	 * Start a squad.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( $req ) {
		global $wpdb;
		if ( ! self::settings()['on'] ) {
			return new WP_Error( 'gobotdp_off', __( 'Squads are switched off.', 'gobo-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return new WP_Error( 'gobotdp_failed', __( 'That didn\'t work. Please try again.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$show = absint( $req->get_param( 'show' ) );
		$name = self::clean( $req->get_param( 'name' ), 40 );
		$you  = self::clean( $req->get_param( 'you' ), 30 );
		if ( GOBOTD_Post_Types::SHOW !== get_post_type( $show ) || '' === $name || '' === $you ) {
			return new WP_Error( 'gobotdp_fields', __( 'Please name your squad and add your name.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( ! self::allow( 'new', 6 ) ) {
			return new WP_Error( 'gobotdp_slow_down', __( 'Please wait a few minutes.', 'gobo-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		$t    = self::t();
		$now  = current_time( 'mysql', true );
		$code = '';
		for ( $i = 0; $i < 5 && ! $code; $i++ ) {
			$try = strtolower( wp_generate_password( 8, false ) );
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['sq']} WHERE code = %s", $try ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				$code = $try;
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t['sq'],
			array(
				'show_id' => $show,
				'code'    => $code,
				'name'    => $name,
				'created' => $now,
				'active'  => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		$sid             = (int) $wpdb->insert_id;
		list( , $token ) = self::add_person( $sid, $you, true );
		if ( class_exists( 'GOBOTDP_Profile' ) ) {
			GOBOTDP_Profile::squad_joined( $code, $token );
		}
		return rest_ensure_response(
			array(
				'code'  => $code,
				'token' => $token,
				'url'   => self::link( $show, $code ),
			)
		);
	}

	/**
	 * The invite link: the show page with ?squad=.
	 *
	 * @param int    $show Show.
	 * @param string $code Code.
	 * @return string
	 */
	public static function link( $show, $code ) {
		return add_query_arg( 'squad', $code, get_permalink( $show ) );
	}

	/**
	 * A squad as a fan profile lists it, if the token is one of its people.
	 *
	 * @param string $code  Code.
	 * @param string $token The person's private token.
	 * @return array|null
	 */
	public static function summary( $code, $token ) {
		global $wpdb;
		$sq = self::squad( $code );
		if ( ! $sq || ! self::settings()['on'] ) {
			return null;
		}
		$me = self::me( $sq, $token );
		$s  = $me ? GOBOTD_Show::get( $sq->show_id ) : null;
		if ( ! $s ) {
			return null;
		}
		$t     = self::t();
		$faces = $wpdb->get_results( $wpdb->prepare( "SELECT name, hue FROM {$t['pp']} WHERE squad_id = %d ORDER BY owner DESC, id LIMIT 4", $sq->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$n     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['pp']} WHERE squad_id = %d", $sq->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return array(
			'code'  => $sq->code,
			'name'  => $sq->name,
			'url'   => self::link( $sq->show_id, $sq->code ),
			'show'  => $s['title'],
			'city'  => $s['city'],
			'when'  => wp_date( 'D j M', strtotime( $s['date'] . ' 12:00' ) ),
			'ts'    => GOBOTD_Show::ts( $s['date'], $s['doors'] ? $s['doors'] : $s['time'] ),
			'count' => $n,
			'faces' => array_map(
				function ( $p ) {
					return array(
						'name' => $p->name,
						'hue'  => (int) $p->hue,
					);
				},
				$faces ? $faces : array()
			),
			'tix'   => (bool) $me->tickets,
		);
	}

	/**
	 * Squad by code.
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	private static function squad( $code ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['sq']} WHERE code = %s", sanitize_key( $code ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The person a token belongs to, in this squad.
	 *
	 * @param object $sq    Squad.
	 * @param string $token Token.
	 * @return object|null
	 */
	private static function me( $sq, $token ) {
		global $wpdb;
		if ( ! $token ) {
			return null;
		}
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['pp']} WHERE squad_id = %d AND token = %s", $sq->id, hash( 'sha256', (string) $token ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Read a squad: show, people and recent messages. Anyone with the link sees who is
	 * in; only members see the chat.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function read( $req ) {
		global $wpdb;
		$sq = self::squad( $req['code'] );
		if ( ! $sq || ! self::settings()['on'] ) {
			return new WP_Error( 'gobotdp_gone', __( 'This squad has closed.', 'gobo-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$t      = self::t();
		$me     = self::me( $sq, $req->get_header( 'x-gobo-squad' ) ? $req->get_header( 'x-gobo-squad' ) : $req->get_param( 'token' ) );
		$s      = GOBOTD_Show::get( $sq->show_id );
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT id, name, hue, tickets, owner FROM {$t['pp']} WHERE squad_id = %d ORDER BY owner DESC, id", $sq->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$out    = array(
			'code'   => $sq->code,
			'name'   => $sq->name,
			'url'    => self::link( $sq->show_id, $sq->code ),
			'show'   => array(
				'id'    => (int) $s['id'],
				'title' => $s['title'],
				'city'  => $s['city'],
				'date'  => wp_date( 'D j M Y', strtotime( $s['date'] . ' 12:00' ) ),
				'url'   => $s['url'],
				'ts'    => GOBOTD_Show::ts( $s['date'], $s['doors'] ? $s['doors'] : $s['time'] ),
			),
			'people' => array_map(
				function ( $p ) use ( $me ) {
					return array(
						'id'      => (int) $p->id,
						'name'    => $p->name,
						'hue'     => (int) $p->hue,
						'tickets' => (bool) $p->tickets,
						'owner'   => (bool) $p->owner,
						'you'     => $me && (int) $me->id === (int) $p->id,
					);
				},
				$people ? $people : array()
			),
			'me'     => $me ? (int) $me->id : 0,
			'msgs'   => array(),
			'full'   => count( (array) $people ) >= (int) self::settings()['max'],
		);
		if ( $me ) {
			$after = absint( $req->get_param( 'after' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.person_id, m.body, m.created, m.status FROM {$t['msg']} m WHERE m.squad_id = %d AND m.id > %d AND ( m.status = 'ok' OR m.person_id = %d ) ORDER BY m.id DESC LIMIT 80", $sq->id, $after, $me->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			foreach ( array_reverse( $rows ? $rows : array() ) as $m ) {
				$out['msgs'][] = array(
					'id'   => (int) $m->id,
					'who'  => (int) $m->person_id,
					'body' => $m->body,
					'at'   => strtotime( $m->created . ' UTC' ),
					'held' => 'ok' !== $m->status,
				);
			}
		}
		$res = rest_ensure_response( $out );
		// Page caches (SiteGround, Varnish, etc.) must not keep a squad: it changes with every message and join.
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		return $res;
	}

	/**
	 * Join, post a message, tick tickets, report, leave.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function act( $req ) {
		global $wpdb;
		$sq = self::squad( $req['code'] );
		if ( ! $sq || ! self::settings()['on'] ) {
			return new WP_Error( 'gobotdp_gone', __( 'This squad has closed.', 'gobo-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$t   = self::t();
		$do  = sanitize_key( (string) $req->get_param( 'do' ) );
		$me  = self::me( $sq, $req->get_header( 'x-gobo-squad' ) ? $req->get_header( 'x-gobo-squad' ) : $req->get_param( 'token' ) );
		$now = current_time( 'mysql', true );
		if ( 'join' === $do ) {
			if ( $me ) {
				if ( class_exists( 'GOBOTDP_Profile' ) ) {
					GOBOTDP_Profile::squad_joined( $sq->code, (string) ( $req->get_header( 'x-gobo-squad' ) ? $req->get_header( 'x-gobo-squad' ) : $req->get_param( 'token' ) ) );
				}
				return rest_ensure_response( array( 'ok' => true ) );
			}
			$name = self::clean( $req->get_param( 'name' ), 30 );
			if ( '' === $name ) {
				return new WP_Error( 'gobotdp_fields', __( 'Please add your name.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
			}
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['pp']} WHERE squad_id = %d", $sq->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			if ( $n >= (int) self::settings()['max'] ) {
				return new WP_Error( 'gobotdp_full', __( 'This squad is full.', 'gobo-tour-dates-pro' ), array( 'status' => 403 ) );
			}
			if ( ! self::allow( 'join', 20 ) ) {
				return new WP_Error( 'gobotdp_slow_down', __( 'Please wait a few minutes.', 'gobo-tour-dates-pro' ), array( 'status' => 429 ) );
			}
			list( , $token ) = self::add_person( $sq->id, $name, false );
			$wpdb->update( $t['sq'], array( 'active' => $now ), array( 'id' => $sq->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( class_exists( 'GOBOTDP_Profile' ) ) {
				GOBOTDP_Profile::squad_joined( $sq->code, $token );
			}
			return rest_ensure_response( array( 'token' => $token ) );
		}
		if ( ! $me ) {
			return new WP_Error( 'gobotdp_member', __( 'Join the squad first.', 'gobo-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( 'say' === $do ) {
			$body = trim( sanitize_textarea_field( (string) $req->get_param( 'body' ) ) );
			$body = function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 500 ) : substr( $body, 0, 500 );
			if ( '' === $body ) {
				return new WP_Error( 'gobotdp_fields', __( 'Write something first.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
			}
			if ( ! self::allow( 'say', 120 ) ) {
				return new WP_Error( 'gobotdp_slow_down', __( 'Slow down a little.', 'gobo-tour-dates-pro' ), array( 'status' => 429 ) );
			}
			$held = self::blocked( $body );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t['msg'],
				array(
					'squad_id'  => $sq->id,
					'person_id' => $me->id,
					'body'      => $body,
					'status'    => $held ? 'held' : 'ok',
					'created'   => $now,
				)
			);
			$wpdb->update( $t['sq'], array( 'active' => $now ), array( 'id' => $sq->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return rest_ensure_response(
				array(
					'id'   => (int) $wpdb->insert_id,
					'held' => $held,
				)
			);
		}
		if ( 'tickets' === $do ) {
			$wpdb->update( $t['pp'], array( 'tickets' => $req->get_param( 'on' ) ? 1 : 0 ), array( 'id' => $me->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( 'report' === $do ) {
			$mid = absint( $req->get_param( 'msg' ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t['msg']} SET flags = flags + 1, status = IF(flags + 1 >= 2, 'held', status) WHERE id = %d AND squad_id = %d", $mid, $sq->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( 'leave' === $do ) {
			$wpdb->delete( $t['pp'], array( 'id' => $me->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( class_exists( 'GOBOTDP_Profile' ) ) {
				GOBOTDP_Profile::squad_left( $sq->code );
			}
			return rest_ensure_response( array( 'ok' => true ) );
		}
		return new WP_Error( 'gobotdp_what', __( 'That didn\'t work. Please try again.', 'gobo-tour-dates-pro' ), array( 'status' => 400 ) );
	}

	/**
	 * Hold a message for the band to check if it has a blocked word or a link.
	 *
	 * @param string $body Message.
	 * @return bool
	 */
	private static function blocked( $body ) {
		if ( preg_match( '#https?://|www\.#i', $body ) ) {
			return true;
		}
		$words = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) self::settings()['block'] ) ) );
		foreach ( $words as $w ) {
			if ( '' !== $w && false !== stripos( $body, $w ) ) {
				return true;
			}
		}
		return function_exists( 'wp_check_comment_disallowed_list' ) && wp_check_comment_disallowed_list( '', '', '', $body, '', '' );
	}

	/* ------------------------------------------------------------------ Admin */

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW, __( 'Squads', 'gobo-tour-dates-pro' ), __( 'Squads', 'gobo-tour-dates-pro' ), 'moderate_comments', 'gobotdp-squads', array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin files.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false !== strpos( $hook, 'gobotdp-squads' ) ) {
			wp_enqueue_style( 'gobotdp-squad-admin', GOBOTDP_URL . 'assets/css/squads.css', array(), GOBOTDP_VERSION );
		}
	}

	/**
	 * Admin URL.
	 *
	 * @param array $a Query.
	 * @return string
	 */
	private static function url( $a = array() ) {
		return add_query_arg( $a, admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&page=gobotdp-squads' ) );
	}

	/**
	 * Admin screen: held messages first, then squads, then settings.
	 */
	public static function page() {
		global $wpdb;
		$t    = self::t();
		$set  = self::settings();
		$view = isset( $_GET['squad'] ) ? absint( $_GET['squad'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		echo '<div class="wrap gobotdp-sqa"><h1>' . esc_html__( 'Squads', 'gobo-tour-dates-pro' ) . '</h1>';
		echo '<p class="gobotdp-sqa__lede">' . esc_html__( 'Fans start squads for a show and chat with the friends they invite. Squads are private to people with the link. Messages with links, blocked words or two reports wait here for you.', 'gobo-tour-dates-pro' ) . '</p>';
		$form = function ( $act, $label, $extra = '', $cls = 'button button-small' ) {
			$o  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gobotdp-sqa__inline"><input type="hidden" name="action" value="gobotdp_squads"><input type="hidden" name="do" value="' . esc_attr( $act ) . '">' . $extra;
			$o .= wp_nonce_field( 'gobotdp_squads', '_wpnonce', true, false );
			return $o . '<button class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</button></form>';
		};
		$held = $wpdb->get_results( "SELECT m.*, p.name AS who, s.name AS squad FROM {$t['msg']} m JOIN {$t['pp']} p ON p.id = m.person_id JOIN {$t['sq']} s ON s.id = m.squad_id WHERE m.status = 'held' ORDER BY m.id DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		/* translators: %d: messages */
		echo '<div class="gobotdp-sqa__card"><h2>' . esc_html( sprintf( __( 'Waiting for you (%d)', 'gobo-tour-dates-pro' ), count( (array) $held ) ) ) . '</h2>';
		if ( ! $held ) {
			echo '<p>' . esc_html__( 'Nothing to check.', 'gobo-tour-dates-pro' ) . '</p>';
		}
		foreach ( (array) $held as $m ) {
			$id = '<input type="hidden" name="msg" value="' . (int) $m->id . '">';
			echo '<div class="gobotdp-sqa__msg"><p><b>' . esc_html( $m->who ) . '</b> ' . esc_html__( 'in', 'gobo-tour-dates-pro' ) . ' ' . esc_html( $m->squad ) . '</p><p>' . esc_html( $m->body ) . '</p>' . $form( 'allow', __( 'Allow', 'gobo-tour-dates-pro' ), $id ) . $form( 'remove', __( 'Remove', 'gobo-tour-dates-pro' ), $id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		echo '</div>';
		if ( $view ) {
			$sq   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['sq']} WHERE id = %d", $view ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$msgs = $sq ? $wpdb->get_results( $wpdb->prepare( "SELECT m.*, p.name AS who FROM {$t['msg']} m LEFT JOIN {$t['pp']} p ON p.id = m.person_id WHERE m.squad_id = %d ORDER BY m.id DESC LIMIT 200", $view ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			if ( $sq ) {
				echo '<div class="gobotdp-sqa__card"><p><a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'All squads', 'gobo-tour-dates-pro' ) . '</a></p><h2>' . esc_html( $sq->name ) . '</h2>';
				foreach ( $msgs as $m ) {
					echo '<div class="gobotdp-sqa__msg is-' . esc_attr( $m->status ) . '"><p><b>' . esc_html( $m->who ? $m->who : __( 'Left the squad', 'gobo-tour-dates-pro' ) ) . '</b> <span>' . esc_html( $m->created ) . '</span></p><p>' . esc_html( $m->body ) . '</p>' . $form( 'remove', __( 'Remove', 'gobo-tour-dates-pro' ), '<input type="hidden" name="msg" value="' . (int) $m->id . '">' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				}
				echo $form( 'close', __( 'Close this squad', 'gobo-tour-dates-pro' ), '<input type="hidden" name="squad" value="' . (int) $sq->id . '">', 'button button-link-delete' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
		}
		$rows = $wpdb->get_results( "SELECT s.*, (SELECT COUNT(*) FROM {$t['pp']} p WHERE p.squad_id = s.id) AS people, (SELECT COUNT(*) FROM {$t['msg']} m WHERE m.squad_id = s.id) AS msgs FROM {$t['sq']} s ORDER BY s.active DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		echo '<div class="gobotdp-sqa__card"><h2>' . esc_html__( 'Squads', 'gobo-tour-dates-pro' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Squad', 'gobo-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Show', 'gobo-tour-dates-pro' ) . '</th><th>' . esc_html__( 'People', 'gobo-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Messages', 'gobo-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Last active', 'gobo-tour-dates-pro' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No squads yet.', 'gobo-tour-dates-pro' ) . '</td></tr>';
		}
		foreach ( (array) $rows as $r ) {
			echo '<tr><td><a href="' . esc_url( self::url( array( 'squad' => $r->id ) ) ) . '"><b>' . esc_html( $r->name ) . '</b></a></td><td>' . esc_html( get_the_title( $r->show_id ) ) . '</td><td>' . (int) $r->people . '</td><td>' . (int) $r->msgs . '</td><td>' . esc_html( human_time_diff( strtotime( $r->active . ' UTC' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gobotdp-sqa__card"><input type="hidden" name="action" value="gobotdp_squads"><input type="hidden" name="do" value="settings">';
		wp_nonce_field( 'gobotdp_squads' );
		echo '<h2>' . esc_html__( 'Settings', 'gobo-tour-dates-pro' ) . '</h2><p><label><input type="checkbox" name="on" value="1" ' . checked( $set['on'], 1, false ) . '> ' . esc_html__( 'Fans can start squads', 'gobo-tour-dates-pro' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Most people in a squad', 'gobo-tour-dates-pro' ) . ' <input type="number" min="2" max="100" class="small-text" name="max" value="' . (int) $set['max'] . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Hold messages with these words (one per line or comma separated)', 'gobo-tour-dates-pro' ) . '<br><textarea name="block" rows="3" class="large-text">' . esc_textarea( $set['block'] ) . '</textarea></label></p>';
		$page = self::page_url();
		echo '<p>' . ( $page ? esc_html__( 'Your squads page:', 'gobo-tour-dates-pro' ) . ' <a href="' . esc_url( $page ) . '" target="_blank">' . esc_html( $page ) . '</a>' : '<button type="submit" name="make_page" value="1" class="button">' . esc_html__( 'Create the Squad up page', 'gobo-tour-dates-pro' ) . '</button> <span class="description">' . esc_html__( 'Or put [gobo_squads] on any page.', 'gobo-tour-dates-pro' ) . '</span>' ) . '</p>';
		submit_button( __( 'Save settings', 'gobo-tour-dates-pro' ) );
		echo '</form></div>';
	}

	/**
	 * Moderation and settings.
	 */
	public static function handle() {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates-pro' ) );
		}
		check_admin_referer( 'gobotdp_squads' );
		global $wpdb;
		$t   = self::t();
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = isset( $_POST['msg'] ) ? absint( $_POST['msg'] ) : 0;
		if ( 'allow' === $do && $msg ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t['msg'],
				array(
					'status' => 'ok',
					'flags'  => 0,
				),
				array( 'id' => $msg )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'remove' === $do && $msg ) {
			$wpdb->update( $t['msg'], array( 'status' => 'removed' ), array( 'id' => $msg ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'close' === $do && ! empty( $_POST['squad'] ) ) {
			$id = absint( $_POST['squad'] );
			$wpdb->delete( $t['msg'], array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t['pp'], array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t['sq'], array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'settings' === $do ) {
			$set          = self::settings();
			$set['on']    = empty( $_POST['on'] ) ? 0 : 1;
			$set['max']   = isset( $_POST['max'] ) ? max( 2, min( 100, absint( $_POST['max'] ) ) ) : 20;
			$set['block'] = isset( $_POST['block'] ) ? sanitize_textarea_field( wp_unslash( $_POST['block'] ) ) : '';
			if ( ! empty( $_POST['make_page'] ) && ! self::page_url() ) {
				$pid = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => __( 'Squad up', 'gobo-tour-dates-pro' ),
						'post_content' => '<!-- wp:shortcode -->[gobo_squads]<!-- /wp:shortcode -->',
					)
				);
				if ( $pid && ! is_wp_error( $pid ) ) {
					$set['page'] = (int) $pid;
				}
			}
			update_option( self::OPTION, $set );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url() );
		exit;
	}
}
