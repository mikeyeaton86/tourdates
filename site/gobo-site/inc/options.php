<?php
/**
 * Site options, edited in Appearance > Customize > Gobo site.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Defaults. Prices are suggestions until Mikey sets his own.
 *
 * @return array
 */
function gobosite_defaults() {
	return array(
		'wporg_url'      => 'https://wordpress.org/plugins/gobo-tour-dates/',
		'support_email'  => '',
		'fs_product_id'  => '48523',
		'fs_public_key'  => 'pk_7ebb4a715203a3711d7b81c10c4a9',
		'fs_plan_id'     => '85775',
		'currency'       => '$',
		'tier1_name'     => 'Solo',
		'tier1_sites'    => '1',
		'tier1_price'    => '49',
		'tier2_name'     => 'Band',
		'tier2_sites'    => '5',
		'tier2_price'    => '99',
		'tier3_name'     => 'Label',
		'tier3_sites'    => 'unlimited',
		'tier3_price'    => '199',
		'refund_days'    => '14',
		'updates_note'   => 'One payment. Yours for life, with lifetime updates.',
		'demo_note'      => 'Everything here is the real plugin. Change the style and nothing is saved, so play as much as you like.',
		'coming_soon'    => 1,
		'soon_text'      => 'A tour dates plugin for WordPress, made for bands, comedians and theatre companies. Launching very soon.',
		'seo_desc'       => 'Gobo Tour Dates is a WordPress plugin for bands, comedians and theatre companies: a beautiful tour list, show pages, ticket badges, a tour map and fan features. Free Lite version, one-time Pro licence.',
		'gsc_verify'     => '',
		'cf_beacon'      => '',
	);
}

/**
 * One option.
 *
 * @param string $key Key.
 * @return string
 */
function gobosite_opt( $key ) {
	$d = gobosite_defaults();
	return (string) get_theme_mod( 'gobosite_' . $key, isset( $d[ $key ] ) ? $d[ $key ] : '' );
}

/**
 * The three Pro tiers.
 *
 * @return array
 */
function gobosite_tiers() {
	$out = array();
	foreach ( array( 1, 2, 3 ) as $i ) {
		$sites = gobosite_opt( "tier{$i}_sites" );
		$out[] = array(
			'name'     => gobosite_opt( "tier{$i}_name" ),
			'sites'    => $sites,
			'price'    => gobosite_opt( "tier{$i}_price" ),
			'licenses' => 'unlimited' === strtolower( $sites ) ? 'unlimited' : max( 1, (int) $sites ),
		);
	}
	return $out;
}

/**
 * What the checkout script needs. Only public values: never the secret key.
 *
 * @return array
 */
function gobosite_checkout_config() {
	return array(
		'product_id' => gobosite_opt( 'fs_product_id' ),
		'plan_id'    => gobosite_opt( 'fs_plan_id' ),
		'public_key' => gobosite_opt( 'fs_public_key' ),
		'image'      => GOBOSITE_URL . '/assets/logomark-200.png',
		'title'      => 'Gobo Tour Dates Pro',
		'thanks'     => gobosite_page( 'thanks' ),
	);
}

add_action(
	'customize_register',
	function ( $wp ) {
		$wp->add_section(
			'gobosite',
			array(
				'title'       => __( 'Gobo site', 'gobo-site' ),
				'description' => __( 'Links, prices and the Freemius checkout. The Freemius numbers are on your product\'s Settings page in the Freemius dashboard. Never paste the secret key here.', 'gobo-site' ),
				'priority'    => 30,
			)
		);
		$fields = array(
			'wporg_url'     => array( __( 'Gobo Lite on WordPress.org (link)', 'gobo-site' ), 'url' ),
			'support_email' => array( __( 'Support email', 'gobo-site' ), 'email' ),
			'fs_product_id' => array( __( 'Freemius product ID', 'gobo-site' ), 'text' ),
			'fs_public_key' => array( __( 'Freemius public key (starts pk_)', 'gobo-site' ), 'text' ),
			'fs_plan_id'    => array( __( 'Freemius plan ID (the Pro plan)', 'gobo-site' ), 'text' ),
			'currency'      => array( __( 'Currency symbol', 'gobo-site' ), 'text' ),
		);
		foreach ( array( 1, 2, 3 ) as $i ) {
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_name" ] = array( sprintf( __( 'Licence %d: name', 'gobo-site' ), $i ), 'text' );
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_sites" ] = array( sprintf( __( 'Licence %d: sites (a number, or "unlimited")', 'gobo-site' ), $i ), 'text' );
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_price" ] = array( sprintf( __( 'Licence %d: price (one-time)', 'gobo-site' ), $i ), 'text' );
		}
		$fields['refund_days']  = array( __( 'Refund window (days)', 'gobo-site' ), 'text' );
		$fields['updates_note'] = array( __( 'Line under the prices', 'gobo-site' ), 'text' );
		$fields['demo_note']    = array( __( 'Note on the live demo', 'gobo-site' ), 'textarea' );
		$fields['coming_soon']  = array( __( 'Coming soon page: visitors see a teaser until you untick this (you always see the full site while logged in)', 'gobo-site' ), 'checkbox' );
		$fields['soon_text']    = array( __( 'Coming soon: line under the logo', 'gobo-site' ), 'textarea' );
		$fields['seo_desc']     = array( __( 'Search and share description for the home page (about 155 characters)', 'gobo-site' ), 'textarea' );
		$fields['gsc_verify']   = array( __( 'Google Search Console: HTML tag code (only the content="..." value). Not needed if you verify with Cloudflare DNS', 'gobo-site' ), 'text' );
		$fields['cf_beacon']    = array( __( 'Cloudflare Web Analytics token (from the JS snippet: the "token" value)', 'gobo-site' ), 'text' );
		$d                      = gobosite_defaults();
		foreach ( $fields as $key => $f ) {
			$wp->add_setting(
				'gobosite_' . $key,
				array(
					'default'           => $d[ $key ],
					'sanitize_callback' => 'checkbox' === $f[1] ? 'absint' : ( 'url' === $f[1] ? 'esc_url_raw' : ( 'email' === $f[1] ? 'sanitize_email' : ( 'textarea' === $f[1] ? 'sanitize_textarea_field' : 'sanitize_text_field' ) ) ),
				)
			);
			$wp->add_control(
				'gobosite_' . $key,
				array(
					'label'   => $f[0],
					'section' => 'gobosite',
					'type'    => $f[1],
				)
			);
		}
	}
);
