<?php
/**
 * Google event listings (schema.org JSON-LD).
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Structured data for shows.
 */
class GOBOTD_Schema {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'single_json' ) );
	}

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
		$artist = (string) GOBOTD_Settings::value( 'artist' );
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
		if ( $s['end_date'] ) {
			$e['endDate'] = $s['end_date'];
		}
		if ( $artist ) {
			$e['performer'] = array(
				'@type' => 'PerformingGroup',
				'name'  => $artist,
			);
		}
		if ( $s['ticket_url'] && isset( $avail[ $s['status'] ] ) ) {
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
	 * JSON-LD script for a list of shows.
	 *
	 * @param array $shows Shows.
	 * @return string
	 */
	public static function list_json( $shows ) {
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
		if ( ! $events || is_singular( GOBOTD_Post_Types::SHOW ) ) {
			return '';
		}
		return '<script type="application/ld+json">' . wp_json_encode( $events, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>';
	}

	/**
	 * JSON-LD on a show page.
	 */
	public static function single_json() {
		if ( ! is_singular( GOBOTD_Post_Types::SHOW ) ) {
			return;
		}
		$e = self::event( GOBOTD_Show::get( get_queried_object_id() ) );
		if ( $e ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org' ) + $e, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . "</script>\n";
		}
	}
}
