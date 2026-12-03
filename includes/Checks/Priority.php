<?php
/**
 * Decides which problems to show first (project plan section 7, "Top 5 prioritisation").
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * Priority = severity points x page importance x category weight. Pure logic, so it can be tested without WordPress.
 */
final class Priority {

	/**
	 * Most issues one page may contribute to the list, so one problem page cannot fill it.
	 */
	public const MAX_PER_PAGE = 2;

	/**
	 * When one check fails on more pages than this, the list shows a single grouped issue.
	 */
	public const GROUP_OVER = 5;

	/**
	 * Problems that hide a page or leave it without the basics.
	 */
	private const CRITICAL = array( 'meta_missing', 'title_missing', 'title_duplicate', 'h1_missing', 'noindex_page', 'canonical_invalid', 'canonical_other_domain' );

	/**
	 * How serious a problem is.
	 *
	 * @param string $key Issue key, for example meta_missing.
	 * @return string 'critical' or 'warning'
	 */
	public static function severity( string $key ): string {
		return in_array( $key, self::CRITICAL, true ) ? 'critical' : 'warning';
	}

	/**
	 * Severity points: 3 for critical, 1 for warning.
	 *
	 * @param string $key Issue key.
	 * @return int
	 */
	public static function points( string $key ): int {
		return 'critical' === self::severity( $key ) ? 3 : 1;
	}

	/**
	 * Weight of the category a check belongs to.
	 *
	 * @param string $key Issue key.
	 * @return int
	 */
	public static function weight( string $key ): int {
		// Canonical counts as much as titles and descriptions: Google relies on it to decide which address to index.
		if ( 0 === strpos( $key, 'meta_' ) || 0 === strpos( $key, 'title_' ) || 0 === strpos( $key, 'canonical_' ) ) {
			return 30;
		}
		return 20;
	}

	/**
	 * Ranks the problems and returns the first few.
	 *
	 * @param array<int,array{key:string,count:int,post_ids:int[]}> $all        Every problem, from Score::compute().
	 * @param array<int,int>                                        $importance Page ID => importance (home 3, main menu 2, others 1).
	 * @param int                                                   $limit      Most items to return.
	 * @param string                                                $only       Empty for all, or 'critical' or 'warning'.
	 * @return array<int,array{key:string,post_id:int,count:int,grouped:bool,severity:string,priority:int}>
	 */
	public static function rank( array $all, array $importance, int $limit = 5, string $only = '' ): array {
		$items = array();
		foreach ( $all as $issue ) {
			$key = (string) $issue['key'];
			$sev = self::severity( $key );
			if ( '' !== $only && $sev !== $only ) {
				continue;
			}
			$ids = array_map( 'intval', $issue['post_ids'] );
			sort( $ids );
			if ( ! $ids ) {
				continue;
			}
			if ( count( $ids ) > self::GROUP_OVER ) {
				$best    = max( array_map( static fn( int $id ): int => $importance[ $id ] ?? 1, $ids ) );
				$items[] = array(
					'key'      => $key,
					'post_id'  => $ids[0],
					'count'    => count( $ids ),
					'grouped'  => true,
					'severity' => $sev,
					'priority' => self::points( $key ) * $best * self::weight( $key ),
				);
				continue;
			}
			foreach ( $ids as $id ) {
				$items[] = array(
					'key'      => $key,
					'post_id'  => $id,
					'count'    => 1,
					'grouped'  => false,
					'severity' => $sev,
					'priority' => self::points( $key ) * ( $importance[ $id ] ?? 1 ) * self::weight( $key ),
				);
			}
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				if ( $a['priority'] !== $b['priority'] ) {
					return $b['priority'] <=> $a['priority'];
				}
				$a_missing = false !== strpos( $a['key'], 'missing' );
				$b_missing = false !== strpos( $b['key'], 'missing' );
				if ( $a_missing !== $b_missing ) {
					return $a_missing ? -1 : 1; // Missing fields are quickest to fix.
				}
				if ( $a['post_id'] !== $b['post_id'] ) {
					return $a['post_id'] <=> $b['post_id'];
				}
				return strcmp( $a['key'], $b['key'] );
			}
		);

		$per_page = array();
		$out      = array();
		foreach ( $items as $item ) {
			if ( ! $item['grouped'] ) {
				$per_page[ $item['post_id'] ] = ( $per_page[ $item['post_id'] ] ?? 0 ) + 1;
				if ( $per_page[ $item['post_id'] ] > self::MAX_PER_PAGE ) {
					continue;
				}
			}
			$out[] = $item;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}
