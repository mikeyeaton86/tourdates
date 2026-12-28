<?php
/**
 * Licences, automatic updates and the buyer's account, through Freemius.
 *
 * Laminate Pro is sold from the Laminate website with Freemius checkout. Freemius issues the licence key,
 * delivers updates to licensed sites and shows the buyer's Account page under the Laminate menu.
 * Every Pro feature works without a licence: the licence turns on updates and support.
 *
 * The product ID and public key are written in by release/build.py (--fs-id, --fs-key) when the
 * release zip is made. Until then Freemius stays off, so development copies never contact it.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'LAMTDP_FS_ID' ) ) {
	define( 'LAMTDP_FS_ID', '' );
}
if ( ! defined( 'LAMTDP_FS_KEY' ) ) {
	define( 'LAMTDP_FS_KEY', '' );
}

if ( ! function_exists( 'lamtdp_fs' ) ) {
	/**
	 * The Freemius instance, or null when no product ID is set.
	 *
	 * @return Freemius|null
	 */
	function lamtdp_fs() {
		global $lamtdp_fs;
		if ( ! isset( $lamtdp_fs ) ) {
			if ( '' === LAMTDP_FS_ID || '' === LAMTDP_FS_KEY || ! file_exists( LAMTDP_DIR . 'vendor/freemius/start.php' ) ) {
				$lamtdp_fs = false;
				return null;
			}
			require_once LAMTDP_DIR . 'vendor/freemius/start.php';
			$lamtdp_fs = fs_dynamic_init(
				array(
					'id'               => LAMTDP_FS_ID,
					'slug'             => 'laminate-tour-dates-pro',
					'premium_slug'     => 'laminate-tour-dates-pro-premium',
					'type'             => 'plugin',
					'public_key'       => LAMTDP_FS_KEY,
					'is_premium'       => true,
					'is_premium_only'  => true,
					'has_addons'       => false,
					'has_paid_plans'   => true,
					'is_org_compliant' => false,
					// Buyers can skip activation and still use everything.
					'enable_anonymous' => true,
					// Freemius only gets Pro's own "Pro licence" page, never Lite's Laminate menu, so nothing
					// else is hidden while a licence waits to be activated.
					'menu'             => array(
						'slug'       => 'lamtdp-licence',
						'parent'     => array( 'slug' => 'edit.php?post_type=lamtd_show' ),
						'first-path' => 'edit.php?post_type=lamtd_show&page=lamtdp-licence',
						'account'    => true,
						'pricing'    => false,
						'contact'    => false,
						'support'    => false,
					),
				)
			);
			do_action( 'lamtdp_fs_loaded' );
		}
		return $lamtdp_fs ? $lamtdp_fs : null;
	}
	lamtdp_fs();
}

/**
 * Laminate › Pro licence: where the licence key is entered, and a way to the Freemius account page.
 */
function lamtdp_licence_menu() {
	add_submenu_page( 'edit.php?post_type=lamtd_show', __( 'Pro licence', 'laminate-tour-dates-pro' ), __( 'Pro licence', 'laminate-tour-dates-pro' ), 'manage_options', 'lamtdp-licence', 'lamtdp_licence_page' );
}
add_action( 'admin_menu', 'lamtdp_licence_menu', 40 );

/**
 * The Pro licence page (Freemius shows its activation form here until a key is entered).
 */
function lamtdp_licence_page() {
	$fs = lamtdp_fs();
	echo '<div class="wrap"><h1>' . esc_html__( 'Pro licence', 'laminate-tour-dates-pro' ) . '</h1><div class="lamtdp-card">';
	echo '<p>' . esc_html__( 'Your licence key turns on automatic updates and support. Every Pro feature works without it.', 'laminate-tour-dates-pro' ) . '</p>';
	if ( ! $fs ) {
		echo '<p>' . esc_html__( 'Licences are switched off in this copy of Laminate Pro (a development build).', 'laminate-tour-dates-pro' ) . '</p></div></div>';
		return;
	}
	if ( $fs->is_paying() || $fs->can_use_premium_code() ) {
		echo '<p><strong>' . esc_html__( 'Your licence is active. Updates arrive on the Plugins screen.', 'laminate-tour-dates-pro' ) . '</strong></p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $fs->get_account_url() ) . '">' . esc_html__( 'Manage licence and billing', 'laminate-tour-dates-pro' ) . '</a></p>';
	} else {
		echo '<p><a class="button button-primary" href="' . esc_url( $fs->get_activation_url() ) . '">' . esc_html__( 'Enter licence key', 'laminate-tour-dates-pro' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Your key is in your purchase email.', 'laminate-tour-dates-pro' ) . '</p>';
	}
	echo '</div></div>';
}
