<?php
/**
 * Appearance > Gobo site setup: one button builds every page, menu and demo show,
 * so the site can be set up without a terminal. WP-CLI gets the same as "wp gobo-site setup".
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove the demo content (the plugin's sample tour and the site's past shows).
 */
function gobosite_reset_demo() {
	gobosite_unseed_demo();
	if ( class_exists( 'GOBOTD_Sample' ) ) {
		GOBOTD_Sample::remove();
	}
	$ids = get_posts(
		array(
			'post_type'      => 'gobotd_show',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_gobosite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

add_action(
	'admin_menu',
	function () {
		add_theme_page( __( 'Gobo site setup', 'gobo-site' ), __( 'Gobo site setup', 'gobo-site' ), 'manage_options', 'gobosite-setup', 'gobosite_setup_page' );
	}
);

/**
 * Nudge after the theme is switched on.
 */
add_action(
	'admin_notices',
	function () {
		if ( get_option( 'gobosite_built' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'appearance_page_gobosite-setup' === $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p><b>' . esc_html__( 'Gobo site theme is on.', 'gobo-site' ) . '</b> ' . esc_html__( 'One click builds the home page, live demo, pricing, docs and menus.', 'gobo-site' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'themes.php?page=gobosite-setup' ) ) . '">' . esc_html__( 'Set up the site', 'gobo-site' ) . '</a></p></div>';
	}
);

/**
 * The setup page.
 */
function gobosite_setup_page() {
	$log = array();
	if ( isset( $_POST['gobosite_do'] ) && check_admin_referer( 'gobosite_setup' ) && current_user_can( 'manage_options' ) ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // Placing the demo shows on the map takes about a second each.
		}
		if ( 'reset' === sanitize_key( wp_unslash( $_POST['gobosite_do'] ) ) ) {
			gobosite_reset_demo();
			$log[] = __( 'Removed the demo shows.', 'gobo-site' );
		}
		$log = array_merge( $log, gobosite_setup() );
		update_option( 'gobosite_built', time() );
	}
	$lite = gobosite_has( 'lite' );
	$pro  = gobosite_has( 'pro' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Gobo site setup', 'gobo-site' ); ?></h1>
		<p><?php esc_html_e( 'Builds (or rebuilds) every page of the Gobo website: home, live demo, pricing, docs, support, legal pages and the menus, plus the demo band\'s tour. Running it again updates the pages to the theme\'s latest words and never makes duplicates.', 'gobo-site' ); ?></p>
		<table class="widefat striped" style="max-width:640px">
			<tr><td><?php esc_html_e( 'Gobo Tour Dates (Lite)', 'gobo-site' ); ?></td><td><?php echo $lite ? '✅ ' . esc_html__( 'Active', 'gobo-site' ) : '❌ ' . esc_html__( 'Install and activate it first', 'gobo-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Gobo Tour Dates Pro', 'gobo-site' ); ?></td><td><?php echo $pro ? '✅ ' . esc_html__( 'Active', 'gobo-site' ) : '⚠️ ' . esc_html__( 'Not active: the Pro demo pages will be left out', 'gobo-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Freemius checkout', 'gobo-site' ); ?></td><td><?php echo gobosite_opt( 'fs_plan_id' ) ? '✅ ' . esc_html__( 'Ready', 'gobo-site' ) : '⚠️ ' . esc_html__( 'Add the plan ID in Appearance > Customize > Gobo site', 'gobo-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Coming soon page', 'gobo-site' ); ?></td><td><?php if ( gobosite_soon_on() ) : ?>🔒 <?php esc_html_e( 'On: visitors see the teaser. You see the full site while logged in.', 'gobo-site' ); ?><br><?php esc_html_e( 'Preview link for friends:', 'gobo-site' ); ?> <code style="user-select:all"><?php echo esc_html( gobosite_preview_url() ); ?></code><br><?php esc_html_e( 'To launch, untick it in Appearance > Customize > Gobo site.', 'gobo-site' ); ?><?php else : ?>🌍 <?php esc_html_e( 'Off: the site is public', 'gobo-site' ); ?><?php endif; ?></td></tr>
			<tr><td><?php esc_html_e( 'Search engines', 'gobo-site' ); ?></td><td><?php echo get_option( 'blog_public' ) ? '✅ ' . esc_html__( 'Allowed', 'gobo-site' ) : '⚠️ ' . esc_html__( 'Blocked: untick "Discourage search engines" in Settings > Reading when you launch', 'gobo-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Analytics', 'gobo-site' ); ?></td><td><?php echo gobosite_opt( 'cf_beacon' ) ? '✅ ' . esc_html__( 'Cloudflare Web Analytics is on (your own visits aren\'t counted while logged in)', 'gobo-site' ) : '⚠️ ' . esc_html__( 'Add your Cloudflare Web Analytics token in Appearance > Customize > Gobo site', 'gobo-site' ); ?></td></tr>
		</table>
		<form method="post" style="margin-top:20px">
			<?php wp_nonce_field( 'gobosite_setup' ); ?>
			<button class="button button-primary button-hero" name="gobosite_do" value="build" <?php disabled( ! $lite ); ?>><?php echo get_option( 'gobosite_built' ) ? esc_html__( 'Update the site', 'gobo-site' ) : esc_html__( 'Set up the site', 'gobo-site' ); ?></button>
			<button class="button button-hero" name="gobosite_do" value="reset" <?php disabled( ! $lite ); ?>><?php esc_html_e( 'Reset the demo tour', 'gobo-site' ); ?></button>
		</form>
		<p class="description"><?php esc_html_e( '"Reset the demo tour" clears visitors\' RSVPs and votes by reloading the demo shows. It can take a minute while the shows are placed on the map.', 'gobo-site' ); ?></p>
		<?php if ( $log ) : ?>
			<h2><?php esc_html_e( 'Done', 'gobo-site' ); ?></h2>
			<pre style="background:#fff;padding:12px;max-width:640px;max-height:320px;overflow:auto"><?php echo esc_html( implode( "\n", $log ) ); ?></pre>
			<p><a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View the site', 'gobo-site' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'gobo-site',
		new class() {
			/**
			 * Build or update the Gobo site's pages, menus and demo tour.
			 */
			public function setup() {
				gobosite_setup( array( 'WP_CLI', 'log' ) );
				update_option( 'gobosite_built', time() );
				WP_CLI::success( 'Done.' );
			}

			/**
			 * Remove and reload the demo tour (clears visitors' RSVPs and votes).
			 */
			public function reset() {
				gobosite_reset_demo();
				$this->setup();
			}
		}
	);
}
