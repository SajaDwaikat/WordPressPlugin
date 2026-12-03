<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * SEO data is removed only if the owner ticked "Delete all SEO data when this
 * plugin is uninstalled" in the settings (decision D6, NF-11).
 *
 * @package SiteOwnerSEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes this plugin's data from the current site, if the owner opted in.
 *
 * @return void
 */
function site_owner_seo_uninstall_current_site() {
	global $wpdb;

	// Temporary results are only a cache, so they are always cleared, whatever the owner chose.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM ' . $wpdb->options . ' WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
			$wpdb->esc_like( '_transient_sos_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_sos_' ) . '%',
			$wpdb->esc_like( '_site_transient_sos_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_sos_' ) . '%'
		)
	);

	$settings = get_option( 'sos_settings' );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}

	delete_option( 'sos_settings' );
	delete_option( 'sos_db_version' );
	delete_option( 'sos_home_seo' );
	delete_option( 'sos_scan_state' );
	delete_option( 'sos_h1_epoch' );
	delete_option( 'sos_scan_epoch' );
	delete_option( 'sos_last_read' );
	delete_option( 'sos_started' );
	delete_option( 'sos_welcome_skipped' );
	delete_option( 'sos_speed_time' );
	delete_option( 'sos_google_account' );
	delete_option( 'sos_google_email' );
	delete_transient( 'sos_psi_mobile' );
	delete_transient( 'sos_psi_desktop' );
	wp_clear_scheduled_hook( 'sos_daily_scan' );

	// Saved SEO values per page (_sos_title, _sos_description, ...).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_sos_' ) . '%'
		)
	);

	// Scan results table (created in a later milestone).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sos_scan_results" );
}

if ( is_multisite() ) {
	// Each site decides for itself through its own setting.
	$site_owner_seo_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_owner_seo_site_ids as $site_owner_seo_site_id ) {
		switch_to_blog( (int) $site_owner_seo_site_id );
		site_owner_seo_uninstall_current_site();
		restore_current_blog();
	}
} else {
	site_owner_seo_uninstall_current_site();
}
