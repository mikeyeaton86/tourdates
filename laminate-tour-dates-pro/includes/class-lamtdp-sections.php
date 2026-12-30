<?php
/**
 * Pro sections on show pages, in the order the artist sets in Settings > Show pages.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers Pro show page sections with Lite.
 */
class LAMTDP_Sections {

	/**
	 * Registered sections: id => [ label, callback, where, priority ].
	 *
	 * @var array
	 */
	private static $all = array();

	/**
	 * Hook in once.
	 */
	public static function init() {
		add_filter( 'lamtd_section_list', array( __CLASS__, 'labels' ) );
		add_filter( 'lamtd_single_sections', array( __CLASS__, 'parts' ), 10, 2 );
	}

	/**
	 * Add a section.
	 *
	 * @param string   $id       Section id.
	 * @param string   $label    Name in the settings list.
	 * @param callable $callback Gets ( '', $show ) and returns HTML.
	 * @param string   $where    'top' (above the tickets) or 'end' (after everything else).
	 * @param int      $priority Order among Pro sections in the same place.
	 */
	public static function add( $id, $label, $callback, $where, $priority ) {
		// A Lite without ordering: fall back to its fixed hooks.
		if ( ! method_exists( 'LAMTD_Settings', 'section_list' ) ) {
			add_filter( 'top' === $where ? 'lamtd_single_top' : 'lamtd_single_extra', $callback, $priority, 2 );
			return;
		}
		self::$all[ $id ] = array( $label, $callback, $where, $priority );
	}

	/**
	 * Sections, sorted by place and priority.
	 *
	 * @param string $where Place.
	 * @return array id => label.
	 */
	private static function in( $where ) {
		$out = array_filter(
			self::$all,
			function ( $s ) use ( $where ) {
				return $s[2] === $where;
			}
		);
		uasort(
			$out,
			function ( $a, $b ) {
				return $a[3] - $b[3];
			}
		);
		return wp_list_pluck( $out, 0 );
	}

	/**
	 * Add the Pro sections to the settings list.
	 *
	 * @param array $items id => label.
	 * @return array
	 */
	public static function labels( $items ) {
		$items = LAMTD_Settings::section_insert( $items, self::in( 'top' ), 'tickets' );
		$end   = self::in( 'end' );
		// Before the band's own photos and video on upcoming shows. On past ones LAMTDP_Social puts it after the photos.
		if ( isset( $end['social'], $items['media'] ) ) {
			$items = LAMTD_Settings::section_insert( $items, array( 'social' => $end['social'] ), 'media' );
			unset( $end['social'] );
		}
		return LAMTD_Settings::section_insert( $items, $end );
	}

	/**
	 * Build the Pro sections for one show.
	 *
	 * @param array $parts id => HTML.
	 * @param array $s     Show.
	 * @return array
	 */
	public static function parts( $parts, $s ) {
		$on = LAMTD_Settings::section_order( ! empty( $s['past'] ) );
		foreach ( self::$all as $id => $sec ) {
			if ( in_array( $id, $on, true ) ) {
				$parts[ $id ] = call_user_func( $sec[1], '', $s );
			}
		}
		return $parts;
	}
}
