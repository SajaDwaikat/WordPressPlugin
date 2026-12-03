<?php
/**
 * Keeps the Google service account file safely.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * The owner pastes the JSON file of a Google service account. Only the two values needed to sign in are kept
 * (the account's email and its private key), and the private key is encrypted with a key made from the website's
 * own secret salts, so a copy of the database alone does not reveal it. It is never printed back or logged.
 */
final class Credentials {

	public const OPTION = 'sos_google_account';

	public const EMAIL = 'sos_google_email';

	public const REFRESH = 'sos_google_refresh';

	/**
	 * Reads and checks the pasted file.
	 *
	 * @param string $json Content of the service account file.
	 * @return array{ok:bool,error:string,account:array{client_email:string,private_key:string}} Error is one of: json, type, fields, key.
	 */
	public static function parse( string $json ): array {
		$fail = static function ( string $error ): array {
			return array(
				'ok'      => false,
				'error'   => $error,
				'account' => array(
					'client_email' => '',
					'private_key'  => '',
				),
			);
		};

		$data = json_decode( trim( $json ), true );
		if ( ! is_array( $data ) ) {
			return $fail( 'json' );
		}
		if ( 'service_account' !== ( $data['type'] ?? '' ) ) {
			return $fail( 'type' );
		}
		$email = isset( $data['client_email'] ) && is_string( $data['client_email'] ) ? trim( $data['client_email'] ) : '';
		$key   = isset( $data['private_key'] ) && is_string( $data['private_key'] ) ? trim( $data['private_key'] ) : '';
		if ( '' === $email || '' === $key || false === strpos( $email, '@' ) ) {
			return $fail( 'fields' );
		}
		if ( false === openssl_pkey_get_private( $key ) ) {
			return $fail( 'key' );
		}
		return array(
			'ok'      => true,
			'error'   => '',
			'account' => array(
				'client_email' => $email,
				'private_key'  => $key,
			),
		);
	}

	/**
	 * Encrypts a value with a secret key.
	 *
	 * @param string $plain Text to hide.
	 * @param string $key   32 byte secret.
	 * @return string Text that is safe to store.
	 */
	public static function encrypt( string $plain, string $key ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text for storage, not obfuscation.
	}

	/**
	 * Reverses encrypt().
	 *
	 * @param string $stored Stored text.
	 * @param string $key    32 byte secret.
	 * @return string Empty when the text or the key is wrong.
	 */
	public static function decrypt( string $stored, string $key ): string {
		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads our own stored text.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $key );
		return false === $plain ? '' : $plain;
	}

	/**
	 * The secret that protects the stored key: derived from this website's own salts.
	 *
	 * @return string
	 */
	public static function secret(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . 'site-owner-seo', true );
	}

	/**
	 * Checks and stores a pasted file.
	 *
	 * @param string $json Content of the service account file.
	 * @return array{ok:bool,error:string,email:string}
	 */
	public static function save( string $json ): array {
		$parsed = self::parse( $json );
		if ( ! $parsed['ok'] ) {
			return array(
				'ok'    => false,
				'error' => $parsed['error'],
				'email' => '',
			);
		}
		$account = $parsed['account'];
		update_option( self::OPTION, self::encrypt( (string) wp_json_encode( $account ), self::secret() ), false );
		update_option( self::EMAIL, $account['client_email'], false );
		delete_option( self::REFRESH );
		return array(
			'ok'    => true,
			'error' => '',
			'email' => $account['client_email'],
		);
	}

	/**
	 * The stored account, or null when there is none or it cannot be read.
	 *
	 * @return array{client_email:string,private_key:string}|null
	 */
	public static function account(): ?array {
		$stored = get_option( self::OPTION, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return null;
		}
		$data = json_decode( self::decrypt( $stored, self::secret() ), true );
		if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
			return null;
		}
		return array(
			'client_email' => (string) $data['client_email'],
			'private_key'  => (string) $data['private_key'],
		);
	}

	/**
	 * The account's email address. It is not secret: the owner needs it to add the account in Search Console.
	 *
	 * @return string
	 */
	public static function email(): string {
		return (string) get_option( self::EMAIL, '' );
	}

	/**
	 * Keeps the refresh token of an owner who signed in with Google, encrypted.
	 *
	 * @param string $token Refresh token.
	 * @return bool False when the token looks wrong.
	 */
	public static function save_refresh_token( string $token ): bool {
		$token = trim( $token );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_\-\/.]{20,2048}$/', $token ) ) {
			return false;
		}
		update_option( self::REFRESH, self::encrypt( $token, self::secret() ), false );
		return true;
	}

	/**
	 * Keeps a sign in: the refresh token and the email of the Google account.
	 *
	 * @param string $token Refresh token.
	 * @param string $email Email of the Google account, may be empty.
	 * @return bool False when the token looks wrong.
	 */
	public static function save_oauth( string $token, string $email ): bool {
		if ( ! self::save_refresh_token( $token ) ) {
			return false;
		}
		// A sign in replaces a service account, so only one connection exists.
		delete_option( self::OPTION );
		update_option( self::EMAIL, is_email( $email ) ? $email : '', false );
		return true;
	}

	/**
	 * The saved refresh token, or an empty string.
	 *
	 * @return string
	 */
	public static function refresh_token(): string {
		$stored = get_option( self::REFRESH, '' );
		return is_string( $stored ) && '' !== $stored ? self::decrypt( $stored, self::secret() ) : '';
	}

	/**
	 * How the owner connected: oauth, service or an empty string.
	 *
	 * @return string
	 */
	public static function method(): string {
		if ( '' !== self::refresh_token() ) {
			return 'oauth';
		}
		return null !== self::account() ? 'service' : '';
	}

	/**
	 * Forgets the account and every saved Google answer.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
		delete_option( self::EMAIL );
		delete_option( self::REFRESH );
		Service::forget();
	}
}
