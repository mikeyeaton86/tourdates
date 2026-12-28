<?php
/**
 * Pro's part of Backstage, the full-screen place for shows in Laminate Tour Dates 0.1.20 and later.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro places in the side rail, and finding shows on the map after a save.
 */
class LAMTDP_Backstage {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'lamtd_backstage_nav', array( __CLASS__, 'nav' ) );
		add_filter( 'lamtd_backstage_data', array( __CLASS__, 'data' ) );
		add_filter( 'lamtd_shell_places', array( __CLASS__, 'places' ) );
		add_action( 'lamtd_show_saved', array( __CLASS__, 'place_show' ), 10, 3 );
	}

	/**
	 * A Pro screen's address.
	 *
	 * @param string $page Page slug.
	 * @return string
	 */
	private static function url( $page ) {
		return admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . $page );
	}

	/**
	 * Fans and Music, right after Shows.
	 *
	 * @param array $nav Places.
	 * @return array
	 */
	public static function nav( $nav ) {
		$waiting = current_user_can( 'moderate_comments' ) ? LAMTDP_Fans::waiting() : 0;
		$add     = array();
		if ( current_user_can( 'moderate_comments' ) ) {
			$add[] = array(
				'key'   => 'fans',
				'label' => __( 'Fans', 'laminate-tour-dates-pro' ),
				// Photos waiting for a yes come first.
				'url'   => self::url( $waiting || ! current_user_can( 'manage_options' ) ? LAMTDP_Fans::PAGE : LAMTDP_Alerts::PAGE ),
				'count' => $waiting,
			);
		}
		$add[] = array(
			'key'   => 'music',
			'label' => __( 'Music', 'laminate-tour-dates-pro' ),
			'url'   => self::url( 'lamtdp-songbook' ),
		);
		array_splice( $nav, 1, 0, $add );
		return $nav;
	}

	/**
	 * Which place each Pro screen belongs to, in the order of its tabs.
	 *
	 * @param array $map Menu slug => place.
	 * @return array
	 */
	public static function places( $map ) {
		return array_merge(
			$map,
			array(
				LAMTDP_Import::PAGE   => 'shows',
				LAMTDP_Alerts::PAGE   => 'fans',
				LAMTDP_Fans::PAGE     => 'fans',
				LAMTDP_Insights::PAGE => 'fans',
				LAMTDP_Social::PAGE   => 'fans',
				'lamtdp-squads'       => 'fans',
				'lamtdp-give'         => 'fans',
				'lamtdp-songbook'     => 'music',
				'lamtdp-merch-sync'   => 'merch',
				'lamtdp-map'          => 'look',
				'lamtdp-ab'           => 'look',
				'lamtdp-licence'      => 'prefs',
			)
		);
	}

	/**
	 * A way into Import, and what else a show has in the WordPress editor.
	 *
	 * @param array $data What the screen starts with.
	 * @return array
	 */
	public static function data( $data ) {
		if ( current_user_can( 'manage_options' ) ) {
			$data['import'] = array(
				'url'   => self::url( LAMTDP_Import::PAGE ),
				'label' => __( 'Import a file', 'laminate-tour-dates-pro' ),
			);
		}
		$data['extras'] = __( 'VIP packages, presale code, show day, set list vote, hashtag, map spot and your own text', 'laminate-tour-dates-pro' );
		return $data;
	}

	/**
	 * Put a saved show in line to be found on the map. Looking a place up takes a second or two, so it
	 * happens in the background and the screen doesn't wait for it.
	 *
	 * @param int   $id     Show.
	 * @param array $fields Names of the fields that were saved.
	 * @param bool  $is_new Whether it was just added.
	 */
	public static function place_show( $id, $fields, $is_new ) {
		if ( ! $is_new && array_intersect( array( 'city', 'country' ), $fields ) ) {
			delete_post_meta( $id, '_lamtdp_lat' );
			delete_post_meta( $id, '_lamtdp_lng' );
		}
		if ( 'publish' === get_post_status( $id ) && '' === get_post_meta( $id, '_lamtdp_lat', true ) && get_post_meta( $id, '_lamtd_city', true ) ) {
			LAMTDP_Import::locate_later( $id );
		}
	}
}
