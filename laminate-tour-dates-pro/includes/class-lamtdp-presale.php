<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Fan-club presale codes: the artist adds the code from their ticket company,
 * and Laminate emails it to the fan list when the presale opens.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Presale codes.
 */
class LAMTDP_Presale {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
		LAMTDP_Sections::add( 'presale', __( 'Fan presale code (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'panel' ), 'top', 20 );
		add_filter( 'lamtd_row_attr', array( __CLASS__, 'row_attr' ), 10, 2 );
		add_filter( 'lamtdp_alerts_show_box', array( __CLASS__, 'hide_notify' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'lamtdp_presale_send', array( __CLASS__, 'send' ) );
		add_action( 'lamtdp_alerts_hourly', array( __CLASS__, 'catch_up' ) );
		add_action( 'lamtdp_fan_confirmed', array( __CLASS__, 'confirmed' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-presale', LAMTDP_URL . 'assets/css/presale.css', array( 'lamtd', 'lamtdp-alerts' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-presale', LAMTDP_URL . 'assets/js/presale.js', array( 'lamtdp-alerts' ), LAMTDP_VERSION, true );
	}

	/**
	 * A show's presale, or null when it has none.
	 *
	 * @param int $id Show ID.
	 * @return array|null { code, start, end, url, who, lead, sent, state }.
	 */
	public static function get( $id ) {
		$code = (string) get_post_meta( $id, '_lamtdp_ps_code', true );
		$from = self::ts( get_post_meta( $id, '_lamtdp_ps_start', true ) );
		if ( '' === $code || ! $from ) {
			return null;
		}
		$to  = self::ts( get_post_meta( $id, '_lamtdp_ps_end', true ) );
		$now = time();
		return array(
			'code'  => $code,
			'start' => $from,
			'end'   => $to,
			'url'   => (string) get_post_meta( $id, '_lamtdp_ps_url', true ),
			'name'  => (string) get_post_meta( $id, '_lamtdp_ps_name', true ),
			'who'   => 'near' === get_post_meta( $id, '_lamtdp_ps_who', true ) ? 'near' : 'all',
			'lead'  => (int) get_post_meta( $id, '_lamtdp_ps_lead', true ),
			'sent'  => (int) get_post_meta( $id, '_lamtdp_ps_sent', true ),
			'state' => $now < $from ? 'soon' : ( $to && $now >= $to ? 'over' : 'on' ),
		);
	}

	/**
	 * Timestamp from a datetime-local value in the site's timezone.
	 *
	 * @param string $v Y-m-d\TH:i.
	 * @return int
	 */
	private static function ts( $v ) {
		if ( ! $v ) {
			return 0;
		}
		$dt = date_create_immutable( str_replace( 'T', ' ', $v ), wp_timezone() );
		return $dt ? $dt->getTimestamp() : 0;
	}

	/**
	 * The presale's name, e.g. "Fan presale".
	 *
	 * @param array $p Presale.
	 * @return string
	 */
	private static function name( $p ) {
		return $p['name'] ? $p['name'] : __( 'Fan presale', 'laminate-tour-dates-pro' );
	}

	/**
	 * When, in words.
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	private static function when( $ts ) {
		return lamtdp_date( $ts, 'D j M' ) . ', ' . wp_date( get_option( 'time_format' ), $ts );
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * The presale box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp-presale', __( 'Fan presale code', 'laminate-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), LAMTD_Post_Types::SHOW, 'side' );
	}

	/**
	 * Presale fields.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'lamtdp_presale', 'lamtdp_presale_nonce' );
		$m   = function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, '_lamtdp_ps_' . $k, true );
		};
		$km  = (int) LAMTDP_Alerts::settings()['alerts_km'];
		$who = 'near' === $m( 'who' ) ? 'near' : 'all';
		echo '<p class="description">' . esc_html__( 'Got a presale code from your ticket company? Add it here. Laminate emails it to your fan list when the presale opens, and fans can ask for it on the show page. The code never appears on your site.', 'laminate-tour-dates-pro' ) . '</p>';
		echo '<p><label for="lamtdp-ps-code"><b>' . esc_html__( 'Code', 'laminate-tour-dates-pro' ) . '</b></label><br><input type="text" id="lamtdp-ps-code" name="lamtdp_ps_code" class="widefat" autocomplete="off" spellcheck="false" value="' . esc_attr( $m( 'code' ) ) . '" placeholder="SATELLITE27"></p>';
		echo '<p><label for="lamtdp-ps-start"><b>' . esc_html__( 'Opens', 'laminate-tour-dates-pro' ) . '</b></label><br><input type="datetime-local" id="lamtdp-ps-start" name="lamtdp_ps_start" class="widefat" value="' . esc_attr( $m( 'start' ) ) . '"></p>';
		echo '<p><label for="lamtdp-ps-end"><b>' . esc_html__( 'Closes', 'laminate-tour-dates-pro' ) . '</b></label><br><input type="datetime-local" id="lamtdp-ps-end" name="lamtdp_ps_end" class="widefat" value="' . esc_attr( $m( 'end' ) ) . '"></p>';
		echo '<p><label for="lamtdp-ps-url"><b>' . esc_html__( 'Presale ticket link', 'laminate-tour-dates-pro' ) . '</b></label><br><input type="url" id="lamtdp-ps-url" name="lamtdp_ps_url" class="widefat" value="' . esc_attr( $m( 'url' ) ) . '" placeholder="' . esc_attr__( 'Leave empty to use the ticket link', 'laminate-tour-dates-pro' ) . '"></p>';
		echo '<p><label for="lamtdp-ps-name"><b>' . esc_html__( 'Name', 'laminate-tour-dates-pro' ) . '</b></label><br><input type="text" id="lamtdp-ps-name" name="lamtdp_ps_name" class="widefat" value="' . esc_attr( $m( 'name' ) ) . '" placeholder="' . esc_attr__( 'Fan presale', 'laminate-tour-dates-pro' ) . '"></p>';
		echo '<fieldset><legend><b>' . esc_html__( 'Email it to', 'laminate-tour-dates-pro' ) . '</b></legend>';
		echo '<label><input type="radio" name="lamtdp_ps_who" value="all"' . checked( $who, 'all', false ) . '> ' . esc_html__( 'Everyone on the list', 'laminate-tour-dates-pro' ) . '</label><br>';
		/* translators: %d: km */
		echo '<label><input type="radio" name="lamtdp_ps_who" value="near"' . checked( $who, 'near', false ) . '> ' . esc_html( sprintf( __( 'Fans within %d km', 'laminate-tour-dates-pro' ), $km ) ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Fans who ask for the code on the show page always get it.', 'laminate-tour-dates-pro' ) . '</p></fieldset>';
		$lead = (int) $m( 'lead' );
		echo '<p><label for="lamtdp-ps-lead"><b>' . esc_html__( 'Send it', 'laminate-tour-dates-pro' ) . '</b></label><br><select id="lamtdp-ps-lead" name="lamtdp_ps_lead" class="widefat">';
		foreach ( array(
			0               => __( 'When the presale opens', 'laminate-tour-dates-pro' ),
			HOUR_IN_SECONDS => __( '1 hour before it opens', 'laminate-tour-dates-pro' ),
			DAY_IN_SECONDS  => __( 'The day before', 'laminate-tour-dates-pro' ),
		) as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $lead, $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		$p = self::get( $post->ID );
		if ( $p ) {
			if ( $p['sent'] ) {
				/* translators: %s: date and time */
				$line = sprintf( __( 'Emailed to your list on %s.', 'laminate-tour-dates-pro' ), self::when( $p['sent'] ) );
			} else {
				$n = count( self::audience( $post->ID, $p ) );
				/* translators: 1: number of fans, 2: date and time */
				$line = sprintf( _n( 'Goes to %1$d fan on %2$s.', 'Goes to %1$d fans on %2$s.', $n, 'laminate-tour-dates-pro' ), $n, self::when( max( time(), $p['start'] - $p['lead'] ) ) );
			}
			echo '<p class="lamtdp-ps-status"><b>' . esc_html( $line ) . '</b></p>';
		}
	}

	/**
	 * Save the presale and schedule the email.
	 *
	 * @param int $post_id Show.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['lamtdp_presale_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtdp_presale_nonce'] ) ), 'lamtdp_presale' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$before = self::get( $post_id );
		$in     = function ( $k ) {
			return isset( $_POST[ 'lamtdp_ps_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'lamtdp_ps_' . $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		};
		$vals   = array(
			'code'  => substr( preg_replace( '/\s+/', '', $in( 'code' ) ), 0, 64 ),
			'start' => preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $in( 'start' ) ) ? $in( 'start' ) : '',
			'end'   => preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $in( 'end' ) ) ? $in( 'end' ) : '',
			'url'   => esc_url_raw( $in( 'url' ) ),
			'name'  => $in( 'name' ),
			'who'   => 'near' === $in( 'who' ) ? 'near' : '',
			'lead'  => in_array( (int) $in( 'lead' ), array( HOUR_IN_SECONDS, DAY_IN_SECONDS ), true ) ? (string) (int) $in( 'lead' ) : '',
		);
		foreach ( $vals as $k => $v ) {
			if ( '' === $v ) {
				delete_post_meta( $post_id, '_lamtdp_ps_' . $k );
			} else {
				update_post_meta( $post_id, '_lamtdp_ps_' . $k, $v );
			}
		}
		$p = self::get( $post_id );
		// A new code or a new start time is a new presale: send it again.
		if ( $before && $p && ( $before['code'] !== $p['code'] || $before['start'] !== $p['start'] ) && $p['start'] > time() ) {
			delete_post_meta( $post_id, '_lamtdp_ps_sent' );
			$p['sent'] = 0;
		}
		self::schedule( $post_id, $p );
	}

	/**
	 * Schedule (or reschedule) the presale email.
	 *
	 * @param int        $id Show.
	 * @param array|null $p  Presale.
	 */
	private static function schedule( $id, $p ) {
		wp_clear_scheduled_hook( 'lamtdp_presale_send', array( $id ) );
		if ( ! $p || $p['sent'] || 'over' === $p['state'] || 'publish' !== get_post_status( $id ) ) {
			return;
		}
		wp_schedule_single_event( max( time() + 30, $p['start'] - $p['lead'] ), 'lamtdp_presale_send', array( $id ) );
	}

	/**
	 * Who gets the presale email.
	 *
	 * @param int   $id Show.
	 * @param array $p  Presale.
	 * @return int[] Fan IDs.
	 */
	public static function audience( $id, $p ) {
		global $wpdb;
		$set  = LAMTDP_Alerts::settings();
		$fans = 'near' === $p['who'] ? LAMTDP_Alerts::audience( $id, $set['alerts_km'] ) : LAMTDP_Alerts::audience( 0 );
		// Plus everyone who asked for it on the show page.
		$t     = $wpdb->prefix . 'lamtdp_watch';
		$f     = $wpdb->prefix . 'lamtdp_fans';
		$asked = $wpdb->get_col( $wpdb->prepare( "SELECT w.fan_id FROM {$t} w JOIN {$f} f ON f.id = w.fan_id WHERE w.show_id = %d AND f.status = 'confirmed'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return array_values( array_unique( array_merge( $fans, array_map( 'intval', $asked ) ) ) );
	}

	/**
	 * The presale email.
	 *
	 * @param array $s    Show.
	 * @param array $p    Presale.
	 * @param int[] $fans Fan IDs.
	 * @param bool  $one  A single fan asked for it.
	 * @return int Queued.
	 */
	private static function mail( $s, $p, $fans, $one = false ) {
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		$open   = time() >= $p['start'];
		/* translators: 1: artist, 2: city */
		$subject = sprintf( __( '%1$s presale code: %2$s', 'laminate-tour-dates-pro' ), $artist, $s['city'] );
		if ( $open ) {
			$body = $p['end']
				/* translators: %s: date and time */
				? sprintf( __( 'The presale is on now, until %s.', 'laminate-tour-dates-pro' ), self::when( $p['end'] ) )
				: __( 'The presale is on now.', 'laminate-tour-dates-pro' );
		} else {
			/* translators: %s: date and time */
			$body = sprintf( __( 'The presale opens %s.', 'laminate-tour-dates-pro' ), self::when( $p['start'] ) );
		}
		$body .= ' ' . __( 'Enter this code when you buy. Please keep it to yourself: it\'s just for you.', 'laminate-tour-dates-pro' );
		$url   = $p['url'] ? $p['url'] : ( $s['ticket_url'] ? $s['ticket_url'] : $s['url'] );
		return LAMTDP_Alerts::queue(
			array(
				'kind'    => 'presale',
				'subject' => $subject,
				/* translators: %s: presale name */
				'head'    => sprintf( __( 'Your %s code', 'laminate-tour-dates-pro' ), strtolower( self::name( $p ) ) ),
				'body'    => $body,
				'code'    => $p['code'],
				'show'    => (int) $s['id'],
				'btn'     => array( $open ? __( 'Get presale tickets', 'laminate-tour-dates-pro' ) : __( 'Save the link', 'laminate-tour-dates-pro' ), $url ),
				'fans'    => $fans,
				'quiet'   => $one,
				/* translators: %s: city */
				'label'   => sprintf( __( 'Presale code, %s', 'laminate-tour-dates-pro' ), $s['city'] ),
			)
		);
	}

	/**
	 * Scheduled: email the code to the list.
	 *
	 * @param int $id Show.
	 */
	public static function send( $id ) {
		$p = self::get( $id );
		if ( ! $p || $p['sent'] || 'over' === $p['state'] || 'publish' !== get_post_status( $id ) || time() < $p['start'] - $p['lead'] - 60 ) {
			return;
		}
		$s = LAMTD_Show::get( $id );
		if ( $s['past'] || 'cancelled' === $s['status'] ) {
			return;
		}
		update_post_meta( $id, '_lamtdp_ps_sent', time() );
		self::mail( $s, $p, self::audience( $id, $p ) );
	}

	/**
	 * Hourly: send any presale whose scheduled email was missed.
	 */
	public static function catch_up() {
		$ids = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_lamtdp_ps_code',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_lamtdp_ps_sent',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			if ( ! wp_next_scheduled( 'lamtdp_presale_send', array( $id ) ) ) {
				self::send( $id );
			}
		}
	}

	/**
	 * A fan confirmed: send codes they asked for that are already out.
	 *
	 * @param object $fan Fan.
	 */
	public static function confirmed( $fan ) {
		global $wpdb;
		$t   = $wpdb->prefix . 'lamtdp_watch';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT show_id FROM {$t} WHERE fan_id = %d", $fan->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			$p = self::get( (int) $id );
			if ( $p && $p['sent'] && 'over' !== $p['state'] ) {
				self::mail( LAMTD_Show::get( (int) $id ), $p, array( (int) $fan->id ), true );
			}
		}
	}

	/* ---------------------------------------------------------------- Fans */

	/**
	 * REST route.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/presale',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ask' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A fan asks for the code on the show page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ask( $req ) {
		global $wpdb;
		$id = absint( $req->get_param( 'show' ) );
		$p  = $id && LAMTD_Post_Types::SHOW === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? self::get( $id ) : null;
		if ( ! $p || 'over' === $p['state'] ) {
			return new WP_Error( 'lamtdp_presale', __( 'This presale has ended.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		// Sign-up, consent, rate limits and confirmation emails all go through tour alerts.
		$res = LAMTDP_Alerts::signup( $req );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$state = $res->get_data()['state'];
		if ( 'watching' !== $state && 'already' !== $state ) {
			return rest_ensure_response( array( 'state' => 'check' ) );
		}
		// Already a confirmed fan (now also watching this show).
		$fan = LAMTDP_Alerts::fan( sanitize_email( (string) $req->get_param( 'email' ) ) );
		if ( ! $fan ) {
			return rest_ensure_response( array( 'state' => 'check' ) );
		}
		if ( ! $p['sent'] ) {
			return rest_ensure_response( array( 'state' => 'later' ) );
		}
		$key = 'lamtdp_ps_' . $id . '_' . $fan->id;
		if ( ! get_transient( $key ) ) {
			set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
			self::mail( LAMTD_Show::get( $id ), $p, array( (int) $fan->id ), true );
		}
		return rest_ensure_response( array( 'state' => 'sent' ) );
	}

	/**
	 * Hide the plain "Notify me" box when the show has a presale.
	 *
	 * @param bool  $show Show the box.
	 * @param array $s    Show.
	 * @return bool
	 */
	public static function hide_notify( $show, $s ) {
		$p = self::get( (int) $s['id'] );
		return $p && 'over' !== $p['state'] ? false : $show;
	}

	/**
	 * "Fan presale" on the list row while it's on.
	 *
	 * @param array $attr Row data attributes.
	 * @param array $s    Show.
	 * @return array
	 */
	public static function row_attr( $attr, $s ) {
		$p = self::get( (int) $s['id'] );
		if ( $p && 'on' === $p['state'] && ! $s['past'] && empty( $attr['tonight'] ) ) {
			$attr['tonight'] = self::name( $p );
			wp_enqueue_style( 'lamtdp-tonight' );
		}
		return $attr;
	}

	/**
	 * The presale panel on the show page.
	 *
	 * @param string $html Earlier sections.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function panel( $html, $s ) {
		$p = self::get( (int) $s['id'] );
		if ( ! $p || 'over' === $p['state'] || $s['past'] || 'cancelled' === $s['status'] || ! LAMTDP_Alerts::settings()['alerts'] ) {
			return $html;
		}
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		$on     = 'on' === $p['state'];
		$uid    = 'lamtdp-ps' . (int) $s['id'];
		$name   = self::name( $p );
		if ( $on ) {
			/* translators: %s: presale name */
			$title = sprintf( __( '%s is on now', 'laminate-tour-dates-pro' ), $name );
			/* translators: %s: date and time */
			$sub = $p['end'] ? sprintf( __( 'Ends %s. Get the code by email, then buy before general sale.', 'laminate-tour-dates-pro' ), self::when( $p['end'] ) ) : __( 'Get the code by email, then buy before general sale.', 'laminate-tour-dates-pro' );
		} else {
			/* translators: 1: presale name, 2: date and time */
			$title = sprintf( __( '%1$s opens %2$s', 'laminate-tour-dates-pro' ), $name, self::when( $p['start'] ) );
			$sub   = __( 'Fans on our list get the code by email before anyone else can buy.', 'laminate-tour-dates-pro' );
		}
		$msgs   = array(
			'sent'  => __( 'Sent! Check your inbox for your code.', 'laminate-tour-dates-pro' ),
			'later' => __( 'You\'re in. We\'ll email your code before the presale opens.', 'laminate-tour-dates-pro' ),
			'check' => $on ? __( 'Nearly there! Confirm your email and we\'ll send your code straight away.', 'laminate-tour-dates-pro' ) : __( 'Nearly there! Confirm your email and we\'ll send your code before the presale opens.', 'laminate-tour-dates-pro' ),
		);
		$labels = array(
			'd' => _x( 'd', 'days, short', 'laminate-tour-dates-pro' ),
			'h' => _x( 'h', 'hours, short', 'laminate-tour-dates-pro' ),
			'm' => _x( 'm', 'minutes, short', 'laminate-tour-dates-pro' ),
			's' => _x( 's', 'seconds, short', 'laminate-tour-dates-pro' ),
		);
		$url    = $p['url'] ? $p['url'] : $s['ticket_url'];

		$out  = '<form class="lamtdp-alerts lamtdp-presale' . ( $on ? ' is-on' : '' ) . '" id="lamtdp-alerts" data-lamtdp-alerts data-endpoint="presale" data-show="' . esc_attr( $s['id'] ) . '" data-msgs="' . esc_attr( wp_json_encode( $msgs ) ) . '" novalidate>';
		$out .= '<div class="lamtdp-alerts__text"><span class="lamtdp-presale__key" aria-hidden="true"></span><div>';
		$out .= '<p class="lamtdp-presale__pill"><i></i>' . esc_html( $on ? __( 'Presale live', 'laminate-tour-dates-pro' ) : $name ) . '</p>';
		$out .= '<p class="lamtdp-alerts__t">' . esc_html( $title ) . '</p><p class="lamtdp-alerts__s">' . esc_html( $sub ) . '</p>';
		$at   = $on ? $p['end'] : $p['start'];
		if ( $at ) {
			$out .= '<p class="lamtdp-presale__clock" data-lamtdp-clock="' . esc_attr( $at * 1000 ) . '" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '" aria-hidden="true"></p>';
		}
		$out .= '</div></div>';
		$out .= '<div class="lamtdp-alerts__fields" data-lamtdp-fields>';
		$out .= '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-e">' . esc_html__( 'Email', 'laminate-tour-dates-pro' ) . '</label><input id="' . esc_attr( $uid ) . '-e" class="lamtd-input" type="email" name="email" autocomplete="email" placeholder="' . esc_attr__( 'Your email', 'laminate-tour-dates-pro' ) . '" required>';
		$out .= '<button class="lamtd-btn" type="submit">' . esc_html__( 'Send me the code', 'laminate-tour-dates-pro' ) . '</button>';
		$out .= '<label class="lamtdp-alerts__hp" aria-hidden="true">Website <input name="website" tabindex="-1" autocomplete="off"></label>';
		/* translators: %s: artist name */
		$out .= '<label class="lamtdp-alerts__ok"><input type="checkbox" name="consent" value="1" required> <span>' . esc_html( sprintf( __( 'Email me the code and news about %s shows. I can unsubscribe any time.', 'laminate-tour-dates-pro' ), $artist ) ) . '</span></label>';
		if ( $on && $url ) {
			$out .= '<p class="lamtdp-presale__have">' . esc_html__( 'Got your code?', 'laminate-tour-dates-pro' ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy presale tickets', 'laminate-tour-dates-pro' ) . '</a></p>';
		}
		$out .= '</div>';
		// Back from the confirmation link.
		$back = isset( $_GET['lamtdp_alert'] ) && 'confirmed' === $_GET['lamtdp_alert'] && $p['sent']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$out .= '<p class="lamtdp-alerts__msg" data-lamtdp-msg role="status" aria-live="polite">' . ( $back ? esc_html__( 'You\'re confirmed. Your code is on its way to your inbox.', 'laminate-tour-dates-pro' ) : '' ) . '</p>';
		$out .= '</form>';

		wp_enqueue_style( 'lamtdp-alerts' );
		wp_enqueue_script( 'lamtdp-alerts' );
		wp_enqueue_style( 'lamtdp-presale' );
		wp_enqueue_script( 'lamtdp-presale' );
		return $html . $out;
	}
}
