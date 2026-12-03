<?php
/**
 * Reads data from the Search Console API.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Plain web requests to the Search Console API. No Google library is needed: each call is one address and one
 * small JSON body. Every failure becomes one short reason, so the screen can explain it in plain words.
 */
final class SearchConsole {

	public const SITES_URL = 'https://www.googleapis.com/webmasters/v3/sites';

	/**
	 * Where access tokens come from.
	 *
	 * @var TokenProvider
	 */
	private TokenProvider $auth;

	/**
	 * Request sender: function( string $method, string $url, array $args ): array{code:int,body:string}|null.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Creates the client.
	 *
	 * @param TokenProvider $auth Source of access tokens.
	 * @param callable|null $http Request sender, for tests. Defaults to WordPress.
	 */
	public function __construct( TokenProvider $auth, ?callable $http = null ) {
		$this->auth = $auth;
		$this->http = $http ?? array( Http::class, 'send' );
	}

	/**
	 * The properties the connected account may read.
	 *
	 * @return array{ok:bool,data:array<int,array<string,mixed>>,error:string}
	 */
	public function sites(): array {
		$answer = $this->call( 'GET', self::SITES_URL );
		if ( ! $answer['ok'] ) {
			return $answer;
		}
		$list = isset( $answer['data']['siteEntry'] ) && is_array( $answer['data']['siteEntry'] ) ? $answer['data']['siteEntry'] : array();
		return array(
			'ok'    => true,
			'data'  => array_values( $list ),
			'error' => '',
		);
	}

	/**
	 * A Search Analytics query.
	 *
	 * @param string            $property   Property address.
	 * @param string            $start      First day, YYYY-MM-DD.
	 * @param string            $end        Last day, YYYY-MM-DD.
	 * @param array<int,string> $dimensions Group by: page, query. Empty for one total row.
	 * @param int               $limit      Most rows to return.
	 * @return array{ok:bool,data:array<int,array<string,mixed>>,error:string}
	 */
	public function analytics( string $property, string $start, string $end, array $dimensions, int $limit ): array {
		$body = array(
			'startDate' => $start,
			'endDate'   => $end,
			'rowLimit'  => max( 1, min( 1000, $limit ) ),
		);
		if ( array() !== $dimensions ) {
			$body['dimensions'] = array_values( $dimensions );
		}
		$answer = $this->call( 'POST', self::SITES_URL . '/' . rawurlencode( $property ) . '/searchAnalytics/query', $body );
		if ( ! $answer['ok'] ) {
			return $answer;
		}
		$rows = isset( $answer['data']['rows'] ) && is_array( $answer['data']['rows'] ) ? $answer['data']['rows'] : array();
		return array(
			'ok'    => true,
			'data'  => array_values( $rows ),
			'error' => '',
		);
	}

	/**
	 * Sends one authorised request and maps the answer.
	 *
	 * @param string                   $method GET or POST.
	 * @param string                   $url    Full address.
	 * @param array<string,mixed>|null $body   JSON body for POST.
	 * @return array{ok:bool,data:array<string,mixed>,error:string} Error is one of: auth, network, quota, forbidden, api_disabled.
	 */
	private function call( string $method, string $url, ?array $body = null ): array {
		$error = '';
		$token = $this->auth->token( $error );
		if ( '' === $token ) {
			return self::failure( '' !== $error ? $error : 'auth' );
		}

		$headers = array( 'Authorization' => 'Bearer ' . $token );
		$args    = array( 'headers' => $headers );
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}

		$answer = call_user_func( $this->http, $method, $url, $args );
		if ( null === $answer ) {
			return self::failure( 'network' );
		}
		$data = json_decode( $answer['body'], true );
		$data = is_array( $data ) ? $data : array();

		if ( 200 === $answer['code'] ) {
			return array(
				'ok'    => true,
				'data'  => $data,
				'error' => '',
			);
		}
		return self::failure( self::reason( $answer['code'], $data ) );
	}

	/**
	 * Tells apart why Google refused.
	 *
	 * @param int                 $code HTTP status.
	 * @param array<string,mixed> $data Decoded error answer.
	 * @return string auth, quota, forbidden, api_disabled or network.
	 */
	public static function reason( int $code, array $data ): string {
		$text = strtolower( (string) wp_json_encode( $data['error'] ?? array() ) );
		if ( 429 === $code ) {
			return 'quota';
		}
		if ( 401 === $code ) {
			return 'auth';
		}
		if ( 403 === $code ) {
			if ( false !== strpos( $text, 'has not been used' ) || false !== strpos( $text, 'service_disabled' ) || false !== strpos( $text, 'accessnotconfigured' ) ) {
				return 'api_disabled';
			}
			if ( false !== strpos( $text, 'quota' ) || false !== strpos( $text, 'ratelimit' ) ) {
				return 'quota';
			}
			return 'forbidden';
		}
		return 'network';
	}

	/**
	 * A failed answer.
	 *
	 * @param string $error Short reason.
	 * @return array{ok:bool,data:array<string,mixed>,error:string}
	 */
	private static function failure( string $error ): array {
		return array(
			'ok'    => false,
			'data'  => array(),
			'error' => $error,
		);
	}
}
