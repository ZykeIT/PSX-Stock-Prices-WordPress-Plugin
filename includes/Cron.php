<?php
/**
 * WP-Cron background cache warmup aligned with PSX trading hours.
 *
 * Defers scheduling and translation calls until `init` for WordPress 6.7–7.1 compliance.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cron {
	public const HOOK     = 'spfpsx_cron_refresh_market';
	public const SCHEDULE = 'spfpsx_market_interval';

	private CacheRepository $cache;

	public function __construct( CacheRepository $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Register WP-Cron schedule filter and event callback.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_cron_schedule' ) );
		add_action( 'init', array( $this, 'sync_schedule' ), 20 );
		add_action( self::HOOK, array( $this, 'handle_refresh' ) );
	}

	/**
	 * Sync the scheduled WP-Cron event safely during `init` (never during `plugins_loaded`).
	 */
	public function sync_schedule(): void {
		if ( Settings::get( 'enable_cron', true ) ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_event( time() + 60, self::SCHEDULE, self::HOOK );
			}
		} elseif ( wp_next_scheduled( self::HOOK ) ) {
			self::deactivate();
		}
	}

	/**
	 * Register custom refresh interval based on configured open-market TTL.
	 *
	 * @param mixed $schedules Existing schedules.
	 * @return array<string, mixed>
	 */
	public static function add_cron_schedule( mixed $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : array();
		$minutes   = max( 5, min( 60, (int) Settings::get( 'cache_ttl_open', 15 ) ) );

		// Avoid calling `__()` before `init` (WP 6.7+ just-in-time textdomain requirement).
		$label = did_action( 'init' )
			/* translators: %d: refresh interval in minutes */
			? sprintf( __( 'Every %d minutes (PSX Market Warmup)', 'stock-prices-for-psx' ), $minutes )
			: sprintf( 'Every %d minutes (PSX Market Warmup)', $minutes );

		$schedules[ self::SCHEDULE ] = array(
			'interval' => $minutes * MINUTE_IN_SECONDS,
			'display'  => $label,
		);

		return $schedules;
	}

	/**
	 * Schedule the warmup event on activation.
	 */
	public static function activate(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_cron_schedule' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Clear all scheduled warmup events on deactivation or disable.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Execute polite background warmup: refreshes proactively during market hours,
	 * and only when expired outside market hours.
	 */
	public function handle_refresh(): void {
		if ( ! Settings::get( 'enable_cron', true ) ) {
			return;
		}

		if ( MarketHours::is_market_open() ) {
			$this->cache->get_snapshot( true );
			return;
		}

		// Outside trading hours, let normal off-hours TTL avoid redundant hits.
		$this->cache->get_snapshot( false );
	}
}
