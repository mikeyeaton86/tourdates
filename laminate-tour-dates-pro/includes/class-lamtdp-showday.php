<?php
/**
 * Show-day mode: on the day, a show's page becomes a live guide for the night.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tonight panel, set times and venue essentials.
 */
class LAMTDP_Showday {

	/**
	 * Venue essentials kept with each show: meta key => label.
	 *
	 * @return array
	 */
	public static function fields() {
		$fields = array(
			'day_msg' => __( 'Message for fans on the day', 'laminate-tour-dates-pro' ),
			'sched'   => __( 'Running order', 'laminate-tour-dates-pro' ),
			'address' => __( 'Venue address', 'laminate-tour-dates-pro' ),
			'getting' => __( 'Getting there', 'laminate-tour-dates-pro' ),
			'bags'    => __( 'Bags and entry', 'laminate-tour-dates-pro' ),
			'merch'   => __( 'Merch', 'laminate-tour-dates-pro' ),
			'note'    => __( 'Good to know', 'laminate-tour-dates-pro' ),
		);
		// Lite 0.1.14 and later has its own Running order box.
		if ( class_exists( 'LAMTD_Running' ) ) {
			unset( $fields['sched'] );
		}
		return $fields;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
		LAMTDP_Sections::add( 'showday', __( 'Show-day panel (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'panel' ), 'top', 10 );
		add_filter( 'lamtd_row_attr', array( __CLASS__, 'row_attr' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'init', array( __CLASS__, 'move_running' ), 20 );
		add_filter( 'lamtd_running_today', array( __CLASS__, 'preview_day' ), 10, 2 );
		add_filter( 'lamtd_running_html', array( __CLASS__, 'running_html' ), 10, 2 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-tonight', LAMTDP_URL . 'assets/css/tonight.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-tonight', LAMTDP_URL . 'assets/js/tonight.js', array(), LAMTDP_VERSION, true );
	}

	/**
	 * Move running orders typed in Pro into Lite's Running order box, once. They keep
	 * appearing from the day of the show, as they did before. The old text is left in place.
	 */
	public static function move_running() {
		if ( ! class_exists( 'LAMTD_Running' ) || get_option( 'lamtdp_running_moved' ) ) {
			return;
		}
		update_option( 'lamtdp_running_moved', 1 );
		$ids = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtdp_sched', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- runs once.
			)
		);
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, '_lamtd_running', true ) ) {
				continue;
			}
			$rows = array();
			foreach ( self::parse( get_post_meta( $id, '_lamtdp_sched', true ) ) as $line ) {
				$row = array(
					'time' => $line[0],
					'name' => $line[1],
				);
				if ( preg_match( '/^(doors|curfew|interval|intermission|changeover|soundcheck|end|close)\b/i', $line[1] ) ) {
					$row['kind'] = 'info';
				} elseif ( preg_match( '/^(.+?)\s*\(([^()]+)\)$/u', $line[1], $m ) ) {
					// "Nova Lane (support)" becomes the act and its label.
					$row['name'] = $m[1];
					$row['note'] = ucfirst( $m[2] );
				}
				$rows[] = $row;
			}
			if ( $rows ) {
				update_post_meta( $id, '_lamtd_running', wp_slash( LAMTD_Running::sanitize( $rows ) ) );
				update_post_meta( $id, '_lamtd_run_show', 'day' );
			}
		}
	}

	/**
	 * Previewing show day: the running order behaves as it will on the day.
	 *
	 * @param string $date Y-m-d or ''.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function preview_day( $date, $s ) {
		return self::previewing( $s ) ? ( 'festival' === $s['type'] && $s['play_date'] ? $s['play_date'] : $s['date'] ) : $date;
	}

	/**
	 * On the day the Tonight panel carries the running order, so the page doesn't list it twice.
	 *
	 * @param string $html Section HTML.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function running_html( $html, $s ) {
		$panel = self::is_today( $s ) && 'cancelled' !== $s['status'] && in_array( 'showday', LAMTD_Settings::section_order( ! empty( $s['past'] ) ), true );
		return $panel && self::live_rows( $s ) ? '' : $html;
	}

	/**
	 * Lite's running order, when the panel can run it live: fans may see the times
	 * now and every act has one.
	 *
	 * @param array $s Show.
	 * @return array List of [ H:i, what, link ].
	 */
	private static function live_rows( $s ) {
		$st = LAMTD_Running::state( $s );
		if ( ! $st['times'] ) {
			return array();
		}
		$out = array();
		foreach ( LAMTD_Running::rows( $s ) as $r ) {
			if ( '' !== $r['time'] ) {
				$out[] = array( $r['time'], $r['name'] . ( '' !== $r['note'] ? ' (' . $r['note'] . ')' : '' ), $r['url'] );
			} elseif ( 'act' === $r['kind'] ) {
				return array();
			}
		}
		return $out;
	}

	/**
	 * Read a running order typed as text, one "time what" per line.
	 *
	 * @param string $text Text.
	 * @return array List of [ H:i, what ].
	 */
	private static function parse( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( preg_match( '/^\s*(\d{1,2})[:.](\d{2})\s*(?:[-–—·]\s*)?(.+)$/u', $line, $m ) ) {
				$out[] = array( sprintf( '%02d:%02d', min( 23, (int) $m[1] ), min( 59, (int) $m[2] ) ), trim( $m[3] ) );
			}
		}
		return $out;
	}

	/**
	 * Show-day box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp-showday', __( 'Show day', 'laminate-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), LAMTD_Post_Types::SHOW, 'normal' );
	}

	/**
	 * Show-day fields.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'lamtdp_showday', 'lamtdp_showday_nonce' );
		$tips = array(
			'day_msg' => __( 'See you tonight! Doors are at 6:30.', 'laminate-tour-dates-pro' ),
			'sched'   => "18:30 Doors\n19:30 Support act\n20:45 Headliner\n22:45 Curfew",
			'address' => __( 'Street, city, postcode', 'laminate-tour-dates-pro' ),
			'getting' => __( 'Nearest station, parking, last trains', 'laminate-tour-dates-pro' ),
			'bags'    => __( 'Small bags only, no larger than A4. Bag check at the door.', 'laminate-tour-dates-pro' ),
			'merch'   => __( 'Main foyer, open from doors. Cards only.', 'laminate-tour-dates-pro' ),
			'note'    => __( 'No re-entry. Under 16s with an adult.', 'laminate-tour-dates-pro' ),
		);
		echo '<p class="description">' . esc_html__( 'On the day of the show, its page turns into a guide for the night: a live running order, what fans need to know, and directions. Leave anything empty to hide it.', 'laminate-tour-dates-pro' ) . '</p>';
		if ( class_exists( 'LAMTD_Running' ) ) {
			echo '<p class="description">' . esc_html__( 'Stage times come from the show’s running order. Without them, Laminate uses the doors and show times.', 'laminate-tour-dates-pro' ) . '</p>';
		}
		echo '<table class="form-table" role="presentation">';
		foreach ( self::fields() as $k => $label ) {
			$v    = get_post_meta( $post->ID, '_lamtdp_' . $k, true );
			$id   = 'lamtdp-' . $k;
			$long = in_array( $k, array( 'sched', 'getting', 'note' ), true );
			echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( $long ) {
				echo '<textarea id="' . esc_attr( $id ) . '" class="large-text" rows="' . ( 'sched' === $k ? 5 : 2 ) . '" name="lamtdp_' . esc_attr( $k ) . '" placeholder="' . esc_attr( $tips[ $k ] ) . '">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input type="text" id="' . esc_attr( $id ) . '" class="large-text" name="lamtdp_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $tips[ $k ] ) . '">';
			}
			if ( 'sched' === $k ) {
				echo '<p class="description">' . esc_html__( 'One per line: a time, then what happens. Without it, Laminate uses the doors and show times.', 'laminate-tour-dates-pro' ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		if ( 'publish' === $post->post_status ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'lamtdp_preview', 'showday', get_permalink( $post ) ) ) . '">' . esc_html__( 'Preview show day', 'laminate-tour-dates-pro' ) . '</a></p>';
		}
	}

	/**
	 * Save the show-day fields.
	 *
	 * @param int $post_id Show.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['lamtdp_showday_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtdp_showday_nonce'] ) ), 'lamtdp_showday' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::fields() ) as $k ) {
			$raw = isset( $_POST[ 'lamtdp_' . $k ] ) ? wp_unslash( $_POST[ 'lamtdp_' . $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$v   = in_array( $k, array( 'sched', 'getting', 'note' ), true ) ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
			if ( '' === $v ) {
				delete_post_meta( $post_id, '_lamtdp_' . $k );
			} else {
				update_post_meta( $post_id, '_lamtdp_' . $k, $v );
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
		$asked = isset( $_GET['lamtdp_preview'] ) && 'showday' === $_GET['lamtdp_preview']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview.
		return (bool) apply_filters( 'lamtdp_showday_preview', $asked && current_user_can( 'edit_post', $s['id'] ), $s );
	}

	/**
	 * The running order with timestamps (in milliseconds), oldest first.
	 *
	 * @param array $s Show.
	 * @return array List of [ ms, time label, what, link ].
	 */
	public static function schedule( $s ) {
		$day = 'festival' === $s['type'] && $s['play_date'] ? self::festival_day( $s ) : $s['date'];
		$out = class_exists( 'LAMTD_Running' ) ? self::live_rows( $s ) : self::parse( get_post_meta( $s['id'], '_lamtdp_sched', true ) );
		if ( ! $out ) {
			if ( $s['doors'] ) {
				$out[] = array( $s['doors'], __( 'Doors', 'laminate-tour-dates-pro' ) );
			}
			if ( $s['time'] ) {
				$out[] = array( $s['time'], 'festival' === $s['type'] ? __( 'Our set', 'laminate-tour-dates-pro' ) : __( 'Show', 'laminate-tour-dates-pro' ) );
			}
		}
		$rows = array();
		$prev = 0;
		foreach ( $out as $o ) {
			$ts = LAMTD_Show::ts( $day, $o[0] );
			// After midnight belongs to the next day.
			while ( $prev && $ts < $prev ) {
				$ts += DAY_IN_SECONDS;
			}
			$prev   = $ts;
			$rows[] = array( $ts * 1000, wp_date( get_option( 'time_format' ), $ts ), $o[1], isset( $o[2] ) ? $o[2] : '' );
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
			$attr['tonight'] = __( 'Tonight', 'laminate-tour-dates-pro' );
			wp_enqueue_style( 'lamtdp-tonight' );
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
		wp_enqueue_style( 'lamtdp-tonight' );
		wp_enqueue_script( 'lamtdp-tonight' );
		$v = array();
		foreach ( array_keys( self::fields() ) as $k ) {
			$v[ $k ] = (string) get_post_meta( $s['id'], '_lamtdp_' . $k, true );
		}
		$rows   = self::schedule( $s );
		$labels = array(
			/* translators: %1$s: what happens next, %2$s: time left, e.g. 1h 20m */
			'in'   => __( '%1$s in %2$s', 'laminate-tour-dates-pro' ),
			/* translators: %s: what is happening now */
			'now'  => __( 'Now: %s', 'laminate-tour-dates-pro' ),
			'done' => __( 'That\'s a wrap. Thank you!', 'laminate-tour-dates-pro' ),
			'h'    => _x( 'h', 'hours, short', 'laminate-tour-dates-pro' ),
			'm'    => _x( 'm', 'minutes, short', 'laminate-tour-dates-pro' ),
		);
		$lat    = get_post_meta( $s['id'], '_lamtdp_lat', true );
		$lng    = get_post_meta( $s['id'], '_lamtdp_lng', true );
		$dest   = $v['address'] ? $s['title'] . ', ' . $v['address'] : ( $lat && $lng ? $lat . ',' . $lng : trim( $s['title'] . ', ' . $s['city'] . ', ' . $s['country'], ', ' ) );
		$maps   = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $dest );
		$info   = array(
			'getting' => array( __( 'Getting there', 'laminate-tour-dates-pro' ), 'M8 14s4.5-4.2 4.5-7.5a4.5 4.5 0 0 0-9 0C3.5 9.8 8 14 8 14zM8 8.2a1.7 1.7 0 1 0 0-3.4 1.7 1.7 0 0 0 0 3.4z' ),
			'bags'    => array( __( 'Bags and entry', 'laminate-tour-dates-pro' ), 'M4 6h8l-1 8H5zM6 6V5a2 2 0 0 1 4 0v1' ),
			'merch'   => array( __( 'Merch', 'laminate-tour-dates-pro' ), 'M5 3 2 5l2 3 1-1v7h6V7l1 1 2-3-3-2c-.5 1-1.5 1.5-3 1.5S5.5 4 5 3z' ),
			'note'    => array( __( 'Good to know', 'laminate-tour-dates-pro' ), 'M8 7v4M8 5v.01M8 14A6 6 0 1 0 8 2a6 6 0 0 0 0 12z' ),
		);
		$out    = '<section class="lamtdp-tonight" data-lamtdp-tonight data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '"' . ( self::previewing( $s ) ? ' data-preview' : '' ) . '>';
		$out   .= '<div class="lamtdp-tonight__head"><span class="lamtdp-tonight__pill"><i></i>' . esc_html__( 'Tonight', 'laminate-tour-dates-pro' ) . '</span><p class="lamtdp-tonight__status" data-status aria-live="polite"></p></div>';
		if ( $v['day_msg'] ) {
			$out .= '<p class="lamtdp-tonight__msg">' . esc_html( $v['day_msg'] ) . '</p>';
		}
		if ( $rows ) {
			$out .= '<ol class="lamtdp-tonight__run">';
			foreach ( $rows as $r ) {
				$out .= '<li data-at="' . esc_attr( $r[0] ) . '"><time>' . esc_html( $r[1] ) . '</time><span>' . ( $r[3] ? '<a href="' . esc_url( $r[3] ) . '" target="_blank" rel="noopener">' . esc_html( $r[2] ) . '</a>' : esc_html( $r[2] ) ) . '</span></li>';
			}
			$out .= '</ol>';
		}
		$out .= '<div class="lamtdp-tonight__grid">';
		$out .= '<div class="lamtdp-tonight__card lamtdp-tonight__card--where"><p class="lamtdp-tonight__lbl">' . esc_html__( 'Venue', 'laminate-tour-dates-pro' ) . '</p><p><b>' . esc_html( $s['title'] ) . '</b><br>' . esc_html( $v['address'] ? $v['address'] : trim( $s['city'] . ', ' . $s['country'], ', ' ) ) . '</p><a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $maps ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'laminate-tour-dates-pro' ) . '</a></div>';
		foreach ( $info as $k => $meta ) {
			if ( '' === $v[ $k ] ) {
				continue;
			}
			$out .= '<div class="lamtdp-tonight__card"><p class="lamtdp-tonight__lbl"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="' . esc_attr( $meta[1] ) . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html( $meta[0] ) . '</p><p>' . nl2br( esc_html( $v[ $k ] ) ) . '</p></div>';
		}
		$out .= '</div>';
		$out .= '</section>';
		return $html . $out;
	}
}
