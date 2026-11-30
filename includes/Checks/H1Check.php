<?php
/**
 * Dashboard check: every page should have exactly one main heading (H1).
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

use SiteOwnerSEO\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The H1 is made by the theme, not saved by the plugin, so the check reads each page the way a visitor gets it.
 * Results are kept for a while so the dashboard stays fast.
 */
final class H1Check {

	public const CACHE_SECONDS = 6 * HOUR_IN_SECONDS;

	/**
	 * Most pages read from the website in one dashboard visit. The rest are checked on the next visit.
	 */
	public const MAX_FETCHES = 10;

	/**
	 * Option that changes when the owner asks for a fresh check, which makes every saved result out of date.
	 */
	public const EPOCH_OPTION = 'sos_h1_epoch';

	/**
	 * Counts the H1 headings in a page's HTML. Pure PHP, so it can be unit tested without WordPress.
	 * Headings inside scripts, styles and comments are ignored.
	 *
	 * @param string $html Page HTML.
	 * @return int
	 */
	public static function count_h1( string $html ): int {
		$html = (string) preg_replace( '#<(script|style|template)\b.*?</\1>#is', '', $html );
		$html = (string) preg_replace( '#<!--.*?-->#s', '', $html );
		return (int) preg_match_all( '#<h1[\s>]#i', $html );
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
	 * Runs the check on all published pages and posts.
	 *
	 * @return array{total:int,checked:int,problems:array<string,int[]>,unread:array<int,string>} Total pages, pages that could be read,
	 *                                                                   page IDs per problem (missing, multiple), and the
	 *                                                                   reason for every page that could not be read.
	 */
	public static function run(): array {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::supported(),
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'has_password'   => false, // A password form is not the page itself.
				'no_found_rows'  => true,
			)
		);

		$problems = array(
			'missing'  => array(),
			'multiple' => array(),
		);
		$epoch    = (string) get_option( self::EPOCH_OPTION, '0' );
		$checked  = 0;
		$unread   = array();
		$fetches  = 0;

		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$key   = 'sos_h1_' . $id . '_' . md5( $epoch . get_post_field( 'post_modified_gmt', $id ) . get_permalink( $id ) );
			$count = get_transient( $key );

			if ( false === $count ) {
				if ( $fetches >= self::MAX_FETCHES ) {
					$unread[ $id ] = 'later';
					continue;
				}
				++$fetches;
				$response = wp_remote_get(
					(string) get_permalink( $id ),
					array(
						'timeout'     => 5,
						'redirection' => 3,
						'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // Same rule WordPress uses for requests to itself.
						'user-agent'  => 'SiteOwnerSEO/' . SOS_VERSION,
					)
				);
				if ( is_wp_error( $response ) ) {
					$unread[ $id ] = $response->get_error_message();
					continue;
				}
				$code = (int) wp_remote_retrieve_response_code( $response );
				if ( 200 !== $code ) {
					$unread[ $id ] = 'HTTP ' . $code;
					continue;
				}
				$count = self::count_h1( (string) wp_remote_retrieve_body( $response ) );
				set_transient( $key, $count, self::CACHE_SECONDS );
			}

			++$checked;
			$kind = self::classify( (int) $count );
			if ( isset( $problems[ $kind ] ) ) {
				$problems[ $kind ][] = $id;
			}
		}

		return array(
			'total'    => count( $ids ),
			'checked'  => $checked,
			'problems' => $problems,
			'unread'   => $unread,
		);
	}
}
