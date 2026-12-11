<?php
/**
 * POST code, site, action (verify|release). One live site per purchase code
 * (a Regular licence is for one end product); local and staging sites are free.
 *
 * @package GoboLicenceServer
 */

require __DIR__ . '/lib.php';

if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
	gobo_json( array( 'valid' => false, 'message' => 'POST only.' ), 405 );
}
gobo_rate_limit();
$code   = strtolower( trim( isset( $_POST['code'] ) ? (string) $_POST['code'] : '' ) );
$site   = gobo_site( isset( $_POST['site'] ) ? $_POST['site'] : '' );
$action = isset( $_POST['action'] ) ? (string) $_POST['action'] : 'verify';
if ( ! gobo_code_ok( $code ) || '' === $site ) {
	gobo_json( array( 'valid' => false, 'message' => 'That doesn\'t look like a purchase code.' ), 400 );
}
$sale = gobo_envato_sale( $code );
if ( ! $sale ) {
	gobo_json( array( 'valid' => false, 'message' => 'That purchase code isn\'t for Gobo Pro. Check you copied all of it.' ) );
}
$dev = gobo_is_dev( $site );
$on  = gobo_activation( $code );
if ( 'release' === $action ) {
	if ( $on === $site ) {
		gobo_activation( $code, '' );
	}
	gobo_json( array( 'valid' => false, 'released' => true ) );
}
if ( ! $dev ) {
	if ( '' !== $on && $on !== $site ) {
		gobo_json(
			array(
				'valid'   => false,
				'message' => 'This purchase code is already active on ' . $on . '. Remove it there first (Tour dates > Pro licence), or buy another licence for this site.',
			)
		);
	}
	gobo_activation( $code, $site );
}
gobo_json(
	array(
		'valid'           => true,
		'buyer'           => $sale['buyer'],
		'supported_until' => $sale['supported_until'],
		'dev'             => $dev,
	)
);
