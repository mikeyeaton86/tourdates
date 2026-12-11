<?php
/**
 * Pages. Docs pages get the docs layout; demo pages get the full-width demo layout.
 *
 * @package GoboSite
 */

get_header();
the_post();
if ( gobosite_is_docs() ) :
	$root = gobosite_docs_root();
	?>
	<div class="gs-wrap gs-docs">
		<aside class="gs-docs__side"><?php gobosite_docs_sidebar(); ?></aside>
		<article class="gs-docs__main gs-prose">
			<p class="gs-label"><?php echo esc_html( get_queried_object_id() === $root->ID ? __( 'Docs', 'gobo-site' ) : get_post_meta( get_the_ID(), '_gobosite_group', true ) ); ?></p>
			<h1 class="gs-h1"><?php the_title(); ?></h1>
			<?php the_content(); ?>
			<?php
			if ( get_queried_object_id() === $root->ID ) {
				gobosite_docs_index();
			}
			gobosite_docs_pager();
			?>
			<p class="gs-docs__help"><?php esc_html_e( 'Still stuck?', 'gobo-site' ); ?> <a href="<?php echo esc_url( gobosite_page( 'support' ) ); ?>"><?php esc_html_e( 'Ask for help', 'gobo-site' ); ?></a></p>
		</article>
	</div>
<?php elseif ( gobosite_is_demo() ) : ?>
	<div class="gs-wrap gs-demo">
		<header class="gs-demo__head">
			<p class="gs-label"><?php esc_html_e( 'Live demo', 'gobo-site' ); ?><?php echo get_post_meta( get_the_ID(), '_gobosite_pro', true ) ? ' · <i class="gs-pro">Pro</i>' : ''; ?></p>
			<?php if ( get_post_meta( get_the_ID(), '_gobosite_own', true ) ) : ?>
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
