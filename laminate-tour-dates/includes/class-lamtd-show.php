<?php
/**
 * Show data helpers.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads shows and turns them into display-ready arrays.
 */
class LAMTD_Show {

	/**
	 * Ticket status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'on'        => __( 'On sale', 'laminate-tour-dates' ),
			'soon'      => __( 'Coming soon', 'laminate-tour-dates' ),
			'pre'       => __( 'Pre-sale', 'laminate-tour-dates' ),
			'near'      => __( 'Nearly sold out', 'laminate-tour-dates' ),
			'out'       => __( 'Sold out', 'laminate-tour-dates' ),
			'cancelled' => __( 'Cancelled', 'laminate-tour-dates' ),
		);
	}

	/**
	 * A show's city and country, as fans read them. Canada is written out: "Toronto, CA" reads as California.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function place( $s ) {
		return trim( $s['city'] . ', ' . self::country( $s['country'] ), ', ' );
	}

	/**
	 * A country as fans read it.
	 *
	 * @param string $country Country as it's stored.
	 * @return string
	 */
	public static function country( $country ) {
		return 'CA' === strtoupper( trim( (string) $country ) ) ? __( 'Canada', 'laminate-tour-dates' ) : (string) $country;
	}

	/**
	 * Region labels for the location filter.
	 *
	 * @return array
	 */
	public static function regions() {
		return array(
			'eu' => __( 'Europe', 'laminate-tour-dates' ),
			'na' => __( 'North America', 'laminate-tour-dates' ),
			'la' => __( 'Latin America', 'laminate-tour-dates' ),
			'as' => __( 'Asia', 'laminate-tour-dates' ),
			'oc' => __( 'Oceania', 'laminate-tour-dates' ),
			'af' => __( 'Africa', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Venue size labels.
	 *
	 * @return array
	 */
	public static function sizes() {
		return array(
			'club'    => __( 'Club', 'laminate-tour-dates' ),
			'theatre' => __( 'Theatre', 'laminate-tour-dates' ),
			'arena'   => __( 'Arena', 'laminate-tour-dates' ),
			'stadium' => __( 'Stadium', 'laminate-tour-dates' ),
			'outdoor' => __( 'Outdoor', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Accessibility labels.
	 *
	 * @return array
	 */
	public static function access() {
		return array(
			'stepfree' => __( 'Step-free access', 'laminate-tour-dates' ),
			'bsl'      => __( 'Sign language', 'laminate-tour-dates' ),
			'captions' => __( 'Captioned', 'laminate-tour-dates' ),
			'relaxed'  => __( 'Relaxed performance', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Age labels.
	 *
	 * @return array
	 */
	public static function ages() {
		return array(
			'all' => __( 'All ages', 'laminate-tour-dates' ),
			'14'  => __( '14+', 'laminate-tour-dates' ),
			'16'  => __( '16+', 'laminate-tour-dates' ),
			'18'  => __( '18+', 'laminate-tour-dates' ),
			'21'  => __( '21+', 'laminate-tour-dates' ),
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
		$code = (string) LAMTD_Settings::value( 'passcode' );
		if ( '' === $code ) {
			return false;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$cookie = isset( $_COOKIE['lamtd_unlock'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['lamtd_unlock'] ) ) : '';
		return '' !== $cookie && hash_equals( self::unlock_token(), $cookie );
	}

	/**
	 * Token stored in the unlock cookie. Changes when the passcode changes.
	 *
	 * @return string
	 */
	public static function unlock_token() {
		return wp_hash( 'lamtd-unlock|' . LAMTD_Settings::value( 'passcode' ) );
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
					'key'     => '_lamtd_end_date',
					'value'   => $today,
					'compare' => '>=',
				),
				array(
					'key'     => '_lamtd_date',
					'value'   => $today,
					'compare' => '>=',
				),
			);
		} elseif ( 'past' === $args['when'] ) {
			$meta[] = array(
				'key'     => '_lamtd_date',
				'value'   => $today,
				'compare' => '<',
			);
		}
		if ( 'festivals' === $args['tour'] ) {
			$meta[] = array(
				'key'   => '_lamtd_type',
				'value' => 'festival',
			);
		}
		$q = array(
			'post_type'      => LAMTD_Post_Types::SHOW,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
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
					'taxonomy' => LAMTD_Post_Types::TOUR,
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
		if ( self::unlocked() || '' === (string) LAMTD_Settings::value( 'passcode' ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'   => '_lamtd_secret',
						'value' => '1',
					),
					array(
						'key'     => '_lamtd_date',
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
			'title' => LAMTD_Showpage::name( $post ),
			'url'   => get_permalink( $post ),
		);
		foreach ( LAMTD_Post_Types::fields() as $key => $type ) {
			$d[ $key ] = get_post_meta( $post->ID, '_lamtd_' . $key, true );
		}
		$d['going'] = (int) get_post_meta( $post->ID, '_lamtd_going', true );
		$terms      = get_the_terms( $post, LAMTD_Post_Types::TOUR );
		$d['tour']  = $terms && ! is_wp_error( $terms ) ? self::tour( $terms[0] ) : null;
		return self::shape( $d );
	}

	/**
	 * A tour, as shows carry it.
	 *
	 * @param WP_Term $t Tour.
	 * @return array
	 */
	public static function tour( $t ) {
		$color = get_term_meta( $t->term_id, 'lamtd_color', true );
		return array(
			'slug'     => $t->slug,
			'name'     => $t->name,
			'subtitle' => get_term_meta( $t->term_id, 'lamtd_subtitle', true ),
			'color'    => $color ? $color : '',
		);
	}

	/**
	 * Tidy a show's raw fields and work out the rest: the days played and whether it has been.
	 *
	 * @param array $d Show with every field.
	 * @return array
	 */
	public static function shape( $d ) {
		$d['type']   = 'festival' === $d['type'] ? 'festival' : 'show';
		$d['status'] = $d['status'] ? $d['status'] : 'on';
		$d['secret'] = ! empty( $d['secret'] );
		$d['access'] = is_array( $d['access'] ) ? $d['access'] : array();
		// Every day the artist plays a festival, in order (the first is play_date).
		$days = array_merge( $d['play_date'] ? array( $d['play_date'] ) : array(), is_array( $d['play_more'] ) ? $d['play_more'] : array() );
		$days = array_values( array_unique( $days ) );
		sort( $days );
		$d['play_days'] = $days;
		$d['play_date'] = $days ? $days[0] : '';
		$d['past']      = $d['date'] && ( $d['end_date'] ? $d['end_date'] : $d['date'] ) < self::today();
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
