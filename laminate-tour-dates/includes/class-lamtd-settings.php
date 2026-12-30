<?php
/**
 * Plugin settings: presets, colours, fonts, badges, filters and branding.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings store and settings screen.
 */
class LAMTD_Settings {

	const OPTION = 'lamtd_settings';

	/**
	 * A saved style being rendered, if any: [ id, data ].
	 *
	 * @var array|null
	 */
	private static $use = null;

	/**
	 * Unsaved changes from the Customize panel, only while its preview is being rendered:
	 * scope ("main" or "style-ID") => look settings.
	 *
	 * @var array
	 */
	private static $draft = array();

	/**
	 * Render with a saved style's look until called again with null.
	 *
	 * @param string|null $id   Style id.
	 * @param array|null  $data Style data.
	 */
	public static function use_style( $id, $data ) {
		self::$use = $id ? array( $id, (array) $data ) : null;
		if ( $id ) {
			LAMTD_Customize::uses( $id );
		}
	}

	/**
	 * Render with unsaved changes, for the Customize panel's preview.
	 *
	 * @param array $draft Scope => look settings, already sanitized.
	 */
	public static function use_draft( $draft ) {
		self::$draft = (array) $draft;
	}

	/**
	 * Style presets. Every value can be overridden in settings.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'stadium'  => array(
				'label'   => __( 'Stadium Pop', 'laminate-tour-dates' ),
				'bg'      => '#0A1033',
				'surface' => '#131B4A',
				'text'    => '#FFFFFF',
				'muted'   => '#A8B3E0',
				'accent'  => '#FFC93C',
				'accent2' => '#4CC9F0',
				'line'    => '#1E2766',
				'grad1'   => '#FF6B6B',
				'grad2'   => '#FFC93C',
				'grad3'   => '#4CC9F0',
				'grad4'   => '#7B3FD6',
			),
			'neon'     => array(
				'label'   => __( 'Neon Arena', 'laminate-tour-dates' ),
				'bg'      => '#0B0A12',
				'surface' => '#16131F',
				'text'    => '#F4F1FF',
				'muted'   => '#A9A2C0',
				'accent'  => '#FF3D8B',
				'accent2' => '#22D3EE',
				'line'    => '#2A2638',
				'grad1'   => '#FF3D8B',
				'grad2'   => '#6D3BF5',
				'grad3'   => '#22D3EE',
				'grad4'   => '#22D3EE',
			),
			'velvet'   => array(
				'label'   => __( 'Velvet Playbill', 'laminate-tour-dates' ),
				'bg'      => '#2A0E14',
				'surface' => '#3A161E',
				'text'    => '#F6EBDD',
				'muted'   => '#CDB79E',
				'accent'  => '#D9B26A',
				'accent2' => '#F6EBDD',
				'line'    => '#52232C',
				'grad1'   => '#8C6A2E',
				'grad2'   => '#D9B26A',
				'grad3'   => '#F6EBDD',
				'grad4'   => '#8C6A2E',
			),
			'poster'   => array(
				'label'   => __( 'Gig Poster', 'laminate-tour-dates' ),
				'bg'      => '#F2EDE2',
				'surface' => '#FFFFFF',
				'text'    => '#111111',
				'muted'   => '#5A5650',
				'accent'  => '#E4322B',
				'accent2' => '#1F4BD8',
				'line'    => '#D8D1C2',
				'grad1'   => '#E4322B',
				'grad2'   => '#E4322B',
				'grad3'   => '#1F4BD8',
				'grad4'   => '#1F4BD8',
				'extra'   => array(
					'btn_bg'   => '#DC2B24',
					'btn_text' => '#FFFFFF',
				),
			),
			'daybreak' => array(
				'label'   => __( 'Daybreak', 'laminate-tour-dates' ),
				'bg'      => '#FFF8F3',
				'surface' => '#FFFFFF',
				'text'    => '#2B2233',
				'muted'   => '#7A6E80',
				'accent'  => '#F07A5A',
				'accent2' => '#9C7BE0',
				'line'    => '#F0E2DA',
				'grad1'   => '#FFB38A',
				'grad2'   => '#F59AB5',
				'grad3'   => '#B9A2F0',
				'grad4'   => '#B9A2F0',
				'extra'   => array(
					'btn_text' => '#2B2233',
				),
			),
			'acid'     => array(
				'label'   => __( 'Acid Rave', 'laminate-tour-dates' ),
				'bg'      => '#0D0D0D',
				'surface' => '#171717',
				'text'    => '#F2F2F2',
				'muted'   => '#9A9A9A',
				'accent'  => '#C6FF00',
				'accent2' => '#FF2E93',
				'line'    => '#2A2A2A',
				'grad1'   => '#C6FF00',
				'grad2'   => '#00F0FF',
				'grad3'   => '#FF2E93',
				'grad4'   => '#C6FF00',
				'extra'   => array(
					'fest'      => '#00F0FF',
					'fest_text' => '#0D0D0D',
					'st_pre'    => '#FF2E93',
					'secret'    => '#00F0FF',
				),
			),
			'sunset'   => array(
				'label'   => __( 'Sunset Strip', 'laminate-tour-dates' ),
				'bg'      => '#1A0B2E',
				'surface' => '#26113F',
				'text'    => '#FFF1E6',
				'muted'   => '#C9A9D6',
				'accent'  => '#FF7A18',
				'accent2' => '#FF3CAC',
				'line'    => '#3A1D5C',
				'grad1'   => '#FFB300',
				'grad2'   => '#FF7A18',
				'grad3'   => '#FF3CAC',
				'grad4'   => '#784BA0',
				'extra'   => array(
					'fest'      => '#FFB300',
					'fest_text' => '#1A0B2E',
					'st_pre'    => '#FF3CAC',
				),
			),
			'riso'     => array(
				'label'   => __( 'Riso Pink', 'laminate-tour-dates' ),
				'bg'      => '#FFE3EC',
				'surface' => '#FFF4F7',
				'text'    => '#1B1464',
				'muted'   => '#5B4F8F',
				'accent'  => '#E8175D',
				'accent2' => '#1B1464',
				'line'    => '#F5BFD2',
				'grad1'   => '#E8175D',
				'grad2'   => '#FF8A3D',
				'grad3'   => '#1B1464',
				'grad4'   => '#1B1464',
				'extra'   => array(
					'btn_bg'    => '#E3155A',
					'btn_text'  => '#FFFFFF',
					'chip_bg'   => '#1B1464',
					'chip_text' => '#FFFFFF',
					'fest'      => '#1B1464',
					'fest_text' => '#FFFFFF',
					'st_near'   => '#FF8A3D',
					'st_fill'   => '#FF8A3D',
					'st_stamp'  => '#E8175D',
					'sale'      => '#E8175D',
				),
			),
			'electric' => array(
				'label'   => __( 'Electric Blue', 'laminate-tour-dates' ),
				'bg'      => '#1530FF',
				'surface' => '#2340FF',
				'text'    => '#FFFFFF',
				'muted'   => '#C7CEFF',
				'accent'  => '#FFE600',
				'accent2' => '#FF5C5C',
				'line'    => '#3A52FF',
				'grad1'   => '#FFE600',
				'grad2'   => '#FFFFFF',
				'grad3'   => '#FF5C5C',
				'grad4'   => '#FFE600',
				'extra'   => array(
					'fest'      => '#7CFFB2',
					'fest_text' => '#0A1A8C',
					'st_pre'    => '#FFFFFF',
					'st_near'   => '#FFFFFF',
					'st_fill'   => '#FFFFFF',
					'st_stamp'  => '#FFE600',
					'secret'    => '#FFE600',
					'merch_bg'  => '#FFFFFF',
				),
			),
			'blackout' => array(
				'label'   => __( 'Blackout Red', 'laminate-tour-dates' ),
				'bg'      => '#000000',
				'surface' => '#0E0E0E',
				'text'    => '#FFFFFF',
				'muted'   => '#8C8C8C',
				'accent'  => '#FF2D2D',
				'accent2' => '#FFFFFF',
				'line'    => '#262626',
				'grad1'   => '#FF2D2D',
				'grad2'   => '#FF2D2D',
				'grad3'   => '#FFFFFF',
				'grad4'   => '#FFFFFF',
				'extra'   => array(
					'fest'      => '#FFFFFF',
					'fest_text' => '#000000',
					'st_pre'    => '#FFFFFF',
					'st_near'   => '#FF2D2D',
					'st_fill'   => '#FF2D2D',
					'st_stamp'  => '#FF2D2D',
					'secret'    => '#FFFFFF',
					'sale'      => '#FF2D2D',
				),
			),
		);
	}

	/**
	 * Filters fans can use. Pro-only filters are not part of Lite.
	 *
	 * @return array
	 */
	public static function filter_list() {
		return array(
			'location' => __( 'Location', 'laminate-tour-dates' ),
			'month'    => __( 'Month', 'laminate-tour-dates' ),
			'status'   => __( 'Tickets', 'laminate-tour-dates' ),
			'type'     => __( 'Show type', 'laminate-tour-dates' ),
			'size'     => __( 'Venue size', 'laminate-tour-dates' ),
			'access'   => __( 'Accessibility', 'laminate-tour-dates' ),
			'age'      => __( 'Age', 'laminate-tour-dates' ),
			'price'    => __( 'Price', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Sections of a show page, in their default order. Add-ons add theirs with the
	 * lamtd_section_list filter (see section_insert()).
	 *
	 * @return array id => label.
	 */
	public static function section_list() {
		$list = array(
			'tickets'  => __( 'Tickets and on-sale countdown', 'laminate-tour-dates' ),
			'buttons'  => __( 'I\'m going, calendar and share buttons', 'laminate-tour-dates' ),
			'facts'    => __( 'Accessibility and age', 'laminate-tour-dates' ),
			'photos'   => __( 'Photos from the band (past shows)', 'laminate-tour-dates' ),
			'running'  => __( 'Running order: support acts and stage times', 'laminate-tour-dates' ),
			'setlist'  => __( 'Set list (past shows)', 'laminate-tour-dates' ),
			'playlist' => __( 'Playlist link (past shows)', 'laminate-tour-dates' ),
			'venue'    => __( 'Getting there: the venue and directions (upcoming shows)', 'laminate-tour-dates' ),
			'media'    => __( 'Photos and video from the band (upcoming shows)', 'laminate-tour-dates' ),
		);
		/**
		 * Filters the sections an artist can order and switch off on show pages.
		 *
		 * @param array $list id => label, in default order.
		 */
		return apply_filters( 'lamtd_section_list', $list );
	}

	/**
	 * Put sections into a list before another one (or at the end).
	 *
	 * @param array  $items  id => label.
	 * @param array  $add    id => label to add.
	 * @param string $before Id to go before; '' for the end.
	 * @return array
	 */
	public static function section_insert( $items, $add, $before = '' ) {
		$at = $before ? array_search( $before, array_keys( $items ), true ) : false;
		if ( false === $at ) {
			return array_merge( $items, $add );
		}
		return array_merge( array_slice( $items, 0, $at, true ), $add, array_slice( $items, $at, null, true ) );
	}

	/**
	 * Show page sections in the artist's order, without the ones switched off.
	 *
	 * @param bool $past For a past show, which can have an order of its own.
	 * @param bool $off  Include the ones switched off.
	 * @return array ids.
	 */
	public static function section_order( $past = false, $off = false ) {
		$set    = self::get();
		$layout = LAMTD_Layout::get();
		$own    = $past && null !== $layout['past'];
		$mine   = LAMTD_Layout::arrange( $own ? $layout['past'] : $set['sections'], array_keys( self::section_list() ) );
		return $off ? $mine : array_values( array_diff( $mine, (array) ( $own ? $layout['past_off'] : $set['sections_off'] ) ) );
	}

	/**
	 * Put some entries of a list in a new order, leaving the others where they are.
	 *
	 * @param array $full  Whole list.
	 * @param array $order New order of some of its entries.
	 * @return array
	 */
	public static function merge_order( $full, $order ) {
		$order = array_values( array_intersect( $order, $full ) );
		$i     = 0;
		foreach ( $full as $k => $id ) {
			if ( in_array( $id, $order, true ) ) {
				$full[ $k ] = $order[ $i ];
				++$i;
			}
		}
		return array_values( $full );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'artist'         => get_bloginfo( 'name' ),
			'preset'         => 'stadium',
			'colors'         => array(),
			'font_head'      => '',
			'font_body'      => '',
			'font_btn'       => '',
			'font_files'     => array(),
			'style'          => array(),
			'google_fonts'   => 0,
			'soldout'        => 'stamp',
			'passcode'       => '',
			'going'          => 1,
			'going_list'     => 1,
			'going_prompt'   => 1,
			'going_text'     => '',
			'card_photo'     => 0,
			'card_photo_use' => 'fallback',
			'filters'        => array_keys( self::filter_list() ),
			'currency'       => '£',
			'badge'          => 0,
			'share_mark'     => 0,
			'merch_discount' => 'percent',
			'play_label'     => '',
			'photos_title'   => '',
			'media'          => '',
			'media_auto'     => 1,
			'video'          => '',
			'play_pos'       => 'before',
			'running_title'  => '',
			'running_show'   => 'now',
			'running_times'  => 'now',
			'running_past'   => 'keep',
			'notice_words'   => array(),
			'sections'       => array(),
			'sections_off'   => array(),
			'list_page'      => 0,
			'customize'      => 1,
			'tix_title'      => '',
			'tix_custom'     => array(),
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$all   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		if ( isset( self::$draft['main'] ) ) {
			$all = array_merge( $all, self::$draft['main'] );
		}
		if ( self::$use ) {
			$all = array_merge( $all, self::$use[1] );
			if ( isset( self::$draft[ 'style-' . self::$use[0] ] ) ) {
				$all = array_merge( $all, self::$draft[ 'style-' . self::$use[0] ] );
			}
		}
		return $all;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Every colour a user can change, grouped for the settings screen.
	 * Keys map to CSS variables: bg => --lamtd-bg, btn_bg => --lamtd-btn-bg.
	 *
	 * @return array group label => [ key => label ].
	 */
	public static function color_groups() {
		return array(
			__( 'Page', 'laminate-tour-dates' )          => array(
				'bg'      => __( 'Background', 'laminate-tour-dates' ),
				'surface' => __( 'Panels and menus', 'laminate-tour-dates' ),
				'text'    => __( 'Text', 'laminate-tour-dates' ),
				'muted'   => __( 'Quiet text', 'laminate-tour-dates' ),
				'line'    => __( 'Lines and borders', 'laminate-tour-dates' ),
				'accent'  => __( 'Highlights (months, links)', 'laminate-tour-dates' ),
				'accent2' => __( 'Focus ring', 'laminate-tour-dates' ),
				'date'    => __( 'Written-out dates', 'laminate-tour-dates' ),
			),
			__( 'Buttons', 'laminate-tour-dates' )       => array(
				'btn_bg'       => __( 'Main button', 'laminate-tour-dates' ),
				'btn_text'     => __( 'Main button text', 'laminate-tour-dates' ),
				'btn_line_bg'  => __( 'Second button fill', 'laminate-tour-dates' ),
				'btn_line_txt' => __( 'Second button text', 'laminate-tour-dates' ),
				'grad1'        => __( 'Gradient colour 1', 'laminate-tour-dates' ),
				'grad2'        => __( 'Gradient colour 2', 'laminate-tour-dates' ),
				'grad3'        => __( 'Gradient colour 3', 'laminate-tour-dates' ),
				'grad4'        => __( 'Gradient colour 4', 'laminate-tour-dates' ),
				'chip_bg'      => __( 'Selected tour button', 'laminate-tour-dates' ),
				'chip_text'    => __( 'Selected tour button text', 'laminate-tour-dates' ),
			),
			__( 'Ticket badges', 'laminate-tour-dates' ) => array(
				'st_on'        => __( 'On sale', 'laminate-tour-dates' ),
				'st_pre'       => __( 'Pre-sale', 'laminate-tour-dates' ),
				'st_soon'      => __( 'Coming soon', 'laminate-tour-dates' ),
				'st_near'      => __( 'Nearly sold out', 'laminate-tour-dates' ),
				'st_fill'      => __( '% left bar fill', 'laminate-tour-dates' ),
				'st_out'       => __( 'Sold out (quiet badge)', 'laminate-tour-dates' ),
				'st_stamp'     => __( 'Sold out stamp', 'laminate-tour-dates' ),
				'st_cancelled' => __( 'Cancelled', 'laminate-tour-dates' ),
			),
			__( 'Notices', 'laminate-tour-dates' )       => array(
				'nt_new'    => __( 'News and extra shows', 'laminate-tour-dates' ),
				'nt_change' => __( 'Changes (postponed, rescheduled, new venue)', 'laminate-tour-dates' ),
				'nt_moment' => __( 'Special moments', 'laminate-tour-dates' ),
				'nt_text'   => __( 'Notice text', 'laminate-tour-dates' ),
				'nt_on'     => __( 'Icon, and text on tags', 'laminate-tour-dates' ),
				'nt_note'   => __( 'Old date, old venue and extra line', 'laminate-tour-dates' ),
				'nt_lines'  => __( 'Diagonal lines on cancelled shows', 'laminate-tour-dates' ),
				'nt_glow'   => __( 'Glow around a new date as it drops in', 'laminate-tour-dates' ),
			),
			__( 'Festivals, merch and extras', 'laminate-tour-dates' ) => array(
				'fest'      => __( 'Festival colour', 'laminate-tour-dates' ),
				'fest_text' => __( 'Text on "We play" day', 'laminate-tour-dates' ),
				'secret'    => __( 'Secret shows', 'laminate-tour-dates' ),
				'merch_bg'  => __( 'Merch photo background', 'laminate-tour-dates' ),
				'sale'      => __( 'Merch discount tag', 'laminate-tour-dates' ),
				'sale_text' => __( 'Merch discount tag text', 'laminate-tour-dates' ),
			),
			__( 'Ticket outlets menu', 'laminate-tour-dates' ) => array(
				'tix_bg'    => __( 'Menu background', 'laminate-tour-dates' ),
				'tix_text'  => __( 'Menu text', 'laminate-tour-dates' ),
				'tix_row'   => __( 'Outlet row', 'laminate-tour-dates' ),
				'tix_hover' => __( 'Outlet row on hover', 'laminate-tour-dates' ),
				'tix_mark'  => __( 'Outlet badges (Match my style)', 'laminate-tour-dates' ),
				'tix_buy'   => __( '"Buy" label', 'laminate-tour-dates' ),
			),
			__( 'Running order', 'laminate-tour-dates' ) => array(
				'run_line' => __( 'Dots and line', 'laminate-tour-dates' ),
				'run_time' => __( 'Times', 'laminate-tour-dates' ),
				'run_name' => __( 'Acts', 'laminate-tour-dates' ),
				'run_info' => __( 'Doors and curfew', 'laminate-tour-dates' ),
				'run_note' => __( 'Labels (Support, Special guest)', 'laminate-tour-dates' ),
			),
			__( 'Upcoming show pages', 'laminate-tour-dates' ) => array(
				'hero_text' => __( 'Words on the big photo', 'laminate-tour-dates' ),
				'hero_fade' => __( 'Fade behind the words', 'laminate-tour-dates' ),
				'card_bg'   => __( 'Ticket card', 'laminate-tour-dates' ),
			),
		);
	}

	/**
	 * Button and type options with their choices.
	 *
	 * @return array key => [ label, choices ].
	 */
	public static function style_options() {
		return array(
			'date_fmt'     => array(
				__( 'Date format', 'laminate-tour-dates' ),
				LAMTD_Dates::choices(),
			),
			'date_sep'     => array(
				__( 'Between the numbers', 'laminate-tour-dates' ),
				array(
					'dot'   => __( 'Dots: 29.09.26', 'laminate-tour-dates' ),
					'slash' => __( 'Slashes: 29/09/26', 'laminate-tour-dates' ),
					'dash'  => __( 'Dashes: 29-09-26', 'laminate-tour-dates' ),
					'space' => __( 'Spaces: 29 09 26', 'laminate-tour-dates' ),
				),
			),
			'date_layout'  => array(
				__( 'Date layout in the tour list', 'laminate-tour-dates' ),
				array(
					'auto'     => __( 'Automatic: stacked for the standard format, written out for the others', 'laminate-tour-dates' ),
					'stack'    => __( 'Stacked: month, big day, weekday', 'laminate-tour-dates' ),
					'stack_dm' => __( 'Stacked: big day, month, weekday', 'laminate-tour-dates' ),
					'line'     => __( 'Written out above the venue', 'laminate-tour-dates' ),
					'col'      => __( 'Written out in its own column', 'laminate-tour-dates' ),
				),
			),
			'date_dow'     => array(
				__( 'Weekday', 'laminate-tour-dates' ),
				array(
					'auto'  => __( 'Automatic: short in the list, full on show pages', 'laminate-tour-dates' ),
					'short' => __( 'Short: Tue', 'laminate-tour-dates' ),
					'full'  => __( 'Full: Tuesday', 'laminate-tour-dates' ),
					'off'   => __( 'Hide', 'laminate-tour-dates' ),
				),
			),
			'date_year'    => array(
				__( 'Year in the tour list', 'laminate-tour-dates' ),
				array(
					'auto' => __( 'Automatic: only when the date is written out', 'laminate-tour-dates' ),
					'on'   => __( 'Show', 'laminate-tour-dates' ),
					'off'  => __( 'Hide', 'laminate-tour-dates' ),
				),
			),
			'date_case'    => array(
				__( 'Date letters', 'laminate-tour-dates' ),
				array(
					'none'  => __( 'As written', 'laminate-tour-dates' ),
					'upper' => __( 'CAPITALS', 'laminate-tour-dates' ),
					'lower' => __( 'lower case', 'laminate-tour-dates' ),
				),
			),
			'tix_look'     => array(
				__( 'With several sellers', 'laminate-tour-dates' ),
				array(
					'reveal' => __( 'Opens out into a menu of outlets', 'laminate-tour-dates' ),
					'popup'  => __( 'Opens a pop-up in the middle of the screen', 'laminate-tour-dates' ),
					'off'    => __( 'Off: go straight to the main ticket link', 'laminate-tour-dates' ),
				),
			),
			'tix_phone'    => array(
				__( 'On phones', 'laminate-tour-dates' ),
				array(
					'sheet' => __( 'Slide-up sheet from the bottom', 'laminate-tour-dates' ),
					'popup' => __( 'Pop-up in the middle of the screen', 'laminate-tour-dates' ),
					'off'   => __( 'Off: go straight to the main ticket link', 'laminate-tour-dates' ),
				),
			),
			'tix_logos'    => array(
				__( 'Outlet badges', 'laminate-tour-dates' ),
				array(
					'brand' => __( 'Each outlet\'s colour', 'laminate-tour-dates' ),
					'theme' => __( 'Match my style', 'laminate-tour-dates' ),
					'off'   => __( 'Off: names only', 'laminate-tour-dates' ),
				),
			),
			'tix_head'     => array(
				__( 'Menu heading', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'Show', 'laminate-tour-dates' ),
					'off' => __( 'Hide', 'laminate-tour-dates' ),
				),
			),
			'tix_notes'    => array(
				__( 'Outlet notes (e.g. "Resale", "VIP")', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'Show', 'laminate-tour-dates' ),
					'off' => __( 'Hide', 'laminate-tour-dates' ),
				),
			),
			'tix_hint'     => array(
				__( 'Sellers on the button', 'laminate-tour-dates' ),
				array(
					'stack'   => __( 'Stacked button with a little arrow', 'laminate-tour-dates' ),
					'chevron' => __( 'Little arrow only', 'laminate-tour-dates' ),
					'count'   => __( 'Number of outlets', 'laminate-tour-dates' ),
					'off'     => __( 'Off: looks like a normal button', 'laminate-tour-dates' ),
				),
			),
			'tix_anim'     => array(
				__( 'Outlet menu animation', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'Button grows into the menu', 'laminate-tour-dates' ),
					'off' => __( 'Off: just appear', 'laminate-tour-dates' ),
				),
			),
			'btn_shape'    => array(
				__( 'Button shape', 'laminate-tour-dates' ),
				array(
					'pill'    => __( 'Pill', 'laminate-tour-dates' ),
					'rounded' => __( 'Rounded', 'laminate-tour-dates' ),
					'square'  => __( 'Square', 'laminate-tour-dates' ),
				),
			),
			'btn_fill'     => array(
				__( 'Main button fill', 'laminate-tour-dates' ),
				array(
					'solid'    => __( 'Solid colour', 'laminate-tour-dates' ),
					'gradient' => __( 'Gradient', 'laminate-tour-dates' ),
				),
			),
			'grad_count'   => array(
				__( 'Gradient colours', 'laminate-tour-dates' ),
				array(
					'2' => __( '2 colours', 'laminate-tour-dates' ),
					'3' => __( '3 colours', 'laminate-tour-dates' ),
					'4' => __( '4 colours', 'laminate-tour-dates' ),
				),
			),
			'scroll_fade'  => array(
				__( 'Fade dates while scrolling', 'laminate-tour-dates' ),
				array(
					'mobile' => __( 'On phones and tablets', 'laminate-tour-dates' ),
					'always' => __( 'On all screens', 'laminate-tour-dates' ),
					'off'    => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'left_line'    => array(
				__( '% left marker line', 'laminate-tour-dates' ),
				array(
					'rainbow' => __( 'Animated gradient', 'laminate-tour-dates' ),
					'solid'   => __( 'Plain flicker', 'laminate-tour-dates' ),
					'off'     => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'left_anim'    => array(
				__( '% left fill animation', 'laminate-tour-dates' ),
				array(
					'view' => __( 'Fill up when it comes into view', 'laminate-tour-dates' ),
					'off'  => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'notice_look'  => array(
				__( 'Notice style', 'laminate-tour-dates' ),
				array(
					'line' => __( 'Icon and words above the venue', 'laminate-tour-dates' ),
					'wash' => __( 'The same, with a soft glow of colour across the date', 'laminate-tour-dates' ),
					'tag'  => __( 'Solid tag', 'laminate-tour-dates' ),
				),
			),
			'show_look'    => array(
				__( 'Layout of upcoming show pages', 'laminate-tour-dates' ),
				LAMTD_Showpage::looks(),
			),
			'hero_h'       => array(
				__( 'Height of the big picture', 'laminate-tour-dates' ),
				array(
					'tall'  => __( 'Tall', 'laminate-tour-dates' ),
					'short' => __( 'Short', 'laminate-tour-dates' ),
				),
			),
			'arrive'       => array(
				__( 'New dates drop into the list', 'laminate-tour-dates' ),
				array(
					'once'   => __( 'The first time each fan sees them', 'laminate-tour-dates' ),
					'always' => __( 'On every visit', 'laminate-tour-dates' ),
					'off'    => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'notice_write' => array(
				__( 'Notices write themselves on', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'On, as each date comes into view', 'laminate-tour-dates' ),
					'off' => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'gallery'      => array(
				__( 'Past show photos', 'laminate-tour-dates' ),
				array(
					'showcase' => __( 'Showcase: a big cinematic slideshow with thumbnails', 'laminate-tour-dates' ),
					'flow'     => __( 'Natural rows, every photo keeps its shape', 'laminate-tour-dates' ),
					'mosaic'   => __( 'Mosaic, first photo large', 'laminate-tour-dates' ),
					'grid'     => __( 'Even grid', 'laminate-tour-dates' ),
					'slider'   => __( 'Swipeable strip', 'laminate-tour-dates' ),
				),
			),
			'sc_auto'      => array(
				__( 'Showcase: plays by itself', 'laminate-tour-dates' ),
				array(
					'on'   => __( 'On, a new photo every 6 seconds', 'laminate-tour-dates' ),
					'slow' => __( 'Slow, every 10 seconds', 'laminate-tour-dates' ),
					'off'  => __( 'Off: fans move through the photos', 'laminate-tour-dates' ),
				),
			),
			'sc_fx'        => array(
				__( 'Showcase: change between photos', 'laminate-tour-dates' ),
				array(
					'wipe'  => __( 'Wipe: the next photo sweeps across', 'laminate-tour-dates' ),
					'slide' => __( 'Slide: photos glide past', 'laminate-tour-dates' ),
					'fade'  => __( 'Dissolve', 'laminate-tour-dates' ),
				),
			),
			'sc_zoom'      => array(
				__( 'Showcase: slow zoom on each photo', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'On', 'laminate-tour-dates' ),
					'off' => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'sc_crop'      => array(
				__( 'Showcase: upright photos', 'laminate-tour-dates' ),
				array(
					'fill' => __( 'Full width: fill the frame, cropped around the part you choose', 'laminate-tour-dates' ),
					'blur' => __( 'Whole photo over a soft blur of itself', 'laminate-tour-dates' ),
				),
			),
			'play_in'      => array(
				__( 'Pages play in', 'laminate-tour-dates' ),
				array(
					'on'  => __( 'On: dates, songs and photos fade up as they appear', 'laminate-tour-dates' ),
					'off' => __( 'Off', 'laminate-tour-dates' ),
				),
			),
			'ig_look'      => array(
				__( 'Photographer Instagram tags', 'laminate-tour-dates' ),
				array(
					'theme' => __( 'Match my style (colours, font and button shape)', 'laminate-tour-dates' ),
					'glass' => __( 'Frosted glass', 'laminate-tour-dates' ),
					'brand' => __( 'Instagram colours', 'laminate-tour-dates' ),
				),
			),
			'merch_buy'    => array(
				__( 'Merch Buy button', 'laminate-tour-dates' ),
				array(
					'photo' => __( 'On the photo', 'laminate-tour-dates' ),
					'below' => __( 'Under the price', 'laminate-tour-dates' ),
				),
			),
			'merch_cutout' => array(
				__( 'Merch photo backgrounds', 'laminate-tour-dates' ),
				array(
					'auto' => __( 'Match them all to my merch colour', 'laminate-tour-dates' ),
					'off'  => __( 'Show photos as they are', 'laminate-tour-dates' ),
				),
			),
			'btn_line'     => array(
				__( 'Second button style', 'laminate-tour-dates' ),
				array(
					'gradient' => __( 'Gradient outline', 'laminate-tour-dates' ),
					'solid'    => __( 'Plain outline', 'laminate-tour-dates' ),
					'filled'   => __( 'Filled', 'laminate-tour-dates' ),
				),
			),
			'btn_size'     => array(
				__( 'Button size', 'laminate-tour-dates' ),
				array(
					's' => __( 'Small', 'laminate-tour-dates' ),
					'm' => __( 'Medium', 'laminate-tour-dates' ),
					'l' => __( 'Large', 'laminate-tour-dates' ),
				),
			),
			'btn_width'    => array(
				__( 'Button width', 'laminate-tour-dates' ),
				array(
					'equal' => __( 'All the same width', 'laminate-tour-dates' ),
					'auto'  => __( 'Fit the text', 'laminate-tour-dates' ),
				),
			),
			'btn_case'     => array(
				__( 'Button text', 'laminate-tour-dates' ),
				array(
					'none'  => __( 'As written', 'laminate-tour-dates' ),
					'upper' => __( 'CAPITALS', 'laminate-tour-dates' ),
				),
			),
			'btn_weight'   => array(
				__( 'Button text weight', 'laminate-tour-dates' ),
				array(
					'500' => __( 'Regular', 'laminate-tour-dates' ),
					'600' => __( 'Semibold', 'laminate-tour-dates' ),
					'700' => __( 'Bold', 'laminate-tour-dates' ),
					'800' => __( 'Extra bold', 'laminate-tour-dates' ),
				),
			),
			'btn_hover'    => array(
				__( 'Hover effect', 'laminate-tour-dates' ),
				array(
					'lift' => __( 'Lift and shine', 'laminate-tour-dates' ),
					'glow' => __( 'Glow', 'laminate-tour-dates' ),
					'none' => __( 'None', 'laminate-tour-dates' ),
				),
			),
			'badge_fill'   => array(
				__( 'Badge style', 'laminate-tour-dates' ),
				array(
					'outline' => __( 'Outline', 'laminate-tour-dates' ),
					'filled'  => __( 'Filled', 'laminate-tour-dates' ),
				),
			),
			'radius'       => array(
				__( 'Corners', 'laminate-tour-dates' ),
				array(
					'round' => __( 'Round', 'laminate-tour-dates' ),
					'soft'  => __( 'Soft', 'laminate-tour-dates' ),
					'sharp' => __( 'Sharp', 'laminate-tour-dates' ),
				),
			),
			'head_case'    => array(
				__( 'Headlines', 'laminate-tour-dates' ),
				array(
					'none'  => __( 'As written', 'laminate-tour-dates' ),
					'upper' => __( 'CAPITALS', 'laminate-tour-dates' ),
				),
			),
			'head_weight'  => array(
				__( 'Headline weight', 'laminate-tour-dates' ),
				array(
					'400' => __( 'Regular', 'laminate-tour-dates' ),
					'600' => __( 'Semibold', 'laminate-tour-dates' ),
					'700' => __( 'Bold', 'laminate-tour-dates' ),
					'800' => __( 'Extra bold', 'laminate-tour-dates' ),
					'900' => __( 'Black', 'laminate-tour-dates' ),
				),
			),
			'tracking'     => array(
				__( 'Headline spacing', 'laminate-tour-dates' ),
				array(
					'tight'  => __( 'Tight', 'laminate-tour-dates' ),
					'normal' => __( 'Normal', 'laminate-tour-dates' ),
					'wide'   => __( 'Wide', 'laminate-tour-dates' ),
				),
			),
		);
	}

	/**
	 * Default style options.
	 *
	 * @return array
	 */
	public static function style_defaults() {
		return array(
			'btn_shape'    => 'pill',
			'date_fmt'     => 'std',
			'date_custom'  => '',
			'date_sep'     => 'dot',
			'date_layout'  => 'auto',
			'date_dow'     => 'auto',
			'date_year'    => 'auto',
			'date_case'    => 'none',
			'btn_fill'     => 'solid',
			'tix_look'     => 'reveal',
			'tix_phone'    => 'sheet',
			'tix_logos'    => 'brand',
			'tix_head'     => 'on',
			'tix_notes'    => 'on',
			'tix_hint'     => 'stack',
			'tix_anim'     => 'on',
			'grad_count'   => '4',
			'grad_angle'   => 120,
			'scroll_fade'  => 'mobile',
			'left_line'    => 'rainbow',
			'left_anim'    => 'view',
			'notice_look'  => 'line',
			'arrive'       => 'once',
			'notice_write' => 'on',
			'gallery'      => 'showcase',
			'sc_auto'      => 'on',
			'sc_fx'        => 'wipe',
			'sc_zoom'      => 'on',
			'sc_crop'      => 'fill',
			'ig_look'      => 'theme',
			'show_look'    => 'photo',
			'hero_h'       => 'tall',
			'play_in'      => 'on',
			'merch_buy'    => 'photo',
			'merch_cutout' => 'auto',
			'btn_line'     => 'gradient',
			'btn_size'     => 'm',
			'btn_width'    => 'equal',
			'btn_case'     => 'none',
			'btn_weight'   => '700',
			'btn_hover'    => 'lift',
			'badge_fill'   => 'outline',
			'radius'       => 'round',
			'head_case'    => 'none',
			'head_weight'  => '700',
			'tracking'     => 'tight',
			'size_venue'   => 22,
			'size_date'    => 34,
			'size_dtext'   => 17,
			'size_body'    => 15,
			'size_notice'  => 14,
			'lines_pct'    => 30,
		);
	}

	/**
	 * Final colours: preset, derived defaults, then the user's overrides.
	 *
	 * @param string|null $preset    Preset key, or null for the saved one.
	 * @param array|null  $overrides Colour overrides, or null for the saved ones.
	 * @return array key => hex.
	 */
	public static function palette( $preset = null, $overrides = null ) {
		$s         = self::get();
		$presets   = self::presets();
		$preset    = null === $preset ? $s['preset'] : $preset;
		$overrides = null === $overrides ? (array) $s['colors'] : $overrides;
		$p         = isset( $presets[ $preset ] ) ? $presets[ $preset ] : $presets['stadium'];
		$base      = array(
			'bg'           => $p['bg'],
			'surface'      => $p['surface'],
			'text'         => $p['text'],
			'muted'        => $p['muted'],
			'line'         => $p['line'],
			'accent'       => $p['accent'],
			'accent2'      => $p['accent2'],
			'date'         => $p['accent'],
			'btn_bg'       => $p['accent'],
			'btn_text'     => $p['bg'],
			'btn_line_bg'  => $p['bg'],
			'btn_line_txt' => $p['text'],
			'grad1'        => $p['grad1'],
			'grad2'        => $p['grad2'],
			'grad3'        => $p['grad3'],
			'grad4'        => $p['grad4'],
			'chip_bg'      => $p['text'],
			'chip_text'    => $p['bg'],
			'st_on'        => $p['accent'],
			'st_pre'       => '#9D6BF0',
			'st_soon'      => $p['muted'],
			'st_near'      => $p['accent2'],
			'st_fill'      => $p['accent2'],
			'st_out'       => $p['muted'],
			'st_stamp'     => '#FF6B6B',
			'st_cancelled' => '#FF6B6B',
			'nt_new'       => $p['accent'],
			'nt_change'    => self::is_light( $p['bg'] ) ? '#B4500B' : '#FF9F43',
			'nt_moment'    => $p['accent2'],
			'nt_text'      => $p['text'],
			'nt_on'        => $p['bg'],
			'nt_note'      => $p['muted'],
			'nt_lines'     => '#FF6B6B',
			'nt_glow'      => self::is_light( $p['bg'] ) ? '#1F9D55' : '#7AE582',
			'fest'         => '#7AE582',
			'fest_text'    => '#0A1033',
			'secret'       => '#C9A8FF',
			'merch_bg'     => $p['surface'],
			'sale'         => '#FF6B6B',
			'sale_text'    => '#FFFFFF',
			'tix_bg'       => $p['surface'],
			'tix_text'     => $p['text'],
			'tix_row'      => $p['bg'],
			'tix_hover'    => $p['line'],
			'tix_mark'     => $p['accent'],
			'tix_buy'      => $p['accent'],
			'run_line'     => $p['accent'],
			'run_time'     => $p['muted'],
			'run_name'     => $p['text'],
			'run_info'     => $p['muted'],
			'run_note'     => $p['accent'],
			'hero_text'    => $p['text'],
			'hero_fade'    => $p['bg'],
			'card_bg'      => $p['surface'],
		);
		if ( ! empty( $p['extra'] ) ) {
			$base = array_merge( $base, array_intersect_key( $p['extra'], $base ) );
		}
		foreach ( $overrides as $k => $v ) {
			if ( isset( $base[ $k ] ) && sanitize_hex_color( $v ) ) {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * Is a colour light, so what sits on it needs to be dark?
	 *
	 * @param string $hex Six-digit hex colour.
	 * @return bool
	 */
	private static function is_light( $hex ) {
		list( $r, $g, $b ) = array_map( 'hexdec', str_split( ltrim( $hex, '#' ), 2 ) );
		return 0.299 * $r + 0.587 * $g + 0.114 * $b > 150;
	}

	/**
	 * What the named style choices mean in CSS. The Customize panel uses the same values.
	 *
	 * @return array style key => [ choice => CSS value ].
	 */
	public static function css_maps() {
		return array(
			'btn_shape' => array(
				'pill'    => '999px',
				'rounded' => '12px',
				'square'  => '0px',
			),
			'btn_size'  => array(
				's' => '38px',
				'm' => '44px',
				'l' => '52px',
			),
			'radius'    => array(
				'round' => '20px',
				'soft'  => '10px',
				'sharp' => '0px',
			),
			'tracking'  => array(
				'tight'  => '-.035em',
				'normal' => '0',
				'wide'   => '.04em',
			),
		);
	}

	/**
	 * CSS variables for the current design.
	 *
	 * @return string
	 */
	public static function css_vars() {
		$s   = self::get();
		$pal = self::palette();
		$st  = wp_parse_args( (array) $s['style'], self::style_defaults() );
		$css = '';
		foreach ( $pal as $k => $v ) {
			$css .= '--lamtd-' . sanitize_key( str_replace( '_', '-', $k ) ) . ':' . self::css_value( $v ) . ';';
		}
		$css .= '--lamtd-grad:' . self::css_value( self::gradient( $pal, $st ) ) . ';';
		$map  = self::css_maps();
		$css .= '--lamtd-btn-radius:' . $map['btn_shape'][ $st['btn_shape'] ] . ';';
		$css .= '--lamtd-btn-h:' . $map['btn_size'][ $st['btn_size'] ] . ';';
		$css .= '--lamtd-btn-minw:' . ( 'equal' === $st['btn_width'] ? '150px' : '0px' ) . ';';
		$css .= '--lamtd-btn-case:' . ( 'upper' === $st['btn_case'] ? 'uppercase' : 'none' ) . ';';
		$css .= '--lamtd-btn-weight:' . (int) $st['btn_weight'] . ';';
		$css .= '--lamtd-radius:' . $map['radius'][ $st['radius'] ] . ';';
		$css .= '--lamtd-head-case:' . ( 'upper' === $st['head_case'] ? 'uppercase' : 'none' ) . ';';
		$css .= '--lamtd-head-weight:' . (int) $st['head_weight'] . ';';
		$css .= '--lamtd-tracking:' . $map['tracking'][ $st['tracking'] ] . ';';
		$css .= '--lamtd-size-venue:' . (int) $st['size_venue'] . 'px;';
		$css .= '--lamtd-size-date:' . (int) $st['size_date'] . 'px;';
		$css .= '--lamtd-size-body:' . (int) $st['size_body'] . 'px;';
		$css .= '--lamtd-size-notice:' . (int) $st['size_notice'] . 'px;';
		$css .= '--lamtd-lines:' . (int) $st['lines_pct'] . '%;';
		$css .= LAMTD_Dates::css_vars();
		foreach ( array(
			'head' => 'font_head',
			'body' => 'font_body',
			'btn'  => 'font_btn',
		) as $var => $key ) {
			if ( $s[ $key ] ) {
				$css .= '--lamtd-font-' . $var . ":'" . self::css_string( $s[ $key ] ) . "',sans-serif;";
			}
		}
		return $css;
	}

	/**
	 * Style options that show as a class, lamtd--NAME-CHOICE. The Customize panel uses the same names.
	 *
	 * @return array style key => NAME.
	 */
	public static function class_map() {
		return array(
			'btn_line'     => 'line',
			'btn_hover'    => 'hover',
			'badge_fill'   => 'badge',
			'btn_fill'     => 'fill',
			'scroll_fade'  => 'fade',
			'left_line'    => 'leftline',
			'left_anim'    => 'leftanim',
			'notice_look'  => 'nt',
			'arrive'       => 'arrive',
			'notice_write' => 'ntwrite',
			'gallery'      => 'gallery',
			'sc_fx'        => 'sc',
			'sc_zoom'      => 'sczoom',
			'sc_crop'      => 'scfit',
			'ig_look'      => 'ig',
			'play_in'      => 'playin',
			'tix_hint'     => 'tixhint',
			'hero_h'       => 'hero',
		);
	}

	/**
	 * Body classes for style switches that CSS variables can't express.
	 *
	 * @return string
	 */
	public static function style_classes() {
		$st  = wp_parse_args( (array) self::value( 'style' ), self::style_defaults() );
		$out = array();
		foreach ( self::class_map() as $k => $name ) {
			$out[] = 'lamtd--' . $name . '-' . $st[ $k ];
		}
		return implode( ' ', $out ) . ( self::$use ? ' lamtd-s-' . self::$use[0] : '' );
	}

	/**
	 * The gradient: 2 to 4 of the gradient colours, evenly spread, at the chosen angle.
	 *
	 * @param array $pal Palette.
	 * @param array $st  Style settings.
	 * @return string CSS linear-gradient().
	 */
	public static function gradient( $pal, $st ) {
		$n     = max( 2, min( 4, (int) $st['grad_count'] ) );
		$stops = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$stops[] = $pal[ 'grad' . ( 2 === $n && 2 === $i ? 4 : $i ) ] . ' ' . round( ( $i - 1 ) / ( $n - 1 ) * 100 ) . '%';
		}
		return 'linear-gradient(' . ( (int) $st['grad_angle'] % 361 ) . 'deg,' . implode( ',', $stops ) . ')';
	}

	/**
	 * Font-face rules for uploaded fonts.
	 *
	 * @return string
	 */
	public static function font_face_css() {
		$s   = self::get();
		$css = '';
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			$url  = isset( $s['font_files'][ $k ] ) ? $s['font_files'][ $k ] : '';
			$name = $s[ 'font_' . $k ];
			if ( $url && $name ) {
				$fmt  = preg_match( '/\.woff2$/i', $url ) ? 'woff2' : ( preg_match( '/\.woff$/i', $url ) ? 'woff' : ( preg_match( '/\.otf$/i', $url ) ? 'opentype' : 'truetype' ) );
				$css .= "@font-face{font-family:'" . self::css_string( $name ) . "';src:url('" . self::css_string( esc_url_raw( $url ) ) . "') format('" . $fmt . "');font-weight:100 900;font-display:swap;}";
			}
		}
		return $css;
	}

	/**
	 * Make a CSS value safe to print: drops semicolons, braces, angle brackets, backslashes
	 * and control characters, so it cannot end the declaration or the rule.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function css_value( $value ) {
		return (string) preg_replace( '/[;{}<>\\\\\x00-\x1f\x7f]/', '', wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Make a value safe inside a quoted CSS string: also drops quotes and brackets.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function css_string( $value ) {
		return (string) preg_replace( '/[\'"\\\\(){};<>\x00-\x1f\x7f]/', '', wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'lamtd_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings from the form.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();

		$out['artist']         = isset( $in['artist'] ) ? sanitize_text_field( $in['artist'] ) : $out['artist'];
		$out['preset']         = isset( $in['preset'] ) && array_key_exists( $in['preset'], self::presets() ) ? $in['preset'] : 'stadium';
		$out['font_head']      = isset( $in['font_head'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_head'] ) : '';
		$out['font_body']      = isset( $in['font_body'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_body'] ) : '';
		$out['google_fonts']   = isset( $in['google_fonts'] ) ? min( 2, max( 0, (int) $in['google_fonts'] ) ) : 0;
		$out['soldout']        = isset( $in['soldout'] ) && 'badge' === $in['soldout'] ? 'badge' : 'stamp';
		$out['passcode']       = isset( $in['passcode'] ) ? sanitize_text_field( $in['passcode'] ) : '';
		$out['going']          = empty( $in['going'] ) ? 0 : 1;
		$out['going_list']     = empty( $in['going_list'] ) ? 0 : 1;
		$out['going_prompt']   = empty( $in['going_prompt'] ) ? 0 : 1;
		$out['card_photo']     = isset( $in['card_photo'] ) && wp_attachment_is_image( absint( $in['card_photo'] ) ) ? absint( $in['card_photo'] ) : 0;
		$out['card_photo_use'] = isset( $in['card_photo_use'] ) && 'always' === $in['card_photo_use'] ? 'always' : 'fallback';
		$out['going_text']     = isset( $in['going_text'] ) ? mb_substr( sanitize_text_field( $in['going_text'] ), 0, 160 ) : '';
		$out['currency']       = isset( $in['currency'] ) ? mb_substr( sanitize_text_field( $in['currency'] ), 0, 3 ) : '£';
		$out['badge']          = empty( $in['badge'] ) ? 0 : 1;
		$out['share_mark']     = empty( $in['share_mark'] ) ? 0 : 1;
		$out['merch_discount'] = isset( $in['merch_discount'] ) && in_array( $in['merch_discount'], array( 'percent', 'amount', 'off' ), true ) ? $in['merch_discount'] : 'percent';
		$out['play_label']     = isset( $in['play_label'] ) ? mb_substr( sanitize_text_field( $in['play_label'] ), 0, 40 ) : '';
		$out['photos_title']   = isset( $in['photos_title'] ) ? mb_substr( sanitize_text_field( $in['photos_title'] ), 0, 60 ) : '';
		$out['media']          = isset( $in['media'] ) ? LAMTD_Post_Types::sanitize( $in['media'], 'ids' ) : '';
		$out['media_auto']     = isset( $in['media_auto'] ) && ! $in['media_auto'] ? 0 : 1;
		$out['video']          = isset( $in['video'] ) ? esc_url_raw( trim( (string) $in['video'] ) ) : '';
		$out['play_pos']       = isset( $in['play_pos'] ) && 'after' === $in['play_pos'] ? 'after' : 'before';
		$out['filters']        = isset( $in['filters'] ) ? array_values( array_intersect( array_keys( self::filter_list() ), (array) $in['filters'] ) ) : array();

		$out                 = LAMTD_Running::sanitize_settings( $in, $out );
		$out                 = LAMTD_Notices::sanitize_settings( $in, $out );
		$known               = array_keys( self::section_list() );
		$out['sections']     = isset( $in['sections'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['sections'] ), $known ) ) : array();
		$out['sections_off'] = isset( $in['sections_off'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['sections_off'] ), $known ) ) : array();

		$out['customize'] = isset( $in['customize'] ) && ! $in['customize'] ? 0 : 1;
		$out['list_page'] = isset( $in['list_page'] ) ? absint( $in['list_page'] ) : 0;
		$out              = LAMTD_Outlets::sanitize( $in, $out );
		delete_transient( 'lamtd_list_page' );

		$out['font_btn'] = isset( $in['font_btn'] ) ? preg_replace( '/[^A-Za-z0-9 \-]/', '', $in['font_btn'] ) : '';

		$out['font_files'] = array();
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			if ( ! empty( $in['font_files'][ $k ] ) ) {
				$url = esc_url_raw( $in['font_files'][ $k ] );
				if ( preg_match( '/\.(woff2?|ttf|otf)(\?.*)?$/i', $url ) ) {
					$out['font_files'][ $k ] = $url;
				}
			}
		}

		$out['style'] = self::sanitize_style( isset( $in['style'] ) ? (array) $in['style'] : array() );

		$out['colors'] = array();
		$keys          = array();
		foreach ( self::color_groups() as $group ) {
			$keys = array_merge( $keys, array_keys( $group ) );
		}
		if ( isset( $in['colors'] ) && is_array( $in['colors'] ) ) {
			foreach ( $keys as $k ) {
				if ( ! empty( $in['colors'][ $k ] ) && sanitize_hex_color( $in['colors'][ $k ] ) ) {
					$out['colors'][ $k ] = sanitize_hex_color( $in['colors'][ $k ] );
				}
			}
		}
		return $out;
	}

	/**
	 * Smallest and largest value of every style option that is a number.
	 *
	 * @return array key => [ min, max ].
	 */
	public static function style_ranges() {
		return array(
			'size_venue'  => array( 14, 48 ),
			'size_date'   => array( 20, 72 ),
			'size_dtext'  => array( 11, 48 ),
			'size_body'   => array( 12, 22 ),
			'size_notice' => array( 11, 24 ),
			'lines_pct'   => array( 5, 100 ),
			'grad_angle'  => array( 0, 360 ),
		);
	}

	/**
	 * Sanitize style options.
	 *
	 * @param array $in Raw style options.
	 * @return array
	 */
	public static function sanitize_style( $in ) {
		$out = self::style_defaults();
		foreach ( self::style_options() as $k => $opt ) {
			if ( isset( $in[ $k ] ) && array_key_exists( (string) $in[ $k ], $opt[1] ) ) {
				$out[ $k ] = (string) $in[ $k ];
			}
		}
		foreach ( self::style_ranges() as $k => $range ) {
			if ( isset( $in[ $k ] ) && '' !== $in[ $k ] ) {
				$out[ $k ] = max( $range[0], min( $range[1], absint( $in[ $k ] ) ) );
			}
		}
		if ( isset( $in['date_custom'] ) ) {
			$out['date_custom'] = LAMTD_Dates::sanitize_custom( $in['date_custom'] );
		}
		return $out;
	}
}
