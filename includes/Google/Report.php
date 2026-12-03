<?php
/**
 * Turns Search Console numbers into the "How Google sees you" summary.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic, no WordPress and no network: it only compares what Google reports with the website's own pages.
 * A page that appeared in Google results during the period is "shown". A published page that did not is
 * listed, because it is the one to look at first.
 */
final class Report {

	/**
	 * Builds the summary.
	 *
	 * @param array<string,mixed>                                                                $totals Row of the query without dimensions.
	 * @param array<int,array{keys?:array<int,string>,clicks?:int|float,impressions?:int|float}> $pages  Rows by page address.
	 * @param array<int,array{keys?:array<int,string>,clicks?:int|float,impressions?:int|float}> $queries Rows by search phrase.
	 * @param array<int,string>                                                                  $published Page ID => address.
	 * @return array{clicks:int,impressions:int,position:float,shown:int[],not_shown:int[],total:int,queries:array<int,array{query:string,clicks:int,impressions:int}>}
	 */
	public static function summarize( array $totals, array $pages, array $queries, array $published ): array {
		$seen = array();
		foreach ( $pages as $row ) {
			$key = self::normalize( isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '' );
			if ( '' !== $key && (int) ( $row['impressions'] ?? 0 ) > 0 ) {
				$seen[ $key ] = true;
			}
		}

		$shown     = array();
		$not_shown = array();
		foreach ( $published as $id => $url ) {
			if ( isset( $seen[ self::normalize( (string) $url ) ] ) ) {
				$shown[] = (int) $id;
			} else {
				$not_shown[] = (int) $id;
			}
		}

		$top = array();
		foreach ( $queries as $row ) {
			$phrase = isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '';
			if ( '' === $phrase ) {
				continue;
			}
			$top[] = array(
				'query'       => $phrase,
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impressions' => (int) ( $row['impressions'] ?? 0 ),
			);
		}
		usort(
			$top,
			static function ( array $a, array $b ): int {
				return array( $b['clicks'], $b['impressions'] ) <=> array( $a['clicks'], $a['impressions'] );
			}
		);

		return array(
			'clicks'      => (int) ( $totals['clicks'] ?? 0 ),
			'impressions' => (int) ( $totals['impressions'] ?? 0 ),
			'position'    => round( (float) ( $totals['position'] ?? 0 ), 1 ),
			'shown'       => $shown,
			'not_shown'   => $not_shown,
			'total'       => count( $published ),
			'queries'     => array_slice( $top, 0, 5 ),
		);
	}

	/**
	 * Makes two spellings of the same page comparable: same host without "www", no scheme, no fragment,
	 * no trailing slash, lower case. A query stays, because plain permalinks ("?p=12") need it to tell pages apart.
	 *
	 * @param string $url Page address.
	 * @return string Empty when the address cannot be read.
	 */
	public static function normalize( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( (string) $parts['host'] );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		$path  = isset( $parts['path'] ) ? rtrim( rawurldecode( (string) $parts['path'] ), '/' ) : '';
		$query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : ''; // Sites with plain permalinks tell pages apart by the query.
		return strtolower( $host . $path . $query );
	}
}
