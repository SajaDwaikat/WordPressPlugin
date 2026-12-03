<?php
/**
 * Suggested SEO values for a page, built from the page's own words.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Pure text helpers (no WordPress calls), so they can be unit tested.
 * The words always come from the page itself, so the suggestion fits the page.
 */
final class Defaults {

	public const TITLE_MAX = 60;
	public const DESC_MIN  = 70;
	public const DESC_MAX  = 160;

	/**
	 * Title: the page name, then the site name when it fits in 60 characters.
	 *
	 * @param string $page Page title.
	 * @param string $site Site name.
	 * @return string
	 */
	public static function title( string $page, string $site ): string {
		$page = self::clean( $page );
		$site = self::clean( $site );
		if ( '' === $page ) {
			return self::cut( $site, self::TITLE_MAX );
		}
		if ( '' === $site || mb_strtolower( $page ) === mb_strtolower( $site ) ) {
			return self::cut( $page, self::TITLE_MAX );
		}
		$full = $page . ' | ' . $site;
		return mb_strlen( $full ) <= self::TITLE_MAX ? $full : self::cut( $page, self::TITLE_MAX );
	}

	/**
	 * Description: the start of the page's own text, ended at a full sentence when possible.
	 * When the page has too little text, the page name and site name are added so it is long enough.
	 *
	 * @param string $text  Excerpt or page content (tags already removed or not).
	 * @param string $page  Page title.
	 * @param string $site  Site name.
	 * @param string $about Site tagline, may be empty.
	 * @return string
	 */
	public static function description( string $text, string $page, string $site, string $about = '' ): string {
		$text  = self::clean( $text );
		$page  = self::clean( $page );
		$site  = self::clean( $site );
		$about = self::clean( $about );

		if ( mb_strlen( $text ) > self::DESC_MAX ) {
			$window = mb_substr( $text, 0, self::DESC_MAX );
			if ( preg_match( '/^(.{' . self::DESC_MIN . ',}[.!?؟。])(?:\s|$)/us', $window, $m ) ) {
				return $m[1];
			}
			$space = mb_strrpos( $window, ' ' );
			$cut   = ( false !== $space && $space >= self::DESC_MIN ) ? mb_substr( $window, 0, $space ) : mb_substr( $window, 0, self::DESC_MAX - 1 );
			return rtrim( $cut, ' ,;:-–—' ) . '…';
		}

		$parts = array_filter( array( $text, $text === $page ? '' : $page ), 'strlen' );
		$out   = implode( ' – ', $parts );
		foreach ( array( $about, $site ) as $extra ) {
			if ( mb_strlen( $out ) >= self::DESC_MIN ) {
				break;
			}
			if ( '' !== $extra && false === mb_stripos( $out, $extra ) ) {
				$out = '' === $out ? $extra : $out . ' | ' . $extra;
			}
		}
		return mb_strlen( $out ) > self::DESC_MAX ? self::cut( $out, self::DESC_MAX ) : $out;
	}

	/**
	 * The readable text of a page: its paragraphs, without menus, headers, footers, scripts and forms.
	 * Works on the page's content or on the full page as a visitor receives it.
	 *
	 * @param string $html Page HTML.
	 * @return string Empty when no real sentences were found.
	 */
	public static function body_text( string $html ): string {
		$html = preg_replace( '#<(script|style|nav|header|footer|aside|form|noscript|svg|template)\b.*?</\1>#is', ' ', $html ) ?? $html;
		if ( preg_match( '#<main\b.*?</main>#is', $html, $m ) || preg_match( '#<article\b.*?</article>#is', $html, $m ) ) {
			$html = $m[0];
		}
		$out = array();
		if ( preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $html, $paragraphs ) ) {
			foreach ( $paragraphs[1] as $paragraph ) {
				$text = self::clean( $paragraph );
				if ( mb_strlen( $text ) >= 40 ) {
					$out[] = $text;
				}
				if ( mb_strlen( implode( ' ', $out ) ) >= self::DESC_MAX * 2 ) {
					break;
				}
			}
		}
		if ( $out ) {
			return implode( ' ', $out );
		}
		// Builders often use plain blocks instead of paragraphs: take the page text when it is clearly sentences.
		$text = self::clean( $html );
		return mb_strlen( $text ) >= self::DESC_MIN ? mb_substr( $text, 0, self::DESC_MAX * 2 ) : '';
	}

	/**
	 * Removes tags, shortcodes-like brackets and extra spaces.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function clean( string $text ): string {
		$text = preg_replace( '/<(script|style)\b.*?<\/\1>/is', ' ', $text ) ?? $text;
		$text = preg_replace( '/\[\/?[a-z_][^\]]*\]/i', ' ', $text ) ?? $text;
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
	}

	/**
	 * Cuts at a word end and adds an ellipsis.
	 *
	 * @param string $text Text.
	 * @param int    $max  Longest result.
	 * @return string
	 */
	private static function cut( string $text, int $max ): string {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$head  = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $head, ' ' );
		if ( false !== $space && $space > $max / 2 ) {
			$head = mb_substr( $head, 0, $space );
		}
		return rtrim( $head, ' ,;:-–—|' ) . '…';
	}
}
