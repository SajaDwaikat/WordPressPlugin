<?php
/**
 * The "How Google sees you" data, ready for the dashboard.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

use SiteOwnerSEO\Checks\PageSpeed;
use SiteOwnerSEO\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the pieces: finds the connection, finds the property of this website, asks Search Console for the last
 * 28 complete days, and keeps the summary for six hours because the numbers only change once a day.
 */
final class Service {

	public const CACHE = 'sos_google_report';

	public const CACHE_SECONDS = 6 * HOUR_IN_SECONDS;

	/**
	 * The way the owner connected, or null when not connected: signed in with Google, or a service account.
	 *
	 * @return TokenProvider|null
	 */
	public static function provider(): ?TokenProvider {
		$refresh = Credentials::refresh_token();
		if ( '' !== $refresh ) {
			return new OAuthAuth( $refresh, OAuthFlow::relay() );
		}
		$account = Credentials::account();
		return null === $account ? null : new ServiceAccountAuth( $account );
	}

	/**
	 * Whether a connection has been saved.
	 *
	 * @return bool
	 */
	public static function connected(): bool {
		return null !== self::provider();
	}

	/**
	 * Search Console data lags by about two days, so the period ends three days ago and covers 28 days.
	 *
	 * @param int $now Current time (Unix seconds).
	 * @return array{0:string,1:string} First and last day.
	 */
	public static function period( int $now ): array {
		$end = $now - 3 * DAY_IN_SECONDS;
		return array( gmdate( 'Y-m-d', $end - 27 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $end ) );
	}

	/**
	 * The summary, from the saved copy when it is fresh.
	 *
	 * @param bool $force Ask Google again.
	 * @return array{ok:bool,error:string,report:?array,property:string,time:int} Error is empty, or one of: none, local, auth, network, quota, forbidden, api_disabled, no_property.
	 */
	public static function report( bool $force = false ): array {
		$provider = self::provider();
		if ( null === $provider ) {
			return self::failed( 'none' );
		}
		if ( ! PageSpeed::is_public( home_url( '/' ) ) ) {
			return self::failed( 'local' );
		}

		if ( ! $force ) {
			$kept = get_transient( self::CACHE );
			if ( is_array( $kept ) && isset( $kept['report'], $kept['property'], $kept['time'] ) ) {
				return array(
					'ok'       => true,
					'error'    => '',
					'report'   => $kept['report'],
					'property' => (string) $kept['property'],
					'time'     => (int) $kept['time'],
				);
			}
		}

		$client = new SearchConsole( $provider );
		$sites  = $client->sites();
		if ( ! $sites['ok'] ) {
			return self::failed( $sites['error'] );
		}
		$property = Property::choose( $sites['data'], home_url( '/' ) );
		if ( '' === $property ) {
			return self::failed( 'no_property' );
		}

		list( $start, $end ) = self::period( time() );
		$totals              = $client->analytics( $property, $start, $end, array(), 1 );
		$pages               = $totals['ok'] ? $client->analytics( $property, $start, $end, array( 'page' ), 1000 ) : $totals;
		$queries             = $pages['ok'] ? $client->analytics( $property, $start, $end, array( 'query' ), 25 ) : $pages;
		foreach ( array( $totals, $pages, $queries ) as $answer ) {
			if ( ! $answer['ok'] ) {
				return self::failed( $answer['error'] );
			}
		}

		$report          = Report::summarize(
			isset( $totals['data'][0] ) && is_array( $totals['data'][0] ) ? $totals['data'][0] : array(),
			$pages['data'],
			$queries['data'],
			self::published()
		);
		$report['start'] = $start;
		$report['end']   = $end;

		$now = time();
		set_transient(
			self::CACHE,
			array(
				'report'   => $report,
				'property' => $property,
				'time'     => $now,
			),
			self::CACHE_SECONDS
		);
		return array(
			'ok'       => true,
			'error'    => '',
			'report'   => $report,
			'property' => $property,
			'time'     => $now,
		);
	}

	/**
	 * Page ID => address of every published page without a password.
	 *
	 * @return array<int,string>
	 */
	public static function published(): array {
		$ids = get_posts(
			array(
				'post_type'     => PostTypes::supported(),
				'post_status'   => 'publish',
				'fields'        => 'ids',
				'numberposts'   => -1,
				'has_password'  => false,
				'no_found_rows' => true,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$link = get_permalink( (int) $id );
			if ( is_string( $link ) && '' !== $link ) {
				$out[ (int) $id ] = $link;
			}
		}
		return $out;
	}

	/**
	 * Drops the saved copy, for example after disconnecting.
	 *
	 * @return void
	 */
	public static function forget(): void {
		delete_transient( self::CACHE );
	}

	/**
	 * A failed result.
	 *
	 * @param string $error Short reason.
	 * @return array{ok:bool,error:string,report:?array,property:string,time:int}
	 */
	private static function failed( string $error ): array {
		return array(
			'ok'       => false,
			'error'    => $error,
			'report'   => null,
			'property' => '',
			'time'     => 0,
		);
	}
}
