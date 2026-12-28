<?php
/**
 * Merch in Backstage: every product on one screen, saved as it's changed.
 *
 * Products stay the posts they always were (see LAMTD_Merch), so the merch block, the shortcode and
 * everything already on a site carry on as before.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data and routes for the Merch screen.
 */
class LAMTD_Goods {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'load-edit.php', array( __CLASS__, 'from_list' ) );
		add_action( 'load-post-new.php', array( __CLASS__, 'from_list' ) );
		add_filter( 'lamtd_prefs_pages', array( __CLASS__, 'page_offer' ) );
	}

	/**
	 * From WordPress's merch list to this screen. "all_posts=1" and its filters still open the list.
	 */
	public static function from_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only looks at which screen was asked for.
		$get = isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'];
		if ( $get && array( 'post_type' ) === array_keys( $_GET ) && LAMTD_Merch::TYPE === $_GET['post_type'] && current_user_can( 'edit_posts' ) ) {
			wp_safe_redirect( LAMTD_Backstage::url( 'merch' ) );
			exit;
		}
		// phpcs:enable
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		$can = static function () {
			return current_user_can( 'edit_posts' );
		};
		register_rest_route(
			'laminate/v1',
			'/backstage/merch',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'write' ),
					'permission_callback' => $can,
					'args'                => array(
						'do'     => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'add', 'save', 'bin', 'unbin', 'order' ),
						),
						'id'     => array( 'type' => 'integer' ),
						'fields' => array( 'type' => 'object' ),
						'ids'    => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Everything the screen shows.
	 *
	 * @param int $made A product that was just added.
	 * @return WP_REST_Response
	 */
	public static function read( $made = 0 ) {
		$style = wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
		$pal   = LAMTD_Settings::palette();
		$page  = self::page();
		$out   = array();
		foreach ( get_posts(
			array(
				'post_type'      => LAMTD_Merch::TYPE,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
			)
		) as $p ) {
			if ( ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$photo = (int) get_post_thumbnail_id( $p );
			$cut   = $photo && 'off' !== $style['merch_cutout'] ? LAMTD_Cutout::url( $photo ) : '';
			$item  = array(
				'id'    => $p->ID,
				'name'  => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
				'on'    => 'publish' === $p->post_status,
				'photo' => $cut ? $cut : ( $photo ? (string) wp_get_attachment_image_url( $photo, 'medium_large' ) : '' ),
				'cut'   => (bool) $cut,
				'bin'   => current_user_can( 'delete_post', $p->ID ),
				'from'  => '',
			);
			foreach ( array( 'price', 'was', 'url', 'label' ) as $k ) {
				$item[ $k ] = (string) get_post_meta( $p->ID, '_lamtd_' . $k, true );
			}
			/**
			 * Filters one product on the Merch screen. An add-on that keeps a product up to date puts
			 * the name of the shop in "from": its name, prices and link are then shown, not edited.
			 *
			 * @param array $item Product.
			 */
			$out[] = (array) apply_filters( 'lamtd_goods_item', $item );
		}
		return rest_ensure_response(
			array(
				'items'    => $out,
				'currency' => LAMTD_Settings::value( 'currency' ),
				'mode'     => LAMTD_Settings::value( 'merch_discount' ),
				'bg'       => $pal['merch_bg'],
				'page'     => $page ? get_permalink( $page ) : '',
				'made'     => is_int( $made ) ? $made : 0,
			)
		);
	}

	/**
	 * Add, change, reorder or bin products.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function write( $req ) {
		$do  = $req['do'];
		$id  = (int) $req['id'];
		$f   = (array) $req['fields'];
		$no  = new WP_Error( 'lamtd_no', __( 'You can’t change this product.', 'laminate-tour-dates' ), array( 'status' => 403 ) );
		$new = 0;
		if ( 'order' === $do ) {
			foreach ( array_values( (array) $req['ids'] ) as $i => $one ) {
				$p = get_post( $one );
				if ( $p && LAMTD_Merch::TYPE === $p->post_type && $i !== (int) $p->menu_order && current_user_can( 'edit_post', $p->ID ) ) {
					wp_update_post(
						array(
							'ID'         => $p->ID,
							'menu_order' => $i,
						)
					);
				}
			}
			return self::read();
		}
		if ( 'add' === $do ) {
			// New products go first, where they can be seen.
			$first = get_posts(
				array(
					'post_type'      => LAMTD_Merch::TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'orderby'        => 'menu_order',
					'order'          => 'ASC',
				)
			);
			$id    = wp_insert_post(
				array(
					'post_type'   => LAMTD_Merch::TYPE,
					'post_status' => 'draft',
					'post_title'  => __( 'New product', 'laminate-tour-dates' ),
					'menu_order'  => $first ? $first[0]->menu_order - 1 : 0,
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			return self::read( (int) $id );
		}
		$p = get_post( $id );
		if ( ! $p || LAMTD_Merch::TYPE !== $p->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return $no;
		}
		if ( 'bin' === $do || 'unbin' === $do ) {
			if ( ! current_user_can( 'delete_post', $id ) ) {
				return $no;
			}
			if ( 'bin' === $do ) {
				wp_trash_post( $id );
			} else {
				$was = (string) get_post_meta( $id, '_wp_trash_meta_status', true );
				wp_untrash_post( $id );
				if ( 'publish' === $was && current_user_can( 'publish_post', $id ) ) {
					wp_publish_post( $id );
				}
			}
			return self::read();
		}
		$post = array();
		if ( isset( $f['name'] ) ) {
			$post['post_title'] = wp_slash( sanitize_text_field( $f['name'] ) );
		}
		if ( isset( $f['on'] ) ) {
			if ( $f['on'] && ! current_user_can( 'publish_posts' ) ) {
				return new WP_Error( 'lamtd_no', __( 'Someone who can publish needs to put it on the page.', 'laminate-tour-dates' ), array( 'status' => 403 ) );
			}
			$post['post_status'] = $f['on'] ? 'publish' : 'draft';
		}
		if ( $post ) {
			$done = wp_update_post( array( 'ID' => $id ) + $post, true );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		foreach ( array( 'price', 'was' ) as $k ) {
			if ( isset( $f[ $k ] ) ) {
				update_post_meta( $id, '_lamtd_' . $k, LAMTD_Merch::money( $f[ $k ] ) );
			}
		}
		if ( isset( $f['url'] ) ) {
			$url = trim( (string) $f['url'] );
			update_post_meta( $id, '_lamtd_url', esc_url_raw( '' === $url || preg_match( '#^[a-z]+:#i', $url ) ? $url : 'https://' . $url ) );
		}
		if ( isset( $f['label'] ) ) {
			update_post_meta( $id, '_lamtd_label', sanitize_text_field( $f['label'] ) );
		}
		if ( isset( $f['photo'] ) ) {
			$pic = (int) $f['photo'];
			if ( ! $pic ) {
				delete_post_thumbnail( $id );
			} elseif ( wp_attachment_is_image( $pic ) ) {
				set_post_thumbnail( $id, $pic );
			}
		}
		return self::read();
	}

	/* ---------- Its page ---------- */

	/**
	 * A published page that shows the merch.
	 *
	 * @return int Page ID, or 0.
	 */
	private static function page() {
		foreach ( get_pages( array( 'number' => 200 ) ) as $p ) {
			if ( false !== strpos( $p->post_content, '[laminate_merch' ) || has_block( 'laminate/merch', $p ) ) {
				return (int) $p->ID;
			}
		}
		return 0;
	}

	/**
	 * Offer a merch page in Settings.
	 *
	 * @param array $pages Pages Laminate can make.
	 * @return array
	 */
	public static function page_offer( $pages ) {
		$page = self::page();
		return array(
			'merch' => array(
				'label' => __( 'Merch', 'laminate-tour-dates' ),
				'help'  => __( 'Everything you sell, with a link to your shop.', 'laminate-tour-dates' ),
				'url'   => $page ? get_permalink( $page ) : '',
				'make'  => static function () {
					return (int) wp_insert_post(
						array(
							'post_type'    => 'page',
							'post_status'  => 'publish',
							'post_title'   => __( 'Merch', 'laminate-tour-dates' ),
							'post_content' => '<!-- wp:laminate/merch /-->',
						)
					);
				},
			),
		) + $pages;
	}
}
