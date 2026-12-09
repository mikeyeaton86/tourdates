<?php
/**
 * Add to calendar: .ics download and Google Calendar link.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calendar links.
 */
class GOBOTD_Calendar {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_ics' ) );
	}

	/**
	 * URL of the .ics download.
	 *
	 * @param int $id Show ID.
	 * @return string
	 */
	public static function ics_url( $id ) {
		return add_query_arg( 'gobotd_ics', (int) $id, home_url( '/' ) );
	}

	/**
	 * Start and end in UTC for calendars.
	 *
	 * @param array $s Show.
	 * @return array start, end (Ymd\THis\Z or Ymd for all-day), allday.
	 */
	private static function times( $s ) {
		$day = 'festival' === $s['type'] && $s['play_date'] ? $s['play_date'] : $s['date'];
		if ( $s['time'] ) {
			$start = GOBOTD_Show::ts( $day, $s['time'] );
			return array( gmdate( 'Ymd\THis\Z', $start ), gmdate( 'Ymd\THis\Z', $start + 3 * HOUR_IN_SECONDS ), false );
		}
		$t = GOBOTD_Show::ts( $day );
		return array( gmdate( 'Ymd', $t ), gmdate( 'Ymd', $t + DAY_IN_SECONDS ), true );
	}

	/**
	 * Title for calendar entries.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function title( $s ) {
		$artist = (string) GOBOTD_Settings::value( 'artist' );
		return trim( $artist . ' · ' . $s['title'], ' ·' );
	}

	/**
	 * Google Calendar link.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function google_url( $s ) {
		list( $a, $b ) = self::times( $s );
		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( self::title( $s ) ),
				'dates'    => $a . '/' . $b,
				'location' => rawurlencode( trim( $s['title'] . ', ' . $s['city'] . ', ' . $s['country'], ', ' ) ),
				'details'  => rawurlencode( $s['url'] ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Escape text for iCalendar.
	 *
	 * @param string $t Text.
	 * @return string
	 */
	private static function esc( $t ) {
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), wp_strip_all_tags( $t ) );
	}

	/**
	 * Serve the .ics file.
	 */
	public static function maybe_ics() {
		if ( empty( $_GET['gobotd_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public download.
			return;
		}
		$id   = absint( $_GET['gobotd_ics'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post = get_post( $id );
		if ( ! $post || GOBOTD_Post_Types::SHOW !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$s = GOBOTD_Show::get( $post );
		if ( $s['secret'] && ! GOBOTD_Show::unlocked() ) {
			return;
		}
		list( $a, $b, $allday ) = self::times( $s );
		$lines                  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Gobo Tour Dates//EN',
			'CALSCALE:GREGORIAN',
			'BEGIN:VEVENT',
			'UID:gobotd-' . $id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			( $allday ? 'DTSTART;VALUE=DATE:' : 'DTSTART:' ) . $a,
			( $allday ? 'DTEND;VALUE=DATE:' : 'DTEND:' ) . $b,
			'SUMMARY:' . self::esc( self::title( $s ) ),
			'LOCATION:' . self::esc( trim( $s['title'] . ', ' . $s['city'] . ', ' . $s['country'], ', ' ) ),
			'URL:' . esc_url_raw( $s['url'] ),
			'END:VEVENT',
			'END:VCALENDAR',
		);
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $post->post_name ) . '.ics"' );
		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped above.
		exit;
	}
}
