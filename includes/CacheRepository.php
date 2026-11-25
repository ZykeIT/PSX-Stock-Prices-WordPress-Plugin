<?php
/**
 * Smart market-hours-aware cache repository with stale-while-error fallback.
 *
 * Guarantees that upstream failures never poison the cache or break live pages.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

use StockPricesForPSX\Providers\FallbackProvider;
use StockPricesForPSX\Providers\ProviderInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CacheRepository {
	public const TRANSIENT_SNAPSHOT = 'spfpsx_market_snapshot';
	public const TRANSIENT_LOCK     = 'spfpsx_refresh_lock';
	public const OPTION_STALE       = 'spfpsx_stale_snapshot';
	public const OPTION_DIAGNOSTICS = 'spfpsx_diagnostics';

	private ProviderInterface $provider;

	/**
	 * Per-request in-memory snapshot memoization to avoid repeated option/transient reads.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $memory_snapshot = null;

	public function __construct( ProviderInterface $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Retrieve the market snapshot (quotes + indices), refreshing when expired or forced.
	 *
	 * @param bool $force_refresh Force an upstream refresh bypassing TTL.
	 * @return array<string, mixed>
	 */
	public function get_snapshot( bool $force_refresh = false ): array {
		if ( ! $force_refresh && null !== $this->memory_snapshot ) {
			return $this->memory_snapshot;
		}

		if ( ! $force_refresh ) {
			$cached = get_transient( self::TRANSIENT_SNAPSHOT );
			if ( is_array( $cached ) && ! empty( $cached['quotes'] ) ) {
				$cached['is_stale']    = false;
				$this->memory_snapshot = $cached;
				return $cached;
			}
		}

		if ( $force_refresh ) {
			FallbackProvider::clear_cooldown();
		}

		// Prevent thundering-herd duplicate scrapes when cache expires under high traffic.
		if ( ! $force_refresh && false !== get_transient( self::TRANSIENT_LOCK ) ) {
			return $this->get_stale_fallback();
		}

		set_transient( self::TRANSIENT_LOCK, 1, 60 );
		$start = microtime( true );

		try {
			$snapshot = $this->provider->fetch_market_snapshot();
			if ( empty( $snapshot['quotes'] ) || ! is_array( $snapshot['quotes'] ) ) {
				throw new \RuntimeException( 'Provider returned an empty quotes payload.' );
			}

			$snapshot['fetched_at'] = (int) ( $snapshot['fetched_at'] ?? time() );
			$snapshot['source']     = (string) ( $snapshot['source'] ?? $this->provider->get_id() );
			$snapshot['is_stale']   = false;

			$ttl = MarketHours::get_recommended_ttl_seconds(
				(int) Settings::get( 'cache_ttl_open', 15 ),
				(int) Settings::get( 'cache_ttl_closed', 360 )
			);

			set_transient( self::TRANSIENT_SNAPSHOT, $snapshot, $ttl );

			// Persist non-autoloaded stale fallback copy so future outages degrade gracefully.
			if ( false === get_option( self::OPTION_STALE, false ) ) {
				add_option( self::OPTION_STALE, $snapshot, '', 'no' );
			} else {
				update_option( self::OPTION_STALE, $snapshot, false );
			}

			$this->record_diagnostics(
				true,
				'',
				count( $snapshot['quotes'] ),
				count( (array) ( $snapshot['indices'] ?? array() ) ),
				(int) round( ( microtime( true ) - $start ) * 1000 ),
				(string) $snapshot['source'],
				(string) ( $snapshot['fallback_reason'] ?? '' )
			);

			$this->memory_snapshot = $snapshot;

			return $snapshot;
		} catch ( \Throwable $e ) {
			$this->record_diagnostics(
				false,
				$e->getMessage(),
				null,
				null,
				(int) round( ( microtime( true ) - $start ) * 1000 )
			);

			return $this->get_stale_fallback();
		} finally {
			delete_transient( self::TRANSIENT_LOCK );
		}
	}

	/**
	 * Fetch a normalized stock quote by symbol (checks batch snapshot first, then single-symbol fallback).
	 *
	 * @param string $symbol Raw or normalized ticker symbol.
	 * @return array<string, mixed>|null
	 */
	public function get_quote( string $symbol ): ?array {
		$clean = Settings::sanitize_symbol( $symbol );
		if ( '' === $clean ) {
			return null;
		}

		$snapshot = $this->get_snapshot();
		$quote    = $snapshot['quotes'][ $clean ] ?? null;

		if ( null === $quote ) {
			$quote = $this->get_single_quote_fallback( $clean );
		}

		if ( null === $quote ) {
			return null;
		}

		$quote['fetched_at'] = (int) ( $quote['fetched_at'] ?? $snapshot['fetched_at'] ?? time() );
		$quote['is_stale']   = ! empty( $snapshot['is_stale'] );

		/**
		 * Filter a resolved PSX stock quote before rendering.
		 *
		 * @param array<string, mixed> $quote  Normalized quote data.
		 * @param string               $symbol Uppercase PSX symbol.
		 */
		$filtered = apply_filters( 'spfpsx_quote_data', $quote, $clean );

		return is_array( $filtered ) ? $filtered : $quote;
	}

	/**
	 * Fetch a single PSX market index by symbol (e.g., KSE100, KMI30).
	 *
	 * @param string $symbol Index symbol.
	 * @return array<string, mixed>|null
	 */
	public function get_index( string $symbol ): ?array {
		$clean = Settings::sanitize_symbol( $symbol );
		if ( '' === $clean ) {
			return null;
		}

		$snapshot = $this->get_snapshot();
		$index    = $snapshot['indices'][ $clean ] ?? null;

		if ( ! is_array( $index ) ) {
			return null;
		}

		$index['fetched_at'] = (int) ( $snapshot['fetched_at'] ?? time() );
		$index['is_stale']   = ! empty( $snapshot['is_stale'] );

		return $index;
	}

	/**
	 * Fetch multiple PSX indices in requested order (defaults to major benchmark indices).
	 *
	 * @param array<int, string> $symbols Requested index symbols.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_indices( array $symbols = array() ): array {
		$snapshot = $this->get_snapshot();
		$all      = is_array( $snapshot['indices'] ?? null ) ? $snapshot['indices'] : array();
		if ( empty( $all ) ) {
			return array();
		}

		if ( empty( $symbols ) ) {
			$symbols = array( 'KSE100', 'KMI30', 'KSE30', 'ALLSHR', 'KMIALLSHR' );
		}

		$result = array();
		foreach ( $symbols as $raw ) {
			$sym = Settings::sanitize_symbol( $raw );
			if ( '' !== $sym && isset( $all[ $sym ] ) ) {
				$row               = $all[ $sym ];
				$row['fetched_at'] = (int) ( $snapshot['fetched_at'] ?? time() );
				$row['is_stale']   = ! empty( $snapshot['is_stale'] );
				$result[]          = $row;
			}
		}

		return $result;
	}

	/**
	 * Resolve either an index or equity quote for mixed ticker tapes.
	 *
	 * @param string $symbol Symbol string.
	 * @return array<string, mixed>|null
	 */
	public function get_ticker_item( string $symbol ): ?array {
		$index = $this->get_index( $symbol );
		if ( null !== $index ) {
			$index['is_index'] = true;
			return $index;
		}

		$quote = $this->get_quote( $symbol );
		if ( null !== $quote ) {
			$quote['is_index'] = false;
			return $quote;
		}

		return null;
	}

	/**
	 * Select preset ticker symbols (e.g., 'top_volume', 'kse100_movers', 'kmi30').
	 *
	 * @param string $preset Preset key.
	 * @param int    $limit  Max symbols.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_preset_ticker_items( string $preset, int $limit = 10 ): array {
		$snapshot = $this->get_snapshot();
		$quotes   = is_array( $snapshot['quotes'] ?? null ) ? array_values( $snapshot['quotes'] ) : array();
		$limit    = max( 1, min( 30, $limit ) );

		if ( empty( $quotes ) ) {
			return array();
		}

		$preset = strtolower( trim( $preset ) );

		if ( 'kse100_movers' === $preset ) {
			$filtered = array_values( array_filter( $quotes, static fn( array $q ): bool => ! empty( $q['is_kse100'] ) ) );
			usort( $filtered, static fn( array $a, array $b ): int => abs( (float) $b['change_pct'] ) <=> abs( (float) $a['change_pct'] ) );
			$items = array_slice( $filtered, 0, $limit );
		} elseif ( 'kmi30' === $preset ) {
			$filtered = array_values( array_filter( $quotes, static fn( array $q ): bool => ! empty( $q['is_kmi30'] ) ) );
			usort( $filtered, static fn( array $a, array $b ): int => (int) $b['volume'] <=> (int) $a['volume'] );
			$items = array_slice( $filtered, 0, $limit );
		} else {
			// Default: top_volume.
			usort( $quotes, static fn( array $a, array $b ): int => (int) $b['volume'] <=> (int) $a['volume'] );
			$items = array_slice( $quotes, 0, $limit );
		}

		return array_map(
			static function ( array $item ) use ( $snapshot ): array {
				$item['is_index']   = false;
				$item['fetched_at'] = (int) ( $snapshot['fetched_at'] ?? time() );
				$item['is_stale']   = ! empty( $snapshot['is_stale'] );
				return $item;
			},
			$items
		);
	}

	/**
	 * Fetch cached price timeseries for pure SVG sparklines.
	 *
	 * @param string $symbol Stock or index symbol.
	 * @param string $range  Range: 1D, 1W, 1M, 3M, 6M, 1Y.
	 * @return array<int, array{t: int, close: float, volume: int}>
	 */
	public function get_timeseries( string $symbol, string $range = '1M' ): array {
		$clean = Settings::sanitize_symbol( $symbol );
		if ( '' === $clean ) {
			return array();
		}

		$range_key = strtoupper( trim( $range ) );
		if ( ! in_array( $range_key, array( '1D', '1W', '1M', '3M', '6M', '1Y' ), true ) ) {
			$range_key = '1M';
		}

		$t_key  = 'spfpsx_ts_' . strtolower( $clean ) . '_' . strtolower( $range_key );
		$cached = get_transient( $t_key );
		if ( is_array( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}

		$points = $this->provider->fetch_timeseries( $clean, $range_key );
		if ( ! empty( $points ) ) {
			$ttl = '1D' === $range_key
				? MarketHours::get_recommended_ttl_seconds(
					(int) Settings::get( 'cache_ttl_open', 15 ),
					(int) Settings::get( 'cache_ttl_closed', 360 )
				)
				: 12 * HOUR_IN_SECONDS;

			set_transient( $t_key, $points, $ttl );
		}

		return $points;
	}

	/**
	 * Flush cached transients (preserves stale fallback unless $include_stale is true).
	 *
	 * @param bool $include_stale Whether to also erase the persistent stale snapshot.
	 */
	public function clear_all( bool $include_stale = false ): void {
		$this->memory_snapshot = null;
		delete_transient( self::TRANSIENT_SNAPSHOT );
		delete_transient( self::TRANSIENT_LOCK );
		FallbackProvider::clear_cooldown();

		if ( $include_stale ) {
			delete_option( self::OPTION_STALE );
		}

		// Clean up per-symbol fallback & timeseries transients stored in wp_options.
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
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
	}

	/**
	 * Return saved diagnostics metadata for the admin health panel.
	 *
	 * @return array<string, mixed>
	 */
	public function get_diagnostics(): array {
		$diag = get_option( self::OPTION_DIAGNOSTICS, array() );
		if ( ! is_array( $diag ) ) {
			$diag = array();
		}

		return array_merge(
			array(
				'last_sync'        => 0,
				'last_status'      => 'never',
				'last_error'       => '',
				'last_error_at'    => 0,
				'provider'         => $this->provider->get_id(),
				'active_source'    => $this->provider->get_id(),
				'fallback_reason'  => '',
				'quote_count'      => 0,
				'index_count'      => 0,
				'last_duration_ms' => 0,
			),
			$diag
		);
	}

	/**
	 * Lazy fallback for a symbol absent from `/market-watch`.
	 *
	 * @param string $symbol Clean uppercase symbol.
	 * @return array<string, mixed>|null
	 */
	private function get_single_quote_fallback( string $symbol ): ?array {
		$t_key  = 'spfpsx_q_' . strtolower( $symbol );
		$cached = get_transient( $t_key );
		if ( is_array( $cached ) && ! empty( $cached['price'] ) ) {
			return $cached;
		}

		$quote = $this->provider->fetch_single_quote( $symbol );
		if ( is_array( $quote ) && ! empty( $quote['price'] ) ) {
			$quote['fetched_at'] = time();
			$ttl                 = MarketHours::get_recommended_ttl_seconds(
				(int) Settings::get( 'cache_ttl_open', 15 ),
				(int) Settings::get( 'cache_ttl_closed', 360 )
			);
			set_transient( $t_key, $quote, $ttl );
			return $quote;
		}

		return null;
	}

	/**
	 * Return the last-known-good persistent snapshot when live refresh fails or is locked.
	 *
	 * @return array<string, mixed>
	 */
	private function get_stale_fallback(): array {
		$stale = get_option( self::OPTION_STALE, array() );
		if ( is_array( $stale ) && ! empty( $stale['quotes'] ) ) {
			$stale['is_stale']     = true;
			$this->memory_snapshot = $stale;
			return $stale;
		}

		return array(
			'quotes'     => array(),
			'indices'    => array(),
			'fetched_at' => 0,
			'source'     => $this->provider->get_id(),
			'is_stale'   => true,
		);
	}

	/**
	 * Persist scraper health diagnostics (non-autoloaded).
	 *
	 * @param bool     $success     Whether the fetch succeeded.
	 * @param string   $error       Error message on failure.
	 * @param int|null $quote_count Number of quotes cached.
	 * @param int|null $index_count Number of indices cached.
	 * @param int      $duration_ms Request duration in ms.
	 */
	private function record_diagnostics(
		bool $success,
		string $error,
		?int $quote_count,
		?int $index_count,
		int $duration_ms,
		?string $active_source = null,
		string $fallback_reason = ''
	): void {
		$diag = $this->get_diagnostics();

		$diag['provider']         = $this->provider->get_id();
		$diag['last_duration_ms'] = $duration_ms;

		if ( $success ) {
			$diag['last_sync']       = time();
			$diag['last_status']     = 'ok';
			$diag['last_error']      = '';
			$diag['active_source']   = '' !== (string) $active_source ? (string) $active_source : $this->provider->get_id();
			$diag['fallback_reason'] = substr( sanitize_text_field( $fallback_reason ), 0, 300 );
			if ( null !== $quote_count ) {
				$diag['quote_count'] = $quote_count;
			}
			if ( null !== $index_count ) {
				$diag['index_count'] = $index_count;
			}
		} else {
			$diag['last_status']   = 'error';
			$diag['last_error']    = substr( sanitize_text_field( $error ), 0, 300 );
			$diag['last_error_at'] = time();
		}

		if ( false === get_option( self::OPTION_DIAGNOSTICS, false ) ) {
			add_option( self::OPTION_DIAGNOSTICS, $diag, '', 'no' );
		} else {
			update_option( self::OPTION_DIAGNOSTICS, $diag, false );
		}
	}
}
