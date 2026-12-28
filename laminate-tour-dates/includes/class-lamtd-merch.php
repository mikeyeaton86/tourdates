<?php
/**
 * Merch: simple product cards that link to wherever the artist sells (Bandcamp, Big Cartel, a store page).
 * Store sync (Shopify, WooCommerce) lives in Laminate Pro.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merch post type, fields, list output, shortcode and block.
 */
class LAMTD_Merch {

	const TYPE = 'lamtd_merch';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save' ) );
		add_shortcode( 'laminate_merch', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register the post type, its fields and the block.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Merch', 'laminate-tour-dates' ),
					'singular_name' => __( 'Merch item', 'laminate-tour-dates' ),
					'add_new'       => __( 'Add merch', 'laminate-tour-dates' ),
					'add_new_item'  => __( 'Add merch item', 'laminate-tour-dates' ),
					'edit_item'     => __( 'Edit merch item', 'laminate-tour-dates' ),
					'all_items'     => __( 'Merch', 'laminate-tour-dates' ),
					'not_found'     => __( 'No merch yet.', 'laminate-tour-dates' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'edit.php?post_type=' . LAMTD_Post_Types::SHOW,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'thumbnail', 'page-attributes' ),
			)
		);
		foreach ( array( 'price', 'was', 'url', 'label' ) as $key ) {
			register_post_meta(
				self::TYPE,
				'_lamtd_' . $key,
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
			LAMTD_DIR . 'blocks/merch',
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
		add_meta_box( 'lamtd_merch', __( 'Item', 'laminate-tour-dates' ), array( __CLASS__, 'box' ), self::TYPE, 'normal', 'high' );
	}

	/**
	 * Render the fields box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box( $post ) {
		wp_nonce_field( 'lamtd_merch', 'lamtd_merch_nonce' );
		$v   = static function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, '_lamtd_' . $k, true );
		};
		$cur = LAMTD_Settings::value( 'currency' );
		?>
		<div class="lamtd-grid">
			<label><span><?php esc_html_e( 'Price', 'laminate-tour-dates' ); ?> <em>(<?php echo esc_html( $cur ); ?>)</em></span><input type="text" inputmode="decimal" name="lamtd_merch[price]" value="<?php echo esc_attr( $v( 'price' ) ); ?>" placeholder="30"></label>
			<label><span><?php esc_html_e( 'Was', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(optional, shows a discount)', 'laminate-tour-dates' ); ?></em></span><input type="text" inputmode="decimal" name="lamtd_merch[was]" value="<?php echo esc_attr( $v( 'was' ) ); ?>" placeholder="40"></label>
			<label class="lamtd-wide"><span><?php esc_html_e( 'Shop link', 'laminate-tour-dates' ); ?></span><input type="url" name="lamtd_merch[url]" value="<?php echo esc_attr( $v( 'url' ) ); ?>" placeholder="https://"></label>
			<label><span><?php esc_html_e( 'Small label', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(optional)', 'laminate-tour-dates' ); ?></em></span><input type="text" name="lamtd_merch[label]" value="<?php echo esc_attr( $v( 'label' ) ); ?>" placeholder="<?php esc_attr_e( 'Tour exclusive', 'laminate-tour-dates' ); ?>"></label>
		</div>
		<p class="lamtd-hint"><?php esc_html_e( 'Set the photo as the featured image. Use "Order" to sort items. Photos look best on one plain background: Laminate takes that background out so every card shows your "Merch photo background" colour. Transparent PNGs work too.', 'laminate-tour-dates' ); ?></p>
		<?php
	}

	/**
	 * Save fields.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['lamtd_merch_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lamtd_merch_nonce'] ), 'lamtd_merch' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['lamtd_merch'] ) ? wp_unslash( (array) $_POST['lamtd_merch'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		update_post_meta( $post_id, '_lamtd_price', self::money( isset( $in['price'] ) ? $in['price'] : '' ) );
		update_post_meta( $post_id, '_lamtd_was', self::money( isset( $in['was'] ) ? $in['was'] : '' ) );
		update_post_meta( $post_id, '_lamtd_url', esc_url_raw( isset( $in['url'] ) ? $in['url'] : '' ) );
		update_post_meta( $post_id, '_lamtd_label', sanitize_text_field( isset( $in['label'] ) ? $in['label'] : '' ) );
	}

	/**
	 * Format a price with the site currency.
	 *
	 * @param string $n Number.
	 * @return string
	 */
	private static function fmt( $n ) {
		$n = (float) $n;
		return LAMTD_Settings::value( 'currency' ) . ( floor( $n ) === $n ? number_format_i18n( $n ) : number_format_i18n( $n, 2 ) );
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
		LAMTD_Render::enqueue();
		LAMTD_Customize::enqueue();
		$mode  = LAMTD_Settings::value( 'merch_discount' );
		$style = wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
		$html  = '<div class="lamtd lamtd-merch ' . esc_attr( LAMTD_Settings::style_classes() ) . '">';
		if ( $args['title'] ) {
			$html .= '<h2 class="lamtd-merch__title">' . esc_html( $args['title'] ) . '</h2>';
		}
		$html .= '<ul class="lamtd-merch__grid">';
		foreach ( $items as $p ) {
			$price = (string) get_post_meta( $p->ID, '_lamtd_price', true );
			$was   = (string) get_post_meta( $p->ID, '_lamtd_was', true );
			$url   = (string) get_post_meta( $p->ID, '_lamtd_url', true );
			$label = (string) get_post_meta( $p->ID, '_lamtd_label', true );
			$sale  = '' !== $price && '' !== $was && (float) $was > (float) $price;
			$cut   = 'off' !== $style['merch_cutout'] ? LAMTD_Cutout::url( (int) get_post_thumbnail_id( $p->ID ) ) : '';
			$img   = $cut ? '<img class="lamtd-merch__img is-cutout" src="' . esc_url( $cut ) . '" alt="' . esc_attr( get_the_title( $p ) ) . '" loading="lazy">' : get_the_post_thumbnail(
				$p->ID,
				'medium_large',
				array(
					'class'   => 'lamtd-merch__img',
					'loading' => 'lazy',
				)
			);
			$tag   = $url ? 'a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"' : 'div';
			$html .= '<li class="lamtd-merch__item"><' . $tag . ' class="lamtd-merch__card">';
			$html .= '<span class="lamtd-merch__photo">' . ( $img ? $img : '' );
			if ( $sale && 'off' !== $mode ) {
				$off = 'amount' === $mode
					/* translators: %s: amount saved */
					? sprintf( __( 'Save %s', 'laminate-tour-dates' ), self::fmt( (float) $was - (float) $price ) )
					/* translators: %d: percent off */
					: sprintf( __( '%d%% off', 'laminate-tour-dates' ), round( ( 1 - (float) $price / (float) $was ) * 100 ) );
				$html .= '<span class="lamtd-merch__off">' . esc_html( $off ) . '</span>';
			}
			if ( $url && 'below' !== $style['merch_buy'] ) {
				$html .= '<span class="lamtd-btn lamtd-merch__buy"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span>' . esc_html__( 'Buy', 'laminate-tour-dates' ) . '</span></span>';
			}
			$html .= '</span>';
			if ( $label ) {
				$html .= '<span class="lamtd-merch__label">' . esc_html( $label ) . '</span>';
			}
			$html .= '<span class="lamtd-merch__name">' . esc_html( get_the_title( $p ) ) . '</span>';
			if ( '' !== $price ) {
				$html .= '<span class="lamtd-merch__price">' . ( $sale ? '<s>' . esc_html( self::fmt( $was ) ) . '</s> ' : '' ) . '<b>' . esc_html( self::fmt( $price ) ) . '</b></span>';
			}
			if ( $url && 'below' === $style['merch_buy'] ) {
				$html .= '<span class="lamtd-btn lamtd-btn--line lamtd-merch__btn">' . esc_html__( 'Buy', 'laminate-tour-dates' ) . '</span>';
			}
			$html .= '</' . ( $url ? 'a' : 'div' ) . '></li>';
		}
		$html .= '</ul>' . ( LAMTD_Settings::value( 'badge' ) ? LAMTD_Render::made_with() : '' ) . '</div>';
		return $html;
	}

	/**
	 * [laminate_merch limit="6" title="Tour merch"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit' => 0,
				'title' => '',
				'style' => '',
			),
			$atts,
			'laminate_merch'
		);
		return LAMTD_Kses::clean(
			LAMTD_Styles::wrap(
				$atts['style'],
				function () use ( $atts ) {
					return self::grid(
						array(
							'limit' => absint( $atts['limit'] ),
							'title' => sanitize_text_field( $atts['title'] ),
						)
					);
				}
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
