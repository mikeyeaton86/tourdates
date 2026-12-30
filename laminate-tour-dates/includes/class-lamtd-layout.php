<?php
/**
 * The order, names and switches of everything on the tour page, show pages and past shows.
 *
 * A page is a list of parts. Lite's own parts are drawn by LAMTD_Render; add-ons register theirs with
 * the lamtd_layout_parts filter and put them on the page with LAMTD_Layout::place().
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page layout.
 */
class LAMTD_Layout {

	const OPTION = 'lamtd_layout';

	/**
	 * An unsaved layout being previewed.
	 *
	 * @var array|null
	 */
	private static $draft = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		// After every add-on has put its parts in place.
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'finish' ), 999 );
	}

	/**
	 * The stored layout.
	 *
	 * @return array tour, tour_off, past, past_off, names, tours and filters. "past" is null until past
	 *               shows have an order of their own; until then they follow the other show pages.
	 */
	public static function get() {
		$saved = null !== self::$draft ? self::$draft : get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'tour'     => array(),
				'tour_off' => array( 'merch' ),
				'past'     => null,
				'past_off' => array(),
				'names'    => array(),
				'tours'    => array(),
				'filters'  => array(),
			)
		);
	}

	/**
	 * Draw pages with a layout that isn't saved.
	 *
	 * @param array $layout Layout.
	 */
	public static function use_draft( $layout ) {
		self::$draft = $layout;
	}

	/**
	 * Put a list in the artist's order. Anything added since goes where it belongs by default.
	 *
	 * @param array $mine The artist's order.
	 * @param array $all  Everything there is, in the default order.
	 * @return array
	 */
	public static function arrange( $mine, $all ) {
		$mine = array_values( array_unique( array_intersect( array_map( 'strval', (array) $mine ), $all ) ) );
		foreach ( $all as $i => $id ) {
			if ( ! in_array( $id, $mine, true ) ) {
				$prev = $i ? array_search( $all[ $i - 1 ], $mine, true ) : -1;
				array_splice( $mine, false === $prev ? count( $mine ) : $prev + 1, 0, array( $id ) );
			}
		}
		return $mine;
	}

	/**
	 * Every part of every page.
	 *
	 * A part has a label, and optionally:
	 * name:  the heading fans see, which the artist can change.
	 * on:    the switches that must all be on for it to show, as "scope.key" (see LAMTD_Look::scopes()).
	 *        The first one is turned off when the artist hides it.
	 * bits:  element switches for the smaller things inside it.
	 * fields: more choices, described like the fields of lamtd_customize_sections.
	 * outer: true when it is a block of its own, before or after the list.
	 * keep:  true when it can't be hidden.
	 * pin:   true when it stays under the heading, whatever the order.
	 *
	 * @return array tour, show and past => id => part.
	 */
	public static function parts() {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out   = array(
			'tour' => array(
				'tours'   => array(
					'label' => __( 'Tour buttons', 'laminate-tour-dates' ),
					'on'    => array( 'parts.tour_buttons' ),
				),
				'filters' => array(
					'label' => __( 'Filters', 'laminate-tour-dates' ),
					'on'    => array( 'page.on_filters' ),
					'bits'  => array( 'filters', 'count' ),
				),
				'prompt'  => array(
					'label' => __( '"I\'m going" banner', 'laminate-tour-dates' ),
					'name'  => LAMTD_Render::going_prompt_default(),
					'max'   => 160,
					'on'    => array( 'page.on_prompt', 'parts.going_prompt' ),
				),
				'dates'   => array(
					'label' => __( 'Your dates', 'laminate-tour-dates' ),
					'keep'  => true,
					'bits'  => array( 'row_month', 'row_weekday', 'row_tag', 'row_place', 'row_time', 'row_price', 'row_days', 'row_notice', 'row_badge', 'row_tickets', 'row_going', 'row_calendar', 'passcode' ),
				),
				'merch'   => array(
					'label'  => __( 'Merch', 'laminate-tour-dates' ),
					'name'   => __( 'Merch', 'laminate-tour-dates' ),
					'outer'  => true,
					'on'     => array( 'page.on_merch' ),
					'fields' => array(
						array(
							'scope'   => 'page',
							'key'     => 'merch_discount',
							'type'    => 'choice',
							'label'   => __( 'Show a discount as', 'laminate-tour-dates' ),
							'choices' => LAMTD_Customize::pairs(
								array(
									'percent' => __( 'Percent off', 'laminate-tour-dates' ),
									'amount'  => __( 'Amount saved', 'laminate-tour-dates' ),
									'off'     => __( 'Old price crossed out', 'laminate-tour-dates' ),
								)
							),
						),
					),
					'bits'   => array( 'merch_title', 'merch_label', 'merch_off', 'merch_price', 'merch_buy' ),
				),
			),
			'show' => array(),
			'past' => array(),
		);
		$known = array(
			'tickets'  => array(
				'label' => __( 'Tickets and countdown', 'laminate-tour-dates' ),
				'bits'  => array( 'show_badge', 'show_price', 'countdown' ),
				'pages' => array( 'show' ),
				'pin'   => true,
			),
			'buttons'  => array(
				'label' => __( 'I\'m going, calendar and share', 'laminate-tour-dates' ),
				'bits'  => array( 'show_going', 'show_ics', 'show_gcal', 'show_share' ),
				'pages' => array( 'show' ),
				'pin'   => true,
			),
			'facts'    => array(
				'label' => __( 'Accessibility and age', 'laminate-tour-dates' ),
				'pages' => array( 'show' ),
			),
			'photos'   => array(
				'label' => __( 'Photos', 'laminate-tour-dates' ),
				'name'  => __( 'From the stage', 'laminate-tour-dates' ),
				'bits'  => array( 'gallery_tabs', 'sc_bars', 'sc_count', 'sc_arrows', 'sc_pause', 'sc_strip', 'photo_tags', 'photo_credit', 'photo_ig' ),
				'pages' => array( 'past' ),
			),
			'venue'    => array(
				'label' => __( 'Getting there', 'laminate-tour-dates' ),
				'name'  => __( 'Getting there', 'laminate-tour-dates' ),
				'bits'  => array( 'show_directions', 'show_streetview' ),
				'pages' => array( 'show' ),
			),
			'media'    => array(
				'label' => __( 'Photos and video', 'laminate-tour-dates' ),
				'name'  => __( 'From the band', 'laminate-tour-dates' ),
				'pages' => array( 'show' ),
			),
			'running'  => array(
				'label' => __( 'Running order', 'laminate-tour-dates' ),
				'name'  => __( 'Running order', 'laminate-tour-dates' ),
				'bits'  => array( 'run_title', 'run_line', 'run_info', 'run_note', 'run_soon' ),
			),
			'setlist'  => array(
				'label' => __( 'Set list', 'laminate-tour-dates' ),
				'name'  => __( 'Set list', 'laminate-tour-dates' ),
				'bits'  => array( 'sl_numbers', 'sl_notes', 'sl_count' ),
				'pages' => array( 'past' ),
			),
			'playlist' => array(
				'label' => __( 'Playlist link', 'laminate-tour-dates' ),
				'name'  => __( 'Play as playlist', 'laminate-tour-dates' ),
				'pages' => array( 'past' ),
			),
		);
		/**
		 * Filters what is known about the sections of a show page: id => part, with "pages" (show, past)
		 * for the ones that only belong on one of them. Sections themselves are added with lamtd_section_list.
		 *
		 * @param array $known id => part.
		 */
		$known = (array) apply_filters( 'lamtd_layout_sections', $known );
		foreach ( LAMTD_Settings::section_list() as $id => $label ) {
			$p = wp_parse_args(
				isset( $known[ $id ] ) ? $known[ $id ] : array(),
				array(
					'label' => $label,
					'on'    => array(),
					'pages' => array( 'show', 'past' ),
				)
			);
			foreach ( array( 'show', 'past' ) as $page ) {
				if ( in_array( $page, $p['pages'], true ) ) {
					$out[ $page ][ $id ] = array_merge( $p, array( 'on' => array_merge( array( 'page.' . $page . '_' . $id ), $p['on'] ) ) );
				}
			}
		}
		/**
		 * Filters the parts of the tour page, show pages and past shows.
		 *
		 * @param array $out tour, show and past => id => part, in the default order.
		 */
		$out = (array) apply_filters( 'lamtd_layout_parts', $out );
		return $out;
	}

	/**
	 * The parts of the tour page in the artist's order, hidden ones included.
	 *
	 * @return array ids.
	 */
	public static function tour_order() {
		return self::arrange( self::get()['tour'], array_keys( self::parts()['tour'] ) );
	}

	/**
	 * Is a part of the tour page on? Its element switches are not looked at here.
	 *
	 * @param string $id Part.
	 * @return bool
	 */
	public static function tour_on( $id ) {
		return ! in_array( $id, (array) self::get()['tour_off'], true );
	}

	/**
	 * A heading, in the artist's own words when they changed it.
	 *
	 * @param string $id      Part.
	 * @param string $default What it says otherwise.
	 * @return string
	 */
	public static function name( $id, $default ) {
		$names = (array) self::get()['names'];
		return isset( $names[ $id ] ) && '' !== $names[ $id ] ? (string) $names[ $id ] : $default;
	}

	/**
	 * One of the two menus fans use, in the artist's order and words.
	 *
	 * @param string $which "tours" or "filters".
	 * @param array  $items key => label, in the default order.
	 * @return array key => label, without the hidden ones.
	 */
	public static function menu( $which, $items ) {
		$m   = wp_parse_args(
			(array) self::get()[ $which ],
			array(
				'order' => array(),
				'off'   => array(),
				'names' => array(),
			)
		);
		$out = array();
		foreach ( self::arrange( $m['order'], array_map( 'strval', array_keys( $items ) ) ) as $k ) {
			if ( ! in_array( $k, (array) $m['off'], true ) ) {
				$out[ $k ] = isset( $m['names'][ $k ] ) && '' !== $m['names'][ $k ] ? $m['names'][ $k ] : $items[ $k ];
			}
		}
		return $out;
	}

	/* ---------- Parts that add-ons draw ---------- */

	/**
	 * Note where a part starts and ends, so the Look screen can find it. Normal pages get the part as it is.
	 *
	 * @param string $id   Part.
	 * @param string $html The part.
	 * @return string
	 */
	public static function mark( $id, $html ) {
		return LAMTD_Look::is_stage() && '' !== trim( $html ) ? '<!--lamtd-part ' . $id . '-->' . $html . '<!--lamtd-part end-->' : $html;
	}

	/**
	 * A mark on the page that says where a part goes.
	 *
	 * @param string $id Part.
	 * @return string
	 */
	private static function slot( $id ) {
		return '<!--lamtd:' . $id . '-->';
	}

	/**
	 * Marks for the parts before, inside and after the list, in the artist's order.
	 *
	 * @param array $inner Lite's own parts, id => HTML.
	 * @return array before, inside and after, as HTML.
	 */
	public static function fill( $inner ) {
		$all   = self::parts()['tour'];
		$order = self::tour_order();
		$own   = array_values( array_intersect( $order, array_keys( $inner ) ) );
		$first = array_search( $own[0], $order, true );
		$last  = array_search( $own[ count( $own ) - 1 ], $order, true );
		$out   = array(
			'before' => '',
			'inside' => '',
			'after'  => '',
		);
		foreach ( $order as $i => $id ) {
			$html = '';
			if ( isset( $inner[ $id ] ) ) {
				$html = self::mark( $id, $inner[ $id ] );
			} elseif ( ! empty( $all[ $id ]['outer'] ) ) {
				$html = self::slot( $id );
			}
			$out[ $i < $first ? 'before' : ( $i > $last ? 'after' : 'inside' ) ] .= $html;
		}
		return $out;
	}

	/**
	 * Put a part where the artist wants it.
	 *
	 * @param string $page HTML of the tour list.
	 * @param string $id   Part.
	 * @param string $html The part.
	 * @param bool   $top  Without a mark (an older list): put it first rather than last.
	 * @return string
	 */
	public static function place( $page, $id, $html, $top = false ) {
		$slot = self::slot( $id );
		$html = self::mark( $id, $html );
		$at   = strpos( $page, $slot );
		if ( false === $at ) {
			return $top ? $html . $page : $page . $html;
		}
		return substr( $page, 0, $at ) . $html . substr( $page, $at + strlen( $slot ) );
	}

	/**
	 * Lite's own outer part, then clear away the marks nobody used.
	 *
	 * @param string $html Tour list.
	 * @return string
	 */
	public static function finish( $html ) {
		if ( self::tour_on( 'merch' ) && false !== strpos( $html, self::slot( 'merch' ) ) ) {
			$html = self::place( $html, 'merch', LAMTD_Merch::grid( array( 'title' => self::name( 'merch', __( 'Merch', 'laminate-tour-dates' ) ) ) ) );
		}
		return preg_replace( '/<!--lamtd:[a-z_]+-->/', '', $html );
	}

	/* ---------- For the Look screen ---------- */

	/**
	 * Settings that are part of the layout, from before it had an option of its own.
	 *
	 * @return array
	 */
	public static function settings_used() {
		return array( 'sections', 'sections_off', 'filters', 'going_text', 'going_prompt', 'photos_title', 'running_title', 'merch_discount' );
	}

	/**
	 * Settings that hold a heading older versions already let artists change.
	 *
	 * @return array Part => setting.
	 */
	private static function named_settings() {
		return array(
			'prompt'  => 'going_text',
			'photos'  => 'photos_title',
			'running' => 'running_title',
		);
	}

	/**
	 * Tours that have a button now, with their colours.
	 *
	 * @return array key => [ name, colour ], in the default order.
	 */
	public static function tour_buttons() {
		$out  = array( 'all' => array( __( 'Everything', 'laminate-tour-dates' ), '' ) );
		$fest = false;
		foreach ( LAMTD_Show::query() as $s ) {
			if ( 'festival' === $s['type'] ) {
				$fest = true;
			} elseif ( $s['tour'] ) {
				$out[ $s['tour']['slug'] ] = array( $s['tour']['name'], $s['tour']['color'] ? $s['tour']['color'] : '' );
			}
		}
		if ( $fest ) {
			$out['__fest'] = array( __( 'Festivals', 'laminate-tour-dates' ), 'var(--lamtd-fest)' );
		}
		return $out;
	}

	/**
	 * The layout as flat values, so it can be compared, saved and undone like the rest of the look.
	 *
	 * @return array
	 */
	public static function flatten() {
		$l     = self::get();
		$set   = LAMTD_Settings::get();
		$parts = self::parts();
		$names = self::named_settings();
		$out   = array(
			'o_tour'         => implode( ',', self::tour_order() ),
			'on_filters'     => self::tour_on( 'filters' ) ? '1' : '0',
			'on_prompt'      => $set['going_prompt'] ? '1' : '0',
			'merch_discount' => (string) $set['merch_discount'],
		);
		foreach ( $parts['tour'] as $id => $p ) {
			foreach ( isset( $p['on'] ) ? $p['on'] : array() as $k ) {
				if ( 'page.on_' . $id === $k && ! isset( $out[ 'on_' . $id ] ) ) {
					$out[ 'on_' . $id ] = self::tour_on( $id ) ? '1' : '0';
				}
			}
		}
		foreach ( array( 'show', 'past' ) as $page ) {
			$past                = 'past' === $page;
			$off                 = $past && null !== $l['past'] ? (array) $l['past_off'] : (array) $set['sections_off'];
			$out[ 'o_' . $page ] = implode( ',', array_values( array_intersect( LAMTD_Settings::section_order( $past, true ), array_keys( $parts[ $page ] ) ) ) );
			foreach ( array_keys( $parts[ $page ] ) as $id ) {
				$out[ $page . '_' . $id ] = in_array( $id, $off, true ) ? '0' : '1';
			}
		}
		foreach ( $parts as $list ) {
			foreach ( $list as $id => $p ) {
				if ( ! empty( $p['name'] ) ) {
					$out[ 'n_' . $id ] = isset( $names[ $id ] ) ? (string) $set[ $names[ $id ] ] : self::name( $id, '' );
				}
			}
		}
		foreach ( array(
			'tours'   => array_map( 'strval', array_keys( self::tour_buttons() ) ),
			'filters' => array_keys( LAMTD_Settings::filter_list() ),
		) as $which => $keys ) {
			$m                    = (array) $l[ $which ];
			$out[ 'o_' . $which ] = implode( ',', self::arrange( isset( $m['order'] ) ? $m['order'] : array(), $keys ) );
			foreach ( $keys as $k ) {
				$out[ $which . '_n_' . $k ]  = isset( $m['names'][ $k ] ) ? (string) $m['names'][ $k ] : '';
				$on                          = 'filters' === $which ? in_array( $k, (array) $set['filters'], true ) : ! in_array( $k, isset( $m['off'] ) ? (array) $m['off'] : array(), true );
				$out[ $which . '_on_' . $k ] = $on ? '1' : '0';
			}
		}
		return $out;
	}

	/**
	 * Add or take away one entry of a list.
	 *
	 * @param array  $list  List.
	 * @param string $id    Entry.
	 * @param bool   $there Whether it should be in it.
	 * @return array
	 */
	private static function toggle( $list, $id, $there ) {
		$list = array_values( array_diff( (array) $list, array( $id ) ) );
		if ( $there ) {
			$list[] = $id;
		}
		return $list;
	}

	/**
	 * Put changed values into the stored layout and settings. Everything is cleaned on the way in.
	 *
	 * @param array $changes Flat values from flatten() that changed.
	 * @return array [ layout, settings ].
	 */
	private static function apply( $changes ) {
		$l     = self::get();
		$set   = LAMTD_Settings::get();
		$parts = self::parts();
		$named = self::named_settings();
		$csv   = static function ( $v ) {
			return array_values( array_filter( array_map( 'sanitize_text_field', explode( ',', $v ) ), 'strlen' ) );
		};
		foreach ( array_keys( $changes ) as $k ) {
			// From the first change to either, the two kinds of show page each have their own order.
			if ( null === $l['past'] && preg_match( '/^(o_)?(show|past)(_|$)/', $k ) ) {
				$l['past']     = LAMTD_Settings::section_order( false, true );
				$l['past_off'] = (array) $set['sections_off'];
			}
		}
		foreach ( $changes as $k => $v ) {
			$v = is_scalar( $v ) ? (string) $v : '';
			if ( 'o_tour' === $k ) {
				$l['tour'] = array_values( array_intersect( $csv( $v ), array_keys( $parts['tour'] ) ) );
			} elseif ( 'o_show' === $k || 'o_past' === $k ) {
				$key  = 'o_past' === $k ? 'past' : 'show';
				$full = 'past' === $key ? LAMTD_Settings::merge_order( $l['past'], $csv( $v ) ) : LAMTD_Settings::merge_order( LAMTD_Settings::section_order( false, true ), $csv( $v ) );
				if ( 'past' === $key ) {
					$l['past'] = $full;
				} else {
					$set['sections'] = $full;
				}
			} elseif ( 'on_prompt' === $k ) {
				$set['going_prompt'] = $v ? 1 : 0;
			} elseif ( 'merch_discount' === $k ) {
				$set['merch_discount'] = $v;
			} elseif ( 0 === strpos( $k, 'on_' ) ) {
				$l['tour_off'] = self::toggle( $l['tour_off'], sanitize_key( substr( $k, 3 ) ), ! $v );
			} elseif ( 0 === strpos( $k, 'n_' ) ) {
				$id = sanitize_key( substr( $k, 2 ) );
				if ( isset( $named[ $id ] ) ) {
					$set[ $named[ $id ] ] = $v;
				} else {
					$l['names'][ $id ] = mb_substr( sanitize_text_field( $v ), 0, 60 );
				}
			} elseif ( preg_match( '/^(show|past)_(.+)$/', $k, $m ) ) {
				if ( 'past' === $m[1] ) {
					$l['past_off'] = self::toggle( $l['past_off'], sanitize_key( $m[2] ), ! $v );
				} else {
					$set['sections_off'] = self::toggle( $set['sections_off'], sanitize_key( $m[2] ), ! $v );
				}
			} elseif ( preg_match( '/^o_(tours|filters)$/', $k, $m ) ) {
				$l[ $m[1] ]['order'] = $csv( $v );
			} elseif ( preg_match( '/^(tours|filters)_(n|on)_(.+)$/', $k, $m ) ) {
				$id = sanitize_text_field( $m[3] );
				if ( 'n' === $m[2] ) {
					$l[ $m[1] ]['names'][ $id ] = mb_substr( sanitize_text_field( $v ), 0, 40 );
				} elseif ( 'filters' === $m[1] ) {
					$set['filters'] = self::toggle( $set['filters'], $id, (bool) $v );
				} elseif ( 'all' !== $id ) {
					$l['tours']['off'] = self::toggle( isset( $l['tours']['off'] ) ? $l['tours']['off'] : array(), $id, ! $v );
				}
			}
		}
		$l['names'] = array_filter( (array) $l['names'], 'strlen' );
		return array( $l, LAMTD_Settings::sanitize( $set ) );
	}

	/**
	 * Save changes.
	 *
	 * @param array $changes Flat values.
	 */
	public static function save( $changes ) {
		list( $layout, $set ) = self::apply( $changes );
		update_option( self::OPTION, $layout );
		update_option( LAMTD_Settings::OPTION, $set );
	}

	/**
	 * Show changes in this page view only.
	 *
	 * @param array $changes Flat values.
	 * @return array Settings the preview needs.
	 */
	public static function preview( $changes ) {
		list( $layout, $set ) = self::apply( $changes );
		self::use_draft( $layout );
		return array_intersect_key( $set, array_flip( self::settings_used() ) );
	}
}
