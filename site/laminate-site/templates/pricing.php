<?php
/**
 * Template Name: Pricing
 *
 * Lite links to WordPress.org. Pro is a one-time licence sold through Freemius's
 * overlay checkout, which handles payment, sales tax, the licence key and updates.
 *
 * @package LaminateSite
 */

get_header();
the_post();
$cur   = lamsite_opt( 'currency' );
$tiers = lamsite_tiers();
$ready = lamsite_opt( 'fs_product_id' ) && lamsite_opt( 'fs_plan_id' ) && lamsite_opt( 'fs_public_key' );
$days  = (int) lamsite_opt( 'refund_days' );
$hot   = (int) lamsite_opt( 'hot_tier' ) - 1;
?>
<section class="gs-pricing">
	<div class="gs-wrap">
		<header class="gs-sechead gs-sechead--center">
			<p class="gs-label"><?php esc_html_e( 'Pricing', 'laminate-site' ); ?></p>
			<h1 class="gs-display gs-display--md"><?php esc_html_e( 'Pay once. Tour forever.', 'laminate-site' ); ?></h1>
			<p class="gs-lede"><?php echo esc_html( lamsite_opt( 'updates_note' ) ); ?></p>
		</header>

		<?php if ( ! $ready && current_user_can( 'manage_options' ) ) : ?>
			<p class="gs-admin-note"><?php esc_html_e( 'Only you can see this: the Buy buttons are switched off until you add your Freemius product ID, plan ID and public key in Appearance > Customize > Laminate site.', 'laminate-site' ); ?></p>
		<?php endif; ?>

		<div class="gs-plans">
			<article class="gs-plan gs-plan--lite">
				<h2>Lite</h2>
				<p class="gs-plan__price"><b><?php esc_html_e( 'Free', 'laminate-site' ); ?></b></p>
				<p class="gs-plan__sub"><?php esc_html_e( 'From the WordPress.org plugin directory', 'laminate-site' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Unlimited shows, tours and festivals', 'laminate-site' ); ?></li>
					<li><?php esc_html_e( 'Ticket badges and sold out stamp', 'laminate-site' ); ?></li>
					<li><?php esc_html_e( 'Show pages and filters', 'laminate-site' ); ?></li>
					<li><?php esc_html_e( 'Passcode for secret shows', 'laminate-site' ); ?></li>
					<li><?php esc_html_e( 'Every colour and font', 'laminate-site' ); ?></li>
				</ul>
				<a class="gs-btn gs-btn--line" href="<?php echo esc_url( lamsite_opt( 'wporg_url' ) ); ?>"><?php esc_html_e( 'Download Lite', 'laminate-site' ); ?></a>
			</article>
			<?php foreach ( $tiers as $i => $t ) : ?>
				<?php
				$unl   = 'unlimited' === $t['licenses'];
				$sites = $unl ? __( 'Unlimited sites', 'laminate-site' ) : sprintf( /* translators: %d: number of sites */ _n( '%d site', '%d sites', (int) $t['licenses'], 'laminate-site' ), (int) $t['licenses'] );
				?>
				<article class="gs-plan<?php echo $hot === $i ? ' gs-plan--hot' : ''; ?>">
					<?php if ( $hot === $i ) : ?>
						<p class="gs-plan__flag"><?php esc_html_e( 'Most popular', 'laminate-site' ); ?></p>
					<?php endif; ?>
					<h2>Pro <span><?php echo esc_html( $t['name'] ); ?></span></h2>
					<p class="gs-plan__price"><small><?php echo esc_html( $cur ); ?></small><b><?php echo esc_html( $t['price'] ); ?></b><small><?php esc_html_e( 'once', 'laminate-site' ); ?></small></p>
					<p class="gs-plan__sub"><?php echo esc_html( $sites ); ?></p>
					<ul>
						<li><?php esc_html_e( 'Everything in Lite', 'laminate-site' ); ?></li>
						<li><?php esc_html_e( 'Every Pro feature', 'laminate-site' ); ?></li>
						<li><?php esc_html_e( 'Lifetime updates', 'laminate-site' ); ?></li>
						<li><?php echo esc_html( $i > 0 ? __( 'Priority support', 'laminate-site' ) : __( 'Email support', 'laminate-site' ) ); ?></li>
						<li><?php esc_html_e( 'No Laminate branding', 'laminate-site' ); ?></li>
					</ul>
					<button type="button" class="gs-btn <?php echo $hot === $i ? 'gs-btn--grad' : ''; ?>" data-gs-buy="<?php echo esc_attr( (string) $t['licenses'] ); ?>"<?php disabled( ! $ready ); ?>><?php echo $ready ? esc_html__( 'Buy now', 'laminate-site' ) : esc_html__( 'Coming soon', 'laminate-site' ); ?></button>
				</article>
			<?php endforeach; ?>
		</div>

		<?php
		if ( lamsite_opt( 'label_on' ) ) :
			$mail  = lamsite_opt( 'support_email' );
			$reach = $mail ? 'mailto:' . $mail . '?subject=' . rawurlencode( 'Laminate Pro label licence' ) : lamsite_page( 'support' );
			?>
			<aside class="gs-label-deal">
				<div>
					<h2>Pro <span><?php echo esc_html( lamsite_opt( 'label_title' ) ); ?></span></h2>
					<p><?php echo esc_html( lamsite_opt( 'label_text' ) ); ?></p>
				</div>
				<a class="gs-btn gs-btn--line" href="<?php echo esc_url( $reach ); ?>"><?php echo esc_html( lamsite_opt( 'label_button' ) ); ?></a>
			</aside>
		<?php endif; ?>

		<dl class="gs-credits gs-credits--pricing">
			<div><dt><?php esc_html_e( 'Payment', 'laminate-site' ); ?></dt><dd><?php esc_html_e( 'Card or PayPal, with sales tax and VAT worked out for your country', 'laminate-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Licence', 'laminate-site' ); ?></dt><dd><?php esc_html_e( 'Your key arrives by email straight away', 'laminate-site' ); ?></dd></div>
			<?php if ( $days ) : ?>
			<div><dt><?php esc_html_e( 'Refunds', 'laminate-site' ); ?></dt><dd>
				<?php
				/* translators: %d: days */
				printf( esc_html__( '%d days, no questions asked', 'laminate-site' ), (int) $days );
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
