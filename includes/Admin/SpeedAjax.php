<?php
/**
 * Loads the page speed in the background, so the dashboard opens at once.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Checks\PageSpeed;

defined( 'ABSPATH' ) || exit;

/**
 * One request asks Google about one way of measuring (phone or computer), so a slow answer for one never
 * holds back the other. Only administrators can use it.
 */
final class SpeedAjax {

	public const ACTION = 'sos_speed';

	/**
	 * Hooks the handler.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Asks for one score and answers with the score or a short reason.
	 *
	 * @return void
	 */
	public function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A slow website needs some room to finish one step.
		}

		$strategy = PageSpeed::strategy( isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( (string) $_POST['strategy'] ) ) : '' );
		$force    = ! empty( $_POST['force'] );
		$lang     = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '';
		$result   = PageSpeed::fetch( $strategy, $force, $lang );

		if ( null === $result['score'] ) {
			wp_send_json_error( array( 'reason' => $result['error'] ) );
		}
		wp_send_json_success( array( 'score' => $result['score'] ) );
	}
}
