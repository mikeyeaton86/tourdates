<?php
/**
 * Show data helpers.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads shows and turns them into display-ready arrays.
 */
class GOBOTD_Show {

	/**
	 * Ticket status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'on'        => __( 'On sale', 'gobo-tour-dates' ),
			'soon'      => __( 'Coming soon', 'gobo-tour-dates' ),
			'pre'       => __( 'Pre-sale', 'gobo-tour-dates' ),
			'near'      => __( 'Nearly sold out', 'gobo-tour-dates' ),
			'out'       => __( 'Sold out', 'gobo-tour-dates' ),
			'cancelled' => __( 'Cancelled', 'gobo-tour-dates' ),
		);
	}

	/**
	 * Region labels for the location filter.
	 *
	 * @return array
	 */
	public static function regions() {
		return array(
			'eu' => __( 'Europe', 'gobo-tour-dates' ),
			'na' => __( 'North America', 'gobo-tour-dates' ),
			'la' => __( 'Latin America', 'gobo-tour-dates' ),
			'as' => __( 'Asia', 'gobo-tour-dates' ),
			'oc' => __( 'Oceania', 'gobo-tour-dates' ),
			'af' => __( 'Africa', 'gobo-tour-dates' ),
		);
	}

	/**
	 * Venue size labels.
	 *
	 * @return array
	 */
	public static function sizes() {
		return array(
			'club'    => __( 'Club', 'gobo-tour-dates' ),
			'theatre' => __( 'Theatre', 'gobo-tour-dates' ),
			'arena'   => __( 'Arena', 'gobo-tour-dates' ),
			'stadium' => __( 'Stadium', 'gobo-tour-dates' ),
			'outdoor' => __( 'Outdoor', 'gobo-tour-dates' ),
		);
	}

	/**
	 * Accessibility labels.
	 *
	 * @return array
	 */
	public static function access() {
		return array(
			'stepfree' => __( 'Step-free access', 'gobo-tour-dates' ),
			'bsl'      => __( 'Sign language', 'gobo-tour-dates' ),
			'captions' => __( 'Captioned', 'gobo-tour-dates' ),
			'relaxed'  => __( 'Relaxed performance', 'gobo-tour-dates' ),
		);
	}

	/**
	 * Age labels.
	 *
	 * @return array
	 */
	public static function ages() {
		return array(
			'all' => __( 'All ages', 'gobo-tour-dates' ),
			'14'  => __( '14+', 'gobo-tour-dates' ),
			'16'  => __( '16+', 'gobo-tour-dates' ),
			'18'  => __( '18+', 'gobo-tour-dates' ),
		);
	}

