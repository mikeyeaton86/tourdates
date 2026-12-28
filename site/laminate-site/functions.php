<?php
/**
 * Laminate Site theme.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

define( 'LAMSITE_VER', '1.0.32' );
define( 'LAMSITE_DIR', get_template_directory() );
define( 'LAMSITE_URL', get_template_directory_uri() );

require LAMSITE_DIR . '/inc/options.php';
require LAMSITE_DIR . '/inc/demo-panel.php';
require LAMSITE_DIR . '/inc/try-customize.php';
require LAMSITE_DIR . '/inc/docs.php';
require LAMSITE_DIR . '/inc/setup.php';
require LAMSITE_DIR . '/inc/demo-seed.php';
require LAMSITE_DIR . '/inc/admin.php';
require LAMSITE_DIR . '/inc/launch.php';

add_action(
	'after_setup_theme',
	function () {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'responsive-embeds' );
		register_nav_menus(
			array(
				'main'   => __( 'Main menu', 'laminate-site' ),
				'footer' => __( 'Footer menu', 'laminate-site' ),
			)
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'laminate-site', LAMSITE_URL . '/assets/site.css', array(), LAMSITE_VER );
		wp_enqueue_script( 'laminate-site', LAMSITE_URL . '/assets/site.js', array(), LAMSITE_VER, true );
		wp_localize_script( 'laminate-site', 'lamSite', array( 'checkout' => lamsite_checkout_config() ) );
		if ( is_page_template( 'templates/pricing.php' ) && lamsite_opt( 'fs_product_id' ) && lamsite_opt( 'fs_plan_id' ) && lamsite_opt( 'fs_public_key' ) ) {
			// Freemius overlay checkout. Must load with the page so cart recovery links reopen it.
			wp_enqueue_script( 'freemius-checkout', 'https://checkout.freemius.com/js/v1/', array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceVersion.MissingVersion
		}
	}
);

/**
 * Preload the two theme fonts.
 */
add_action(
	'wp_head',
	function () {
		foreach ( array( 'inter-tight', 'inter' ) as $f ) {
			echo '<link rel="preload" href="' . esc_url( LAMSITE_URL . '/assets/fonts/' . $f . '.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
		}
		echo '<link rel="icon" href="' . esc_url( LAMSITE_URL . '/assets/logomark.svg' ) . '" type="image/svg+xml">' . "\n";
	},
	1
);

/**
 * The Laminate logomark.
 *
 * @param int $size Pixels.
 * @return string SVG.
 */
function lamsite_mark( $size = 28 ) {
	static $n = 0;
	++$n;
	$id = 'gs-g' . $n;
	return '<svg class="gs-mark" aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 100 100"><defs><linearGradient id="' . $id . 'a" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient><radialGradient id="' . $id . 'b" cx=".15" cy=".1" r=".7"><stop offset="0" stop-color="#FF5E7E" stop-opacity=".9"/><stop offset="1" stop-color="#FF5E7E" stop-opacity="0"/></radialGradient><radialGradient id="' . $id . 'c" cx=".95" cy=".95" r=".7"><stop offset="0" stop-color="#7B8CFF" stop-opacity=".85"/><stop offset="1" stop-color="#7B8CFF" stop-opacity="0"/></radialGradient></defs><rect width="100" height="100" rx="26" fill="url(#' . $id . 'a)"/><rect width="100" height="100" rx="26" fill="url(#' . $id . 'b)"/><rect width="100" height="100" rx="26" fill="url(#' . $id . 'c)"/><path fill="#fff" fill-rule="evenodd" d="M37.35 13.2H62.65A11.5 11.5 0 0 1 74.15 24.7V75.3A11.5 11.5 0 0 1 62.65 86.8H37.35A11.5 11.5 0 0 1 25.85 75.3V24.7A11.5 11.5 0 0 1 37.35 13.2ZM44.6 21.25H55.4A2.65 2.65 0 0 1 55.4 26.54H44.6A2.65 2.65 0 0 1 44.6 21.25ZM37.35 36.2H45.4V67.25H62.65V75.3H37.35Z"/></svg>';
}

/**
 * URL of a page made by the setup script, by its slug.
 *
 * @param string $slug Page path.
 * @return string
 */
function lamsite_page( $slug ) {
	$p = get_page_by_path( $slug );
	return $p ? get_permalink( $p ) : home_url( '/' . $slug . '/' );
}

/**
 * Is a Laminate plugin active?
 *
 * @param string $which lite|pro.
 * @return bool
 */
function lamsite_has( $which ) {
	return 'pro' === $which ? defined( 'LAMTDP_VERSION' ) : defined( 'LAMTD_VERSION' );
}

/**
 * Fallback menu when none is set.
 */
function lamsite_menu_fallback() {
	$items = array(
		'features' => __( 'Features', 'laminate-site' ),
		'demo'     => __( 'Live demo', 'laminate-site' ),
		'pricing'  => __( 'Pricing', 'laminate-site' ),
		'docs'     => __( 'Docs', 'laminate-site' ),
		'support'  => __( 'Support', 'laminate-site' ),
	);
	echo '<ul class="gs-nav__list">';
	foreach ( $items as $slug => $label ) {
		$url = 'features' === $slug ? home_url( '/#features' ) : lamsite_page( $slug );
		echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}
	echo '</ul>';
}

/**
 * Body class for the dark/light page look.
 */
add_filter(
	'body_class',
	function ( $c ) {
		if ( is_front_page() || lamsite_is_demo() || is_page_template( 'templates/pricing.php' ) ) {
			$c[] = 'gs-dark';
			if ( lamsite_is_demo() ) {
				$c[] = 'gs-demo-page';
			}
		} else {
			$c[] = 'gs-light';
		}
		return $c;
	}
);

/**
 * Hide the Laminate "Made with" badge on this site's own pages: the header already says it.
 */
add_filter( 'lamtd_home_url', fn() => home_url( '/' ) );

/**
 * [lamsite_shot name="shows" alt="..."]: a picture of a Laminate screen, from assets/docs.
 */
add_shortcode(
	'lamsite_shot',
	function ( $atts ) {
		$a = shortcode_atts(
			array(
				'name' => '',
				'alt'  => '',
			),
			$atts
		);
		$n = sanitize_file_name( $a['name'] );
		if ( ! $n || ! is_readable( get_theme_file_path( "assets/docs/$n.webp" ) ) ) {
			return '';
		}
		return '<figure class="gs-shot"><img src="' . esc_url( get_theme_file_uri( "assets/docs/$n.webp" ) ) . '" width="1600" height="1075" loading="lazy" decoding="async" alt="' . esc_attr( $a['alt'] ) . '"></figure>';
	}
);

/**
 * [lamsite_support_email]: the support address from the Customizer, or support@ this domain.
 */
add_shortcode(
	'lamsite_support_email',
	function () {
		$e = lamsite_opt( 'support_email' );
		if ( ! $e ) {
			$e = 'support@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return esc_html( antispambot( $e ) );
	}
);
