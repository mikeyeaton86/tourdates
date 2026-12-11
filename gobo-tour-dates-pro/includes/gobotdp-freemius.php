<?php
/**
 * Licences, automatic updates and the buyer's account, through Freemius.
 *
 * Gobo Pro is sold from the Gobo website with Freemius checkout. Freemius issues the licence key,
 * delivers updates to licensed sites and shows the buyer's Account page under the Gobo menu.
 * Every Pro feature works without a licence: the licence turns on updates and support.
 *
 * The product ID and public key are written in by release/build.py (--fs-id, --fs-key) when the
 * release zip is made. Until then Freemius stays off, so development copies never contact it.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'GOBOTDP_FS_ID' ) ) {
	define( 'GOBOTDP_FS_ID', '' );
}
if ( ! defined( 'GOBOTDP_FS_KEY' ) ) {
	define( 'GOBOTDP_FS_KEY', '' );
}

if ( ! function_exists( 'gobotdp_fs' ) ) {
	/**
	 * The Freemius instance, or null when no product ID is set.
	 *
	 * @return Freemius|null
	 */
	function gobotdp_fs() {
		global $gobotdp_fs;
		if ( ! isset( $gobotdp_fs ) ) {
			if ( '' === GOBOTDP_FS_ID || '' === GOBOTDP_FS_KEY || ! file_exists( GOBOTDP_DIR . 'vendor/freemius/start.php' ) ) {
				$gobotdp_fs = false;
				return null;
			}
			require_once GOBOTDP_DIR . 'vendor/freemius/start.php';
			$gobotdp_fs = fs_dynamic_init(
				array(
					'id'               => GOBOTDP_FS_ID,
					'slug'             => 'gobo-tour-dates-pro',
					'premium_slug'     => 'gobo-tour-dates-pro',
					'type'             => 'plugin',
					'public_key'       => GOBOTDP_FS_KEY,
					'is_premium'       => true,
					'is_premium_only'  => true,
					'has_addons'       => false,
					'has_paid_plans'   => true,
					'is_org_compliant' => false,
					// Buyers can skip activation and still use everything.
					'enable_anonymous' => true,
					// Freemius only gets Pro's own "Pro licence" page, never Lite's Gobo menu, so nothing
					// else is hidden while a licence waits to be activated.
					'menu'             => array(
						'slug'       => 'gobotdp-licence',
						'parent'     => array( 'slug' => 'edit.php?post_type=gobotd_show' ),
						'first-path' => 'edit.php?post_type=gobotd_show&page=gobotdp-licence',
						'account'    => true,
						'pricing'    => false,
						'contact'    => false,
						'support'    => false,
					),
				)
			);
			do_action( 'gobotdp_fs_loaded' );
		}
		return $gobotdp_fs ? $gobotdp_fs : null;
	}
	gobotdp_fs();
}

/**
 * Gobo › Pro licence: where the licence key is entered, and a way to the Freemius account page.
 */
function gobotdp_licence_menu() {
	add_submenu_page( 'edit.php?post_type=gobotd_show', __( 'Pro licence', 'gobo-tour-dates-pro' ), __( 'Pro licence', 'gobo-tour-dates-pro' ), 'manage_options', 'gobotdp-licence', 'gobotdp_licence_page' );
}
add_action( 'admin_menu', 'gobotdp_licence_menu', 40 );

/**
 * The Pro licence page (Freemius shows its activation form here until a key is entered).
 */
function gobotdp_licence_page() {
	$fs = gobotdp_fs();
	echo '<div class="wrap"><h1>' . esc_html__( 'Pro licence', 'gobo-tour-dates-pro' ) . '</h1>';
	echo '<p>' . esc_html__( 'Your licence key turns on automatic updates and support. Every Pro feature works without it.', 'gobo-tour-dates-pro' ) . '</p>';
	if ( ! $fs ) {
		echo '<p>' . esc_html__( 'Licences are switched off in this copy of Gobo Pro (a development build).', 'gobo-tour-dates-pro' ) . '</p></div>';
		return;
	}
	if ( $fs->is_paying() || $fs->can_use_premium_code() ) {
		echo '<p><strong>' . esc_html__( 'Your licence is active. Updates arrive on the Plugins screen.', 'gobo-tour-dates-pro' ) . '</strong></p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $fs->get_account_url() ) . '">' . esc_html__( 'Manage licence and billing', 'gobo-tour-dates-pro' ) . '</a></p>';
	} else {
		echo '<p><a class="button button-primary" href="' . esc_url( $fs->get_activation_url() ) . '">' . esc_html__( 'Enter licence key', 'gobo-tour-dates-pro' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Your key is in your purchase email.', 'gobo-tour-dates-pro' ) . '</p>';
	}
	echo '</div>';
}

