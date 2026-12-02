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
	public const BATCH_SIZE = 1;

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
	 * When a page was last changed (GMT). Both the dashboard and the form take it from here, so they always
	 * agree on the name of a saved result.
	 *
	 * @param int $id Page ID.
	 * @return string
	 */
	private static function stamp( int $id ): string {
		$all = PageIndex::modified();
		return $all[ $id ] ?? (string) get_post_field( 'post_modified_gmt', $id );
	}

	/**
	 * Name of the saved result for one page. It changes when the page is edited or a fresh check is asked for.
	 *
	 * @param int $id Page ID.
	 * @return string
	 */
	private static function cache_key( int $id ): string {
		$epoch = (string) get_option( self::EPOCH_OPTION, '0' );
		return 'sos_scan_' . $id . '_' . md5( self::FORMAT . $epoch . self::stamp( $id ) . home_url() . (string) get_option( 'permalink_structure' ) );
	}

	/**
	 * Name of the note kept for a page that could not be read.
	 *
	 * @param int $id Page ID.
	 * @return string
	 */
	private static function fail_key( int $id ): string {
		return 'sos_scanfail_' . $id . '_' . md5( (string) get_option( self::EPOCH_OPTION, '0' ) . self::stamp( $id ) );
	}

	/**
	 * Name of the last good result kept for a page, used when a fresh read fails.
	 *
	 * @param int $id Page ID.
	 * @return string
	 */
	private static function last_key( int $id ): string {
		return 'sos_scanlast_' . $id;
	}

	/**
	 * What identifies the state of a page: it changes when the page is edited, the website address changes or the
	 * permalink structure changes. A fresh check requested by the owner does not change it.
	 *
	 * @param int $id Page ID.
	 * @return string
	 */
	private static function signature( int $id ): string {
		return md5( self::FORMAT . self::stamp( $id ) . home_url() . (string) get_option( 'permalink_structure' ) );
	}

	/**
	 * The last good result of a page that has not changed since it was read. A busy server may fail to answer, but the
	 * page itself is the same, so its earlier answer is still true.
	 *
	 * @param int $id Page ID.
	 * @return array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}|null
	 */
	private static function last_known( int $id ): ?array {
		$kept = get_transient( self::last_key( $id ) );
		if ( ! is_array( $kept ) || ( $kept['sig'] ?? '' ) !== self::signature( $id ) ) {
			return null;
		}
		return self::shape( $kept['answer'] ?? null );
	}

	/**
	 * Turns a saved result into the shape the checks use, or null when it is not complete.
	 *
	 * @param mixed $kept Value read from the saved result.
	 * @return array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}|null
	 */
	private static function shape( $kept ): ?array {
		if ( ! is_array( $kept ) || ! isset( $kept['h1'], $kept['images'], $kept['alt_missing'], $kept['noindex'], $kept['alt_srcs'] ) || ! is_array( $kept['alt_srcs'] ) ) {
			return null;
		}
		return array(
			'h1'          => (int) $kept['h1'],
			'images'      => (int) $kept['images'],
			'alt_missing' => (int) $kept['alt_missing'],
			'noindex'     => ! empty( $kept['noindex'] ),
			'alt_srcs'    => array_map( 'strval', $kept['alt_srcs'] ),
		);
	}

	/**
	 * The saved result for one page, or null when it has not been read yet or is out of date.
	 *
	 * @param int $id Page ID.
	 * @return array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}|null
	 */
	public static function cached( int $id ): ?array {
		return self::shape( get_transient( self::cache_key( $id ) ) );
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
	 * Opens one page on the website and keeps what the checks need. A page that cannot be read is remembered for a
	 * few minutes so it is not tried again at once.
	 *
	 * @param int $id Page ID.
	 * @return array{answer:?array,reason:string} The answer, or null with the reason the page could not be read.
	 */
	public static function read_one( int $id ): array {
		$response = wp_remote_get(
			(string) get_permalink( $id ),
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // Same rule WordPress uses for requests to itself.
				'user-agent'  => 'SiteOwnerSEO/' . SOS_VERSION,
			)
		);

		$reason = '';
		if ( is_wp_error( $response ) ) {
			$reason = 0 === strpos( $response->get_error_message(), 'cURL error 28' ) ? 'timeout' : $response->get_error_message();
		} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$reason = 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
		}
		if ( '' !== $reason ) {
			set_transient( self::fail_key( $id ), $reason, self::FAILURE_SECONDS );
			return array(
				'answer' => null,
				'reason' => $reason,
			);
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
		set_transient( self::cache_key( $id ), $answer, self::CACHE_SECONDS );
		set_transient(
			self::last_key( $id ),
			array(
				'sig'    => self::signature( $id ),
				'answer' => $answer,
			),
			30 * DAY_IN_SECONDS
		);
		delete_transient( self::fail_key( $id ) );

		return array(
			'answer' => $answer,
			'reason' => '',
		);
	}

	/**
	 * Collects what the page checks need from the saved results, and reads some pages that have none yet.
	 *
	 * @param int $fetch_limit Most pages to open on the website in this call. 0 reads none, so the dashboard
	 *                         can open at once and the pages are read in the background.
	 * @return array{total:int,checked:int,pending:int,pages:array<int,array{h1:int,images:int,alt_missing:int,noindex:bool,alt_srcs:string[]}>,unread:array<int,string>,stale:int[]}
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

		$pages   = array();
		$unread  = array();
		$pending = 0;
		$fetches = 0;

		$stale = array();

		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$kept = self::cached( $id );
			if ( null !== $kept ) {
				$pages[ $id ] = $kept;
				continue;
			}

			$earlier = self::last_known( $id ); // The page has not changed, so this is still true if a fresh read fails.
			$failed  = get_transient( self::fail_key( $id ) );

			if ( is_string( $failed ) ) {
				if ( null !== $earlier ) {
					$pages[ $id ] = $earlier;
					$stale[]      = $id;
				} else {
					$unread[ $id ] = $failed; // Tried a moment ago; wait before trying again.
				}
				continue;
			}

			if ( $fetches >= $fetch_limit ) {
				++$pending;
				if ( null !== $earlier ) {
					$pages[ $id ] = $earlier;
					$stale[]      = $id;
				} else {
					$unread[ $id ] = 'later';
				}
				continue;
			}
			++$fetches;

			$read = self::read_one( $id );
			if ( null === $read['answer'] ) {
				if ( null !== $earlier ) {
					$pages[ $id ] = $earlier;
					$stale[]      = $id;
				} else {
					$unread[ $id ] = $read['reason'];
				}
				continue;
			}
			$pages[ $id ] = $read['answer'];
		}

		return array(
			'total'   => count( $ids ),
			'checked' => count( $pages ),
			'pending' => $pending,
			'pages'   => $pages,
			'unread'  => $unread,
			'stale'   => $stale,
		);
	}
}
