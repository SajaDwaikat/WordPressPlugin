<?php
/**
 * Sign in relay for Site Owner SEO.
 *
 * Google only sends people back to addresses registered in advance, and the app secret must not ship inside a
 * plugin. This small service is the one registered address and holds the secret. It stores nothing permanent:
 * the refresh token passes through once, on its way to the website that asked for it.
 *
 * Endpoints: GET /start, GET /callback, POST /exchange, POST /refresh, POST /revoke.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

const SOS_RELAY_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly openid email';

$config_file = getenv( 'SOS_RELAY_CONFIG' ) ?: __DIR__ . '/config.php';
$config      = is_file( $config_file ) ? require $config_file : array();
$config      = array_merge(
	array(
		'client_id'     => '',
		'client_secret' => '',
		'public_url'    => '',
		'storage'       => __DIR__ . '/../relay-data',
		'auth_url'      => 'https://accounts.google.com/o/oauth2/v2/auth',
		'token_url'     => 'https://oauth2.googleapis.com/token',
		'revoke_url'    => 'https://oauth2.googleapis.com/revoke',
		'allow_local'   => false,
	),
	is_array( $config ) ? $config : array()
);

/**
 * Sends JSON and stops.
 *
 * @param int   $status HTTP status.
 * @param array $data   Body.
 */
function relay_json( int $status, array $data ): void {
	http_response_code( $status );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo json_encode( $data );
	exit;
}

/**
 * Shows a simple page and stops.
 *
 * @param int    $status HTTP status.
 * @param string $title  Title.
 * @param string $body   Safe HTML.
 */
function relay_page( int $status, string $title, string $body ): void {
	http_response_code( $status );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	header( 'Referrer-Policy: no-referrer' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'" );
	echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars( $title, ENT_QUOTES ) . '</title>'
		. '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1rem;color:#1d2327}a.b{display:inline-block;background:#2271b1;color:#fff;padding:.6rem 1.2rem;border-radius:4px;text-decoration:none}code{background:#f0f0f1;padding:.1rem .3rem;border-radius:3px}</style>'
		. '<h1>' . htmlspecialchars( $title, ENT_QUOTES ) . '</h1>' . $body;
	exit;
}

/**
 * Folder for one kind of short lived value.
 *
 * @param array  $config Config.
 * @param string $kind   pending, codes or limits.
 * @return string
 */
function relay_dir( array $config, string $kind ): string {
	$dir = rtrim( (string) $config['storage'], '/\\' ) . '/' . $kind;
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0700, true );
	}
	return $dir;
}

/**
 * Keeps a value for a while.
 *
 * @param array  $config Config.
 * @param string $kind   Kind.
 * @param string $id     Hex id.
 * @param array  $data   Value.
 */
function relay_put( array $config, string $kind, string $id, array $data ): void {
	$data['at'] = time();
	file_put_contents( relay_dir( $config, $kind ) . '/' . $id . '.json', json_encode( $data ), LOCK_EX );
}

/**
 * Takes a value and removes it, so it works once. Expired values count as missing.
 *
 * @param array  $config Config.
 * @param string $kind   Kind.
 * @param string $id     Id from the request.
 * @param int    $ttl    Seconds it stays valid.
 * @return array|null
 */
function relay_take( array $config, string $kind, string $id, int $ttl ): ?array {
	if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
		return null;
	}
	$file = relay_dir( $config, $kind ) . '/' . $id . '.json';
	if ( ! is_file( $file ) ) {
		return null;
	}
	$raw = file_get_contents( $file );
	unlink( $file );
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	return is_array( $data ) && isset( $data['at'] ) && time() - (int) $data['at'] <= $ttl ? $data : null;
}

/**
 * Removes old leftovers now and then.
 *
 * @param array $config Config.
 */
function relay_sweep( array $config ): void {
	if ( random_int( 1, 20 ) !== 1 ) {
		return;
	}
	foreach ( array( 'pending', 'codes', 'limits' ) as $kind ) {
		foreach ( glob( relay_dir( $config, $kind ) . '/*' ) ?: array() as $file ) {
			if ( filemtime( $file ) < time() - 3600 ) {
				unlink( $file );
			}
		}
	}
}

