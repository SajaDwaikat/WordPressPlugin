<?php
/**
 * The dashboard card "How Google sees you".
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Google\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Shows what Google Search Console says about the website: how many pages appear in search, clicks, impressions and
 * the searches that bring people. It is kept apart from the health score on purpose. The numbers are fetched in the
 * background, so the dashboard opens at once, and every failure is explained in plain words with the next step.
 */
final class GooglePanel {

	public const ACTION = 'sos_google_card';

	/**
	 * Hooks the background request.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Answers with the card content. Only administrators can ask.
	 *
	 * @return void
	 */
	public function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 90 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Three requests to Google can take a while on a slow connection.
		}
		$force = ! empty( $_POST['force'] );
		wp_send_json_success( array( 'html' => self::body( Service::report( $force ) ) ) );
	}

	/**
	 * Prints the card. When a saved answer exists it is shown at once, otherwise it loads in the background.
	 *
	 * @return void
	 */
	public static function render(): void {
		$connected = Service::connected();
		$kept      = $connected ? get_transient( Service::CACHE ) : false;
		$ready     = is_array( $kept ) && isset( $kept['report'], $kept['property'], $kept['time'] );
		if ( $connected && ! $ready ) {
			wp_enqueue_script( 'sos-google-card', SOS_URL . 'assets/js/google-card.js', array(), SOS_VERSION, true );
		}
		?>
		<section class="sos-panel sos-google-panel" id="sos-google" aria-labelledby="sos-google-h" aria-busy="<?php echo ( $connected && ! $ready ) ? 'true' : 'false'; ?>"
			<?php if ( $connected ) : ?>
				data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
				data-action="<?php echo esc_attr( self::ACTION ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>"
				data-loading="<?php echo $ready ? '0' : '1'; ?>"
			<?php endif; ?>
		>
			<h2 id="sos-google-h"><?php esc_html_e( 'How Google sees you', 'site-owner-seo' ); ?></h2>
			<div class="sos-google-body" data-wait="<?php echo esc_attr__( 'Asking Google…', 'site-owner-seo' ); ?>">
				<?php
				if ( ! $connected ) {
					echo self::body( Service::report() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				} elseif ( $ready ) {
					echo self::body( Service::report() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				} else {
					echo '<p class="sos-muted sos-google-loading" role="status">' . esc_html__( 'Asking Google…', 'site-owner-seo' ) . '</p>';
				}
				?>
			</div>
		</section>
		<?php
	}

	/**
	 * The words for each reason Google could not answer.
	 *
	 * @return array<string,string>
	 */
	public static function messages(): array {
		return array(
			'none'         => __( 'Connect Google Search Console to see how Google sees your website: how many of your pages appear in search, how often people click, and which searches bring them.', 'site-owner-seo' ),
			'local'        => __( 'Google can’t see this website because it runs on your own computer. This card works once the website is online.', 'site-owner-seo' ),
			'auth'         => __( 'Google did not accept the connection. Check the service account file in Settings.', 'site-owner-seo' ),
			'network'      => __( 'We couldn’t reach Google. Try again in a moment.', 'site-owner-seo' ),
			'quota'        => __( 'Google is limiting requests right now. Try again later.', 'site-owner-seo' ),
			'forbidden'    => __( 'The connected account is not allowed to read this website’s data. Add its email address as a user of your website in Search Console.', 'site-owner-seo' ),
			'api_disabled' => __( 'The Search Console API is not turned on in your Google Cloud project. Turn it on, then try again.', 'site-owner-seo' ),
			'no_property'  => __( 'This website was not found in the connected account. Add the account’s email address as a user of your website in Search Console.', 'site-owner-seo' ),
		);
	}

	/**
	 * The content of the card for one answer.
	 *
	 * @param array{ok:bool,error:string,report:?array,property:string,time:int} $result Answer of Service::report().
	 * @return string HTML, already escaped.
	 */
	public static function body( array $result ): string {
		$settings = admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG );
		ob_start();

		if ( ! $result['ok'] || ! is_array( $result['report'] ) ) {
			$messages = self::messages();
			$error    = isset( $messages[ $result['error'] ] ) ? $result['error'] : 'network';
			?>
			<p><?php echo esc_html( $messages[ $error ] ); ?></p>
			<p class="sos-actions">
				<?php if ( in_array( $error, array( 'none', 'auth', 'forbidden', 'api_disabled', 'no_property' ), true ) ) : ?>
					<a class="button sos-btn-secondary" href="<?php echo esc_url( $settings ); ?>"><?php echo esc_html( 'none' === $error ? __( 'Connect in Settings', 'site-owner-seo' ) : __( 'Open Settings', 'site-owner-seo' ) ); ?></a>
				<?php endif; ?>
				<?php if ( in_array( $error, array( 'network', 'quota', 'api_disabled', 'forbidden', 'no_property', 'auth' ), true ) ) : ?>
					<button type="button" class="button sos-btn-secondary sos-google-refresh"><?php esc_html_e( 'Try again', 'site-owner-seo' ); ?></button>
				<?php endif; ?>
			</p>
			<?php
			return (string) ob_get_clean();
		}

		$report = $result['report'];
		$total  = (int) $report['total'];
		$shown  = count( (array) $report['shown'] );
		?>
		<p class="sos-muted sos-tight">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: first day, 2: last day of the period. */
					__( 'The last 28 days, from Google Search Console (%1$s to %2$s).', 'site-owner-seo' ),
					(string) ( $report['start'] ?? '' ),
					(string) ( $report['end'] ?? '' )
				)
			);
			?>
		</p>
		<div class="sos-tiles">
			<div class="sos-tile">
				<div class="sos-tile-label"><?php esc_html_e( 'Pages shown in Google', 'site-owner-seo' ); ?></div>
				<div class="sos-tile-score"><strong><?php echo esc_html( number_format_i18n( $shown ) ); ?></strong><span class="sos-muted">
					<?php
					/* translators: %s: number of published pages. */
					echo esc_html( sprintf( __( 'of %s', 'site-owner-seo' ), number_format_i18n( $total ) ) );
					?>
				</span></div>
			</div>
			<div class="sos-tile">
				<div class="sos-tile-label"><?php esc_html_e( 'Clicks', 'site-owner-seo' ); ?></div>
				<div class="sos-tile-score"><strong><?php echo esc_html( number_format_i18n( (int) $report['clicks'] ) ); ?></strong></div>
			</div>
			<div class="sos-tile">
				<div class="sos-tile-label"><?php esc_html_e( 'Impressions', 'site-owner-seo' ); ?></div>
				<div class="sos-tile-score"><strong><?php echo esc_html( number_format_i18n( (int) $report['impressions'] ) ); ?></strong></div>
			</div>
			<div class="sos-tile">
				<div class="sos-tile-label"><?php esc_html_e( 'Average position', 'site-owner-seo' ); ?></div>
				<div class="sos-tile-score"><strong><?php echo esc_html( number_format_i18n( (float) $report['position'], 1 ) ); ?></strong></div>
			</div>
		</div>

		<?php if ( ! empty( $report['not_shown'] ) ) : ?>
			<h3 class="sos-google-sub"><?php esc_html_e( 'Pages that did not appear in Google', 'site-owner-seo' ); ?></h3>
			<p class="sos-muted sos-tight"><?php esc_html_e( 'New pages can take a few days. If an older page is listed, check that it is open to search engines and linked from your menu.', 'site-owner-seo' ); ?></p>
			<ul class="sos-google-list">
				<?php foreach ( array_slice( (array) $report['not_shown'], 0, 10 ) as $id ) : ?>
					<li><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $id, 'raw' ) ); ?>"><?php echo esc_html( get_the_title( (int) $id ) ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( count( (array) $report['not_shown'] ) > 10 ) : ?>
				<p class="sos-muted sos-tight">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of pages not listed above. */
							__( 'and %s more pages that did not appear.', 'site-owner-seo' ),
							number_format_i18n( count( (array) $report['not_shown'] ) - 10 )
						)
					);
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( ! empty( $report['queries'] ) ) : ?>
			<h3 class="sos-google-sub"><?php esc_html_e( 'Top searches', 'site-owner-seo' ); ?></h3>
			<ul class="sos-google-list">
				<?php foreach ( (array) $report['queries'] as $row ) : ?>
					<li>
						<bdi><?php echo esc_html( $row['query'] ); ?></bdi>
						<span class="sos-muted">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: clicks, 2: impressions. */
									__( '%1$s clicks · %2$s impressions', 'site-owner-seo' ),
									number_format_i18n( (int) $row['clicks'] ),
									number_format_i18n( (int) $row['impressions'] )
								)
							);
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p class="sos-muted sos-google-foot">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: how long ago, for example "2 hours". */
					__( 'Updated %s ago.', 'site-owner-seo' ),
					human_time_diff( (int) $result['time'], time() )
				)
			);
			?>
			<button type="button" class="button-link sos-google-refresh"><?php esc_html_e( 'Check again now', 'site-owner-seo' ); ?></button>
		</p>
		<?php
		return (string) ob_get_clean();
	}
}
