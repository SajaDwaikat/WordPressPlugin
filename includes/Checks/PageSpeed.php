<?php
/**
 * Page speed from Google PageSpeed Insights (project plan DB-03 and check S1).
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

use SiteOwnerSEO\Multilingual;
use SiteOwnerSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Google how fast the home page opens on phones and on computers. The answer is kept for 24 hours, because
 * Google limits how often a website may ask. An owner key raises that limit. Any failure becomes a plain message.
 */
final class PageSpeed {

	public const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	public const CACHE_SECONDS = DAY_IN_SECONDS;

	public const TIMEOUT = 25;

	/**
	 * The page that is measured: the home page, or the home page of one language on a site with several.
	 *
	 * @param string $lang Language code, or an empty string for the main home page.
	 * @return string
	 */
	public static function url( string $lang = '' ): string {
		if ( '' !== $lang && Multilingual::active() && isset( Multilingual::languages()[ $lang ] ) ) {
			return Multilingual::home_url( $lang );
		}
		return home_url( '/' );
	}

	/**
	 * Whether Google can open this address at all. A website on the owner's own computer (.local, .test,
	 * localhost, a private network address) can only be opened from that computer.
	 *
	 * @param string $url Address to check.
	 * @return bool
	 */
	public static function is_public( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || false === strpos( $host, '.' ) ) {
			return false; // For example "localhost" or a bare computer name.
		}
		if ( 1 === preg_match( '/\.(local|localhost|test|example|invalid|internal|lan|home|corp)$/', $host ) ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return true;
	}

	/**
	 * Only these two ways of measuring exist.
	 *
	 * @param string $strategy Value to check.
	 * @return string mobile or desktop
	 */
	public static function strategy( string $strategy ): string {
		return 'desktop' === $strategy ? 'desktop' : 'mobile';
	}

	/**
	 * Band of a speed score: 90 and above is good, 50 to 89 needs work, below 50 is poor.
	 *
	 * @param int $score Score from 0 to 100.
	 * @return string good, warning or critical
	 */
	public static function band( int $score ): string {
		if ( $score >= 90 ) {
			return 'good';
		}
		return $score >= 50 ? 'warning' : 'critical';
	}

	/**
	 * Reads the performance score out of Google's answer.
	 *
	 * @param mixed $json Decoded answer.
	 * @return int|null Score from 0 to 100, or null when the answer has no score.
	 */
	public static function parse( $json ): ?int {
		if ( ! is_array( $json ) ) {
			return null;
		}
		$raw = $json['lighthouseResult']['categories']['performance']['score'] ?? null;
		if ( ! is_numeric( $raw ) ) {
			return null;
		}
		return max( 0, min( 100, (int) round( 100 * (float) $raw ) ) );
	}

	/**
	 * Tells apart why Google refused: a key it does not accept, a page it cannot open, or a limit.
	 *
	 * @param mixed $json Decoded error answer.
	 * @return string key, unreachable, quota, or empty when unknown.
	 */
	public static function error_reason( $json ): string {
		if ( ! is_array( $json ) ) {
			return '';
		}
		$text = strtolower( wp_json_encode( $json['error'] ?? array() ) );
		if ( false !== strpos( $text, 'api key' ) || false !== strpos( $text, 'api_key' ) ) {
			return 'key';
		}
		if ( false !== strpos( $text, 'failed_document_request' ) || false !== strpos( $text, 'dns_failure' ) || false !== strpos( $text, 'unable to resolve' ) ) {
			return 'unreachable';
		}
		if ( false !== strpos( $text, 'quota' ) || false !== strpos( $text, 'rate' ) ) {
			return 'quota';
		}
		return '';
	}

	/**
	 * Name of the saved answer. It changes when the website address or the key changes.
	 *
	 * @param string $strategy mobile or desktop.
	 * @param string $lang     Language code, or an empty string.
	 * @return string
	 */
	private static function cache_key( string $strategy, string $lang = '' ): string {
		return 'sos_speed_' . md5( self::url( $lang ) . self::strategy( $strategy ) . (string) Settings::get( 'psi_key', '' ) );
	}

	/**
	 * The saved score, or null when there is none.
	 *
	 * @param string $strategy mobile or desktop.
	 * @param string $lang     Language code, or an empty string.
	 * @return int|null
	 */
	public static function cached( string $strategy, string $lang = '' ): ?int {
		$kept = get_transient( self::cache_key( $strategy, $lang ) );
		// Some hosts hand back numbers saved in the cache as text ("87"), so accept those too. Without this the
		// card thinks nothing is saved and asks Google again on every visit.
		return is_numeric( $kept ) ? max( 0, min( 100, (int) $kept ) ) : null;
	}

	/**
	 * Asks Google. The key is sent to Google only and never printed or logged.
	 *
	 * @param string $strategy mobile or desktop.
	 * @param bool   $force    Ask again even when there is a saved score.
	 * @param string $lang     Language code, or an empty string for the main home page.
	 * @return array{score:?int,error:string} Error is empty, or one of: quota, key, network.
	 */
	public static function fetch( string $strategy, bool $force = false, string $lang = '' ): array {
		$strategy = self::strategy( $strategy );
		$page     = self::url( $lang );
		if ( ! $force ) {
			$kept = self::cached( $strategy, $lang );
			if ( null !== $kept ) {
				return array(
					'score' => $kept,
					'error' => '',
				);
			}
		}

		if ( ! self::is_public( $page ) ) {
			return array(
				'score' => null,
				'error' => 'local',
			);
		}

		$args = array(
			'url'      => $page,
			'strategy' => $strategy,
			'category' => 'performance',
		);
		$key  = trim( (string) Settings::get( 'psi_key', '' ) );
		if ( '' !== $key ) {
			$args['key'] = $key;
		}

		$response = wp_remote_get(
			add_query_arg( array_map( 'rawurlencode', $args ), self::ENDPOINT ),
			array(
				'timeout'    => self::TIMEOUT,
				'user-agent' => 'SiteOwnerSEO/' . SOS_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'score' => null,
				'error' => 'network',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			return array(
				'score' => null,
				'error' => 'quota',
			);
		}
		if ( 400 === $code || 403 === $code ) {
			$body   = (string) wp_remote_retrieve_body( $response );
			$reason = self::error_reason( json_decode( $body, true ) );
			if ( '' === $reason ) {
				$reason = '' !== $key ? 'key' : 'network';
			}
			return array(
				'score' => null,
				'error' => $reason,
			);
		}
		$score = 200 === $code ? self::parse( json_decode( (string) wp_remote_retrieve_body( $response ), true ) ) : null;
		if ( null === $score ) {
			return array(
				'score' => null,
				'error' => 'network',
			);
		}

		set_transient( self::cache_key( $strategy, $lang ), $score, self::CACHE_SECONDS );
		update_option( 'sos_speed_time', time(), false );
		return array(
			'score' => $score,
			'error' => '',
		);
	}
}
