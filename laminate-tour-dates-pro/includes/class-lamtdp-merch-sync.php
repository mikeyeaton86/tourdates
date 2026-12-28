<?php
/**
 * Merch store sync: keep the Lite merch grid in step with a Shopify or WooCommerce store.
 *
 * Each store product becomes a Lite merch item (title, photo, price, sale price, link), so the
 * merch grid, its styles and the photo cut-out all keep working. Sold-out items get a label and
 * items that leave the store are hidden. Nothing is ever sold through this plugin: buttons go to
 * the store's own product page.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shopify and WooCommerce product sync.
 */
class LAMTDP_Merch_Sync {

	const PAGE   = 'lamtdp-merch-sync';
	const OPTION = 'lamtdp_merch_sync';
	const CRON   = 'lamtdp_merch_sync';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 22 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_lamtdp_merch_sync', array( __CLASS__, 'handle' ) );
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		$s = self::settings();
		if ( $s['source'] && $s['auto'] && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::CRON );
		} elseif ( ( ! $s['source'] || ! $s['auto'] ) && wp_next_scheduled( self::CRON ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * The shop that looks after synced products, or '' when none is connected.
	 *
	 * @return string
	 */
	public static function shop() {
		$from = self::settings()['source'];
		return 'shopify' === $from ? 'Shopify' : ( $from ? 'WooCommerce' : '' );
	}

	/**
	 * Saved settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'source'   => '',
				'shop'     => '',
				'token'    => '',
				'filter'   => '',
				'woo_url'  => '',
				'woo_cat'  => '',
				'sale'     => 1,
				'soldout'  => 1,
				'auto'     => 1,
				'limit'    => 24,
				'sold_txt' => '',
				'last'     => array(),
			)
		);
	}

	/**
	 * Admin menu entry.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Merch sync', 'laminate-tour-dates-pro' ), __( 'Merch sync', 'laminate-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Styles on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		wp_enqueue_style( 'lamtdp-import', LAMTDP_URL . 'assets/css/import.css', array( 'lamtdp-admin' ), LAMTDP_VERSION );
		wp_enqueue_style( 'lamtdp-merch-sync', LAMTDP_URL . 'assets/css/merch-sync.css', array( 'lamtdp-import' ), LAMTDP_VERSION );
	}

	/**
	 * Is WooCommerce running on this site?
	 *
	 * @return bool
	 */
	public static function has_woo() {
		return function_exists( 'wc_get_products' );
	}

	/* ---------------------------------------------------------------- Stores */

	/**
	 * Products from a Shopify store through the Storefront API.
	 *
	 * @param array $s Settings.
	 * @return array|WP_Error Products: id, title, url, price, was, image, stock.
	 */
	public static function from_shopify( $s ) {
		$shop = strtolower( trim( preg_replace( '#^https?://#', '', (string) $s['shop'] ), '/ ' ) );
		if ( '' === $shop || '' === trim( $s['token'] ) ) {
			return new WP_Error( 'setup', __( 'Add your store address and Storefront access token first.', 'laminate-tour-dates-pro' ) );
		}
		if ( false === strpos( $shop, '.' ) ) {
			$shop .= '.myshopify.com';
		}
		$ver    = apply_filters( 'lamtdp_shopify_api_version', '2026-10' );
		$filter = trim( (string) $s['filter'] );
		$fields = 'id title handle onlineStoreUrl availableForSale featuredImage { url } priceRange { minVariantPrice { amount currencyCode } } compareAtPriceRange { minVariantPrice { amount } }';
		$first  = max( 1, min( 100, (int) $s['limit'] ) );
		if ( 0 === strpos( $filter, 'collection:' ) ) {
			$q = 'query($h: String!, $n: Int!) { collection(handle: $h) { products(first: $n, sortKey: COLLECTION_DEFAULT) { nodes { ' . $fields . ' } } } }';
			$v = array(
				'h' => trim( substr( $filter, 11 ) ),
				'n' => $first,
			);
		} else {
			$q = 'query($q: String, $n: Int!) { products(first: $n, query: $q, sortKey: BEST_SELLING) { nodes { ' . $fields . ' } } }';
			$v = array(
				'q' => '' === $filter ? null : $filter,
				'n' => $first,
			);
		}
		$r = wp_remote_post(
			'https://' . $shop . '/api/' . rawurlencode( $ver ) . '/graphql.json',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'                      => 'application/json',
					'X-Shopify-Storefront-Access-Token' => trim( $s['token'] ),
				),
				'body'    => wp_json_encode(
					array(
						'query'     => $q,
						'variables' => $v,
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! is_array( $j ) || ! empty( $j['errors'] ) ) {
			return new WP_Error( 'shopify', __( 'Shopify did not accept that store address or token.', 'laminate-tour-dates-pro' ) );
		}
		$nodes = isset( $j['data']['collection']['products']['nodes'] ) ? $j['data']['collection']['products']['nodes'] : ( isset( $j['data']['products']['nodes'] ) ? $j['data']['products']['nodes'] : array() );
		$out   = array();
		foreach ( (array) $nodes as $n ) {
			$price = isset( $n['priceRange']['minVariantPrice']['amount'] ) ? (float) $n['priceRange']['minVariantPrice']['amount'] : 0;
			$was   = isset( $n['compareAtPriceRange']['minVariantPrice']['amount'] ) ? (float) $n['compareAtPriceRange']['minVariantPrice']['amount'] : 0;
			$out[] = array(
				'id'    => 'shopify:' . preg_replace( '/\D/', '', (string) $n['id'] ),
				'title' => (string) $n['title'],
				'url'   => ! empty( $n['onlineStoreUrl'] ) ? $n['onlineStoreUrl'] : 'https://' . $shop . '/products/' . $n['handle'],
				'price' => $price,
				'was'   => $was > $price ? $was : 0,
				'image' => isset( $n['featuredImage']['url'] ) ? $n['featuredImage']['url'] : '',
				'stock' => ! empty( $n['availableForSale'] ),
			);
		}
		return $out;
	}

	/**
	 * Products from WooCommerce: this site's own, or another shop through its public Store API.
	 *
	 * @param array $s Settings.
	 * @return array|WP_Error
	 */
	public static function from_woo( $s ) {
		$cat   = sanitize_title( $s['woo_cat'] );
		$limit = max( 1, min( 100, (int) $s['limit'] ) );
		$out   = array();
		if ( '' === trim( $s['woo_url'] ) ) {
			if ( ! self::has_woo() ) {
				return new WP_Error( 'woo', __( 'WooCommerce is not active on this site. Add your shop address to sync from another site.', 'laminate-tour-dates-pro' ) );
			}
			$args = array(
				'status'  => 'publish',
				'limit'   => $limit,
				'orderby' => 'menu_order',
				'order'   => 'ASC',
			);
			if ( $cat ) {
				$args['category'] = array( $cat );
			}
			foreach ( wc_get_products( $args ) as $p ) {
				$price = (float) $p->get_price();
				$reg   = (float) $p->get_regular_price();
				$out[] = array(
					'id'       => 'woo:' . $p->get_id(),
					'title'    => $p->get_name(),
					'url'      => get_permalink( $p->get_id() ),
					'price'    => $price,
					'was'      => $p->is_on_sale() && $reg > $price ? $reg : 0,
					'image'    => '',
					'image_id' => (int) $p->get_image_id(),
					'stock'    => $p->is_in_stock(),
				);
			}
			return $out;
		}
		$base = untrailingslashit( esc_url_raw( $s['woo_url'] ) );
		$url  = add_query_arg(
			array_filter(
				array(
					'per_page' => $limit,
					'category' => $cat,
					'orderby'  => 'menu_order',
					'order'    => 'asc',
				)
			),
			$base . '/wp-json/wc/store/v1/products'
		);
		$r    = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! is_array( $j ) ) {
			return new WP_Error( 'woo', __( 'That shop did not answer. Check the address and that WooCommerce is up to date.', 'laminate-tour-dates-pro' ) );
		}
		foreach ( $j as $p ) {
			$unit  = isset( $p['prices']['currency_minor_unit'] ) ? (int) $p['prices']['currency_minor_unit'] : 2;
			$div   = pow( 10, $unit );
			$price = isset( $p['prices']['price'] ) ? (float) $p['prices']['price'] / $div : 0;
			$reg   = isset( $p['prices']['regular_price'] ) ? (float) $p['prices']['regular_price'] / $div : 0;
			$out[] = array(
				'id'    => 'woo:' . md5( $base ) . ':' . ( isset( $p['id'] ) ? $p['id'] : '' ),
				'title' => isset( $p['name'] ) ? wp_strip_all_tags( html_entity_decode( $p['name'] ) ) : '',
				'url'   => isset( $p['permalink'] ) ? $p['permalink'] : $base,
				'price' => $price,
				'was'   => ! empty( $p['on_sale'] ) && $reg > $price ? $reg : 0,
				'image' => isset( $p['images'][0]['src'] ) ? $p['images'][0]['src'] : '',
				'stock' => ! isset( $p['is_in_stock'] ) || ! empty( $p['is_in_stock'] ),
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------- Sync */

	/**
	 * The merch item made from a store product, if there is one.
	 *
	 * @param string $id    Product key.
	 * @param string $title Product name.
	 * @return int
	 */
	private static function item( $id, $title = '' ) {
		$ids = get_posts(
			array(
				'post_type'      => LAMTD_Merch::TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtdp_store', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'     => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			)
		);
		if ( $ids ) {
			return (int) $ids[0];
		}
		// First sync: adopt a hand-made item with the same name instead of adding a second one.
		$norm = function ( $t ) {
			return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $t ) ) );
		};
		foreach ( get_posts(
			array(
				'post_type'      => LAMTD_Merch::TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'meta_key'       => '_lamtdp_store', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_compare'   => 'NOT EXISTS',
			)
		) as $p ) {
			if ( '' !== $title && $norm( $p->post_title ) === $norm( $title ) ) {
				update_post_meta( $p->ID, '_lamtdp_store', $id );
				return (int) $p->ID;
			}
		}
		return 0;
	}

	/**
	 * Put a store photo in the media library once, and reuse it until the photo changes.
	 *
	 * @param int    $post Merch item.
	 * @param string $src  Image URL.
	 */
	private static function photo( $post, $src ) {
		if ( '' === $src || get_post_meta( $post, '_lamtdp_store_img', true ) === $src ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			return;
		}
		$name = sanitize_file_name( basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
		$name = preg_match( '/\.(jpe?g|png|webp|gif)$/i', $name ) ? $name : $name . '.jpg';
		$att  = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$post
		);
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return;
		}
		$old = (int) get_post_thumbnail_id( $post );
		set_post_thumbnail( $post, $att );
		update_post_meta( $post, '_lamtdp_store_img', $src );
		if ( $old && $old !== $att && (int) get_post_meta( $old, '_lamtdp_store_photo', true ) ) {
			wp_delete_attachment( $old, true );
		}
		update_post_meta( $att, '_lamtdp_store_photo', 1 );
	}

	/**
	 * Pull the store into the merch grid.
	 *
	 * @return array|WP_Error Counts: added, updated, hidden, soldout, total.
	 */
	public static function run() {
		$s = self::settings();
		if ( 'shopify' === $s['source'] ) {
			$list = self::from_shopify( $s );
		} elseif ( 'woo' === $s['source'] ) {
			$list = self::from_woo( $s );
		} else {
			return new WP_Error( 'setup', __( 'Choose a store first.', 'laminate-tour-dates-pro' ) );
		}
		if ( is_wp_error( $list ) ) {
			$s['last'] = array(
				'time'  => time(),
				'error' => $list->get_error_message(),
			);
			update_option( self::OPTION, $s, false );
			return $list;
		}
		$n    = array(
			'added'   => 0,
			'updated' => 0,
			'hidden'  => 0,
			'soldout' => 0,
			'total'   => count( $list ),
		);
		$seen = array();
		$sold = '' !== trim( $s['sold_txt'] ) ? $s['sold_txt'] : __( 'Sold out', 'laminate-tour-dates-pro' );
		foreach ( $list as $i => $p ) {
			$id = self::item( $p['id'], $p['title'] );
			if ( ! $id ) {
				$id = wp_insert_post(
					array(
						'post_type'   => LAMTD_Merch::TYPE,
						'post_status' => 'publish',
						'post_title'  => $p['title'],
						'menu_order'  => $i,
					)
				);
				if ( ! $id || is_wp_error( $id ) ) {
					continue;
				}
				update_post_meta( $id, '_lamtdp_store', $p['id'] );
				++$n['added'];
			} else {
				$post = get_post( $id );
				if ( $post->post_title !== $p['title'] || 'publish' !== $post->post_status ) {
					wp_update_post(
						array(
							'ID'          => $id,
							'post_title'  => $p['title'],
							'post_status' => 'publish',
						)
					);
				}
				++$n['updated'];
			}
			$seen[] = $id;
			update_post_meta( $id, '_lamtd_price', LAMTD_Merch::money( $p['price'] ) );
			update_post_meta( $id, '_lamtd_was', $s['sale'] && $p['was'] ? LAMTD_Merch::money( $p['was'] ) : '' );
			update_post_meta( $id, '_lamtd_url', esc_url_raw( $p['url'] ) );
			// Sold out wins while it lasts; the artist's own label comes back when stock does.
			$label = (string) get_post_meta( $id, '_lamtd_label', true );
			$ours  = (string) get_post_meta( $id, '_lamtdp_store_label', true );
			if ( $s['soldout'] && ! $p['stock'] ) {
				++$n['soldout'];
				if ( $label !== $ours || '' === $ours ) {
					update_post_meta( $id, '_lamtdp_store_label_was', $label );
				}
				update_post_meta( $id, '_lamtd_label', $sold );
				update_post_meta( $id, '_lamtdp_store_label', $sold );
			} elseif ( '' !== $ours ) {
				if ( $label === $ours ) {
					update_post_meta( $id, '_lamtd_label', (string) get_post_meta( $id, '_lamtdp_store_label_was', true ) );
				}
				delete_post_meta( $id, '_lamtdp_store_label' );
				delete_post_meta( $id, '_lamtdp_store_label_was' );
			}
			if ( ! empty( $p['image_id'] ) ) {
				set_post_thumbnail( $id, (int) $p['image_id'] );
			} else {
				self::photo( $id, $p['image'] );
			}
		}
		// Items that left the store: hide them (drafts), never delete.
		$gone = get_posts(
			array(
				'post_type'      => LAMTD_Merch::TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'post__not_in'   => $seen ? $seen : array( 0 ),
				'meta_key'       => '_lamtdp_store', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_compare'   => 'EXISTS',
			)
		);
		foreach ( $gone as $id ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
			++$n['hidden'];
		}
		$s['last'] = array( 'time' => time() ) + $n;
		update_option( self::OPTION, $s, false );
		return $n;
	}

	/* ---------------------------------------------------------------- Screen */

	/**
	 * Save settings and sync.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_merch_sync' );
		$s = self::settings();
		foreach ( array( 'shop', 'token', 'filter', 'woo_cat', 'sold_txt' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$s[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		$s['woo_url'] = isset( $_POST['woo_url'] ) ? esc_url_raw( wp_unslash( $_POST['woo_url'] ) ) : $s['woo_url'];
		$src          = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$s['source']  = in_array( $src, array( 'shopify', 'woo' ), true ) ? $src : '';
		$s['limit']   = isset( $_POST['limit'] ) ? max( 1, min( 100, absint( $_POST['limit'] ) ) ) : $s['limit'];
		foreach ( array( 'sale', 'soldout', 'auto' ) as $k ) {
			$s[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
		}
		update_option( self::OPTION, $s, false );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		$arg = array( 'saved' => 1 );
		if ( 'sync' === $do ) {
			$r   = self::run();
			$arg = is_wp_error( $r ) ? array( 'err' => 1 ) : array( 'synced' => 1 );
		}
		wp_safe_redirect( add_query_arg( $arg, admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Merch sync screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::settings();
		$last  = $s['last'];
		$items = get_posts(
			array(
				'post_type'      => LAMTD_Merch::TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 60,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'meta_key'       => '_lamtdp_store', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_compare'   => 'EXISTS',
			)
		);
		$cur   = LAMTD_Settings::value( 'currency' );
		?>
		<div class="wrap lamtdp-wrap lamtdp-im lamtdp-ms">
			<h1><?php esc_html_e( 'Merch sync', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Show your store\'s products in the merch grid, kept up to date: photos, prices, sale prices and stock. Fans buy on your store\'s own page, so checkout, shipping and stock stay where they are.', 'laminate-tour-dates-pro' ); ?></p>
			<?php if ( ! empty( $_GET['synced'] ) && ! empty( $last['total'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p>
				<?php
				/* translators: 1: total products, 2: added, 3: hidden */
				echo esc_html( sprintf( __( 'Synced %1$s products: %2$s new, %3$s hidden because they left the store.', 'laminate-tour-dates-pro' ), number_format_i18n( $last['total'] ), number_format_i18n( $last['added'] ), number_format_i18n( $last['hidden'] ) ) );
				?>
				</p></div>
			<?php elseif ( ! empty( $last['error'] ) && ! empty( $_GET['err'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error"><p><?php echo esc_html( $last['error'] ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lamtdp-ms__form">
				<?php wp_nonce_field( 'lamtdp_merch_sync' ); ?>
				<input type="hidden" name="action" value="lamtdp_merch_sync">
				<fieldset class="lamtdp-im__src lamtdp-ms__pick">
					<legend class="screen-reader-text"><?php esc_html_e( 'Store', 'laminate-tour-dates-pro' ); ?></legend>
					<label class="lamtdp-im__tab is-shopify"><input type="radio" name="source" value="shopify" <?php checked( 'shopify', $s['source'] ); ?>><i aria-hidden="true"></i><b>Shopify</b><span><?php esc_html_e( 'Storefront API', 'laminate-tour-dates-pro' ); ?></span></label>
					<label class="lamtdp-im__tab is-woo"><input type="radio" name="source" value="woo" <?php checked( 'woo', $s['source'] ); ?>><i aria-hidden="true"></i><b>WooCommerce</b><span><?php echo esc_html( self::has_woo() ? __( 'On this site, or another shop', 'laminate-tour-dates-pro' ) : __( 'Another WooCommerce shop', 'laminate-tour-dates-pro' ) ); ?></span></label>
					<label class="lamtdp-im__tab is-off"><input type="radio" name="source" value="" <?php checked( '', $s['source'] ); ?>><i aria-hidden="true"></i><b><?php esc_html_e( 'No store', 'laminate-tour-dates-pro' ); ?></b><span><?php esc_html_e( 'Add merch by hand', 'laminate-tour-dates-pro' ); ?></span></label>
				</fieldset>

				<div class="lamtdp-card lamtdp-ms__set is-shopify">
					<h2>Shopify</h2>
					<p><?php esc_html_e( 'In Shopify, open Settings > Apps > Develop apps (or install the Headless channel), create a Storefront access token with "Read products", and paste it here. It is a public, read-only token.', 'laminate-tour-dates-pro' ); ?></p>
					<div class="lamtdp-new__row">
						<label><?php esc_html_e( 'Store address', 'laminate-tour-dates-pro' ); ?><input type="text" name="shop" value="<?php echo esc_attr( $s['shop'] ); ?>" placeholder="your-band.myshopify.com"></label>
						<label><?php esc_html_e( 'Storefront access token', 'laminate-tour-dates-pro' ); ?><input type="text" name="token" value="<?php echo esc_attr( $s['token'] ); ?>" autocomplete="off"></label>
						<label><?php esc_html_e( 'Which products', 'laminate-tour-dates-pro' ); ?><input type="text" name="filter" value="<?php echo esc_attr( $s['filter'] ); ?>" placeholder="collection:tour-merch"></label>
					</div>
					<p class="description"><?php esc_html_e( 'Leave "Which products" empty for best sellers, use collection:handle for one collection, or a Shopify search such as tag:tour.', 'laminate-tour-dates-pro' ); ?></p>
				</div>

				<div class="lamtdp-card lamtdp-ms__set is-woo">
					<h2>WooCommerce</h2>
					<p><?php echo esc_html( self::has_woo() ? __( 'Leave the shop address empty to use the products on this site.', 'laminate-tour-dates-pro' ) : __( 'Add the address of your WooCommerce shop. No key is needed: products are read from its public Store API.', 'laminate-tour-dates-pro' ) ); ?></p>
					<div class="lamtdp-new__row">
						<label><?php esc_html_e( 'Shop address', 'laminate-tour-dates-pro' ); ?><input type="url" name="woo_url" value="<?php echo esc_attr( $s['woo_url'] ); ?>" placeholder="<?php echo esc_attr( self::has_woo() ? __( 'This site', 'laminate-tour-dates-pro' ) : 'https://shop.example.com' ); ?>"></label>
						<label><?php esc_html_e( 'Category', 'laminate-tour-dates-pro' ); ?><input type="text" name="woo_cat" value="<?php echo esc_attr( $s['woo_cat'] ); ?>" placeholder="<?php esc_attr_e( 'Optional, e.g. tour-merch', 'laminate-tour-dates-pro' ); ?>"></label>
					</div>
				</div>

				<div class="lamtdp-card">
					<h2><?php esc_html_e( 'How it shows', 'laminate-tour-dates-pro' ); ?></h2>
					<div class="lamtdp-im__opts lamtdp-ms__opts">
						<label><input type="checkbox" name="sale" value="1" <?php checked( $s['sale'] ); ?>> <?php esc_html_e( 'Show sale prices as a discount (uses your merch discount style)', 'laminate-tour-dates-pro' ); ?></label>
						<label><input type="checkbox" name="soldout" value="1" <?php checked( $s['soldout'] ); ?>> <?php esc_html_e( 'Label sold-out items', 'laminate-tour-dates-pro' ); ?> <input type="text" name="sold_txt" value="<?php echo esc_attr( $s['sold_txt'] ); ?>" placeholder="<?php esc_attr_e( 'Sold out', 'laminate-tour-dates-pro' ); ?>" class="small-text lamtdp-ms__sold"></label>
						<label><input type="checkbox" name="auto" value="1" <?php checked( $s['auto'] ); ?>> <?php esc_html_e( 'Sync every hour', 'laminate-tour-dates-pro' ); ?></label>
						<label><?php esc_html_e( 'Up to', 'laminate-tour-dates-pro' ); ?> <input type="number" name="limit" min="1" max="100" value="<?php echo esc_attr( $s['limit'] ); ?>" class="small-text"> <?php esc_html_e( 'products', 'laminate-tour-dates-pro' ); ?></label>
					</div>
					<div class="lamtdp-im__acts">
						<button type="submit" name="do" value="sync" class="button button-primary"><?php esc_html_e( 'Save and sync now', 'laminate-tour-dates-pro' ); ?></button>
						<button type="submit" name="do" value="save" class="button"><?php esc_html_e( 'Save', 'laminate-tour-dates-pro' ); ?></button>
						<?php if ( ! empty( $last['time'] ) ) : ?>
							<span class="lamtdp-since">
							<?php
							/* translators: %s: time ago */
							echo esc_html( sprintf( __( 'Last synced %s ago', 'laminate-tour-dates-pro' ), human_time_diff( $last['time'] ) ) );
							?>
							</span>
						<?php endif; ?>
					</div>
				</div>
			</form>

			<?php if ( $items ) : ?>
			<div class="lamtdp-card">
				<div class="lamtdp-card__head"><h2><?php esc_html_e( 'From your store', 'laminate-tour-dates-pro' ); ?></h2><span class="lamtdp-since"><?php esc_html_e( 'Edit the order, label or photo background on each merch item. Prices follow the store.', 'laminate-tour-dates-pro' ); ?></span></div>
				<ul class="lamtdp-ms__grid">
				<?php foreach ( $items as $it ) : ?>
					<?php
					$price = (string) get_post_meta( $it->ID, '_lamtd_price', true );
					$was   = (string) get_post_meta( $it->ID, '_lamtd_was', true );
					$label = (string) get_post_meta( $it->ID, '_lamtd_label', true );
					?>
					<li class="<?php echo 'draft' === $it->post_status ? 'is-hidden' : ''; ?>">
						<a href="<?php echo esc_url( get_edit_post_link( $it->ID ) ); ?>">
							<span class="lamtdp-ms__img"><?php echo get_the_post_thumbnail( $it->ID, 'medium' ); ?></span>
							<b><?php echo esc_html( get_the_title( $it ) ); ?></b>
							<span class="lamtdp-ms__price"><?php echo esc_html( $cur . $price ); ?><?php echo $was ? ' <s>' . esc_html( $cur . $was ) . '</s>' : ''; ?></span>
							<?php if ( 'draft' === $it->post_status ) : ?>
								<em class="lamtdp-im__tag is-past"><?php esc_html_e( 'Not in store', 'laminate-tour-dates-pro' ); ?></em>
							<?php elseif ( $label ) : ?>
								<em class="lamtdp-im__tag"><?php echo esc_html( $label ); ?></em>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
				</ul>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
