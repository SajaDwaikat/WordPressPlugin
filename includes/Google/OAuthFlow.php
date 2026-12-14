<?php
/**
 * The pieces of "Sign in with Google" that need no network.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Sign in goes through a small relay service run by the plugin author. Google only sends people back to addresses
 * registered in advance, and each website has a different address, so the relay is the one registered address. It
 * also holds the app secret, so the secret never ships inside the plugin. The relay does not keep any token:
 * it hands the refresh token to the website once and forgets it.
 */
final class OAuthFlow {

	/**
	 * The plugin author's relay, used when the website does not set its own address.
	 */
	const DEFAULT_RELAY = 'https://sajamohammad.site/seo-relay';

	/**
	 * The relay address. It is the plugin author's relay unless the website sets its own with the SOS_GOOGLE_RELAY
	 * constant or the site_owner_seo_google_relay filter (return an empty string to turn sign in off).
	 *
	 * @return string Address without a trailing slash, always https.
	 */
	public static function relay(): string {
		$url = defined( 'SOS_GOOGLE_RELAY' ) ? (string) SOS_GOOGLE_RELAY : self::DEFAULT_RELAY;
		$url = (string) apply_filters( 'site_owner_seo_google_relay', $url );
		$url = rtrim( trim( $url ), '/' );
		return 0 === strpos( $url, 'https://' ) || self::is_local_test( $url ) ? $url : '';
	}

	/**
	 * Plain http is accepted only for a relay running on the same computer, so the flow can be tested.
	 *
	 * @param string $url Relay address.
	 * @return bool
	 */
	private static function is_local_test( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return 0 === strpos( $url, 'http://' ) && in_array( $host, array( 'localhost', '127.0.0.1' ), true );
	}

	/**
	 * Where the browser goes to start signing in.
	 *
	 * @param string $relay  Relay address.
	 * @param string $return_url Address the relay sends the owner back to (this website's admin-post address).
	 * @param string $state  Random value that proves the owner started this sign in.
	 * @return string
	 */
	public static function start_url( string $relay, string $return_url, string $state ): string {
		return $relay . '/start?' . http_build_query(
			array(
				'return' => $return_url,
				'state'  => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * A random value for one sign in.
	 *
	 * @return string 32 hex characters.
	 */
	public static function new_state(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Whether the state that came back is the one that was issued.
	 *
	 * @param string $issued   Saved value.
	 * @param string $returned Value that came back.
	 * @return bool
	 */
	public static function state_matches( string $issued, string $returned ): bool {
		return '' !== $issued && 1 === preg_match( '/^[a-f0-9]{32}$/', $returned ) && hash_equals( $issued, $returned );
	}
}
