<?php
/**
 * Sends the requests to Google.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * One small place that talks to the network, so everything else can be tested without it.
 */
final class Http {

	public const TIMEOUT = 25;

	/**
	 * Sends one request.
	 *
	 * @param string              $method GET or POST.
	 * @param string              $url    Full address (always a Google address).
	 * @param array<string,mixed> $args   WordPress request arguments (headers, body).
	 * @return array{code:int,body:string}|null Null when the request could not be made at all.
	 */
	public static function send( string $method, string $url, array $args = array() ): ?array {
		$args['method']     = $method;
		$args['timeout']    = self::TIMEOUT;
		$args['user-agent'] = 'SiteOwnerSEO/' . SOS_VERSION;

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return null;
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
