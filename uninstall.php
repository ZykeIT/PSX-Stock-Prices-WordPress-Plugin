<?php
/**
 * Uninstall routine for Stock Prices for PSX.
 *
 * Removes all plugin options, cached transients, and scheduled WP-Cron hooks.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'spfpsx_settings' );
delete_option( 'spfpsx_stale_snapshot' );
delete_option( 'spfpsx_diagnostics' );

delete_transient( 'spfpsx_market_snapshot' );
delete_transient( 'spfpsx_refresh_lock' );
delete_transient( 'spfpsx_dps_cooldown' );

wp_clear_scheduled_hook( 'spfpsx_cron_refresh_market' );

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) ) {
	$like_main    = $wpdb->esc_like( '_transient_spfpsx_' ) . '%';
	$like_timeout = $wpdb->esc_like( '_transient_timeout_spfpsx_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_main,
			$like_timeout
		)
	);
}
