<?php
/**
 * Dashboard check: pages that tell search engines not to show them.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * A page marked "noindex" never appears in Google. It is often a leftover from a "discourage search engines"
 * setting, a theme, or another plugin, so the owner may not know. The page scan already reads every page, so
 * this check needs no extra requests. It looks at the robots meta tag and the X-Robots-Tag response header.
 */
final class NoindexCheck {

	/**
	 * Whether a robots directive list blocks indexing. Pure PHP.
	 * "none" means "noindex, nofollow".
	 *
	 * @param string $directives For example "noindex, follow".
	 * @return bool
	 */
	public static function directives_block( string $directives ): bool {
		foreach ( preg_split( '/[\s,]+/', strtolower( $directives ) ) ?: array() as $token ) {
			if ( 'noindex' === $token || 'none' === $token ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the page's HTML has a robots or googlebot meta tag that blocks indexing. Pure PHP.
	 *
	 * @param string $html Page HTML.
	 * @return bool
	 */
	public static function html_blocks( string $html ): bool {
		$html = H1Check::strip_noise( $html );
		if ( ! preg_match_all( '#<meta\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', $html, $tags ) ) {
			return false;
		}
		foreach ( $tags[0] as $tag ) {
			$attributes = ImageAltCheck::attributes( preg_replace( '/^<meta\b/i', '<img', $tag ) );
			$name       = strtolower( $attributes['name'] ?? '' );
			if ( ( 'robots' === $name || 'googlebot' === $name ) && self::directives_block( html_entity_decode( $attributes['content'] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an X-Robots-Tag header blocks indexing. Pure PHP.
	 * A header such as "googlebot: noindex" is for one crawler; "otherbot: noindex" is not about Google.
	 *
	 * @param string|string[] $header Header value, or several values.
	 * @return bool
	 */
	public static function header_blocks( $header ): bool {
		foreach ( (array) $header as $value ) {
			$value = (string) $value;
			if ( preg_match( '/^\s*([a-z0-9_-]+)\s*:(.*)$/i', $value, $parts ) && ! in_array( strtolower( $parts[1] ), array( 'googlebot', 'robots' ), true ) ) {
				continue; // Aimed at a different crawler (the directive word itself never has a colon).
			}
			$value = (string) preg_replace( '/^\s*(googlebot|robots)\s*:/i', '', $value );
			if ( self::directives_block( $value ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Turns the page scan into the noindex result. Pure PHP.
	 *
	 * @param array $scan Result of PageScan::run().
	 * @return array{total:int,checked:int,problems:array<string,int[]>}
	 */
	public static function from_scan( array $scan ): array {
		$pages = array();
		foreach ( $scan['pages'] as $id => $page ) {
			if ( ! empty( $page['noindex'] ) ) {
				$pages[] = (int) $id;
			}
		}

		return array(
			'total'    => (int) $scan['total'],
			'checked'  => (int) $scan['checked'],
			'problems' => array( 'page' => $pages ),
		);
	}
}
