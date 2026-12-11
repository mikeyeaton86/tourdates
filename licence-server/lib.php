<?php
/**
 * Gobo Pro licence server: shared code.
 *
 * Host this folder on your own site (any PHP 7.4+ host, HTTPS only). It is NOT part of
 * the plugin zip. Set these as environment variables (or edit config.php):
 *
 *   ENVATO_TOKEN    Your Envato personal token with the "View your items' sales history" permission.
 *   GOBO_ITEM_ID    Your CodeCanyon item ID for Gobo Pro.
 *   GOBO_DATA_DIR   A folder outside the web root this script can write to (activations).
 *   GOBO_ZIP        Full path to the latest gobo-tour-dates-pro.zip (outside the web root).
 *   GOBO_VERSION    The version number in that zip, e.g. 1.0.1.
 *
 * @package GoboLicenceServer
 */

if ( is_file( __DIR__ . '/config.php' ) ) {
	require __DIR__ . '/config.php';
}

/**
 * A setting from the environment or config.php.
 *
 * @param string $k Name.
 * @return string
 */
function gobo_cfg( $k ) {
	if ( defined( $k ) ) {
		return (string) constant( $k );
	}
	$v = getenv( $k );
	return false === $v ? '' : (string) $v;
}

/**
 * Send JSON and stop.
 *
 * @param array $j    Data.
 * @param int   $code HTTP status.
 */
function gobo_json( $j, $code = 200 ) {
	http_response_code( $code );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo json_encode( $j );
	exit;
}

/**
 * Purchase code shape check.
 *
 * @param string $c Code.
 * @return bool
 */
function gobo_code_ok( $c ) {
	return (bool) preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $c );
}

/**
 * A site address, reduced to its host and path so http/https and www don't count as new sites.
 *
 * @param string $u URL.
 * @return string
 */
function gobo_site( $u ) {
	$p = parse_url( (string) $u );
	if ( empty( $p['host'] ) ) {
		return '';
	}
	$host = strtolower( preg_replace( '/^www\./i', '', $p['host'] ) );
	return $host . rtrim( isset( $p['path'] ) ? $p['path'] : '', '/' );
}

/**
 * Local and staging sites don't use up the licence.
 *
 * @param string $site Site.
 * @return bool
 */
function gobo_is_dev( $site ) {
	return (bool) preg_match( '/^(localhost|127\.0\.0\.1|[^\/]+\.(local|test|localhost|invalid))(\/|$)|^(staging|dev|test)\./', $site );
}

/**
 * Simple per-IP rate limit (30 calls an hour).
 */
function gobo_rate_limit() {
	$dir = gobo_cfg( 'GOBO_DATA_DIR' );
	if ( '' === $dir ) {
		return;
	}
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
	$file = rtrim( $dir, '/' ) . '/rl-' . substr( hash( 'sha256', $ip . gmdate( 'YmdH' ) ), 0, 24 );
	$n    = is_file( $file ) ? (int) file_get_contents( $file ) : 0;
	if ( $n >= 30 ) {
		gobo_json( array( 'valid' => false, 'message' => 'Too many tries. Please wait an hour.' ), 429 );
	}
	file_put_contents( $file, (string) ( $n + 1 ), LOCK_EX );
}

/**
 * Ask Envato about a purchase code (cached for a day).
 *
 * @param string $code Code.
 * @return array|null Sale, or null when the code isn't a sale of this item.
 */
function gobo_envato_sale( $code ) {
	$dir   = rtrim( gobo_cfg( 'GOBO_DATA_DIR' ), '/' );
	$cache = $dir . '/sale-' . hash( 'sha256', $code ) . '.json';
	if ( is_file( $cache ) && filemtime( $cache ) > time() - 86400 ) {
		$j = json_decode( (string) file_get_contents( $cache ), true );
		return is_array( $j ) && ! empty( $j['ok'] ) ? $j['sale'] : null;
	}
	$ch = curl_init( 'https://api.envato.com/v3/market/author/sale?code=' . rawurlencode( $code ) );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_HTTPHEADER     => array( 'Authorization: Bearer ' . gobo_cfg( 'ENVATO_TOKEN' ), 'User-Agent: Gobo licence check' ),
		)
	);
	$body = curl_exec( $ch );
	$http = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );
	if ( 200 !== $http && 404 !== $http ) {
		gobo_json( array( 'valid' => false, 'message' => 'Envato is not answering right now. Please try again later.' ), 503 );
	}
	$sale = null;
	if ( 200 === $http ) {
		$j = json_decode( (string) $body, true );
		if ( is_array( $j ) && isset( $j['item']['id'] ) && (string) $j['item']['id'] === gobo_cfg( 'GOBO_ITEM_ID' ) ) {
			$sale = array(
				'buyer'           => isset( $j['buyer'] ) ? (string) $j['buyer'] : '',
				'supported_until' => isset( $j['supported_until'] ) ? substr( (string) $j['supported_until'], 0, 10 ) : '',
				'license'         => isset( $j['license'] ) ? (string) $j['license'] : '',
			);
		}
	}
	if ( $dir ) {
		file_put_contents( $cache, json_encode( array( 'ok' => (bool) $sale, 'sale' => $sale ) ), LOCK_EX );
	}
	return $sale;
}

/**
 * Which site a code is active on.
 *
 * @param string      $code Code.
 * @param string|null $set  Site to save, '' to clear, null to read.
 * @return string
 */
function gobo_activation( $code, $set = null ) {
	$file = rtrim( gobo_cfg( 'GOBO_DATA_DIR' ), '/' ) . '/act-' . hash( 'sha256', $code );
	if ( null !== $set ) {
		if ( '' === $set ) {
			@unlink( $file ); // phpcs:ignore
		} else {
			file_put_contents( $file, $set, LOCK_EX );
		}
		return $set;
	}
	return is_file( $file ) ? (string) file_get_contents( $file ) : '';
}
