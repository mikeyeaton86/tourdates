<?php
/**
 * VIP packages: show a show's VIP tiers and send fans to buy them where they're sold
 * (the ticket company's VIP page, or a WooCommerce product).
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * VIP tiers.
 */
class LAMTDP_Vip {

	/**
	 * Most tiers a show can have.
	 */
	const MAX = 4;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
		LAMTDP_Sections::add( 'vip', __( 'VIP packages (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'section' ), 'top', 30 );
		add_filter( 'lamtd_row_meta', array( __CLASS__, 'row_tag' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-vip', LAMTDP_URL . 'assets/css/vip.css', array( 'lamtd' ), LAMTDP_VERSION );
	}

	/**
	 * A show's tiers.
	 *
	 * @param int $id Show.
	 * @return array List of { name, price, perks[], url, product, status, badge }.
	 */
	public static function tiers( $id ) {
		$raw = get_post_meta( $id, '_lamtdp_vip', true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $t ) {
			if ( empty( $t['name'] ) ) {
				continue;
			}
			$out[] = wp_parse_args(
				$t,
				array(
					'name'    => '',
					'price'   => '',
					'perks'   => '',
					'url'     => '',
					'product' => 0,
					'status'  => 'on',
					'badge'   => '',
				)
			);
		}
		return $out;
	}

	/**
	 * Where a tier is bought.
	 *
	 * @param array $t Tier.
	 * @param array $s Show.
	 * @return string URL, or '' when there's nowhere to send fans.
	 */
	private static function buy_url( $t, $s ) {
		if ( $t['product'] && function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( (int) $t['product'] );
			if ( $p && $p->is_purchasable() ) {
				return add_query_arg( 'add-to-cart', $p->get_id(), wc_get_cart_url() );
			}
		}
		return $t['url'] ? $t['url'] : (string) $s['ticket_url'];
	}

	/**
	 * Statuses: key => label.
	 *
	 * @return array
	 */
	private static function statuses() {
		return array(
			'on'   => __( 'On sale', 'laminate-tour-dates-pro' ),
			'low'  => __( 'Nearly gone', 'laminate-tour-dates-pro' ),
			'out'  => __( 'Sold out', 'laminate-tour-dates-pro' ),
			'soon' => __( 'Coming soon', 'laminate-tour-dates-pro' ),
		);
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * The VIP box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp-vip', __( 'VIP packages', 'laminate-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), LAMTD_Post_Types::SHOW, 'normal' );
	}

	/**
	 * Tier fields: the saved tiers, then empty ones up to the most allowed.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'lamtdp_vip', 'lamtdp_vip_nonce' );
		$tiers = self::tiers( $post->ID );
		$woo   = function_exists( 'wc_get_product' );
		echo '<p class="description">' . esc_html__( 'VIP packages are usually sold by your ticket company (Ticketmaster, AXS, See Tickets and others). Add each tier here with a link to its page, and Laminate shows them on the show page. If you sell a package yourself with WooCommerce, pick the product instead.', 'laminate-tour-dates-pro' ) . '</p>';
		for ( $i = 0; $i < self::MAX; $i++ ) {
			$t = isset( $tiers[ $i ] ) ? $tiers[ $i ] : array(
				'name'    => '',
				'price'   => '',
				'perks'   => '',
				'url'     => '',
				'product' => 0,
				'status'  => 'on',
				'badge'   => '',
			);
			$n = 'lamtdp_vip[' . $i . ']';
			/* translators: %d: tier number */
			echo '<fieldset class="lamtdp-vip-tier" style="margin:14px 0;padding:10px 14px;border:1px solid #dcdcde;border-radius:8px"><legend><b>' . esc_html( sprintf( __( 'Tier %d', 'laminate-tour-dates-pro' ), $i + 1 ) ) . '</b></legend>';
			echo '<p><label>' . esc_html__( 'Name', 'laminate-tour-dates-pro' ) . '<br><input type="text" class="widefat" name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $t['name'] ) . '" placeholder="' . esc_attr__( 'Soundcheck VIP', 'laminate-tour-dates-pro' ) . '"></label></p>';
			echo '<p style="display:flex;gap:10px;flex-wrap:wrap"><label style="flex:1 1 140px">' . esc_html__( 'Price', 'laminate-tour-dates-pro' ) . '<br><input type="text" class="widefat" name="' . esc_attr( $n ) . '[price]" value="' . esc_attr( $t['price'] ) . '" placeholder="£249"></label>';
			echo '<label style="flex:1 1 140px">' . esc_html__( 'Highlight', 'laminate-tour-dates-pro' ) . '<br><input type="text" class="widefat" name="' . esc_attr( $n ) . '[badge]" value="' . esc_attr( $t['badge'] ) . '" placeholder="' . esc_attr__( 'Most popular', 'laminate-tour-dates-pro' ) . '"></label>';
			echo '<label style="flex:1 1 140px">' . esc_html__( 'Status', 'laminate-tour-dates-pro' ) . '<br><select class="widefat" name="' . esc_attr( $n ) . '[status]">';
			foreach ( self::statuses() as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['status'], $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></label></p>';
			echo '<p><label>' . esc_html__( 'What\'s included (one per line)', 'laminate-tour-dates-pro' ) . '<br><textarea class="widefat" rows="3" name="' . esc_attr( $n ) . '[perks]" placeholder="' . esc_attr( "Premium standing ticket\nWatch soundcheck\nSigned tour poster" ) . '">' . esc_textarea( $t['perks'] ) . '</textarea></label></p>';
			echo '<p><label>' . esc_html__( 'Link to buy', 'laminate-tour-dates-pro' ) . '<br><input type="url" class="widefat" name="' . esc_attr( $n ) . '[url]" value="' . esc_attr( $t['url'] ) . '" placeholder="' . esc_attr__( 'The VIP page on your ticket company\'s site', 'laminate-tour-dates-pro' ) . '"></label></p>';
			if ( $woo ) {
				echo '<p><label>' . esc_html__( 'Or a WooCommerce product ID', 'laminate-tour-dates-pro' ) . '<br><input type="number" min="0" name="' . esc_attr( $n ) . '[product]" value="' . esc_attr( $t['product'] ? $t['product'] : '' ) . '"></label></p>';
			}
			echo '</fieldset>';
		}
	}

