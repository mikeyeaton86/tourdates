<?php
/**
 * Header.
 *
 * @package LaminateSite
 */

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="screen-reader-text gs-skip" href="#main"><?php esc_html_e( 'Skip to content', 'laminate-site' ); ?></a>
<header class="gs-head">
	<div class="gs-wrap gs-head__in">
		<a class="gs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php esc_attr_e( 'Laminate Tour Dates, home', 'laminate-site' ); ?>">
			<?php echo lamsite_mark( 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
			<span>Laminate <b>Tour Dates</b></span>
		</a>
		<button class="gs-burger" aria-expanded="false" aria-controls="gs-nav"><span></span><span class="screen-reader-text"><?php esc_html_e( 'Menu', 'laminate-site' ); ?></span></button>
		<nav class="gs-nav" id="gs-nav" aria-label="<?php esc_attr_e( 'Main', 'laminate-site' ); ?>">
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'main',
					'container'      => false,
					'menu_class'     => 'gs-nav__list',
					'fallback_cb'    => 'lamsite_menu_fallback',
					'depth'          => 1,
				)
			);
			?>
			<a class="gs-btn gs-btn--sm" href="<?php echo esc_url( lamsite_page( 'pricing' ) ); ?>"><?php esc_html_e( 'Get Pro', 'laminate-site' ); ?></a>
		</nav>
	</div>
</header>
<?php
if ( lamsite_is_demo() ) {
	lamsite_demo_nav();
}
?>
<main id="main" class="gs-main">
