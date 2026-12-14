<?php
/**
 * Appearance > Laminate site setup: one button builds every page, menu and demo show,
 * so the site can be set up without a terminal. WP-CLI gets the same as "wp laminate-site setup".
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove the demo content (the plugin's sample tour and the site's past shows).
 */
function lamsite_reset_demo() {
	lamsite_unseed_demo();
	if ( class_exists( 'LAMTD_Sample' ) ) {
		LAMTD_Sample::remove();
	}
	$ids = get_posts(
		array(
			'post_type'      => 'lamtd_show',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_lamsite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

add_action(
	'admin_menu',
	function () {
		add_theme_page( __( 'Laminate site setup', 'laminate-site' ), __( 'Laminate site setup', 'laminate-site' ), 'manage_options', 'lamsite-setup', 'lamsite_setup_page' );
	}
);

/**
 * Nudge after the theme is switched on.
 */
add_action(
	'admin_notices',
	function () {
		if ( get_option( 'lamsite_built' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'appearance_page_lamsite-setup' === $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p><b>' . esc_html__( 'Laminate site theme is on.', 'laminate-site' ) . '</b> ' . esc_html__( 'One click builds the home page, live demo, pricing, docs and menus.', 'laminate-site' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'themes.php?page=lamsite-setup' ) ) . '">' . esc_html__( 'Set up the site', 'laminate-site' ) . '</a></p></div>';
	}
);

/**
 * The setup page.
 */
function lamsite_setup_page() {
	$log = array();
	if ( isset( $_POST['lamsite_do'] ) && check_admin_referer( 'lamsite_setup' ) && current_user_can( 'manage_options' ) ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // Placing the demo shows on the map takes about a second each.
		}
		if ( 'reset' === sanitize_key( wp_unslash( $_POST['lamsite_do'] ) ) ) {
			lamsite_reset_demo();
			$log[] = __( 'Removed the demo shows.', 'laminate-site' );
		}
		$log = array_merge( $log, lamsite_setup() );
		update_option( 'lamsite_built', time() );
	}
	$lite = lamsite_has( 'lite' );
	$pro  = lamsite_has( 'pro' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Laminate site setup', 'laminate-site' ); ?></h1>
		<p><?php esc_html_e( 'Builds (or rebuilds) every page of the Laminate website: home, live demo, pricing, docs, support, legal pages and the menus, plus the demo band\'s tour. Running it again updates the pages to the theme\'s latest words and never makes duplicates.', 'laminate-site' ); ?></p>
		<table class="widefat striped" style="max-width:640px">
			<tr><td><?php esc_html_e( 'Laminate Tour Dates (Lite)', 'laminate-site' ); ?></td><td><?php echo $lite ? '✅ ' . esc_html__( 'Active', 'laminate-site' ) : '❌ ' . esc_html__( 'Install and activate it first', 'laminate-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Laminate Tour Dates Pro', 'laminate-site' ); ?></td><td><?php echo $pro ? '✅ ' . esc_html__( 'Active', 'laminate-site' ) : '⚠️ ' . esc_html__( 'Not active: the Pro demo pages will be left out', 'laminate-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Freemius checkout', 'laminate-site' ); ?></td><td><?php echo lamsite_opt( 'fs_plan_id' ) ? '✅ ' . esc_html__( 'Ready', 'laminate-site' ) : '⚠️ ' . esc_html__( 'Add the plan ID in Appearance > Customize > Laminate site', 'laminate-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Coming soon page', 'laminate-site' ); ?></td><td><?php if ( lamsite_soon_on() ) : ?>🔒 <?php esc_html_e( 'On: visitors see the teaser. You see the full site while logged in.', 'laminate-site' ); ?><br><?php esc_html_e( 'Preview link for friends:', 'laminate-site' ); ?> <code style="user-select:all"><?php echo esc_html( lamsite_preview_url() ); ?></code><br><?php esc_html_e( 'To launch, untick it in Appearance > Customize > Laminate site.', 'laminate-site' ); ?><?php else : ?>🌍 <?php esc_html_e( 'Off: the site is public', 'laminate-site' ); ?><?php endif; ?></td></tr>
			<tr><td><?php esc_html_e( 'Search engines', 'laminate-site' ); ?></td><td><?php echo get_option( 'blog_public' ) ? '✅ ' . esc_html__( 'Allowed', 'laminate-site' ) : '⚠️ ' . esc_html__( 'Blocked: untick "Discourage search engines" in Settings > Reading when you launch', 'laminate-site' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Analytics', 'laminate-site' ); ?></td><td><?php echo lamsite_opt( 'cf_beacon' ) ? '✅ ' . esc_html__( 'Cloudflare Web Analytics is on (your own visits aren\'t counted while logged in)', 'laminate-site' ) : '⚠️ ' . esc_html__( 'Add your Cloudflare Web Analytics token in Appearance > Customize > Laminate site', 'laminate-site' ); ?></td></tr>
		</table>
		<form method="post" style="margin-top:20px">
			<?php wp_nonce_field( 'lamsite_setup' ); ?>
			<button class="button button-primary button-hero" name="lamsite_do" value="build" <?php disabled( ! $lite ); ?>><?php echo get_option( 'lamsite_built' ) ? esc_html__( 'Update the site', 'laminate-site' ) : esc_html__( 'Set up the site', 'laminate-site' ); ?></button>
			<button class="button button-hero" name="lamsite_do" value="reset" <?php disabled( ! $lite ); ?>><?php esc_html_e( 'Reset the demo tour', 'laminate-site' ); ?></button>
		</form>
		<p class="description"><?php esc_html_e( '"Reset the demo tour" clears visitors\' RSVPs and votes by reloading the demo shows. It can take a minute while the shows are placed on the map.', 'laminate-site' ); ?></p>
		<?php if ( $log ) : ?>
			<h2><?php esc_html_e( 'Done', 'laminate-site' ); ?></h2>
			<pre style="background:#fff;padding:12px;max-width:640px;max-height:320px;overflow:auto"><?php echo esc_html( implode( "\n", $log ) ); ?></pre>
			<p><a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View the site', 'laminate-site' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'laminate-site',
		new class() {
			/**
			 * Build or update the Laminate site's pages, menus and demo tour.
			 */
			public function setup() {
				lamsite_setup( array( 'WP_CLI', 'log' ) );
				update_option( 'lamsite_built', time() );
				WP_CLI::success( 'Done.' );
			}

			/**
			 * Remove and reload the demo tour (clears visitors' RSVPs and votes).
			 */
			public function reset() {
				lamsite_reset_demo();
				$this->setup();
			}
		}
	);
}
