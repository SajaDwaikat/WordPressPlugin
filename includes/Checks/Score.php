<?php
/**
 * Overall SEO score and the issues to fix first.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * Combines the results of the three page checks. Pure PHP, so it can be unit tested without WordPress.
 *
 * Every published page is tested up to six times: has a good description, has a good title, has a sound canonical,
 * has exactly one H1, has alt text on its images, and is open to search engines (no noindex). The score is the share of those tests that pass, from 0 to 100.
 * All tests count the same. A page that could not be read for the last three tests is not counted against the score.
 */
final class Score {

	public const TOP_ISSUES = 5;

	/**
	 * Issue keys, most serious first. Used to order issues that affect the same number of pages.
	 */
	public const SEVERITY = array(
		'noindex_page',
		'title_missing',
		'meta_missing',
		'canonical_invalid',
		'canonical_other_domain',
		'canonical_insecure',
		'title_duplicate',
		'meta_too_long',
		'title_too_long',
		'meta_too_short',
		'title_too_short',
		'canonical_other_page',
		'h1_missing',
		'h1_multiple',
		'alt_missing',
	);

	/**
	 * Works out the score and the top issues.
	 *
	 * @param array               $meta      Result of MetaDescriptionCheck::run().
	 * @param array               $titles    Result of TitleCheck::run().
	 * @param array               $canonical Result of CanonicalCheck::run().
	 * @param array|null          $h1   Result of H1Check::from_scan(), or null to leave the H1 test out.
	 * @param array|null          $alt  Result of ImageAltCheck::from_scan(), or null to leave the alt text test out.
	 * @param array|null          $noindex Result of NoindexCheck::from_scan(), or null to leave the search visibility test out.
	 * @param array<int,int>|null $importance Page ID => importance (home 3, main menu 2, others 1). When given, the score follows the weighted formula of the plan (section 7).
	 * @param int[]               $page_ids   Every page that is scored. Needed with $importance.
	 * @param array|null          $speed      Saved PageSpeed scores ('mobile' and/or 'desktop', 0 to 100), or null to leave speed out.
	 * @return array{score:?int,issues:array<int,array{key:string,count:int,post_ids:int[]}>} Score is null when there are no pages.
	 */
	public static function compute( array $meta, array $titles, array $canonical, ?array $h1 = null, ?array $alt = null, ?array $noindex = null, ?array $importance = null, array $page_ids = array(), ?array $speed = null ): array {
		$total = (int) $titles['total'];

		$issues = array();
		foreach ( $meta['problems'] as $kind => $ids ) {
			$issues[ 'meta_' . $kind ] = array_map( 'intval', $ids );
		}
		foreach ( $titles['problems'] as $kind => $ids ) {
			$issues[ 'title_' . $kind ] = array_map( 'intval', $ids );
		}
		foreach ( $canonical['problems'] as $kind => $ids ) {
			$issues[ 'canonical_' . $kind ] = array_map( 'intval', $ids );
		}

		if ( null !== $h1 ) {
			foreach ( $h1['problems'] as $kind => $ids ) {
				$issues[ 'h1_' . $kind ] = array_map( 'intval', $ids );
			}
		}

		if ( null !== $alt ) {
			foreach ( $alt['problems'] as $kind => $ids ) {
				$issues[ 'alt_' . $kind ] = array_map( 'intval', $ids );
			}
		}

		if ( null !== $noindex ) {
			foreach ( $noindex['problems'] as $kind => $ids ) {
				$issues[ 'noindex_' . $kind ] = array_map( 'intval', $ids );
			}
		}

		// A page that has two problems in one check still fails that check only once.
		$failed = count( self::union( $meta['problems'] ) )
			+ count( self::union( $titles['problems'] ) )
			+ count( self::union( $canonical['problems'] ) );

		$tests = 3 * $total;
		if ( null !== $h1 ) {
			$failed += count( self::union( $h1['problems'] ) );
			$tests  += min( $total, (int) $h1['checked'] );
		}
		if ( null !== $alt ) {
			$failed += count( self::union( $alt['problems'] ) );
			$tests  += min( $total, (int) $alt['checked'] );
		}

		if ( null !== $noindex ) {
			$failed += count( self::union( $noindex['problems'] ) );
			$tests  += min( $total, (int) $noindex['checked'] );
		}

		$score      = $total > 0 ? (int) round( 100 * ( $tests - $failed ) / $tests ) : null;
		$speed_used = null !== $speed && ( isset( $speed['mobile'] ) || isset( $speed['desktop'] ) );
		if ( null !== $importance && $total > 0 && $page_ids ) {
			$score = self::weighted( $issues, $page_ids, $importance, $total, array( $h1, $alt, $noindex ), $speed );
		}

		$list = array();
		foreach ( $issues as $key => $ids ) {
			if ( $ids ) {
				$list[] = array(
					'key'      => $key,
					'count'    => count( $ids ),
					'post_ids' => $ids,
				);
			}
		}

		usort(
			$list,
			static function ( array $a, array $b ): int {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				return array_search( $a['key'], self::SEVERITY, true ) <=> array_search( $b['key'], self::SEVERITY, true );
			}
		);

		return array(
			'score'  => $score,
			'issues' => array_slice( $list, 0, self::TOP_ISSUES ),
			'all'    => $list,
			'speed'  => null !== $importance && $speed_used,
			'tests'  => $tests,
			'failed' => $failed,
		);
	}

