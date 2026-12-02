<?php
/**
 * Dashboard check: images in the page content need a short description (alt text).
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

defined( 'ABSPATH' ) || exit;

/**
 * Alt text tells search engines and screen readers what an image shows. Only the page's main content is judged,
 * so a decorative logo in the header or footer does not count against the page. Images that are marked as
 * decorative (role="presentation", aria-hidden) and tracking pixels are skipped.
 */
final class ImageAltCheck {

	/**
	 * Reads the attributes of one tag. Pure PHP.
	 *
	 * @param string $tag One tag such as <img src="a.jpg" alt="">.
	 * @return array<string,string> Lower-case attribute name => value (empty for attributes without a value).
	 */
	public static function attributes( string $tag ): array {
		$attributes = array();
		if ( preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', (string) preg_replace( '/^<img\b/i', '', $tag ), $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$name = strtolower( $match[1] );
				if ( isset( $attributes[ $name ] ) ) {
					continue; // The first one wins, like in a browser.
				}
				$value              = $match[2] ?? '';
				$attributes[ $name ] = trim( $value, "\"'" );
			}
		}
		return $attributes;
	}

	/**
	 * Whether this image needs alt text. Pure PHP.
	 *
	 * @param array<string,string> $attributes Attributes of the image.
	 * @return bool
	 */
	public static function needs_alt( array $attributes ): bool {
		if ( in_array( strtolower( $attributes['role'] ?? '' ), array( 'presentation', 'none' ), true ) ) {
			return false;
		}
		if ( 'true' === strtolower( $attributes['aria-hidden'] ?? '' ) ) {
			return false;
		}
		foreach ( array( 'width', 'height' ) as $size ) {
			if ( isset( $attributes[ $size ] ) && ctype_digit( $attributes[ $size ] ) && (int) $attributes[ $size ] <= 1 ) {
				return false; // Tracking pixel.
			}
		}
		$src = strtolower( $attributes['src'] ?? '' );
		if ( 0 === strpos( $src, 'data:image/gif' ) || 0 === strpos( $src, 'data:image/svg' ) ) {
			return false; // Placeholder used while the real image loads.
		}
		return true;
	}

	/**
	 * Counts the images in a page's main content and how many have no alt text. Pure PHP.
	 * An alt attribute that is missing or only spaces counts as missing.
	 *
	 * @param string $html Page HTML.
	 * @return array{images:int,missing:int}
	 */
	public static function analyse( string $html ): array {
		$images  = 0;
		$missing = 0;
		foreach ( self::main_images( $html ) as $attributes ) {
			++$images;
			if ( self::lacks_alt( $attributes ) ) {
				++$missing;
			}
		}

		return array(
			'images'  => $images,
			'missing' => $missing,
		);
	}

	/**
	 * Web addresses of the first images in the main content that have no alt text, so the owner can find them. Pure PHP.
	 *
	 * @param string $html  Page HTML.
	 * @param int    $limit Most addresses to return.
	 * @return string[]
	 */
	public static function missing_sources( string $html, int $limit = 10 ): array {
		$sources = array();
		foreach ( self::main_images( $html ) as $attributes ) {
			if ( ! self::lacks_alt( $attributes ) ) {
				continue;
			}
			$sources[] = html_entity_decode( $attributes['src'] ?? '' );
			if ( count( $sources ) >= $limit ) {
				break;
			}
		}
		return $sources;
	}

	/**
	 * File name at the end of an image address. Pure PHP.
	 *
	 * @param string $src Image address.
	 * @return string
	 */
	public static function file_name( string $src ): string {
		$path = (string) parse_url( $src, PHP_URL_PATH );
		$name = '' !== $path ? basename( $path ) : '';
		return '' !== $name ? rawurldecode( $name ) : '(inline image)';
	}

	/**
	 * Attributes of every image in the main content that needs alt text.
	 *
	 * @param string $html Page HTML.
	 * @return array<int,array<string,string>>
	 */
	private static function main_images( string $html ): array {
		$html = H1Check::strip_noise( $html );
		if ( 1 === preg_match( '#<main\b.*?</main>#is', $html, $main ) ) {
			$html = $main[0];
		}

		$found = array();
		if ( preg_match_all( '#<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				$attributes = self::attributes( $tag );
				if ( self::needs_alt( $attributes ) ) {
					$found[] = $attributes;
				}
			}
		}
		return $found;
	}

	/**
	 * @param array<string,string> $attributes Attributes of the image.
	 * @return bool
	 */
	private static function lacks_alt( array $attributes ): bool {
		return '' === trim( html_entity_decode( $attributes['alt'] ?? '' ) );
	}

	/**
	 * Turns the page scan into the alt text result. Pure PHP.
	 *
	 * @param array $scan Result of PageScan::run().
	 * @return array{total:int,checked:int,images:int,problems:array<string,int[]>,counts:array<int,int>}
	 *         Counts is the number of images without alt text per page.
	 */
	public static function from_scan( array $scan ): array {
		$missing = array();
		$counts  = array();
		$files   = array();
		$images  = 0;
		foreach ( $scan['pages'] as $id => $page ) {
			$images += (int) $page['images'];
			if ( (int) $page['alt_missing'] > 0 ) {
				$missing[]        = (int) $id;
				$counts[ (int) $id ] = (int) $page['alt_missing'];
				$files[ (int) $id ]  = array_slice( array_map( array( self::class, 'file_name' ), (array) ( $page['alt_srcs'] ?? array() ) ), 0, 3 );
			}
		}

		return array(
			'total'    => (int) $scan['total'],
			'checked'  => (int) $scan['checked'],
			'images'   => $images,
			'problems' => array( 'missing' => $missing ),
			'counts'   => $counts,
			'files'    => $files,
		);
	}
}
