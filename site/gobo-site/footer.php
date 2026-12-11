<?php
/**
 * Footer.
 *
 * @package GoboSite
 */

?>
</main>
<footer class="gs-foot">
	<div class="gs-strip" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
	<div class="gs-wrap gs-foot__in">
		<div class="gs-foot__brand">
			<a class="gs-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo gobosite_mark( 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>Gobo <b>Tour Dates</b></span></a>
			<p><?php esc_html_e( 'Tour dates for bands, comedians and theatre companies. On your own WordPress site.', 'gobo-site' ); ?></p>
		</div>
		<dl class="gs-credits">
			<div><dt><?php esc_html_e( 'Product', 'gobo-site' ); ?></dt><dd><a href="<?php echo esc_url( home_url( '/#features' ) ); ?>"><?php esc_html_e( 'Features', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'demo' ) ); ?>"><?php esc_html_e( 'Live demo', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'pricing' ) ); ?>"><?php esc_html_e( 'Pricing', 'gobo-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Help', 'gobo-site' ); ?></dt><dd><a href="<?php echo esc_url( gobosite_page( 'docs' ) ); ?>"><?php esc_html_e( 'Docs', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'support' ) ); ?>"><?php esc_html_e( 'Support', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'changelog' ) ); ?>"><?php esc_html_e( 'Changelog', 'gobo-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Get it', 'gobo-site' ); ?></dt><dd><a href="<?php echo esc_url( gobosite_opt( 'wporg_url' ) ); ?>"><?php esc_html_e( 'Lite on WordPress.org', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'pricing' ) ); ?>"><?php esc_html_e( 'Buy Pro', 'gobo-site' ); ?></a></dd></div>
			<div><dt><?php esc_html_e( 'Legal', 'gobo-site' ); ?></dt><dd><a href="<?php echo esc_url( gobosite_page( 'privacy' ) ); ?>"><?php esc_html_e( 'Privacy', 'gobo-site' ); ?></a><a href="<?php echo esc_url( gobosite_page( 'terms' ) ); ?>"><?php esc_html_e( 'Licence terms', 'gobo-site' ); ?></a></dd></div>
		</dl>
	</div>
	<div class="gs-wrap gs-foot__small">© <?php echo esc_html( gmdate( 'Y' ) ); ?> Gobo Tour Dates</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
