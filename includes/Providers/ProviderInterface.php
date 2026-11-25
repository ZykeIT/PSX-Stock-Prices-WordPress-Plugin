<?php
/**
 * Pluggable PSX market data provider interface.
 *
 * Third-party developers can supply custom or licensed feeds via the
 * `spfpsx_data_provider` filter hook.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ProviderInterface {
	/**
	 * Machine identifier for the provider (e.g., 'psx_dps', 'openkhazana').
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable provider label.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Fetch a full batch snapshot of PSX equities/ETFs and market indices.
	 *
	 * Expected return shape:
	 * [
	 *   'quotes'     => array<string, array<string, mixed>>,
	 *   'indices'    => array<string, array<string, mixed>>,
	 *   'fetched_at' => int (Unix timestamp),
	 *   'source'     => string,
	 * ]
	 *
	 * @return array<string, mixed>
	 * @throws \RuntimeException When upstream data cannot be retrieved or parsed.
	 */
	public function fetch_market_snapshot(): array;

	/**
	 * Fallback fetch for a single symbol not present in the batch snapshot.
	 *
	 * @param string $symbol Normalized uppercase PSX symbol.
	 * @return array<string, mixed>|null Normalized quote array or null if unavailable.
	 */
	public function fetch_single_quote( string $symbol ): ?array;

	/**
	 * Fetch chronological price series for sparkline/chart rendering.
	 *
	 * Supported ranges: '1D', '1W', '1M', '3M', '6M', '1Y'.
	 *
	 * @param string $symbol Normalized uppercase PSX symbol or index.
	 * @param string $range  Requested timeframe range.
	 * @return array<int, array{t: int, close: float, volume: int}>
	 */
	public function fetch_timeseries( string $symbol, string $range = '1M' ): array;
}
