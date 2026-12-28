<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Giveaways: the artist runs competitions (tickets, meet and greets, signed merch),
 * fans enter with their email, sharing earns extra entries, and the plugin draws winners.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Giveaways.
 */
class LAMTDP_Giveaways {

	const CPT    = 'lamtdp_give';
	const DB_VER = 1;
	const OPTION = 'lamtdp_giveaways';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_shortcode( 'laminate_giveaways', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 31 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_lamtdp_give', array( __CLASS__, 'handle' ) );
		add_action( 'lamtdp_fan_confirmed', array( __CLASS__, 'confirmed' ) );
		if ( class_exists( 'LAMTDP_Sections' ) ) {
			LAMTDP_Sections::add( 'giveaway', __( 'Giveaways for this show (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'section' ), 'top', 35 );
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
				'on'     => 1,
				'list'   => 1,
				'bonus'  => 5,
				'winner' => 1,
				'page'   => 0,
			)
		);
	}

	/**
	 * Private post type for giveaways.
	 */
	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'label'        => __( 'Giveaways', 'laminate-tour-dates-pro' ),
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'rewrite'      => false,
				'query_var'    => false,
				'can_export'   => true,
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * Entries table.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lamtdp_entries';
	}

	/**
	 * Create the table.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'lamtdp_give_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				give_id bigint(20) unsigned NOT NULL,
				fan_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(80) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL,
				city varchar(120) NOT NULL DEFAULT '',
				answer text NULL,
				ref varchar(12) NOT NULL DEFAULT '',
				via bigint(20) unsigned NOT NULL DEFAULT 0,
				bonus int(10) unsigned NOT NULL DEFAULT 0,
				status varchar(12) NOT NULL DEFAULT 'pending',
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY give_email (give_id, email),
				KEY ref (ref),
				KEY give_status (give_id, status)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lamtdp_give_db', self::DB_VER );
	}

	/**
	 * A giveaway as plain data.
	 *
	 * @param WP_Post|int $p Post.
	 * @return array
	 */
	public static function get( $p ) {
		$p      = get_post( $p );
		$show   = (int) get_post_meta( $p->ID, '_lamtdp_show', true );
		$closes = (string) get_post_meta( $p->ID, '_lamtdp_closes', true );
		$ts     = $closes ? LAMTD_Show::ts( substr( $closes, 0, 10 ), substr( $closes, 11, 5 ) ) : 0;
		$s      = $show && LAMTD_Post_Types::SHOW === get_post_type( $show ) ? LAMTD_Show::get( $show ) : null;
		$img    = get_post_thumbnail_id( $p );
		return array(
			'id'       => $p->ID,
			'title'    => get_the_title( $p ),
			'text'     => (string) $p->post_content,
			'show'     => $s,
			'closes'   => $closes,
			'ts'       => $ts,
			'open'     => 'publish' === $p->post_status && ( ! $ts || time() < $ts ) && ! get_post_meta( $p->ID, '_lamtdp_drawn', true ),
			'winners'  => max( 1, (int) get_post_meta( $p->ID, '_lamtdp_winners', true ) ),
			'question' => (string) get_post_meta( $p->ID, '_lamtdp_question', true ),
			'terms'    => (string) get_post_meta( $p->ID, '_lamtdp_terms', true ),
			'image'    => $img ? (string) wp_get_attachment_image_url( $img, 'large' ) : '',
			'drawn'    => (string) get_post_meta( $p->ID, '_lamtdp_drawn', true ),
			'count'    => self::count( $p->ID ),
			'status'   => $p->post_status,
		);
	}

