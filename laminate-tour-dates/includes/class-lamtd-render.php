<?php
/**
 * Front-end output: the tour list, show pages and the shortcode.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the fan-facing parts.
 */
class LAMTD_Render {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'laminate_tour_dates', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_content' ) );
		add_filter( 'get_the_date', array( __CLASS__, 'show_date' ), 10, 3 );
	}

	/**
	 * Register front-end assets (enqueued only where Laminate output appears).
	 */
	public static function register_assets() {
		wp_register_style( 'lamtd', LAMTD_URL . 'assets/css/laminate.css', array(), LAMTD_VERSION );
		wp_register_script( 'lamtd', LAMTD_URL . 'assets/js/laminate.js', array(), LAMTD_VERSION, true );
		wp_localize_script(
			'lamtd',
			'LAMTD',
			array(
				'rest'  => esc_url_raw( rest_url( 'laminate/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'all'       => __( 'Everywhere', 'laminate-tour-dates' ),
					/* translators: %d: number of shows */
					'results'   => __( '%d shows', 'laminate-tour-dates' ),
					'result'    => __( '1 show', 'laminate-tour-dates' ),
					'none'      => __( 'No shows match these filters.', 'laminate-tour-dates' ),
					'wrongCode' => __( 'That code didn\'t work. Check it and try again.', 'laminate-tour-dates' ),
					'moreTours' => __( 'More tours', 'laminate-tour-dates' ),
					'onsale'    => __( 'On sale now', 'laminate-tour-dates' ),
					'going'     => __( 'You\'re going!', 'laminate-tour-dates' ),
					'goingNow'  => __( 'You\'re going! Share it so your friends can come too.', 'laminate-tour-dates' ),
					'shareCard' => __( 'Share', 'laminate-tour-dates' ),
					'notNow'    => __( 'Not now', 'laminate-tour-dates' ),
					'days'      => __( 'd', 'laminate-tour-dates' ),
					'hours'     => __( 'h', 'laminate-tour-dates' ),
					'mins'      => __( 'm', 'laminate-tour-dates' ),
					'secs'      => __( 's', 'laminate-tour-dates' ),
					'close'     => __( 'Close', 'laminate-tour-dates' ),
					'prev'      => __( 'Previous photo', 'laminate-tour-dates' ),
					'next'      => __( 'Next photo', 'laminate-tour-dates' ),
					'pause'     => __( 'Pause the slideshow', 'laminate-tour-dates' ),
					'play'      => __( 'Play the slideshow', 'laminate-tour-dates' ),
					/* translators: 1: photo number, 2: number of photos */
					'photoN'    => __( 'Photo %1$s of %2$s', 'laminate-tour-dates' ),
				),
			)
		);
	}

	/**
	 * Style the block previews inside the block editor (its iframe loads what is enqueued here),
	 * so a freshly added Laminate block already looks like the live site.
	 */
	public static function editor_assets() {
		if ( ! is_admin() ) {
			return;
		}
		if ( ! wp_style_is( 'lamtd', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'lamtd' );
		$css = LAMTD_Settings::font_face_css() . '.lamtd{' . LAMTD_Settings::css_vars() . '}' . LAMTD_Elements::css()
			. '.lamtd .lamtd-rv{opacity:1;transform:none;filter:none}';
		wp_add_inline_style( 'lamtd', wp_strip_all_tags( $css ) );
		LAMTD_Fonts::enqueue();
	}

	/**
	 * Enqueue assets and print theme variables once.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( 'lamtd', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'lamtd' );
		wp_enqueue_script( 'lamtd' );
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$css  = LAMTD_Settings::font_face_css() . '.lamtd{' . LAMTD_Settings::css_vars() . '}' . LAMTD_Elements::css();
		wp_add_inline_style( 'lamtd', wp_strip_all_tags( $css ) );
		LAMTD_Fonts::enqueue();
	}

	/**
	 * Shortcode: [laminate_tour_dates tour="" when="upcoming|past" limit="" filters="yes|no" chips="yes|no" style="saved style name"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'tour'    => '',
				'when'    => 'upcoming',
				'limit'   => 0,
				'filters' => 'yes',
				'chips'   => 'yes',
				'style'   => '',
			),
			$atts,
			'laminate_tour_dates'
		);
		$html = LAMTD_Styles::wrap(
			$atts['style'],
			function () use ( $atts ) {
				return self::tour_list(
					array(
						'tour'    => sanitize_title( $atts['tour'] ),
						'when'    => in_array( $atts['when'], array( 'upcoming', 'past', 'all' ), true ) ? $atts['when'] : 'upcoming',
						'limit'   => absint( $atts['limit'] ),
						'filters' => 'no' !== $atts['filters'],
						'chips'   => 'no' !== $atts['chips'],
						'parts'   => true,
					)
				);
			}
		);
		/**
		 * Filters the tour list shortcode's HTML (add-ons use this, for example for A/B tests).
		 *
		 * @param string $html Output.
		 * @param array  $atts Shortcode attributes.
		 */
		return LAMTD_Kses::clean( apply_filters( 'lamtd_tour_list_output', $html, $atts ) );
	}

	/**
	 * Ticket status badge.
	 *
	 * @param array $s    Show.
	 * @param bool  $link Open the show page when it's tapped, for places other than the show page itself.
	 * @return string
	 */
	public static function badge( $s, $link = false ) {
		$labels = LAMTD_Show::statuses();
		$st     = $s['status'];
		$cls    = 'lamtd-badge--' . $st;
		$attrs  = '';
		$text   = isset( $labels[ $st ] ) ? $labels[ $st ] : '';
		if ( 'cancelled' !== $st && LAMTD_Notices::is_off( $s ) ) {
			$cls  = 'lamtd-badge--cancelled';
			$text = LAMTD_Notices::word( 'postponed' );
		} elseif ( 'near' === $st && 'text' === $s['near_mode'] ) {
			// The artist's own words, over a fill they chose.
			$cls  .= ' lamtd-badge--words lamtd-fill';
			$text  = '' !== $s['near_text'] ? $s['near_text'] : $text;
			$attrs = ' data-lamtd-fill="" style="--lamtd-fill:' . esc_attr( LAMTD_Notices::fill( $s ) ) . '%"';
		} elseif ( 'near' === $st && $s['left'] ) {
			$left = (int) $s['left'];
			$cls .= ' lamtd-fill';
			/* translators: %d: percent of tickets left */
			$text  = sprintf( __( '%d%% left', 'laminate-tour-dates' ), $left );
			$attrs = ' data-lamtd-fill="' . esc_attr( $left ) . '" style="--lamtd-fill:' . esc_attr( 100 - $left ) . '%"';
		} elseif ( 'out' === $st && 'stamp' === LAMTD_Settings::value( 'soldout' ) ) {
			$cls .= ' lamtd-stamp';
		}
		$tag = 'span';
		if ( $link && $s['url'] && '' !== $text ) {
			$tag = 'a';
			/* translators: 1: ticket status, such as "On sale", 2: venue or festival name. Read aloud for a link to the show page. */
			$attrs .= ' href="' . esc_url( $s['url'] ) . '" aria-label="' . esc_attr( sprintf( __( '%1$s: see %2$s', 'laminate-tour-dates' ), $text, $s['title'] ) ) . '"';
		}
		return '<' . $tag . ' class="lamtd-badge ' . esc_attr( $cls ) . '"' . $attrs . '><span>' . esc_html( $text ) . '</span></' . $tag . '>';
	}

	/**
	 * The badge beside the ticket button. When a show is off, its notice already says so.
	 *
	 * @param array  $s    Show.
	 * @param string $el   Element switch for the notice in this place.
	 * @param bool   $link Link the badge to the show page.
	 * @return string
	 */
	private static function acts_badge( $s, $el, $link = false ) {
		return LAMTD_Notices::is_off( $s ) && LAMTD_Elements::on( $el ) ? '' : self::badge( $s, $link );
	}

	/**
	 * Main call-to-action for a show.
	 *
	 * @param array $s   Show.
	 * @param bool  $big Larger wording for the show page.
	 * @return string
	 */
	public static function cta( $s, $big = false ) {
		$fest = 'festival' === $s['type'];
		if ( LAMTD_Notices::is_off( $s ) ) {
			return $big ? '' : '<a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'laminate-tour-dates' ) . '</a>';
		}
		if ( 'out' === $s['status'] ) {
			if ( $fest && $s['ticket_url'] ) {
				return '<a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener" data-lamtd-ticket="' . (int) $s['id'] . '">' . esc_html__( 'Resale', 'laminate-tour-dates' ) . '</a>';
			}
			return $big ? '' : '<a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'laminate-tour-dates' ) . '</a>';
		}
		if ( 'soon' === $s['status'] || ! $s['ticket_url'] ) {
			return $big ? '' : '<a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'laminate-tour-dates' ) . '</a>';
		}
		if ( $fest ) {
			$label = $big ? __( 'Get festival tickets', 'laminate-tour-dates' ) : __( 'Tickets', 'laminate-tour-dates' );
		} else {
			$label = $big ? __( 'Buy tickets', 'laminate-tour-dates' ) : __( 'Tickets', 'laminate-tour-dates' );
		}
		$multi = LAMTD_Outlets::button( $s, $label );
		if ( null !== $multi ) {
			return $multi;
		}
		return '<a class="lamtd-btn" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener" data-lamtd-ticket="' . (int) $s['id'] . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Last day of a festival that runs over several days, as a timestamp, or 0.
	 *
	 * @param array $s Show.
	 * @return int
	 */
	private static function last_day( $s ) {
		return 'festival' === $s['type'] && $s['end_date'] && $s['end_date'] !== $s['date'] ? LAMTD_Show::ts( $s['end_date'] ) : 0;
	}

	/**
	 * The short meta line under a show title.
	 *
	 * @param array $s          Show.
	 * @param bool  $with_price Add the ticket price.
	 * @return string
	 */
	public static function meta_line( $s, $with_price = true ) {
		$parts = array( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) );
		// Festivals show the day the artist plays in the "We play" chip instead.
		if ( 'festival' !== $s['type'] ) {
			if ( $s['time'] ) {
				// Non-breaking spaces keep "Show 7:30 pm" together when the line wraps.
				/* translators: %s: show time */
				$parts[] = str_replace( ' ', "\u{00A0}", sprintf( __( 'Show %s', 'laminate-tour-dates' ), wp_date( get_option( 'time_format' ), LAMTD_Show::ts( $s['date'], $s['time'] ) ) ) );
			}
			if ( $s['price'] && $with_price ) {
				$parts[] = $s['price'];
			}
		}
		return implode( ' · ', array_filter( $parts ) );
	}

	/**
	 * Festival "We play" chip: only the day the artist performs, not the whole festival.
	 *
	 * @param array  $s     Show.
	 * @param string $extra Extra class.
	 * @return string
	 */
	public static function day_strip( $s, $extra = '' ) {
		if ( 'festival' !== $s['type'] || empty( $s['play_days'] ) ) {
			return '';
		}
		$ts = array_map( array( 'LAMTD_Show', 'ts' ), $s['play_days'] );
		return '<span class="lamtd-days ' . esc_attr( $extra ) . '">' . self::play_chip( $ts ) . '</span>';
	}

	/**
	 * The "We play" chip. The artist can change the wording and put it before or after the date.
	 *
	 * @param int[] $days Timestamps of the days played, in order.
	 * @return string
	 */
	public static function play_chip( $days ) {
		$label = trim( (string) LAMTD_Settings::value( 'play_label' ) );
		$label = '' === $label ? __( 'We play', 'laminate-tour-dates' ) : $label;
		$date  = '<span data-lamtd-playdate>' . self::days_text( $days ) . '</span>';
		$text  = '<i data-lamtd-playlabel>' . esc_html( $label ) . '</i>';
		$parts = 'before' === LAMTD_Settings::value( 'play_pos' ) ? $text . ' ' . $date : $date . ' ' . $text;
		return '<span class="lamtd-day is-play">' . $parts . '</span>';
	}

	/**
	 * Days as "<b>Sat</b> 26 & <b>Sun</b> 27 Jun", in the artist's date format.
	 *
	 * @param int[] $days Timestamps.
	 * @return string HTML.
	 */
	public static function days_text( $days ) {
		$parts = LAMTD_Dates::days( $days );
		if ( count( $parts ) < 2 ) {
			return implode( '', $parts );
		}
		$last = array_pop( $parts );
		/* translators: joins the last two days, e.g. "Sat 26 & Sun 27 Jun" */
		return implode( ', ', $parts ) . esc_html__( ' & ', 'laminate-tour-dates' ) . $last;
	}

	/**
	 * Tour tag.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function tag( $s ) {
		if ( 'festival' === $s['type'] ) {
			return '<span class="lamtd-tag lamtd-tag--fest"><i style="background:var(--lamtd-fest)"></i>' . esc_html__( 'Festival', 'laminate-tour-dates' ) . '</span>';
		}
		if ( $s['tour'] ) {
			$c = $s['tour']['color'] ? $s['tour']['color'] : 'var(--lamtd-accent)';
			return '<span class="lamtd-tag"><i style="background:' . esc_attr( $c ) . '"></i>' . esc_html( $s['tour']['name'] ) . '</span>';
		}
		return '';
	}

	/**
	 * The tour list.
	 *
	 * @param array $args tour, when, limit, filters, chips.
	 * @return string
	 */
	public static function tour_list( $args ) {
		self::enqueue();
		LAMTD_Customize::enqueue();
		$args  = wp_parse_args(
			$args,
			array(
				'tour'    => '',
				'when'    => 'upcoming',
				'limit'   => 0,
				'filters' => true,
				'chips'   => true,
				// Mark where add-ons' parts go, for the lamtd_tour_list_output filter.
				'parts'   => false,
			)
		);
		$shows = LAMTD_Show::query( $args );
		$s     = LAMTD_Settings::get();
		$past  = 'past' === $args['when'];

		$going = $s['going'] && $s['going_list'] && ! $past;
		$parts = array(
			'tours'   => '',
			'filters' => '',
			'prompt'  => '',
			'dates'   => '',
		);
		if ( $args['chips'] && ! $args['tour'] && ! $past ) {
			$parts['tours'] = self::chips( $shows );
		}
		if ( $args['filters'] && ! $past && count( $shows ) > 1 && LAMTD_Layout::tour_on( 'filters' ) ) {
			$parts['filters'] = self::filters( $shows, (array) $s['filters'] );
		}
		if ( $shows && $going && $s['going_prompt'] ) {
			$parts['prompt'] = '<div class="lamtd-nudge" data-lamtd-nudge hidden><span class="lamtd-nudge__dot" aria-hidden="true"></span><p>' . esc_html( $s['going_text'] ? $s['going_text'] : self::going_prompt_default() ) . '</p><button type="button" class="lamtd-nudge__x" data-lamtd-nudge-x aria-label="' . esc_attr__( 'Dismiss', 'laminate-tour-dates' ) . '">×</button></div>';
		}

		ob_start();
		if ( ! $shows ) {
			echo '<p class="lamtd-empty">' . esc_html( $past ? __( 'No past shows yet.', 'laminate-tour-dates' ) : __( 'No dates announced yet. Check back soon.', 'laminate-tour-dates' ) ) . '</p>';
		} else {
			echo '<ol class="lamtd-rows">';
			foreach ( $shows as $show ) {
				LAMTD_Kses::out( self::row( $show ) );
			}
			echo '</ol>';
			echo '<p class="lamtd-empty" data-lamtd-none hidden>' . esc_html__( 'No shows match these filters.', 'laminate-tour-dates' ) . ' <button type="button" class="lamtd-link" data-lamtd-clear>' . esc_html__( 'Clear filters', 'laminate-tour-dates' ) . '</button></p>';
		}
		$hidden = $past ? 0 : LAMTD_Show::hidden_count();
		if ( $hidden ) {
			LAMTD_Kses::out( self::passcode_form( $hidden ) );
		}
		$parts['dates'] = ob_get_clean();
		LAMTD_Schema::queue_list( $shows );

		$page = LAMTD_Layout::fill( $parts );
		$html = '<div class="lamtd lamtd-list ' . esc_attr( LAMTD_Settings::style_classes() ) . '" data-lamtd-list' . ( $going ? ' data-lamtd-card-base="' . esc_attr( wp_json_encode( self::card_base() ) ) . '"' : '' ) . '>'
			. $page['inside'] . ( $s['badge'] ? self::made_with() : '' ) . '</div>';
		$html = LAMTD_Kses::clean( $html );
		// Past lists are only dates. Elsewhere, the marks say where add-ons' parts go.
		return $args['parts'] && ! $past ? $page['before'] . $html . '<!--lamtd:end-->' . $page['after'] : preg_replace( '/<!--lamtd:[a-z_]+-->/', '', $html );
	}

	/**
	 * Laminate logomark SVG: a tour pass (laminate) on the rainbow tile.
	 *
	 * @param int $size Pixel size.
	 * @return string
	 */
	public static function logomark( $size = 18 ) {
		$id = 'lamtd-g' . wp_rand( 100, 99999 );
		return '<svg aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 100 100"><defs><linearGradient id="' . $id . 'a" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient><radialGradient id="' . $id . 'b" cx=".15" cy=".1" r=".7"><stop offset="0" stop-color="#FF5E7E" stop-opacity=".9"/><stop offset="1" stop-color="#FF5E7E" stop-opacity="0"/></radialGradient><radialGradient id="' . $id . 'c" cx=".95" cy=".95" r=".7"><stop offset="0" stop-color="#7B8CFF" stop-opacity=".85"/><stop offset="1" stop-color="#7B8CFF" stop-opacity="0"/></radialGradient></defs><rect width="100" height="100" rx="26" fill="url(#' . $id . 'a)"/><rect width="100" height="100" rx="26" fill="url(#' . $id . 'b)"/><rect width="100" height="100" rx="26" fill="url(#' . $id . 'c)"/><path fill="#fff" fill-rule="evenodd" d="M37.35 13.2H62.65A11.5 11.5 0 0 1 74.15 24.7V75.3A11.5 11.5 0 0 1 62.65 86.8H37.35A11.5 11.5 0 0 1 25.85 75.3V24.7A11.5 11.5 0 0 1 37.35 13.2ZM44.6 21.25H55.4A2.65 2.65 0 0 1 55.4 26.54H44.6A2.65 2.65 0 0 1 44.6 21.25ZM37.35 36.2H45.4V67.25H62.65V75.3H37.35Z"/></svg>';
	}

	/**
	 * Opt-in "Made with Laminate" badge.
	 *
	 * @return string
	 */
	public static function made_with() {
		return '<p class="lamtd-made"><a href="' . esc_url( apply_filters( 'lamtd_home_url', 'https://wordpress.org/plugins/laminate-tour-dates/' ) ) . '" target="_blank" rel="noopener">' . self::logomark( 18 ) . '<span>' . esc_html__( 'Made with', 'laminate-tour-dates' ) . ' <b>Laminate</b></span></a></p>';
	}

	/**
	 * Tour chips.
	 *
	 * @param array $shows Shows.
	 * @return string
	 */
	private static function chips( $shows ) {
		$tours = array();
		$fest  = 0;
		foreach ( $shows as $s ) {
			if ( 'festival' === $s['type'] ) {
				++$fest;
			} elseif ( $s['tour'] ) {
				$k = $s['tour']['slug'];
				if ( ! isset( $tours[ $k ] ) ) {
					$tours[ $k ] = array(
						'name'  => $s['tour']['name'],
						'color' => $s['tour']['color'],
						'n'     => 0,
					);
				}
				++$tours[ $k ]['n'];
			}
		}
		$buttons = array( 'all' => __( 'Everything', 'laminate-tour-dates' ) ) + wp_list_pluck( $tours, 'name' ) + ( $fest ? array( '__fest' => __( 'Festivals', 'laminate-tour-dates' ) ) : array() );
		$buttons = LAMTD_Layout::menu( 'tours', $buttons );
		if ( count( $buttons ) < 3 ) {
			return '';
		}
		$html = '<div class="lamtd-chips" role="group" aria-label="' . esc_attr__( 'Tours', 'laminate-tour-dates' ) . '">';
		foreach ( $buttons as $slug => $name ) {
			$all   = 'all' === $slug;
			$dot   = '__fest' === $slug ? 'var(--lamtd-fest)' : ( $all || ! $tours[ $slug ]['color'] ? 'var(--lamtd-accent)' : $tours[ $slug ]['color'] );
			$n     = $all ? count( $shows ) : ( '__fest' === $slug ? $fest : $tours[ $slug ]['n'] );
			$html .= '<button type="button" class="lamtd-chip' . ( $all ? ' is-on' : '' ) . '" data-lamtd-chip="' . esc_attr( $all ? '' : $slug ) . '" aria-pressed="' . ( $all ? 'true' : 'false' ) . '">' . ( $all ? '' : '<i style="background:' . esc_attr( $dot ) . '"></i>' ) . esc_html( $name ) . ' <span>' . (int) $n . '</span></button>';
		}
		return $html . '</div>';
	}

	/**
	 * Filter bar: a shop-style location dropdown plus a filters panel.
	 *
	 * @param array $shows   Shows.
	 * @param array $enabled Enabled filters.
	 * @return string
	 */
	private static function filters( $shows, $enabled ) {
		$groups   = array();
		$add      = static function ( $g, $val, $label ) use ( &$groups ) {
			if ( '' === (string) $val ) {
				return;
			}
			if ( ! isset( $groups[ $g ][ $val ] ) ) {
				$groups[ $g ][ $val ] = array(
					'label' => $label,
					'n'     => 0,
				);
			}
			++$groups[ $g ][ $val ]['n'];
		};
		$regions  = LAMTD_Show::regions();
		$statuses = LAMTD_Show::statuses();
		$sizes    = LAMTD_Show::sizes();
		$access   = LAMTD_Show::access();
		$ages     = LAMTD_Show::ages();
		$cur      = LAMTD_Settings::value( 'currency' );
		$bands    = array( 30, 60, 100 );
		foreach ( $shows as $s ) {
			if ( $s['region'] ) {
				$add( 'region', $s['region'], $regions[ $s['region'] ] );
			}
			if ( $s['country'] ) {
				$add( 'country', $s['country'], $s['country'] );
			}
			$add( 'month', substr( $s['date'], 0, 7 ), wp_date( 'F Y', LAMTD_Show::ts( $s['date'] ) ) );
			$add( 'status', $s['status'], $statuses[ $s['status'] ] );
			$add( 'type', $s['type'], 'festival' === $s['type'] ? __( 'Festivals', 'laminate-tour-dates' ) : __( 'Headline shows', 'laminate-tour-dates' ) );
			if ( $s['size'] ) {
				$add( 'size', $s['size'], $sizes[ $s['size'] ] );
			}
			foreach ( $s['access'] as $a ) {
				$add( 'access', $a, $access[ $a ] );
			}
			$add( 'age', $s['age'] ? $s['age'] : 'all', $ages[ $s['age'] ? $s['age'] : 'all' ] );
			if ( '' !== (string) $s['price_from'] ) {
				foreach ( $bands as $b ) {
					if ( (float) $s['price_from'] <= $b ) {
						/* translators: 1: currency symbol, 2: amount */
						$add( 'price', (string) $b, sprintf( __( 'Under %1$s%2$s', 'laminate-tour-dates' ), $cur, $b ) );
					}
				}
			}
		}

		$titles = array_intersect_key( LAMTD_Layout::menu( 'filters', LAMTD_Settings::filter_list() ), array_flip( $enabled ) );
		$where  = '';
		if ( in_array( 'location', $enabled, true ) && ( count( isset( $groups['region'] ) ? $groups['region'] : array() ) > 1 || count( isset( $groups['country'] ) ? $groups['country'] : array() ) > 1 ) ) {
			$where .= '<div class="lamtd-dd" data-lamtd-dd><button type="button" class="lamtd-ddbtn" aria-expanded="false" data-lamtd-ddbtn><span class="lamtd-ddlbl">' . esc_html( $titles['location'] ) . ': </span><b data-lamtd-ddval>' . esc_html__( 'Everywhere', 'laminate-tour-dates' ) . '</b><span aria-hidden="true">▾</span></button><div class="lamtd-ddmenu" hidden data-lamtd-ddmenu>';
			$where .= '<button type="button" class="lamtd-opt is-on" data-lamtd-loc="">' . esc_html__( 'Everywhere', 'laminate-tour-dates' ) . ' <span>' . count( $shows ) . '</span></button>';
			if ( ! empty( $groups['region'] ) && count( $groups['region'] ) > 1 ) {
				$where .= '<p class="lamtd-ddhead">' . esc_html__( 'Regions', 'laminate-tour-dates' ) . '</p>';
				foreach ( $groups['region'] as $k => $o ) {
					$where .= '<button type="button" class="lamtd-opt" data-lamtd-loc="r:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			if ( ! empty( $groups['country'] ) && count( $groups['country'] ) > 1 ) {
				ksort( $groups['country'] );
				$where .= '<p class="lamtd-ddhead">' . esc_html__( 'Countries', 'laminate-tour-dates' ) . '</p>';
				foreach ( $groups['country'] as $k => $o ) {
					$where .= '<button type="button" class="lamtd-opt" data-lamtd-loc="c:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			$where .= '</div></div>';
		}

		$panel = '';
		foreach ( $titles as $g => $title ) {
			if ( empty( $groups[ $g ] ) || count( $groups[ $g ] ) < 2 ) {
				continue;
			}
			$panel .= '<fieldset class="lamtd-fx" data-lamtd-group="' . esc_attr( $g ) . '"><legend>' . esc_html( $title ) . '</legend>';
			foreach ( $groups[ $g ] as $val => $o ) {
				$panel .= '<label class="lamtd-fopt"><input type="checkbox" value="' . esc_attr( $val ) . '"> <span>' . esc_html( $o['label'] ) . '</span> <em>' . (int) $o['n'] . '</em></label>';
			}
			$panel .= '</fieldset>';
		}
		$more = '';
		if ( $panel ) {
			$more = '<button type="button" class="lamtd-ddbtn" data-lamtd-open aria-expanded="false"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg> ' . esc_html__( 'Filters', 'laminate-tour-dates' ) . ' <b data-lamtd-fxcount hidden></b></button>';
		}
		// The location menu comes first unless the artist put other filters before it.
		$html = '<div class="lamtd-bar">' . ( 'location' === (string) key( $titles ) ? $where . $more : $more . $where );
		/**
		 * Extra buttons in the filter bar, from add-ons.
		 *
		 * @param string $extra HTML (escaped by the add-on).
		 * @param array  $shows Shows in the list.
		 */
		$html .= LAMTD_Kses::clean( apply_filters( 'lamtd_filter_bar', '', $shows ) );
		$html .= '<span class="lamtd-count" data-lamtd-count aria-live="polite"></span>';
		$html .= '<button type="button" class="lamtd-link" data-lamtd-clear hidden>' . esc_html__( 'Clear all', 'laminate-tour-dates' ) . '</button>';
		$html .= '</div>';
		if ( $panel ) {
			$html .= '<div class="lamtd-drawer" hidden data-lamtd-drawer><div class="lamtd-drawer__scrim" data-lamtd-close></div><div class="lamtd-drawer__panel" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Filters', 'laminate-tour-dates' ) . '"><div class="lamtd-drawer__head"><h2>' . esc_html__( 'Filters', 'laminate-tour-dates' ) . '</h2><button type="button" class="lamtd-x" data-lamtd-close aria-label="' . esc_attr__( 'Close filters', 'laminate-tour-dates' ) . '">×</button></div>' . $panel . '<div class="lamtd-drawer__foot"><button type="button" class="lamtd-link" data-lamtd-clear>' . esc_html__( 'Clear all', 'laminate-tour-dates' ) . '</button><button type="button" class="lamtd-btn" data-lamtd-close data-lamtd-showbtn>' . esc_html__( 'Show results', 'laminate-tour-dates' ) . '</button></div></div></div>';
		}
		return $html;
	}

	/**
	 * One list row.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function row( $s ) {
		$d    = LAMTD_Dates::block( LAMTD_Show::ts( $s['date'] ), self::last_day( $s ) );
		$attr = array(
			'id'      => (string) $s['id'],
			'tour'    => 'festival' === $s['type'] ? '__fest' : ( $s['tour'] ? $s['tour']['slug'] : '' ),
			'region'  => $s['region'],
			'country' => $s['country'],
			'month'   => substr( $s['date'], 0, 7 ),
			'status'  => $s['status'],
			'type'    => $s['type'],
			'size'    => $s['size'],
			'access'  => implode( ' ', $s['access'] ),
			'age'     => $s['age'] ? $s['age'] : 'all',
			'price'   => '' === (string) $s['price_from'] ? '' : (string) (float) $s['price_from'],
			'arrive'  => LAMTD_Notices::arrives( $s ),
		);
		/**
		 * Data attributes on a tour list row (add-ons can add their own).
		 *
		 * @param array $attr Attributes, without the data- prefix.
		 * @param array $s    Show.
		 */
		$attr = (array) apply_filters( 'lamtd_row_attr', $attr, $s );
		$data = '';
		foreach ( $attr as $k => $v ) {
			$data .= ' data-' . sanitize_key( $k ) . '="' . esc_attr( $v ) . '"';
		}
		$html  = '<li class="lamtd-row' . ( 'festival' === $s['type'] ? ' is-fest' : '' ) . ( $s['past'] ? ' is-past' : '' ) . ( 'cancelled' === $s['status'] ? ' is-cancelled' : '' ) . esc_attr( LAMTD_Notices::row_class( $s ) ) . esc_attr( LAMTD_Dates::row_class() ) . '"' . $data . '>';
		$html .= '<a class="' . esc_attr( $d[0] ) . '" href="' . esc_url( $s['url'] ) . '" aria-hidden="true" tabindex="-1">' . $d[1] . '</a>';
		// Its own line across the row, so on phones it has the full width above the pills.
		$html .= LAMTD_Notices::html( $s );
		// A word joiner after each hyphen keeps names such as "Coca-Cola" on one line.
		$name  = preg_replace( '/(?<=\S)-(?=\S)/u', "-\u{2060}", $s['title'] );
		$html .= '<div class="lamtd-main"><h3 class="lamtd-venue"><a href="' . esc_url( $s['url'] ) . '">' . esc_html( null === $name ? $s['title'] : $name ) . '</a>' . self::tag( $s ) . ( $s['secret'] ? '<span class="lamtd-tag lamtd-tag--secret">' . esc_html__( 'Secret show', 'laminate-tour-dates' ) . '</span>' : '' ) . LAMTD_Kses::clean( apply_filters( 'lamtd_row_tags', '', $s ) ) . '</h3>';
		/**
		 * Extra links at the end of a row's details line (used by add-ons). Return escaped HTML.
		 *
		 * @param string $html Extra HTML.
		 * @param array  $s    Show.
		 */
		// The price sits in its own span so phones can leave it to the show page.
		$price = ( 'festival' !== $s['type'] && $s['price'] ) ? '<span class="lamtd-meta__price"><span class="lamtd-meta__dot"> · </span>' . esc_html( $s['price'] ) . '</span>' : '';
		// On phones the word "Show" and the price drop away, so the line stays on one row.
		$where = trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' );
		$txt   = '' !== $where ? '<span class="lamtd-meta__where">' . esc_html( $where ) . '</span>' : '';
		$when  = '';
		if ( 'festival' !== $s['type'] && $s['time'] ) {
			$when = '<span class="lamtd-meta__time"><span class="lamtd-meta__lbl">' . esc_html__( 'Show', 'laminate-tour-dates' ) . ' </span>' . esc_html( wp_date( get_option( 'time_format' ), LAMTD_Show::ts( $s['date'], $s['time'] ) ) ) . '</span>';
		}
		$when .= $price;
		if ( '' !== $when ) {
			// In narrow lists the time (and price) take their own line, in the same place on every row.
			$txt .= ( '' !== $where ? '<span class="lamtd-meta__sep"> · </span>' : '' ) . '<span class="lamtd-meta__when">' . $when . '</span>';
		}
		$html .= '<p class="lamtd-meta"><span class="lamtd-meta__txt">' . $txt . '</span>' . LAMTD_Kses::clean( apply_filters( 'lamtd_row_meta', '', $s ) ) . '</p>';
		$html .= self::day_strip( $s );
		$html .= self::row_actions( $s );
		$html .= '</div>';
		if ( ! $s['past'] ) {
			$html .= '<div class="lamtd-acts">' . self::acts_badge( $s, 'row_notice', true ) . self::cta( $s ) . '</div>';
		} else {
			// Only promise a set list when there is one.
			$label = LAMTD_Notices::is_off( $s ) ? __( 'Details', 'laminate-tour-dates' ) : __( 'See the show', 'laminate-tour-dates' );
			$label = '' !== trim( (string) $s['setlist'] ) ? __( 'Set list', 'laminate-tour-dates' ) : $label;
			$html .= '<div class="lamtd-acts"><a class="lamtd-btn lamtd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html( $label ) . '</a></div>';
		}
		return $html . '</li>';
	}

	/**
	 * Passcode form for secret shows.
	 *
	 * @param int $hidden Number hidden.
	 * @return string
	 */
	public static function passcode_form( $hidden ) {
		/* translators: %d: number of secret shows */
		$title = sprintf( _n( '%d secret show is waiting', '%d secret shows are waiting', $hidden, 'laminate-tour-dates' ), $hidden );
		return '<form class="lamtd-code" data-lamtd-code><div><p class="lamtd-code__t">' . esc_html( $title ) . '</p><p class="lamtd-code__s">' . esc_html__( 'Got a fan passcode? Enter it to unlock them.', 'laminate-tour-dates' ) . '</p></div><label class="screen-reader-text" for="lamtd-code-in">' . esc_html__( 'Passcode', 'laminate-tour-dates' ) . '</label><input id="lamtd-code-in" class="lamtd-input" name="code" autocomplete="off" placeholder="' . esc_attr__( 'Passcode', 'laminate-tour-dates' ) . '" required><button class="lamtd-btn" type="submit">' . esc_html__( 'Unlock', 'laminate-tour-dates' ) . '</button><p class="lamtd-code__err" data-lamtd-err hidden role="alert"></p></form>';
	}

	/**
	 * On show pages, themes that print the post date show the show date instead of the publish date.
	 *
	 * @param string      $the_date Formatted date.
	 * @param string      $format   Format.
	 * @param int|WP_Post $post     Post.
	 * @return string
	 */
	public static function show_date( $the_date, $format, $post ) {
		$post = get_post( $post );
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type ) {
			return $the_date;
		}
		$date = get_post_meta( $post->ID, '_lamtd_date', true );
		return $date ? wp_date( $format ? $format : get_option( 'date_format' ), LAMTD_Show::ts( $date ) ) : $the_date;
	}

	/**
	 * Show page details, added above the post content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function single_content( $content ) {
		if ( ! is_singular( LAMTD_Post_Types::SHOW ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		self::enqueue();
		LAMTD_Customize::enqueue();
		$s = LAMTD_Show::get( get_the_ID() );
		if ( $s['secret'] && ! $s['past'] && ! LAMTD_Show::unlocked() ) {
			return '<div class="lamtd lamtd-single ' . esc_attr( LAMTD_Settings::style_classes() ) . '">' . self::passcode_form( 1 ) . '</div>';
		}
		return self::single( $s ) . $content;
	}

	/**
	 * The page that lists the dates: the one chosen in Settings, else the first page with the list on it.
	 *
	 * @return string URL or ''.
	 */
	public static function list_url() {
		$id = (int) LAMTD_Settings::value( 'list_page' );
		if ( ! $id ) {
			$id = (int) get_transient( 'lamtd_list_page' );
			if ( ! $id ) {
				global $wpdb;
				$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE '%[laminate_tour_dates%' OR post_content LIKE '%wp:laminate/tour-dates%' ) AND post_content NOT LIKE '%when=\"past\"%' AND post_content NOT LIKE '%\"when\":\"past\"%' ORDER BY menu_order, ID LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				set_transient( 'lamtd_list_page', $id ? $id : -1, DAY_IN_SECONDS );
			}
		}
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Breadcrumbs: Tour dates › tour or festival › this show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function crumbs( $s ) {
		if ( ! LAMTD_Elements::on( 'crumbs' ) ) {
			return '';
		}
		$url     = self::list_url();
		$items   = array();
		$items[] = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Tour dates', 'laminate-tour-dates' ) . '</a>' : '<span>' . esc_html__( 'Tour dates', 'laminate-tour-dates' ) . '</span>';
		if ( $s['past'] ) {
			$items[] = '<span>' . esc_html__( 'Past shows', 'laminate-tour-dates' ) . '</span>';
		} elseif ( ! empty( $s['tour']['name'] ) ) {
			$items[] = $url && ! empty( $s['tour']['slug'] ) ? '<a href="' . esc_url( add_query_arg( 'tour', $s['tour']['slug'], $url ) ) . '">' . esc_html( $s['tour']['name'] ) . '</a>' : '<span>' . esc_html( $s['tour']['name'] ) . '</span>';
		}
		$items[] = '<span aria-current="page">' . esc_html( $s['city'] ? $s['city'] : $s['title'] ) . '</span>';
		return '<nav class="lamtd-crumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'laminate-tour-dates' ) . '"><ol><li>' . implode( '</li><li>', $items ) . '</li></ol></nav>';
	}

	/**
	 * Photos from a past show: the band's own photos and, through the
	 * lamtd_gallery_items filter, photos from fans (Pro), in one gallery with a tag on each.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function gallery( $s ) {
		$items = array();
		foreach ( array_filter( array_map( 'absint', explode( ',', (string) $s['gallery'] ) ) ) as $id ) {
			$item = self::photo_item( $id, wp_get_attachment_caption( $id ), get_post_meta( $id, '_lamtd_ig', true ), 'band' );
			if ( $item ) {
				$items[] = $item;
			}
		}
		/**
		 * Filters the photos shown on a past show page. Each item has id, full, w, h,
		 * credit, ig (an Instagram handle) and tag (band or fan).
		 *
		 * @param array $items Photos.
		 * @param array $s     Show.
		 */
		$items = apply_filters( 'lamtd_gallery_items', $items, $s );
		if ( ! $items ) {
			return '';
		}
		$tags   = array_count_values( wp_list_pluck( $items, 'tag' ) );
		$labels = array(
			'band' => __( 'Band', 'laminate-tour-dates' ),
			'fan'  => __( 'Fan', 'laminate-tour-dates' ),
		);
		$look   = wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
		$sc     = 'showcase' === $look['gallery'];
		$limit  = in_array( $look['gallery'], array( 'slider', 'mosaic', 'showcase' ), true ) ? 0 : 10;
		$total  = count( $items );
		$out    = '';
		foreach ( array_values( $items ) as $n => $it ) {
			$ratio = $it['w'] && $it['h'] ? round( $it['w'] / $it['h'], 3 ) : 1.5;
			$ig    = $it['ig'] ? '@' . $it['ig'] : '';
			$cap   = trim( $it['credit'] . ( $ig ? ' · ' . $ig : '' ), ' ·' );
			$focus = self::photo_focus( $it['id'], $it['w'], $it['h'] );
			$cls   = trim( ( $limit && $n >= $limit ? 'is-more ' : '' ) . ( $ratio < 1.25 ? 'is-tall' : '' ) );
			$img   = $sc
				? wp_get_attachment_image(
					$it['id'],
					'large',
					false,
					array(
						'loading' => $n < 2 ? 'eager' : 'lazy',
						'sizes'   => '(max-width: 1200px) 100vw, 1200px',
					)
				)
				: wp_get_attachment_image( $it['id'], 0 === $n ? 'large' : 'medium_large', false, array( 'loading' => $n < 4 ? 'eager' : 'lazy' ) );
			$out  .= '<li' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . ' data-tag="' . esc_attr( $it['tag'] ) . '" style="' . esc_attr( '--r:' . $ratio . ';--fx:' . $focus['x'] . '%;--fy:' . $focus['y'] . '%' ) . '"' . ( $focus['set'] ? ' data-focus' : '' ) . '>';
			$out  .= '<a href="' . esc_url( $it['full'] ) . '" data-credit="' . esc_attr( $cap ) . '"' . ( $it['ig'] ? ' data-ig="' . esc_attr( $it['ig'] ) . '"' : '' ) . '>' . $img . '</a>';
			if ( count( $tags ) > 1 && isset( $labels[ $it['tag'] ] ) ) {
				$out .= '<span class="lamtd-ph-tag is-' . esc_attr( $it['tag'] ) . '">' . esc_html( $labels[ $it['tag'] ] ) . '</span>';
			}
			if ( $it['credit'] ) {
				$out .= '<span class="lamtd-credit">' . esc_html( $it['credit'] ) . '</span>';
			}
			if ( $ig ) {
				$out .= self::ig_pill( $it['ig'] );
			}
			$out .= '</li>';
		}
		$arrow = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		/* translators: %d: number of photos */
		$count = sprintf( _n( '%d photo', '%d photos', $total, 'laminate-tour-dates' ), $total );
		$title = trim( (string) LAMTD_Settings::value( 'photos_title' ) );
		$title = '' !== $title ? $title : ( $sc ? __( 'From the stage', 'laminate-tour-dates' ) : __( 'Photos', 'laminate-tour-dates' ) );
		$head  = '<div class="lamtd-gallery__head"><h2>' . esc_html( $title ) . '</h2><span class="lamtd-gallery__n">' . esc_html( $count ) . '</span>';
		$head .= '<span class="lamtd-gallery__nav"><button type="button" data-dir="-1" aria-label="' . esc_attr__( 'Previous photos', 'laminate-tour-dates' ) . '">' . $arrow . '</button><button type="button" data-dir="1" aria-label="' . esc_attr__( 'More photos', 'laminate-tour-dates' ) . '">' . $arrow . '</button></span></div>';
		if ( count( $tags ) > 1 ) {
			$head .= '<div class="lamtd-gallery__tabs" role="group" aria-label="' . esc_attr__( 'Show photos from', 'laminate-tour-dates' ) . '">';
			$head .= '<button type="button" data-tag="" aria-pressed="true">' . esc_html__( 'All', 'laminate-tour-dates' ) . ' <b>' . (int) $total . '</b></button>';
			foreach ( array(
				'band' => __( 'Band', 'laminate-tour-dates' ),
				'fan'  => __( 'Fans', 'laminate-tour-dates' ),
			) as $t => $label ) {
				if ( ! empty( $tags[ $t ] ) ) {
					$head .= '<button type="button" data-tag="' . esc_attr( $t ) . '" aria-pressed="false">' . esc_html( $label ) . ' <b>' . (int) $tags[ $t ] . '</b></button>';
				}
			}
			$head .= '</div>';
		}
		$more = '';
		if ( $limit && $total > $limit ) {
			/* translators: %d: number of photos */
			$more = '<button type="button" class="lamtd-btn lamtd-btn--line lamtd-gallery__all" data-lamtd-photos-all>' . esc_html( sprintf( __( 'Show all %d photos', 'laminate-tour-dates' ), $total ) ) . '</button>';
		}
		if ( $sc ) {
			$chev = '<svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			$pp   = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path class="lamtd-sc__ps" d="M5 3.5v9M11 3.5v9" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path class="lamtd-sc__pl" d="M5 3.2v9.6L13 8z" fill="currentColor"/></svg>';
			$st   = '<div class="lamtd-sc__stage" tabindex="0" role="group" aria-roledescription="' . esc_attr__( 'slideshow', 'laminate-tour-dates' ) . '" aria-label="' . esc_attr( $title ) . '">';
			$st  .= '<ul class="lamtd-photos" data-lamtd-photos>' . $out . '</ul>';
			$st  .= '<div class="lamtd-sc__bars" aria-hidden="true"></div>';
			$st  .= '<button type="button" class="lamtd-sc__arrow is-prev" data-sc="-1" aria-label="' . esc_attr__( 'Previous photo', 'laminate-tour-dates' ) . '">' . $chev . '</button>';
			$st  .= '<button type="button" class="lamtd-sc__arrow is-next" data-sc="1" aria-label="' . esc_attr__( 'Next photo', 'laminate-tour-dates' ) . '">' . $chev . '</button>';
			$st  .= '<div class="lamtd-sc__hud"><button type="button" class="lamtd-sc__pause" aria-label="' . esc_attr__( 'Pause the slideshow', 'laminate-tour-dates' ) . '">' . $pp . '</button>';
			$st  .= '<span class="lamtd-sc__count" aria-live="polite"><b>01</b><i>/</i><span>' . esc_html( str_pad( (string) $total, 2, '0', STR_PAD_LEFT ) ) . '</span></span></div>';
			$st  .= '</div><div class="lamtd-sc__strip" aria-hidden="true"></div>';
			return '<section class="lamtd-gallery lamtd-sc" data-lamtd-showcase data-auto="' . esc_attr( $look['sc_auto'] ) . '">' . $head . $st . '</section>';
		}
		return '<section class="lamtd-gallery">' . $head . '<ul class="lamtd-photos" data-lamtd-photos>' . $out . '</ul>' . $more . '</section>';
	}

	/**
	 * The set list of a past show, with song notes and the encore.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function setlist_html( $s ) {
		$sl = LAMTD_Show::setlist_items( $s['setlist'] );
		if ( ! $sl['main'] ) {
			return '';
		}
		$total = count( $sl['main'] ) + count( $sl['encore'] );
		$row   = static function ( $it, $n ) {
			return '<li><span class="lamtd-sl__n">' . esc_html( str_pad( (string) $n, 2, '0', STR_PAD_LEFT ) ) . '</span><span class="lamtd-sl__t">' . esc_html( $it['name'] ) . '</span>' . ( '' !== $it['note'] ? '<em class="lamtd-sl__note">' . esc_html( $it['note'] ) . '</em>' : '' ) . '</li>';
		};
		/* translators: %d: number of songs */
		$o  = '<section class="lamtd-setlist"><div class="lamtd-gallery__head"><h2>' . esc_html( LAMTD_Layout::name( 'setlist', __( 'Set list', 'laminate-tour-dates' ) ) ) . '</h2><span class="lamtd-gallery__n" data-lamtd-count>' . esc_html( sprintf( _n( '%d song', '%d songs', $total, 'laminate-tour-dates' ), $total ) ) . '</span></div>';
		$o .= '<ol class="lamtd-sl">';
		foreach ( $sl['main'] as $i => $it ) {
			$o .= $row( $it, $i + 1 );
		}
		$o .= '</ol>';
		if ( $sl['encore'] ) {
			$o .= '<div class="lamtd-sl__enc"><p class="lamtd-lbl">' . esc_html__( 'Encore', 'laminate-tour-dates' ) . '</p><ol class="lamtd-sl" start="' . ( count( $sl['main'] ) + 1 ) . '">';
			foreach ( $sl['encore'] as $i => $it ) {
				$o .= $row( $it, count( $sl['main'] ) + $i + 1 );
			}
			$o .= '</ol></div>';
		}
		return $o . '</section>';
	}

	/**
	 * The Instagram logo.
	 *
	 * @return string
	 */
	public static function ig_logo() {
		return '<svg class="lamtd-ig__logo" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><rect x="2.5" y="2.5" width="19" height="19" rx="5.5" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="12" cy="12" r="4.3" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="17.4" cy="6.6" r="1.4" fill="currentColor"/></svg>';
	}

	/**
	 * A photographer's Instagram handle as a tag with the Instagram logo.
	 *
	 * @param string $handle Handle without the @.
	 * @param string $extra  Extra class.
	 * @return string
	 */
	public static function ig_pill( $handle, $extra = '' ) {
		$handle = LAMTD_Admin::ig( $handle );
		if ( '' === $handle ) {
			return '';
		}
		/* translators: %s: Instagram handle */
		$label = sprintf( __( '@%s on Instagram', 'laminate-tour-dates' ), $handle );
		return '<a class="lamtd-ig lamtd-igpill' . ( $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="' . esc_url( 'https://www.instagram.com/' . $handle . '/' ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $label ) . '"><span class="lamtd-igpill__mark">' . self::ig_logo() . '</span><span class="lamtd-igpill__h">@' . esc_html( $handle ) . '</span></a>';
	}

	/**
	 * The point of a photo that stays in view when it is cropped, in % from the left and top.
	 * Artists set it on the show's edit screen. Without one, upright photos keep the area near
	 * the top, where faces usually are, and wide ones sit a little above the middle.
	 *
	 * @param int $id Attachment.
	 * @param int $w  Photo width.
	 * @param int $h  Photo height.
	 * @return array x, y and set (whether the artist chose it).
	 */
	public static function photo_focus( $id, $w = 0, $h = 0 ) {
		$own = LAMTD_Admin::focus( get_post_meta( $id, '_lamtd_focus', true ) );
		if ( '' !== $own ) {
			list( $x, $y ) = array_map( 'intval', explode( ',', $own ) );
			return array(
				'x'   => $x,
				'y'   => $y,
				'set' => true,
			);
		}
		return array(
			'x'   => 50,
			'y'   => $w && $h && $w / $h < 1.25 ? 18 : 35,
			'set' => false,
		);
	}

	/**
	 * One gallery photo.
	 *
	 * @param int    $id     Attachment.
	 * @param string $credit Credit line.
	 * @param string $ig     Instagram handle.
	 * @param string $tag    band or fan.
	 * @return array|null
	 */
	public static function photo_item( $id, $credit, $ig, $tag ) {
		$full = wp_get_attachment_image_url( $id, 'large' );
		if ( ! $full ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		return array(
			'id'     => (int) $id,
			'full'   => $full,
			'w'      => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'h'      => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'credit' => (string) $credit,
			'ig'     => LAMTD_Admin::ig( $ig ),
			'tag'    => $tag,
		);
	}

	/**
	 * Data for the share card drawn in the browser.
	 *
	 * @param array $s Show.
	 * @return array
	 */
	public static function card_data( $s ) {
		return apply_filters( 'lamtd_card_data', array_merge( self::card_base(), self::card_show( $s ) ), $s );
	}

	/**
	 * The photo for a share card: the show's featured image or the artist's
	 * default photo, as the settings say.
	 *
	 * @param int $id Show ID, or 0 for the default photo alone.
	 * @return string
	 */
	public static function card_photo( $id = 0 ) {
		$set  = LAMTD_Settings::get();
		$band = $set['card_photo'] ? (string) wp_get_attachment_image_url( $set['card_photo'], 'large' ) : '';
		$own  = $id ? (string) get_the_post_thumbnail_url( $id, 'large' ) : '';
		if ( $band && 'always' === $set['card_photo_use'] ) {
			return $band;
		}
		return $own ? $own : $band;
	}

	/**
	 * Shared parts of the share card.
	 *
	 * @return array
	 */
	public static function card_base() {
		$set = LAMTD_Settings::get();
		$pal = LAMTD_Settings::palette();
		return array(
			'artist'  => $set['artist'],
			'photo'   => self::card_photo(),
			'head'    => __( 'I\'m going', 'laminate-tour-dates' ),
			'site'    => wp_parse_url( home_url(), PHP_URL_HOST ),
			'bg'      => $pal['bg'],
			'surface' => $pal['surface'],
			'text'    => $pal['text'],
			'muted'   => $pal['muted'],
			'accent'  => $pal['accent'],
			'grad'    => array( $pal['grad1'], $pal['grad2'], $pal['grad3'], $pal['grad4'] ),
			'labels'  => array(
				'title'    => __( 'Your share card', 'laminate-tour-dates' ),
				'share'    => __( 'Share', 'laminate-tour-dates' ),
				'download' => __( 'Download', 'laminate-tour-dates' ),
				'copy'     => __( 'Copy link', 'laminate-tour-dates' ),
				'copied'   => __( 'Link copied', 'laminate-tour-dates' ),
				'close'    => __( 'Close', 'laminate-tour-dates' ),
				'note'     => __( 'Post it to your story, or send it to whoever you\'re going with.', 'laminate-tour-dates' ),
			),
		);
	}

	/**
	 * The parts of the share card that belong to one show.
	 *
	 * @param array $s Show.
	 * @return array
	 */
	public static function card_show( $s ) {
		$pal  = LAMTD_Settings::palette();
		$fest = 'festival' === $s['type'];
		$day  = $fest && $s['play_date'] ? $s['play_date'] : $s['date'];
		return array(
			'kicker' => $fest ? __( 'Festival', 'laminate-tour-dates' ) : ( $s['tour'] ? $s['tour']['name'] : '' ),
			'dot'    => $fest ? $pal['fest'] : ( $s['tour'] && $s['tour']['color'] ? $s['tour']['color'] : $pal['accent'] ),
			'venue'  => $s['title'],
			'place'  => trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ),
			'date'   => LAMTD_Dates::text( LAMTD_Show::ts( $day ), 'D j M Y' ),
			'photo'  => self::card_photo( $s['id'] ),
			'mark'   => (bool) LAMTD_Settings::value( 'share_mark' ),
			'file'   => sanitize_file_name( $s['title'] ) . '.png',
		);
	}

	/**
	 * The "I'm going" prompt shown above the list when the artist has not written their own.
	 *
	 * @return string
	 */
	public static function going_prompt_default() {
		return __( 'Going to one of these? Tap this dot on your date to say you\'re going, and let your friends know.', 'laminate-tour-dates' );
	}

	/**
	 * The small "I'm going" button on a list row.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function going_button( $s ) {
		$set = LAMTD_Settings::get();
		if ( ! $set['going'] || ! $set['going_list'] || $s['past'] || LAMTD_Notices::is_off( $s ) ) {
			return '';
		}
		$card = self::card_show( $s );
		return '<button type="button" class="lamtd-going" data-lamtd-going="' . (int) $s['id'] . '" data-title="' . esc_attr( $s['title'] ) . '" data-url="' . esc_url( $s['url'] ) . '" data-card="' . esc_attr( wp_json_encode( $card ) ) . '" aria-pressed="false"><span class="lamtd-going__ic" aria-hidden="true"></span><span data-lamtd-going-label>' . esc_html__( 'I\'m going', 'laminate-tour-dates' ) . '</span><b data-lamtd-going-n>' . esc_html( number_format_i18n( $s['going'] ) ) . '</b></button>';
	}

	/**
	 * I'm going plus a matching "Add to calendar" pill, for a list row. On phones the two
	 * stack in the row's top corner; on wider screens they sit side by side.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function row_actions( $s ) {
		$going = self::going_button( $s );
		if ( ! $going ) {
			return '';
		}
		$label = __( 'Add to calendar', 'laminate-tour-dates' );
		/* translators: %s: show title */
		$aria = sprintf( __( 'Add %s to your calendar', 'laminate-tour-dates' ), $s['title'] );
		$cal  = '<span class="lamtd-cal" data-lamtd-cal><button type="button" class="lamtd-cal__btn" aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr( $aria ) . '"><span class="lamtd-cal__ic" aria-hidden="true"><svg viewBox="0 0 12 12" width="12" height="12"><rect x="1.5" y="2.5" width="9" height="8" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M1.5 5.2h9M4 1.2v2.4M8 1.2v2.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span><span class="lamtd-cal__t">' . esc_html( $label ) . '</span></button>'
			. '<span class="lamtd-cal__menu" role="menu" hidden><b>' . esc_html( $label . ' · ' . $s['title'] ) . '</b><a role="menuitem" href="' . esc_url( LAMTD_Calendar::ics_url( $s['id'] ) ) . '">' . esc_html__( 'Apple / Outlook', 'laminate-tour-dates' ) . '</a><a role="menuitem" href="' . esc_url( LAMTD_Calendar::google_url( $s ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google Calendar', 'laminate-tour-dates' ) . '</a></span></span>';
		return '<span class="lamtd-gc">' . $going . $cal . '</span>';
	}

	/**
	 * Show page block.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function single( $s ) {
		$set  = LAMTD_Settings::get();
		$fest = 'festival' === $s['type'];
		$ts   = LAMTD_Show::ts( $s['date'] );
		$last = self::last_day( $s );
		$when = $last ? LAMTD_Dates::range( $ts, $last ) : LAMTD_Dates::text( $ts, 'l j F Y' );
		if ( $fest ) {
			$names = array();
			foreach ( $s['play_days'] as $pd ) {
				$names[] = LAMTD_Dates::text( LAMTD_Show::ts( $pd ), 'l j F' );
			}
			$last  = array_pop( $names );
			$times = $last ? sprintf(
				/* translators: 1: artist, 2: day or days */
				__( '%1$s play %2$s', 'laminate-tour-dates' ),
				$set['artist'],
				( $names ? implode( ', ', $names ) . __( ' & ', 'laminate-tour-dates' ) : '' ) . $last
			) : '';
			$times .= $s['stage'] ? ' · ' . $s['stage'] : '';
			$times .= ' · ' . ( $s['time'] ? wp_date( get_option( 'time_format' ), LAMTD_Show::ts( $s['play_date'] ? $s['play_date'] : $s['date'], $s['time'] ) ) : __( 'Set time TBA', 'laminate-tour-dates' ) );
		} else {
			$bits = array();
			if ( $s['doors'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Doors %s', 'laminate-tour-dates' ), wp_date( get_option( 'time_format' ), LAMTD_Show::ts( $s['date'], $s['doors'] ) ) );
			}
			if ( $s['time'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Show %s', 'laminate-tour-dates' ), wp_date( get_option( 'time_format' ), LAMTD_Show::ts( $s['date'], $s['time'] ) ) );
			}
			if ( $s['price'] ) {
				$bits[] = $s['price'];
			}
			$times = implode( ' · ', $bits );
		}

		ob_start();
		?>
		<div class="lamtd lamtd-single<?php echo $s['past'] ? ' lamtd-single--past' : ''; ?> <?php echo esc_attr( LAMTD_Settings::style_classes() ); ?>">
			<?php LAMTD_Kses::out( self::crumbs( $s ) ); ?>
			<?php LAMTD_Kses::out( LAMTD_Notices::html( $s, true ) ); ?>
			<p class="lamtd-kicker"><?php LAMTD_Kses::out( self::tag( $s ) ); ?><span><?php echo esc_html( $when ); ?></span></p>
			<p class="lamtd-place"><?php echo esc_html( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) ); ?></p>
			<?php
			if ( $times ) :
				?>
				<p class="lamtd-times"><?php echo esc_html( trim( $times, ' ·' ) ); ?></p><?php endif; ?>
			<?php LAMTD_Kses::out( self::day_strip( $s, 'lamtd-days--big' ) ); ?>

			<?php
			/**
			 * Sections at the top of a show page, under its heading (used by add-ons).
			 *
			 * @param string $html Extra HTML.
			 * @param array  $s    Show.
			 */
			LAMTD_Kses::out( apply_filters( 'lamtd_single_top', '', $s ) );
			?>
			<?php $parts = array(); ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php $acts = self::acts_badge( $s, 'show_notice' ) . self::cta( $s, true ); ?>
				<?php if ( $acts ) : ?>
					<div class="lamtd-acts lamtd-acts--big"><?php LAMTD_Kses::out( $acts ); ?></div>
				<?php endif; ?>
				<?php if ( $s['onsale'] && ! LAMTD_Notices::is_off( $s ) && ( 'soon' === $s['status'] || 'pre' === $s['status'] ) ) : ?>
					<?php $on = date_create_immutable( str_replace( 'T', ' ', $s['onsale'] ), wp_timezone() ); ?>
					<?php if ( $on && $on->getTimestamp() > time() ) : ?>
						<div class="lamtd-countdown" data-lamtd-countdown="<?php echo esc_attr( $on->getTimestamp() * 1000 ); ?>">
							<p class="lamtd-lbl"><?php esc_html_e( 'Tickets on sale in', 'laminate-tour-dates' ); ?></p>
							<p class="lamtd-cd" data-lamtd-cd><?php echo esc_html( LAMTD_Dates::text( $on->getTimestamp(), 'D j M' ) . ', ' . wp_date( get_option( 'time_format' ), $on->getTimestamp() ) ); ?></p>
						</div>
					<?php endif; ?>
				<?php endif; ?>
				<?php $parts['tickets'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<div class="lamtd-sbtns">
					<?php $off = LAMTD_Notices::is_off( $s ); ?>
					<?php if ( $set['going'] && ! $off ) : ?>
						<button type="button" class="lamtd-btn lamtd-btn--line" data-lamtd-going="<?php echo (int) $s['id']; ?>" data-title="<?php echo esc_attr( $s['title'] ); ?>" data-url="<?php echo esc_url( $s['url'] ); ?>" data-card="<?php echo esc_attr( wp_json_encode( self::card_data( $s ) ) ); ?>" aria-pressed="false"><span data-lamtd-going-label><?php esc_html_e( 'I\'m going', 'laminate-tour-dates' ); ?></span> <b data-lamtd-going-n><?php echo esc_html( number_format_i18n( $s['going'] ) ); ?></b></button>
					<?php endif; ?>
					<?php if ( ! $off ) : ?>
					<a class="lamtd-btn lamtd-btn--line lamtd-sb-ics" href="<?php echo esc_url( LAMTD_Calendar::ics_url( $s['id'] ) ); ?>"><?php esc_html_e( 'Add to calendar', 'laminate-tour-dates' ); ?></a>
					<a class="lamtd-btn lamtd-btn--line lamtd-sb-gcal" href="<?php echo esc_url( LAMTD_Calendar::google_url( $s ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Google Calendar', 'laminate-tour-dates' ); ?></a>
					<?php endif; ?>
					<button type="button" class="lamtd-btn lamtd-btn--line" data-lamtd-share data-title="<?php echo esc_attr( $s['title'] ); ?>" data-url="<?php echo esc_url( $s['url'] ); ?>" data-card="<?php echo esc_attr( wp_json_encode( self::card_data( $s ) ) ); ?>"><?php esc_html_e( 'Share card', 'laminate-tour-dates' ); ?></button>
				</div>
				<?php $parts['buttons'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php
				$acc = LAMTD_Show::access();
				if ( $s['access'] || ( $s['age'] && 'all' !== $s['age'] ) ) :
					?>
					<ul class="lamtd-facts">
						<?php foreach ( $s['access'] as $a ) : ?>
							<li><?php echo esc_html( $acc[ $a ] ); ?></li>
						<?php endforeach; ?>
						<?php if ( $s['age'] && 'all' !== $s['age'] ) : ?>
							<li><?php echo esc_html( LAMTD_Show::ages()[ $s['age'] ] ); ?></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<?php $parts['facts'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php $parts['running'] = LAMTD_Running::html( $s ); ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php LAMTD_Kses::out( self::setlist_html( $s ) ); ?>
				<?php $parts['setlist'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php if ( $s['playlist'] ) : ?>
					<p><a class="lamtd-btn lamtd-btn--line" href="<?php echo esc_url( $s['playlist'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( LAMTD_Layout::name( 'playlist', __( 'Play as playlist', 'laminate-tour-dates' ) ) ); ?></a></p>
				<?php endif; ?>
				<?php $parts['playlist'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php LAMTD_Kses::out( self::gallery( $s ) ); ?>
				<?php $parts['photos'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php
			/**
			 * Filters the sections of a show page before they are put in the artist's order
			 * (Look > Layout). Add a label for a new section with lamtd_section_list.
			 *
			 * @param array $parts id => HTML.
			 * @param array $s     Show.
			 */
			$parts = apply_filters( 'lamtd_single_sections', $parts, $s );
			foreach ( LAMTD_Settings::section_order( (bool) $s['past'] ) as $lamtd_part ) {
				if ( ! empty( $parts[ $lamtd_part ] ) ) {
					LAMTD_Kses::out( LAMTD_Layout::mark( $lamtd_part, $parts[ $lamtd_part ] ) );
				}
			}
			?>
			<?php
			/**
			 * Extra sections at the end of a show page (used by add-ons).
			 *
			 * @param string $html Extra HTML.
			 * @param array  $s    Show.
			 */
			LAMTD_Kses::out( apply_filters( 'lamtd_single_extra', '', $s ) );
			?>
			<?php if ( $set['badge'] ) : ?>
				<?php LAMTD_Kses::out( self::made_with() ); ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
