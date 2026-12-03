<?php
/**
 * Unit tests for the Google layer: property choice, report logic, credentials, service account sign-in and the
 * Search Console client. No network and no WordPress. Run: php tests/google-test.php
 */

namespace {
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'SOS_VERSION', 'test' );
$GLOBALS['t'] = array();
$GLOBALS['o'] = array();
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_salt( $s ) { return 'salt-' . $s; }
function get_transient( $k ) { return $GLOBALS['t'][ $k ] ?? false; }
function set_transient( $k, $v, $e ) { $GLOBALS['t'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['t'][ $k ] ); return true; }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['o'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['o'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function get_posts( $a ) { return array( 1, 2, 3 ); }
function get_permalink( $id ) { return array( 1 => 'https://example.com/', 2 => 'https://example.com/about/', 3 => 'https://example.com/blog/' )[ $id ]; }
foreach ( array( 'TokenProvider', 'Property', 'Report', 'Credentials', 'Http', 'ServiceAccountAuth', 'SearchConsole', 'Service' ) as $f ) {
	require __DIR__ . '/../includes/Google/' . $f . '.php';
}
}
namespace SiteOwnerSEO\Checks { final class PageSpeed { public static function is_public( string $u ): bool { return true; } } }
namespace SiteOwnerSEO { final class PostTypes { public static function supported(): array { return array( 'page' ); } } }

namespace {
use SiteOwnerSEO\Google\Credentials;
use SiteOwnerSEO\Google\Property;
use SiteOwnerSEO\Google\Report;
use SiteOwnerSEO\Google\SearchConsole;
use SiteOwnerSEO\Google\Service;
use SiteOwnerSEO\Google\ServiceAccountAuth;
use SiteOwnerSEO\Google\TokenProvider;

$failed = 0;
function check( string $name, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$failed += $ok ? 0 : 1;
}

// Property.
$sites = array(
	array( 'siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner' ),
	array( 'siteUrl' => 'https://example.com/', 'permissionLevel' => 'siteFullUser' ),
);
check( 'property prefers exact https address', 'https://example.com/' === Property::choose( $sites, 'https://example.com/' ) );
check( 'property domain when no prefix', 'sc-domain:example.com' === Property::choose( array( $sites[0] ), 'https://www.example.com/' ) );
check( 'property skips unverified', '' === Property::choose( array( array( 'siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteUnverifiedUser' ) ), 'https://example.com/' ) );
check( 'property none for other site', '' === Property::choose( $sites, 'https://other.org/' ) );
check( 'property www prefix for bare home', 'https://www.example.com/' === Property::choose( array( array( 'siteUrl' => 'https://www.example.com/', 'permissionLevel' => 'siteOwner' ) ), 'https://example.com/' ) );
check( 'property empty home', '' === Property::choose( $sites, '' ) );

// Report.
check( 'normalize ignores scheme, www, slash, fragment', Report::normalize( 'http://www.Example.com/About/#y' ) === Report::normalize( 'https://example.com/about' ) );
check( 'normalize keeps the query (plain permalinks)', Report::normalize( 'https://example.com/?p=2' ) !== Report::normalize( 'https://example.com/?p=3' ) && Report::normalize( 'https://example.com/?p=2' ) !== Report::normalize( 'https://example.com/' ) );
check( 'normalize bad url', '' === Report::normalize( '/relative' ) );
$report = Report::summarize(
	array( 'clicks' => 12, 'impressions' => 340, 'position' => 8.46 ),
	array(
		array( 'keys' => array( 'https://example.com/' ), 'clicks' => 10, 'impressions' => 200 ),
		array( 'keys' => array( 'https://example.com/about' ), 'clicks' => 2, 'impressions' => 140 ),
		array( 'keys' => array( 'https://example.com/zero' ), 'clicks' => 0, 'impressions' => 0 ),
	),
	array(
		array( 'keys' => array( 'b' ), 'clicks' => 1, 'impressions' => 50 ),
		array( 'keys' => array( 'a' ), 'clicks' => 9, 'impressions' => 10 ),
		array( 'keys' => array( '' ), 'clicks' => 99, 'impressions' => 99 ),
	),
	array( 1 => 'https://example.com/', 2 => 'https://www.example.com/about/', 3 => 'https://example.com/blog/' )
);
check( 'report totals', 12 === $report['clicks'] && 340 === $report['impressions'] && 8.5 === $report['position'] );
check( 'report shown pages', array( 1, 2 ) === $report['shown'] );
check( 'report not shown pages', array( 3 ) === $report['not_shown'] && 3 === $report['total'] );
check( 'report queries sorted by clicks, blank skipped', 2 === count( $report['queries'] ) && 'a' === $report['queries'][0]['query'] );
$empty = Report::summarize( array(), array(), array(), array() );
check( 'report empty', 0 === $empty['clicks'] && array() === $empty['shown'] && 0 === $empty['total'] );

// Credentials.
$res = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
openssl_pkey_export( $res, $pem );
$public = openssl_pkey_get_details( $res )['key'];
$file   = json_encode( array( 'type' => 'service_account', 'client_email' => 'bot@proj.iam.gserviceaccount.com', 'private_key' => $pem, 'project_id' => 'p' ) );
check( 'credentials accept a good file', Credentials::parse( $file )['ok'] );
check( 'credentials reject text', 'json' === Credentials::parse( 'hello' )['error'] );
check( 'credentials reject other type', 'type' === Credentials::parse( json_encode( array( 'type' => 'authorized_user' ) ) )['error'] );
check( 'credentials reject missing fields', 'fields' === Credentials::parse( json_encode( array( 'type' => 'service_account', 'client_email' => 'x' ) ) )['error'] );
check( 'credentials reject bad key', 'key' === Credentials::parse( json_encode( array( 'type' => 'service_account', 'client_email' => 'a@b.c', 'private_key' => 'nope' ) ) )['error'] );
$secret = Credentials::secret();
$boxed  = Credentials::encrypt( 'hello', $secret );
check( 'encrypt hides the text', false === strpos( $boxed, 'hello' ) && 'hello' === Credentials::decrypt( $boxed, $secret ) );
check( 'decrypt with a wrong key is empty', '' === Credentials::decrypt( $boxed, str_repeat( 'x', 32 ) ) );
check( 'decrypt junk is empty', '' === Credentials::decrypt( 'not base64 !!', $secret ) );
$saved = Credentials::save( $file );
check( 'save stores email in clear and key encrypted', $saved['ok'] && 'bot@proj.iam.gserviceaccount.com' === Credentials::email() && false === strpos( (string) $GLOBALS['o'][ Credentials::OPTION ], 'BEGIN' ) );
$account = Credentials::account();
check( 'account round trip', null !== $account && trim( $pem ) === $account['private_key'] && false === array_key_exists( 'project_id', $account ) );
check( 'save rejects bad file and keeps nothing new', false === Credentials::save( 'x' )['ok'] );

// JWT.
$jwt   = ServiceAccountAuth::build_jwt( $account, 1700000000 );
$parts = explode( '.', $jwt );
$dec   = static function ( string $s ): string { return base64_decode( strtr( $s, '-_', '+/' ) ); };
check( 'jwt has three parts', 3 === count( $parts ) );
$claims = json_decode( $dec( $parts[1] ), true );
check( 'jwt claims', 'bot@proj.iam.gserviceaccount.com' === $claims['iss'] && ServiceAccountAuth::SCOPE === $claims['scope'] && ServiceAccountAuth::TOKEN_URL === $claims['aud'] && 1700003600 === $claims['exp'] );
check( 'jwt header', 'RS256' === json_decode( $dec( $parts[0] ), true )['alg'] );
check( 'jwt signature verifies', 1 === openssl_verify( $parts[0] . '.' . $parts[1], $dec( $parts[2] ), $public, OPENSSL_ALGO_SHA256 ) );
check( 'jwt is url safe', 1 !== preg_match( '/[+\/=]/', $jwt ) );
check( 'jwt with a broken key is empty', '' === ServiceAccountAuth::build_jwt( array( 'client_email' => 'a@b.c', 'private_key' => 'bad' ), 1 ) );

// Token exchange.
$sent = array();
$ok   = function ( string $m, string $u, array $a ) use ( &$sent ) { $sent[] = array( $m, $u, $a ); return array( 'code' => 200, 'body' => json_encode( array( 'access_token' => 'tok123', 'expires_in' => 3600 ) ) ); };
$auth = new ServiceAccountAuth( $account, $ok );
$err  = 'x';
check( 'token obtained', 'tok123' === $auth->token( $err ) && '' === $err );
check( 'token request is a jwt bearer grant to Google', 'POST' === $sent[0][0] && ServiceAccountAuth::TOKEN_URL === $sent[0][1] && 'urn:ietf:params:oauth:grant-type:jwt-bearer' === $sent[0][2]['body']['grant_type'] && '' !== $sent[0][2]['body']['assertion'] );
$auth->token( $err );
check( 'token is kept, no second request', 1 === count( $sent ) );
$GLOBALS['t'] = array();
$bad = new ServiceAccountAuth( $account, function () { return array( 'code' => 400, 'body' => '{"error":"invalid_grant"}' ); } );
check( 'refused sign-in is auth', '' === $bad->token( $err ) && 'auth' === $err );
$down = new ServiceAccountAuth( $account, function () { return null; } );
check( 'no network is network', '' === $down->token( $err ) && 'network' === $err );
$busy = new ServiceAccountAuth( $account, function () { return array( 'code' => 503, 'body' => '' ); } );
check( 'google 5xx is network', '' === $busy->token( $err ) && 'network' === $err );

// Search Console client.
$tokens = new class() implements TokenProvider {
	public string $give = 'T';
	public string $why  = '';
	public function token( string &$error ): string { $error = $this->why; return $this->give; }
};
$calls = array();
$reply = array( 'code' => 200, 'body' => '{}' );
$http  = function ( string $m, string $u, array $a ) use ( &$calls, &$reply ) { $calls[] = array( $m, $u, $a ); return $reply; };
$sc    = new SearchConsole( $tokens, $http );
$reply = array( 'code' => 200, 'body' => json_encode( array( 'siteEntry' => array( array( 'siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner' ) ) ) ) );
$r     = $sc->sites();
check( 'sites parsed', $r['ok'] && 'sc-domain:example.com' === $r['data'][0]['siteUrl'] );
check( 'sites sends bearer token', 'GET' === $calls[0][0] && 'Bearer T' === $calls[0][2]['headers']['Authorization'] && SearchConsole::SITES_URL === $calls[0][1] );
$reply = array( 'code' => 200, 'body' => json_encode( array( 'rows' => array( array( 'keys' => array( 'x' ), 'clicks' => 1 ) ) ) ) );
$r     = $sc->analytics( 'sc-domain:example.com', '2026-01-01', '2026-01-28', array( 'page' ), 5000 );
check( 'analytics rows parsed', $r['ok'] && 1 === count( $r['data'] ) );
$last = end( $calls );
$body = json_decode( $last[2]['body'], true );
check( 'analytics url encodes the property', false !== strpos( $last[1], rawurlencode( 'sc-domain:example.com' ) . '/searchAnalytics/query' ) );
check( 'analytics body: dimensions and capped row limit', array( 'page' ) === $body['dimensions'] && 1000 === $body['rowLimit'] && '2026-01-01' === $body['startDate'] && 'application/json' === $last[2]['headers']['Content-Type'] );
$sc->analytics( 'p', 'a', 'b', array(), 1 );
check( 'no dimensions means one total row', false === array_key_exists( 'dimensions', json_decode( end( $calls )[2]['body'], true ) ) );

foreach ( array( 429 => 'quota', 401 => 'auth', 500 => 'network' ) as $code => $why ) {
	$reply = array( 'code' => $code, 'body' => '{}' );
	check( "http $code is $why", $why === $sc->sites()['error'] );
}
$reply = array( 'code' => 403, 'body' => json_encode( array( 'error' => array( 'message' => 'Google Search Console API has not been used in project 1 before or it is disabled.' ) ) ) );
check( '403 with disabled API is api_disabled', 'api_disabled' === $sc->sites()['error'] );
$reply = array( 'code' => 403, 'body' => json_encode( array( 'error' => array( 'message' => 'User does not have sufficient permission for site' ) ) ) );
check( '403 otherwise is forbidden', 'forbidden' === $sc->sites()['error'] );
$reply = array( 'code' => 403, 'body' => json_encode( array( 'error' => array( 'message' => 'Quota exceeded' ) ) ) );
check( '403 quota is quota', 'quota' === $sc->sites()['error'] );
$tokens->give = '';
$tokens->why  = 'network';
check( 'token failure passes its reason', 'network' === $sc->sites()['error'] );
$tokens->why = '';
check( 'token failure defaults to auth', 'auth' === $sc->sites()['error'] );
$gone = new SearchConsole( $tokens, function () { return null; } );
$tokens->give = 'T';
check( 'no response is network', 'network' === $gone->sites()['error'] );

// Service.
list( $start, $end ) = Service::period( strtotime( '2026-12-03 10:00:00 UTC' ) );
check( 'period ends 3 days ago and covers 28 days', '2026-11-30' === $end && '2026-11-03' === $start );
check( 'published pages', array( 1 => 'https://example.com/', 2 => 'https://example.com/about/', 3 => 'https://example.com/blog/' ) === Service::published() );
$GLOBALS['o'] = array();
check( 'not connected', 'none' === Service::report()['error'] && false === Service::connected() );
Credentials::save( $file );
check( 'connected after saving', Service::connected() );
$GLOBALS['t'][ Service::CACHE ] = array( 'report' => array( 'clicks' => 5 ), 'property' => 'p', 'time' => 9 );
$cached = Service::report();
check( 'fresh copy is used without asking Google', $cached['ok'] && 5 === $cached['report']['clicks'] );
Credentials::clear();
check( 'clear forgets account and copy', false === Service::connected() && false === get_transient( Service::CACHE ) && '' === Credentials::email() );

echo $failed ? "\n$failed FAILED\n" : "\nAll passed\n";
exit( $failed ? 1 : 0 );
}
