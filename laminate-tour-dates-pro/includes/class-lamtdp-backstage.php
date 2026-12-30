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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'lamtd_more_parts', array( __CLASS__, 'parts' ) );
		add_filter( 'lamtd_goods_item', array( __CLASS__, 'goods' ) );
		add_filter( 'lamtd_shell_places', array( __CLASS__, 'places' ) );
		add_filter( 'lamtd_prefs_pages', array( __CLASS__, 'pages' ) );
		add_filter( 'lamtd_prefs_links', array( __CLASS__, 'links' ) );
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
			$data['shop']   = array(
				'url'   => self::url( LAMTDP_Merch_Sync::PAGE ),
				'label' => __( 'Connect your shop', 'laminate-tour-dates-pro' ),
			);
		}
		return $data;
	}

	/**
	 * One stylesheet for every Pro screen.
	 */
	public static function assets() {
		if ( LAMTD_Shell::here() ) {
			wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		}
	}

	/**
	 * What Pro adds to one show.
	 *
	 * @param array $parts Parts.
	 * @return array
	 */
	public static function parts( $parts ) {
		return $parts + array(
			'vip'     => array( __( 'VIP packages', 'laminate-tour-dates-pro' ), __( 'Tiers, what’s included and where to buy them', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Vip', 'meta_box_html' ) ),
			'presale' => array( __( 'Presale code', 'laminate-tour-dates-pro' ), __( 'Emailed to your fans when it opens', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Presale', 'meta_box_html' ) ),
			'day'     => array( __( 'Show day', 'laminate-tour-dates-pro' ), __( 'A guide for the night: address, bags, travel, merch', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Showday', 'meta_box_html' ) ),
			'vote'    => array( __( 'Set list vote', 'laminate-tour-dates-pro' ), __( 'Songs fans can pick for this show', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Setlist', 'meta_box_html' ) ),
			'tag'     => array( __( 'Hashtag', 'laminate-tour-dates-pro' ), __( 'For the social wall', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Social', 'box' ) ),
			'map'     => array( __( 'Map spot', 'laminate-tour-dates-pro' ), __( 'If the map put it in the wrong place', 'laminate-tour-dates-pro' ), array( 'LAMTDP_Map', 'meta_box_html' ) ),
		);
	}

	/**
	 * Say which products a connected shop looks after.
	 *
	 * @param array $item Product.
	 * @return array
	 */
	public static function goods( $item ) {
		if ( get_post_meta( $item['id'], '_lamtdp_store', true ) ) {
			$item['from'] = LAMTDP_Merch_Sync::shop();
		}
		return $item;
	}

	/**
	 * Fan pages Laminate can make, for the Settings screen.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function pages( $pages ) {
		$profile = LAMTDP_Profile::settings();
		return $pages + array(
			'songbook'  => array(
				'label' => __( 'Songbook', 'laminate-tour-dates-pro' ),
				'help'  => __( 'Every song you play, and when you last played it.', 'laminate-tour-dates-pro' ),
				'url'   => LAMTDP_Songbook::page_url(),
				'make'  => static function () {
					return self::make_page( LAMTDP_Songbook::OPTION, LAMTDP_Songbook::settings(), __( 'Songbook', 'laminate-tour-dates-pro' ), 'laminate_songbook' );
				},
			),
			'giveaways' => array(
				'label' => __( 'Giveaways', 'laminate-tour-dates-pro' ),
				'help'  => __( 'Tickets and prizes your fans can enter for.', 'laminate-tour-dates-pro' ),
				'url'   => LAMTDP_Giveaways::page_url(),
				'make'  => static function () {
					return self::make_page( LAMTDP_Giveaways::OPTION, LAMTDP_Giveaways::settings(), __( 'Giveaways', 'laminate-tour-dates-pro' ), 'laminate_giveaways' );
				},
			),
			'squads'    => array(
				'label' => __( 'Squad up', 'laminate-tour-dates-pro' ),
				'help'  => __( 'Fans find people to go to shows with.', 'laminate-tour-dates-pro' ),
				'url'   => LAMTDP_Squads::page_url(),
				'make'  => static function () {
					return self::make_page( LAMTDP_Squads::OPTION, LAMTDP_Squads::settings(), __( 'Squad up', 'laminate-tour-dates-pro' ), 'laminate_squads' );
				},
			),
			'profile'   => array(
				'label' => __( 'Fan profile', 'laminate-tour-dates-pro' ),
				'help'  => __( 'Where fans sign in and see their shows and points.', 'laminate-tour-dates-pro' ),
				'url'   => $profile['page'] && 'publish' === get_post_status( $profile['page'] ) ? LAMTDP_Profile::page_url() : '',
				'make'  => static function () {
					return self::make_page( LAMTDP_Profile::OPTION, LAMTDP_Profile::settings(), __( 'Fan profile', 'laminate-tour-dates-pro' ), 'laminate_fan_profile' );
				},
			),
		);
	}

	/**
	 * Make a page with one Laminate part on it, and remember it as the page for that part.
	 *
	 * @param string $option Option that holds the part's settings.
	 * @param array  $set    Those settings.
	 * @param string $title  Page title.
	 * @param string $code   Shortcode.
	 * @return int Page ID, or 0.
	 */
	private static function make_page( $option, $set, $title, $code ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<!-- wp:shortcode -->[' . $code . ']<!-- /wp:shortcode -->',
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		$set['page'] = (int) $id;
		update_option( $option, $set );
		return (int) $id;
	}

	/**
	 * The licence, from the Settings screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		$links[] = array(
			'label' => __( 'Your Pro licence', 'laminate-tour-dates-pro' ),
			'url'   => self::url( 'lamtdp-licence' ),
		);
		return $links;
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
		if ( ! $is_new && array_intersect( array( 'title', 'city', 'country' ), $fields ) ) {
			delete_post_meta( $id, '_lamtdp_lat' );
			delete_post_meta( $id, '_lamtdp_lng' );
			delete_post_meta( $id, LAMTDP_Street::META );
		}
		if ( 'publish' === get_post_status( $id ) && '' === get_post_meta( $id, '_lamtdp_lat', true ) && get_post_meta( $id, '_lamtd_city', true ) ) {
			LAMTDP_Import::locate_later( $id );
		}
	}
}
