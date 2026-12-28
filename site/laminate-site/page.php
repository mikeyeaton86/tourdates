<?php
/**
 * Pages. Docs pages get the docs layout; demo pages get the full-width demo layout.
 *
 * @package LaminateSite
 */

get_header();
the_post();
if ( lamsite_is_docs() ) :
	$root = lamsite_docs_root();
	?>
	<div class="gs-wrap gs-docs">
		<aside class="gs-docs__side"><?php lamsite_docs_sidebar(); ?></aside>
		<article class="gs-docs__main gs-prose">
			<p class="gs-label"><?php echo esc_html( get_queried_object_id() === $root->ID ? __( 'Docs', 'laminate-site' ) : get_post_meta( get_the_ID(), '_lamsite_group', true ) ); ?></p>
			<h1 class="gs-h1"><?php the_title(); ?></h1>
			<?php the_content(); ?>
			<?php
			if ( get_queried_object_id() === $root->ID ) {
				lamsite_docs_index();
			}
			lamsite_docs_pager();
			?>
			<p class="gs-docs__help"><?php esc_html_e( 'Still stuck?', 'laminate-site' ); ?> <a href="<?php echo esc_url( lamsite_page( 'support' ) ); ?>"><?php esc_html_e( 'Ask for help', 'laminate-site' ); ?></a></p>
		</article>
	</div>
<?php elseif ( lamsite_is_demo() || lamsite_is_try() ) : ?>
	<div class="gs-wrap gs-demo">
		<header class="gs-demo__head">
			<p class="gs-label"><?php echo lamsite_is_try() ? esc_html__( 'Private', 'laminate-site' ) : esc_html__( 'Live demo', 'laminate-site' ); ?><?php echo get_post_meta( get_the_ID(), '_lamsite_pro', true ) ? ' · <i class="gs-pro">Pro</i>' : ''; ?></p>
			<?php if ( get_post_meta( get_the_ID(), '_lamsite_own', true ) ) : ?>
				<h1 class="screen-reader-text"><?php the_title(); ?></h1>
			<?php else : ?>
				<h1 class="gs-h1"><?php the_title(); ?></h1>
				<?php if ( has_excerpt() ) : ?>
					<p class="gs-lede"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</header>
		<div class="gs-demo__stage"><?php the_content(); ?></div>
	</div>
<?php else : ?>
	<div class="gs-wrap gs-page">
		<article class="gs-prose">
			<h1 class="gs-h1"><?php the_title(); ?></h1>
			<?php the_content(); ?>
		</article>
	</div>
	<?php
endif;
get_footer();
