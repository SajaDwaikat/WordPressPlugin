<?php
/**
 * Picks the Search Console property that belongs to this website.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Search Console lists a website as a domain property ("sc-domain:example.com") or as an address prefix
 * ("https://www.example.com/"). This finds the one that covers the home page, and only among properties the
 * connected account is allowed to read.
 */
final class Property {

	/**
	 * Chooses the best matching property.
	 *
	 * @param array<int,array{siteUrl?:string,permissionLevel?:string}> $sites Answer of the sites list.
	 * @param string                                                    $home  Home page address of the website.
	 * @return string The property address, or an empty string when none matches.
	 */
	public static function choose( array $sites, string $home ): string {
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return '';
		}
		$bare = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;

		$usable = array();
		foreach ( $sites as $site ) {
			$url   = isset( $site['siteUrl'] ) ? (string) $site['siteUrl'] : '';
			$level = isset( $site['permissionLevel'] ) ? (string) $site['permissionLevel'] : '';
			if ( '' === $url || 'siteUnverifiedUser' === $level ) {
				continue;
			}
			$usable[] = $url;
		}

		$wanted = array(
			'https://' . $host . '/',
			'sc-domain:' . $bare,
			'http://' . $host . '/',
			'https://' . $bare . '/',
			'https://www.' . $bare . '/',
			'http://' . $bare . '/',
			'http://www.' . $bare . '/',
		);
		foreach ( $wanted as $candidate ) {
			foreach ( $usable as $url ) {
				if ( strtolower( $url ) === $candidate ) {
					return $url;
				}
			}
		}
		return '';
	}
}
