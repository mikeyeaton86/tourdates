<?php
/**
 * Front-end output: the tour list, show pages and the shortcode.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the fan-facing parts.
 */
class ARCTD_Render {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'arc_tour_dates', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_content' ) );
		add_filter( 'get_the_date', array( __CLASS__, 'show_date' ), 10, 3 );
	}

	/**
	 * Register front-end assets (enqueued only where Arc output appears).
	 */
	public static function register_assets() {
		wp_register_style( 'arctd', ARCTD_URL . 'assets/css/arc.css', array(), ARCTD_VERSION );
		wp_register_script( 'arctd', ARCTD_URL . 'assets/js/arc.js', array(), ARCTD_VERSION, true );
		wp_localize_script(
			'arctd',
			'ARCTD',
			array(
				'rest'  => esc_url_raw( rest_url( 'arc/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'all'       => __( 'Everywhere', 'arc-tour-dates' ),
					/* translators: %d: number of shows */
					'results'   => __( '%d shows', 'arc-tour-dates' ),
					'result'    => __( '1 show', 'arc-tour-dates' ),
					'none'      => __( 'No shows match these filters.', 'arc-tour-dates' ),
					'wrongCode' => __( 'That code didn\'t work. Check it and try again.', 'arc-tour-dates' ),
					'onsale'    => __( 'On sale now', 'arc-tour-dates' ),
					'going'     => __( 'You\'re going!', 'arc-tour-dates' ),
					'days'      => __( 'd', 'arc-tour-dates' ),
					'hours'     => __( 'h', 'arc-tour-dates' ),
					'mins'      => __( 'm', 'arc-tour-dates' ),
					'secs'      => __( 's', 'arc-tour-dates' ),
					'close'     => __( 'Close', 'arc-tour-dates' ),
					'prev'      => __( 'Previous photo', 'arc-tour-dates' ),
					'next'      => __( 'Next photo', 'arc-tour-dates' ),
				),
			)
		);
	}

	/**
	 * Enqueue assets and print theme variables once.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( 'arctd', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'arctd' );
		wp_enqueue_script( 'arctd' );
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$s    = ARCTD_Settings::get();
		$css  = ARCTD_Settings::font_face_css() . '.arctd{' . ARCTD_Settings::css_vars() . '}';
		wp_add_inline_style( 'arctd', $css );
		if ( $s['google_fonts'] && ( $s['font_head'] || $s['font_body'] || $s['font_btn'] ) ) {
			$fams = array();
			foreach ( array_unique( array_filter( array( $s['font_head'], $s['font_body'], $s['font_btn'] ) ) ) as $f ) {
				if ( ! empty( $s['font_files'] ) && in_array(
					$f,
					array_map(
						static function ( $k ) use ( $s ) {
							return isset( $s['font_files'][ $k ] ) ? $s[ 'font_' . $k ] : ''; },
						array( 'head', 'body', 'btn' )
					),
					true
				) ) {
					continue;
				}
				$fams[] = 'family=' . rawurlencode( $f ) . ':wght@400;600;700;800';
			}
			if ( $fams ) {
				wp_enqueue_style( 'arctd-fonts', 'https://fonts.googleapis.com/css2?' . implode( '&', $fams ) . '&display=swap', array(), null );
			} // phpcs:ignore WordPress.WP.EnqueuedResourceVersion.MissingVersion
		}
	}

	/**
	 * Shortcode: [arc_tour_dates tour="" when="upcoming|past" limit="" filters="yes|no" chips="yes|no"].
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
			),
			$atts,
			'arc_tour_dates'
		);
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

	/**
	 * Badge markup for a show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function badge( $s ) {
		$labels = ARCTD_Show::statuses();
		$st     = $s['status'];
		if ( 'near' === $st && $s['left'] ) {
			$left = (int) $s['left'];
			/* translators: %d: percent of tickets left */
			$text = sprintf( __( '%d%% left', 'arc-tour-dates' ), $left );
			return '<span class="arctd-badge arctd-badge--near arctd-fill" style="--arctd-fill:' . esc_attr( 100 - $left ) . '%"><span>' . esc_html( $text ) . '</span></span>';
		}
		$cls = 'arctd-badge arctd-badge--' . $st;
		if ( 'out' === $st && 'stamp' === ARCTD_Settings::value( 'soldout' ) ) {
			$cls .= ' arctd-stamp';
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
				return '<a class="arctd-btn arctd-btn--line" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Resale', 'arc-tour-dates' ) . ' <span aria-hidden="true">↗</span></a>';
			}
			return $big ? '' : '<a class="arctd-btn arctd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'arc-tour-dates' ) . '</a>';
		}
		if ( 'soon' === $s['status'] || ! $s['ticket_url'] ) {
			return $big ? '' : '<a class="arctd-btn arctd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Details', 'arc-tour-dates' ) . '</a>';
		}
		if ( $fest ) {
			$label = $big ? __( 'Get festival tickets', 'arc-tour-dates' ) : __( 'Tickets', 'arc-tour-dates' );
		} else {
			$label = $big ? __( 'Buy tickets', 'arc-tour-dates' ) : __( 'Tickets', 'arc-tour-dates' );
		}
		return '<a class="arctd-btn" href="' . esc_url( $s['ticket_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . ' <span aria-hidden="true">↗</span></a>';
	}

	/**
	 * Date block text.
	 *
	 * @param array $s Show.
	 * @return array mon, day, dow.
	 */
	private static function date_parts( $s ) {
		$ts = ARCTD_Show::ts( $s['date'] );
		if ( 'festival' === $s['type'] && $s['end_date'] && $s['end_date'] !== $s['date'] ) {
			$te = ARCTD_Show::ts( $s['end_date'] );
			return array(
				'mon' => date_i18n( 'M', $ts ) . ( date_i18n( 'M', $te ) !== date_i18n( 'M', $ts ) ? '–' . date_i18n( 'M', $te ) : '' ),
				'day' => date_i18n( 'j', $ts ) . '–' . date_i18n( 'j', $te ),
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
	 * @param array $s Show.
	 * @return string
	 */
	public static function meta_line( $s ) {
		$parts = array( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) );
		if ( 'festival' === $s['type'] ) {
			if ( $s['play_date'] ) {
				/* translators: %s: day the artist plays, e.g. Sat 26 Jun */
				$parts[] = sprintf( __( 'Plays %s', 'arc-tour-dates' ), date_i18n( 'D j M', ARCTD_Show::ts( $s['play_date'] ) ) );
			}
		} else {
			if ( $s['time'] ) {
				/* translators: %s: show time */
				$parts[] = sprintf( __( 'Show %s', 'arc-tour-dates' ), date_i18n( get_option( 'time_format' ), ARCTD_Show::ts( $s['date'], $s['time'] ) ) );
			}
			if ( $s['price'] ) {
				$parts[] = $s['price'];
			}
		}
		return implode( ' · ', array_filter( $parts ) );
	}

	/**
	 * Festival day strip.
	 *
	 * @param array  $s     Show.
	 * @param string $extra Extra class.
	 * @return string
	 */
	public static function day_strip( $s, $extra = '' ) {
		$days = ARCTD_Show::festival_days( $s );
		if ( ! $days ) {
			return '';
		}
		$html = '<span class="arctd-days ' . esc_attr( $extra ) . '">';
		foreach ( $days as $d ) {
			$html .= '<span class="arctd-day' . ( $d['play'] ? ' is-play' : '' ) . '"><b>' . esc_html( $d['dow'] ) . '</b> ' . esc_html( $d['day'] ) . ( $d['play'] ? ' <i>' . esc_html__( 'We play', 'arc-tour-dates' ) . '</i>' : '' ) . '</span>';
		}
		return $html . '</span>';
	}

	/**
	 * Tour tag.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function tag( $s ) {
		if ( 'festival' === $s['type'] ) {
			return '<span class="arctd-tag arctd-tag--fest"><i style="background:var(--arctd-fest)"></i>' . esc_html__( 'Festival', 'arc-tour-dates' ) . '</span>';
		}
		if ( $s['tour'] ) {
			$c = $s['tour']['color'] ? $s['tour']['color'] : 'var(--arctd-accent)';
			return '<span class="arctd-tag"><i style="background:' . esc_attr( $c ) . '"></i>' . esc_html( $s['tour']['name'] ) . '</span>';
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
		$shows = ARCTD_Show::query( $args );
		$s     = ARCTD_Settings::get();
		$past  = 'past' === $args['when'];

		ob_start();
		echo '<div class="arctd arctd-list ' . esc_attr( ARCTD_Settings::style_classes() ) . '" data-arctd-list>';

		if ( $args['chips'] && ! $args['tour'] && ! $past ) {
			echo self::chips( $shows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}
		if ( $args['filters'] && ! $past && count( $shows ) > 1 ) {
			echo self::filters( $shows, (array) $s['filters'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}

		if ( ! $shows ) {
			echo '<p class="arctd-empty">' . esc_html( $past ? __( 'No past shows yet.', 'arc-tour-dates' ) : __( 'No dates announced yet. Check back soon.', 'arc-tour-dates' ) ) . '</p>';
		} else {
			echo '<ol class="arctd-rows">';
			foreach ( $shows as $show ) {
				echo self::row( $show ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
			}
			echo '</ol>';
			echo '<p class="arctd-empty" data-arctd-none hidden>' . esc_html__( 'No shows match these filters.', 'arc-tour-dates' ) . ' <button type="button" class="arctd-link" data-arctd-clear>' . esc_html__( 'Clear filters', 'arc-tour-dates' ) . '</button></p>';
		}

		$hidden = $past ? 0 : ARCTD_Show::hidden_count();
		if ( $hidden ) {
			echo self::passcode_form( $hidden ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method.
		}
		if ( $s['badge'] && ! has_action( 'arctd_pro_loaded' ) ) {
			echo self::made_with();// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
		}
		echo ARCTD_Schema::list_json( $shows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded.
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Arc logomark SVG.
	 *
	 * @param int $size Pixel size.
	 * @return string
	 */
	public static function logomark( $size = 18 ) {
		$id = 'arctd-g' . wp_rand( 100, 99999 );
		return '<svg aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient></defs><rect width="24" height="24" rx="7" fill="url(#' . $id . ')"/><path d="M5.5 15.8a6.5 6.5 0 0 1 13 0" fill="none" stroke="#0A1033" stroke-width="3" stroke-linecap="round"/><circle cx="18.5" cy="15.8" r="2.7" fill="#fff" stroke="#0A1033" stroke-width="2"/></svg>';
	}

	/**
	 * Opt-in "Made with Arc" badge.
	 *
	 * @return string
	 */
	public static function made_with() {
		return '<p class="arctd-made"><a href="' . esc_url( apply_filters( 'arctd_home_url', 'https://wordpress.org/plugins/arc-tour-dates/' ) ) . '" target="_blank" rel="noopener">' . self::logomark( 18 ) . '<span>' . esc_html__( 'Made with', 'arc-tour-dates' ) . ' <b>Arc</b></span></a></p>';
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
		$html  = '<div class="arctd-chips" role="group" aria-label="' . esc_attr__( 'Tours', 'arc-tour-dates' ) . '">';
		$html .= '<button type="button" class="arctd-chip is-on" data-arctd-chip="" aria-pressed="true">' . esc_html__( 'Everything', 'arc-tour-dates' ) . ' <span>' . count( $shows ) . '</span></button>';
		foreach ( $tours as $slug => $t ) {
			$c     = $t['color'] ? $t['color'] : 'var(--arctd-accent)';
			$html .= '<button type="button" class="arctd-chip" data-arctd-chip="' . esc_attr( $slug ) . '" aria-pressed="false"><i style="background:' . esc_attr( $c ) . '"></i>' . esc_html( $t['name'] ) . ' <span>' . (int) $t['n'] . '</span></button>';
		}
		if ( $fest ) {
			$html .= '<button type="button" class="arctd-chip" data-arctd-chip="__fest" aria-pressed="false"><i style="background:var(--arctd-fest)"></i>' . esc_html__( 'Festivals', 'arc-tour-dates' ) . ' <span>' . (int) $fest . '</span></button>';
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
		$regions  = ARCTD_Show::regions();
		$statuses = ARCTD_Show::statuses();
		$sizes    = ARCTD_Show::sizes();
		$access   = ARCTD_Show::access();
		$ages     = ARCTD_Show::ages();
		$cur      = ARCTD_Settings::value( 'currency' );
		$bands    = array( 30, 60, 100 );
		foreach ( $shows as $s ) {
			if ( $s['region'] ) {
				$add( 'region', $s['region'], $regions[ $s['region'] ] );
			}
			if ( $s['country'] ) {
				$add( 'country', $s['country'], $s['country'] );
			}
			$add( 'month', substr( $s['date'], 0, 7 ), date_i18n( 'F Y', ARCTD_Show::ts( $s['date'] ) ) );
			$add( 'status', $s['status'], $statuses[ $s['status'] ] );
			$add( 'type', $s['type'], 'festival' === $s['type'] ? __( 'Festivals', 'arc-tour-dates' ) : __( 'Headline shows', 'arc-tour-dates' ) );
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
						$add( 'price', (string) $b, sprintf( __( 'Under %1$s%2$s', 'arc-tour-dates' ), $cur, $b ) );
					}
				}
			}
		}

		$html = '<div class="arctd-bar">';
		if ( in_array( 'location', $enabled, true ) && ( count( isset( $groups['region'] ) ? $groups['region'] : array() ) > 1 || count( isset( $groups['country'] ) ? $groups['country'] : array() ) > 1 ) ) {
			$html .= '<div class="arctd-dd" data-arctd-dd><button type="button" class="arctd-ddbtn" aria-expanded="false" data-arctd-ddbtn><span class="arctd-ddlbl">' . esc_html__( 'Location', 'arc-tour-dates' ) . ': </span><b data-arctd-ddval>' . esc_html__( 'Everywhere', 'arc-tour-dates' ) . '</b><span aria-hidden="true">▾</span></button><div class="arctd-ddmenu" hidden data-arctd-ddmenu>';
			$html .= '<button type="button" class="arctd-opt is-on" data-arctd-loc="">' . esc_html__( 'Everywhere', 'arc-tour-dates' ) . ' <span>' . count( $shows ) . '</span></button>';
			if ( ! empty( $groups['region'] ) && count( $groups['region'] ) > 1 ) {
				$html .= '<p class="arctd-ddhead">' . esc_html__( 'Regions', 'arc-tour-dates' ) . '</p>';
				foreach ( $groups['region'] as $k => $o ) {
					$html .= '<button type="button" class="arctd-opt" data-arctd-loc="r:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			if ( ! empty( $groups['country'] ) && count( $groups['country'] ) > 1 ) {
				ksort( $groups['country'] );
				$html .= '<p class="arctd-ddhead">' . esc_html__( 'Countries', 'arc-tour-dates' ) . '</p>';
				foreach ( $groups['country'] as $k => $o ) {
					$html .= '<button type="button" class="arctd-opt" data-arctd-loc="c:' . esc_attr( $k ) . '">' . esc_html( $o['label'] ) . ' <span>' . (int) $o['n'] . '</span></button>';
				}
			}
			$html .= '</div></div>';
		}

		$titles = array(
			'month'  => __( 'Month', 'arc-tour-dates' ),
			'status' => __( 'Tickets', 'arc-tour-dates' ),
			'type'   => __( 'Show type', 'arc-tour-dates' ),
			'size'   => __( 'Venue size', 'arc-tour-dates' ),
			'access' => __( 'Accessibility', 'arc-tour-dates' ),
			'age'    => __( 'Age', 'arc-tour-dates' ),
			'price'  => __( 'Price', 'arc-tour-dates' ),
		);
		$panel  = '';
		foreach ( $titles as $g => $title ) {
			if ( ! in_array( $g, $enabled, true ) || empty( $groups[ $g ] ) || count( $groups[ $g ] ) < 2 ) {
				continue;
			}
			$panel .= '<fieldset class="arctd-fx" data-arctd-group="' . esc_attr( $g ) . '"><legend>' . esc_html( $title ) . '</legend>';
			foreach ( $groups[ $g ] as $val => $o ) {
				$panel .= '<label class="arctd-fopt"><input type="checkbox" value="' . esc_attr( $val ) . '"> <span>' . esc_html( $o['label'] ) . '</span> <em>' . (int) $o['n'] . '</em></label>';
			}
			$panel .= '</fieldset>';
		}
		if ( $panel ) {
			$html .= '<button type="button" class="arctd-ddbtn" data-arctd-open aria-expanded="false"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg> ' . esc_html__( 'Filters', 'arc-tour-dates' ) . ' <b data-arctd-fxcount hidden></b></button>';
		}
		$html .= '<span class="arctd-count" data-arctd-count aria-live="polite"></span>';
		$html .= '<button type="button" class="arctd-link" data-arctd-clear hidden>' . esc_html__( 'Clear all', 'arc-tour-dates' ) . '</button>';
		$html .= '</div>';
		if ( $panel ) {
			$html .= '<div class="arctd-drawer" hidden data-arctd-drawer><div class="arctd-drawer__scrim" data-arctd-close></div><div class="arctd-drawer__panel" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Filters', 'arc-tour-dates' ) . '"><div class="arctd-drawer__head"><h2>' . esc_html__( 'Filters', 'arc-tour-dates' ) . '</h2><button type="button" class="arctd-x" data-arctd-close aria-label="' . esc_attr__( 'Close filters', 'arc-tour-dates' ) . '">×</button></div>' . $panel . '<div class="arctd-drawer__foot"><button type="button" class="arctd-link" data-arctd-clear>' . esc_html__( 'Clear all', 'arc-tour-dates' ) . '</button><button type="button" class="arctd-btn" data-arctd-close data-arctd-showbtn>' . esc_html__( 'Show results', 'arc-tour-dates' ) . '</button></div></div></div>';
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
		$data = '';
		foreach ( $attr as $k => $v ) {
			$data .= ' data-' . $k . '="' . esc_attr( $v ) . '"';
		}
		$html  = '<li class="arctd-row' . ( 'festival' === $s['type'] ? ' is-fest' : '' ) . ( $s['past'] ? ' is-past' : '' ) . ( 'cancelled' === $s['status'] ? ' is-cancelled' : '' ) . '"' . $data . '>';
		$html .= '<a class="arctd-date" href="' . esc_url( $s['url'] ) . '" aria-hidden="true" tabindex="-1"><span class="arctd-mon">' . esc_html( $d['mon'] ) . '</span><span class="arctd-dnum">' . esc_html( $d['day'] ) . '</span><span class="arctd-dow">' . esc_html( $d['dow'] ) . '</span></a>';
		$html .= '<div class="arctd-main"><h3 class="arctd-venue"><a href="' . esc_url( $s['url'] ) . '">' . esc_html( $s['title'] ) . '</a>' . self::tag( $s ) . ( $s['secret'] ? '<span class="arctd-tag arctd-tag--secret">' . esc_html__( 'Secret show', 'arc-tour-dates' ) . '</span>' : '' ) . '</h3>';
		$html .= '<p class="arctd-meta">' . esc_html( self::meta_line( $s ) ) . '</p>';
		$html .= self::day_strip( $s );
		$html .= '</div>';
		if ( ! $s['past'] ) {
			$html .= '<div class="arctd-acts">' . self::badge( $s ) . self::cta( $s ) . '</div>';
		} else {
			$html .= '<div class="arctd-acts"><a class="arctd-btn arctd-btn--line" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'Set list', 'arc-tour-dates' ) . '</a></div>';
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
		$title = sprintf( _n( '%d secret show is waiting', '%d secret shows are waiting', $hidden, 'arc-tour-dates' ), $hidden );
		return '<form class="arctd-code" data-arctd-code><div><p class="arctd-code__t">' . esc_html( $title ) . '</p><p class="arctd-code__s">' . esc_html__( 'Got a fan passcode? Enter it to unlock them.', 'arc-tour-dates' ) . '</p></div><label class="screen-reader-text" for="arctd-code-in">' . esc_html__( 'Passcode', 'arc-tour-dates' ) . '</label><input id="arctd-code-in" class="arctd-input" name="code" autocomplete="off" placeholder="' . esc_attr__( 'Passcode', 'arc-tour-dates' ) . '" required><button class="arctd-btn" type="submit">' . esc_html__( 'Unlock', 'arc-tour-dates' ) . '</button><p class="arctd-code__err" data-arctd-err hidden role="alert"></p></form>';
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
		if ( ! $post || ARCTD_Post_Types::SHOW !== $post->post_type ) {
			return $the_date;
		}
		$date = get_post_meta( $post->ID, '_arctd_date', true );
		return $date ? date_i18n( $format ? $format : get_option( 'date_format' ), ARCTD_Show::ts( $date ) ) : $the_date;
	}

	/**
	 * Show page details, added above the post content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function single_content( $content ) {
		if ( ! is_singular( ARCTD_Post_Types::SHOW ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		self::enqueue();
		$s = ARCTD_Show::get( get_the_ID() );
		if ( $s['secret'] && ! $s['past'] && ! ARCTD_Show::unlocked() ) {
			return '<div class="arctd arctd-single ' . esc_attr( ARCTD_Settings::style_classes() ) . '">' . self::passcode_form( 1 ) . '</div>';
		}
		return self::single( $s ) . $content;
	}

	/**
	 * Photo gallery for a past show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function gallery( $s ) {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) $s['gallery'] ) ) );
		if ( ! $ids ) {
			return '';
		}
		$html = '<div class="arctd-gallery"><h2>' . esc_html__( 'Photos', 'arc-tour-dates' ) . '</h2><ul class="arctd-photos" data-arctd-photos>';
		foreach ( $ids as $id ) {
			$full = wp_get_attachment_image_url( $id, 'large' );
			if ( ! $full ) {
				continue;
			}
			$credit = wp_get_attachment_caption( $id );
			$html  .= '<li><a href="' . esc_url( $full ) . '" data-credit="' . esc_attr( $credit ) . '">' . wp_get_attachment_image( $id, 'medium_large', false, array( 'loading' => 'lazy' ) ) . '</a>' . ( $credit ? '<span class="arctd-credit">' . esc_html( $credit ) . '</span>' : '' ) . '</li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * Data for the share card drawn in the browser.
	 *
	 * @param array $s Show.
	 * @return array
	 */
	public static function card_data( $s ) {
		$set  = ARCTD_Settings::get();
		$pal  = ARCTD_Settings::palette();
		$fest = 'festival' === $s['type'];
		$day  = $fest && $s['play_date'] ? $s['play_date'] : $s['date'];
		$data = array(
			'artist'  => $set['artist'],
			'kicker'  => $fest ? __( 'Festival', 'arc-tour-dates' ) : ( $s['tour'] ? $s['tour']['name'] : '' ),
			'dot'     => $fest ? $pal['fest'] : ( $s['tour'] && $s['tour']['color'] ? $s['tour']['color'] : $pal['accent'] ),
			'head'    => __( 'I\'m going', 'arc-tour-dates' ),
			'venue'   => $s['title'],
			'place'   => trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ),
			'date'    => date_i18n( 'D j M Y', ARCTD_Show::ts( $day ) ),
			'site'    => wp_parse_url( home_url(), PHP_URL_HOST ),
			'photo'   => (string) get_the_post_thumbnail_url( $s['id'], 'large' ),
			'mark'    => (bool) apply_filters( 'arctd_share_mark', true, $s ),
			'bg'      => $pal['bg'],
			'surface' => $pal['surface'],
			'text'    => $pal['text'],
			'muted'   => $pal['muted'],
			'accent'  => $pal['accent'],
			'grad'    => array( $pal['grad1'], $pal['grad2'], $pal['grad3'], $pal['grad4'] ),
			'file'    => sanitize_file_name( $s['title'] ) . '.png',
			'labels'  => array(
				'title'    => __( 'Your share card', 'arc-tour-dates' ),
				'share'    => __( 'Share', 'arc-tour-dates' ),
				'download' => __( 'Download', 'arc-tour-dates' ),
				'copy'     => __( 'Copy link', 'arc-tour-dates' ),
				'copied'   => __( 'Link copied', 'arc-tour-dates' ),
				'close'    => __( 'Close', 'arc-tour-dates' ),
				'note'     => __( 'Post it to your story, or send it to whoever you\'re going with.', 'arc-tour-dates' ),
			),
		);
		return apply_filters( 'arctd_card_data', $data, $s );
	}

	/**
	 * Show page block.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function single( $s ) {
		$set  = ARCTD_Settings::get();
		$fest = 'festival' === $s['type'];
		$ts   = ARCTD_Show::ts( $s['date'] );
		if ( $fest && $s['end_date'] ) {
			$when = date_i18n( 'D j M', $ts ) . ' – ' . date_i18n( 'D j M Y', ARCTD_Show::ts( $s['end_date'] ) );
		} else {
			$when = date_i18n( 'l j F Y', $ts );
		}
		if ( $fest ) {
			$times = $s['play_date'] ? sprintf(
				/* translators: 1: artist, 2: day */
				__( '%1$s play %2$s', 'arc-tour-dates' ),
				$set['artist'],
				date_i18n( 'l j F', ARCTD_Show::ts( $s['play_date'] ) )
			) : '';
			$times .= $s['stage'] ? ' · ' . $s['stage'] : '';
			$times .= ' · ' . ( $s['time'] ? date_i18n( get_option( 'time_format' ), ARCTD_Show::ts( $s['play_date'] ? $s['play_date'] : $s['date'], $s['time'] ) ) : __( 'Set time TBA', 'arc-tour-dates' ) );
		} else {
			$bits = array();
			if ( $s['doors'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Doors %s', 'arc-tour-dates' ), date_i18n( get_option( 'time_format' ), ARCTD_Show::ts( $s['date'], $s['doors'] ) ) );
			}
			if ( $s['time'] ) {
				/* translators: %s: time */
				$bits[] = sprintf( __( 'Show %s', 'arc-tour-dates' ), date_i18n( get_option( 'time_format' ), ARCTD_Show::ts( $s['date'], $s['time'] ) ) );
			}
			if ( $s['price'] ) {
				$bits[] = $s['price'];
			}
			$times = implode( ' · ', $bits );
		}

		ob_start();
		?>
		<div class="arctd arctd-single <?php echo esc_attr( ARCTD_Settings::style_classes() ); ?>">
			<p class="arctd-kicker"><?php echo self::tag( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $when ); ?></span></p>
			<p class="arctd-place"><?php echo esc_html( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) ); ?></p>
			<?php
			if ( $times ) :
				?>
				<p class="arctd-times"><?php echo esc_html( trim( $times, ' ·' ) ); ?></p><?php endif; ?>
			<?php echo self::day_strip( $s, 'arctd-days--big' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php if ( ! $s['past'] ) : ?>
				<div class="arctd-acts arctd-acts--big"><?php echo self::badge( $s ) . self::cta( $s, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<?php if ( $s['onsale'] && ( 'soon' === $s['status'] || 'pre' === $s['status'] ) ) : ?>
					<?php $on = date_create_immutable( str_replace( 'T', ' ', $s['onsale'] ), wp_timezone() ); ?>
					<?php if ( $on && $on->getTimestamp() > time() ) : ?>
						<div class="arctd-countdown" data-arctd-countdown="<?php echo esc_attr( $on->getTimestamp() * 1000 ); ?>">
							<p class="arctd-lbl"><?php esc_html_e( 'Tickets on sale in', 'arc-tour-dates' ); ?></p>
							<p class="arctd-cd" data-arctd-cd><?php echo esc_html( date_i18n( 'D j M, ' . get_option( 'time_format' ), $on->getTimestamp() ) ); ?></p>
						</div>
					<?php endif; ?>
				<?php endif; ?>
				<div class="arctd-sbtns">
					<?php if ( $set['going'] ) : ?>
						<button type="button" class="arctd-btn arctd-btn--line" data-arctd-going="<?php echo (int) $s['id']; ?>" aria-pressed="false"><span data-arctd-going-label><?php esc_html_e( 'I\'m going', 'arc-tour-dates' ); ?></span> <b data-arctd-going-n><?php echo esc_html( number_format_i18n( $s['going'] ) ); ?></b></button>
					<?php endif; ?>
					<a class="arctd-btn arctd-btn--line" href="<?php echo esc_url( ARCTD_Calendar::ics_url( $s['id'] ) ); ?>"><?php esc_html_e( 'Add to calendar', 'arc-tour-dates' ); ?></a>
					<a class="arctd-btn arctd-btn--line" href="<?php echo esc_url( ARCTD_Calendar::google_url( $s ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Google Calendar', 'arc-tour-dates' ); ?></a>
					<button type="button" class="arctd-btn arctd-btn--line" data-arctd-share data-title="<?php echo esc_attr( $s['title'] ); ?>" data-url="<?php echo esc_url( $s['url'] ); ?>" data-card="<?php echo esc_attr( wp_json_encode( self::card_data( $s ) ) ); ?>"><?php esc_html_e( 'Share card', 'arc-tour-dates' ); ?></button>
				</div>
				<?php
				$acc = ARCTD_Show::access();
				if ( $s['access'] || ( $s['age'] && 'all' !== $s['age'] ) ) :
					?>
					<ul class="arctd-facts">
						<?php foreach ( $s['access'] as $a ) : ?>
							<li><?php echo esc_html( $acc[ $a ] ); ?></li>
						<?php endforeach; ?>
						<?php if ( $s['age'] && 'all' !== $s['age'] ) : ?>
							<li><?php echo esc_html( ARCTD_Show::ages()[ $s['age'] ] ); ?></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
			<?php else : ?>
				<?php $sl = ARCTD_Show::setlist( $s['setlist'] ); ?>
				<?php if ( $sl['main'] ) : ?>
					<div class="arctd-setlist">
						<h2><?php esc_html_e( 'Set list', 'arc-tour-dates' ); ?></h2>
						<ol>
							<?php foreach ( $sl['main'] as $song ) : ?>
								<li><?php echo esc_html( $song ); ?></li>
							<?php endforeach; ?>
						</ol>
						<?php if ( $sl['encore'] ) : ?>
							<p class="arctd-lbl"><?php esc_html_e( 'Encore', 'arc-tour-dates' ); ?></p>
							<ol start="<?php echo count( $sl['main'] ) + 1; ?>">
								<?php foreach ( $sl['encore'] as $song ) : ?>
									<li><?php echo esc_html( $song ); ?></li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $s['playlist'] ) : ?>
					<p><a class="arctd-btn arctd-btn--line" href="<?php echo esc_url( $s['playlist'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Play as playlist', 'arc-tour-dates' ); ?> <span aria-hidden="true">↗</span></a></p>
				<?php endif; ?>
				<?php echo self::gallery( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in method. ?>
			<?php endif; ?>
			<?php if ( $set['badge'] && ! has_action( 'arctd_pro_loaded' ) ) : ?>
				<?php echo self::made_with(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
