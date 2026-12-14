<?php
/**
 * Template Name: Thanks for buying
 *
 * @package LaminateSite
 */

get_header();
the_post();
?>
<div class="gs-wrap gs-page gs-thanks">
	<p class="gs-label"><?php esc_html_e( 'You\'re on the list', 'laminate-site' ); ?></p>
	<h1 class="gs-display gs-display--md"><?php the_title(); ?></h1>
	<div class="gs-prose"><?php the_content(); ?></div>
</div>
<?php
get_footer();
