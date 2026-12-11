<?php
/**
 * GET code, site: the latest version, with a download link only for valid codes.
 *
 * @package GoboLicenceServer
 */

require __DIR__ . '/lib.php';

gobo_rate_limit();
$code = strtolower( trim( isset( $_GET['code'] ) ? (string) $_GET['code'] : '' ) );
$site = gobo_site( isset( $_GET['site'] ) ? $_GET['site'] : '' );
$out  = array(
	'version'   => gobo_cfg( 'GOBO_VERSION' ),
	'requires'  => '6.5',
	'tested'    => gobo_cfg( 'GOBO_TESTED' ),
	'changelog' => is_file( __DIR__ . '/changelog.html' ) ? (string) file_get_contents( __DIR__ . '/changelog.html' ) : '',
);
if ( gobo_code_ok( $code ) && gobo_envato_sale( $code ) && ( gobo_is_dev( $site ) || gobo_activation( $code ) === $site ) ) {
	$exp            = time() + 3600;
	$sig            = hash_hmac( 'sha256', $code . '|' . $exp, gobo_cfg( 'ENVATO_TOKEN' ) );
	$scheme         = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) ? 'https' : 'http';
	$base           = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim( dirname( $_SERVER['SCRIPT_NAME'] ), '/' );
	$out['package'] = $base . '/download.php?code=' . rawurlencode( $code ) . '&exp=' . $exp . '&sig=' . $sig;
}
gobo_json( $out );
