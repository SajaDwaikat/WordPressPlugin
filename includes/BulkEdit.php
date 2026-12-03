<?php
/**
 * Logic behind the Bulk editor that needs no WordPress: judging values, choosing the rows of a language, reading the saved changes.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP, so it can be unit tested without WordPress.
 */
final class BulkEdit {

	public const TITLE_MIN = 30;
	public const TITLE_MAX = 60;
	public const DESC_MIN  = 70;
	public const DESC_MAX  = 160;

	/**
	 * Most pages one save may change, so a broken request cannot run for ever.
	 */
	public const MAX_CHANGES = 500;

	/**
	 * Judges a value's length.
	 *
	 * @param string $value Text.
	 * @param int    $min   Shortest good length.
	 * @param int    $max   Longest good length.
	 * @return string One of: empty, too_short, good, too_long.
	 */
	public static function length_state( string $value, int $min, int $max ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return 'empty';
		}
		$length = mb_strlen( $value ); // Characters, not bytes, so Arabic text is measured fairly.
		if ( $length < $min ) {
			return 'too_short';
		}
		return $length > $max ? 'too_long' : 'good';
	}

	/**
	 * What is wrong with a page's saved title and description.
	 *
	 * @param string $title       Saved title.
	 * @param string $description Saved description.
	 * @return string[] Codes such as title_missing, title_too_long, description_too_short. Empty when both are fine.
	 */
	public static function problems( string $title, string $description ): array {
		$codes = array();
		$map   = array(
			'empty'     => 'missing',
			'too_short' => 'too_short',
			'too_long'  => 'too_long',
		);
		$t     = self::length_state( $title, self::TITLE_MIN, self::TITLE_MAX );
		$d     = self::length_state( $description, self::DESC_MIN, self::DESC_MAX );
		if ( isset( $map[ $t ] ) ) {
			$codes[] = 'title_' . $map[ $t ];
		}
		if ( isset( $map[ $d ] ) ) {
			$codes[] = 'description_' . $map[ $d ];
		}
		return $codes;
	}

	/**
	 * The rows of one language: its own pages, plus one row for each page that exists only in other languages
	 * (shown as "no version yet", so the gap is visible).
	 *
	 * @param int[]                    $ids            Published pages, in the order to show them.
	 * @param string                   $language       Chosen language code.
	 * @param string                   $main_language        Main language code.
	 * @param callable(int):string     $language_of    Language code of a page.
	 * @param callable(int,string):int $translation_of Page in another language, or 0.
	 * @param string[]                 $codes          Every language code.
	 * @return array<int,array{id:int,missing:bool}> Page ID (the page in the chosen language, or the page that lacks one) and whether it is missing.
	 */
	public static function rows_for_language( array $ids, string $language, string $main_language, callable $language_of, callable $translation_of, array $codes ): array {
		$ids = array_map( 'intval', $ids );
		$out = array();
		$own = array();
		foreach ( $ids as $id ) {
			if ( (string) $language_of( $id ) === $language ) {
				$own[ $id ] = true;
			}
		}
		// A page is "covered" when it is in the chosen language or one of its translations is.
		$seen = $own;
		$lead = $ids;
		usort(
			$lead,
			static function ( int $a, int $b ) use ( $language_of, $main_language ): int {
				return ( (string) $language_of( $a ) === $main_language ? 0 : 1 ) <=> ( (string) $language_of( $b ) === $main_language ? 0 : 1 );
			}
		);
		$missing = array();
		foreach ( $lead as $id ) {
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$group = array( $id );
			foreach ( $codes as $c ) {
				$other = (int) $translation_of( $id, (string) $c );
				if ( $other > 0 ) {
					$group[] = $other;
				}
			}
			$has_own = false;
			foreach ( $group as $member ) {
				if ( isset( $own[ $member ] ) ) {
					$has_own = true;
				}
			}
			foreach ( $group as $member ) {
				$seen[ $member ] = true;
			}
			if ( ! $has_own && '' !== (string) $language_of( $id ) ) {
				$missing[ $id ] = true;
			}
		}
		foreach ( $ids as $id ) {
			if ( isset( $own[ $id ] ) ) {
				$out[] = array(
					'id'      => $id,
					'missing' => false,
				);
			} elseif ( isset( $missing[ $id ] ) ) {
				$out[] = array(
					'id'      => $id,
					'missing' => true,
				);
			}
		}
		return $out;
	}

	/**
	 * Reads the changes sent by the page: {"12":{"title":"...","description":"..."}, ...}.
	 *
	 * @param string $json Text sent by the browser.
	 * @return array<int,array{title:string,description:string}> Page ID => new values. Anything malformed is dropped.
	 */
	public static function parse_changes( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $id => $values ) {
			if ( count( $out ) >= self::MAX_CHANGES ) {
				break;
			}
			if ( ! is_array( $values ) || ! ctype_digit( (string) $id ) || (int) $id <= 0 ) {
				continue;
			}
			$title = $values['title'] ?? '';
			$desc  = $values['description'] ?? '';
			if ( ! is_string( $title ) || ! is_string( $desc ) ) {
				continue;
			}
			$out[ (int) $id ] = array(
				'title'       => $title,
				'description' => $desc,
			);
		}
		return $out;
	}
}
