<?php
/**
 * Fallback template.
 *
 * @package LaminateSite
 */

get_header();
?>
<div class="gs-wrap gs-page">
	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class( 'gs-prose' ); ?>>
				<h1 class="gs-h1"><?php is_singular() ? the_title() : the_title( '<a href="' . esc_url( get_permalink() ) . '">', '</a>' ); ?></h1>
				<?php is_singular() ? the_content() : the_excerpt(); ?>
			</article>
		<?php endwhile; ?>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<h1 class="gs-h1"><?php esc_html_e( 'Nothing here', 'laminate-site' ); ?></h1>
		<p><a class="gs-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back home', 'laminate-site' ); ?></a></p>
	<?php endif; ?>
</div>
<?php
get_footer();
