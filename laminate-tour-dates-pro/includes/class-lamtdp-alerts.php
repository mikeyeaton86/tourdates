<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Tour alerts and the fan email list.
 *
 * Fans sign up with an email and (optionally) their city. Every sign-up is confirmed by
 * email (double opt-in) and every email has a one-click unsubscribe. Laminate then emails fans
 * when a new show is announced near them and when tickets go on sale for a show they asked
 * about, and the artist can send their own alert to everyone or to fans near one show.
 * The list lives in the artist's own WordPress database.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Alerts.
 */
class LAMTDP_Alerts {

	const PAGE     = 'lamtdp-alerts';
	const DB_VER   = 1;
	const LOG      = 'lamtdp_alerts_log';
	const JOBS     = 'lamtdp_alerts_jobs';
	const PER_TICK = 40;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'links' ) );
		add_shortcode( 'laminate_alerts', array( __CLASS__, 'shortcode' ) );
		add_filter( 'shortcode_atts_laminate_tour_dates', array( __CLASS__, 'shortcode_atts' ), 10, 3 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'block_args' ), 10, 2 );
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'list_output' ), 30, 2 );
		LAMTDP_Sections::add( 'alerts', __( 'Alerts and waitlist sign-up (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'single' ), 'end', 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_lamtdp_alerts', array( __CLASS__, 'handle' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'announced' ), 10, 3 );
		add_action( 'lamtdp_alert_new_show', array( __CLASS__, 'queue_new_show' ) );
		add_action( 'lamtdp_alerts_hourly', array( __CLASS__, 'check_onsale' ) );
		add_action( 'lamtdp_alerts_soon', array( __CLASS__, 'check_onsale' ) );
		add_action( 'lamtdp_alerts_tick', array( __CLASS__, 'tick' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'soon_check' ), 30 );
		add_filter( 'lamtd_row_meta', array( __CLASS__, 'row_link' ), 20, 2 );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five minutes.
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'eraser' ) );
		if ( ! wp_next_scheduled( 'lamtdp_alerts_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'lamtdp_alerts_hourly' );
		}
	}

	/**
	 * Settings (kept in the shared Pro option).
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( LAMTDP_Map::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'alerts'        => 1,
				'alerts_list'   => 1,
				'alerts_look'   => 'popup',
				'votes_top'     => 30,
				'votes_more'    => 70,
				'votes'         => 1,
				'sv'            => 1,
				'f_near'        => 1,
				'f_mine'        => 1,
				'sv_songs'      => '',
				'sv_picks'      => 3,
				'sv_live'       => 1,
				'alerts_new'    => 1,
				'alerts_onsale' => 1,
				'alerts_km'     => 100,
				'alerts_from'   => '',
				'mail_name'     => '',
				'mail_reply'    => '',
				'mail_logo'     => '',
				'mail_bar'      => 1,
				'mail_artist'   => 1,
			)
		);
	}

	/**
	 * Tables.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'fans'  => $wpdb->prefix . 'lamtdp_fans',
			'watch' => $wpdb->prefix . 'lamtdp_watch',
		);
	}

	/**
	 * Create or update the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t['fans']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email varchar(190) NOT NULL,
				city varchar(120) NOT NULL DEFAULT '',
				lat decimal(9,5) DEFAULT NULL,
				lng decimal(9,5) DEFAULT NULL,
				status varchar(12) NOT NULL DEFAULT 'pending',
				token varchar(40) NOT NULL,
				source varchar(255) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				confirmed datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY email (email),
				KEY status (status)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['watch']} (
				fan_id bigint(20) unsigned NOT NULL,
				show_id bigint(20) unsigned NOT NULL,
				sent tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (fan_id,show_id),
				KEY show_id (show_id)
			) $charset;"
		);
		update_option( 'lamtdp_alerts_db', self::DB_VER );
	}

	/**
	 * Install on first run after an update.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'lamtdp_alerts_db' ) < self::DB_VER ) {
			self::install();
		}
	}

	/**
	 * Five-minute schedule for sending.
	 *
	 * @param array $s Schedules.
	 * @return array
	 */
	public static function schedules( $s ) {
		$s['lamtdp_five'] = array(
			'interval' => 300,
			'display'  => 'Every five minutes (Laminate alerts)',
		);
		return $s;
	}

	/* ---------------------------------------------------------------- Front end */

	/**
	 * Shortcode: alerts="no" hides the sign-up box under one list.
	 *
	 * @param array $out   Parsed.
	 * @param array $pairs Defaults.
	 * @param array $atts  Raw.
	 * @return array
	 */
	public static function shortcode_atts( $out, $pairs, $atts ) {
		$out['alerts'] = isset( $atts['alerts'] ) ? sanitize_key( $atts['alerts'] ) : 'yes';
		return $out;
	}

	/**
	 * Block attribute: showAlerts.
	 *
	 * @param array  $args Args.
	 * @param string $name Block.
	 * @return array
	 */
	public static function block_args( $args, $name ) {
		if ( 'laminate/tour-dates' === $name ) {
			$args['attributes']['showAlerts'] = array(
				'type'    => 'boolean',
				'default' => true,
			);
		}
		return $args;
	}

	/**
	 * The sign-up box under upcoming tour lists.
	 *
	 * @param string $html List.
	 * @param array  $atts Attributes.
	 * @return string
	 */
	public static function list_output( $html, $atts ) {
		$set = self::settings();
		if ( ! $set['alerts'] || ! $set['alerts_list'] ) {
			return $html;
		}
		if ( ( isset( $atts['alerts'] ) && 'no' === $atts['alerts'] ) || ( isset( $atts['showAlerts'] ) && ! $atts['showAlerts'] ) || ( isset( $atts['when'] ) && 'past' === $atts['when'] ) ) {
			return $html;
		}
		$cls = preg_match( '/<div class="lamtd lamtd-list([^"]*)"/', $html, $m ) ? $m[1] : '';
		return LAMTDP_Look::place( $html, 'alerts', 'popup' === $set['alerts_look'] ? self::popup( $cls ) : self::box( 0, $cls ) );
	}

	/**
	 * [laminate_alerts] on any page. look="popup" (or "button") shows a button that opens the
	 * sign-up as a pop-up; look="box" shows the form itself.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts = array() ) {
		$set = self::settings();
		if ( ! $set['alerts'] ) {
			return '';
		}
		$atts = shortcode_atts( array( 'look' => '' ), $atts, 'laminate_alerts' );
		$look = in_array( $atts['look'], array( 'box', 'popup', 'button' ), true ) ? $atts['look'] : 'box';
		return 'box' === $look ? self::box( 0, ' ' . LAMTD_Settings::style_classes() ) : self::popup( ' ' . LAMTD_Settings::style_classes(), 'button' === $look );
	}

	/**
	 * Tour alerts as a pop-up: a button (or a slim strip under the list) that opens the
	 * sign-up in a frosted overlay. Any link to #laminate-alerts on the page opens it too.
	 *
	 * @param string $cls  Style classes.
	 * @param bool   $bare Only the button, no strip.
	 * @return string
	 */
	public static function popup( $cls, $bare = false ) {
		$id   = 'lamtdp-alpop' . wp_rand( 100, 99999 );
		$out  = '<div class="lamtd lamtdp-alerts-wrap is-pop' . ( $bare ? ' is-bare' : '' ) . esc_attr( $cls ) . '">';
		$cta  = '<button type="button" class="lamtdp-alerts-cta" data-lamtdp-alerts-open aria-haspopup="dialog" aria-controls="' . esc_attr( $id ) . '"><span class="lamtdp-alerts__bell" aria-hidden="true"></span><span>' . esc_html__( 'Get tour alerts', 'laminate-tour-dates-pro' ) . '</span></button>';
		$out .= $bare ? $cta : '<div class="lamtdp-alerts-strip"><p><b>' . esc_html( LAMTDP_Look::name( 'alerts', __( 'Never miss a show near you', 'laminate-tour-dates-pro' ) ) ) . '</b><span>' . esc_html__( 'One email when we announce a date nearby, and when tickets go on sale.', 'laminate-tour-dates-pro' ) . '</span></p>' . $cta . '</div>';
		$out .= '<dialog class="lamtdp-alerts-dlg" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Get tour alerts', 'laminate-tour-dates-pro' ) . '"><div class="lamtdp-alerts-dlg__panel"><button type="button" class="lamtdp-alerts-dlg__x" data-lamtdp-alerts-close aria-label="' . esc_attr__( 'Close', 'laminate-tour-dates-pro' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button>';
		$out .= self::box( 0, '', true );
		$out .= '</div></dialog></div>';
		return $out;
	}

	/**
	 * "Tell me when tickets go on sale" on show pages that aren't on sale yet.
	 *
	 * @param string $html Extra HTML.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function single( $html, $s ) {
		$set = self::settings();
		/**
		 * Show the "Notify me" box on this show page.
		 *
		 * @param bool  $show Show it.
		 * @param array $s    Show.
		 */
		if ( ! $set['alerts'] || ! empty( $s['past'] ) || ! in_array( $s['status'], array( 'soon', 'pre', 'out' ), true ) || ! apply_filters( 'lamtdp_alerts_show_box', true, $s ) ) {
			return $html;
		}
		return $html . self::box( (int) $s['id'], '' );
	}

	/**
	 * The sign-up form.
	 *
	 * @param int    $show Show ID for an on-sale alert, or 0 for tour alerts.
	 * @param string $cls  Style classes from the list.
	 * @param bool   $bare Only the form (inside the pop-up).
	 * @return string
	 */
	public static function box( $show, $cls, $bare = false ) {
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		$uid    = 'lamtdp-al' . wp_rand( 100, 99999 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg  = isset( $_GET['lamtdp_alert'] ) ? sanitize_key( wp_unslash( $_GET['lamtdp_alert'] ) ) : '';
		$done = array(
			'confirmed' => __( 'You\'re on the list. We\'ll email you when we play near you.', 'laminate-tour-dates-pro' ),
			'unsub'     => __( 'You\'re unsubscribed and won\'t get any more alerts.', 'laminate-tour-dates-pro' ),
			'expired'   => __( 'That link has expired. Sign up again below.', 'laminate-tour-dates-pro' ),
		);
		$wait = $show && 'out' === get_post_meta( $show, '_lamtd_status', true );
		if ( $wait ) {
			$title = __( 'Join the waitlist', 'laminate-tour-dates-pro' );
			$sub   = __( 'Sold out, but tickets often come back. We\'ll email you first if they do.', 'laminate-tour-dates-pro' );
		} elseif ( $show ) {
			$title = __( 'Tell me when tickets go on sale', 'laminate-tour-dates-pro' );
			$sub   = __( 'We\'ll email you the moment they\'re available. Nothing else unless you ask.', 'laminate-tour-dates-pro' );
		} else {
			$title = __( 'Get tour alerts', 'laminate-tour-dates-pro' );
			$sub   = __( 'Be first to hear when we play near you, and when tickets go on sale.', 'laminate-tour-dates-pro' );
		}
		$out  = $show || $bare ? '' : '<div class="lamtd lamtdp-alerts-wrap' . esc_attr( $cls ) . '">';
		$out .= '<form class="lamtdp-alerts' . ( $wait ? ' is-wait' : '' ) . ( $bare ? ' is-in-pop' : '' ) . '"' . ( $bare ? '' : ' id="lamtdp-alerts"' ) . ' data-lamtdp-alerts data-show="' . esc_attr( $show ) . '"' . ( $wait ? ' data-msgs="' . esc_attr( wp_json_encode( array( 'watching' => __( 'You\'re on the waitlist. If tickets come back, you\'ll hear first.', 'laminate-tour-dates-pro' ) ) ) ) . '"' : '' ) . ' novalidate>';
		$out .= '<div class="lamtdp-alerts__text"><span class="lamtdp-alerts__bell" aria-hidden="true"></span><div><p class="lamtdp-alerts__t">' . esc_html( $title ) . '</p><p class="lamtdp-alerts__s">' . esc_html( $sub ) . '</p></div></div>';
		$out .= '<div class="lamtdp-alerts__fields" data-lamtdp-fields>';
		$out .= '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-e">' . esc_html__( 'Email', 'laminate-tour-dates-pro' ) . '</label><input id="' . esc_attr( $uid ) . '-e" class="lamtd-input" type="email" name="email" autocomplete="email" placeholder="' . esc_attr__( 'Your email', 'laminate-tour-dates-pro' ) . '" required>';
		if ( ! $show ) {
			$out .= '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-c">' . esc_html__( 'Your city', 'laminate-tour-dates-pro' ) . '</label><input id="' . esc_attr( $uid ) . '-c" class="lamtd-input" name="city" autocomplete="address-level2" maxlength="120" placeholder="' . esc_attr__( 'Your city', 'laminate-tour-dates-pro' ) . '">';
		}
		$out .= '<button class="lamtd-btn" type="submit">' . esc_html( $wait ? __( 'Join waitlist', 'laminate-tour-dates-pro' ) : ( $show ? __( 'Notify me', 'laminate-tour-dates-pro' ) : __( 'Sign me up', 'laminate-tour-dates-pro' ) ) ) . '</button>';
		$out .= '<label class="lamtdp-alerts__hp" aria-hidden="true">Website <input name="website" tabindex="-1" autocomplete="off"></label>';
		/* translators: %s: artist name */
		$out .= '<label class="lamtdp-alerts__ok"><input type="checkbox" name="consent" value="1" required> <span>' . esc_html( sprintf( __( 'Email me about %s shows. I can unsubscribe any time.', 'laminate-tour-dates-pro' ), $artist ) ) . '</span></label>';
		$out .= '</div>';
		$out .= '<p class="lamtdp-alerts__msg" data-lamtdp-msg role="status" aria-live="polite">' . ( ! $show && isset( $done[ $msg ] ) ? esc_html( $done[ $msg ] ) : '' ) . '</p>';
		$out .= '</form>';
		$out .= $show || $bare ? '' : '</div>';

		wp_enqueue_style( 'lamtdp-alerts' );
		wp_enqueue_script( 'lamtdp-alerts' );
		return $out;
	}

	/**
	 * Register front-end assets.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-alerts', LAMTDP_URL . 'assets/css/alerts.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-alerts', LAMTDP_URL . 'assets/js/alerts.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-alerts',
			'LAMTDP_ALERTS',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					'email'    => __( 'Please enter your email.', 'laminate-tour-dates-pro' ),
					'consent'  => __( 'Please tick the box so we can email you.', 'laminate-tour-dates-pro' ),
					'sending'  => __( 'Signing you up…', 'laminate-tour-dates-pro' ),
					'check'    => __( 'Nearly there! Check your inbox and tap the link to confirm.', 'laminate-tour-dates-pro' ),
					'already'  => __( 'You\'re already on the list.', 'laminate-tour-dates-pro' ),
					'watching' => __( 'Done. We\'ll email you the moment tickets go on sale.', 'laminate-tour-dates-pro' ),
					'failed'   => __( 'That didn\'t work. Please try again.', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- Sign-up */

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/alerts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'signup' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A fan by email.
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	public static function fan( $email ) {
		global $wpdb;
		$t = self::tables();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['fans']} WHERE email = %s", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Sign a fan up (or add a show to watch).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function signup( $req ) {
		global $wpdb;
		if ( ! self::settings()['alerts'] ) {
			return new WP_Error( 'lamtdp_off', __( 'Alerts are switched off.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return rest_ensure_response( array( 'state' => 'check' ) );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'lamtdp_email', __( 'Please enter a valid email.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( ! $req->get_param( 'consent' ) ) {
			return new WP_Error( 'lamtdp_consent', __( 'Please tick the box so we can email you.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'lamtdp_rl_alert_' . substr( wp_hash( $ip ), 0, 16 );
		$n   = (int) get_transient( $key );
		if ( $n >= 8 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a few minutes.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$show = absint( $req->get_param( 'show' ) );
		if ( $show && LAMTD_Post_Types::SHOW !== get_post_type( $show ) ) {
			$show = 0;
		}
		$city   = sanitize_text_field( (string) $req->get_param( 'city' ) );
		$city   = function_exists( 'mb_substr' ) ? mb_substr( $city, 0, 120 ) : substr( $city, 0, 120 );
		$source = esc_url_raw( (string) $req->get_header( 'referer' ) );
		$t      = self::tables();
		$fan    = self::fan( $email );
		$now    = current_time( 'mysql', true );

		if ( ! $fan ) {
			$row = array(
				'email'   => $email,
				'city'    => $city,
				'status'  => 'pending',
				'token'   => wp_generate_password( 32, false ),
				'source'  => substr( $source, 0, 255 ),
				'created' => $now,
			);
			if ( $city ) {
				$hit = LAMTDP_Map::geocode( $city );
				if ( $hit ) {
					$row['lat'] = $hit[0];
					$row['lng'] = $hit[1];
				}
			}
			$wpdb->insert( $t['fans'], $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$fan = self::fan( $email );
		} elseif ( $city && $city !== $fan->city ) {
			$upd = array( 'city' => $city );
			$hit = LAMTDP_Map::geocode( $city );
			if ( $hit ) {
				$upd['lat'] = $hit[0];
				$upd['lng'] = $hit[1];
			}
			$wpdb->update( $t['fans'], $upd, array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( ! $fan ) {
			return new WP_Error( 'lamtdp_failed', __( 'That didn\'t work. Please try again.', 'laminate-tour-dates-pro' ), array( 'status' => 500 ) );
		}
		if ( $show ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t['watch']} (fan_id, show_id, sent) VALUES (%d, %d, 0)", $fan->id, $show ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			// Joining the waitlist of a sold-out show: hear again when tickets come back.
			if ( 'out' === get_post_meta( $show, '_lamtd_status', true ) ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t['watch'],
					array( 'sent' => 0 ),
					array(
						'fan_id'  => $fan->id,
						'show_id' => $show,
					)
				);
				update_post_meta( $show, '_lamtdp_waitlist', 1 );
			}
		}
		if ( 'confirmed' === $fan->status ) {
			return rest_ensure_response( array( 'state' => $show ? 'watching' : 'already' ) );
		}
		if ( 'unsubscribed' === $fan->status ) {
			$wpdb->update( $t['fans'], array( 'status' => 'pending' ), array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		// Ask for confirmation, at most once every ten minutes per address.
		if ( ! get_transient( 'lamtdp_conf_' . $fan->id ) ) {
			set_transient( 'lamtdp_conf_' . $fan->id, 1, 10 * MINUTE_IN_SECONDS );
			self::send_confirm( $fan );
		}
		return rest_ensure_response( array( 'state' => 'check' ) );
	}

	/**
	 * Confirm and unsubscribe links.
	 */
	public static function links() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the proof.
		$which = isset( $_GET['lamtdp_confirm'] ) ? 'confirm' : ( isset( $_GET['lamtdp_unsub'] ) ? 'unsub' : '' );
		if ( ! $which ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( 'confirm' === $which ? $_GET['lamtdp_confirm'] : $_GET['lamtdp_unsub'] ) );
		// phpcs:enable
		global $wpdb;
		$t   = self::tables();
		$fan = strlen( $token ) >= 20 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['fans']} WHERE token = %s", $token ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$to  = $fan && $fan->source && wp_validate_redirect( $fan->source, false ) ? $fan->source : home_url( '/' );
		if ( ! $fan ) {
			$state = 'expired';
		} elseif ( 'confirm' === $which ) {
			if ( 'confirmed' !== $fan->status ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t['fans'],
					array(
						'status'    => 'confirmed',
						'confirmed' => current_time( 'mysql', true ),
					),
					array( 'id' => $fan->id )
				); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$fan->status = 'confirmed';
				/**
				 * A fan confirmed their email.
				 *
				 * @param object $fan Fan row.
				 */
				do_action( 'lamtdp_fan_confirmed', $fan );
			}
			$state = 'confirmed';
		} else {
			$wpdb->update( $t['fans'], array( 'status' => 'unsubscribed' ), array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t['watch'], array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$state = 'unsub';
		}
		wp_safe_redirect( add_query_arg( 'lamtdp_alert', $state, remove_query_arg( array( 'lamtdp_alert' ), $to ) ) . '#lamtdp-alerts' );
		exit;
	}

	/* ---------------------------------------------------------------- Email */

	/**
	 * Wrap a message in the artist's colours.
	 *
	 * @param object $fan   Fan.
	 * @param string $head  Heading.
	 * @param string $body  Paragraphs (plain text, blank lines between).
	 * @param array  $show  Optional show for a card.
	 * @param array  $btn   Optional [ label, url ].
	 * @param string $code  Optional code to show big (presale codes).
	 * @param string $note  Optional footer line (why the fan got this email).
	 * @return string
	 */
	public static function render( $fan, $head, $body, $show = null, $btn = null, $code = '', $note = '' ) {
		$p      = LAMTD_Settings::palette();
		$set    = self::settings();
		$artist = self::sender()['name'];
		$logo   = self::logo();
		$font   = '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif';
		$grad   = 'linear-gradient(90deg,' . $p['grad1'] . ',' . $p['grad2'] . ',' . $p['grad3'] . ',' . $p['grad4'] . ')';
		$paras  = '';
		foreach ( preg_split( "/\n\s*\n/", trim( $body ) ) as $para ) {
			$paras .= '<p style="margin:0 0 14px;font-size:16px;line-height:1.55;color:' . esc_attr( $p['text'] ) . '">' . nl2br( esc_html( trim( $para ) ) ) . '</p>';
		}
		$card = '';
		if ( $show ) {
			$when  = $show['date'] ? lamtdp_date( $show['date'], 'D j M Y' ) : '';
			$card  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px;border-radius:14px;background:' . esc_attr( $p['surface'] ) . ';border:1px solid ' . esc_attr( $p['line'] ) . '"><tr><td style="padding:16px 18px">';
			$card .= '<p style="margin:0;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:' . esc_attr( $p['accent'] ) . '">' . esc_html( $when ) . '</p>';
			$card .= '<p style="margin:4px 0 0;font-size:20px;font-weight:800;color:' . esc_attr( $p['text'] ) . '">' . esc_html( trim( $show['city'] . ( $show['country'] ? ', ' . $show['country'] : '' ), ', ' ) ) . '</p>';
			$card .= '<p style="margin:2px 0 0;font-size:15px;color:' . esc_attr( $p['muted'] ) . '">' . esc_html( $show['title'] ) . '</p>';
			$card .= '</td></tr></table>';
		}
		if ( '' !== $code ) {
			$card .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;border-radius:14px;border:2px dashed ' . esc_attr( $p['accent'] ) . '"><tr><td align="center" style="padding:18px">'
				. '<p style="margin:0;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:' . esc_attr( $p['muted'] ) . '">' . esc_html__( 'Your code', 'laminate-tour-dates-pro' ) . '</p>'
				. '<p style="margin:6px 0 0;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:30px;font-weight:800;letter-spacing:.12em;color:' . esc_attr( $p['text'] ) . '">' . esc_html( $code ) . '</p>'
				. '</td></tr></table>';
		}
		$button = '';
		if ( $btn ) {
			$button = '<p style="margin:6px 0 20px"><a href="' . esc_url( $btn[1] ) . '" style="display:inline-block;padding:13px 24px;border-radius:999px;background:' . esc_attr( $p['btn_bg'] ) . ';color:' . esc_attr( $p['btn_text'] ) . ';font-weight:700;font-size:16px;text-decoration:none">' . esc_html( $btn[0] ) . '</a></p>';
		}
		$unsub = $fan && ! empty( $fan->token ) && isset( $fan->status ) && 'confirmed' === $fan->status ? add_query_arg( 'lamtdp_unsub', $fan->token, home_url( '/' ) ) : '';
		/* translators: %s: site name */
		$why = '' !== $note ? $note : sprintf( __( 'You\'re getting this because you signed up for alerts on %s.', 'laminate-tour-dates-pro' ), wp_parse_url( home_url(), PHP_URL_HOST ) );
		$bar = $set['mail_bar'] ? '<tr><td style="height:6px;border-radius:6px;background:' . esc_attr( $p['grad1'] ) . ';background-image:' . esc_attr( $grad ) . '"></td></tr>' : '';
		$top = '';
		if ( $logo ) {
			$top .= '<p style="margin:0 0 20px"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $artist ) . '" height="40" style="display:block;height:40px;width:auto;max-width:220px;border:0"></p>';
		}
		if ( $set['mail_artist'] && ! $logo ) {
			$top .= '<p style="margin:0 0 18px;font-size:14px;font-weight:700;letter-spacing:.04em;color:' . esc_attr( $p['muted'] ) . '">' . esc_html( $artist ) . '</p>';
		}
		$foot = esc_html( $why ) . ( $unsub ? ' <a href="' . esc_url( $unsub ) . '" style="color:' . esc_attr( $p['muted'] ) . '">' . esc_html__( 'Unsubscribe', 'laminate-tour-dates-pro' ) . '</a>' : '' );

		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head><body style="margin:0;padding:0;background:' . esc_attr( $p['bg'] ) . '">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . esc_attr( $p['bg'] ) . ';font-family:' . esc_attr( $font ) . '"><tr><td align="center" style="padding:28px 14px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px">'
			. $bar
			. '<tr><td style="padding:22px 4px 6px">' . $top
			. '<h1 style="margin:0 0 14px;font-size:28px;line-height:1.15;font-weight:800;letter-spacing:-.02em;color:' . esc_attr( $p['text'] ) . '">' . esc_html( $head ) . '</h1>'
			. $paras . $card . $button
			. '</td></tr><tr><td style="padding:18px 4px;border-top:1px solid ' . esc_attr( $p['line'] ) . ';font-size:12px;line-height:1.5;color:' . esc_attr( $p['muted'] ) . '">' . $foot . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Send one email.
	 *
	 * @param object $fan     Fan.
	 * @param string $subject Subject.
	 * @param string $html    HTML.
	 * @return bool
	 */
	public static function mail( $fan, $subject, $html ) {
		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );
		$sender    = self::sender();
		$headers[] = 'From: ' . self::header_name( $sender['name'] ) . ' <' . $sender['email'] . '>';
		if ( $sender['reply'] && strtolower( $sender['reply'] ) !== strtolower( $sender['email'] ) ) {
			$headers[] = 'Reply-To: ' . self::header_name( $sender['name'] ) . ' <' . $sender['reply'] . '>';
		}
		if ( 'confirmed' === $fan->status ) {
			$unsub     = add_query_arg( 'lamtdp_unsub', $fan->token, home_url( '/' ) );
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $unsub ) . '>';
		}
		return wp_mail( $fan->email, $subject, $html, $headers );
	}

	/**
	 * Who fan emails come from. The name defaults to the artist (or the site title), never
	 * "WordPress". The address defaults to the admin email when it's on this site's domain;
	 * otherwise to no-reply@ this domain (sending as a Gmail or other outside address from a
	 * web server sends mail to spam), with replies going to the admin email.
	 *
	 * @return array name, email, reply.
	 */
	public static function sender() {
		$set    = self::settings();
		$artist = LAMTD_Settings::value( 'artist' );
		$name   = '' !== trim( (string) $set['mail_name'] ) ? $set['mail_name'] : ( $artist ? $artist : get_bloginfo( 'name' ) );
		$name   = '' !== trim( wp_strip_all_tags( (string) $name ) ) ? wp_strip_all_tags( (string) $name ) : __( 'Tour alerts', 'laminate-tour-dates-pro' );
		$admin  = (string) get_option( 'admin_email' );
		$email  = is_email( $set['alerts_from'] ) ? $set['alerts_from'] : self::default_from();
		$reply  = is_email( $set['mail_reply'] ) ? $set['mail_reply'] : ( is_email( $admin ) ? $admin : '' );
		return array(
			'name'  => $name,
			'email' => $email,
			'reply' => $reply,
		);
	}

	/**
	 * The address used when the artist hasn't set one.
	 *
	 * @return string
	 */
	public static function default_from() {
		$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host  = preg_replace( '/^www\./', '', $host );
		$admin = strtolower( (string) get_option( 'admin_email' ) );
		$at    = strrpos( $admin, '@' );
		if ( false !== $at && $host && substr( $admin, $at + 1 ) === $host ) {
			return $admin;
		}
		if ( ! $host || false === strpos( $host, '.' ) || preg_match( '/^[0-9.]+$/', $host ) ) {
			return is_email( $admin ) ? $admin : 'no-reply@example.com';
		}
		return 'no-reply@' . $host;
	}

	/**
	 * A display name that is safe in an email header.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function header_name( $name ) {
		$name = trim( preg_replace( '/[\r\n"<>]+/', ' ', (string) $name ) );
		return '"' . $name . '"';
	}

	/**
	 * The logo shown at the top of emails: the email logo setting, then the site logo.
	 *
	 * @return string URL or ''.
	 */
	public static function logo() {
		$set = self::settings();
		if ( $set['mail_logo'] ) {
			return $set['mail_logo'];
		}
		$id = (int) get_theme_mod( 'custom_logo' );
		$u  = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		return $u ? $u : '';
	}

	/**
	 * The confirmation email.
	 *
	 * @param object $fan Fan.
	 */
	private static function send_confirm( $fan ) {
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		$link   = add_query_arg( 'lamtdp_confirm', $fan->token, home_url( '/' ) );
		/* translators: %s: artist */
		$subject = sprintf( __( 'Confirm your %s tour alerts', 'laminate-tour-dates-pro' ), $artist );
		$body    = __( 'Tap the button to confirm your email, and we\'ll let you know when we play near you and when tickets go on sale.', 'laminate-tour-dates-pro' ) . "\n\n" . __( 'If you didn\'t sign up, ignore this email and you won\'t hear from us.', 'laminate-tour-dates-pro' );
		/* translators: %s: site address */
		$note = sprintf( __( 'Someone entered this email on %s.', 'laminate-tour-dates-pro' ), wp_parse_url( home_url(), PHP_URL_HOST ) );
		self::mail( $fan, $subject, self::render( null, __( 'One tap and you\'re in', 'laminate-tour-dates-pro' ), $body, null, array( __( 'Confirm my email', 'laminate-tour-dates-pro' ), $link ), '', $note ) );
	}

	/* ---------------------------------------------------------------- Audiences and sending */

	/**
	 * Distance in km.
	 *
	 * @param float $a1 Lat 1.
	 * @param float $o1 Lng 1.
	 * @param float $a2 Lat 2.
	 * @param float $o2 Lng 2.
	 * @return float
	 */
	public static function km( $a1, $o1, $a2, $o2 ) {
		$r = M_PI / 180;
		$x = sin( ( $a2 - $a1 ) * $r / 2 ) ** 2 + cos( $a1 * $r ) * cos( $a2 * $r ) * sin( ( $o2 - $o1 ) * $r / 2 ) ** 2;
		return 12742 * asin( min( 1, sqrt( $x ) ) );
	}

	/**
	 * Confirmed fans: everyone, or those within $km of a show.
	 *
	 * @param int $show Show ID, or 0 for everyone.
	 * @param int $km   Radius.
	 * @return int[] Fan IDs.
	 */
	public static function audience( $show = 0, $km = 0 ) {
		global $wpdb;
		$t = self::tables();
		if ( ! $show ) {
			return array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$t['fans']} WHERE status = 'confirmed' ORDER BY id" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		$lat = (float) get_post_meta( $show, '_lamtdp_lat', true );
		$lng = (float) get_post_meta( $show, '_lamtdp_lng', true );
		if ( ! $lat && ! $lng ) {
			return array();
		}
		$km   = max( 1, (int) $km );
		$dlat = $km / 111;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, lat, lng FROM {$t['fans']} WHERE status = 'confirmed' AND lat BETWEEN %f AND %f", $lat - $dlat, $lat + $dlat ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $r ) {
			if ( null !== $r->lng && self::km( $lat, $lng, (float) $r->lat, (float) $r->lng ) <= $km ) {
				$out[] = (int) $r->id;
			}
		}
		return $out;
	}

	/**
	 * Queue a send. Jobs go out in batches every few minutes.
	 *
	 * @param array $job { kind, subject, head, body, show, btn, fans[], label }.
	 * @return int Fans queued.
	 */
	public static function queue( $job ) {
		$job['fans'] = array_values( array_unique( array_map( 'intval', $job['fans'] ) ) );
		if ( ! $job['fans'] ) {
			self::log( $job, 0, 'nobody' );
			return 0;
		}
		$job['id']    = wp_generate_password( 8, false );
		$job['total'] = count( $job['fans'] );
		$job['sent']  = 0;
		$jobs         = get_option( self::JOBS, array() );
		$jobs         = is_array( $jobs ) ? $jobs : array();
		$jobs[]       = $job;
		update_option( self::JOBS, $jobs, false );
		if ( ! wp_next_scheduled( 'lamtdp_alerts_tick' ) ) {
			wp_schedule_event( time() + 5, 'lamtdp_five', 'lamtdp_alerts_tick' );
		}
		self::tick();
		return $job['total'];
	}

	/**
	 * Send the next batch.
	 */
	public static function tick() {
		global $wpdb;
		$jobs = get_option( self::JOBS, array() );
		if ( ! is_array( $jobs ) || ! $jobs ) {
			wp_clear_scheduled_hook( 'lamtdp_alerts_tick' );
			return;
		}
		if ( get_transient( 'lamtdp_alerts_lock' ) ) {
			return;
		}
		set_transient( 'lamtdp_alerts_lock', 1, 120 );
		$t    = self::tables();
		$left = self::PER_TICK;
		foreach ( $jobs as $i => $job ) {
			$show = ! empty( $job['show'] ) ? LAMTD_Show::get( (int) $job['show'] ) : null;
			while ( $left > 0 && $job['fans'] ) {
				$id  = array_shift( $job['fans'] );
				$fan = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['fans']} WHERE id = %d AND status = 'confirmed'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				--$left;
				if ( ! $fan ) {
					continue;
				}
				if ( self::mail( $fan, $job['subject'], self::render( $fan, $job['head'], $job['body'], $show, empty( $job['btn'] ) ? null : $job['btn'], isset( $job['code'] ) ? (string) $job['code'] : '' ) ) ) {
					++$job['sent'];
				}
				if ( 'onsale' === $job['kind'] && $show ) {
					$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$t['watch'],
						array( 'sent' => 1 ),
						array(
							'fan_id'  => $fan->id,
							'show_id' => $show['id'],
						)
					); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
			if ( ! $job['fans'] ) {
				if ( empty( $job['quiet'] ) ) {
					self::log( $job, $job['sent'], 'sent' );
				}
				unset( $jobs[ $i ] );
			} else {
				$jobs[ $i ] = $job;
			}
			if ( $left <= 0 ) {
				break;
			}
		}
		update_option( self::JOBS, array_values( $jobs ), false );
		delete_transient( 'lamtdp_alerts_lock' );
	}

	/**
	 * Keep a short history of sends.
	 *
	 * @param array  $job   Job.
	 * @param int    $count Sent.
	 * @param string $state State.
	 */
	private static function log( $job, $count, $state ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'subject' => $job['subject'],
				'label'   => isset( $job['label'] ) ? $job['label'] : '',
				'count'   => (int) $count,
				'state'   => $state,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 30 ), false );
	}

	/**
	 * A show was published: email nearby fans a few minutes later (once the map has found it).
	 *
	 * @param string  $to   New status.
	 * @param string  $from Old status.
	 * @param WP_Post $post Post.
	 */
	public static function announced( $to, $from, $post ) {
		if ( 'publish' !== $to || 'publish' === $from || LAMTD_Post_Types::SHOW !== $post->post_type ) {
			return;
		}
		if ( ! self::settings()['alerts_new'] || get_post_meta( $post->ID, '_lamtdp_announced', true ) ) {
			return;
		}
		wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'lamtdp_alert_new_show', array( $post->ID ) );
	}

	/**
	 * Queue the "new show near you" email.
	 *
	 * @param int $id Show ID.
	 */
	public static function queue_new_show( $id ) {
		$set = self::settings();
		if ( ! $set['alerts'] || ! $set['alerts_new'] || 'publish' !== get_post_status( $id ) || get_post_meta( $id, '_lamtdp_announced', true ) ) {
			return;
		}
		$s = LAMTD_Show::get( $id );
		if ( $s['past'] || $s['secret'] ) {
			return;
		}
		update_post_meta( $id, '_lamtdp_announced', time() );
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		/* translators: 1: artist, 2: city */
		$subject = sprintf( __( '%1$s: new show in %2$s', 'laminate-tour-dates-pro' ), $artist, $s['city'] );
		$on      = 'on' === $s['status'] || 'near' === $s['status'];
		self::queue(
			array(
				'kind'    => 'new',
				'subject' => $subject,
				/* translators: %s: city */
				'head'    => sprintf( __( 'We\'re playing near you in %s', 'laminate-tour-dates-pro' ), $s['city'] ),
				'body'    => $on ? __( 'Tickets are on sale now.', 'laminate-tour-dates-pro' ) : __( 'Tickets aren\'t on sale yet. Tap below and choose "Notify me" to hear the moment they are.', 'laminate-tour-dates-pro' ),
				'show'    => $id,
				'btn'     => array( $on && $s['ticket_url'] ? __( 'Get tickets', 'laminate-tour-dates-pro' ) : __( 'See the show', 'laminate-tour-dates-pro' ), $on && $s['ticket_url'] ? $s['ticket_url'] : $s['url'] ),
				'fans'    => self::audience( $id, $set['alerts_km'] ),
				/* translators: %d: km */
				'label'   => sprintf( __( 'New show, fans within %d km', 'laminate-tour-dates-pro' ), $set['alerts_km'] ),
			)
		);
	}

	/**
	 * A show was saved: check for tickets on sale (or back) in a minute, not at the next hourly run.
	 */
	public static function soon_check() {
		if ( ! wp_next_scheduled( 'lamtdp_alerts_soon' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'lamtdp_alerts_soon' );
		}
	}

	/**
	 * "Waitlist" in a sold-out row's details line.
	 *
	 * @param string $html Earlier links.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function row_link( $html, $s ) {
		if ( 'out' !== $s['status'] || $s['past'] || ! self::settings()['alerts'] || ! self::settings()['alerts_onsale'] ) {
			return $html;
		}
		wp_enqueue_style( 'lamtdp-alerts' );
		return $html . '<a class="lamtdp-wait-link" href="' . esc_url( $s['url'] . '#lamtdp-alerts' ) . '"><svg viewBox="0 0 16 16" width="13" height="13" aria-hidden="true"><path d="M8 2a4.5 4.5 0 0 0-4.5 4.5v2.4L2.4 11a.6.6 0 0 0 .5.9h10.2a.6.6 0 0 0 .5-.9l-1.1-2.1V6.5A4.5 4.5 0 0 0 8 2zM6.3 13.2a1.8 1.8 0 0 0 3.4 0z" fill="currentColor"/></svg>' . esc_html__( 'Join waitlist', 'laminate-tour-dates-pro' ) . '</a>';
	}

	/**
	 * Hourly: tickets that have gone on sale for shows fans are watching.
	 */
	public static function check_onsale() {
		global $wpdb;
		$set = self::settings();
		if ( ! $set['alerts'] || ! $set['alerts_onsale'] ) {
			return;
		}
		$t   = self::tables();
		$ids = $wpdb->get_col( "SELECT DISTINCT show_id FROM {$t['watch']} WHERE sent = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			if ( 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$s  = LAMTD_Show::get( (int) $id );
			$on = in_array( $s['status'], array( 'on', 'near' ), true );
			if ( ! $on && $s['onsale'] ) {
				$at = date_create_immutable( str_replace( 'T', ' ', $s['onsale'] ), wp_timezone() );
				$on = $at && $at->getTimestamp() <= time();
			}
			if ( ! $on || $s['past'] || 'cancelled' === $s['status'] ) {
				continue;
			}
			$fans = $wpdb->get_col( $wpdb->prepare( "SELECT fan_id FROM {$t['watch']} WHERE show_id = %d AND sent = 0", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "UPDATE {$t['watch']} SET sent = 2 WHERE show_id = %d AND sent = 0", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$back = (bool) get_post_meta( (int) $id, '_lamtdp_waitlist', true );
			delete_post_meta( (int) $id, '_lamtdp_waitlist' );
			/* translators: %s: city */
			$subject = $back ? sprintf( __( 'Tickets are back: %s', 'laminate-tour-dates-pro' ), $s['city'] ) : sprintf( __( 'Tickets are on sale: %s', 'laminate-tour-dates-pro' ), $s['city'] );
			self::queue(
				array(
					'kind'    => 'onsale',
					'subject' => $subject,
					'head'    => $back ? __( 'Tickets are back', 'laminate-tour-dates-pro' ) : __( 'Tickets are on sale now', 'laminate-tour-dates-pro' ),
					'body'    => $back ? __( 'You were on the waitlist, so you\'re hearing first. More tickets have just been released. Be quick.', 'laminate-tour-dates-pro' ) : __( 'You asked us to tell you. Be quick, they won\'t last.', 'laminate-tour-dates-pro' ),
					'show'    => (int) $id,
					'btn'     => array( __( 'Get tickets', 'laminate-tour-dates-pro' ), $s['ticket_url'] ? $s['ticket_url'] : $s['url'] ),
					'fans'    => $fans,
					'label'   => __( 'On sale, fans who asked', 'laminate-tour-dates-pro' ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------- Privacy */

	/**
	 * Register the exporter.
	 *
	 * @param array $e Exporters.
	 * @return array
	 */
	public static function exporter( $e ) {
		$e['lamtdp-alerts'] = array(
			'exporter_friendly_name' => __( 'Laminate tour alerts', 'laminate-tour-dates-pro' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $e;
	}

	/**
	 * Export one person's alert sign-up.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$fan  = self::fan( $email );
		$data = array();
		if ( $fan ) {
			$data[] = array(
				'group_id'    => 'lamtdp-alerts',
				'group_label' => __( 'Tour alerts', 'laminate-tour-dates-pro' ),
				'item_id'     => 'lamtdp-fan-' . $fan->id,
				'data'        => array(
					array(
						'name'  => __( 'Email', 'laminate-tour-dates-pro' ),
						'value' => $fan->email,
					),
					array(
						'name'  => __( 'City', 'laminate-tour-dates-pro' ),
						'value' => $fan->city,
					),
					array(
						'name'  => __( 'Status', 'laminate-tour-dates-pro' ),
						'value' => $fan->status,
					),
					array(
						'name'  => __( 'Signed up', 'laminate-tour-dates-pro' ),
						'value' => $fan->created,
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
		$e['lamtdp-alerts'] = array(
			'eraser_friendly_name' => __( 'Laminate tour alerts', 'laminate-tour-dates-pro' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $e;
	}

	/**
	 * Erase one person from the list.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		global $wpdb;
		$fan = self::fan( $email );
		if ( $fan ) {
			$t = self::tables();
			$wpdb->delete( $t['watch'], array( 'fan_id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t['fans'], array( 'id' => $fan->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'items_removed'  => (bool) $fan,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Admin URL.
	 *
	 * @param array $args Args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => LAMTD_Post_Types::SHOW,
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Fans & alerts', 'laminate-tour-dates-pro' ), __( 'Fans & alerts', 'laminate-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin styles.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false !== strpos( (string) $hook, self::PAGE ) ) {
			wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
			wp_enqueue_media();
			wp_add_inline_script(
				'media-editor',
				"document.addEventListener('click',function(e){var b=e.target.closest('[data-lamtdp-pick]');if(!b||!window.wp||!wp.media)return;e.preventDefault();var f=wp.media({library:{type:'image'},multiple:false});f.on('select',function(){var a=f.state().get('selection').first().toJSON(),i=b.form.querySelector('[name='+b.getAttribute('data-lamtdp-pick')+']');if(i){i.value=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);}});f.open();});"
			);
		}
	}

	/**
	 * Counts for the top of the screen.
	 *
	 * @return array
	 */
	private static function counts() {
		global $wpdb;
		$t    = self::tables();
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) n FROM {$t['fans']} GROUP BY status", OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$week = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['fans']} WHERE status = 'confirmed' AND confirmed >= %s", gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$city = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['fans']} WHERE status = 'confirmed' AND lat IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return array(
			'confirmed' => isset( $rows['confirmed'] ) ? (int) $rows['confirmed']->n : 0,
			'pending'   => isset( $rows['pending'] ) ? (int) $rows['pending']->n : 0,
			'week'      => $week,
			'city'      => $city,
		);
	}

	/**
	 * The Fans & alerts screen.
	 */
	public static function page() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$t     = self::tables();
		$set   = self::settings();
		$c     = self::counts();
		$fans  = $wpdb->get_results( "SELECT * FROM {$t['fans']} WHERE status != 'unsubscribed' ORDER BY created DESC LIMIT 12" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$log   = get_option( self::LOG, array() );
		$jobs  = get_option( self::JOBS, array() );
		$shows = LAMTD_Show::query( array( 'when' => 'upcoming' ) );
		$top   = $wpdb->get_results( "SELECT city, COUNT(*) n FROM {$t['fans']} WHERE status = 'confirmed' AND city != '' GROUP BY city ORDER BY n DESC LIMIT 8" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$n = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		?>
		<div class="wrap lamtdp-wrap">
			<h1><?php esc_html_e( 'Fans & alerts', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Fans who signed up for tour alerts. Everyone here confirmed their email, and every alert has an unsubscribe link. The list stays in your own WordPress site.', 'laminate-tour-dates-pro' ); ?></p>
			<?php if ( 'sent' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %s: number of fans */
					echo esc_html( sprintf( _n( 'Sending to %s fan now.', 'Sending to %s fans now. Big lists go out in batches over a few minutes.', $n, 'laminate-tour-dates-pro' ), number_format_i18n( $n ) ) );
					?>
				</p></div>
			<?php elseif ( 'nobody' === $done ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'No confirmed fans matched, so nothing was sent.', 'laminate-tour-dates-pro' ); ?></p></div>
			<?php elseif ( 'settings' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'laminate-tour-dates-pro' ); ?></p></div>
			<?php elseif ( 'test' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Test email sent to you.', 'laminate-tour-dates-pro' ); ?></p></div>
			<?php endif; ?>

			<div class="lamtdp-stats">
				<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( $c['confirmed'] ) ); ?></b><span><?php esc_html_e( 'Fans on your list', 'laminate-tour-dates-pro' ); ?></span></div>
				<div class="lamtdp-stat"><b><?php echo esc_html( '+' . number_format_i18n( $c['week'] ) ); ?></b><span><?php esc_html_e( 'New this week', 'laminate-tour-dates-pro' ); ?></span></div>
				<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( $c['city'] ) ); ?></b><span><?php esc_html_e( 'Told us their city', 'laminate-tour-dates-pro' ); ?></span></div>
				<div class="lamtdp-stat"><b><?php echo esc_html( number_format_i18n( $c['pending'] ) ); ?></b><span><?php esc_html_e( 'Still to confirm', 'laminate-tour-dates-pro' ); ?></span></div>
			</div>

			<div class="lamtdp-cols">
				<form class="lamtdp-card lamtdp-send" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<h2><?php esc_html_e( 'Send an alert', 'laminate-tour-dates-pro' ); ?></h2>
					<input type="hidden" name="action" value="lamtdp_alerts">
					<input type="hidden" name="do" value="send">
					<?php wp_nonce_field( 'lamtdp_alerts' ); ?>
					<label><span><?php esc_html_e( 'Who to send it to', 'laminate-tour-dates-pro' ); ?></span>
						<select name="show">
							<option value="0"><?php esc_html_e( 'Everyone on the list', 'laminate-tour-dates-pro' ); ?></option>
							<?php foreach ( $shows as $s ) : ?>
								<?php if ( get_post_meta( $s['id'], '_lamtdp_lat', true ) ) : ?>
									<option value="<?php echo esc_attr( $s['id'] ); ?>">
										<?php
										/* translators: 1: city, 2: date */
										echo esc_html( sprintf( __( 'Fans near %1$s (%2$s)', 'laminate-tour-dates-pro' ), $s['city'], date_i18n( 'j M', strtotime( $s['date'] ) ) ) );
										?>
									</option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="lamtdp-send__km"><span><?php esc_html_e( 'Within', 'laminate-tour-dates-pro' ); ?></span> <input type="number" name="km" min="5" max="2000" value="<?php echo esc_attr( $set['alerts_km'] ); ?>" class="small-text"> km</label>
					<label><span><?php esc_html_e( 'Subject', 'laminate-tour-dates-pro' ); ?></span><input type="text" name="subject" class="widefat" required placeholder="<?php esc_attr_e( 'Extra date added in Manchester', 'laminate-tour-dates-pro' ); ?>"></label>
					<label><span><?php esc_html_e( 'Message', 'laminate-tour-dates-pro' ); ?></span><textarea name="body" rows="5" class="widefat" required placeholder="<?php esc_attr_e( 'Tickets go on sale Friday at 10am.', 'laminate-tour-dates-pro' ); ?>"></textarea></label>
					<p class="lamtdp-send__acts">
						<button class="button button-primary" name="go" value="send"><?php esc_html_e( 'Send alert', 'laminate-tour-dates-pro' ); ?></button>
						<button class="button" name="go" value="test"><?php esc_html_e( 'Send me a test', 'laminate-tour-dates-pro' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'Picking a show adds its date and a button to the show page.', 'laminate-tour-dates-pro' ); ?></p>
				</form>

				<div class="lamtdp-card">
					<h2><?php esc_html_e( 'Where your fans are', 'laminate-tour-dates-pro' ); ?></h2>
					<?php if ( $top ) : ?>
						<?php $max = (int) $top[0]->n; ?>
						<ul class="lamtdp-cities">
							<?php foreach ( $top as $row ) : ?>
								<li><span><?php echo esc_html( $row->city ); ?></span><i style="--w:<?php echo esc_attr( round( 100 * $row->n / max( 1, $max ) ) ); ?>%"></i><b><?php echo esc_html( number_format_i18n( $row->n ) ); ?></b></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Cities appear here as fans sign up.', 'laminate-tour-dates-pro' ); ?></p>
					<?php endif; ?>
					<h2 class="lamtdp-mt"><?php esc_html_e( 'Recent alerts', 'laminate-tour-dates-pro' ); ?></h2>
					<?php if ( is_array( $jobs ) && $jobs ) : ?>
						<?php foreach ( $jobs as $j ) : ?>
							<p class="lamtdp-log is-going"><b><?php echo esc_html( $j['subject'] ); ?></b>
								<?php
								/* translators: 1: sent, 2: total */
								echo esc_html( sprintf( __( 'Sending: %1$s of %2$s', 'laminate-tour-dates-pro' ), number_format_i18n( $j['sent'] ), number_format_i18n( $j['total'] ) ) );
								?>
							</p>
						<?php endforeach; ?>
					<?php endif; ?>
					<?php if ( is_array( $log ) && $log ) : ?>
						<?php foreach ( array_slice( $log, 0, 6 ) as $l ) : ?>
							<p class="lamtdp-log"><b><?php echo esc_html( $l['subject'] ); ?></b>
								<?php
								echo esc_html(
									'nobody' === $l['state'] ? __( 'Nobody matched', 'laminate-tour-dates-pro' ) :
									/* translators: 1: count, 2: audience, 3: time ago */
									sprintf( __( '%1$s sent · %2$s · %3$s ago', 'laminate-tour-dates-pro' ), number_format_i18n( $l['count'] ), $l['label'], human_time_diff( $l['time'] ) )
								);
								?>
							</p>
						<?php endforeach; ?>
					<?php elseif ( ! $jobs ) : ?>
						<p class="description"><?php esc_html_e( 'Nothing sent yet.', 'laminate-tour-dates-pro' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<div class="lamtdp-card">
				<div class="lamtdp-card__head">
					<h2><?php esc_html_e( 'Newest fans', 'laminate-tour-dates-pro' ); ?></h2>
					<a class="button" href="
					<?php
					echo esc_url(
						wp_nonce_url(
							add_query_arg(
								array(
									'action' => 'lamtdp_alerts',
									'do'     => 'csv',
								),
								admin_url( 'admin-post.php' )
							),
							'lamtdp_alerts'
						)
					);
					?>
											"><?php esc_html_e( 'Download CSV', 'laminate-tour-dates-pro' ); ?></a>
				</div>
				<?php if ( $fans ) : ?>
					<table class="lamtdp-table lamtdp-fans-table">
						<thead><tr><th><?php esc_html_e( 'Email', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'City', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Status', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Joined', 'laminate-tour-dates-pro' ); ?></th><th></th></tr></thead>
						<tbody>
							<?php foreach ( $fans as $f ) : ?>
								<tr>
									<td><?php echo esc_html( $f->email ); ?></td>
									<td><?php echo esc_html( $f->city ? $f->city : '–' ); ?></td>
									<td><span class="lamtdp-pill <?php echo 'confirmed' === $f->status ? 'is-running' : 'is-wait'; ?>"><?php echo esc_html( 'confirmed' === $f->status ? __( 'Confirmed', 'laminate-tour-dates-pro' ) : __( 'To confirm', 'laminate-tour-dates-pro' ) ); ?></span></td>
									<td><?php echo esc_html( date_i18n( 'j M Y', strtotime( $f->created . ' UTC' ) ) ); ?></td>
									<td><a class="lamtdp-x" href="
									<?php
									echo esc_url(
										wp_nonce_url(
											add_query_arg(
												array(
													'action' => 'lamtdp_alerts',
													'do' => 'remove',
													'id' => $f->id,
												),
												admin_url( 'admin-post.php' )
											),
											'lamtdp_alerts'
										)
									);
									?>
																	"><?php esc_html_e( 'Remove', 'laminate-tour-dates-pro' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( $c['confirmed'] + $c['pending'] > count( $fans ) ) : ?>
						<p class="description">
							<?php
							/* translators: 1: shown, 2: total */
							echo esc_html( sprintf( __( 'Showing the newest %1$s of %2$s. Download the CSV for everyone.', 'laminate-tour-dates-pro' ), number_format_i18n( count( $fans ) ), number_format_i18n( $c['confirmed'] + $c['pending'] ) ) );
							?>
						</p>
					<?php endif; ?>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'No sign-ups yet. The sign-up box appears under your tour list.', 'laminate-tour-dates-pro' ); ?></p>
				<?php endif; ?>
			</div>

			<form class="lamtdp-card lamtdp-fanset" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<h2><?php esc_html_e( 'Settings', 'laminate-tour-dates-pro' ); ?></h2>
				<input type="hidden" name="action" value="lamtdp_alerts">
				<input type="hidden" name="do" value="settings">
				<?php wp_nonce_field( 'lamtdp_alerts' ); ?>
				<label><input type="checkbox" name="alerts" value="1" <?php checked( $set['alerts'] ); ?>> <?php esc_html_e( 'Turn on tour alerts', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="alerts_list" value="1" <?php checked( $set['alerts_list'] ); ?>> <?php esc_html_e( 'Offer tour alerts under the tour list (or anywhere with [laminate_alerts])', 'laminate-tour-dates-pro' ); ?></label>
				<label class="lamtdp-fanset__sub"><?php esc_html_e( 'Look', 'laminate-tour-dates-pro' ); ?> <select name="alerts_look"><option value="popup" <?php selected( $set['alerts_look'], 'popup' ); ?>><?php esc_html_e( 'A slim strip with a button that opens the sign-up as a pop-up', 'laminate-tour-dates-pro' ); ?></option><option value="box" <?php selected( $set['alerts_look'], 'box' ); ?>><?php esc_html_e( 'The full sign-up box', 'laminate-tour-dates-pro' ); ?></option></select> <em><?php esc_html_e( 'A menu link to #laminate-alerts opens the pop-up from anywhere on the page. Button only: [laminate_alerts look="button"]', 'laminate-tour-dates-pro' ); ?></em></label>
				<label><input type="checkbox" name="votes" value="1" <?php checked( $set['votes'] ); ?>> <?php esc_html_e( 'Let fans vote for their city under the tour list (or anywhere with [laminate_city_votes])', 'laminate-tour-dates-pro' ); ?></label>
				<label class="lamtdp-fanset__sub"><?php esc_html_e( 'Show the top', 'laminate-tour-dates-pro' ); ?> <input type="number" name="votes_top" min="3" max="100" class="small-text" value="<?php echo esc_attr( $set['votes_top'] ); ?>"> <?php esc_html_e( 'cities, and a button for', 'laminate-tour-dates-pro' ); ?> <input type="number" name="votes_more" min="0" max="200" class="small-text" value="<?php echo esc_attr( $set['votes_more'] ); ?>"> <?php esc_html_e( 'more (0 for no button)', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="f_near" value="1" <?php checked( $set['f_near'] ); ?>> <?php esc_html_e( 'Add a "Near me" filter to the tour list', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="f_mine" value="1" <?php checked( $set['f_mine'] ); ?>> <?php esc_html_e( 'Add a "My shows" filter (the shows a fan said they\'re going to)', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="sv" value="1" <?php checked( $set['sv'] ); ?>> <?php esc_html_e( 'Let fans vote for songs on upcoming show pages', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="sv_live" value="1" <?php checked( $set['sv_live'] ); ?>> <?php esc_html_e( 'Show fans the song vote results after they vote', 'laminate-tour-dates-pro' ); ?></label>
				<div class="lamtdp-fanset__row">
					<label class="lamtdp-fanset__wide"><?php esc_html_e( 'Songs fans can vote for, one per line (a show can have its own list)', 'laminate-tour-dates-pro' ); ?><br><textarea name="sv_songs" rows="5" class="large-text"><?php echo esc_textarea( $set['sv_songs'] ); ?></textarea></label>
					<label><?php esc_html_e( 'Picks per fan', 'laminate-tour-dates-pro' ); ?> <input type="number" name="sv_picks" min="1" max="10" value="<?php echo esc_attr( $set['sv_picks'] ); ?>" class="small-text"></label>
				</div>
				<label><input type="checkbox" name="alerts_new" value="1" <?php checked( $set['alerts_new'] ); ?>> <?php esc_html_e( 'Email fans nearby when I add a show', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="alerts_onsale" value="1" <?php checked( $set['alerts_onsale'] ); ?>> <?php esc_html_e( 'Email fans who asked when tickets go on sale', 'laminate-tour-dates-pro' ); ?></label>
				<div class="lamtdp-fanset__row">
					<label><?php esc_html_e( '"Nearby" means within', 'laminate-tour-dates-pro' ); ?> <input type="number" name="alerts_km" min="5" max="2000" value="<?php echo esc_attr( $set['alerts_km'] ); ?>" class="small-text"> km</label>
				</div>
				<?php $lamtdp_sender = self::sender(); ?>
				<h3 class="lamtdp-fanset__h"><?php esc_html_e( 'Emails to fans', 'laminate-tour-dates-pro' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Sign-in links, alert confirmations, new show, on-sale and presale emails all use this sender and your style colours.', 'laminate-tour-dates-pro' ); ?></p>
				<div class="lamtdp-fanset__row">
					<label><?php esc_html_e( 'From name', 'laminate-tour-dates-pro' ); ?> <input type="text" name="mail_name" maxlength="80" value="<?php echo esc_attr( $set['mail_name'] ); ?>" placeholder="<?php echo esc_attr( $lamtdp_sender['name'] ); ?>"></label>
					<label><?php esc_html_e( 'From address', 'laminate-tour-dates-pro' ); ?> <input type="email" name="alerts_from" value="<?php echo esc_attr( $set['alerts_from'] ); ?>" placeholder="<?php echo esc_attr( self::default_from() ); ?>"></label>
					<label><?php esc_html_e( 'Replies go to', 'laminate-tour-dates-pro' ); ?> <input type="email" name="mail_reply" value="<?php echo esc_attr( $set['mail_reply'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></label>
				</div>
				<p class="description"><?php esc_html_e( 'Use an address on your own domain (like hello@yourband.com) so emails don\'t land in spam. Leave a box empty to use the grey suggestion.', 'laminate-tour-dates-pro' ); ?></p>
				<div class="lamtdp-fanset__row">
					<label class="lamtdp-fanset__wide"><?php esc_html_e( 'Logo at the top of emails (leave empty to use your site logo, if you have one)', 'laminate-tour-dates-pro' ); ?><br><input type="url" name="mail_logo" class="regular-text" value="<?php echo esc_attr( $set['mail_logo'] ); ?>" placeholder="https://"> <button type="button" class="button" data-lamtdp-pick="mail_logo"><?php esc_html_e( 'Choose image', 'laminate-tour-dates-pro' ); ?></button></label>
				</div>
				<label><input type="checkbox" name="mail_artist" value="1" <?php checked( (bool) $set['mail_artist'] ); ?>> <?php esc_html_e( 'Show the name at the top of emails (when there is no logo)', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="mail_bar" value="1" <?php checked( $set['mail_bar'] ); ?>> <?php esc_html_e( 'Show the gradient strip at the top of emails', 'laminate-tour-dates-pro' ); ?></label>
				<p>
					<button class="button" name="mail_test" value="1"><?php esc_html_e( 'Save and send me a test email', 'laminate-tour-dates-pro' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'For big lists, use an email sending plugin (such as an SMTP plugin) so alerts land in inboxes. Fans can be exported and erased with WordPress\'s privacy tools.', 'laminate-tour-dates-pro' ); ?></p>
				<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'laminate-tour-dates-pro' ); ?></button></p>
			</form>
			<?php
			/**
			 * More sections at the end of the Fans & alerts screen.
			 */
			do_action( 'lamtdp_alerts_page_after' );
			?>
		</div>
		<?php
	}

	/**
	 * Admin actions.
	 */
	public static function handle() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_alerts' );
		$t = self::tables();
		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$do   = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$args = array();
		if ( 'send' === $do ) {
			$show    = isset( $_POST['show'] ) ? absint( $_POST['show'] ) : 0;
			$km      = isset( $_POST['km'] ) ? min( 2000, max( 5, absint( $_POST['km'] ) ) ) : 100;
			$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
			$body    = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
			$s       = $show ? LAMTD_Show::get( $show ) : null;
			$btn     = $s ? array( __( 'See the show', 'laminate-tour-dates-pro' ), $s['url'] ) : null;
			if ( $subject && $body ) {
				if ( isset( $_POST['go'] ) && 'test' === $_POST['go'] ) {
					$me = (object) array(
						'email'  => wp_get_current_user()->user_email,
						'token'  => 'test',
						'status' => 'test',
					);
					self::mail( $me, '[Test] ' . $subject, self::render( $me, $subject, $body, $s, $btn ) );
					$args['done'] = 'test';
				} else {
					$n    = self::queue(
						array(
							'kind'    => 'manual',
							'subject' => $subject,
							'head'    => $subject,
							'body'    => $body,
							'show'    => $show,
							'btn'     => $btn,
							'fans'    => self::audience( $show, $km ),
							/* translators: 1: km, 2: city */
							'label'   => $s ? sprintf( __( 'within %1$d km of %2$s', 'laminate-tour-dates-pro' ), $km, $s['city'] ) : __( 'everyone', 'laminate-tour-dates-pro' ),
						)
					);
					$args = array(
						'done' => $n ? 'sent' : 'nobody',
						'n'    => $n,
					);
				}
			}
		} elseif ( 'remove' === $do ) {
			$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$wpdb->delete( $t['watch'], array( 'fan_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t['fans'], array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'csv' === $do ) {
			$rows = $wpdb->get_results( "SELECT email, city, status, created, confirmed FROM {$t['fans']} WHERE status = 'confirmed' ORDER BY created", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=tour-alert-fans-' . gmdate( 'Y-m-d' ) . '.csv' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			fputcsv( $out, array( 'email', 'city', 'status', 'signed_up', 'confirmed' ) );
			foreach ( $rows as $r ) {
				// Guard against spreadsheet formulas.
				fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $r ) );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		} elseif ( 'settings' === $do ) {
			$all = get_option( LAMTDP_Map::OPTION, array() );
			$all = is_array( $all ) ? $all : array();
			foreach ( array( 'alerts', 'alerts_list', 'votes', 'sv', 'sv_live', 'f_near', 'f_mine', 'alerts_new', 'alerts_onsale' ) as $k ) {
				$all[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
			}
			$all['votes_top']   = isset( $_POST['votes_top'] ) ? max( 3, min( 100, absint( $_POST['votes_top'] ) ) ) : 30;
			$all['votes_more']  = isset( $_POST['votes_more'] ) ? min( 200, absint( $_POST['votes_more'] ) ) : 70;
			$all['alerts_look'] = isset( $_POST['alerts_look'] ) && 'box' === $_POST['alerts_look'] ? 'box' : 'popup';
			$all['alerts_km']   = isset( $_POST['alerts_km'] ) ? min( 2000, max( 5, absint( $_POST['alerts_km'] ) ) ) : 100;
			$all['alerts_from'] = isset( $_POST['alerts_from'] ) ? sanitize_email( wp_unslash( $_POST['alerts_from'] ) ) : '';
			$all['mail_reply']  = isset( $_POST['mail_reply'] ) ? sanitize_email( wp_unslash( $_POST['mail_reply'] ) ) : '';
			$all['mail_name']   = isset( $_POST['mail_name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['mail_name'] ) ), 0, 80 ) : '';
			$all['mail_logo']   = isset( $_POST['mail_logo'] ) ? esc_url_raw( wp_unslash( $_POST['mail_logo'] ) ) : '';
			$all['mail_bar']    = empty( $_POST['mail_bar'] ) ? 0 : 1;
			$all['mail_artist'] = empty( $_POST['mail_artist'] ) ? 0 : 1;
			$all['sv_songs']    = isset( $_POST['sv_songs'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sv_songs'] ) ) : '';
			$all['sv_picks']    = isset( $_POST['sv_picks'] ) ? min( 10, max( 1, absint( $_POST['sv_picks'] ) ) ) : 3;
			update_option( LAMTDP_Map::OPTION, $all );
			$args['done'] = 'settings';
			if ( ! empty( $_POST['mail_test'] ) ) {
				$me   = (object) array(
					'email'  => wp_get_current_user()->user_email,
					'token'  => 'test',
					'status' => 'test',
				);
				$next = LAMTD_Show::query(
					array(
						'when'  => 'upcoming',
						'limit' => 1,
					)
				);
				$next = $next ? $next[0] : null;
				self::mail(
					$me,
					'[Test] ' . __( 'How your emails look', 'laminate-tour-dates-pro' ),
					self::render( $me, __( 'Tickets are on sale', 'laminate-tour-dates-pro' ), __( 'This is how emails to your fans look: sign-in links, alerts and presale codes all use this design.', 'laminate-tour-dates-pro' ), $next, array( __( 'Get tickets', 'laminate-tour-dates-pro' ), $next ? $next['url'] : home_url( '/' ) ), '', __( 'This is a test email from your site.', 'laminate-tour-dates-pro' ) )
				);
				$args['done'] = 'test';
			}
		}
		// phpcs:enable
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Stop a CSV cell being read as a formula.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function csv_safe( $v ) {
		$v = (string) $v;
		return '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $v : $v;
	}
}
