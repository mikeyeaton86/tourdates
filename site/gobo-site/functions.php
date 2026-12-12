<?php
/**
 * Gobo Site theme.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

define( 'GOBOSITE_VER', '1.0.10' );
define( 'GOBOSITE_DIR', get_template_directory() );
define( 'GOBOSITE_URL', get_template_directory_uri() );

require GOBOSITE_DIR . '/inc/options.php';
require GOBOSITE_DIR . '/inc/demo-panel.php';
require GOBOSITE_DIR . '/inc/docs.php';
require GOBOSITE_DIR . '/inc/setup.php';
require GOBOSITE_DIR . '/inc/demo-seed.php';
require GOBOSITE_DIR . '/inc/admin.php';
require GOBOSITE_DIR . '/inc/launch.php';

add_action(
	'after_setup_theme',
	function () {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'responsive-embeds' );
		register_nav_menus(
			array(
				'main'   => __( 'Main menu', 'gobo-site' ),
				'footer' => __( 'Footer menu', 'gobo-site' ),
			)
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'gobo-site', GOBOSITE_URL . '/assets/site.css', array(), GOBOSITE_VER );
		wp_enqueue_script( 'gobo-site', GOBOSITE_URL . '/assets/site.js', array(), GOBOSITE_VER, true );
		wp_localize_script( 'gobo-site', 'goboSite', array( 'checkout' => gobosite_checkout_config() ) );
		if ( is_page_template( 'templates/pricing.php' ) && gobosite_opt( 'fs_product_id' ) && gobosite_opt( 'fs_plan_id' ) && gobosite_opt( 'fs_public_key' ) ) {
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
			echo '<link rel="preload" href="' . esc_url( GOBOSITE_URL . '/assets/fonts/' . $f . '.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
		}
		echo '<link rel="icon" href="' . esc_url( GOBOSITE_URL . '/assets/logomark.svg' ) . '" type="image/svg+xml">' . "\n";
	},
	1
);

/**
 * The Gobo logomark.
 *
 * @param int $size Pixels.
 * @return string SVG.
 */
function gobosite_mark( $size = 28 ) {
	static $n = 0;
	++$n;
	$id = 'gs-g' . $n;
	return '<svg class="gs-mark" aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6B6B"/><stop offset=".35" stop-color="#FFC93C"/><stop offset=".65" stop-color="#7AE582"/><stop offset="1" stop-color="#4CC9F0"/></linearGradient></defs><rect width="24" height="24" rx="7" fill="url(#' . $id . ')"/><circle cx="12" cy="12" r="8.5" fill="#0A1033"/><circle cx="12" cy="12" r="2.2" fill="#fff"/><circle cx="12" cy="7" r="1.5" fill="#fff"/><circle cx="16.33" cy="9.5" r="1.5" fill="#fff"/><circle cx="16.33" cy="14.5" r="1.5" fill="#fff"/><circle cx="12" cy="17" r="1.5" fill="#fff"/><circle cx="7.67" cy="14.5" r="1.5" fill="#fff"/><circle cx="7.67" cy="9.5" r="1.5" fill="#fff"/></svg>';
}

/**
 * URL of a page made by the setup script, by its slug.
 *
 * @param string $slug Page path.
 * @return string
 */
function gobosite_page( $slug ) {
	$p = get_page_by_path( $slug );
	return $p ? get_permalink( $p ) : home_url( '/' . $slug . '/' );
}

/**
 * Is a Gobo plugin active?
 *
 * @param string $which lite|pro.
 * @return bool
 */
function gobosite_has( $which ) {
	return 'pro' === $which ? defined( 'GOBOTDP_VERSION' ) : defined( 'GOBOTD_VERSION' );
}

/**
 * Fallback menu when none is set.
 */
function gobosite_menu_fallback() {
	$items = array(
		'features' => __( 'Features', 'gobo-site' ),
		'demo'     => __( 'Live demo', 'gobo-site' ),
		'pricing'  => __( 'Pricing', 'gobo-site' ),
		'docs'     => __( 'Docs', 'gobo-site' ),
		'support'  => __( 'Support', 'gobo-site' ),
	);
	echo '<ul class="gs-nav__list">';
	foreach ( $items as $slug => $label ) {
		$url = 'features' === $slug ? home_url( '/#features' ) : gobosite_page( $slug );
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
		if ( is_front_page() || gobosite_is_demo() || is_page_template( 'templates/pricing.php' ) ) {
			$c[] = 'gs-dark';
			if ( gobosite_is_demo() ) {
				$c[] = 'gs-demo-page';
			}
		} else {
			$c[] = 'gs-light';
		}
		return $c;
	}
);

/**
 * Hide the Gobo "Made with" badge on this site's own pages: the header already says it.
 */
add_filter( 'gobotd_home_url', fn() => home_url( '/' ) );

/**
 * [gobosite_support_email]: the support address from the Customizer, or support@ this domain.
 */
add_shortcode(
	'gobosite_support_email',
	function () {
		$e = gobosite_opt( 'support_email' );
		if ( ! $e ) {
			$e = 'support@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return esc_html( antispambot( $e ) );
	}
);