	/**
	 * Save the tiers.
	 *
	 * @param int $post_id Show.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['lamtdp_vip_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtdp_vip_nonce'] ) ), 'lamtdp_vip' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['lamtdp_vip'] ) && is_array( $_POST['lamtdp_vip'] ) ? wp_unslash( $_POST['lamtdp_vip'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
		$out = array();
		foreach ( array_slice( $raw, 0, self::MAX ) as $t ) {
			$name = isset( $t['name'] ) ? sanitize_text_field( $t['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$st    = isset( $t['status'] ) ? sanitize_key( $t['status'] ) : 'on';
			$out[] = array(
				'name'    => $name,
				'price'   => isset( $t['price'] ) ? sanitize_text_field( $t['price'] ) : '',
				'badge'   => isset( $t['badge'] ) ? sanitize_text_field( $t['badge'] ) : '',
				'perks'   => isset( $t['perks'] ) ? sanitize_textarea_field( $t['perks'] ) : '',
				'url'     => isset( $t['url'] ) ? esc_url_raw( $t['url'] ) : '',
				'product' => isset( $t['product'] ) ? absint( $t['product'] ) : 0,
				'status'  => isset( self::statuses()[ $st ] ) ? $st : 'on',
			);
		}
		if ( $out ) {
			update_post_meta( $post_id, '_lamtdp_vip', $out );
		} else {
			delete_post_meta( $post_id, '_lamtdp_vip' );
		}
	}

	/* ---------------------------------------------------------------- Fans */

