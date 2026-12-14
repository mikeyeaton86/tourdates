<?php
/**
 * A show page in the demo. The plugin fills the content.
 *
 * @package LaminateSite
 */

get_header();
the_post();
?>
<div class="gs-wrap gs-demo gs-demo--show">
	<p class="gs-label"><a href="<?php echo esc_url( lamsite_page( 'demo' ) ); ?>"><?php esc_html_e( 'Live demo', 'laminate-site' ); ?></a> · <?php esc_html_e( 'Show page', 'laminate-site' ); ?></p>
	<div class="gs-demo__stage"><?php the_content(); ?></div>
</div>
<?php
get_footer();
