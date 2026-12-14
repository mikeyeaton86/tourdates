<?php
/**
 * Laminate Site theme.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

define( 'LAMSITE_VER', '1.0.15' );
define( 'LAMSITE_DIR', get_template_directory() );
define( 'LAMSITE_URL', get_template_directory_uri() );

require LAMSITE_DIR . '/inc/options.php';
require LAMSITE_DIR . '/inc/demo-panel.php';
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
	return '<svg class="gs-mark" aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient></defs><rect width="24" height="24" rx="7" fill="url(#' . $id . ')"/><rect x="6.5" y="4" width="11" height="16" rx="2.6" fill="#0A1033"/><rect x="10" y="6" width="4" height="1.4" rx=".7" fill="#fff"/><circle cx="12" cy="11.6" r="2.4" fill="#fff"/><rect x="8.8" y="15.6" width="6.4" height="1.5" rx=".75" fill="#fff"/></svg>';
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
