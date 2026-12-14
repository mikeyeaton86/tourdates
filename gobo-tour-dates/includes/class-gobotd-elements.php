<?php
/**
 * Switch any part of the fan-facing pages on or off.
 *
 * Every element is listed here with the CSS selector that draws it. Switched-off
 * elements are hidden with one small inline stylesheet, so this works the same for
 * the block, the shortcode, Elementor and every theme. Add-ons add their own elements
 * with the gobotd_elements filter.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Element switches.
 */
class GOBOTD_Elements {

	const OPTION = 'gobotd_elements_off';

	/**
	 * Every element: key => [ group, label, selector ].
	 *
	 * @return array
	 */
	public static function all() {
		$g = array(
			'list'  => __( 'Tour list', 'gobo-tour-dates' ),
			'row'   => __( 'Each date in the list', 'gobo-tour-dates' ),
			'show'  => __( 'Show pages', 'gobo-tour-dates' ),
			'past'  => __( 'Past shows', 'gobo-tour-dates' ),
			'merch' => __( 'Merch', 'gobo-tour-dates' ),
		);
		$list = array(
			'tour_buttons'  => array( $g['list'], __( 'Tour buttons (Everything, each tour, Festivals)', 'gobo-tour-dates' ), '.gobotd-chipwrap, .gobotd-chips' ),
			'location'      => array( $g['list'], __( 'Location menu', 'gobo-tour-dates' ), '.gobotd-dd' ),
			'filters'       => array( $g['list'], __( 'Filters button and panel', 'gobo-tour-dates' ), '.gobotd-fx, .gobotd-drawer' ),
			'count'         => array( $g['list'], __( 'Number of dates', 'gobo-tour-dates' ), '.gobotd-count' ),
			'going_prompt'  => array( $g['list'], __( '"I\'m going" banner above the list', 'gobo-tour-dates' ), '.gobotd-nudge' ),
			'passcode'      => array( $g['list'], __( 'Secret show passcode box', 'gobo-tour-dates' ), '.gobotd-code' ),
			'row_month'     => array( $g['row'], __( 'Month', 'gobo-tour-dates' ), '.gobotd-row .gobotd-mon' ),
			'row_weekday'   => array( $g['row'], __( 'Day of the week', 'gobo-tour-dates' ), '.gobotd-row .gobotd-dow' ),
			'row_tag'       => array( $g['row'], __( 'Tour or festival tag', 'gobo-tour-dates' ), '.gobotd-row .gobotd-tag:not(.gobotd-tag--secret)' ),
			'row_place'     => array( $g['row'], __( 'City and country', 'gobo-tour-dates' ), '.gobotd-row .gobotd-meta' ),
			'row_time'      => array( $g['row'], __( 'Show time', 'gobo-tour-dates' ), '.gobotd-row .gobotd-meta__time' ),
			'row_price'     => array( $g['row'], __( 'Price', 'gobo-tour-dates' ), '.gobotd-row .gobotd-meta__price' ),
			'row_days'      => array( $g['row'], __( 'Festival day', 'gobo-tour-dates' ), '.gobotd-row .gobotd-days' ),
			'row_badge'     => array( $g['row'], __( 'Ticket badge', 'gobo-tour-dates' ), '.gobotd-row .gobotd-badge' ),
			'row_tickets'   => array( $g['row'], __( 'Tickets button', 'gobo-tour-dates' ), '.gobotd-row .gobotd-acts .gobotd-btn' ),
			'row_going'     => array( $g['row'], __( '"I\'m going" button', 'gobo-tour-dates' ), '.gobotd-row .gobotd-going' ),
			'row_calendar'  => array( $g['row'], __( 'Add to calendar button', 'gobo-tour-dates' ), '.gobotd-row .gobotd-cal' ),
			'crumbs'        => array( $g['show'], __( 'Breadcrumbs (Tour dates › tour › show)', 'gobo-tour-dates' ), '.gobotd-crumbs' ),
			'show_kicker'   => array( $g['show'], __( 'Tour tag and date line', 'gobo-tour-dates' ), '.gobotd-single .gobotd-kicker' ),
			'show_place'    => array( $g['show'], __( 'City and country', 'gobo-tour-dates' ), '.gobotd-single .gobotd-place' ),
			'show_times'    => array( $g['show'], __( 'Doors, show time and price', 'gobo-tour-dates' ), '.gobotd-single .gobotd-times' ),
			'show_days'     => array( $g['show'], __( 'Festival days', 'gobo-tour-dates' ), '.gobotd-single .gobotd-days--big' ),
			'show_badge'    => array( $g['show'], __( 'Ticket badge', 'gobo-tour-dates' ), '.gobotd-single .gobotd-acts--big .gobotd-badge' ),
			'countdown'     => array( $g['show'], __( 'On-sale countdown', 'gobo-tour-dates' ), '.gobotd-countdown' ),
			'show_going'    => array( $g['show'], __( '"I\'m going" button', 'gobo-tour-dates' ), '.gobotd-sbtns [data-gobotd-going]' ),
			'show_ics'      => array( $g['show'], __( 'Add to calendar button', 'gobo-tour-dates' ), '.gobotd-sbtns .gobotd-sb-ics' ),
			'show_gcal'     => array( $g['show'], __( 'Google Calendar button', 'gobo-tour-dates' ), '.gobotd-sbtns .gobotd-sb-gcal' ),
			'show_share'    => array( $g['show'], __( 'Share button', 'gobo-tour-dates' ), '.gobotd-sbtns [data-gobotd-share]' ),
			'sl_numbers'    => array( $g['past'], __( 'Song numbers', 'gobo-tour-dates' ), '.gobotd-sl__n' ),
			'sl_notes'      => array( $g['past'], __( 'Song notes', 'gobo-tour-dates' ), '.gobotd-sl__note' ),
			'sl_count'      => array( $g['past'], __( 'Number of songs', 'gobo-tour-dates' ), '.gobotd-setlist .gobotd-gallery__n' ),
			'gallery_tabs'  => array( $g['past'], __( 'Photo tabs (All, Band, Fans)', 'gobo-tour-dates' ), '.gobotd-gallery__tabs' ),
			'sc_bars'       => array( $g['past'], __( 'Showcase: progress bars', 'gobo-tour-dates' ), '.gobotd-sc__bars' ),
			'sc_count'      => array( $g['past'], __( 'Showcase: photo number (03 / 12)', 'gobo-tour-dates' ), '.gobotd-sc__count' ),
			'sc_arrows'     => array( $g['past'], __( 'Showcase: previous / next arrows', 'gobo-tour-dates' ), '.gobotd-sc__arrow' ),
			'sc_pause'      => array( $g['past'], __( 'Showcase: pause button', 'gobo-tour-dates' ), '.gobotd-sc__pause' ),
			'sc_strip'      => array( $g['past'], __( 'Showcase: thumbnails', 'gobo-tour-dates' ), '.gobotd-sc__strip' ),
			'photo_tags'    => array( $g['past'], __( 'Band / Fan tag on photos', 'gobo-tour-dates' ), '.gobotd-ph-tag' ),
			'photo_credit'  => array( $g['past'], __( 'Photo credits', 'gobo-tour-dates' ), '.gobotd-credit' ),
			'photo_ig'      => array( $g['past'], __( 'Photographer Instagram tags', 'gobo-tour-dates' ), '.gobotd-igpill' ),
			'row_setlist'   => array( $g['past'], __( '"Set list" button in the list', 'gobo-tour-dates' ), '.gobotd-row.is-past .gobotd-acts' ),
			'merch_title'   => array( $g['merch'], __( 'Heading', 'gobo-tour-dates' ), '.gobotd-merch__title' ),
			'merch_label'   => array( $g['merch'], __( 'Labels (Tour exclusive, Limited)', 'gobo-tour-dates' ), '.gobotd-merch__label' ),
			'merch_off'     => array( $g['merch'], __( 'Discount tag', 'gobo-tour-dates' ), '.gobotd-merch__off' ),
			'merch_price'   => array( $g['merch'], __( 'Price', 'gobo-tour-dates' ), '.gobotd-merch__price' ),
			'merch_buy'     => array( $g['merch'], __( 'Buy button', 'gobo-tour-dates' ), '.gobotd-merch__buy, .gobotd-merch__btn' ),
		);
		/**
		 * Elements an artist can switch off: key => [ group label, label, CSS selector ].
		 *
		 * @param array $list Elements.
		 */
		return (array) apply_filters( 'gobotd_elements', $list );
	}

	/**
	 * Keys switched off.
	 *
	 * @return string[]
	 */
	public static function off() {
		return array_values( array_intersect( array_map( 'strval', (array) get_option( self::OPTION, array() ) ), array_keys( self::all() ) ) );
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
					$sel[] = '.gobotd ' . trim( $one ) . ', .gobotd' . trim( $one );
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
		echo '<div class="gobotd-els">';
		foreach ( $groups as $label => $items ) {
			echo '<fieldset class="gobotd-els__group"><legend>' . esc_html( $label ) . '</legend>';
			foreach ( $items as $k => $e ) {
				echo '<label class="gobotd-switch"><input type="checkbox" name="' . esc_attr( $name ) . '[elements_on][]" value="' . esc_attr( $k ) . '" data-gobotd-el="' . esc_attr( $k ) . '" data-sel="' . esc_attr( $e[2] ) . '" ' . checked( ! in_array( $k, $off, true ), true, false ) . '><span class="gobotd-switch__ui" aria-hidden="true"></span> ' . esc_html( $e[1] ) . '</label>';
			}
			echo '</fieldset>';
		}
		echo '</div>';
	}
}
