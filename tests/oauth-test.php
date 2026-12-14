<?php
/**
 * Unit tests for signing in with Google: relay address rules, state handling, the access token provider and
 * the saved refresh token. No network and no WordPress. Run: php tests/oauth-test.php
 */

namespace {
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'SOS_VERSION', 'test' );
$GLOBALS['t'] = array();
$GLOBALS['o'] = array();
$GLOBALS['filter'] = null;
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_salt( $s ) { return 'salt-' . $s; }
function is_email( $e ) { return false !== filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function apply_filters( $tag, $value ) { return null === $GLOBALS['filter'] ? $value : $GLOBALS['filter']; }
function get_transient( $k ) { return $GLOBALS['t'][ $k ] ?? false; }
function set_transient( $k, $v, $e ) { $GLOBALS['t'][ $k ] = $v; $GLOBALS['ttl'][ $k ] = $e; return true; }
function delete_transient( $k ) { unset( $GLOBALS['t'][ $k ] ); return true; }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['o'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['o'][ $k ] ); return true; }
foreach ( array( 'TokenProvider', 'Credentials', 'Http', 'OAuthFlow', 'OAuthAuth' ) as $f ) {
	require __DIR__ . '/../includes/Google/' . $f . '.php';
}
}
namespace SiteOwnerSEO\Google { final class Service { public static function forget(): void {} } }

namespace {
use SiteOwnerSEO\Google\Credentials;
use SiteOwnerSEO\Google\OAuthAuth;
use SiteOwnerSEO\Google\OAuthFlow;

$failed = 0;
function check( string $name, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$failed += $ok ? 0 : 1;
}

// Relay address.
check( 'relay is the author relay by default', 'https://sajamohammad.site/seo-relay' === OAuthFlow::relay() );
$GLOBALS['filter'] = 'https://relay.example.com/';
check( 'relay https trimmed', 'https://relay.example.com' === OAuthFlow::relay() );
$GLOBALS['filter'] = 'http://relay.example.com';
check( 'relay refuses plain http', '' === OAuthFlow::relay() );
$GLOBALS['filter'] = 'http://127.0.0.1:8099';
check( 'relay allows http on this computer', 'http://127.0.0.1:8099' === OAuthFlow::relay() );
$GLOBALS['filter'] = 'http://localhost.evil.com';
check( 'relay refuses lookalike localhost', '' === OAuthFlow::relay() );
$GLOBALS['filter'] = 'javascript:alert(1)';
check( 'relay refuses other schemes', '' === OAuthFlow::relay() );
$GLOBALS['filter'] = '';
check( 'filter can turn sign in off', '' === OAuthFlow::relay() );
$GLOBALS['filter'] = null;

// State.
$s = OAuthFlow::new_state();
check( 'state is 32 hex', 1 === preg_match( '/^[a-f0-9]{32}$/', $s ) );
check( 'state differs each time', $s !== OAuthFlow::new_state() );
check( 'state matches itself', OAuthFlow::state_matches( $s, $s ) );
check( 'state rejects other', ! OAuthFlow::state_matches( $s, OAuthFlow::new_state() ) );
check( 'state rejects empty issued', ! OAuthFlow::state_matches( '', '' ) );
check( 'state rejects wrong shape', ! OAuthFlow::state_matches( 'abc', 'abc' ) );
$u = OAuthFlow::start_url( 'https://r.example.com', 'https://site.test/wp-admin/admin-post.php?action=x', $s );
parse_str( (string) parse_url( $u, PHP_URL_QUERY ), $q );
check( 'start url carries return and state', 'https://site.test/wp-admin/admin-post.php?action=x' === $q['return'] && $s === $q['state'] && 0 === strpos( $u, 'https://r.example.com/start?' ) );

// Refresh token storage.
check( 'refresh token rejects short', ! Credentials::save_refresh_token( 'abc' ) );
check( 'refresh token rejects spaces', ! Credentials::save_refresh_token( str_repeat( 'a b', 12 ) ) );
$rt = '1//0gAbCdEfGhIjKlMnOpQrStUvWxYz-_0123456789';
check( 'save_oauth ok', Credentials::save_oauth( $rt, 'me@example.com' ) );
check( 'refresh token round trip', $rt === Credentials::refresh_token() );
check( 'refresh token stored encrypted', false === strpos( (string) $GLOBALS['o'][ Credentials::REFRESH ], $rt ) );
check( 'email stored', 'me@example.com' === Credentials::email() );
check( 'method oauth', 'oauth' === Credentials::method() );
Credentials::save_oauth( $rt, 'not an email' );
check( 'bad email dropped', '' === Credentials::email() );
$GLOBALS['o'][ Credentials::OPTION ] = 'x';
Credentials::save_oauth( $rt, 'me@example.com' );
check( 'sign in replaces a service account', ! isset( $GLOBALS['o'][ Credentials::OPTION ] ) );
Credentials::clear();
check( 'clear removes token and email', '' === Credentials::refresh_token() && '' === Credentials::email() && '' === Credentials::method() );

// Provider.
$calls = array();
$ok = static function ( string $m, string $u, array $a ) use ( &$calls ): array {
	$calls[] = array( $m, $u, $a );
	return array( 'code' => 200, 'body' => '{"access_token":"AT1","expires_in":3600}' );
};
$p = new OAuthAuth( $rt, 'https://r.example.com', $ok );
$e = 'x';
check( 'token fetched', 'AT1' === $p->token( $e ) && '' === $e );
check( 'asks the relay refresh endpoint with the refresh token', 'POST' === $calls[0][0] && 'https://r.example.com/refresh' === $calls[0][1] && $rt === $calls[0][2]['body']['refresh_token'] );
check( 'token cached until shortly before expiry', 'AT1' === $p->token( $e ) && 1 === count( $calls ) && 3480 === $GLOBALS['ttl'][ 'sos_google_token_' . md5( $rt ) ] );
$GLOBALS['t'] = array();
$bad = new OAuthAuth( $rt, 'https://r.example.com', static fn() => array( 'code' => 401, 'body' => '{"error":"refresh_failed"}' ) );
check( 'refused refresh token is auth', '' === $bad->token( $e ) && 'auth' === $e );
$down = new OAuthAuth( $rt, 'https://r.example.com', static fn() => null );
check( 'no answer is network', '' === $down->token( $e ) && 'network' === $e );
$busy = new OAuthAuth( $rt, 'https://r.example.com', static fn() => array( 'code' => 502, 'body' => '' ) );
check( 'relay error 502 is network', '' === $busy->token( $e ) && 'network' === $e );
$junk = new OAuthAuth( $rt, 'https://r.example.com', static fn() => array( 'code' => 200, 'body' => 'nope' ) );
check( 'unreadable answer is auth', '' === $junk->token( $e ) && 'auth' === $e );
$none = new OAuthAuth( $rt, '', $ok );
check( 'no relay is auth', '' === $none->token( $e ) && 'auth' === $e );

echo $failed ? "\n$failed FAILED\n" : "\nAll passed\n";
exit( $failed ? 1 : 0 );
}
