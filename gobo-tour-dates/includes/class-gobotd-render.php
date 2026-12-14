<?php
/**
 * Front-end output: the tour list, show pages and the shortcode.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the fan-facing parts.
 */
class GOBOTD_Render {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'gobo_tour_dates', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_content' ) );
		add_filter( 'get_the_date', array( __CLASS__, 'show_date' ), 10, 3 );
	}

	/**
	 * Register front-end assets (enqueued only where Gobo output appears).
	 */
	public static function register_assets() {
		wp_register_style( 'gobotd', GOBOTD_URL . 'assets/css/gobo.css', array(), GOBOTD_VERSION );
		wp_register_script( 'gobotd', GOBOTD_URL . 'assets/js/gobo.js', array(), GOBOTD_VERSION, true );
		wp_localize_script(
			'gobotd',
			'GOBOTD',
			array(
				'rest'  => esc_url_raw( rest_url( 'gobo/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'all'       => __( 'Everywhere', 'gobo-tour-dates' ),
					/* translators: %d: number of shows */
					'results'   => __( '%d shows', 'gobo-tour-dates' ),
					'result'    => __( '1 show', 'gobo-tour-dates' ),
					'none'      => __( 'No shows match these filters.', 'gobo-tour-dates' ),
					'wrongCode' => __( 'That code didn\'t work. Check it and try again.', 'gobo-tour-dates' ),
					'moreTours' => __( 'More tours', 'gobo-tour-dates' ),
					'onsale'    => __( 'On sale now', 'gobo-tour-dates' ),
					'going'     => __( 'You\'re going!', 'gobo-tour-dates' ),
					'goingNow'  => __( 'You\'re going! Share it so your friends can come too.', 'gobo-tour-dates' ),
					'shareCard' => __( 'Share', 'gobo-tour-dates' ),
					'notNow'    => __( 'Not now', 'gobo-tour-dates' ),
					'days'      => __( 'd', 'gobo-tour-dates' ),
					'hours'     => __( 'h', 'gobo-tour-dates' ),
					'mins'      => __( 'm', 'gobo-tour-dates' ),
					'secs'      => __( 's', 'gobo-tour-dates' ),
					'close'     => __( 'Close', 'gobo-tour-dates' ),
					'prev'      => __( 'Previous photo', 'gobo-tour-dates' ),
					'next'      => __( 'Next photo', 'gobo-tour-dates' ),
					'pause'     => __( 'Pause the slideshow', 'gobo-tour-dates' ),
					'play'      => __( 'Play the slideshow', 'gobo-tour-dates' ),
					/* translators: 1: photo number, 2: number of photos */
					'photoN'    => __( 'Photo %1$s of %2$s', 'gobo-tour-dates' ),
				),
			)
		);
	}

	/**
	 * Style the block previews inside the block editor (its iframe loads what is enqueued here),
	 * so a freshly added Gobo block already looks like the live site.
	 */
	public static function editor_assets() {
		if ( ! is_admin() ) {
			return;
		}
		if ( ! wp_style_is( 'gobotd', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'gobotd' );
		$css = GOBOTD_Settings::font_face_css() . '.gobotd{' . GOBOTD_Settings::css_vars() . '}' . GOBOTD_Elements::css()
			. '.gobotd .gobotd-rv{opacity:1;transform:none;filter:none}';
		wp_add_inline_style( 'gobotd', $css );
		GOBOTD_Fonts::enqueue();
	}

	/**
	 * Enqueue assets and print theme variables once.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( 'gobotd', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'gobotd' );
		wp_enqueue_script( 'gobotd' );
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$css  = GOBOTD_Settings::font_face_css() . '.gobotd{' . GOBOTD_Settings::css_vars() . '}' . GOBOTD_Elements::css();
		wp_add_inline_style( 'gobotd', $css );
		GOBOTD_Fonts::enqueue();
	}

	/**
	 * Shortcode: [gobo_tour_dates tour="" when="upcoming|past" limit="" filters="yes|no" chips="yes|no" style="saved style name"].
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
			'gobo_tour_dates'
		);
		$html = GOBOTD_Styles::wrap(
			$atts['style'],
			function () use ( $atts ) {
				return self::tour_list(
					array(
						'tour'    => sanitize_title( $atts['tour'] ),
						'when'    => in_array( $atts['when'], array( 'upcoming', 'past', 'all' ), true ) ? $atts['when'] : 'upcoming',
						'limit'   => absint( $atts['limit'] ),
						'filters' => 'no' !== $atts['filters'],
						'chips'   => 'no' !== $atts['chips'],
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
		return apply_filters( 'gobotd_tour_list_output', $html, $atts );
	}

	/**
	 * Badge markup for a show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function badge( $s ) {
		$labels = GOBOTD_Show::statuses();
		$st     = $s['status'];
		if ( 'near' === $st && $s['left'] ) {
			$left = (int) $s['left'];
			/* translators: %d: percent of tickets left */
			$text = sprintf( __( '%d%% left', 'gobo-tour-dates' ), $left );
			return '<span class="gobotd-badge gobotd-badge--near gobotd-fill" data-gobotd-fill="' . esc_attr( $left ) . '" style="--gobotd-fill:' . esc_attr( 100 - $left ) . '%"><span>' . esc_html( $text ) . '</span></span>';
		}
		$cls = 'gobotd-badge gobotd-badge--' . $st;
		if ( 'out' === $st && 'stamp' === GOBOTD_Settings::value( 'soldout' ) ) {
			$cls .= ' gobotd-stamp';
		}
		return '<span class="' . esc_attr( $cls ) . '"><span>' . esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : '' ) . '</span></span>';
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
		if ( 'cancelled' === $s['status'] ) {
			return '';
		}
		if ( 'out' === $s['status'] ) {
			if ( $fest && $s['ticket_url'] ) {
				return '<a class="gobotd-btn gobotd-btn--line" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener" data-gobotd-ticket="' . (int) $s['id'] . '">' . esc_html__( 'Resale', 'gobo-tour-dates' ) . '</a>';
			}
			return $big ? '' : '<a class="gobotd-btn gobotd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'gobo-tour-dates' ) . '</a>';
		}
		if ( 'soon' === $s['status'] || ! $s['ticket_url'] ) {
			return $big ? '' : '<a class="gobotd-btn gobotd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'gobo-tour-dates' ) . '</a>';
		}
		if ( $fest ) {
			$label = $big ? __( 'Get festival tickets', 'gobo-tour-dates' ) : __( 'Tickets', 'gobo-tour-dates' );
		} else {
			$label = $big ? __( 'Buy tickets', 'gobo-tour-dates' ) : __( 'Tickets', 'gobo-tour-dates' );
		}
		$multi = GOBOTD_Outlets::button( $s, $label );
		if ( null !== $multi ) {
			return $multi;
		}
		return '<a class="gobotd-btn" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener" data-gobotd-ticket="' . (int) $s['id'] . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Date block text.
	 *
	 * @param array $s Show.
	 * @return array mon, day, dow.
	 */
	private static function date_parts( $s ) {
		$ts = GOBOTD_Show::ts( $s['date'] );
		// Festivals show their whole run, with the last day under the first at the same size.
		if ( 'festival' === $s['type'] && $s['end_date'] && $s['end_date'] !== $s['date'] ) {
			$te = GOBOTD_Show::ts( $s['end_date'] );
			return array(
				'mon' => date_i18n( 'M', $ts ) . ( date_i18n( 'M', $te ) !== date_i18n( 'M', $ts ) ? '–' . date_i18n( 'M', $te ) : '' ),
				'day' => date_i18n( 'j', $ts ),
				'to'  => date_i18n( 'j', $te ),
				'dow' => date_i18n( 'D', $ts ) . '–' . date_i18n( 'D', $te ),
			);
		}
		return array(
			'mon' => date_i18n( 'M', $ts ),
			'day' => date_i18n( 'j', $ts ),
			'dow' => date_i18n( 'D', $ts ),
		);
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
				$parts[] = str_replace( ' ', "\u{00A0}", sprintf( __( 'Show %s', 'gobo-tour-dates' ), date_i18n( get_option( 'time_format' ), GOBOTD_Show::ts( $s['date'], $s['time'] ) ) ) );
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
		$ts = array_map( array( 'GOBOTD_Show', 'ts' ), $s['play_days'] );
		return '<span class="gobotd-days ' . esc_attr( $extra ) . '">' . self::play_chip( $ts ) . '</span>';
	}

	/**
	 * The "We play" chip. The artist can change the wording and put it before or after the date.
	 *
	 * @param int[] $days Timestamps of the days played, in order.
	 * @return string
	 */
	public static function play_chip( $days ) {
		$label = trim( (string) GOBOTD_Settings::value( 'play_label' ) );
		$label = '' === $label ? __( 'We play', 'gobo-tour-dates' ) : $label;
		$date  = '<span data-gobotd-playdate>' . self::days_text( $days ) . '</span>';
		$text  = '<i data-gobotd-playlabel>' . esc_html( $label ) . '</i>';
		$parts = 'before' === GOBOTD_Settings::value( 'play_pos' ) ? $text . ' ' . $date : $date . ' ' . $text;
		return '<span class="gobotd-day is-play">' . $parts . '</span>';
	}

	/**
	 * Days as "<b>Sat</b> 26 & <b>Sun</b> 27 Jun" (the month only where it changes).
	 *
	 * @param int[] $days Timestamps.
	 * @return string HTML.
	 */
	public static function days_text( $days ) {
		$days  = array_values( $days );
		$parts = array();
		foreach ( $days as $i => $t ) {
			$next    = isset( $days[ $i + 1 ] ) ? $days[ $i + 1 ] : null;
			$parts[] = '<b>' . esc_html( date_i18n( 'D', $t ) ) . '</b> ' . esc_html( date_i18n( 'j', $t ) ) . ( null === $next || date_i18n( 'M', $next ) !== date_i18n( 'M', $t ) ? ' ' . esc_html( date_i18n( 'M', $t ) ) : '' );
		}
		if ( count( $parts ) < 2 ) {
			return implode( '', $parts );
		}
		$last = array_pop( $parts );
		/* translators: joins the last two days, e.g. "Sat 26 & Sun 27 Jun" */
		return implode( ', ', $parts ) . esc_html__( ' & ', 'gobo-tour-dates' ) . $last;
	}

	/**
	 * Tour tag.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function tag( $s ) {
		if ( 'festival' === $s['type'] ) {
			return '<span class="gobotd-tag gobotd-tag--fest"><i style="background:var(--gobotd-fest)"></i>' . esc_html__( 'Festival', 'gobo-tour-dates' ) . '</span>';
		}
		if ( $s['tour'] ) {
			$c = $s['tour']['color'] ? $s['tour']['color'] : 'var(--gobotd-accent)';
			return '<span class="gobotd-tag"><i style="background:' . esc_attr( $c ) . '"></i>' . esc_html( $s['tour']['name'] ) . '</span>';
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
		$args  = wp_parse_args(
			$args,
			array(
				'tour'    => '',
				'when'    => 'upcoming',
				'limit'   => 0,
				'filters' => true,
				'chips'   => true,
			)
		);
		$shows = GOBOTD_Show::query( $args );
		$s     = GOBOTD_Settings::get();
		$past  = 'past' === $args['when'];

		ob_start();
		$going = $s['going'] && $s['going_list'] && ! $past;
		echo '<div class="gobotd gobotd-list ' . esc_attr( GOBOTD_Settings::style_classes() ) . '" data-gobotd-list' . ( $going ? ' data-gobotd-card-base="' . esc_attr( wp_json_encode( self::card_base() ) ) . '"' : '' ) . '>';

		if ( $args['chips'] && ! $args['tour'] && ! $past ) {
			echo self::chips( $shows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}
		if ( $args['filters'] && ! $past && count( $shows ) > 1 ) {
			echo self::filters( $shows, (array) $s['filters'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}

		if ( ! $shows ) {
			echo '<p class="gobotd-empty">' . esc_html( $past ? __( 'No past shows yet.', 'gobo-tour-dates' ) : __( 'No dates announced yet. Check back soon.', 'gobo-tour-dates' ) ) . '</p>';
		} else {
			if ( $going && $s['going_prompt'] ) {
				echo '<div class="gobotd-nudge" data-gobotd-nudge hidden><span class="gobotd-nudge__dot" aria-hidden="true"></span><p>' . esc_html( $s['going_text'] ? $s['going_text'] : self::going_prompt_default() ) . '</p><button type="button" class="gobotd-nudge__x" data-gobotd-nudge-x aria-label="' . esc_attr__( 'Dismiss', 'gobo-tour-dates' ) . '">×</button></div>';
			}
			echo '<ol class="gobotd-rows">';
			foreach ( $shows as $show ) {
				echo self::row( $show ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
			}
			echo '</ol>';
			echo '<p class="gobotd-empty" data-gobotd-none hidden>' . esc_html__( 'No shows match these filters.', 'gobo-tour-dates' ) . ' <button type="button" class="gobotd-link" data-gobotd-clear>' . esc_html__( 'Clear filters', 'gobo-tour-dates' ) . '</button></p>';
		}

		$hidden = $past ? 0 : GOBOTD_Show::hidden_count();
		if ( $hidden ) {
			echo self::passcode_form( $hidden ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}
		if ( $s['badge'] && ! has_action( 'gobotd_pro_loaded' ) ) {
			echo self::made_with();// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
		}
		echo GOBOTD_Schema::list_json( $shows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded.
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Gobo logomark SVG: a gobo disc throwing a pattern of light.
	 *
	 * @param int $size Pixel size.
	 * @return string
	 */
	public static function logomark( $size = 18 ) {
		$id = 'gobotd-g' . wp_rand( 100, 99999 );
		return '<svg aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient></defs><rect width="24" height="24" rx="7" fill="url(#' . $id . ')"/><circle cx="12" cy="12" r="8.5" fill="#0A1033"/><circle cx="12" cy="12" r="2.2" fill="#fff"/><circle cx="12.00" cy="7.00" r="1.5" fill="#fff"/><circle cx="16.33" cy="9.50" r="1.5" fill="#fff"/><circle cx="16.33" cy="14.50" r="1.5" fill="#fff"/><circle cx="12.00" cy="17.00" r="1.5" fill="#fff"/><circle cx="7.67" cy="14.50" r="1.5" fill="#fff"/><circle cx="7.67" cy="9.50" r="1.5" fill="#fff"/></svg>';
	}

	/**
	 * Opt-in "Made with Gobo" badge.
	 *
	 * @return string
	 */
	public static function made_with() {
		return '<p class="gobotd-made"><a href="' . esc_url( apply_filters( 'gobotd_home_url', 'https://wordpress.org/plugins/gobo-tour-dates/' ) ) . '" target="_blank" rel="noopener">' . self::logomark( 18 ) . '<span>' . esc_html__( 'Made with', 'gobo-tour-dates' ) . ' <b>Gobo</b></span></a></p>';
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
		if ( count( $tours ) + ( $fest ? 1 : 0 ) < 2 ) {
			return '';
		}
		$html  = '<div class="gobotd-chips" role="group" aria-label="' . esc_attr__( 'Tours', 'gobo-tour-dates' ) . '">';
		$html .= '<button type="button" class="gobotd-chip is-on" data-gobotd-chip="" aria-pressed="true">' . esc_html__( 'Everything', 'gobo-tour-dates' ) . ' <span>' . count( $shows ) . '</span></button>';
		foreach ( $tours as $slug => $t ) {
			$c     = $t['color'] ? $t['color'] : 'var(--gobotd-accent)';
			$html .= '<button type="button" class="gobotd-chip" data-gobotd-chip="' . esc_attr( $slug ) . '" aria-pressed="false"><i style="background:' . esc_attr( $c ) . '"></i>' . esc_html( $t['name'] ) . ' <span>' . (int) $t['n'] . '</span></button>';
		}
		if ( $fest ) {
			$html .= '<button type="button" class="gobotd-chip" data-gobotd-chip="__fest" aria-pressed="false"><i style="background:var(--gobotd-fest)"></i>' . esc_html__( 'Festivals', 'gobo-tour-dates' ) . ' <span>' . (int) $fest . '</span></button>';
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
		$regions  = GOBOTD_Show::regions();
		$statuses = GOBOTD_Show::statuses();
		$sizes    = GOBOTD_Show::sizes();
		$access   = GOBOTD_Show::access();
		$ages     = GOBOTD_Show::ages();
		$cur      = GOBOTD_Settings::value( 'currency' );
		$bands    = array( 30, 60, 100 );
		foreach ( $shows as $s ) {
			if ( $s['region'] ) {
				$add( 'region', $s['region'], $regions[ $s['region'] ] );
			}
			if ( $s['country'] ) {
				$add( 'country', $s['country'], $s['country'] );
			}
			$add( 'month', substr( $s['date'], 0, 7 ), date_i18n( 'F Y', GOBOTD_Show::ts( $s['date'] ) ) );
			$add( 'status', $s['status'], $statuses[ $s['status'] ] );
			$add( 'type', $s['type'], 'festival' === $s['type'] ? __( 'Festivals', 'gobo-tour-dates' ) : __( 'Headline shows', 'gobo-tour-dates' ) );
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
						$add( 'price', (string) $b, sprintf( __( 'Under %1$s%2$s', 'gobo-tour-dates' ), $cur, $b ) );
					}
				}
			}
		}

		$html = '<div class="gobotd-bar">';
		if ( in_array( 'location', $enabled, true ) && ( count( isset( $groups['region'] ) ? $groups['region'] : array() ) > 1 || count( isset( $groups['country'] ) ? $groups['country'] : array() ) > 1 ) ) {
			$html .= '<div class="gobotd-dd" data-gobotd-dd><button type="button" class="gobotd-ddbtn" aria-expanded="false" data-gobotd-ddbtn><span class="gobotd-ddlbl">' . esc_html__( 'Location', 'gobo-tour-dates' ) . ': </span><b data-gobotd-ddval>' . esc_html__( 'Everywhere', 'gobo-tour-dates' ) . '</b><span aria-hidden="true">▾</span></button><div class="gobotd-ddmenu" hidden data-gobotd-ddmenu>';
			$html .= '<button type="button" class="gobotd-opt is-on" data-gobotd-loc="">' . esc_html__( 'Everywhere', 'gobo-tour-dates' ) . ' <span>' . count( $shows ) . '</span></button>';
			if ( ! empty( $groups['region'] ) && count( $groups['region'] ) > 1 ) {
				$html .= '<p class="gobotd-ddhead">' . esc_html__( 'Regions', 'gobo-tour-dates' ) . '</p>';
				foreach ( $groups['region'] as $k => $o ) {
					$html .= '<button type="button" class="gobotd-opt" data-gobotd-loc="r:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			if ( ! empty( $groups['country'] ) && count( $groups['country'] ) > 1 ) {
				ksort( $groups['country'] );
				$html .= '<p class="gobotd-ddhead">' . esc_html__( 'Countries', 'gobo-tour-dates' ) . '</p>';
				foreach ( $groups['country'] as $k => $o ) {
					$html .= '<button type="button" class="gobotd-opt" data-gobotd-loc="c:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			$html .= '</div></div>';
		}

		$titles = array(
			'month'  => __( 'Month', 'gobo-tour-dates' ),
			'status' => __( 'Tickets', 'gobo-tour-dates' ),
			'type'   => __( 'Show type', 'gobo-tour-dates' ),
			'size'   => __( 'Venue size', 'gobo-tour-dates' ),
			'access' => __( 'Accessibility', 'gobo-tour-dates' ),
			'age'    => __( 'Age', 'gobo-tour-dates' ),
			'price'  => __( 'Price', 'gobo-tour-dates' ),
		);
		$panel  = '';
		foreach ( $titles as $g => $title ) {
			if ( ! in_array( $g, $enabled, true ) || empty( $groups[ $g ] ) || count( $groups[ $g ] ) < 2 ) {
				continue;
			}
			$panel .= '<fieldset class="gobotd-fx" data-gobotd-group="' . esc_attr( $g ) . '"><legend>' . esc_html( $title ) . '</legend>';
			foreach ( $groups[ $g ] as $val => $o ) {
				$panel .= '<label class="gobotd-fopt"><input type="checkbox" value="' . esc_attr( $val ) . '"> <span>' . esc_html( $o['label'] ) . '</span> <em>' . (int) $o['n'] . '</em></label>';
			}
			$panel .= '</fieldset>';
		}
		if ( $panel ) {
			$html .= '<button type="button" class="gobotd-ddbtn" data-gobotd-open aria-expanded="false"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg> ' . esc_html__( 'Filters', 'gobo-tour-dates' ) . ' <b data-gobotd-fxcount hidden></b></button>';
		}
		/**
		 * Extra buttons in the filter bar, from add-ons.
		 *
		 * @param string $extra HTML (escaped by the add-on).
		 * @param array  $shows Shows in the list.
		 */
		$html .= apply_filters( 'gobotd_filter_bar', '', $shows );
		$html .= '<span class="gobotd-count" data-gobotd-count aria-live="polite"></span>';
		$html .= '<button type="button" class="gobotd-link" data-gobotd-clear hidden>' . esc_html__( 'Clear all', 'gobo-tour-dates' ) . '</button>';
		$html .= '</div>';
		if ( $panel ) {
			$html .= '<div class="gobotd-drawer" hidden data-gobotd-drawer><div class="gobotd-drawer__scrim" data-gobotd-close></div><div class="gobotd-drawer__panel" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Filters', 'gobo-tour-dates' ) . '"><div class="gobotd-drawer__head"><h2>' . esc_html__( 'Filters', 'gobo-tour-dates' ) . '</h2><button type="button" class="gobotd-x" data-gobotd-close aria-label="' . esc_attr__( 'Close filters', 'gobo-tour-dates' ) . '">×</button></div>' . $panel . '<div class="gobotd-drawer__foot"><button type="button" class="gobotd-link" data-gobotd-clear>' . esc_html__( 'Clear all', 'gobo-tour-dates' ) . '</button><button type="button" class="gobotd-btn" data-gobotd-close data-gobotd-showbtn>' . esc_html__( 'Show results', 'gobo-tour-dates' ) . '</button></div></div></div>';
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
		$d    = self::date_parts( $s );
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
		);
		/**
		 * Data attributes on a tour list row (add-ons can add their own).
		 *
		 * @param array $attr Attributes, without the data- prefix.
		 * @param array $s    Show.
		 */
		$attr = (array) apply_filters( 'gobotd_row_attr', $attr, $s );
		$data = '';
		foreach ( $attr as $k => $v ) {
			$data .= ' data-' . $k . '="' . esc_attr( $v ) . '"';
		}
		$html  = '<li class="gobotd-row' . ( 'festival' === $s['type'] ? ' is-fest' : '' ) . ( $s['past'] ? ' is-past' : '' ) . ( 'cancelled' === $s['status'] ? ' is-cancelled' : '' ) . '"' . $data . '>';
		$html .= '<a class="gobotd-date" href="' . esc_url( $s['url'] ) . '" aria-hidden="true" tabindex="-1"><span class="gobotd-mon">' . esc_html( $d['mon'] ) . '</span><span class="gobotd-dnum">' . esc_html( $d['day'] ) . '</span>' . ( empty( $d['to'] ) ? '' : '<span class="gobotd-dnum gobotd-dnum--to"><i>–</i>' . esc_html( $d['to'] ) . '</span>' ) . '<span class="gobotd-dow">' . esc_html( $d['dow'] ) . '</span></a>';
		$html .= '<div class="gobotd-main"><h3 class="gobotd-venue"><a href="' . esc_url( $s['url'] ) . '">' . esc_html( $s['title'] ) . '</a>' . self::tag( $s ) . ( $s['secret'] ? '<span class="gobotd-tag gobotd-tag--secret">' . esc_html__( 'Secret show', 'gobo-tour-dates' ) . '</span>' : '' ) . apply_filters( 'gobotd_row_tags', '', $s ) . '</h3>';
		/**
		 * Extra links at the end of a row's details line (used by add-ons). Return escaped HTML.
		 *
		 * @param string $html Extra HTML.
		 * @param array  $s    Show.
		 */
		// The price sits in its own span so phones can leave it to the show page.
		$price = ( 'festival' !== $s['type'] && $s['price'] ) ? '<span class="gobotd-meta__price"><span class="gobotd-meta__dot"> · </span>' . esc_html( $s['price'] ) . '</span>' : '';
		// On phones the word "Show" and the price drop away, so the line stays on one row.
		$where = trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' );
		$txt   = '' !== $where ? '<span class="gobotd-meta__where">' . esc_html( $where ) . '</span>' : '';
		$when  = '';
		if ( 'festival' !== $s['type'] && $s['time'] ) {
			$when = '<span class="gobotd-meta__time"><span class="gobotd-meta__lbl">' . esc_html__( 'Show', 'gobo-tour-dates' ) . ' </span>' . esc_html( date_i18n( get_option( 'time_format' ), GOBOTD_Show::ts( $s['date'], $s['time'] ) ) ) . '</span>';
		}
		$when .= $price;
		if ( '' !== $when ) {
			// In narrow lists the time (and price) take their own line, in the same place on every row.
			$txt .= ( '' !== $where ? '<span class="gobotd-meta__sep"> · </span>' : '' ) . '<span class="gobotd-meta__when">' . $when . '</span>';
		}
		$html .= '<p class="gobotd-meta"><span class="gobotd-meta__txt">' . $txt . '</span>' . apply_filters( 'gobotd_row_meta', '', $s ) . '</p>';
		$html .= self::day_strip( $s );
		$html .= self::row_actions( $s );
		$html .= '</div>';
		if ( ! $s['past'] ) {
			$html .= '<div class="gobotd-acts">' . self::badge( $s ) . self::cta( $s ) . '</div>';
		} else {
			$html .= '<div class="gobotd-acts"><a class="gobotd-btn gobotd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Set list', 'gobo-tour-dates' ) . '</a></div>';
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
		$title = sprintf( _n( '%d secret show is waiting', '%d secret shows are waiting', $hidden, 'gobo-tour-dates' ), $hidden );
		return '<form class="gobotd-code" data-gobotd-code><div><p class="gobotd-code__t">' . esc_html( $title ) . '</p><p class="gobotd-code__s">' . esc_html__( 'Got a fan passcode? Enter it to unlock them.', 'gobo-tour-dates' ) . '</p></div><label class="screen-reader-text" for="gobotd-code-in">' . esc_html__( 'Passcode', 'gobo-tour-dates' ) . '</label><input id="gobotd-code-in" class="gobotd-input" name="code" autocomplete="off" placeholder="' . esc_attr__( 'Passcode', 'gobo-tour-dates' ) . '" required><button class="gobotd-btn" type="submit">' . esc_html__( 'Unlock', 'gobo-tour-dates' ) . '</button><p class="gobotd-code__err" data-gobotd-err hidden role="alert"></p></form>';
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
		if ( ! $post || GOBOTD_Post_Types::SHOW !== $post->post_type ) {
			return $the_date;
		}
		$date = get_post_meta( $post->ID, '_gobotd_date', true );
		return $date ? date_i18n( $format ? $format : get_option( 'date_format' ), GOBOTD_Show::ts( $date ) ) : $the_date;
	}

	/**
	 * Show page details, added above the post content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function single_content( $content ) {
		if ( ! is_singular( GOBOTD_Post_Types::SHOW ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		self::enqueue();
		$s = GOBOTD_Show::get( get_the_ID() );
		if ( $s['secret'] && ! $s['past'] && ! GOBOTD_Show::unlocked() ) {
			return '<div class="gobotd gobotd-single ' . esc_attr( GOBOTD_Settings::style_classes() ) . '">' . self::passcode_form( 1 ) . '</div>';
		}
		return self::single( $s ) . $content;
	}

	/**
	 * The page that lists the dates: the one chosen in Settings, else the first page with the list on it.
	 *
	 * @return string URL or ''.
	 */
	public static function list_url() {
		$id = (int) GOBOTD_Settings::value( 'list_page' );
		if ( ! $id ) {
			$id = (int) get_transient( 'gobotd_list_page' );
			if ( ! $id ) {
				global $wpdb;
				$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE '%[gobo_tour_dates%' OR post_content LIKE '%wp:gobo/tour-dates%' ) AND post_content NOT LIKE '%when=\"past\"%' AND post_content NOT LIKE '%\"when\":\"past\"%' ORDER BY menu_order, ID LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				set_transient( 'gobotd_list_page', $id ? $id : -1, DAY_IN_SECONDS );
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
		if ( ! GOBOTD_Elements::on( 'crumbs' ) ) {
			return '';
		}
		$url   = self::list_url();
		$items = array();
		$items[] = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Tour dates', 'gobo-tour-dates' ) . '</a>' : '<span>' . esc_html__( 'Tour dates', 'gobo-tour-dates' ) . '</span>';
		if ( $s['past'] ) {
			$items[] = '<span>' . esc_html__( 'Past shows', 'gobo-tour-dates' ) . '</span>';
		} elseif ( ! empty( $s['tour']['name'] ) ) {
			$items[] = $url && ! empty( $s['tour']['slug'] ) ? '<a href="' . esc_url( add_query_arg( 'tour', $s['tour']['slug'], $url ) ) . '">' . esc_html( $s['tour']['name'] ) . '</a>' : '<span>' . esc_html( $s['tour']['name'] ) . '</span>';
		}
		$items[] = '<span aria-current="page">' . esc_html( $s['city'] ? $s['city'] : $s['title'] ) . '</span>';
		return '<nav class="gobotd-crumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'gobo-tour-dates' ) . '"><ol><li>' . implode( '</li><li>', $items ) . '</li></ol></nav>';
	}

	/**
	 * Photos from a past show: the band's own photos and, through the
	 * gobotd_gallery_items filter, photos from fans (Pro), in one gallery with a tag on each.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function gallery( $s ) {
		$items = array();
		foreach ( array_filter( array_map( 'absint', explode( ',', (string) $s['gallery'] ) ) ) as $id ) {
			$item = self::photo_item( $id, wp_get_attachment_caption( $id ), get_post_meta( $id, '_gobotd_ig', true ), 'band' );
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
		$items = apply_filters( 'gobotd_gallery_items', $items, $s );
		if ( ! $items ) {
			return '';
		}
		$tags   = array_count_values( wp_list_pluck( $items, 'tag' ) );
		$labels = array(
			'band' => __( 'Band', 'gobo-tour-dates' ),
			'fan'  => __( 'Fan', 'gobo-tour-dates' ),
		);
		$look   = wp_parse_args( (array) GOBOTD_Settings::value( 'style' ), GOBOTD_Settings::style_defaults() );
		$sc     = 'showcase' === $look['gallery'];
		$limit  = in_array( $look['gallery'], array( 'slider', 'mosaic', 'showcase' ), true ) ? 0 : 10;
		$total  = count( $items );
		$out    = '';
		foreach ( array_values( $items ) as $n => $it ) {
			$ratio = $it['w'] && $it['h'] ? round( $it['w'] / $it['h'], 3 ) : 1.5;
			$ig    = $it['ig'] ? '@' . $it['ig'] : '';
			$cap   = trim( $it['credit'] . ( $ig ? ' · ' . $ig : '' ), ' ·' );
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
			$out  .= '<li' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . ' data-tag="' . esc_attr( $it['tag'] ) . '" style="--r:' . esc_attr( $ratio ) . '">';
			$out  .= '<a href="' . esc_url( $it['full'] ) . '" data-credit="' . esc_attr( $cap ) . '"' . ( $it['ig'] ? ' data-ig="' . esc_attr( $it['ig'] ) . '"' : '' ) . '>' . $img . '</a>';
			if ( count( $tags ) > 1 && isset( $labels[ $it['tag'] ] ) ) {
				$out .= '<span class="gobotd-ph-tag is-' . esc_attr( $it['tag'] ) . '">' . esc_html( $labels[ $it['tag'] ] ) . '</span>';
			}
			if ( $it['credit'] ) {
				$out .= '<span class="gobotd-credit">' . esc_html( $it['credit'] ) . '</span>';
			}
			if ( $ig ) {
				$out .= self::ig_pill( $it['ig'] );
			}
			$out .= '</li>';
		}
		$arrow = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		/* translators: %d: number of photos */
		$count = sprintf( _n( '%d photo', '%d photos', $total, 'gobo-tour-dates' ), $total );
		$title = trim( (string) GOBOTD_Settings::value( 'photos_title' ) );
		$title = '' !== $title ? $title : ( $sc ? __( 'From the stage', 'gobo-tour-dates' ) : __( 'Photos', 'gobo-tour-dates' ) );
		$head  = '<div class="gobotd-gallery__head"><h2>' . esc_html( $title ) . '</h2><span class="gobotd-gallery__n">' . esc_html( $count ) . '</span>';
		$head .= '<span class="gobotd-gallery__nav"><button type="button" data-dir="-1" aria-label="' . esc_attr__( 'Previous photos', 'gobo-tour-dates' ) . '">' . $arrow . '</button><button type="button" data-dir="1" aria-label="' . esc_attr__( 'More photos', 'gobo-tour-dates' ) . '">' . $arrow . '</button></span></div>';
		if ( count( $tags ) > 1 ) {
			$head .= '<div class="gobotd-gallery__tabs" role="group" aria-label="' . esc_attr__( 'Show photos from', 'gobo-tour-dates' ) . '">';
			$head .= '<button type="button" data-tag="" aria-pressed="true">' . esc_html__( 'All', 'gobo-tour-dates' ) . ' <b>' . (int) $total . '</b></button>';
			foreach ( array(
				'band' => __( 'Band', 'gobo-tour-dates' ),
				'fan'  => __( 'Fans', 'gobo-tour-dates' ),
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
			$more = '<button type="button" class="gobotd-btn gobotd-btn--line gobotd-gallery__all" data-gobotd-photos-all>' . esc_html( sprintf( __( 'Show all %d photos', 'gobo-tour-dates' ), $total ) ) . '</button>';
		}
		if ( $sc ) {
			$chev = '<svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			$pp   = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path class="gobotd-sc__ps" d="M5 3.5v9M11 3.5v9" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path class="gobotd-sc__pl" d="M5 3.2v9.6L13 8z" fill="currentColor"/></svg>';
			$st   = '<div class="gobotd-sc__stage" tabindex="0" role="group" aria-roledescription="' . esc_attr__( 'slideshow', 'gobo-tour-dates' ) . '" aria-label="' . esc_attr( $title ) . '">';
			$st  .= '<ul class="gobotd-photos" data-gobotd-photos>' . $out . '</ul>';
			$st  .= '<div class="gobotd-sc__bars" aria-hidden="true"></div>';
			$st  .= '<button type="button" class="gobotd-sc__arrow is-prev" data-sc="-1" aria-label="' . esc_attr__( 'Previous photo', 'gobo-tour-dates' ) . '">' . $chev . '</button>';
			$st  .= '<button type="button" class="gobotd-sc__arrow is-next" data-sc="1" aria-label="' . esc_attr__( 'Next photo', 'gobo-tour-dates' ) . '">' . $chev . '</button>';
			$st  .= '<div class="gobotd-sc__hud"><button type="button" class="gobotd-sc__pause" aria-label="' . esc_attr__( 'Pause the slideshow', 'gobo-tour-dates' ) . '">' . $pp . '</button>';
			$st  .= '<span class="gobotd-sc__count" aria-live="polite"><b>01</b><i>/</i><span>' . esc_html( str_pad( (string) $total, 2, '0', STR_PAD_LEFT ) ) . '</span></span></div>';
			$st  .= '</div><div class="gobotd-sc__strip" aria-hidden="true"></div>';
			return '<section class="gobotd-gallery gobotd-sc" data-gobotd-showcase data-auto="' . esc_attr( $look['sc_auto'] ) . '">' . $head . $st . '</section>';
		}
		return '<section class="gobotd-gallery">' . $head . '<ul class="gobotd-photos" data-gobotd-photos>' . $out . '</ul>' . $more . '</section>';
	}

	/**
	 * The set list of a past show, with song notes and the encore.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function setlist_html( $s ) {
		$sl = GOBOTD_Show::setlist_items( $s['setlist'] );
		if ( ! $sl['main'] ) {
			return '';
		}
		$total = count( $sl['main'] ) + count( $sl['encore'] );
		$row   = static function ( $it, $n ) {
			return '<li><span class="gobotd-sl__n">' . esc_html( str_pad( (string) $n, 2, '0', STR_PAD_LEFT ) ) . '</span><span class="gobotd-sl__t">' . esc_html( $it['name'] ) . '</span>' . ( '' !== $it['note'] ? '<em class="gobotd-sl__note">' . esc_html( $it['note'] ) . '</em>' : '' ) . '</li>';
		};
		/* translators: %d: number of songs */
		$o  = '<section class="gobotd-setlist"><div class="gobotd-gallery__head"><h2>' . esc_html__( 'Set list', 'gobo-tour-dates' ) . '</h2><span class="gobotd-gallery__n" data-gobotd-count>' . esc_html( sprintf( _n( '%d song', '%d songs', $total, 'gobo-tour-dates' ), $total ) ) . '</span></div>';
		$o .= '<ol class="gobotd-sl">';
		foreach ( $sl['main'] as $i => $it ) {
			$o .= $row( $it, $i + 1 );
		}
		$o .= '</ol>';
		if ( $sl['encore'] ) {
			$o .= '<div class="gobotd-sl__enc"><p class="gobotd-lbl">' . esc_html__( 'Encore', 'gobo-tour-dates' ) . '</p><ol class="gobotd-sl" start="' . ( count( $sl['main'] ) + 1 ) . '">';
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
		return '<svg class="gobotd-ig__logo" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><rect x="2.5" y="2.5" width="19" height="19" rx="5.5" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="12" cy="12" r="4.3" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="17.4" cy="6.6" r="1.4" fill="currentColor"/></svg>';
	}

	/**
	 * A photographer's Instagram handle as a tag with the Instagram logo.
	 *
	 * @param string $handle Handle without the @.
	 * @param string $extra  Extra class.
	 * @return string
	 */
	public static function ig_pill( $handle, $extra = '' ) {
		$handle = GOBOTD_Admin::ig( $handle );
		if ( '' === $handle ) {
			return '';
		}
		/* translators: %s: Instagram handle */
		$label = sprintf( __( '@%s on Instagram', 'gobo-tour-dates' ), $handle );
		return '<a class="gobotd-ig gobotd-igpill' . ( $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="' . esc_url( 'https://www.instagram.com/' . $handle . '/' ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $label ) . '"><span class="gobotd-igpill__mark">' . self::ig_logo() . '</span><span class="gobotd-igpill__h">@' . esc_html( $handle ) . '</span></a>';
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
			'ig'     => GOBOTD_Admin::ig( $ig ),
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
		return apply_filters( 'gobotd_card_data', array_merge( self::card_base(), self::card_show( $s ) ), $s );
	}

	/**
	 * The photo for a share card: the show's featured image or the artist's
	 * default photo, as the settings say.
	 *
	 * @param int $id Show ID, or 0 for the default photo alone.
	 * @return string
	 */
	public static function card_photo( $id = 0 ) {
		$set  = GOBOTD_Settings::get();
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
		$set = GOBOTD_Settings::get();
		$pal = GOBOTD_Settings::palette();
		return array(
			'artist'  => $set['artist'],
			'photo'   => self::card_photo(),
			'head'    => __( 'I\'m going', 'gobo-tour-dates' ),
			'site'    => wp_parse_url( home_url(), PHP_URL_HOST ),
			'bg'      => $pal['bg'],
			'surface' => $pal['surface'],
			'text'    => $pal['text'],
			'muted'   => $pal['muted'],
			'accent'  => $pal['accent'],
			'grad'    => array( $pal['grad1'], $pal['grad2'], $pal['grad3'], $pal['grad4'] ),
			'labels'  => array(
				'title'    => __( 'Your share card', 'gobo-tour-dates' ),
				'share'    => __( 'Share', 'gobo-tour-dates' ),
				'download' => __( 'Download', 'gobo-tour-dates' ),
				'copy'     => __( 'Copy link', 'gobo-tour-dates' ),
				'copied'   => __( 'Link copied', 'gobo-tour-dates' ),
				'close'    => __( 'Close', 'gobo-tour-dates' ),
				'note'     => __( 'Post it to your story, or send it to whoever you\'re going with.', 'gobo-tour-dates' ),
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
		$pal  = GOBOTD_Settings::palette();
		$fest = 'festival' === $s['type'];
		$day  = $fest && $s['play_date'] ? $s['play_date'] : $s['date'];
		return array(
			'kicker' => $fest ? __( 'Festival', 'gobo-tour-dates' ) : ( $s['tour'] ? $s['tour']['name'] : '' ),
			'dot'    => $fest ? $pal['fest'] : ( $s['tour'] && $s['tour']['color'] ? $s['tour']['color'] : $pal['accent'] ),
			'venue'  => $s['title'],
			'place'  => trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ),
			'date'   => date_i18n( 'D j M Y', GOBOTD_Show::ts( $day ) ),
			'photo'  => self::card_photo( $s['id'] ),
			'mark'   => (bool) apply_filters( 'gobotd_share_mark', true, $s ),
			'file'   => sanitize_file_name( $s['title'] ) . '.png',
		);
	}

	/**
	 * The "I'm going" prompt shown above the list when the artist has not written their own.
	 *
	 * @return string
	 */
	public static function going_prompt_default() {
		return __( 'Going to one of these? Tap this dot on your date to say you\'re going, and let your friends know.', 'gobo-tour-dates' );
	}

	/**
	 * The small "I'm going" button on a list row.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function going_button( $s ) {
		$set = GOBOTD_Settings::get();
		if ( ! $set['going'] || ! $set['going_list'] || $s['past'] || 'cancelled' === $s['status'] ) {
			return '';
		}
		$card = self::card_show( $s );
		return '<button type="button" class="gobotd-going" data-gobotd-going="' . (int) $s['id'] . '" data-title="' . esc_attr( $s['title'] ) . '" data-url="' . esc_url( $s['url'] ) . '" data-card="' . esc_attr( wp_json_encode( $card ) ) . '" aria-pressed="false"><span class="gobotd-going__ic" aria-hidden="true"></span><span data-gobotd-going-label>' . esc_html__( 'I\'m going', 'gobo-tour-dates' ) . '</span><b data-gobotd-going-n>' . esc_html( number_format_i18n( $s['going'] ) ) . '</b></button>';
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
		$label = __( 'Add to calendar', 'gobo-tour-dates' );
		/* translators: %s: show title */
		$aria = sprintf( __( 'Add %s to your calendar', 'gobo-tour-dates' ), $s['title'] );
		$cal  = '<span class="gobotd-cal" data-gobotd-cal><button type="button" class="gobotd-cal__btn" aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr( $aria ) . '"><span class="gobotd-cal__ic" aria-hidden="true"><svg viewBox="0 0 12 12" width="12" height="12"><rect x="1.5" y="2.5" width="9" height="8" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M1.5 5.2h9M4 1.2v2.4M8 1.2v2.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></span><span class="gobotd-cal__t">' . esc_html( $label ) . '</span></button>'
			. '<span class="gobotd-cal__menu" role="menu" hidden><b>' . esc_html( $label . ' · ' . $s['title'] ) . '</b><a role="menuitem" href="' . esc_url( GOBOTD_Calendar::ics_url( $s['id'] ) ) . '">' . esc_html__( 'Apple / Outlook', 'gobo-tour-dates' ) . '</a><a role="menuitem" href="' . esc_url( GOBOTD_Calendar::google_url( $s ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google Calendar', 'gobo-tour-dates' ) . '</a></span></span>';
		return '<span class="gobotd-gc">' . $going . $cal . '</span>';
	}

	/**
	 * Show page block.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function single( $s ) {
		$set  = GOBOTD_Settings::get();
		$fest = 'festival' === $s['type'];
		$ts   = GOBOTD_Show::ts( $s['date'] );
		if ( $fest && $s['end_date'] ) {
			$when = date_i18n( 'D j M', $ts ) . ' – ' . date_i18n( 'D j M Y', GOBOTD_Show::ts( $s['end_date'] ) );
		} else {
			$when = date_i18n( 'l j F Y', $ts );
		}
		if ( $fest ) {
			$names = array();
			foreach ( $s['play_days'] as $pd ) {
				$names[] = date_i18n( 'l j F', GOBOTD_Show::ts( $pd ) );
			}
			$last  = array_pop( $names );
			$times = $last ? sprintf(
				/* translators: 1: artist, 2: day or days */
				__( '%1$s play %2$s', 'gobo-tour-dates' ),
				$set['artist'],
				( $names ? implode( ', ', $names ) . __( ' & ', 'gobo-tour-dates' ) : '' ) . $last
			) : '';
			$times .= $s['stage'] ? ' · ' . $s['stage'] : '';
			$times .= ' · ' . ( $s['time'] ? date_i18n( get_option( 'time_format' ), GOBOTD_Show::ts( $s['play_date'] ? $s['play_date'] : $s['date'], $s['time'] ) ) : __( 'Set time TBA', 'gobo-tour-dates' ) );
		} else {
			$bits = array();
			if ( $s['doors'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Doors %s', 'gobo-tour-dates' ), date_i18n( get_option( 'time_format' ), GOBOTD_Show::ts( $s['date'], $s['doors'] ) ) );
			}
			if ( $s['time'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Show %s', 'gobo-tour-dates' ), date_i18n( get_option( 'time_format' ), GOBOTD_Show::ts( $s['date'], $s['time'] ) ) );
			}
			if ( $s['price'] ) {
				$bits[] = $s['price'];
			}
			$times = implode( ' · ', $bits );
		}

		ob_start();
		?>
		<div class="gobotd gobotd-single<?php echo $s['past'] ? ' gobotd-single--past' : ''; ?> <?php echo esc_attr( GOBOTD_Settings::style_classes() ); ?>">
			<?php echo self::crumbs( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in crumbs(). ?>
			<p class="gobotd-kicker"><?php echo self::tag( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $when ); ?></span></p>
			<p class="gobotd-place"><?php echo esc_html( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) ); ?></p>
			<?php
			if ( $times ) :
				?>
				<p class="gobotd-times"><?php echo esc_html( trim( $times, ' ·' ) ); ?></p><?php endif; ?>
			<?php echo self::day_strip( $s, 'gobotd-days--big' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php
			/**
			 * Sections at the top of a show page, under its heading (used by add-ons).
			 *
			 * @param string $html Extra HTML.
			 * @param array  $s    Show.
			 */
			echo apply_filters( 'gobotd_single_top', '', $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- add-ons escape their own output.
			?>
			<?php $parts = array(); ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<div class="gobotd-acts gobotd-acts--big"><?php echo self::badge( $s ) . self::cta( $s, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<?php if ( $s['onsale'] && ( 'soon' === $s['status'] || 'pre' === $s['status'] ) ) : ?>
					<?php $on = date_create_immutable( str_replace( 'T', ' ', $s['onsale'] ), wp_timezone() ); ?>
					<?php if ( $on && $on->getTimestamp() > time() ) : ?>
						<div class="gobotd-countdown" data-gobotd-countdown="<?php echo esc_attr( $on->getTimestamp() * 1000 ); ?>">
							<p class="gobotd-lbl"><?php esc_html_e( 'Tickets on sale in', 'gobo-tour-dates' ); ?></p>
							<p class="gobotd-cd" data-gobotd-cd><?php echo esc_html( date_i18n( 'D j M, ' . get_option( 'time_format' ), $on->getTimestamp() ) ); ?></p>
						</div>
					<?php endif; ?>
				<?php endif; ?>
				<?php $parts['tickets'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<div class="gobotd-sbtns">
					<?php if ( $set['going'] ) : ?>
						<button type="button" class="gobotd-btn gobotd-btn--line" data-gobotd-going="<?php echo (int) $s['id']; ?>" data-title="<?php echo esc_attr( $s['title'] ); ?>" data-url="<?php echo esc_url( $s['url'] ); ?>" data-card="<?php echo esc_attr( wp_json_encode( self::card_data( $s ) ) ); ?>" aria-pressed="false"><span data-gobotd-going-label><?php esc_html_e( 'I\'m going', 'gobo-tour-dates' ); ?></span> <b data-gobotd-going-n><?php echo esc_html( number_format_i18n( $s['going'] ) ); ?></b></button>
					<?php endif; ?>
					<a class="gobotd-btn gobotd-btn--line gobotd-sb-ics" href="<?php echo esc_url( GOBOTD_Calendar::ics_url( $s['id'] ) ); ?>"><?php esc_html_e( 'Add to calendar', 'gobo-tour-dates' ); ?></a>
					<a class="gobotd-btn gobotd-btn--line gobotd-sb-gcal" href="<?php echo esc_url( GOBOTD_Calendar::google_url( $s ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Google Calendar', 'gobo-tour-dates' ); ?></a>
					<button type="button" class="gobotd-btn gobotd-btn--line" data-gobotd-share data-title="<?php echo esc_attr( $s['title'] ); ?>" data-url="<?php echo esc_url( $s['url'] ); ?>" data-card="<?php echo esc_attr( wp_json_encode( self::card_data( $s ) ) ); ?>"><?php esc_html_e( 'Share card', 'gobo-tour-dates' ); ?></button>
				</div>
				<?php $parts['buttons'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( ! $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php
				$acc = GOBOTD_Show::access();
				if ( $s['access'] || ( $s['age'] && 'all' !== $s['age'] ) ) :
					?>
					<ul class="gobotd-facts">
						<?php foreach ( $s['access'] as $a ) : ?>
							<li><?php echo esc_html( $acc[ $a ] ); ?></li>
						<?php endforeach; ?>
						<?php if ( $s['age'] && 'all' !== $s['age'] ) : ?>
							<li><?php echo esc_html( GOBOTD_Show::ages()[ $s['age'] ] ); ?></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<?php $parts['facts'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php echo self::setlist_html( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method. ?>
				<?php $parts['setlist'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php if ( $s['playlist'] ) : ?>
					<p><a class="gobotd-btn gobotd-btn--line" href="<?php echo esc_url( $s['playlist'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Play as playlist', 'gobo-tour-dates' ); ?></a></p>
				<?php endif; ?>
				<?php $parts['playlist'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php if ( $s['past'] ) : ?>
				<?php ob_start(); ?>
				<?php echo self::gallery( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method. ?>
				<?php $parts['photos'] = ob_get_clean(); ?>
			<?php endif; ?>
			<?php
			/**
			 * Filters the sections of a show page before they are put in the artist's order
			 * (Settings > Show pages). Add a label for a new section with gobotd_section_list.
			 *
			 * @param array $parts id => HTML.
			 * @param array $s     Show.
			 */
			$parts = apply_filters( 'gobotd_single_sections', $parts, $s );
			foreach ( GOBOTD_Settings::section_order() as $gobotd_part ) {
				if ( ! empty( $parts[ $gobotd_part ] ) ) {
					echo $parts[ $gobotd_part ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where each part is built.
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
			echo apply_filters( 'gobotd_single_extra', '', $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- add-ons escape their own output.
			?>
			<?php if ( $set['badge'] && ! has_action( 'gobotd_pro_loaded' ) ) : ?>
				<?php echo self::made_with(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
