<?php
/**
 * Not found.
 *
 * @package GoboSite
 */

get_header();
?>
<div class="gs-wrap gs-page gs-404">
	<p class="gs-label">404</p>
	<h1 class="gs-h1"><?php esc_html_e( 'This show was cancelled.', 'gobo-site' ); ?></h1>
	<p class="gs-lede"><?php esc_html_e( 'The page you wanted isn\'t here. The rest of the tour is.', 'gobo-site' ); ?></p>
	<p><a class="gs-btn" href="<?php echo esc_url( gobosite_page( 'demo' ) ); ?>"><?php esc_html_e( 'See the live demo', 'gobo-site' ); ?></a> <a class="gs-btn gs-btn--line" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'gobo-site' ); ?></a></p>
</div>
<?php
get_footer();