	/**
	 * Today's date in the site's time zone.
	 *
	 * @return string Y-m-d.
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Whether the visitor has unlocked secret shows.
	 *
	 * @return bool
	 */
	public static function unlocked() {
		$code = (string) GOBOTD_Settings::value( 'passcode' );
		if ( '' === $code ) {
			return false;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$cookie = isset( $_COOKIE['gobotd_unlock'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['gobotd_unlock'] ) ) : '';
		return '' !== $cookie && hash_equals( self::unlock_token(), $cookie );
	}

	/**
	 * Token stored in the unlock cookie. Changes when the passcode changes.
	 *
	 * @return string
	 */
	public static function unlock_token() {
		return wp_hash( 'gobotd-unlock|' . GOBOTD_Settings::value( 'passcode' ) );
	}

	/**
	 * Query shows.
	 *
	 * @param array $args when (upcoming|past|all), tour (slug|festivals|''), limit.
	 * @return array List of show arrays.
	 */
	public static function query( $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'when'  => 'upcoming',
				'tour'  => '',
				'limit' => -1,
			)
		);
		$today = self::today();
		$meta  = array();
		if ( 'upcoming' === $args['when'] ) {
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_gobotd_end_date',
					'value'   => $today,
					'compare' => '>=',
				),
				array(
					'key'     => '_gobotd_date',
					'value'   => $today,
					'compare' => '>=',
				),
			);
		} elseif ( 'past' === $args['when'] ) {
			$meta[] = array(
				'key'     => '_gobotd_date',
				'value'   => $today,
				'compare' => '<',
			);
		}
		if ( 'festivals' === $args['tour'] ) {
			$meta[] = array(
				'key'   => '_gobotd_type',
				'value' => 'festival',
			);
		}
		$q = array(
			'post_type'      => GOBOTD_Post_Types::SHOW,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_key'       => '_gobotd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
			'orderby'        => 'meta_value',
			'order'          => 'past' === $args['when'] ? 'DESC' : 'ASC',
			'no_found_rows'  => true,
		);
		if ( $meta ) {
			$q['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
		}
		if ( $args['tour'] && 'festivals' !== $args['tour'] ) {
			$q['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_tax_query
				array(
					'taxonomy' => GOBOTD_Post_Types::TOUR,
					'field'    => 'slug',
					'terms'    => sanitize_title( $args['tour'] ),
				),
			);
		}
		$posts    = get_posts( $q );
		$unlocked = self::unlocked();
		$out      = array();
		foreach ( $posts as $post ) {
			$show = self::get( $post );
			if ( $show['secret'] && ! $unlocked && 'past' !== $args['when'] ) {
				continue;
			}
			$out[] = $show;
		}
		$limit = (int) $args['limit'];
		return $limit > 0 ? array_slice( $out, 0, $limit ) : $out;
	}

	/**
	 * Count secret shows that are hidden from this visitor.
	 *
	 * @return int
	 */
	public static function hidden_count() {
		if ( self::unlocked() || '' === (string) GOBOTD_Settings::value( 'passcode' ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => GOBOTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'   => '_gobotd_secret',
						'value' => '1',
					),
					array(
						'key'     => '_gobotd_date',
						'value'   => self::today(),
						'compare' => '>=',
					),
				),
			)
		);
		return count( $ids );
	}

	/**
	 * One show as an array.
	 *
	 * @param WP_Post|int $post Post.
	 * @return array
	 */
	public static function get( $post ) {
		$post = get_post( $post );
		$d    = array(
			'id'    => $post->ID,
			'title' => get_the_title( $post ),
			'url'   => get_permalink( $post ),
		);
		foreach ( GOBOTD_Post_Types::fields() as $key => $type ) {
			$d[ $key ] = get_post_meta( $post->ID, '_gobotd_' . $key, true );
		}
		$d['type']   = 'festival' === $d['type'] ? 'festival' : 'show';
		$d['status'] = $d['status'] ? $d['status'] : 'on';
		$d['secret'] = ! empty( $d['secret'] );
		$d['access'] = is_array( $d['access'] ) ? $d['access'] : array();
		$d['going']  = (int) get_post_meta( $post->ID, '_gobotd_going', true );
		// Every day the artist plays a festival, in order (the first is play_date).
		$days = array_merge( $d['play_date'] ? array( $d['play_date'] ) : array(), is_array( $d['play_more'] ) ? $d['play_more'] : array() );
		$days = array_values( array_unique( $days ) );
		sort( $days );
		$d['play_days'] = $days;
		$d['play_date'] = $days ? $days[0] : '';
		$d['past']      = $d['date'] && ( $d['end_date'] ? $d['end_date'] : $d['date'] ) < self::today();

		$terms     = get_the_terms( $post, GOBOTD_Post_Types::TOUR );
		$d['tour'] = null;
		if ( $terms && ! is_wp_error( $terms ) ) {
			$t         = $terms[0];
			$color     = get_term_meta( $t->term_id, 'gobotd_color', true );
			$d['tour'] = array(
				'slug'     => $t->slug,
				'name'     => $t->name,
				'subtitle' => get_term_meta( $t->term_id, 'gobotd_subtitle', true ),
				'color'    => $color ? $color : '',
			);
		}
		return $d;
	}

	/**
	 * Local timestamp for a show date and time.
	 *
	 * @param string $date Y-m-d.
	 * @param string $time H:i.
	 * @return int
	 */
	public static function ts( $date, $time = '' ) {
		if ( ! $date ) {
			return 0;
		}
		$dt = date_create_immutable( $date . ' ' . ( $time ? $time : '12:00' ), wp_timezone() );
		return $dt ? $dt->getTimestamp() : 0;
	}

	/**
	 * Set list lines, split into main set and encore.
	 *
	 * @param string $raw Textarea value. A line of "---" or "Encore" starts the encore.
	 * @return array main, encore.
	 */
	public static function setlist( $raw ) {
		$items = self::setlist_items( $raw );
		$name  = static function ( $i ) {
			return $i['name'];
		};
		return array(
			'main'   => array_map( $name, $items['main'] ),
			'encore' => array_map( $name, $items['encore'] ),
		);
	}

	/**
	 * Set list songs with their notes. A note follows the song after a "|", such as
	 * "Kites | Live debut" or "Northern Sky | Acoustic".
	 *
	 * @param string $raw Textarea value.
	 * @return array main, encore: lists of [ name, note ].
	 */
	public static function setlist_items( $raw ) {
		$main   = array();
		$encore = array();
		$in_enc = false;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( '---' === $line || 0 === strcasecmp( $line, 'encore' ) ) {
				$in_enc = true;
				continue;
			}
			$bits = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' === $bits[0] ) {
				continue;
			}
			$item = array(
				'name' => $bits[0],
				'note' => isset( $bits[1] ) ? $bits[1] : '',
			);
			if ( $in_enc ) {
				$encore[] = $item;
			} else {
				$main[] = $item;
			}
		}
		return array(
			'main'   => $main,
			'encore' => $encore,
		);
	}
}
