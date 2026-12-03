<?php
/**
 * The Settings section that connects Google Search Console.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Google\Credentials;
use SiteOwnerSEO\Google\Http;
use SiteOwnerSEO\Google\OAuthFlow;
use SiteOwnerSEO\Google\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The owner pastes the file of a Google service account, or disconnects it. Only administrators can do either,
 * every request carries a nonce, and the private key is never shown again after it is saved.
 */
final class GoogleSettings {

	public const CONNECT = 'sos_google_connect';

	public const DISCONNECT = 'sos_google_disconnect';

	public const OAUTH_START = 'sos_google_oauth_start';

	public const OAUTH_RETURN = 'sos_google_oauth_return';

	/**
	 * Hooks the two forms.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::CONNECT, array( $this, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT, array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::OAUTH_START, array( $this, 'handle_oauth_start' ) );
		add_action( 'admin_post_' . self::OAUTH_RETURN, array( $this, 'handle_oauth_return' ) );
	}

	/**
	 * Sends the owner to the relay to sign in with Google.
	 *
	 * @return void
	 */
	public function handle_oauth_start(): void {
		check_admin_referer( self::OAUTH_START );
		self::require_access();
		$relay = OAuthFlow::relay();
		if ( '' === $relay ) {
			self::back( 'error_relay' );
		}
		$state = OAuthFlow::new_state();
		set_transient( self::state_key(), $state, 10 * MINUTE_IN_SECONDS );
		$return = admin_url( 'admin-post.php?action=' . self::OAUTH_RETURN );
		// The relay is a different address on purpose, so a safe redirect would refuse it.
		wp_redirect( OAuthFlow::start_url( $relay, $return, $state ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Relay address set by the site owner.
		exit;
	}

	/**
	 * The owner comes back from the relay with a one time code. Exchanges it for the refresh token.
	 *
	 * @return void
	 */
	public function handle_oauth_return(): void {
		self::require_access();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The state value below is the check: it was issued to this user and expires in ten minutes.
		$state    = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) : '';
		$code     = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '';
		$declined = isset( $_GET['error'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$issued = get_transient( self::state_key() );
		delete_transient( self::state_key() );
		if ( ! is_string( $issued ) || ! OAuthFlow::state_matches( $issued, $state ) ) {
			self::back( 'error_state' );
		}
		if ( $declined ) {
			self::back( 'error_declined' );
		}
		$relay = OAuthFlow::relay();
		if ( '' === $relay || 1 !== preg_match( '/^[A-Za-z0-9_\-]{16,128}$/', $code ) ) {
			self::back( 'error_relay' );
		}

		$answer = Http::send( 'POST', $relay . '/exchange', array( 'body' => array( 'code' => $code ) ) );
		$data   = null === $answer ? null : json_decode( $answer['body'], true );
		if ( null === $answer ) {
			self::back( 'error_network' );
		}
		if ( 200 !== $answer['code'] || ! is_array( $data ) || empty( $data['refresh_token'] ) ) {
			self::back( 'error_exchange' );
		}
		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		if ( ! Credentials::save_oauth( (string) $data['refresh_token'], $email ) ) {
			self::back( 'error_exchange' );
		}
		Service::forget();
		self::back( 'connected' );
	}

	/**
	 * Where the sign in state of the current user is kept.
	 *
	 * @return string
	 */
	private static function state_key(): string {
		return 'sos_google_state_' . get_current_user_id();
	}

	/**
	 * Saves a pasted service account file.
	 *
	 * @return void
	 */
	public function handle_connect(): void {
		check_admin_referer( self::CONNECT );
		self::require_access();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A JSON file, checked and reduced to two values by Credentials::save().
		$json = isset( $_POST['sos_google_json'] ) ? (string) wp_unslash( $_POST['sos_google_json'] ) : '';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing

		$result = Credentials::save( $json );
		if ( $result['ok'] ) {
			\SiteOwnerSEO\Google\Service::forget();
		}
		self::back( $result['ok'] ? 'connected' : 'error_' . $result['error'] );
	}

	/**
	 * Forgets the connection.
	 *
	 * @return void
	 */
	public function handle_disconnect(): void {
		check_admin_referer( self::DISCONNECT );
		self::require_access();
		$refresh = Credentials::refresh_token();
		$relay   = OAuthFlow::relay();
		if ( '' !== $refresh && '' !== $relay ) {
			// Best effort: ask Google to cancel the token. Disconnecting works even if this fails.
			Http::send( 'POST', $relay . '/revoke', array( 'body' => array( 'refresh_token' => $refresh ) ) );
		}
		Credentials::clear();
		self::back( 'disconnected' );
	}

	/**
	 * Prints the section.
	 *
	 * @return void
	 */
	public static function render(): void {
		$email = Credentials::email();
		$known = array(
			'connected'      => array( 'success', __( 'Google is connected. Open the dashboard to see how Google sees your website.', 'site-owner-seo' ) ),
			'disconnected'   => array( 'success', __( 'Google is disconnected and the saved key was removed.', 'site-owner-seo' ) ),
			'error_json'     => array( 'error', __( 'That is not a JSON file. Open the file you downloaded from Google and paste all of its text.', 'site-owner-seo' ) ),
			'error_type'     => array( 'error', __( 'That file is not a service account key. Create a key of type JSON for a service account.', 'site-owner-seo' ) ),
			'error_fields'   => array( 'error', __( 'The file is missing the account email or the private key. Paste the whole file.', 'site-owner-seo' ) ),
			'error_relay'    => array( 'error', __( 'Signing in with Google is not available right now. You can connect with a service account instead.', 'site-owner-seo' ) ),
			'error_state'    => array( 'error', __( 'The sign in took too long or did not start on this website. Please try again.', 'site-owner-seo' ) ),
			'error_declined' => array( 'error', __( 'Google did not give access. Nothing was connected.', 'site-owner-seo' ) ),
			'error_network'  => array( 'error', __( 'Could not reach the sign in service. Please try again in a few minutes.', 'site-owner-seo' ) ),
			'error_exchange' => array( 'error', __( 'Google sign in could not be completed. Please try again.', 'site-owner-seo' ) ),
			'error_key'      => array( 'error', __( 'The private key in the file could not be read. Download a new key from Google and paste it.', 'site-owner-seo' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.
		$msg = isset( $_GET['sos_google'] ) ? sanitize_key( wp_unslash( (string) $_GET['sos_google'] ) ) : '';
		?>
		<section class="sos-panel" aria-labelledby="sos-set-google" id="sos-google-settings">
			<h2 id="sos-set-google"><?php esc_html_e( 'Google Search Console', 'site-owner-seo' ); ?></h2>
			<?php if ( isset( $known[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $known[ $msg ][0] ); ?> inline" role="status"><p><?php echo esc_html( $known[ $msg ][1] ); ?></p></div>
			<?php endif; ?>

			<?php if ( Service::connected() ) : ?>
				<?php if ( '' !== $email ) : ?>
					<p><?php esc_html_e( 'Connected with this account:', 'site-owner-seo' ); ?> <bdi dir="ltr" class="sos-mono"><?php echo esc_html( $email ); ?></bdi></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Google is connected.', 'site-owner-seo' ); ?></p>
				<?php endif; ?>
				<p class="sos-muted"><?php esc_html_e( 'The access key is stored encrypted on your website and is never shown again. Plugin access is read only.', 'site-owner-seo' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISCONNECT ); ?>" />
					<?php wp_nonce_field( self::DISCONNECT ); ?>
					<button type="submit" class="button sos-btn-secondary"><?php esc_html_e( 'Disconnect Google', 'site-owner-seo' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Connect Google Search Console to see how many of your pages Google shows, your clicks and impressions, and the searches that bring people to you. Nothing is changed in your Google account.', 'site-owner-seo' ); ?></p>
				<?php if ( '' !== OAuthFlow::relay() ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::OAUTH_START ); ?>" />
						<?php wp_nonce_field( self::OAUTH_START ); ?>
						<p class="sos-actions"><button type="submit" class="button button-primary sos-btn-primary"><?php esc_html_e( 'Sign in with Google', 'site-owner-seo' ); ?></button></p>
						<p class="sos-muted"><?php esc_html_e( 'Sign in with the Google account that can see your website in Search Console. The plugin only asks to read your search data.', 'site-owner-seo' ); ?></p>
					</form>
				<?php endif; ?>
				<details class="sos-google-advanced"<?php echo '' === OAuthFlow::relay() ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Advanced: connect with a service account', 'site-owner-seo' ); ?></summary>
					<ol class="sos-google-steps">
						<li><?php esc_html_e( 'In Google Cloud, create a project and turn on the “Google Search Console API”.', 'site-owner-seo' ); ?></li>
						<li><?php esc_html_e( 'Create a service account in that project and download its key as a JSON file.', 'site-owner-seo' ); ?></li>
						<li><?php esc_html_e( 'In Search Console, open Settings, then Users and permissions, and add the service account’s email address as a user. Restricted access is enough.', 'site-owner-seo' ); ?></li>
						<li><?php esc_html_e( 'Open the JSON file in a text editor, copy all of its text and paste it below.', 'site-owner-seo' ); ?></li>
					</ol>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::CONNECT ); ?>" />
						<?php wp_nonce_field( self::CONNECT ); ?>
						<div class="sos-field">
							<div class="sos-field-head"><label for="sos-google-json"><?php esc_html_e( 'Service account file', 'site-owner-seo' ); ?></label></div>
							<textarea id="sos-google-json" class="sos-input sos-mono" name="sos_google_json" rows="6" dir="ltr" autocomplete="off" spellcheck="false" required></textarea>
							<p class="sos-muted"><?php esc_html_e( 'The file is checked, and only the email and the private key are kept. The key is encrypted and sent only to Google.', 'site-owner-seo' ); ?></p>
						</div>
						<p class="sos-actions"><button type="submit" class="button sos-btn-secondary"><?php esc_html_e( 'Connect with service account', 'site-owner-seo' ); ?></button></p>
					</form>
				</details>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Stops anyone who is not an administrator.
	 *
	 * @return void
	 */
	private static function require_access(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to open this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Returns to Settings with a message.
	 *
	 * @param string $code Message code.
	 * @return void
	 */
	private static function back( string $code ): void {
		wp_safe_redirect( add_query_arg( 'sos_google', $code, admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG ) ) . '#sos-google-settings' );
		exit;
	}
}
