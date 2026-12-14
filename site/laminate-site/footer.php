<?php
/**
 * Footer.
 *
 * @package LaminateSite
 */

?>
</main>
<footer class="gs-foot">
	<div class="gs-strip" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
	<div class="gs-wrap gs-foot__in">
		<div class="gs-foot__brand">
			<a class="gs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo lamsite_mark( 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>Laminate <b>Tour Dates</b></span></a>
			<p><?php esc_html_e( 'Tour dates for bands, comedians and theatre companies. On your own WordPress site.', 'laminate-site' ); ?></p>
		</div>
		<dl class="gs-credits">
			<div><dt><?php esc_html_e( 'Product', 'laminate-site' ); ?></dt><dd><a href="<?php echo esc_url( home_url( '/#features' ) ); ?>"><?php esc_html_e( 'Features', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'demo' ) ); ?>"><?php esc_html_e( 'Live demo', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'pricing' ) ); ?>"><?php esc_html_e( 'Pricing', 'laminate-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Help', 'laminate-site' ); ?></dt><dd><a href="<?php echo esc_url( lamsite_page( 'docs' ) ); ?>"><?php esc_html_e( 'Docs', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'support' ) ); ?>"><?php esc_html_e( 'Support', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'changelog' ) ); ?>"><?php esc_html_e( 'Changelog', 'laminate-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Get it', 'laminate-site' ); ?></dt><dd><a href="<?php echo esc_url( lamsite_opt( 'wporg_url' ) ); ?>"><?php esc_html_e( 'Lite on WordPress.org', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'pricing' ) ); ?>"><?php esc_html_e( 'Buy Pro', 'laminate-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Legal', 'laminate-site' ); ?></dt><dd><a href="<?php echo esc_url( lamsite_page( 'privacy' ) ); ?>"><?php esc_html_e( 'Privacy', 'laminate-site' ); ?></a><a href="<?php echo esc_url( lamsite_page( 'terms' ) ); ?>"><?php esc_html_e( 'Licence terms', 'laminate-site' ); ?></a></dd></div>
		</dl>
	</div>
	<div class="gs-wrap gs-foot__small">© <?php echo esc_html( gmdate( 'Y' ) ); ?> Laminate Tour Dates</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
