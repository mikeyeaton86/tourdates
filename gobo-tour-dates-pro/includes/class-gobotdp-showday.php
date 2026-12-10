<?php
/**
 * Show-day mode: on the day, a show's page becomes a live guide for the night.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tonight panel, set times and venue essentials.
 */
class GOBOTDP_Showday {

	/**
	 * Venue essentials kept with each show: meta key => label.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'day_msg' => __( 'Message for fans on the day', 'gobo-tour-dates-pro' ),
			'sched'   => __( 'Running order', 'gobo-tour-dates-pro' ),
			'address' => __( 'Venue address', 'gobo-tour-dates-pro' ),
			'getting' => __( 'Getting there', 'gobo-tour-dates-pro' ),
			'bags'    => __( 'Bags and entry', 'gobo-tour-dates-pro' ),
			'merch'   => __( 'Merch', 'gobo-tour-dates-pro' ),
			'note'    => __( 'Good to know', 'gobo-tour-dates-pro' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . GOBOTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
		GOBOTDP_Sections::add( 'showday', __( 'Show-day panel (Pro)', 'gobo-tour-dates-pro' ), array( __CLASS__, 'panel' ), 'top', 10 );
		add_filter( 'gobotd_row_attr', array( __CLASS__, 'row_attr' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'gobotdp-tonight', GOBOTDP_URL . 'assets/css/tonight.css', array( 'gobotd' ), GOBOTDP_VERSION );
		wp_register_script( 'gobotdp-tonight', GOBOTDP_URL . 'assets/js/tonight.js', array(), GOBOTDP_VERSION, true );
	}

	/**
	 * Show-day box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'gobotdp-showday', __( 'Show day', 'gobo-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), GOBOTD_Post_Types::SHOW, 'normal' );
	}

	/**
	 * Show-day fields.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'gobotdp_showday', 'gobotdp_showday_nonce' );
		$tips = array(
			'day_msg' => __( 'See you tonight! Doors are at 6:30.', 'gobo-tour-dates-pro' ),
			'sched'   => "18:30 Doors\n19:30 Support act\n20:45 Headliner\n22:45 Curfew",
			'address' => __( 'Street, city, postcode', 'gobo-tour-dates-pro' ),
			'getting' => __( 'Nearest station, parking, last trains', 'gobo-tour-dates-pro' ),
			'bags'    => __( 'Small bags only, no larger than A4. Bag check at the door.', 'gobo-tour-dates-pro' ),
			'merch'   => __( 'Main foyer, open from doors. Cards only.', 'gobo-tour-dates-pro' ),
			'note'    => __( 'No re-entry. Under 16s with an adult.', 'gobo-tour-dates-pro' ),
		);
		echo '<p class="description">' . esc_html__( 'On the day of the show, its page turns into a guide for the night: a live running order, what fans need to know, and directions. Leave anything empty to hide it.', 'gobo-tour-dates-pro' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		foreach ( self::fields() as $k => $label ) {
			$v    = get_post_meta( $post->ID, '_gobotdp_' . $k, true );
			$id   = 'gobotdp-' . $k;
			$long = in_array( $k, array( 'sched', 'getting', 'note' ), true );
			echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( $long ) {
				echo '<textarea id="' . esc_attr( $id ) . '" class="large-text" rows="' . ( 'sched' === $k ? 5 : 2 ) . '" name="gobotdp_' . esc_attr( $k ) . '" placeholder="' . esc_attr( $tips[ $k ] ) . '">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input type="text" id="' . esc_attr( $id ) . '" class="large-text" name="gobotdp_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $tips[ $k ] ) . '">';
			}
			if ( 'sched' === $k ) {
				echo '<p class="description">' . esc_html__( 'One per line: a time, then what happens. Without it, Gobo uses the doors and show times.', 'gobo-tour-dates-pro' ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		if ( 'publish' === $post->post_status ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'gobotdp_preview', 'showday', get_permalink( $post ) ) ) . '">' . esc_html__( 'Preview show day', 'gobo-tour-dates-pro' ) . '</a></p>';
		}
	}

	/**
	 * Save the show-day fields.
	 *
	 * @param int $post_id Show.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['gobotdp_showday_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['gobotdp_showday_nonce'] ) ), 'gobotdp_showday' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::fields() ) as $k ) {
			$raw = isset( $_POST[ 'gobotdp_' . $k ] ) ? wp_unslash( $_POST[ 'gobotdp_' . $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$v   = in_array( $k, array( 'sched', 'getting', 'note' ), true ) ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
			if ( '' === $v ) {
				delete_post_meta( $post_id, '_gobotdp_' . $k );
			} else {
				update_post_meta( $post_id, '_gobotdp_' . $k, $v );
			}
		}
	}

	/**
	 * Is today the show (or one of the festival days the artist plays)?
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	public static function is_today( $s ) {
		if ( self::previewing( $s ) ) {
			return true;
		}
		$now   = current_datetime();
		$today = $now->format( 'Y-m-d' );
		// The night carries on past midnight: until 4am it still counts as the day before.
		if ( (int) $now->format( 'G' ) < 4 ) {
			$today = $now->modify( '-1 day' )->format( 'Y-m-d' );
		}
		$days = 'festival' === $s['type'] && $s['play_days'] ? $s['play_days'] : array( $s['date'] );
		return in_array( $today, $days, true );
	}

	/**
	 * The artist is previewing show-day mode from the show screen.
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	public static function previewing( $s ) {
		$asked = isset( $_GET['gobotdp_preview'] ) && 'showday' === $_GET['gobotdp_preview']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview.
		return (bool) apply_filters( 'gobotdp_showday_preview', $asked && current_user_can( 'edit_post', $s['id'] ), $s );
	}

	/**
	 * The running order with timestamps (in milliseconds), oldest first.
	 *
	 * @param array $s Show.
	 * @return array List of [ ms, time label, what ].
	 */
	public static function schedule( $s ) {
		$day   = 'festival' === $s['type'] && $s['play_date'] ? self::festival_day( $s ) : $s['date'];
		$lines = preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $s['id'], '_gobotdp_sched', true ) );
		$out   = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*(\d{1,2})[:.](\d{2})\s*(?:[-–—·]\s*)?(.+)$/u', $line, $m ) ) {
				$out[] = array( sprintf( '%02d:%02d', min( 23, (int) $m[1] ), min( 59, (int) $m[2] ) ), trim( $m[3] ) );
			}
		}
		if ( ! $out ) {
			if ( $s['doors'] ) {
				$out[] = array( $s['doors'], __( 'Doors', 'gobo-tour-dates-pro' ) );
			}
			if ( $s['time'] ) {
				$out[] = array( $s['time'], 'festival' === $s['type'] ? __( 'Our set', 'gobo-tour-dates-pro' ) : __( 'Show', 'gobo-tour-dates-pro' ) );
			}
		}
		$rows = array();
		$prev = 0;
		foreach ( $out as $o ) {
			$ts = GOBOTD_Show::ts( $day, $o[0] );
			// After midnight belongs to the next day.
			while ( $prev && $ts < $prev ) {
				$ts += DAY_IN_SECONDS;
			}
			$prev   = $ts;
			$rows[] = array( $ts * 1000, wp_date( get_option( 'time_format' ), $ts ), $o[1] );
		}
		return $rows;
	}

	/**
	 * Which festival day is today (or the first one played).
	 *
	 * @param array $s Show.
	 * @return string Y-m-d.
	 */
	private static function festival_day( $s ) {
		$today = current_datetime()->format( 'Y-m-d' );
		return in_array( $today, $s['play_days'], true ) ? $today : $s['play_date'];
	}

	/**
	 * "Tonight" on the row in the tour list.
	 *
	 * @param array $attr Row data attributes.
	 * @param array $s    Show.
	 * @return array
	 */
	public static function row_attr( $attr, $s ) {
		if ( ! $s['past'] && self::is_today( $s ) ) {
			$attr['tonight'] = __( 'Tonight', 'gobo-tour-dates-pro' );
			wp_enqueue_style( 'gobotdp-tonight' );
		}
		return $attr;
	}

	/**
	 * The Tonight panel on a show page.
	 *
	 * @param string $html Earlier sections.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function panel( $html, $s ) {
		if ( ! self::is_today( $s ) || 'cancelled' === $s['status'] ) {
			return $html;
		}
		wp_enqueue_style( 'gobotdp-tonight' );
		wp_enqueue_script( 'gobotdp-tonight' );
		$v = array();
		foreach ( array_keys( self::fields() ) as $k ) {
			$v[ $k ] = (string) get_post_meta( $s['id'], '_gobotdp_' . $k, true );
		}
		$rows   = self::schedule( $s );
		$labels = array(
			/* translators: %1$s: what happens next, %2$s: time left, e.g. 1h 20m */
			'in'   => __( '%1$s in %2$s', 'gobo-tour-dates-pro' ),
			/* translators: %s: what is happening now */
			'now'  => __( 'Now: %s', 'gobo-tour-dates-pro' ),
			'done' => __( 'That\'s a wrap. Thank you!', 'gobo-tour-dates-pro' ),
			'h'    => _x( 'h', 'hours, short', 'gobo-tour-dates-pro' ),
			'm'    => _x( 'm', 'minutes, short', 'gobo-tour-dates-pro' ),
		);
		$lat    = get_post_meta( $s['id'], '_gobotdp_lat', true );
		$lng    = get_post_meta( $s['id'], '_gobotdp_lng', true );
		$dest   = $v['address'] ? $s['title'] . ', ' . $v['address'] : ( $lat && $lng ? $lat . ',' . $lng : trim( $s['title'] . ', ' . $s['city'] . ', ' . $s['country'], ', ' ) );
		$maps   = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $dest );
		$info   = array(
			'getting' => array( __( 'Getting there', 'gobo-tour-dates-pro' ), 'M8 14s4.5-4.2 4.5-7.5a4.5 4.5 0 0 0-9 0C3.5 9.8 8 14 8 14zM8 8.2a1.7 1.7 0 1 0 0-3.4 1.7 1.7 0 0 0 0 3.4z' ),
			'bags'    => array( __( 'Bags and entry', 'gobo-tour-dates-pro' ), 'M4 6h8l-1 8H5zM6 6V5a2 2 0 0 1 4 0v1' ),
			'merch'   => array( __( 'Merch', 'gobo-tour-dates-pro' ), 'M5 3 2 5l2 3 1-1v7h6V7l1 1 2-3-3-2c-.5 1-1.5 1.5-3 1.5S5.5 4 5 3z' ),
			'note'    => array( __( 'Good to know', 'gobo-tour-dates-pro' ), 'M8 7v4M8 5v.01M8 14A6 6 0 1 0 8 2a6 6 0 0 0 0 12z' ),
		);
		$out    = '<section class="gobotdp-tonight" data-gobotdp-tonight data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '"' . ( self::previewing( $s ) ? ' data-preview' : '' ) . '>';
		$out   .= '<div class="gobotdp-tonight__head"><span class="gobotdp-tonight__pill"><i></i>' . esc_html__( 'Tonight', 'gobo-tour-dates-pro' ) . '</span><p class="gobotdp-tonight__status" data-status aria-live="polite"></p></div>';
		if ( $v['day_msg'] ) {
			$out .= '<p class="gobotdp-tonight__msg">' . esc_html( $v['day_msg'] ) . '</p>';
		}
		if ( $rows ) {
			$out .= '<ol class="gobotdp-tonight__run">';
			foreach ( $rows as $r ) {
				$out .= '<li data-at="' . esc_attr( $r[0] ) . '"><time>' . esc_html( $r[1] ) . '</time><span>' . esc_html( $r[2] ) . '</span></li>';
			}
			$out .= '</ol>';
		}
		$out .= '<div class="gobotdp-tonight__grid">';
		$out .= '<div class="gobotdp-tonight__card gobotdp-tonight__card--where"><p class="gobotdp-tonight__lbl">' . esc_html__( 'Venue', 'gobo-tour-dates-pro' ) . '</p><p><b>' . esc_html( $s['title'] ) . '</b><br>' . esc_html( $v['address'] ? $v['address'] : trim( $s['city'] . ', ' . $s['country'], ', ' ) ) . '</p><a class="gobotd-btn gobotd-btn--line" href="' . esc_url( $maps ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'gobo-tour-dates-pro' ) . '</a></div>';
		foreach ( $info as $k => $meta ) {
			if ( '' === $v[ $k ] ) {
				continue;
			}
			$out .= '<div class="gobotdp-tonight__card"><p class="gobotdp-tonight__lbl"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="' . esc_attr( $meta[1] ) . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html( $meta[0] ) . '</p><p>' . nl2br( esc_html( $v[ $k ] ) ) . '</p></div>';
		}
		$out .= '</div>';
		$out .= '</section>';
		return $html . $out;
	}
}
