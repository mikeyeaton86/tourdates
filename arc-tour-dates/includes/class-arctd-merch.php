<?php
/**
 * Merch: simple product cards that link to wherever the artist sells (Bandcamp, Big Cartel, a store page).
 * Store sync (Shopify, WooCommerce) lives in Arc Pro.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merch post type, fields, list output, shortcode and block.
 */
class ARCTD_Merch {

	const TYPE = 'arctd_merch';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ) );
		add_shortcode( 'arc_merch', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register the post type, its fields and the block.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Merch', 'arc-tour-dates' ),
					'singular_name' => __( 'Merch item', 'arc-tour-dates' ),
					'add_new'       => __( 'Add merch', 'arc-tour-dates' ),
					'add_new_item'  => __( 'Add merch item', 'arc-tour-dates' ),
					'edit_item'     => __( 'Edit merch item', 'arc-tour-dates' ),
					'all_items'     => __( 'Merch', 'arc-tour-dates' ),
					'not_found'     => __( 'No merch yet.', 'arc-tour-dates' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'edit.php?post_type=' . ARCTD_Post_Types::SHOW,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'thumbnail', 'page-attributes' ),
			)
		);
		foreach ( array( 'price', 'was', 'url', 'label' ) as $key ) {
			register_post_meta(
				self::TYPE,
				'_arctd_' . $key,
				array(
					'single'            => true,
					'type'              => 'string',
					'show_in_rest'      => true,
					'sanitize_callback' => 'url' === $key ? 'esc_url_raw' : ( 'label' === $key ? 'sanitize_text_field' : array( __CLASS__, 'money' ) ),
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
		register_block_type(
			ARCTD_DIR . 'blocks/merch',
			array(
				'render_callback' => array( __CLASS__, 'block' ),
			)
		);
	}

	/**
	 * A price as a plain number string, or ''.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function money( $v ) {
		$v = str_replace( ',', '.', preg_replace( '/[^0-9.,]/', '', (string) $v ) );
		return is_numeric( $v ) ? (string) round( (float) $v, 2 ) : '';
	}

	/**
	 * Fields box.
	 */
	public static function meta_box() {
		add_meta_box( 'arctd_merch', __( 'Item', 'arc-tour-dates' ), array( __CLASS__, 'box' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Render the fields box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box( $post ) {
		wp_nonce_field( 'arctd_merch', 'arctd_merch_nonce' );
		$v   = static function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, '_arctd_' . $k, true );
		};
		$cur = ARCTD_Settings::value( 'currency' );
		?>
		<div class="arctd-grid">
			<label><span><?php esc_html_e( 'Price', 'arc-tour-dates' ); ?> <em>(<?php echo esc_html( $cur ); ?>)</em></span><input type="text" inputmode="decimal" name="arctd_merch[price]" value="<?php echo esc_attr( $v( 'price' ) ); ?>" placeholder="30"></label>
			<label><span><?php esc_html_e( 'Was', 'arc-tour-dates' ); ?> <em><?php esc_html_e( '(optional, shows a discount)', 'arc-tour-dates' ); ?></em></span><input type="text" inputmode="decimal" name="arctd_merch[was]" value="<?php echo esc_attr( $v( 'was' ) ); ?>" placeholder="40"></label>
			<label class="arctd-wide"><span><?php esc_html_e( 'Shop link', 'arc-tour-dates' ); ?></span><input type="url" name="arctd_merch[url]" value="<?php echo esc_attr( $v( 'url' ) ); ?>" placeholder="https://"></label>
			<label><span><?php esc_html_e( 'Small label', 'arc-tour-dates' ); ?> <em><?php esc_html_e( '(optional)', 'arc-tour-dates' ); ?></em></span><input type="text" name="arctd_merch[label]" value="<?php echo esc_attr( $v( 'label' ) ); ?>" placeholder="<?php esc_attr_e( 'Tour exclusive', 'arc-tour-dates' ); ?>"></label>
		</div>
		<p class="arctd-hint"><?php esc_html_e( 'Set the photo as the featured image. Use "Order" to sort items. Photos look best on one plain background.', 'arc-tour-dates' ); ?></p>
		<?php
	}

	/**
	 * Save fields.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['arctd_merch_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['arctd_merch_nonce'] ), 'arctd_merch' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['arctd_merch'] ) ? wp_unslash( (array) $_POST['arctd_merch'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		update_post_meta( $post_id, '_arctd_price', self::money( isset( $in['price'] ) ? $in['price'] : '' ) );
		update_post_meta( $post_id, '_arctd_was', self::money( isset( $in['was'] ) ? $in['was'] : '' ) );
		update_post_meta( $post_id, '_arctd_url', esc_url_raw( isset( $in['url'] ) ? $in['url'] : '' ) );
		update_post_meta( $post_id, '_arctd_label', sanitize_text_field( isset( $in['label'] ) ? $in['label'] : '' ) );
	}

	/**
	 * Format a price with the site currency.
	 *
	 * @param string $n Number.
	 * @return string
	 */
	private static function fmt( $n ) {
		$n = (float) $n;
		return ARCTD_Settings::value( 'currency' ) . ( floor( $n ) === $n ? number_format_i18n( $n ) : number_format_i18n( $n, 2 ) );
	}

	/**
	 * Merch grid.
	 *
	 * @param array $args limit, title.
	 * @return string
	 */
	public static function grid( $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'limit' => 0,
				'title' => '',
			)
		);
		$items = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $args['limit'] ? absint( $args['limit'] ) : 50,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
			)
		);
		if ( ! $items ) {
			return '';
		}
		ARCTD_Render::enqueue();
		$mode = ARCTD_Settings::value( 'merch_discount' );
		$html = '<div class="arctd arctd-merch ' . esc_attr( ARCTD_Settings::style_classes() ) . '">';
		if ( $args['title'] ) {
			$html .= '<h2 class="arctd-merch__title">' . esc_html( $args['title'] ) . '</h2>';
		}
		$html .= '<ul class="arctd-merch__grid">';
		foreach ( $items as $p ) {
			$price = (string) get_post_meta( $p->ID, '_arctd_price', true );
			$was   = (string) get_post_meta( $p->ID, '_arctd_was', true );
			$url   = (string) get_post_meta( $p->ID, '_arctd_url', true );
			$label = (string) get_post_meta( $p->ID, '_arctd_label', true );
			$sale  = '' !== $price && '' !== $was && (float) $was > (float) $price;
			$img   = get_the_post_thumbnail(
				$p->ID,
				'medium_large',
				array(
					'class'   => 'arctd-merch__img',
					'loading' => 'lazy',
				)
			);
			$tag   = $url ? 'a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"' : 'div';
			$html .= '<li class="arctd-merch__item"><' . $tag . ' class="arctd-merch__card">';
			$html .= '<span class="arctd-merch__photo">' . ( $img ? $img : '' );
			if ( $sale && 'off' !== $mode ) {
				$off = 'amount' === $mode
					/* translators: %s: amount saved */
					? sprintf( __( 'Save %s', 'arc-tour-dates' ), self::fmt( (float) $was - (float) $price ) )
					/* translators: %d: percent off */
					: sprintf( __( '%d%% off', 'arc-tour-dates' ), round( ( 1 - (float) $price / (float) $was ) * 100 ) );
				$html .= '<span class="arctd-merch__off">' . esc_html( $off ) . '</span>';
			}
			$html .= '</span>';
			if ( $label ) {
				$html .= '<span class="arctd-merch__label">' . esc_html( $label ) . '</span>';
			}
			$html .= '<span class="arctd-merch__name">' . esc_html( get_the_title( $p ) ) . '</span>';
			if ( '' !== $price ) {
				$html .= '<span class="arctd-merch__price">' . ( $sale ? '<s>' . esc_html( self::fmt( $was ) ) . '</s> ' : '' ) . '<b>' . esc_html( self::fmt( $price ) ) . '</b></span>';
			}
			if ( $url ) {
				$html .= '<span class="arctd-btn arctd-btn--line arctd-merch__btn">' . esc_html__( 'Buy', 'arc-tour-dates' ) . ' <span aria-hidden="true">↗</span></span>';
			}
			$html .= '</' . ( $url ? 'a' : 'div' ) . '></li>';
		}
		$html .= '</ul>' . ( ARCTD_Settings::value( 'badge' ) && ! has_action( 'arctd_pro_loaded' ) ? ARCTD_Render::made_with() : '' ) . '</div>';
		return $html;
	}

	/**
	 * [arc_merch limit="6" title="Tour merch"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit' => 0,
				'title' => '',
			),
			$atts,
			'arc_merch'
		);
		return self::grid(
			array(
				'limit' => absint( $atts['limit'] ),
				'title' => sanitize_text_field( $atts['title'] ),
			)
		);
	}

	/**
	 * Block render.
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	public static function block( $attrs ) {
		return self::shortcode( (array) $attrs );
	}
}
