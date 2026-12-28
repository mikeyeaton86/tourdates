<?php
/**
 * Google event listings (schema.org JSON-LD).
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Structured data for shows.
 */
class LAMTD_Schema {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'single_json' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_list_json' ) );
	}

	/**
	 * Events from tour lists on this page, printed once in the footer.
	 *
	 * @var array
	 */
	private static $queue = array();

	/**
	 * Event data for one show.
	 *
	 * @param array $s Show.
	 * @return array|null
	 */
	public static function event( $s ) {
		if ( ! $s['date'] || ( $s['secret'] && ! $s['past'] ) ) {
			return null;
		}
		$artist = (string) LAMTD_Settings::value( 'artist' );
		$tz     = wp_timezone();
		$start  = date_create_immutable( $s['date'] . ' ' . ( $s['time'] ? $s['time'] : '00:00' ), $tz );
		$status = array(
			'cancelled' => 'https://schema.org/EventCancelled',
		);
		$avail  = array(
			'on'   => 'https://schema.org/InStock',
			'near' => 'https://schema.org/LimitedAvailability',
			'pre'  => 'https://schema.org/PreOrder',
			'soon' => 'https://schema.org/PreSale',
			'out'  => 'https://schema.org/SoldOut',
		);
		$e      = array(
			'@type'               => 'MusicEvent',
			'name'                => 'festival' === $s['type'] ? $s['title'] : trim( $artist . ' · ' . $s['title'], ' ·' ),
			'startDate'           => $s['time'] ? $start->format( 'c' ) : $s['date'],
			'eventStatus'         => isset( $status[ $s['status'] ] ) ? $status[ $s['status'] ] : 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => $s['url'],
			'location'            => array(
				'@type'   => 'Place',
				'name'    => $s['title'],
				'address' => array(
					'@type'           => 'PostalAddress',
					'addressLocality' => $s['city'],
					'addressCountry'  => $s['country'],
				),
			),
		);
		if ( 'cancelled' !== $s['status'] ) {
			if ( 'postponed' === $s['notice'] ) {
				$e['eventStatus'] = 'https://schema.org/EventPostponed';
			} elseif ( 'rescheduled' === $s['notice'] && $s['old_date'] && $s['old_date'] !== $s['date'] ) {
				$e['eventStatus']       = 'https://schema.org/EventRescheduled';
				$e['previousStartDate'] = $s['old_date'];
			} elseif ( 'free' === $s['notice'] ) {
				$e['isAccessibleForFree'] = true;
			}
		}
		if ( $s['end_date'] ) {
			$e['endDate'] = $s['end_date'];
		}
		if ( $artist ) {
			$e['performer'] = array(
				'@type' => 'PerformingGroup',
				'name'  => $artist,
			);
		}
		$acts = array();
		foreach ( in_array( 'running', LAMTD_Settings::section_order( (bool) $s['past'] ), true ) ? LAMTD_Running::acts( $s ) : array() as $r ) {
			if ( 0 !== strcasecmp( $r['name'], $artist ) ) {
				$acts[] = array(
					'@type' => 'PerformingGroup',
					'name'  => $r['name'],
				);
			}
		}
		if ( $acts ) {
			$e['performer'] = array_merge( isset( $e['performer'] ) ? array( $e['performer'] ) : array(), $acts );
		}
		if ( $s['ticket_url'] && ! LAMTD_Notices::is_off( $s ) && isset( $avail[ $s['status'] ] ) ) {
			$e['offers'] = array(
				'@type'        => 'Offer',
				'url'          => $s['ticket_url'],
				'availability' => $avail[ $s['status'] ],
			);
			if ( '' !== (string) $s['price_from'] ) {
				$e['offers']['price'] = (string) $s['price_from'];
			}
		}
		$img = get_the_post_thumbnail_url( $s['id'], 'large' );
		if ( $img ) {
			$e['image'] = $img;
		}
		return $e;
	}

	/**
	 * Queue a list of shows for the page's JSON-LD (printed in the footer).
	 *
	 * @param array $shows Shows.
	 */
	public static function queue_list( $shows ) {
		$events = array();
		foreach ( $shows as $s ) {
			if ( $s['past'] ) {
				continue;
			}
			$e = self::event( $s );
			if ( $e ) {
				$events[] = array( '@context' => 'https://schema.org' ) + $e;
			}
		}
		if ( ! $events || is_singular( LAMTD_Post_Types::SHOW ) ) {
			return;
		}
		foreach ( $events as $e ) {
			$key                 = md5( wp_json_encode( $e ) );
			self::$queue[ $key ] = $e;
		}
	}

	/**
	 * Print the queued list events.
	 */
	public static function print_list_json() {
		if ( self::$queue ) {
			wp_print_inline_script_tag( wp_json_encode( array_values( self::$queue ) ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * JSON-LD on a show page.
	 */
	public static function single_json() {
		if ( ! is_singular( LAMTD_Post_Types::SHOW ) ) {
			return;
		}
		$e = self::event( LAMTD_Show::get( get_queried_object_id() ) );
		if ( $e ) {
			wp_print_inline_script_tag( wp_json_encode( array( '@context' => 'https://schema.org' ) + $e ), array( 'type' => 'application/ld+json' ) );
		}
	}
}