	/**
	 * A "VIP packages" link in the row's details line when a show has packages on sale.
	 *
	 * @param string $html Earlier tags.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function row_tag( $html, $s ) {
		if ( $s['past'] ) {
			return $html;
		}
		foreach ( self::tiers( (int) $s['id'] ) as $t ) {
			if ( in_array( $t['status'], array( 'on', 'low' ), true ) ) {
				wp_enqueue_style( 'lamtdp-vip' );
				return $html . '<a class="lamtdp-vip-link" href="' . esc_url( $s['url'] . '#lamtdp-vip' ) . '"><svg viewBox="0 0 16 16" width="13" height="13" aria-hidden="true"><path d="M8 1.8l1.8 3.7 4 .6-2.9 2.8.7 4L8 11l-3.6 1.9.7-4L2.2 6.1l4-.6z" fill="currentColor"/></svg>' . esc_html__( 'VIP packages', 'laminate-tour-dates-pro' ) . '</a>';
			}
		}
		return $html;
	}

	/**
	 * VIP packages on the show page.
	 *
	 * @param string $html Earlier sections.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		$tiers = self::tiers( (int) $s['id'] );
		if ( ! $tiers || $s['past'] || 'cancelled' === $s['status'] ) {
			return $html;
		}
		wp_enqueue_style( 'lamtdp-vip' );
		$st   = self::statuses();
		$out  = '<section class="lamtdp-vip" id="lamtdp-vip" aria-labelledby="lamtdp-vip-' . (int) $s['id'] . '">';
		$out .= '<h2 class="lamtdp-vip__h" id="lamtdp-vip-' . (int) $s['id'] . '">' . esc_html( LAMTDP_Look::name( 'vip', __( 'VIP packages', 'laminate-tour-dates-pro' ) ) ) . '</h2>';
		$out .= '<div class="lamtdp-vip__grid">';
		foreach ( $tiers as $i => $t ) {
			$url   = self::buy_url( $t, $s );
			$open  = in_array( $t['status'], array( 'on', 'low' ), true ) && $url;
			$perks = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $t['perks'] ) ) );
			$woo   = $t['product'] && function_exists( 'wc_get_product' ) && strpos( $url, 'add-to-cart=' ) !== false;
			$out  .= '<article class="lamtdp-vip__tier is-' . esc_attr( $t['status'] ) . ( $t['badge'] ? ' is-featured' : '' ) . '" style="--i:' . (int) $i . '">';
			if ( $t['badge'] ) {
				$out .= '<p class="lamtdp-vip__badge">' . esc_html( $t['badge'] ) . '</p>';
			}
			$out .= '<h3 class="lamtdp-vip__name">' . esc_html( $t['name'] ) . '</h3>';
			if ( $t['price'] ) {
				$out .= '<p class="lamtdp-vip__price">' . esc_html( $t['price'] ) . '</p>';
			}
			if ( $perks ) {
				$out .= '<ul class="lamtdp-vip__perks">';
				foreach ( $perks as $p ) {
					$out .= '<li>' . esc_html( $p ) . '</li>';
				}
				$out .= '</ul>';
			}
			if ( 'low' === $t['status'] ) {
				$out .= '<p class="lamtdp-vip__low">' . esc_html( $st['low'] ) . '</p>';
			}
			if ( $open ) {
				$out .= '<a class="lamtd-btn' . ( $t['badge'] ? '' : ' lamtd-btn--line' ) . '" href="' . esc_url( $url ) . '"' . ( $woo ? '' : ' target="_blank" rel="noopener"' ) . '>' . esc_html( $woo ? __( 'Add to basket', 'laminate-tour-dates-pro' ) : __( 'Get VIP', 'laminate-tour-dates-pro' ) ) . '</a>';
			} else {
				$out .= '<span class="lamtd-btn lamtd-btn--line is-off" aria-disabled="true">' . esc_html( 'out' === $t['status'] ? $st['out'] : $st['soon'] ) . '</span>';
			}
			$out .= '</article>';
		}
		$out .= '</div>';
		$out .= '</section>';
		return $html . $out;
	}
}
