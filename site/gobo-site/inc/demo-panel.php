<?php
/**
 * The live demo's style panel. Visitors restyle the real plugin in their own browser:
 * the panel only changes CSS variables on the page, so nothing is ever saved on the site.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Does this page get the style panel? The demo pages and every show page.
 *
 * @return bool
 */
function gobosite_is_demo() {
	if ( is_singular( 'gobotd_show' ) ) {
		return true;
	}
	if ( ! is_page() ) {
		return false;
	}
	$demo = get_page_by_path( 'demo' );
	if ( ! $demo ) {
		return false;
	}
	$id = get_queried_object_id();
	return $id === $demo->ID || in_array( $demo->ID, get_post_ancestors( $id ), true );
}

/**
 * Every preset's full palette and gradient, straight from the plugin, so the panel
 * always matches what an artist would get.
 *
 * @return array
 */
function gobosite_presets() {
	if ( ! class_exists( 'GOBOTD_Settings' ) ) {
		return array();
	}
	$out = array();
	$st  = GOBOTD_Settings::style_defaults();
	foreach ( GOBOTD_Settings::presets() as $key => $p ) {
		$pal         = GOBOTD_Settings::palette( $key, array() );
		$out[ $key ] = array(
			'label' => $p['label'],
			'pal'   => $pal,
			'grad'  => GOBOTD_Settings::gradient( $pal, $st ),
		);
	}
	return $out;
}

/**
 * Fonts offered in the panel. The plugin itself offers every Google font; this is a short list.
 *
 * @return array
 */
function gobosite_demo_fonts() {
	return array( 'Inter Tight', 'Inter', 'Archivo', 'Space Grotesk', 'DM Sans', 'Manrope', 'Syne', 'Anton', 'Bebas Neue', 'Bodoni Moda', 'Playfair Display', 'Fraunces', 'Jost', 'Outfit', 'Space Mono', 'IBM Plex Mono' );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! gobosite_is_demo() ) {
			return;
		}
		wp_enqueue_script( 'gobo-site-panel', GOBOSITE_URL . '/assets/panel.js', array(), GOBOSITE_VER, true );
		wp_localize_script(
			'gobo-site-panel',
			'goboPanel',
			array(
				'presets' => gobosite_presets(),
				'fonts'   => gobosite_demo_fonts(),
				'start'   => class_exists( 'GOBOTD_Settings' ) ? GOBOTD_Settings::value( 'preset' ) : 'stadium',
			)
		);
	},
	20
);

/**
 * Demo sub-navigation: one link per demo page.
 */
function gobosite_demo_nav() {
	$demo = get_page_by_path( 'demo' );
	if ( ! $demo ) {
		return;
	}
	$kids = get_pages(
		array(
			'parent'      => $demo->ID,
			'sort_column' => 'menu_order',
		)
	);
	$cur  = get_queried_object_id();
	echo '<nav class="gs-demonav" aria-label="' . esc_attr__( 'Demo pages', 'gobo-site' ) . '"><div class="gs-wrap gs-demonav__in">';
	echo '<a href="' . esc_url( get_permalink( $demo ) ) . '"' . ( $cur === $demo->ID ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Tour dates', 'gobo-site' ) . '</a>';
	foreach ( $kids as $k ) {
		$pro = get_post_meta( $k->ID, '_gobosite_pro', true );
		echo '<a href="' . esc_url( get_permalink( $k ) ) . '"' . ( $cur === $k->ID ? ' aria-current="page"' : '' ) . '>' . esc_html( $k->post_title ) . ( $pro ? ' <i class="gs-pro">Pro</i>' : '' ) . '</a>';
	}
	echo '</div></nav>';
}