	/**
	 * Entries for a giveaway.
	 *
	 * @param int $id Giveaway.
	 * @return int
	 */
	public static function count( $id ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE give_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Published giveaways, open first then most recent.
	 *
	 * @param int $show Only this show's (and tour-wide ones), or 0 for all.
	 * @return array
	 */
	public static function all( $show = 0 ) {
		$ids  = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$list = array();
		foreach ( $ids as $id ) {
			$g = self::get( $id );
			if ( $show && $g['show'] && (int) $g['show']['id'] !== (int) $show ) {
				continue;
			}
			if ( $show && ! $g['show'] ) {
				continue;
			}
			$list[] = $g;
		}
		usort(
			$list,
			function ( $a, $b ) {
				if ( $a['open'] !== $b['open'] ) {
					return $a['open'] ? -1 : 1;
				}
				return $a['open'] ? ( $a['ts'] ? $a['ts'] : PHP_INT_MAX ) - ( $b['ts'] ? $b['ts'] : PHP_INT_MAX ) : $b['ts'] - $a['ts'];
			}
		);
		return $list;
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-give', LAMTDP_URL . 'assets/css/giveaways.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-give', LAMTDP_URL . 'assets/js/giveaways.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-give',
			'LAMTDP_GIVE',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					'in'      => __( 'You\'re in!', 'laminate-tour-dates-pro' ),
					'check'   => __( 'One more step: tap the link we just emailed you to confirm your entry.', 'laminate-tour-dates-pro' ),
					'already' => __( 'You\'ve already entered this one. Good luck!', 'laminate-tour-dates-pro' ),
					'share'   => __( 'Share your link. Every friend who enters gives you an extra entry.', 'laminate-tour-dates-pro' ),
					'copied'  => __( 'Link copied', 'laminate-tour-dates-pro' ),
					'failed'  => __( 'That didn\'t work. Please try again.', 'laminate-tour-dates-pro' ),
					'closed'  => __( 'Closed', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of days (short) */
					'd'       => __( '%dd', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of hours (short) */
					'h'       => __( '%dh', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of minutes (short) */
					'm'       => __( '%dm', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of seconds (short) */
					's'       => __( '%ds', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * The giveaways page's address, if the artist made one.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) self::settings()['page'];
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * [laminate_giveaways style="" title=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'style' => '',
				'title' => __( 'Giveaways', 'laminate-tour-dates-pro' ),
			),
			$atts,
			'laminate_giveaways'
		);
		if ( ! self::settings()['on'] ) {
			return '';
		}
		return LAMTD_Styles::wrap(
			$atts['style'],
			function () use ( $atts ) {
				$list = self::all();
				LAMTD_Render::enqueue();
				wp_enqueue_style( 'lamtdp-give' );
				wp_enqueue_script( 'lamtdp-give' );
				$o  = '<div class="lamtd lamtdp-gv ' . esc_attr( LAMTD_Settings::style_classes() ) . '" data-lamtdp-give>';
				$o .= '<header class="lamtdp-gv__head"><h2 class="lamtdp-gv__title">' . esc_html( sanitize_text_field( $atts['title'] ) ) . '</h2>';
				$o .= '<p class="lamtdp-gv__lede">' . esc_html__( 'Win tickets, meet the band and grab signed merch. Enter with your email, and share your link for extra chances.', 'laminate-tour-dates-pro' ) . '</p></header>';
				if ( ! $list ) {
					return $o . '<p class="lamtd-empty">' . esc_html__( 'No giveaways right now. Join the alerts and you\'ll hear about the next one first.', 'laminate-tour-dates-pro' ) . '</p></div>';
				}
				$o .= '<div class="lamtdp-gv__grid">';
				foreach ( $list as $i => $g ) {
					$o .= self::card( $g, 0 === $i && $g['open'] );
				}
				return $o . '</div></div>';
			}
		);
	}

	/**
	 * Show page: this show's giveaways, if any are open.
	 *
	 * @param string $html Unused.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		if ( ! self::settings()['on'] || $s['past'] ) {
			return '';
		}
		$list = array_filter(
			self::all( $s['id'] ),
			function ( $g ) {
				return $g['open'];
			}
		);
		if ( ! $list ) {
			return '';
		}
		wp_enqueue_style( 'lamtdp-give' );
		wp_enqueue_script( 'lamtdp-give' );
		$o = '<section class="lamtdp-gv lamtdp-gv--show" data-lamtdp-give aria-label="' . esc_attr__( 'Giveaways', 'laminate-tour-dates-pro' ) . '">';
		foreach ( $list as $g ) {
			$o .= self::card( $g, true );
		}
		return $o . '</section>';
	}

	/**
	 * Giveaways a fan entered, for their profile.
	 *
	 * @param object $fan Fan.
	 * @return array
	 */
	public static function entered( $fan ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT give_id, status, bonus FROM {$t} WHERE email = %s AND status IN ('valid','winner','pending') ORDER BY id DESC LIMIT 20", $fan->email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows ? $rows : array() as $r ) {
			$p = get_post( (int) $r->give_id );
			if ( ! $p || 'publish' !== $p->post_status ) {
				continue;
			}
			$out[] = array(
				'title'   => get_the_title( $p ),
				'url'     => self::page_url() ? self::page_url() . '#give-' . (int) $p->ID : '',
				'entries' => 1 + (int) $r->bonus,
				'won'     => 'winner' === $r->status,
			);
		}
		return $out;
	}

	/**
	 * Who won, as fans see it: first name and city.
	 *
	 * @param int $id Giveaway.
	 * @return array
	 */
	public static function winners( $id ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, city FROM {$t} WHERE give_id = %d AND status = 'winner' ORDER BY id", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return array_map(
			function ( $r ) {
				$first = trim( strtok( (string) $r->name, ' ' ) );
				return trim( ( $first ? $first : __( 'A fan', 'laminate-tour-dates-pro' ) ) . ( $r->city ? ', ' . $r->city : '' ) );
			},
			$rows ? $rows : array()
		);
	}

	/**
	 * One giveaway card, with its entry form.
	 *
	 * @param array $g   Giveaway.
	 * @param bool  $big Feature it.
	 * @return string
	 */
	private static function card( $g, $big ) {
		$set = self::settings();
		$id  = (int) $g['id'];
		$o   = '<article class="lamtdp-gv__card' . ( $big ? ' is-big' : '' ) . ( $g['open'] ? ' is-open' : ' is-closed' ) . '" data-give="' . $id . '"' . ( $g['ts'] ? ' data-ends="' . (int) $g['ts'] . '"' : '' ) . '>';
		$o  .= '<div class="lamtdp-gv__media">' . ( $g['image'] ? '<img src="' . esc_url( $g['image'] ) . '" alt="" loading="lazy">' : '<span class="lamtdp-gv__art" aria-hidden="true"></span>' );
		$o  .= '<span class="lamtdp-gv__state">' . ( $g['open'] ? '<i></i>' . esc_html__( 'Open', 'laminate-tour-dates-pro' ) : esc_html__( 'Closed', 'laminate-tour-dates-pro' ) ) . '</span>';
		if ( $g['open'] && $g['ts'] ) {
			$o .= '<span class="lamtdp-gv__clock" data-clock aria-label="' . esc_attr__( 'Time left', 'laminate-tour-dates-pro' ) . '"></span>';
		}
		$o .= '</div><div class="lamtdp-gv__body">';
		if ( $g['show'] ) {
			$o .= '<p class="lamtdp-gv__show"><a href="' . esc_url( $g['show']['url'] ) . '">' . esc_html( $g['show']['city'] . ' · ' . lamtdp_date( $g['show']['date'], 'j M Y' ) ) . '</a></p>';
		} else {
			$o .= '<p class="lamtdp-gv__show">' . esc_html__( 'Whole tour', 'laminate-tour-dates-pro' ) . '</p>';
		}
		$o .= '<h3 class="lamtdp-gv__prize">' . esc_html( $g['title'] ) . '</h3>';
		if ( $g['text'] ) {
			$o .= '<div class="lamtdp-gv__text">' . wp_kses_post( wpautop( $g['text'] ) ) . '</div>';
		}
		$o .= '<p class="lamtdp-gv__meta"><b data-count>' . number_format_i18n( $g['count'] ) . '</b> ' . esc_html( _n( 'fan entered', 'fans entered', $g['count'], 'laminate-tour-dates-pro' ) );
		if ( $g['winners'] > 1 ) {
			/* translators: %d: winners */
			$o .= ' · ' . esc_html( sprintf( __( '%d winners', 'laminate-tour-dates-pro' ), $g['winners'] ) );
		}
		$o .= '</p>';
		if ( $g['open'] ) {
			$o .= '<button type="button" class="lamtd-btn lamtdp-gv__enter" data-enter aria-expanded="false">' . esc_html__( 'Enter to win', 'laminate-tour-dates-pro' ) . '</button>';
			$o .= '<form class="lamtdp-gv__form" data-form hidden novalidate>';
			$o .= '<div class="lamtdp-gv__row"><label><span>' . esc_html__( 'First name', 'laminate-tour-dates-pro' ) . '</span><input name="name" autocomplete="given-name" maxlength="60" required></label>';
			$o .= '<label><span>' . esc_html__( 'Your city', 'laminate-tour-dates-pro' ) . '</span><input name="city" autocomplete="address-level2" maxlength="80"></label></div>';
			$o .= '<label><span>' . esc_html__( 'Email', 'laminate-tour-dates-pro' ) . '</span><input type="email" name="email" autocomplete="email" required></label>';
			if ( $g['question'] ) {
				$o .= '<label><span>' . esc_html( $g['question'] ) . '</span><textarea name="answer" rows="2" maxlength="500" required></textarea></label>';
			}
			$o     .= '<label class="lamtdp-gv__ok"><input type="checkbox" name="consent" value="1" required> <span>';
			$artist = LAMTD_Settings::value( 'artist' );
			$artist = $artist ? $artist : get_bloginfo( 'name' );
			if ( $set['list'] ) {
				/* translators: %s: artist */
				$o .= esc_html( sprintf( __( 'Enter me, and add me to %s\'s email list. I can leave any time.', 'laminate-tour-dates-pro' ), $artist ) );
			} else {
				$o .= esc_html__( 'Enter me. My email is only used for this giveaway.', 'laminate-tour-dates-pro' );
			}
			if ( $g['terms'] ) {
				$o .= ' <button type="button" class="lamtdp-gv__terms-btn" data-terms>' . esc_html__( 'Rules', 'laminate-tour-dates-pro' ) . '</button>';
			}
			$o .= '</span></label>';
			if ( $g['terms'] ) {
				$o .= '<div class="lamtdp-gv__terms" hidden>' . wp_kses_post( wpautop( $g['terms'] ) ) . '</div>';
			}
			$o .= '<input type="text" name="website" class="lamtdp-hp" tabindex="-1" autocomplete="off" aria-hidden="true">';
			$o .= '<button type="submit" class="lamtd-btn lamtdp-gv__go">' . esc_html__( 'Enter', 'laminate-tour-dates-pro' ) . '</button><p class="lamtdp-gv__msg" role="status"></p></form>';
			$o .= '<div class="lamtdp-gv__done" hidden><p class="lamtdp-gv__yay"></p>';
			if ( $set['bonus'] ) {
				$o .= '<p class="lamtdp-gv__bonus"></p><div class="lamtdp-gv__link"><input readonly aria-label="' . esc_attr__( 'Your share link', 'laminate-tour-dates-pro' ) . '"><button type="button" class="lamtd-btn lamtd-btn--line" data-copy>' . esc_html__( 'Copy', 'laminate-tour-dates-pro' ) . '</button></div>';
			}
			$o .= '</div>';
		} else {
			$won = $set['winner'] && $g['drawn'] ? self::winners( $id ) : array();
			if ( $won ) {
				$o .= '<p class="lamtdp-gv__won"><span>' . esc_html( _n( 'Winner', 'Winners', count( $won ), 'laminate-tour-dates-pro' ) ) . '</span> ' . esc_html( implode( ' · ', $won ) ) . '</p>';
			} else {
				$o .= '<p class="lamtdp-gv__won is-soon">' . esc_html__( 'Entries are closed. The winner will be drawn soon.', 'laminate-tour-dates-pro' ) . '</p>';
			}
		}
		return $o . '</div></article>';
	}

	/**
	 * REST route.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/give/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'enter' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Enter a giveaway.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enter( $req ) {
		global $wpdb;
		$id = absint( $req['id'] );
		if ( self::CPT !== get_post_type( $id ) ) {
			return new WP_Error( 'lamtdp_none', __( 'That giveaway has gone.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$g = self::get( $id );
		if ( ! $g['open'] ) {
			return new WP_Error( 'lamtdp_closed', __( 'Entries are closed.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return rest_ensure_response( array( 'state' => 'check' ) );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
		if ( ! is_email( $email ) || '' === $name ) {
			return new WP_Error( 'lamtdp_fields', __( 'Please add your first name and a valid email.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( ! $req->get_param( 'consent' ) ) {
			return new WP_Error( 'lamtdp_consent', __( 'Please tick the box to enter.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$answer = sanitize_textarea_field( (string) $req->get_param( 'answer' ) );
		if ( $g['question'] && '' === trim( $answer ) ) {
			return new WP_Error( 'lamtdp_answer', __( 'Please answer the question.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'lamtdp_rl_give_' . substr( wp_hash( $ip ), 0, 16 );
		$n   = (int) get_transient( $key );
		if ( $n >= 10 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a few minutes.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$t    = self::table();
		$city = sanitize_text_field( (string) $req->get_param( 'city' ) );
		$had  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE give_id = %d AND email = %s", $id, $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $had ) {
			return rest_ensure_response(
				array(
					'state' => 'already',
					'ref'   => $had->ref,
					'count' => self::count( $id ),
				)
			);
		}
		$state = 'in';
		$fan   = null;
		$set   = self::settings();
		if ( $set['list'] && LAMTDP_Alerts::settings()['alerts'] ) {
			// Joining the list sends the usual confirmation email; the entry counts once it's confirmed.
			$r = new WP_REST_Request( 'POST' );
			foreach ( array( 'email', 'city', 'consent' ) as $p ) {
				$r->set_param( $p, 'consent' === $p ? 1 : ( 'email' === $p ? $email : $city ) );
			}
			if ( $g['show'] ) {
				$r->set_param( 'show', $g['show']['id'] );
			}
			$res = LAMTDP_Alerts::signup( $r );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$fan   = LAMTDP_Alerts::fan( $email );
			$state = $fan && 'confirmed' === $fan->status ? 'in' : 'check';
		}
		$via = 0;
		$ref = sanitize_key( (string) $req->get_param( 'ref' ) );
		if ( $ref && $set['bonus'] ) {
			$from = $wpdb->get_row( $wpdb->prepare( "SELECT id, email FROM {$t} WHERE give_id = %d AND ref = %s", $id, $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			if ( $from && strtolower( $from->email ) !== strtolower( $email ) ) {
				$via = (int) $from->id;
			}
		}
		$mine = strtolower( wp_generate_password( 8, false ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'give_id' => $id,
				'fan_id'  => $fan ? (int) $fan->id : 0,
				'name'    => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 ),
				'email'   => $email,
				'city'    => function_exists( 'mb_substr' ) ? mb_substr( $city, 0, 80 ) : substr( $city, 0, 80 ),
				'answer'  => $answer,
				'ref'     => $mine,
				'via'     => $via,
				'status'  => 'in' === $state ? 'valid' : 'pending',
				'created' => current_time( 'mysql', true ),
			)
		);
		if ( $via ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET bonus = LEAST(bonus + 1, %d) WHERE id = %d", (int) $set['bonus'], $via ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		return rest_ensure_response(
			array(
				'state' => $state,
				'ref'   => $mine,
				'count' => self::count( $id ),
			)
		);
	}

	/**
	 * A fan confirmed their email: their pending entries count now.
	 *
	 * @param object $fan Fan.
	 */
	public static function confirmed( $fan ) {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'valid' WHERE email = %s AND status = 'pending'", $fan->email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Draw winners: one ticket per entry plus one per friend who entered through the
	 * fan's link (up to the bonus limit). Past winners of this giveaway are left out.
	 *
	 * @param int $id Giveaway.
	 * @param int $n  How many.
	 * @return int Drawn.
	 */
	public static function draw( $id, $n ) {
		global $wpdb;
		$t     = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, bonus FROM {$t} WHERE give_id = %d AND status = 'valid'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$drawn = 0;
		while ( $rows && $drawn < $n ) {
			$total = 0;
			foreach ( $rows as $r ) {
				$total += 1 + (int) $r->bonus;
			}
			$pick = random_int( 1, $total );
			foreach ( $rows as $i => $r ) {
				$pick -= 1 + (int) $r->bonus;
				if ( $pick <= 0 ) {
					$wpdb->update( $t, array( 'status' => 'winner' ), array( 'id' => $r->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					unset( $rows[ $i ] );
					++$drawn;
					break;
				}
			}
		}
		update_post_meta( $id, '_lamtdp_drawn', current_time( 'mysql', true ) );
		return $drawn;
	}

	/* ------------------------------------------------------------------ Admin */

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Giveaways', 'laminate-tour-dates-pro' ), __( 'Giveaways', 'laminate-tour-dates-pro' ), 'edit_posts', 'lamtdp-give', array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin files.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false === strpos( $hook, 'lamtdp-give' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'lamtdp-give-admin', LAMTDP_URL . 'assets/css/giveaways.css', array(), LAMTDP_VERSION );
	}

	/**
	 * Admin URL.
	 *
	 * @param array $args Query.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=lamtdp-give' ) );
	}

	/**
	 * Admin screen: the list, one giveaway's form, or its entries.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$edit    = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		$entries = isset( $_GET['entries'] ) ? absint( $_GET['entries'] ) : 0;
		$msg     = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
		// phpcs:enable
		$set = self::settings();
		echo '<div class="wrap lamtdp-gva"><h1 class="wp-heading-inline">' . esc_html__( 'Giveaways', 'laminate-tour-dates-pro' ) . '</h1> ';
		if ( ! $edit && ! $entries ) {
			echo '<a class="page-title-action" href="' . esc_url( self::url( array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Add a giveaway', 'laminate-tour-dates-pro' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		$notes = array(
			'saved' => __( 'Saved.', 'laminate-tour-dates-pro' ),
			'drawn' => __( 'Winners drawn. Their names are below; email them from your own inbox.', 'laminate-tour-dates-pro' ),
			'none'  => __( 'No confirmed entries to draw from yet.', 'laminate-tour-dates-pro' ),
		);
		if ( isset( $notes[ $msg ] ) ) {
			echo '<div class="notice notice-' . ( 'none' === $msg ? 'warning' : 'success' ) . '"><p>' . esc_html( $notes[ $msg ] ) . '</p></div>';
		}
		if ( $edit ) {
			self::form( 'new' === $edit ? 0 : absint( $edit ) );
		} elseif ( $entries ) {
			self::entries( $entries );
		} else {
			self::table_screen( $set );
		}
		echo '</div>';
	}

	/**
	 * The list of giveaways plus settings.
	 *
	 * @param array $set Settings.
	 */
	private static function table_screen( $set ) {
		$ids = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		);
		echo '<p class="lamtdp-lede">' . esc_html__( 'Run competitions for the whole tour or one show. Fans enter with their email, and every friend who enters through their link gives them an extra entry. When it closes, draw the winners here.', 'laminate-tour-dates-pro' ) . '</p>';
		echo '<table class="widefat striped lamtdp-gva__table"><thead><tr><th>' . esc_html__( 'Prize', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Show', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Closes', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Entries', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'State', 'laminate-tour-dates-pro' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $ids ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No giveaways yet.', 'laminate-tour-dates-pro' ) . '</td></tr>';
		}
		foreach ( $ids as $id ) {
			$g     = self::get( $id );
			$state = 'draft' === $g['status'] ? __( 'Draft', 'laminate-tour-dates-pro' ) : ( $g['drawn'] ? __( 'Winners drawn', 'laminate-tour-dates-pro' ) : ( $g['open'] ? __( 'Open', 'laminate-tour-dates-pro' ) : __( 'Closed, ready to draw', 'laminate-tour-dates-pro' ) ) );
			echo '<tr><td><b><a href="' . esc_url( self::url( array( 'edit' => $id ) ) ) . '">' . esc_html( $g['title'] ) . '</a></b></td><td>' . esc_html( $g['show'] ? $g['show']['title'] . ', ' . $g['show']['city'] : __( 'Whole tour', 'laminate-tour-dates-pro' ) ) . '</td><td>' . esc_html( $g['closes'] ? $g['closes'] : '–' ) . '</td><td>' . (int) $g['count'] . '</td><td><span class="lamtdp-gva__state is-' . esc_attr( $g['drawn'] ? 'drawn' : ( $g['open'] ? 'open' : 'closed' ) ) . '">' . esc_html( $state ) . '</span></td><td><a class="button button-small" href="' . esc_url( self::url( array( 'entries' => $id ) ) ) . '">' . esc_html__( 'Entries and draw', 'laminate-tour-dates-pro' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lamtdp-card lamtdp-fanset lamtdp-gva__card"><input type="hidden" name="action" value="lamtdp_give"><input type="hidden" name="do" value="settings">';
		wp_nonce_field( 'lamtdp_give' );
		echo '<h2>' . esc_html__( 'Settings', 'laminate-tour-dates-pro' ) . '</h2><p>';
		echo '<label><input type="checkbox" name="on" value="1" ' . checked( $set['on'], 1, false ) . '> ' . esc_html__( 'Show giveaways on the site', 'laminate-tour-dates-pro' ) . '</label><br>';
		echo '<label><input type="checkbox" name="list" value="1" ' . checked( $set['list'], 1, false ) . '> ' . esc_html__( 'Entering adds fans to your email list (they confirm their email, and only confirmed entries can win)', 'laminate-tour-dates-pro' ) . '</label><br>';
		echo '<label><input type="checkbox" name="winner" value="1" ' . checked( $set['winner'], 1, false ) . '> ' . esc_html__( 'Show winners\' first name and city once drawn', 'laminate-tour-dates-pro' ) . '</label><br>';
		echo '<label>' . esc_html__( 'Extra entries for sharing, up to', 'laminate-tour-dates-pro' ) . ' <input type="number" min="0" max="50" class="small-text" name="bonus" value="' . (int) $set['bonus'] . '"> ' . esc_html__( '(0 turns it off)', 'laminate-tour-dates-pro' ) . '</label></p>';
		$page = self::page_url();
		echo '<p>' . ( $page ? esc_html__( 'Your giveaways page:', 'laminate-tour-dates-pro' ) . ' <a href="' . esc_url( $page ) . '" target="_blank">' . esc_html( $page ) . '</a>' : '<button type="submit" name="make_page" value="1" class="button">' . esc_html__( 'Create the Giveaways page', 'laminate-tour-dates-pro' ) . '</button> <span class="description">' . esc_html__( 'Or put [laminate_giveaways] on any page.', 'laminate-tour-dates-pro' ) . '</span>' ) . '</p>';
		submit_button( __( 'Save settings', 'laminate-tour-dates-pro' ) );
		echo '</form>';
	}

	/**
	 * Add or edit a giveaway.
	 *
	 * @param int $id Giveaway, or 0.
	 */
	private static function form( $id ) {
		$g     = $id ? self::get( $id ) : null;
		$shows = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'posts_per_page' => 300,
				'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_lamtd_date',
						'value'   => LAMTD_Show::today(),
						'compare' => '>=',
					),
				),
			)
		);
		$img   = $id ? (int) get_post_thumbnail_id( $id ) : 0;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lamtdp-card lamtdp-fanset lamtdp-gva__card lamtdp-gva__form"><input type="hidden" name="action" value="lamtdp_give"><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( 'lamtdp_give' );
		echo '<h2>' . esc_html( $id ? __( 'Edit giveaway', 'laminate-tour-dates-pro' ) : __( 'New giveaway', 'laminate-tour-dates-pro' ) ) . '</h2>';
		echo '<p><label>' . esc_html__( 'Prize', 'laminate-tour-dates-pro' ) . '<br><input type="text" name="title" class="large-text" required value="' . esc_attr( $g ? $g['title'] : '' ) . '" placeholder="' . esc_attr__( 'Win 2 tickets and a meet and greet', 'laminate-tour-dates-pro' ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Details', 'laminate-tour-dates-pro' ) . '<br><textarea name="text" rows="4" class="large-text">' . esc_textarea( $g ? $g['text'] : '' ) . '</textarea></label></p>';
		echo '<div class="lamtdp-gva__cols"><p><label>' . esc_html__( 'Show', 'laminate-tour-dates-pro' ) . '<br><select name="show"><option value="0">' . esc_html__( 'Whole tour', 'laminate-tour-dates-pro' ) . '</option>';
		foreach ( $shows as $p ) {
			$s = LAMTD_Show::get( $p );
			echo '<option value="' . (int) $p->ID . '" ' . selected( $g && $g['show'] && (int) $g['show']['id'] === $p->ID, true, false ) . '>' . esc_html( wp_date( 'j M Y', strtotime( $s['date'] . ' 12:00' ) ) . ' · ' . $s['title'] . ', ' . $s['city'] ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Entries close', 'laminate-tour-dates-pro' ) . '<br><input type="datetime-local" name="closes" value="' . esc_attr( $g && $g['closes'] ? str_replace( ' ', 'T', $g['closes'] ) : '' ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Winners', 'laminate-tour-dates-pro' ) . '<br><input type="number" min="1" max="100" name="winners" class="small-text" value="' . (int) ( $g ? $g['winners'] : 1 ) . '"></label></p></div>';
		echo '<p><label>' . esc_html__( 'Question for fans (optional)', 'laminate-tour-dates-pro' ) . '<br><input type="text" name="question" class="large-text" value="' . esc_attr( $g ? $g['question'] : '' ) . '" placeholder="' . esc_attr__( 'Which song do you want to hear?', 'laminate-tour-dates-pro' ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Rules', 'laminate-tour-dates-pro' ) . '<br><textarea name="terms" rows="4" class="large-text" placeholder="' . esc_attr__( 'Who can enter, how winners are picked and told, and anything else the law where you are asks for.', 'laminate-tour-dates-pro' ) . '">' . esc_textarea( $g ? $g['terms'] : '' ) . '</textarea></label></p>';
		echo '<p class="lamtdp-gva__img"><span data-preview>' . ( $img ? wp_get_attachment_image( $img, array( 120, 80 ) ) : '' ) . '</span><input type="hidden" name="image" value="' . (int) $img . '" data-img> <button type="button" class="button" data-pick>' . esc_html__( 'Choose a picture', 'laminate-tour-dates-pro' ) . '</button></p>';
		echo '<p><label><input type="checkbox" name="publish" value="1" ' . checked( ! $g || 'publish' === $g['status'], true, false ) . '> ' . esc_html__( 'Live on the site', 'laminate-tour-dates-pro' ) . '</label></p>';
		submit_button( __( 'Save giveaway', 'laminate-tour-dates-pro' ) );
		echo '</form>';
		?>
		<script>
		document.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-pick]' );
			if ( ! b || ! window.wp || ! wp.media ) {
				return;
			}
			var p = b.parentNode, f = wp.media( { library: { type: 'image' }, multiple: false } );
			f.on( 'select', function () {
				var a = f.state().get( 'selection' ).first().toJSON();
				p.querySelector( '[data-img]' ).value = a.id;
				p.querySelector( '[data-preview]' ).innerHTML = '<img src="' + a.url + '" width="120" alt="">';
			} );
			f.open();
		} );
		</script>
		<?php
	}

	/**
	 * Entries and the draw.
	 *
	 * @param int $id Giveaway.
	 */
	private static function entries( $id ) {
		global $wpdb;
		if ( self::CPT !== get_post_type( $id ) ) {
			return;
		}
		$g    = self::get( $id );
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE give_id = %d ORDER BY status = 'winner' DESC, bonus DESC, id DESC LIMIT 500", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$ok   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE give_id = %d AND status = 'valid'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		echo '<p><a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'All giveaways', 'laminate-tour-dates-pro' ) . '</a></p><h2>' . esc_html( $g['title'] ) . '</h2>';
		/* translators: 1: entries, 2: confirmed */
		echo '<p>' . esc_html( sprintf( __( '%1$d entries, %2$d confirmed and in the draw.', 'laminate-tour-dates-pro' ), $g['count'], $ok ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lamtdp-gva__draw"><input type="hidden" name="action" value="lamtdp_give"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( 'lamtdp_give' );
		echo '<label>' . esc_html__( 'Draw', 'laminate-tour-dates-pro' ) . ' <input type="number" min="1" max="100" class="small-text" name="n" value="' . (int) $g['winners'] . '"> ' . esc_html__( 'winner(s)', 'laminate-tour-dates-pro' ) . '</label> <button type="submit" name="do" value="draw" class="button button-primary">' . esc_html( $g['drawn'] ? __( 'Draw more', 'laminate-tour-dates-pro' ) : __( 'Draw winners', 'laminate-tour-dates-pro' ) ) . '</button> <button type="submit" name="do" value="csv" class="button">' . esc_html__( 'Download CSV', 'laminate-tour-dates-pro' ) . '</button>';
		if ( $g['open'] ) {
			echo ' <span class="description">' . esc_html__( 'Drawing now also closes entries.', 'laminate-tour-dates-pro' ) . '</span>';
		}
		echo '</form>';
		echo '<table class="widefat striped lamtdp-gva__table"><thead><tr><th>' . esc_html__( 'Name', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Email', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'City', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Answer', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'Friends who entered', 'laminate-tour-dates-pro' ) . '</th><th>' . esc_html__( 'State', 'laminate-tour-dates-pro' ) . '</th></tr></thead><tbody>';
		$label = array(
			'pending' => __( 'Waiting for email confirmation', 'laminate-tour-dates-pro' ),
			'valid'   => __( 'In the draw', 'laminate-tour-dates-pro' ),
			'winner'  => __( 'Winner', 'laminate-tour-dates-pro' ),
		);
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No entries yet.', 'laminate-tour-dates-pro' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr class="is-' . esc_attr( $r->status ) . '"><td>' . esc_html( $r->name ) . '</td><td>' . esc_html( $r->email ) . '</td><td>' . esc_html( $r->city ) . '</td><td>' . esc_html( wp_trim_words( (string) $r->answer, 18 ) ) . '</td><td>' . (int) $r->bonus . '</td><td><span class="lamtdp-gva__state is-' . esc_attr( $r->status ) . '">' . esc_html( isset( $label[ $r->status ] ) ? $label[ $r->status ] : $r->status ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Save, draw, export, settings.
	 */
	public static function handle() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_give' );
		global $wpdb;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( 'settings' === $do ) {
			$set           = self::settings();
			$set['on']     = empty( $_POST['on'] ) ? 0 : 1;
			$set['list']   = empty( $_POST['list'] ) ? 0 : 1;
			$set['winner'] = empty( $_POST['winner'] ) ? 0 : 1;
			$set['bonus']  = isset( $_POST['bonus'] ) ? min( 50, absint( $_POST['bonus'] ) ) : 5;
			if ( ! empty( $_POST['make_page'] ) && ! self::page_url() ) {
				$pid = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => __( 'Giveaways', 'laminate-tour-dates-pro' ),
						'post_content' => '<!-- wp:shortcode -->[laminate_giveaways]<!-- /wp:shortcode -->',
					)
				);
				if ( $pid && ! is_wp_error( $pid ) ) {
					$set['page'] = (int) $pid;
				}
			}
			update_option( self::OPTION, $set );
			wp_safe_redirect( self::url( array( 'msg' => 'saved' ) ) );
			exit;
		}
		if ( 'save' === $do ) {
			$data = array(
				'post_type'    => self::CPT,
				'post_title'   => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'post_content' => isset( $_POST['text'] ) ? wp_kses_post( wp_unslash( $_POST['text'] ) ) : '',
				'post_status'  => empty( $_POST['publish'] ) ? 'draft' : 'publish',
			);
			if ( $id && self::CPT === get_post_type( $id ) ) {
				$data['ID'] = $id;
				wp_update_post( $data );
			} else {
				$id = (int) wp_insert_post( $data );
			}
			if ( $id ) {
				$closes = isset( $_POST['closes'] ) ? sanitize_text_field( wp_unslash( $_POST['closes'] ) ) : '';
				$closes = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $closes ) ? str_replace( 'T', ' ', substr( $closes, 0, 16 ) ) : '';
				update_post_meta( $id, '_lamtdp_show', isset( $_POST['show'] ) ? absint( $_POST['show'] ) : 0 );
				update_post_meta( $id, '_lamtdp_closes', $closes );
				update_post_meta( $id, '_lamtdp_winners', isset( $_POST['winners'] ) ? max( 1, absint( $_POST['winners'] ) ) : 1 );
				update_post_meta( $id, '_lamtdp_question', isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '' );
				update_post_meta( $id, '_lamtdp_terms', isset( $_POST['terms'] ) ? wp_kses_post( wp_unslash( $_POST['terms'] ) ) : '' );
				$img = isset( $_POST['image'] ) ? absint( $_POST['image'] ) : 0;
				if ( $img ) {
					set_post_thumbnail( $id, $img );
				} else {
					delete_post_thumbnail( $id );
				}
			}
			wp_safe_redirect( self::url( array( 'msg' => 'saved' ) ) );
			exit;
		}
		if ( 'draw' === $do && $id ) {
			$n   = isset( $_POST['n'] ) ? max( 1, min( 100, absint( $_POST['n'] ) ) ) : 1;
			$got = self::draw( $id, $n );
			wp_safe_redirect(
				self::url(
					array(
						'entries' => $id,
						'msg'     => $got ? 'drawn' : 'none',
					)
				)
			);
			exit;
		}
		if ( 'csv' === $do && $id ) {
			$t    = self::table();
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, email, city, answer, bonus, status, created FROM {$t} WHERE give_id = %d ORDER BY id", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="giveaway-' . $id . '-entries.csv"' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			fputcsv( $out, array( 'name', 'email', 'city', 'answer', 'friends', 'state', 'entered' ) );
			foreach ( $rows as $r ) {
				fputcsv( $out, array_map( array( 'LAMTDP_Alerts', 'csv_safe' ), $r ) );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		}
		wp_safe_redirect( self::url() );
		exit;
	}
}
