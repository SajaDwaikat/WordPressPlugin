<?php
/**
 * Dashboard check: every page should have exactly one main heading (H1).
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * The H1 is made by the theme or the page content, not saved by the plugin, so it is judged from the page
 * as a visitor gets it (see PageScan).
 */
final class H1Check {

	/**
	 * Removes the parts of a page's HTML that are not visible content: scripts, styles, templates and comments.
	 * Pure PHP, so it can be unit tested without WordPress.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function strip_noise( string $html ): string {
		$html = (string) preg_replace( '#<(script|style|template)\b.*?</\1>#is', '', $html );
		return (string) preg_replace( '#<!--.*?-->#s', '', $html );
	}

	/**
	 * Counts the H1 headings in a page's HTML. Pure PHP.
	 *
	 * @param string $html Page HTML.
	 * @return int
	 */
	public static function count_h1( string $html ): int {
		return (int) preg_match_all( '#<h1[\s>]#i', self::strip_noise( $html ) );
	}

	/**
	 * Judges the number of H1 headings. Pure PHP.
	 *
	 * @param int $count Number of H1 headings.
	 * @return string One of: ok, missing, multiple.
	 */
	public static function classify( int $count ): string {
		if ( $count < 1 ) {
			return 'missing';
		}
		return $count > 1 ? 'multiple' : 'ok';
	}

	/**
	 * Turns the page scan into the H1 result. Pure PHP.
	 *
	 * @param array $scan Result of PageScan::run().
	 * @return array{total:int,checked:int,problems:array<string,int[]>,unread:array<int,string>}
	 */
	public static function from_scan( array $scan ): array {
		$problems = array(
			'missing'  => array(),
			'multiple' => array(),
		);
		foreach ( $scan['pages'] as $id => $page ) {
			$kind = self::classify( (int) $page['h1'] );
			if ( isset( $problems[ $kind ] ) ) {
				$problems[ $kind ][] = (int) $id;
			}
		}

		return array(
			'total'    => (int) $scan['total'],
			'checked'  => (int) $scan['checked'],
			'problems' => $problems,
			'unread'   => $scan['unread'],
		);
	}
}
