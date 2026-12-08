<?php
/**
 * Show data helpers.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads shows and turns them into display-ready arrays.
 */
class ARCTD_Show {

	/**
	 * Ticket status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'on'        => __( 'On sale', 'arc-tour-dates' ),
			'soon'      => __( 'Coming soon', 'arc-tour-dates' ),
			'pre'       => __( 'Pre-sale', 'arc-tour-dates' ),
			'near'      => __( 'Nearly sold out', 'arc-tour-dates' ),
			'out'       => __( 'Sold out', 'arc-tour-dates' ),
			'cancelled' => __( 'Cancelled', 'arc-tour-dates' ),
		);
	}

	/**
	 * Region labels for the location filter.
	 *
	 * @return array
	 */
	public static function regions() {
		return array(
			'eu' => __( 'Europe', 'arc-tour-dates' ),
			'na' => __( 'North America', 'arc-tour-dates' ),
			'la' => __( 'Latin America', 'arc-tour-dates' ),
			'as' => __( 'Asia', 'arc-tour-dates' ),
			'oc' => __( 'Oceania', 'arc-tour-dates' ),
			'af' => __( 'Africa', 'arc-tour-dates' ),
		);
	}

	/**
	 * Venue size labels.
	 *
	 * @return array
	 */
	public static function sizes() {
		return array(
			'club'    => __( 'Club', 'arc-tour-dates' ),
			'theatre' => __( 'Theatre', 'arc-tour-dates' ),
			'arena'   => __( 'Arena', 'arc-tour-dates' ),
			'stadium' => __( 'Stadium', 'arc-tour-dates' ),
			'outdoor' => __( 'Outdoor', 'arc-tour-dates' ),
		);
	}

	/**
	 * Accessibility labels.
	 *
	 * @return array
	 */
	public static function access() {
		return array(
			'stepfree' => __( 'Step-free access', 'arc-tour-dates' ),
			'bsl'      => __( 'Sign language', 'arc-tour-dates' ),
			'captions' => __( 'Captioned', 'arc-tour-dates' ),
			'relaxed'  => __( 'Relaxed performance', 'arc-tour-dates' ),
		);
	}

	/**
	 * Age labels.
	 *
	 * @return array
	 */
	public static function ages() {
		return array(
			'all' => __( 'All ages', 'arc-tour-dates' ),
			'14'  => __( '14+', 'arc-tour-dates' ),
			'16'  => __( '16+', 'arc-tour-dates' ),
			'18'  => __( '18+', 'arc-tour-dates' ),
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
		$code = (string) ARCTD_Settings::value( 'passcode' );
		if ( '' === $code ) {
			return false;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$cookie = isset( $_COOKIE['arctd_unlock'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['arctd_unlock'] ) ) : '';
		return '' !== $cookie && hash_equals( self::unlock_token(), $cookie );
	}

	/**
	 * Token stored in the unlock cookie. Changes when the passcode changes.
	 *
	 * @return string
	 */
	public static function unlock_token() {
		return wp_hash( 'arctd-unlock|' . ARCTD_Settings::value( 'passcode' ) );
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
					'key'     => '_arctd_end_date',
					'value'   => $today,
					'compare' => '>=',
				),
				array(
					'key'     => '_arctd_date',
					'value'   => $today,
					'compare' => '>=',
				),
			);
		} elseif ( 'past' === $args['when'] ) {
			$meta[] = array(
				'key'     => '_arctd_date',
				'value'   => $today,
				'compare' => '<',
			);
		}
		if ( 'festivals' === $args['tour'] ) {
			$meta[] = array(
				'key'   => '_arctd_type',
				'value' => 'festival',
			);
		}
		$q = array(
			'post_type'      => ARCTD_Post_Types::SHOW,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_key'       => '_arctd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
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
					'taxonomy' => ARCTD_Post_Types::TOUR,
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
		if ( self::unlocked() || '' === (string) ARCTD_Settings::value( 'passcode' ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => ARCTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'   => '_arctd_secret',
						'value' => '1',
					),
					array(
						'key'     => '_arctd_date',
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
		foreach ( ARCTD_Post_Types::fields() as $key => $type ) {
			$d[ $key ] = get_post_meta( $post->ID, '_arctd_' . $key, true );
		}
		$d['type']   = 'festival' === $d['type'] ? 'festival' : 'show';
		$d['status'] = $d['status'] ? $d['status'] : 'on';
		$d['secret'] = ! empty( $d['secret'] );
		$d['access'] = is_array( $d['access'] ) ? $d['access'] : array();
		$d['going']  = (int) get_post_meta( $post->ID, '_arctd_going', true );
		$d['past']   = $d['date'] && ( $d['end_date'] ? $d['end_date'] : $d['date'] ) < self::today();

		$terms     = get_the_terms( $post, ARCTD_Post_Types::TOUR );
		$d['tour'] = null;
		if ( $terms && ! is_wp_error( $terms ) ) {
			$t         = $terms[0];
			$color     = get_term_meta( $t->term_id, 'arctd_color', true );
			$d['tour'] = array(
				'slug'     => $t->slug,
				'name'     => $t->name,
				'subtitle' => get_term_meta( $t->term_id, 'arctd_subtitle', true ),
				'color'    => $color ? $color : '',
			);
		}
		return $d;
	}

	/**
	 * Festival days between start and end, with the play day marked.
	 *
	 * @param array $show Show.
	 * @return array List of [label, day, is_play].
	 */
	public static function festival_days( $show ) {
		if ( 'festival' !== $show['type'] || ! $show['date'] ) {
			return array();
		}
		$days  = array();
		$start = strtotime( $show['date'] . ' 12:00:00' );
		$end   = $show['end_date'] ? strtotime( $show['end_date'] . ' 12:00:00' ) : $start;
		for ( $t = $start, $i = 0; $t <= $end && $i < 14; $t += DAY_IN_SECONDS, $i++ ) {
			$ymd    = gmdate( 'Y-m-d', $t );
			$days[] = array(
				'dow'  => date_i18n( 'D', $t ),
				'day'  => date_i18n( 'j', $t ),
				'play' => $ymd === $show['play_date'],
			);
		}
		return $days;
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
			if ( $in_enc ) {
				$encore[] = $line;
			} else {
				$main[] = $line;
			}
		}
		return array(
			'main'   => $main,
			'encore' => $encore,
		);
	}
}