	/**
	 * Weighted score, as in the plan: Score = 100 x sum(W_c x S_c) / sum(W_c), where S_c is the importance-weighted
	 * average of the page values (pass = 1, warning = 0.5, critical = 0; the worst check of a category decides).
	 * The speed category is left out when no PageSpeed score is known.
	 *
	 * @param array<string,int[]> $issues     Issue key => page IDs.
	 * @param int[]               $page_ids   Pages that are scored.
	 * @param array<int,int>      $importance Page ID => importance.
	 * @param int                 $total      Number of pages.
	 * @param array<int,?array>   $extra      Results of the H1, alt text and noindex checks (null when not run).
	 * @param array|null          $speed      PageSpeed scores.
	 * @return int
	 */
	private static function weighted( array $issues, array $page_ids, array $importance, int $total, array $extra, ?array $speed ): int {
		$sum_i = 0;
		foreach ( $page_ids as $id ) {
			$sum_i += $importance[ (int) $id ] ?? 1;
		}
		$groups = array(
			'title_'     => 1.0,
			'meta_'      => 1.0,
			'canonical_' => 1.0,
		);
		// Checks that read the rendered page only count the pages that could be read.
		$read = array();
		foreach ( $extra as $result ) {
			if ( null !== $result ) {
				$read[] = min( $total, (int) $result['checked'] ) / $total;
			}
		}
		if ( $read ) {
			$groups['content'] = array_sum( $read ) / count( $read );
		}

		$weighted = 0.0;
		$weights  = 0;
		foreach ( $groups as $prefix => $share ) {
			$value = array();
			foreach ( $issues as $key => $ids ) {
				$in = 'content' === $prefix ? ( 0 === strpos( $key, 'h1_' ) || 0 === strpos( $key, 'alt_' ) || 0 === strpos( $key, 'noindex_' ) ) : 0 === strpos( $key, $prefix );
				if ( ! $in ) {
					continue;
				}
				$v = 'critical' === Priority::severity( $key ) ? 0.0 : 0.5;
				foreach ( $ids as $id ) {
					$value[ (int) $id ] = min( $value[ (int) $id ] ?? 1.0, $v );
				}
			}
			$denominator = $sum_i * $share;
			if ( $denominator <= 0 ) {
				continue;
			}
			$penalty = 0.0;
			foreach ( $value as $id => $v ) {
				$penalty += ( $importance[ $id ] ?? 1 ) * ( 1 - $v );
			}
			$w         = Priority::weight( 'content' === $prefix ? 'h1_missing' : $prefix . 'x' );
			$weighted += $w * max( 0.0, 1 - $penalty / $denominator );
			$weights  += $w;
		}

		if ( null !== $speed ) {
			$parts = array();
			foreach ( array(
				'mobile'  => 0.6,
				'desktop' => 0.4,
			) as $device => $share ) {
				if ( isset( $speed[ $device ] ) && null !== $speed[ $device ] ) {
					$s       = (int) $speed[ $device ];
					$parts[] = array( $share, $s < 50 ? 0.0 : ( $s < 90 ? 0.5 : 1.0 ) );
				}
			}
			if ( $parts ) {
				$share_sum = array_sum( array_column( $parts, 0 ) );
				$s_c       = 0.0;
				foreach ( $parts as $part ) {
					$s_c += $part[0] / $share_sum * $part[1];
				}
				$weighted += 20 * $s_c;
				$weights  += 20;
			}
		}

		return $weights > 0 ? (int) round( 100 * $weighted / $weights ) : 0;
	}

	/**
	 * All different page IDs found in a set of problem lists.
	 *
	 * @param array<string,int[]> $problems Problem name => page IDs.
	 * @return int[]
	 */
	private static function union( array $problems ): array {
		$ids = array();
		foreach ( $problems as $list ) {
			foreach ( $list as $id ) {
				$ids[ (int) $id ] = true;
			}
		}
		return array_keys( $ids );
	}
}
