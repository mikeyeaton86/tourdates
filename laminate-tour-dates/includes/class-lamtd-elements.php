<?php
/**
 * Switch any part of the fan-facing pages on or off.
 *
 * Every element is listed here with the CSS selector that draws it. Switched-off
 * elements are hidden with one small inline stylesheet, so this works the same for
 * the block, the shortcode, Elementor and every theme. Add-ons add their own elements
 * with the lamtd_elements filter.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Element switches.
 */
class LAMTD_Elements {

	const OPTION = 'lamtd_elements_off';

	/**
	 * Switches being previewed, not saved.
	 *
	 * @var string[]|null
	 */
	private static $draft = null;

	/**
	 * Draw pages with these elements off, without saving.
	 *
	 * @param string[] $off Keys.
	 */
	public static function use_draft( $off ) {
		self::$draft = $off;
	}

	/**
	 * Every element: key => [ group, label, selector ].
	 *
	 * @return array
	 */
	public static function all() {
		$g    = array(
			'list'  => __( 'Tour list', 'laminate-tour-dates' ),
			'row'   => __( 'Each date in the list', 'laminate-tour-dates' ),
			'show'  => __( 'Show pages', 'laminate-tour-dates' ),
			'past'  => __( 'Past shows', 'laminate-tour-dates' ),
			'merch' => __( 'Merch', 'laminate-tour-dates' ),
		);
		$list = array(
			'tour_buttons' => array( $g['list'], __( 'Tour buttons (Everything, each tour, Festivals)', 'laminate-tour-dates' ), '.lamtd-chipwrap, .lamtd-chips' ),
			'location'     => array( $g['list'], __( 'Location menu', 'laminate-tour-dates' ), '.lamtd-dd' ),
			'filters'      => array( $g['list'], __( 'Filters button and panel', 'laminate-tour-dates' ), '.lamtd-bar [data-lamtd-open], .lamtd-drawer' ),
			'count'        => array( $g['list'], __( 'Number of dates', 'laminate-tour-dates' ), '.lamtd-count' ),
			'going_prompt' => array( $g['list'], __( '"I\'m going" banner above the list', 'laminate-tour-dates' ), '.lamtd-nudge' ),
			'passcode'     => array( $g['list'], __( 'Secret show passcode box', 'laminate-tour-dates' ), '.lamtd-code' ),
			'row_month'    => array( $g['row'], __( 'Month', 'laminate-tour-dates' ), '.lamtd-row .lamtd-mon' ),
			'row_weekday'  => array( $g['row'], __( 'Day of the week', 'laminate-tour-dates' ), '.lamtd-row .lamtd-dow' ),
			'row_tag'      => array( $g['row'], __( 'Tour or festival tag', 'laminate-tour-dates' ), '.lamtd-row .lamtd-tag:not(.lamtd-tag--secret)' ),
			'row_place'    => array( $g['row'], __( 'City and country', 'laminate-tour-dates' ), '.lamtd-row .lamtd-meta' ),
			'row_time'     => array( $g['row'], __( 'Show time', 'laminate-tour-dates' ), '.lamtd-row .lamtd-meta__time' ),
			'row_price'    => array( $g['row'], __( 'Price', 'laminate-tour-dates' ), '.lamtd-row .lamtd-meta__price' ),
			'row_days'     => array( $g['row'], __( 'Festival day', 'laminate-tour-dates' ), '.lamtd-row .lamtd-days' ),
			'row_notice'   => array( $g['row'], __( 'Notice (Just added, Rescheduled…)', 'laminate-tour-dates' ), '.lamtd-row .lamtd-nt' ),
			'notice_icon'  => array( $g['row'], __( 'Notice: icon', 'laminate-tour-dates' ), '.lamtd-nt__ic' ),
			'notice_was'   => array( $g['row'], __( 'Notice: old date and venue', 'laminate-tour-dates' ), '.lamtd-row .lamtd-nt__was' ),
			'notice_note'  => array( $g['row'], __( 'Notice: extra line', 'laminate-tour-dates' ), '.lamtd-row .lamtd-nt__note' ),
			'row_glow'     => array( $g['row'], __( 'New dates: glow as they drop in', 'laminate-tour-dates' ), '.lamtd-row .lamtd-row__glow' ),
			'row_lines'    => array( $g['row'], __( 'Cancelled shows: diagonal lines', 'laminate-tour-dates' ), '.lamtd-row.is-cancelled::after' ),
			'row_badge'    => array( $g['row'], __( 'Ticket badge', 'laminate-tour-dates' ), '.lamtd-row .lamtd-badge' ),
			'row_tickets'  => array( $g['row'], __( 'Tickets button', 'laminate-tour-dates' ), '.lamtd-row .lamtd-acts .lamtd-btn' ),
			'row_going'    => array( $g['row'], __( '"I\'m going" button', 'laminate-tour-dates' ), '.lamtd-row .lamtd-going' ),
			'row_calendar' => array( $g['row'], __( 'Add to calendar button', 'laminate-tour-dates' ), '.lamtd-row .lamtd-cal' ),
			'crumbs'       => array( $g['show'], __( 'Breadcrumbs (Tour dates › tour › show)', 'laminate-tour-dates' ), '.lamtd-crumbs' ),
			'show_notice'  => array( $g['show'], __( 'Notice (Just added, Rescheduled…)', 'laminate-tour-dates' ), '.lamtd-single .lamtd-nt' ),
			'show_kicker'  => array( $g['show'], __( 'Tour tag and date line', 'laminate-tour-dates' ), '.lamtd-single .lamtd-kicker' ),
			'show_place'   => array( $g['show'], __( 'City and country', 'laminate-tour-dates' ), '.lamtd-single .lamtd-place' ),
			'show_times'   => array( $g['show'], __( 'Doors, show time and price', 'laminate-tour-dates' ), '.lamtd-single .lamtd-times' ),
			'show_days'    => array( $g['show'], __( 'Festival days', 'laminate-tour-dates' ), '.lamtd-single .lamtd-days--big' ),
			'show_badge'   => array( $g['show'], __( 'Ticket badge', 'laminate-tour-dates' ), '.lamtd-single .lamtd-acts--big .lamtd-badge' ),
			'countdown'    => array( $g['show'], __( 'On-sale countdown', 'laminate-tour-dates' ), '.lamtd-countdown' ),
			'show_going'   => array( $g['show'], __( '"I\'m going" button', 'laminate-tour-dates' ), '.lamtd-sbtns [data-lamtd-going]' ),
			'show_ics'     => array( $g['show'], __( 'Add to calendar button', 'laminate-tour-dates' ), '.lamtd-sbtns .lamtd-sb-ics' ),
			'show_gcal'    => array( $g['show'], __( 'Google Calendar button', 'laminate-tour-dates' ), '.lamtd-sbtns .lamtd-sb-gcal' ),
			'show_share'   => array( $g['show'], __( 'Share button', 'laminate-tour-dates' ), '.lamtd-sbtns [data-lamtd-share]' ),
			'run_title'    => array( $g['show'], __( 'Running order: heading', 'laminate-tour-dates' ), '.lamtd-run .lamtd-gallery__head' ),
			'run_line'     => array( $g['show'], __( 'Running order: dots and line', 'laminate-tour-dates' ), '.lamtd-run__list li::before, .lamtd-run__list li::after' ),
			'run_info'     => array( $g['show'], __( 'Running order: doors and curfew', 'laminate-tour-dates' ), '.lamtd-run__list .is-info' ),
			'run_note'     => array( $g['show'], __( 'Running order: labels (Support, Special guest)', 'laminate-tour-dates' ), '.lamtd-run__note' ),
			'run_soon'     => array( $g['show'], __( 'Running order: "Stage times will be here…" note', 'laminate-tour-dates' ), '.lamtd-run__soon' ),
			'sl_numbers'   => array( $g['past'], __( 'Song numbers', 'laminate-tour-dates' ), '.lamtd-sl__n' ),
			'sl_notes'     => array( $g['past'], __( 'Song notes', 'laminate-tour-dates' ), '.lamtd-sl__note' ),
			'sl_count'     => array( $g['past'], __( 'Number of songs', 'laminate-tour-dates' ), '.lamtd-setlist .lamtd-gallery__n' ),
			'gallery_tabs' => array( $g['past'], __( 'Photo tabs (All, Band, Fans)', 'laminate-tour-dates' ), '.lamtd-gallery__tabs' ),
			'sc_bars'      => array( $g['past'], __( 'Showcase: progress bars', 'laminate-tour-dates' ), '.lamtd-sc__bars' ),
			'sc_count'     => array( $g['past'], __( 'Showcase: photo number (03 / 12)', 'laminate-tour-dates' ), '.lamtd-sc__count' ),
			'sc_arrows'    => array( $g['past'], __( 'Showcase: previous / next arrows', 'laminate-tour-dates' ), '.lamtd-sc__arrow' ),
			'sc_pause'     => array( $g['past'], __( 'Showcase: pause button', 'laminate-tour-dates' ), '.lamtd-sc__pause' ),
			'sc_strip'     => array( $g['past'], __( 'Showcase: thumbnails', 'laminate-tour-dates' ), '.lamtd-sc__strip' ),
			'photo_tags'   => array( $g['past'], __( 'Band / Fan tag on photos', 'laminate-tour-dates' ), '.lamtd-ph-tag' ),
			'photo_credit' => array( $g['past'], __( 'Photo credits', 'laminate-tour-dates' ), '.lamtd-credit' ),
			'photo_ig'     => array( $g['past'], __( 'Photographer Instagram tags', 'laminate-tour-dates' ), '.lamtd-igpill' ),
			'row_setlist'  => array( $g['past'], __( '"Set list" button in the list', 'laminate-tour-dates' ), '.lamtd-row.is-past .lamtd-acts' ),
			'merch_title'  => array( $g['merch'], __( 'Heading', 'laminate-tour-dates' ), '.lamtd-merch__title' ),
			'merch_label'  => array( $g['merch'], __( 'Labels (Tour exclusive, Limited)', 'laminate-tour-dates' ), '.lamtd-merch__label' ),
			'merch_off'    => array( $g['merch'], __( 'Discount tag', 'laminate-tour-dates' ), '.lamtd-merch__off' ),
			'merch_price'  => array( $g['merch'], __( 'Price', 'laminate-tour-dates' ), '.lamtd-merch__price' ),
			'merch_buy'    => array( $g['merch'], __( 'Buy button', 'laminate-tour-dates' ), '.lamtd-merch__buy, .lamtd-merch__btn' ),
		);
		/**
		 * Elements an artist can switch off: key => [ group label, label, CSS selector ].
		 *
		 * @param array $list Elements.
		 */
		return (array) apply_filters( 'lamtd_elements', $list );
	}

