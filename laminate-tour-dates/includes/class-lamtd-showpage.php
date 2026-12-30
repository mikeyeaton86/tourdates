<?php
/**
 * The page of a show that hasn't happened yet: its heading, its tickets and how it's laid out.
 *
 * The heading and the ticket bar always come first. Everything under them is a section, in the order
 * the artist chose in Look > Layout. Past shows are drawn by LAMTD_Render::single().
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Upcoming show pages.
 */
class LAMTD_Showpage {

	/**
	 * How often the page's title was asked for before our part. WordPress itself does it once, to label
	 * its "Continue reading" link, so a theme that prints it makes two.
	 *
	 * @var int
	 */
	private static $titled = 0;

	/**
	 * Is one of our own pages being drawn? Then a title asked for isn't the theme's.
	 *
	 * @var bool
	 */
	private static $drawing = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'the_title', array( __CLASS__, 'spot_title' ), 10, 2 );
	}

	/**
	 * Most themes print the show's name above its page. Notice when they do, so it isn't there twice.
	 *
	 * @param string $title Title.
	 * @param int    $id    Post.
	 * @return string
	 */
	public static function spot_title( $title, $id = 0 ) {
		if ( ! self::$drawing && $id && in_the_loop() && is_main_query() && is_singular( LAMTD_Post_Types::SHOW ) && (int) get_queried_object_id() === (int) $id ) {
			++self::$titled;
		}
		return $title;
	}

	/**
	 * A show's name, without mistaking our own look at it for the theme's.
	 *
	 * @param WP_Post $post Show.
	 * @return string
	 */
	public static function name( $post ) {
		$was           = self::$drawing;
		self::$drawing = true;
		$name          = get_the_title( $post );
		self::$drawing = $was;
		return $name;
	}

	/**
	 * How a show page can be laid out.
	 *
	 * @return array key => label.
	 */
	public static function looks() {
		/**
		 * Filters the layouts of an upcoming show page. An add-on that adds one draws its picture with
		 * lamtd_show_picture.
		 *
		 * @param array $looks key => label.
		 */
		return (array) apply_filters(
			'lamtd_show_looks',
			array(
				'photo'  => __( 'Photo: a big picture on top', 'laminate-tour-dates' ),
				'ticket' => __( 'Ticket: tickets stay beside the page', 'laminate-tour-dates' ),
			)
		);
	}

	/**
	 * The page.
	 *
	 * @param array  $s     Show.
	 * @param string $when  Its date, written out.
	 * @param string $times Doors and show time.
	 * @return string
	 */
	public static function html( $s, $when, $times ) {
		self::$drawing = true;
		$set           = LAMTD_Settings::get();
		$st            = wp_parse_args( (array) $set['style'], LAMTD_Settings::style_defaults() );
		$looks         = self::looks();
		$look          = isset( $looks[ $st['show_look'] ] ) ? $st['show_look'] : 'photo';
		$order         = LAMTD_Settings::section_order( false );
		$parts         = array(
			'tickets' => self::tickets( $s ),
			'buttons' => self::buttons( $s ),
			'facts'   => self::facts( $s ),
			'running' => LAMTD_Running::html( $s ),
		);

		// The big picture: a photo, or what an add-on puts there.
		$pic    = '';
		$photo  = 'photo' === $look || 'ticket' === $look ? self::hero_id( $s ) : 0;
		$media  = in_array( 'media', $order, true ) ? self::media( $s, $photo, 'ticket' === $look ) : '';
		$beside = 'ticket' === $look && '' !== $media;
		if ( 'photo' !== $look && 'ticket' !== $look ) {
			/**
			 * Filters the picture on top of a show page, for a layout added with lamtd_show_looks.
			 *
			 * @param string $html HTML; '' to fall back to the photo.
			 * @param string $look Layout.
			 * @param array  $s    Show.
			 */
			$pic = (string) apply_filters( 'lamtd_show_picture', '', $look, $s );
			if ( '' === $pic ) {
				$look  = 'photo';
				$photo = self::hero_id( $s );
				$media = in_array( 'media', $order, true ) ? self::media( $s, $photo ) : '';
			}
		}
		if ( '' === $pic && $photo && ! $beside && LAMTD_Elements::on( 'show_photo' ) ) {
			$pic = self::hero( $photo );
		}
		if ( 'photo' === $look && '' === $pic ) {
			$look = 'plain';
		}
		$parts['media'] = $media;
		$parts['venue'] = self::venue( $s, $look );

		/** This filter is documented in includes/class-lamtd-render.php */
		$parts = (array) apply_filters( 'lamtd_single_sections', $parts, $s );
		$parts = array_filter(
			$parts,
			static function ( $h ) {
				return '' !== trim( (string) $h );
			}
		);
		$drawn = array();
		foreach ( $order as $id ) {
			if ( isset( $parts[ $id ] ) ) {
				$drawn[ $id ] = LAMTD_Layout::mark( $id, $parts[ $id ] );
			}
		}

		$price = isset( $drawn['tickets'] ) && LAMTD_Elements::on( 'show_price' );
		$head  = self::head( $s, $when, $times, $price );
		$bar   = self::bar( $s, $drawn, $price );
		/** This filter is documented in includes/class-lamtd-render.php */
		$top   = (string) apply_filters( 'lamtd_single_top', '', $s );
		$count = isset( $drawn['tickets'] ) ? self::countdown( $s ) : '';
		unset( $drawn['tickets'], $drawn['buttons'] );

		$out  = '<div class="lamtd lamtd-single lamtd-show lamtd-show--' . esc_attr( $look ) . ' ' . esc_attr( LAMTD_Settings::style_classes() ) . '">';
		$out .= LAMTD_Render::crumbs( $s ) . LAMTD_Notices::html( $s, true );
		if ( 'ticket' === $look ) {
			$main = '';
			$side = isset( $drawn['venue'] ) ? '<div class="lamtd-show__where">' . $drawn['venue'] . '</div>' : '';
			unset( $drawn['venue'] );
			if ( $beside && isset( $drawn['media'] ) ) {
				$main .= '<div class="lamtd-show__shots">' . $drawn['media'] . '</div>';
				unset( $drawn['media'] );
			} elseif ( $pic ) {
				$main .= '<div class="lamtd-show__shots">' . $pic . '</div>';
			}
			$under = array_intersect_key( $drawn, array_flip( self::halves() ) );
			foreach ( self::rows( $under, true ) as $row ) {
				$main .= '<div class="lamtd-show__part">' . $row . '</div>';
			}
			$drawn = array_diff_key( $drawn, $under );
			$out  .= '<div class="lamtd-show__cols"><div class="lamtd-show__main"><div class="lamtd-show__title">' . $head . '</div>' . $main . '</div>';
			$out  .= '<aside class="lamtd-show__side"><div class="lamtd-show__card">' . $bar . $count . '</div>' . $side . '</aside></div>';
		} else {
			$out .= '<header class="lamtd-show__top">' . $pic . '<div class="lamtd-show__title">' . $head . '</div></header>' . $bar . $count;
		}
		$out .= $top;
		foreach ( self::rows( $drawn ) as $row ) {
			$out .= $row;
		}
		/** This filter is documented in includes/class-lamtd-render.php */
		$out .= apply_filters( 'lamtd_single_extra', '', $s );
		$out .= $set['badge'] ? LAMTD_Render::made_with() : '';

		self::$drawing = false;
		return LAMTD_Kses::clean( $out . '</div>' );
	}

	/**
	 * Sections that are short enough to share a row on a wide screen.
	 *
	 * @return string[]
	 */
	private static function halves() {
		/**
		 * Filters the sections of a show page that can sit side by side.
		 *
		 * @param string[] $ids Section ids.
		 */
		return (array) apply_filters( 'lamtd_show_halves', array( 'running', 'facts', 'venue' ) );
	}

	/**
	 * Put the sections in rows: two short ones that follow each other share one.
	 *
	 * @param array $parts  id => HTML, in order.
	 * @param bool  $single Never side by side.
	 * @return string[] Rows of HTML.
	 */
	private static function rows( $parts, $single = false ) {
		// Accessibility and age are two or three words, so they go under a neighbour that has the room.
		$ids = array_keys( $parts );
		$at  = array_search( 'facts', $ids, true );
		if ( false !== $at && count( $ids ) > 1 ) {
			foreach ( array( $at + 1, $at - 1 ) as $n ) {
				if ( isset( $ids[ $n ] ) && in_array( $ids[ $n ], array( 'running', 'venue' ), true ) ) {
					$parts[ $ids[ $n ] ] .= $parts['facts'];
					unset( $parts['facts'] );
					break;
				}
			}
		}
		$half = $single ? array() : self::halves();
		$rows = array();
		$ids  = array_keys( $parts );
		$n    = count( $ids );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( isset( $ids[ $i + 1 ] ) && in_array( $ids[ $i ], $half, true ) && in_array( $ids[ $i + 1 ], $half, true ) ) {
				$rows[] = '<div class="lamtd-show__two"><div>' . $parts[ $ids[ $i ] ] . '</div><div>' . $parts[ $ids[ $i + 1 ] ] . '</div></div>';
				++$i;
			} else {
				$rows[] = 'facts' === $ids[ $i ] ? $parts['facts'] : '<div class="lamtd-show__one">' . $parts[ $ids[ $i ] ] . '</div>';
			}
		}
		return $rows;
	}

	/* ---------- The heading and the ticket bar ---------- */

	/**
	 * Date, city, venue and times.
	 *
	 * @param array  $s     Show.
	 * @param string $when  Date.
	 * @param string $times Doors and show time.
	 * @param bool   $price The price has a place of its own.
	 * @return string
	 */
	private static function head( $s, $when, $times, $price ) {
		$fest = 'festival' === $s['type'];
		// The breadcrumbs name the tour already.
		$tag   = $fest || ! LAMTD_Elements::on( 'crumbs' ) ? LAMTD_Render::tag( $s ) : '';
		$bits  = array_filter( array( trim( $times, ' ·' ), $price || $fest ? '' : $s['price'] ) );
		$place = LAMTD_Show::place( $s );
		$city  = '' !== (string) $s['city'] ? $s['city'] : $place;
		$rest  = $place !== $city && 0 === strpos( $place, $city ) ? ltrim( substr( $place, strlen( $city ) ), ', ' ) : '';
		$venue = self::$titled > 1 ? '' : $s['title'];
		$out   = '<p class="lamtd-kicker">' . $tag . '<span>' . esc_html( $when ) . '</span></p>';
		$out  .= '<p class="lamtd-place">' . esc_html( $city ) . ( '' !== $rest ? '<span class="lamtd-place__rest">' . esc_html( $rest ) . '</span>' : '' ) . '</p>';
		if ( '' !== (string) $venue && LAMTD_Elements::on( 'show_venue' ) ) {
			$out .= '<p class="lamtd-show__venue">' . esc_html( html_entity_decode( $venue, ENT_QUOTES, 'UTF-8' ) ) . '</p>';
		}
		if ( $bits ) {
			$out .= '<p class="lamtd-times">' . esc_html( implode( ' · ', $bits ) ) . '</p>';
		}
		return $out . LAMTD_Render::day_strip( $s, 'lamtd-days--big' );
	}

	/**
	 * One calm row: the price and how tickets are going, the two buttons, then the quiet links.
	 *
	 * @param array $s     Show.
	 * @param array $drawn Sections, tickets and buttons among them.
	 * @param bool  $price Show the price.
	 * @return string
	 */
	private static function bar( $s, $drawn, $price ) {
		$out = '';
		if ( isset( $drawn['tickets'] ) ) {
			$tag  = $price && '' !== (string) $s['price'] ? '<b class="lamtd-show__price">' . esc_html( $s['price'] ) . '</b>' : '';
			$out .= str_replace( '<!--price-->', $tag, $drawn['tickets'] );
		}
		$out .= isset( $drawn['buttons'] ) ? $drawn['buttons'] : '';
		return '' === $out ? '' : '<div class="lamtd-show__bar">' . $out . '</div>';
	}

	/**
	 * The ticket status and the ticket button.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function tickets( $s ) {
		$off   = LAMTD_Notices::is_off( $s ) && LAMTD_Elements::on( 'show_notice' );
		$badge = $off ? '' : LAMTD_Render::badge( $s );
		$cta   = LAMTD_Render::cta( $s, true );
		if ( '' === $badge . $cta ) {
			return '';
		}
		return '<div class="lamtd-show__state"><!--price-->' . $badge . '</div>' . ( $cta ? '<div class="lamtd-show__buy">' . $cta . '</div>' : '' );
	}

	/**
	 * The countdown to when tickets go on sale.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function countdown( $s ) {
		if ( ! $s['onsale'] || LAMTD_Notices::is_off( $s ) || ! in_array( $s['status'], array( 'soon', 'pre' ), true ) ) {
			return '';
		}
		$on = date_create_immutable( str_replace( 'T', ' ', $s['onsale'] ), wp_timezone() );
		if ( ! $on || $on->getTimestamp() <= time() ) {
			return '';
		}
		$at = $on->getTimestamp();
		return '<div class="lamtd-countdown" data-lamtd-countdown="' . esc_attr( $at * 1000 ) . '"><p class="lamtd-lbl">' . esc_html__( 'Tickets on sale in', 'laminate-tour-dates' ) . '</p><p class="lamtd-cd" data-lamtd-cd>' . esc_html( LAMTD_Dates::text( $at, 'D j M' ) . ', ' . wp_date( get_option( 'time_format' ), $at ) ) . '</p></div>';
	}

	/**
	 * I'm going, then add to calendar and share as quiet links.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function buttons( $s ) {
		$off  = LAMTD_Notices::is_off( $s );
		$data = ' data-title="' . esc_attr( $s['title'] ) . '" data-url="' . esc_url( $s['url'] ) . '" data-card="' . esc_attr( wp_json_encode( LAMTD_Render::card_data( $s ) ) ) . '"';
		$out  = '';
		if ( LAMTD_Settings::value( 'going' ) && ! $off ) {
			$out .= '<button type="button" class="lamtd-btn lamtd-btn--line lamtd-show__going" data-lamtd-going="' . (int) $s['id'] . '"' . $data . ' aria-pressed="false"><span data-lamtd-going-label>' . esc_html__( 'I\'m going', 'laminate-tour-dates' ) . '</span> <b data-lamtd-going-n' . ( $s['going'] ? '' : ' hidden' ) . '>' . esc_html( number_format_i18n( $s['going'] ) ) . '</b></button>';
		}
		$links = $off ? '' : self::calendar( $s );
		$links .= '<button type="button" class="lamtd-lk" data-lamtd-share' . $data . '>' . self::icon( 'share' ) . '<span>' . esc_html__( 'Share', 'laminate-tour-dates' ) . '</span></button>';
		return $out . '<div class="lamtd-show__links">' . $links . '</div>';
	}

	/**
	 * Add to calendar: one link that opens a menu, or goes straight there when only one calendar is on.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function calendar( $s ) {
		$label = __( 'Add to calendar', 'laminate-tour-dates' );
		$items = array();
		if ( LAMTD_Elements::on( 'show_ics' ) ) {
			$items[] = array( 'lamtd-sb-ics', LAMTD_Calendar::ics_url( $s['id'] ), __( 'Apple / Outlook', 'laminate-tour-dates' ), '' );
		}
		if ( LAMTD_Elements::on( 'show_gcal' ) ) {
			$items[] = array( 'lamtd-sb-gcal', LAMTD_Calendar::google_url( $s ), __( 'Google Calendar', 'laminate-tour-dates' ), ' target="_blank" rel="noopener"' );
		}
		if ( ! $items ) {
			return '';
		}
		$text = self::icon( 'calendar' ) . '<span>' . esc_html( $label ) . '</span>';
		if ( 1 === count( $items ) ) {
			return '<a class="lamtd-lk ' . esc_attr( $items[0][0] ) . '" href="' . esc_url( $items[0][1] ) . '"' . $items[0][3] . '>' . $text . '</a>';
		}
		$menu = '';
		foreach ( $items as $i ) {
			$menu .= '<a role="menuitem" class="' . esc_attr( $i[0] ) . '" href="' . esc_url( $i[1] ) . '"' . $i[3] . '>' . esc_html( $i[2] ) . '</a>';
		}
		return '<span class="lamtd-cal" data-lamtd-cal><button type="button" class="lamtd-cal__btn lamtd-lk" aria-haspopup="true" aria-expanded="false">' . $text . '</button><span class="lamtd-cal__menu" role="menu" hidden><b>' . esc_html( $label . ' · ' . $s['title'] ) . '</b>' . $menu . '</span></span>';
	}

	/**
	 * Accessibility and age, as one line.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function facts( $s ) {
		$list = array_values( array_intersect_key( LAMTD_Show::access(), array_flip( $s['access'] ) ) );
		if ( $s['age'] && 'all' !== $s['age'] ) {
			$list[] = LAMTD_Show::ages()[ $s['age'] ];
		}
		return $list ? '<ul class="lamtd-facts"><li>' . implode( '</li><li>', array_map( 'esc_html', $list ) ) . '</li></ul>' : '';
	}

	/* ---------- Getting there ---------- */

	/**
	 * The venue, where it is and how to get there.
	 *
	 * @param array  $s    Show.
	 * @param string $look Layout.
	 * @return string
	 */
	private static function venue( $s, $look ) {
		if ( ! $s['city'] || LAMTD_Notices::is_off( $s ) ) {
			return '';
		}
		$name  = html_entity_decode( $s['title'], ENT_QUOTES, 'UTF-8' );
		$place = LAMTD_Show::place( $s );
		/**
		 * Filters where a show is, when an add-on knows it: [ latitude, longitude ].
		 *
		 * @param array|null $at Coordinates.
		 * @param array      $s  Show.
		 */
		$at    = apply_filters( 'lamtd_show_coords', null, $s );
		$links = array();
		if ( LAMTD_Elements::on( 'show_directions' ) ) {
			$links[] = array( 'lamtd-lk--dir', 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( implode( ', ', array_filter( array( $name, $place ) ) ) ), 'directions', __( 'Directions', 'laminate-tour-dates' ) );
		}
		if ( is_array( $at ) && LAMTD_Elements::on( 'show_streetview' ) ) {
			$links[] = array( 'lamtd-lk--view', 'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=' . round( (float) $at[0], 5 ) . ',' . round( (float) $at[1], 5 ), 'person', __( 'Street View', 'laminate-tour-dates' ) );
		}
		$go = '';
		foreach ( $links as $l ) {
			$go .= '<a class="lamtd-lk ' . esc_attr( $l[0] ) . '" href="' . esc_url( $l[1] ) . '" target="_blank" rel="noopener">' . self::icon( $l[2] ) . '<span>' . esc_html( $l[3] ) . '</span></a>';
		}
		/**
		 * Filters the map in "Getting there". Lite has none.
		 *
		 * @param string $html HTML.
		 * @param array  $s    Show.
		 * @param string $look Layout of the page.
		 */
		$map = (string) apply_filters( 'lamtd_show_map', '', $s, $look );
		return '<section class="lamtd-venue-box"><h2 class="lamtd-show__h">' . esc_html( LAMTD_Layout::name( 'venue', __( 'Getting there', 'laminate-tour-dates' ) ) ) . '</h2>' . $map
			. '<div class="lamtd-venue-box__row"><p class="lamtd-venue-box__at"><b>' . esc_html( $name ) . '</b><span>' . esc_html( $place ) . '</span></p>' . ( $go ? '<div class="lamtd-show__links">' . $go . '</div>' : '' ) . '</div></section>';
	}

	/* ---------- Photos and video ---------- */

	/**
	 * The photo for the top of the page: the show's own, or the artist's.
	 *
	 * @param array $s Show.
	 * @return int Attachment, or 0.
	 */
	private static function hero_id( $s ) {
		$band = (int) LAMTD_Settings::value( 'card_photo' );
		$own  = (int) get_post_thumbnail_id( $s['id'] );
		$id   = $band && ( ! $own || 'always' === LAMTD_Settings::value( 'card_photo_use' ) ) ? $band : $own;
		if ( $id && wp_attachment_is_image( $id ) ) {
			return $id;
		}
		$list = self::media_ids( $s );
		return $list ? $list[0] : 0;
	}

	/**
	 * The big photo.
	 *
	 * @param int $id Attachment.
	 * @return string
	 */
	private static function hero( $id ) {
		$meta  = wp_get_attachment_metadata( $id );
		$focus = LAMTD_Render::photo_focus( $id, isset( $meta['width'] ) ? (int) $meta['width'] : 0, isset( $meta['height'] ) ? (int) $meta['height'] : 0 );
		return '<div class="lamtd-show__photo" style="' . esc_attr( '--fx:' . $focus['x'] . '%;--fy:' . $focus['y'] . '%' ) . '">' . wp_get_attachment_image(
			$id,
			'2048x2048',
			false,
			array(
				'loading' => 'eager',
				'sizes'   => '(max-width: 1240px) 100vw, 1240px',
			)
		) . '</div>';
	}

	/**
	 * Photos for a show that hasn't happened yet: its own, else the artist's, else the best of recent shows.
	 *
	 * @param array $s Show.
	 * @return int[] Attachments.
	 */
	public static function media_ids( $s ) {
		static $known = array();
		$key = (int) $s['id'];
		if ( isset( $known[ $key ] ) ) {
			return $known[ $key ];
		}
		$pick = static function ( $csv ) {
			return array_values( array_filter( array_map( 'absint', explode( ',', (string) $csv ) ), 'wp_attachment_is_image' ) );
		};
		$ids  = $pick( $s['media'] );
		$ids  = $ids ? $ids : $pick( LAMTD_Settings::value( 'media' ) );
		if ( ! $ids && LAMTD_Settings::value( 'media_auto' ) ) {
			$past = get_posts(
				array(
					'post_type'      => LAMTD_Post_Types::SHOW,
					'post_status'    => 'publish',
					'posts_per_page' => 3,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'orderby'        => 'meta_value',
					'order'          => 'DESC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => '_lamtd_date',
							'value'   => LAMTD_Show::today(),
							'compare' => '<',
						),
						array(
							'key'     => '_lamtd_gallery',
							'value'   => '',
							'compare' => '!=',
						),
					),
				)
			);
			foreach ( $past as $p ) {
				$ids = array_merge( $ids, array_slice( $pick( get_post_meta( $p, '_lamtd_gallery', true ) ), 0, 3 ) );
			}
			$ids = array_values( array_unique( $ids ) );
		}
		$known[ $key ] = $ids;
		return $ids;
	}

	/**
	 * A video address as something the page can play.
	 *
	 * @param string $url Address.
	 * @return array|null [ kind (youtube, vimeo or file), what to play ].
	 */
	public static function video( $url ) {
		$url = trim( (string) $url );
		if ( preg_match( '~^https?://(?:www\.|m\.|music\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m ) ) {
			return array( 'youtube', 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&playsinline=1' );
		}
		if ( preg_match( '~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/([a-f0-9]+))?~', $url, $m ) ) {
			return array( 'vimeo', 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1' . ( isset( $m[2] ) ? '&h=' . $m[2] : '' ) );
		}
		if ( preg_match( '~^https?://[^\s"\'<>]+\.(?:mp4|m4v|webm|mov)(?:\?.*)?$~i', $url ) ) {
			return array( 'file', $url );
		}
		return null;
	}

	/**
	 * Photos and a video from the artist. Nothing is loaded from a video service until a fan taps play.
	 *
	 * @param array $s     Show.
	 * @param int   $photo The photo on top of the page, which isn't shown twice.
	 * @param bool  $lead  Nothing is on top of the page: that photo comes first here.
	 * @return string
	 */
	private static function media( $s, $photo, $lead = false ) {
		$ids   = self::media_ids( $s );
		$video = self::video( $s['video'] ? $s['video'] : LAMTD_Settings::value( 'video' ) );
		if ( $lead ) {
			$ids = $photo ? array_values( array_unique( array_merge( array( $photo ), $ids ) ) ) : $ids;
		} elseif ( $photo && count( $ids ) > 1 ) {
			$ids = array_values( array_diff( $ids, array( $photo ) ) );
		} elseif ( $photo && array( $photo ) === $ids && ! $video ) {
			return '';
		}
		$items = array();
		foreach ( $ids as $id ) {
			$it = LAMTD_Render::photo_item( $id, wp_get_attachment_caption( $id ), get_post_meta( $id, '_lamtd_ig', true ), 'band' );
			if ( $it ) {
				$items[] = $it;
			}
		}
		if ( ! $items && ! $video ) {
			return '';
		}
		// The video's still: the photo on top of the page, else the last one here, so no photo is shown twice.
		$back = 0;
		if ( $video && 'file' !== $video[0] ) {
			$last = ! $lead && $photo ? null : array_pop( $items );
			$back = $last ? $last['id'] : $photo;
		}
		$cells = array();
		foreach ( $items as $n => $it ) {
			$ig      = $it['ig'] ? '@' . $it['ig'] : '';
			$cap     = trim( $it['credit'] . ( $ig ? ' · ' . $ig : '' ), ' ·' );
			$focus   = LAMTD_Render::photo_focus( $it['id'], $it['w'], $it['h'] );
			$cells[] = '<a href="' . esc_url( $it['full'] ) . '" data-credit="' . esc_attr( $cap ) . '"' . ( $it['ig'] ? ' data-ig="' . esc_attr( $it['ig'] ) . '"' : '' ) . ' style="' . esc_attr( '--fx:' . $focus['x'] . '%;--fy:' . $focus['y'] . '%' ) . '">' . wp_get_attachment_image( $it['id'], $n ? 'medium_large' : 'large', false, array( 'loading' => 'lazy' ) ) . '</a>';
		}
		$shown = $video ? 4 : 5;
		if ( $video ) {
			$pic  = 'file' === $video[0]
				? '<video src="' . esc_url( $video[1] ) . '#t=0.1" muted loop playsinline preload="metadata" data-lamtd-loop></video>'
				: ( $back ? wp_get_attachment_image( $back, 'medium_large', false, array( 'loading' => 'lazy' ) ) : '' );
			$tile = '<button type="button" class="lamtd-med__video" data-lamtd-video="' . esc_attr( $video[0] ) . '" data-src="' . esc_url( $video[1] ) . '">' . $pic . '<span class="lamtd-med__play">' . esc_html__( 'Watch', 'laminate-tour-dates' ) . '</span></button>';
			array_splice( $cells, min( 1, count( $cells ) ), 0, array( $tile ) );
		}
		$total = count( $cells );
		// Two rows need four or five tiles; one, two or three make one row.
		$see = min( $shown, $total );
		$out = '';
		foreach ( $cells as $n => $c ) {
			$more = $n === $see - 1 && $total > $see ? ' data-more="+' . (int) ( $total - $see ) . '"' : '';
			$out .= '<li' . ( $n >= $see ? ' class="is-extra"' : '' ) . $more . '>' . $c . '</li>';
		}
		$title = LAMTD_Layout::name( 'media', __( 'From the band', 'laminate-tour-dates' ) );
		return '<section class="lamtd-media"><h2 class="lamtd-show__h">' . esc_html( $title ) . '</h2><ul class="lamtd-med is-' . (int) $see . ( $video ? ' has-video' : '' ) . '" data-lamtd-photos>' . $out . '</ul></section>';
	}

	/**
	 * The small pictures beside the quiet links.
	 *
	 * @param string $name Icon.
	 * @return string SVG.
	 */
	public static function icon( $name ) {
		$d = array(
			'calendar'   => 'M6.5 5h11a3 3 0 0 1 3 3v9.5a3 3 0 0 1-3 3h-11a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM3.5 10h17M8 2.8V7M16 2.8V7',
			'share'      => 'M12 15V3.5M7.5 7.5 12 3l4.5 4.5M5 12v6.5A2.5 2.5 0 0 0 7.5 21h9a2.5 2.5 0 0 0 2.5-2.5V12',
			'directions' => 'M20.5 3.5 3.5 10.6l7.2 2.7 2.7 7.2z',
			'person'     => 'M12 10.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zM7 21c0-5 1.6-8 5-8s5 3 5 8',
		);
		return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="' . $d[ $name ] . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}
