<?php
/**
 * Settings page.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an administrator choose who can use the form and what happens to saved data on uninstall.
 */
final class SettingsPage {

	private const GROUP = 'sos_settings_group';

	/**
	 * Registers the setting. WordPress itself checks the nonce and the administrator capability on save.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Registers the option with its sanitize callback.
	 *
	 * @return void
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to open this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}

		$settings = Settings::all();
		$name     = Settings::OPTION;
		$key      = trim( (string) ( $settings['psi_key'] ?? '' ) );
		// Only the last four characters are ever shown, so the key itself never reaches the page.
		$masked = '' !== $key ? '••••••••' . substr( $key, -4 ) : '';
		?>
		<div class="wrap sos-wrap sos-app">
			<header class="sos-head">
				<div>
					<h1><?php esc_html_e( 'Settings', 'site-owner-seo' ); ?></h1>
					<p class="sos-muted"><?php esc_html_e( 'Who can use the plugin, how page speed is measured, and what happens to your data.', 'site-owner-seo' ); ?></p>
				</div>
			</header>
			<?php settings_errors(); ?>
			<form method="post" action="options.php" class="sos-settings">
				<?php settings_fields( self::GROUP ); ?>

				<section class="sos-panel" aria-labelledby="sos-set-access">
					<h2 id="sos-set-access"><?php esc_html_e( 'Access', 'site-owner-seo' ); ?></h2>
					<p class="sos-check">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[editors_can_use_form]" value="1" <?php checked( ! empty( $settings['editors_can_use_form'] ) ); ?> aria-describedby="sos-set-editors-help" />
							<?php esc_html_e( 'Let editors use the SEO Management form', 'site-owner-seo' ); ?>
						</label>
					</p>
					<p class="sos-muted" id="sos-set-editors-help"><?php esc_html_e( 'Editors can only change the pages they are already allowed to edit.', 'site-owner-seo' ); ?></p>
				</section>

				<section class="sos-panel" aria-labelledby="sos-set-speed">
					<h2 id="sos-set-speed"><?php esc_html_e( 'Page speed', 'site-owner-seo' ); ?></h2>
					<p><?php esc_html_e( 'Page speed comes from Google PageSpeed. Google expects a free key for this, and without one it often refuses the request. Add your free key below to see page speed.', 'site-owner-seo' ); ?></p>
					<div class="sos-field">
						<div class="sos-field-head"><label for="sos-psi-key"><?php esc_html_e( 'Google PageSpeed key', 'site-owner-seo' ); ?></label></div>
						<input type="password" id="sos-psi-key" class="sos-input sos-mono" name="<?php echo esc_attr( $name ); ?>[psi_key]" value="" autocomplete="off" dir="ltr" placeholder="<?php echo esc_attr( '' !== $key ? $masked : '' ); ?>" aria-describedby="sos-psi-help" />
						<p class="sos-muted" id="sos-psi-help">
							<?php
							echo esc_html(
								'' !== $key
									? __( 'A key is saved. It is never shown again. Type a new one to replace it, or leave this empty to keep it.', 'site-owner-seo' )
									: __( 'Paste the key here. It is stored on your website and sent only to Google.', 'site-owner-seo' )
							);
							?>
						</p>
						<?php if ( '' !== $key ) : ?>
							<p class="sos-check"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[psi_key_remove]" value="1" /> <?php esc_html_e( 'Remove the saved key', 'site-owner-seo' ); ?></label></p>
						<?php endif; ?>
					</div>
				</section>

				<section class="sos-panel" aria-labelledby="sos-set-data">
					<h2 id="sos-set-data"><?php esc_html_e( 'Your data', 'site-owner-seo' ); ?></h2>
					<p class="sos-check">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_on_uninstall'] ) ); ?> aria-describedby="sos-set-del-help" />
							<?php esc_html_e( 'Delete all SEO data saved by this plugin if it is uninstalled', 'site-owner-seo' ); ?>
						</label>
					</p>
					<p class="sos-muted" id="sos-set-del-help"><?php esc_html_e( 'Leave this unticked to keep your page titles, descriptions and canonical addresses if you remove the plugin.', 'site-owner-seo' ); ?></p>
				</section>

				<section class="sos-panel" aria-labelledby="sos-set-welcome">
					<h2 id="sos-set-welcome"><?php esc_html_e( 'Welcome screen', 'site-owner-seo' ); ?></h2>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG . '&sos_welcome=1' ) ); ?>"><?php esc_html_e( 'See the welcome screen again', 'site-owner-seo' ); ?></a></p>
				</section>

				<p class="sos-actions"><button type="submit" class="button button-primary sos-btn-primary"><?php esc_html_e( 'Save changes', 'site-owner-seo' ); ?></button></p>
			</form>

			<?php GoogleSettings::render(); ?>
		</div>
		<?php
	}
}
