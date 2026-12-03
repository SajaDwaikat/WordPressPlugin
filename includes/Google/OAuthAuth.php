<?php
/**
 * Access tokens for an owner who signed in with Google.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * The website keeps only a refresh token (encrypted). To get a short access token it asks the relay, which adds the
 * app secret and talks to Google. The access token is kept until just before it expires.
 */
final class OAuthAuth implements TokenProvider {

	/**
	 * The refresh token.
	 *
	 * @var string
	 */
	private string $refresh;

	/**
	 * Relay address.
	 *
	 * @var string
	 */
	private string $relay;

	/**
	 * Request sender: function( string $method, string $url, array $args ): array{code:int,body:string}|null.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Creates the provider.
	 *
	 * @param string        $refresh Refresh token.
	 * @param string        $relay   Relay address.
	 * @param callable|null $http    Request sender, for tests. Defaults to WordPress.
	 */
	public function __construct( string $refresh, string $relay, ?callable $http = null ) {
		$this->refresh = $refresh;
		$this->relay   = $relay;
		$this->http    = $http ?? array( Http::class, 'send' );
	}

	/**
	 * A valid access token.
	 *
	 * @param string $error Filled with auth or network when there is no token. "auth" means the owner must sign in again.
	 * @return string
	 */
	public function token( string &$error ): string {
		$error = '';
		$cache = 'sos_google_token_' . md5( $this->refresh );
		$kept  = get_transient( $cache );
		if ( is_string( $kept ) && '' !== $kept ) {
			return $kept;
		}
		if ( '' === $this->relay ) {
			$error = 'auth';
			return '';
		}

		$answer = call_user_func(
			$this->http,
			'POST',
			$this->relay . '/refresh',
			array( 'body' => array( 'refresh_token' => $this->refresh ) )
		);
		if ( null === $answer ) {
			$error = 'network';
			return '';
		}
		$data = json_decode( $answer['body'], true );
		if ( 200 !== $answer['code'] || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			$error = $answer['code'] >= 500 || 0 === $answer['code'] ? 'network' : 'auth';
			return '';
		}

		$token   = (string) $data['access_token'];
		$expires = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		set_transient( $cache, $token, max( 60, $expires - 120 ) );
		return $token;
	}
}
