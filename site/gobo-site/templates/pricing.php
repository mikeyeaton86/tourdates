<?php
/**
 * Template Name: Pricing
 *
 * Lite links to WordPress.org. Pro is a one-time licence sold through Freemius's
 * overlay checkout, which handles payment, sales tax, the licence key and updates.
 *
 * @package GoboSite
 */

get_header();
the_post();
$cur   = gobosite_opt( 'currency' );
$tiers = gobosite_tiers();
$ready = gobosite_opt( 'fs_product_id' ) && gobosite_opt( 'fs_plan_id' ) && gobosite_opt( 'fs_public_key' );
$days  = (int) gobosite_opt( 'refund_days' );
?>
<section class="gs-pricing">
	<div class="gs-wrap">
		<header class="gs-sechead gs-sechead--center">
			<p class="gs-label"><?php esc_html_e( 'Pricing', 'gobo-site' ); ?></p>
			<h1 class="gs-display gs-display--md"><?php esc_html_e( 'Pay once. Tour forever.', 'gobo-site' ); ?></h1>
			<p class="gs-lede"><?php echo esc_html( gobosite_opt( 'updates_note' ) ); ?></p>
		</header>

		<?php if ( ! $ready && current_user_can( 'manage_options' ) ) : ?>
			<p class="gs-admin-note"><?php esc_html_e( 'Only you can see this: the Buy buttons are switched off until you add your Freemius product ID, plan ID and public key in Appearance > Customize > Gobo site.', 'gobo-site' ); ?></p>
		<?php endif; ?>

		<div class="gs-plans">
			<article class="gs-plan gs-plan--lite">
				<h2>Lite</h2>
				<p class="gs-plan__price"><b><?php esc_html_e( 'Free', 'gobo-site' ); ?></b></p>
				<p class="gs-plan__sub"><?php esc_html_e( 'From the WordPress.org plugin directory', 'gobo-site' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Unlimited shows, tours and festivals', 'gobo-site' ); ?></li>
					<li><?php esc_html_e( 'Ticket badges and sold out stamp', 'gobo-site' ); ?></li>
					<li><?php esc_html_e( 'Show pages and filters', 'gobo-site' ); ?></li>
					<li><?php esc_html_e( 'Passcode for secret shows', 'gobo-site' ); ?></li>
					<li><?php esc_html_e( 'Every colour and font', 'gobo-site' ); ?></li>
				</ul>
				<a class="gs-btn gs-btn--line" href="<?php echo esc_url( gobosite_opt( 'wporg_url' ) ); ?>"><?php esc_html_e( 'Download Lite', 'gobo-site' ); ?></a>
			</article>
			<?php foreach ( $tiers as $i => $t ) : ?>
				<?php
				$unl   = 'unlimited' === $t['licenses'];
				$sites = $unl ? __( 'Unlimited sites', 'gobo-site' ) : sprintf( /* translators: %d: number of sites */ _n( '%d site', '%d sites', (int) $t['licenses'], 'gobo-site' ), (int) $t['licenses'] );
				?>
				<article class="gs-plan<?php echo 1 === $i ? ' gs-plan--hot' : ''; ?>">
					<?php if ( 1 === $i ) : ?>
						<p class="gs-plan__flag"><?php esc_html_e( 'Most popular', 'gobo-site' ); ?></p>
					<?php endif; ?>
					<h2>Pro <span><?php echo esc_html( $t['name'] ); ?></span></h2>
					<p class="gs-plan__price"><small><?php echo esc_html( $cur ); ?></small><b><?php echo esc_html( $t['price'] ); ?></b><small><?php esc_html_e( 'once', 'gobo-site' ); ?></small></p>
					<p class="gs-plan__sub"><?php echo esc_html( $sites ); ?></p>
					<ul>
						<li><?php esc_html_e( 'Everything in Lite', 'gobo-site' ); ?></li>
						<li><?php esc_html_e( 'Every Pro feature', 'gobo-site' ); ?></li>
						<li><?php esc_html_e( 'Lifetime updates', 'gobo-site' ); ?></li>
						<li><?php echo esc_html( 2 === $i ? __( 'Priority support', 'gobo-site' ) : __( 'Email support', 'gobo-site' ) ); ?></li>
						<li><?php esc_html_e( 'No Gobo branding', 'gobo-site' ); ?></li>
					</ul>
					<button type="button" class="gs-btn <?php echo 1 === $i ? 'gs-btn--grad' : ''; ?>" data-gs-buy="<?php echo esc_attr( (string) $t['licenses'] ); ?>"<?php disabled( ! $ready ); ?>><?php echo $ready ? esc_html__( 'Buy now', 'gobo-site' ) : esc_html__( 'Coming soon', 'gobo-site' ); ?></button>
				</article>
			<?php endforeach; ?>
		</div>

		<dl class="gs-credits gs-credits--pricing">
			<div><dt><?php esc_html_e( 'Payment', 'gobo-site' ); ?></dt><dd><?php esc_html_e( 'Card or PayPal, with sales tax and VAT worked out for your country', 'gobo-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Licence', 'gobo-site' ); ?></dt><dd><?php esc_html_e( 'Your key arrives by email straight away', 'gobo-site' ); ?></dd></div>
			<?php if ( $days ) : ?>
			<div><dt><?php esc_html_e( 'Refunds', 'gobo-site' ); ?></dt><dd>
				<?php
				/* translators: %d: days */
				printf( esc_html__( '%d days, no questions asked', 'gobo-site' ), (int) $days );
				?>
			</dd></div>
			<?php endif; ?>
		</dl>

		<div class="gs-prose gs-prose--narrow gs-faq">
			<?php the_content(); ?>
		</div>
	</div>
</section>
<?php
get_footer();
