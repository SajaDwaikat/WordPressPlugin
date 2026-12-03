<?php
/**
 * Signs in to Google with a service account.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the signed request ("JWT", RS256) that Google exchanges for a short access token, and keeps that token
 * until just before it expires. Only read access to Search Console is asked for.
 */
final class ServiceAccountAuth implements TokenProvider {

	public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

	/**
	 * Service account values: client_email and private_key.
	 *
	 * @var array{client_email:string,private_key:string}
	 */
	private array $account;

	/**
	 * Sends a request: function( string $method, string $url, array $args ): array{code:int,body:string}|null.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Creates the provider.
	 *
	 * @param array{client_email:string,private_key:string} $account Service account values.
	 * @param callable|null                                 $http    Request sender, for tests. Defaults to WordPress.
	 */
	public function __construct( array $account, ?callable $http = null ) {
		$this->account = $account;
		$this->http    = $http ?? array( Http::class, 'send' );
	}

	/**
	 * Base64 with the URL safe alphabet and no padding, as a JWT requires.
	 *
	 * @param string $data Bytes.
	 * @return string
	 */
	public static function base64url( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by the JWT format.
	}

	/**
	 * The signed request for Google.
	 *
	 * @param array{client_email:string,private_key:string} $account Service account values.
	 * @param int                                           $now     Current time (Unix seconds).
	 * @return string Empty when signing failed.
	 */
	public static function build_jwt( array $account, int $now ): string {
		$header = self::base64url(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		);
		$claims = self::base64url(
			(string) wp_json_encode(
				array(
					'iss'   => $account['client_email'],
					'scope' => self::SCOPE,
					'aud'   => self::TOKEN_URL,
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);

		$signature = '';
		$key       = openssl_pkey_get_private( $account['private_key'] );
		if ( false === $key || ! openssl_sign( $header . '.' . $claims, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		return $header . '.' . $claims . '.' . self::base64url( $signature );
	}

	/**
	 * A valid access token.
	 *
	 * @param string $error Filled with auth or network when there is no token.
	 * @return string
	 */
	public function token( string &$error ): string {
		$error = '';
		$cache = 'sos_google_token_' . md5( $this->account['client_email'] );
		$kept  = get_transient( $cache );
		if ( is_string( $kept ) && '' !== $kept ) {
			return $kept;
		}

		$jwt = self::build_jwt( $this->account, time() );
		if ( '' === $jwt ) {
			$error = 'auth';
			return '';
		}

		$answer = call_user_func(
			$this->http,
			'POST',
			self::TOKEN_URL,
			array(
				'body' => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);
		if ( null === $answer ) {
			$error = 'network';
			return '';
		}
		$data = json_decode( $answer['body'], true );
		if ( 200 !== $answer['code'] || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			$error = $answer['code'] >= 500 ? 'network' : 'auth';
			return '';
		}

		$token   = (string) $data['access_token'];
		$expires = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		set_transient( $cache, $token, max( 60, $expires - 120 ) );
		return $token;
	}
}
