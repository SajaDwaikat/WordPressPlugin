<?php
/**
 * Shows, for every page and every language, whether a translation exists and whether it is complete (ML-10).
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic, so it can be tested without WordPress. The caller says how to find a page's language and its
 * translation; this class only does the grouping and counting.
 */
final class LanguageCoverage {

	/**
	 * Builds the coverage rows. One row is one page with all its translations. A page that exists only in
	 * another language still gets its own row, with "missing" in the languages it lacks.
	 *
	 * @param int[]                                                 $ids            Published pages of every language.
	 * @param array<string,string>                                  $languages      Code => name.
	 * @param string                                                $main_language        Code of the main language.
	 * @param callable(int):string                                  $language_of    Language code of a page.
	 * @param callable(int,string):int                              $translation_of Page in another language, or 0.
	 * @param array<int,array{key:string,count:int,post_ids:int[]}> $issues         Every problem found (Score::compute()['all']).
	 * @return array{rows:array<int,array<string,array{id:int,status:string}>>,complete:int}
	 *         rows: representative page ID => language code => page ID and status (good, warning, critical or missing).
	 *         complete: number of rows that are good in every language.
	 */
	public static function compute( array $ids, array $languages, string $main_language, callable $language_of, callable $translation_of, array $issues ): array {
		$published = array_flip( array_map( 'intval', $ids ) );

		// Worst problem on each page.
		$worst = array();
		foreach ( $issues as $issue ) {
			$level = Priority::severity( (string) $issue['key'] );
			foreach ( (array) $issue['post_ids'] as $id ) {
				$id = (int) $id;
				if ( 'critical' === $level || ! isset( $worst[ $id ] ) ) {
					$worst[ $id ] = $level;
				}
			}
		}

		$codes = array_map( 'strval', array_keys( $languages ) );
		$seen  = array();
		$rows  = array();

		// Main-language pages first, so they lead their group; then pages that exist only in other languages.
		$order = array_keys( $published );
		usort(
			$order,
			static function ( $a, $b ) use ( $language_of, $main_language ): int {
				$ra = (string) $language_of( (int) $a ) === $main_language ? 0 : 1;
				$rb = (string) $language_of( (int) $b ) === $main_language ? 0 : 1;
				return $ra <=> $rb;
			}
		);

		foreach ( $order as $id ) {
			$id   = (int) $id;
			$code = (string) $language_of( $id );
			if ( isset( $seen[ $id ] ) || ! in_array( $code, $codes, true ) ) {
				continue;
			}
			$row = array();
			foreach ( $codes as $c ) {
				$page = $c === $code ? $id : (int) $translation_of( $id, $c );
				if ( $page > 0 && isset( $published[ $page ] ) && (string) $language_of( $page ) === $c ) {
					$seen[ $page ] = true;
					$row[ $c ]     = array(
						'id'     => $page,
						'status' => $worst[ $page ] ?? 'good',
					);
				} else {
					$row[ $c ] = array(
						'id'     => 0,
						'status' => 'missing',
					);
				}
			}
			$seen[ $id ] = true;
			$rows[ $id ] = $row;
		}

		$complete = 0;
		foreach ( $rows as $row ) {
			$all_good = true;
			foreach ( $row as $cell ) {
				if ( 'good' !== $cell['status'] ) {
					$all_good = false;
					break;
				}
			}
			if ( $all_good ) {
				++$complete;
			}
		}

		return array(
			'rows'     => $rows,
			'complete' => $complete,
		);
	}
}