	/**
	 * Keys switched off.
	 *
	 * @return string[]
	 */
	public static function off() {
		return array_values( array_intersect( array_map( 'strval', (array) ( null !== self::$draft ? self::$draft : get_option( self::OPTION, array() ) ) ), array_keys( self::all() ) ) );
	}

	/**
	 * Is an element on?
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function on( $key ) {
		return ! in_array( $key, self::off(), true );
	}

	/**
	 * CSS that hides the switched-off elements.
	 *
	 * @param string[]|null $off Keys (defaults to the saved ones).
	 * @return string
	 */
	public static function css( $off = null ) {
		$all = self::all();
		$sel = array();
		foreach ( null === $off ? self::off() : $off as $k ) {
			if ( isset( $all[ $k ] ) ) {
				foreach ( explode( ',', $all[ $k ][2] ) as $one ) {
					$sel[] = '.lamtd ' . trim( $one ) . ', .lamtd' . trim( $one );
				}
			}
		}
		return $sel ? implode( ',', $sel ) . '{display:none!important}' : '';
	}

	/**
	 * Save from the settings form.
	 *
	 * @param array $on Keys left on.
	 */
	public static function save( $on ) {
		$on = array_map( 'sanitize_key', (array) $on );
		update_option( self::OPTION, array_values( array_diff( array_keys( self::all() ), $on ) ), false );
	}

	/**
	 * Settings card.
	 *
	 * @param string $name Field name prefix.
	 */
	public static function fields( $name ) {
		$off    = self::off();
		$groups = array();
		foreach ( self::all() as $k => $e ) {
			$groups[ $e[0] ][ $k ] = $e;
		}
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[elements_form]" value="1">';
		echo '<div class="lamtd-els">';
		foreach ( $groups as $label => $items ) {
			echo '<fieldset class="lamtd-els__group"><legend>' . esc_html( $label ) . '</legend>';
			foreach ( $items as $k => $e ) {
				echo '<label class="lamtd-switch"><input type="checkbox" name="' . esc_attr( $name ) . '[elements_on][]" value="' . esc_attr( $k ) . '" data-lamtd-el="' . esc_attr( $k ) . '" data-sel="' . esc_attr( $e[2] ) . '" ' . checked( ! in_array( $k, $off, true ), true, false ) . '><span class="lamtd-switch__ui" aria-hidden="true"></span> ' . esc_html( $e[1] ) . '</label>';
			}
			echo '</fieldset>';
		}
		echo '</div>';
	}
}
