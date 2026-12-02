<?php
/**
 * Reads the published pages the way a visitor gets them, once, for the checks that need the page's HTML.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

use SiteOwnerSEO\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The H1 heading and the images come from the theme and the page content, not from the plugin's saved values,
 * so they can only be judged on the finished page. Each page is opened once and both answers are kept for a while,
 * which keeps the dashboard fast.
 */
final class PageScan {

	public const CACHE_SECONDS = 6 * HOUR_IN_SECONDS;

	/**
	 * Pages read in one background step. Small, so one slow website cannot hold a step for long.
	 */
	public const BATCH_SIZE = 2;

	/**
	 * How long a page that failed is left alone before it is tried again.
	 */
	private const FAILURE_SECONDS = 5 * MINUTE_IN_SECONDS;

	/**
	 * Option that changes when the owner asks for a fresh check, which makes every saved result out of date.
	 */
	public const EPOCH_OPTION = 'sos_scan_epoch';

	/**
	 * Version of the saved result format. Raise it when the answers kept per page change.
	 */
	private const FORMAT = 5;

	/**
	 * Name of the saved result for one page. It changes when the page is edited or a fresh check is asked for.
	 *
	 * @param int    $id       Page ID.
	 * @param string $epoch    Value of the fresh check option.
	 * @param string $modified When the page was last changed (GMT).
	 * @return string
	 */
	private static function cache_key( int $id, string $epoch, string $modified ): string {
		return 'sos_scan_' . $id . '_' . md5( self::FORMAT . $epoch . $modified . home_url() . (string) get_option( 'permalink_structure' ) );
	}

	/**
	 * The saved result for one page, or null when it has not been read yet or is out of date.
	 *
	 * @param int $id Page ID.
	 * @return array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}|null
	 */
	public static function cached( int $id ): ?array {
		$kept = get_transient( self::cache_key( $id, (string) get_option( self::EPOCH_OPTION, '0' ), (string) get_post_field( 'post_modified_gmt', $id ) ) );
		if ( ! is_array( $kept ) || ! isset( $kept['alt_missing'], $kept['alt_srcs'] ) ) {
			return null;
		}
		return $kept;
	}

	/**
	 * Makes every saved result out of date, so the next dashboard visit reads the pages again.
	 *
	 * @return void
	 */
	public static function forget_all(): void {
		update_option( self::EPOCH_OPTION, (string) microtime( true ), false );
	}

	/**
	 * Collects what the page checks need from the saved results, and reads some pages that have none yet.
	 *
	 * @param int $fetch_limit Most pages to open on the website in this call. 0 reads none, so the dashboard
	 *                         can open at once and the pages are read in the background.
	 * @return array{total:int,checked:int,pending:int,pages:array<int,array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}>,unread:array<int,string>}
	 *         Total pages, pages that could be read, pages still waiting to be read, the answers per readable page,
	 *         and the reason for every page that could not be read.
	 */
	public static function run( int $fetch_limit = 0 ): array {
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

		$epoch    = (string) get_option( self::EPOCH_OPTION, '0' );
		$modified = PageIndex::modified();
		$pages    = array();
		$unread   = array();
		$pending  = 0;
		$fetches  = 0;

		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$stamp = $modified[ $id ] ?? '';
			$key   = self::cache_key( $id, $epoch, $stamp );
			$fail  = 'sos_scanfail_' . $id . '_' . md5( $epoch . $stamp );
			$kept  = get_transient( $key );

			if ( is_array( $kept ) && isset( $kept['h1'], $kept['images'], $kept['alt_missing'], $kept['noindex'] ) ) {
				$pages[ $id ] = array(
					'h1'          => (int) $kept['h1'],
					'images'      => (int) $kept['images'],
					'alt_missing' => (int) $kept['alt_missing'],
					'noindex'     => ! empty( $kept['noindex'] ),
					'alt_srcs'    => isset( $kept['alt_srcs'] ) && is_array( $kept['alt_srcs'] ) ? array_map( 'strval', $kept['alt_srcs'] ) : array(),
				);
				continue;
			}

			$failed = get_transient( $fail );
			if ( is_string( $failed ) ) {
				$unread[ $id ] = $failed; // Tried a moment ago; wait before trying again.
				continue;
			}

			if ( $fetches >= $fetch_limit ) {
				$unread[ $id ] = 'later';
				++$pending;
				continue;
			}
			++$fetches;

			$response = wp_remote_get(
				(string) get_permalink( $id ),
				array(
					'timeout'     => 10,
					'redirection' => 3,
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // Same rule WordPress uses for requests to itself.
					'user-agent'  => 'SiteOwnerSEO/' . SOS_VERSION,
				)
			);
			if ( is_wp_error( $response ) ) {
				$unread[ $id ] = 0 === strpos( $response->get_error_message(), 'cURL error 28' ) ? 'timeout' : $response->get_error_message();
				set_transient( $fail, $unread[ $id ], self::FAILURE_SECONDS );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				$unread[ $id ] = 'HTTP ' . $code;
				set_transient( $fail, $unread[ $id ], self::FAILURE_SECONDS );
				continue;
			}

			$html   = (string) wp_remote_retrieve_body( $response );
			$images = ImageAltCheck::analyse( $html );
			$answer = array(
				'h1'          => H1Check::count_h1( $html ),
				'images'      => $images['images'],
				'alt_missing' => $images['missing'],
				'noindex'     => NoindexCheck::html_blocks( $html ) || NoindexCheck::header_blocks( wp_remote_retrieve_header( $response, 'x-robots-tag' ) ),
				'alt_srcs'    => $images['missing'] > 0 ? ImageAltCheck::missing_sources( $html ) : array(),
			);
			set_transient( $key, $answer, self::CACHE_SECONDS );
			$pages[ $id ] = $answer;
		}

		return array(
			'total'   => count( $ids ),
			'checked' => count( $pages ),
			'pending' => $pending,
			'pages'   => $pages,
			'unread'  => $unread,
		);
	}
}
