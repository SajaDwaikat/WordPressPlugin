<?php
/**
 * Reads the website's pages in small steps in the background, so the dashboard opens at once.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Checks\PageScan;

defined( 'ABSPATH' ) || exit;

/**
 * The dashboard shows what it already knows and asks this handler to read a couple of pages at a time until
 * every page has been read. Only people who may open the dashboard can use it.
 */
final class ScanAjax {

	public const ACTION = 'sos_scan_batch';

	/**
	 * Hooks the handler. Only logged-in users can reach it.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Reads the next few pages and reports how many are still waiting.
	 *
	 * @return void
	 */
	public function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A step opens at most a few pages, but a slow website needs some room.
		}

		$scan = PageScan::run( PageScan::BATCH_SIZE );
		wp_send_json_success(
			array(
				'total'   => $scan['total'],
				'pending' => $scan['pending'],
			)
		);
	}
}