/**
 * Allows about 30 requests per minute from one address.
 *
 * @param array $config Config.
 */
function relay_limit( array $config ): void {
	$ip   = hash( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$file = relay_dir( $config, 'limits' ) . '/' . substr( $ip, 0, 32 ) . '.json';
	$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array();
	$min  = (int) floor( time() / 60 );
	if ( ! is_array( $data ) || ( $data['m'] ?? 0 ) !== $min ) {
		$data = array(
			'm' => $min,
			'n' => 0,
		);
	}
	++$data['n'];
	file_put_contents( $file, json_encode( $data ), LOCK_EX );
	if ( $data['n'] > 30 ) {
		relay_json( 429, array( 'error' => 'rate_limited' ) );
	}
}

/**
 * Whether a return address is the plugin's return address of a website.
 *
 * @param string $url    Address.
 * @param array  $config Config.
 * @return bool
 */
function relay_valid_return( string $url, array $config ): bool {
	$p = parse_url( $url );
	if ( ! is_array( $p ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['fragment'] ) ) {
		return false;
	}
	$local = in_array( $p['host'], array( 'localhost', '127.0.0.1' ), true );
	$ok    = 'https' === ( $p['scheme'] ?? '' ) || ( $config['allow_local'] && $local && 'http' === ( $p['scheme'] ?? '' ) );
	$path  = (string) ( $p['path'] ?? '' );
	parse_str( (string) ( $p['query'] ?? '' ), $q );
	return $ok && '/wp-admin/admin-post.php' === substr( $path, -24 ) && ( $q['action'] ?? '' ) === 'sos_google_oauth_return' && 1 === count( $q );
}

/**
 * Adds values to the website's return address.
 *
 * @param string $return Return address.
 * @param array  $extra  Values.
 * @return string
 */
function relay_back( string $return, array $extra ): string {
	return $return . '&' . http_build_query( $extra, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * Sends a form POST to Google.
 *
 * @param string $url  Address.
 * @param array  $form Fields.
 * @return array{0:int,1:array}
 */
function relay_post( string $url, array $form ): array {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => http_build_query( $form ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_HTTPHEADER     => array( 'Accept: application/json' ),
		)
	);
	$body = curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	$data = is_string( $body ) ? json_decode( $body, true ) : null;
	return array( $code, is_array( $data ) ? $data : array() );
}

/**
 * The email inside a Google id token. The token came straight from Google over TLS, so it is not re-verified.
 *
 * @param string $jwt Id token.
 * @return string
 */
function relay_email( string $jwt ): string {
	$parts = explode( '.', $jwt );
	if ( 3 !== count( $parts ) ) {
		return '';
	}
	$payload = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
	return is_array( $payload ) && isset( $payload['email'] ) && is_string( $payload['email'] ) ? $payload['email'] : '';
}

$route  = rtrim( (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ), '/' );
$route  = '/' . ltrim( substr( $route, (int) strrpos( $route, '/' ) ), '/' );
$method = (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' );

if ( '' === $config['client_id'] || '' === $config['client_secret'] || '' === $config['public_url'] ) {
	relay_json( 503, array( 'error' => 'not_configured' ) );
}
relay_sweep( $config );
relay_limit( $config );

if ( 'GET' === $method && '/start' === $route ) {
	$return = (string) ( $_GET['return'] ?? '' );
	$state  = (string) ( $_GET['state'] ?? '' );
	if ( ! relay_valid_return( $return, $config ) || 1 !== preg_match( '/^[a-f0-9]{32}$/', $state ) ) {
		relay_page( 400, 'Link not valid', '<p>This sign in link is not valid. Go back to your website and try again.</p>' );
	}
	$rid = bin2hex( random_bytes( 16 ) );
	relay_put(
		$config,
		'pending',
		$rid,
		array(
			'return' => $return,
			'state'  => $state,
		)
	);
	$google = $config['auth_url'] . '?' . http_build_query(
		array(
			'client_id'     => $config['client_id'],
			'redirect_uri'  => $config['public_url'] . '/callback',
			'response_type' => 'code',
			'scope'         => SOS_RELAY_SCOPE,
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'state'         => $rid,
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
	$host = (string) parse_url( $return, PHP_URL_HOST );
	relay_page(
		200,
		'Connect Google Search Console',
		'<p>The website <code>' . htmlspecialchars( $host, ENT_QUOTES ) . '</code> asks to read your Google Search Console data. It can only read, never change anything.</p>'
		. '<p>Continue only if you started this from your own website.</p>'
		. '<p><a class="b" href="' . htmlspecialchars( $google, ENT_QUOTES ) . '">Continue with Google</a></p>'
	);
}

if ( 'GET' === $method && '/callback' === $route ) {
	$pending = relay_take( $config, 'pending', (string) ( $_GET['state'] ?? '' ), 900 );
	if ( null === $pending ) {
		relay_page( 400, 'Sign in expired', '<p>This sign in took too long or was already used. Go back to your website and try again.</p>' );
	}
	$return = (string) $pending['return'];
	if ( isset( $_GET['error'] ) || empty( $_GET['code'] ) ) {
		header( 'Location: ' . relay_back( $return, array( 'state' => $pending['state'], 'error' => 'denied' ) ), true, 302 );
		exit;
	}
	list( $status, $data ) = relay_post(
		$config['token_url'],
		array(
			'code'          => (string) $_GET['code'],
			'client_id'     => $config['client_id'],
			'client_secret' => $config['client_secret'],
			'redirect_uri'  => $config['public_url'] . '/callback',
			'grant_type'    => 'authorization_code',
		)
	);
	if ( 200 !== $status || empty( $data['refresh_token'] ) ) {
		header( 'Location: ' . relay_back( $return, array( 'state' => $pending['state'], 'error' => 'failed' ) ), true, 302 );
		exit;
	}
	$code = bin2hex( random_bytes( 16 ) );
	relay_put(
		$config,
		'codes',
		$code,
		array(
			'refresh_token' => (string) $data['refresh_token'],
			'email'         => relay_email( (string) ( $data['id_token'] ?? '' ) ),
		)
	);
	header( 'Location: ' . relay_back( $return, array( 'state' => $pending['state'], 'code' => $code ) ), true, 302 );
	exit;
}

if ( 'POST' === $method && '/exchange' === $route ) {
	$found = relay_take( $config, 'codes', (string) ( $_POST['code'] ?? '' ), 300 );
	if ( null === $found ) {
		relay_json( 400, array( 'error' => 'invalid_code' ) );
	}
	relay_json(
		200,
		array(
			'refresh_token' => $found['refresh_token'],
			'email'         => $found['email'],
		)
	);
}

if ( 'POST' === $method && '/refresh' === $route ) {
	$token = (string) ( $_POST['refresh_token'] ?? '' );
	if ( 1 !== preg_match( '/^[A-Za-z0-9_\-\/.]{20,2048}$/', $token ) ) {
		relay_json( 400, array( 'error' => 'invalid_request' ) );
	}
	list( $status, $data ) = relay_post(
		$config['token_url'],
		array(
			'refresh_token' => $token,
			'client_id'     => $config['client_id'],
			'client_secret' => $config['client_secret'],
			'grant_type'    => 'refresh_token',
		)
	);
	if ( 200 === $status && ! empty( $data['access_token'] ) ) {
		relay_json(
			200,
			array(
				'access_token' => $data['access_token'],
				'expires_in'   => (int) ( $data['expires_in'] ?? 3600 ),
			)
		);
	}
	relay_json( $status >= 500 || 0 === $status ? 502 : 401, array( 'error' => 'refresh_failed' ) );
}

if ( 'POST' === $method && '/revoke' === $route ) {
	$token = (string) ( $_POST['refresh_token'] ?? '' );
	if ( 1 === preg_match( '/^[A-Za-z0-9_\-\/.]{20,2048}$/', $token ) ) {
		relay_post( $config['revoke_url'], array( 'token' => $token ) );
	}
	relay_json( 200, array( 'ok' => true ) );
}

relay_json( 404, array( 'error' => 'not_found' ) );
