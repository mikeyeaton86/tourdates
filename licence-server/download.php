<?php
/**
 * Streams the latest zip for a signed, unexpired link from update.php.
 *
 * @package GoboLicenceServer
 */

require __DIR__ . '/lib.php';

$code = strtolower( isset( $_GET['code'] ) ? (string) $_GET['code'] : '' );
$exp  = isset( $_GET['exp'] ) ? (int) $_GET['exp'] : 0;
$sig  = isset( $_GET['sig'] ) ? (string) $_GET['sig'] : '';
$want = hash_hmac( 'sha256', $code . '|' . $exp, gobo_cfg( 'ENVATO_TOKEN' ) );
$zip  = gobo_cfg( 'GOBO_ZIP' );
if ( ! gobo_code_ok( $code ) || $exp < time() || ! hash_equals( $want, $sig ) || ! is_file( $zip ) ) {
	http_response_code( 403 );
	exit( 'This download link has expired. Update from your WordPress Plugins screen again.' );
}
header( 'Content-Type: application/zip' );
header( 'Content-Disposition: attachment; filename="gobo-tour-dates-pro.zip"' );
header( 'Content-Length: ' . filesize( $zip ) );
readfile( $zip );
