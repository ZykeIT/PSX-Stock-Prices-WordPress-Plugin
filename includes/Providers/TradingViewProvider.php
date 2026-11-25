<?php
/**
 * TradingView Pakistan Scanner provider (cloud/shared hosting friendly).
 *
 * Fetches all PSX equities (~484) and major PSX indices in two lightweight JSON POST
 * requests via WordPress HTTP API (`wp_remote_post()`), with multi-period performance
 * columns (`1W`, `1M`, `3M`, `6M`, `1Y`) and official PSX constituent badge enrichment.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TradingViewProvider implements ProviderInterface {
	private const PAKISTAN_SCAN_URL = 'https://scanner.tradingview.com/pakistan/scan';
	private const GLOBAL_SCAN_URL   = 'https://scanner.tradingview.com/global/scan';

	/**
	 * Ordered columns requested from TradingView scanner API.
	 *
	 * @var array<int, string>
	 */
	private const EQUITY_COLUMNS = array(
		'name',
		'description',
		'close',
		'change',
		'change_abs',
		'open',
		'high',
		'low',
		'volume',
		'sector',
		'Perf.W',
		'Perf.1M',
		'Perf.3M',
		'Perf.6M',
		'Perf.Y',
	);

	/**
	 * Major PSX benchmark indices available on TradingView global scanner.
	 *
	 * @var array<int, string>
	 */
	private const INDEX_TICKERS = array(
		'PSX:KSE100',
		'PSX:KMI30',
		'PSX:KSE30',
		'PSX:ALLSHR',
		'PSX:KMIALLSHR',
		'PSX:BKTI',
		'PSX:OGTI',
		'PSX:PSXDIV20',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'tradingview';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return 'TradingView PSX Scanner (scanner.tradingview.com)';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_market_snapshot(): array {
		$eq_body = $this->post_scan(
			self::PAKISTAN_SCAN_URL,
			array(
				'columns' => self::EQUITY_COLUMNS,
				'range'   => array( 0, 650 ),
			),
			15
		);

		if ( null === $eq_body ) {
			throw new \RuntimeException( 'Failed to retrieve PSX equities from TradingView scanner.' );
		}

		$quotes = self::parse_equities_json( $eq_body );
		if ( empty( $quotes ) ) {
			throw new \RuntimeException( 'TradingView PSX scanner returned zero parseable stock quotes.' );
		}

		$indices  = array();
		$idx_body = $this->post_scan(
			self::GLOBAL_SCAN_URL,
			array(
				'symbols' => array(
					'tickers' => self::INDEX_TICKERS,
				),
				'columns' => array(
					'name',
					'description',
					'close',
					'change',
					'change_abs',
					'open',
					'high',
					'low',
				),
			),
			12
		);

		if ( null !== $idx_body ) {
			$indices = self::parse_indices_json( $idx_body );
		}

		return array(
			'quotes'     => $quotes,
			'indices'    => $indices,
			'fetched_at' => time(),
			'source'     => $this->get_id(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_single_quote( string $symbol ): ?array {
		$clean = strtoupper( trim( $symbol ) );
		if ( '' === $clean || 1 !== preg_match( '/^[A-Z0-9\-]{1,20}$/', $clean ) ) {
			return null;
		}

		$body = $this->post_scan(
			self::GLOBAL_SCAN_URL,
			array(
				'symbols' => array(
					'tickers' => array( 'PSX:' . $clean ),
				),
				'columns' => self::EQUITY_COLUMNS,
			),
			10
		);

		if ( null === $body ) {
			return null;
		}

		$parsed = self::parse_equities_json( $body );

		return $parsed[ $clean ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
		// TradingView scanner provides multi-period performance returns (`perf`) inline in the batch snapshot.
		return array();
	}

	/**
	 * Parse TradingView `/pakistan/scan` JSON response into normalized plugin quotes.
	 *
	 * @param string $json Raw JSON response string.
	 * @return array<string, array<string, mixed>>
	 */
	public static function parse_equities_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
			return array();
		}

		$quotes = array();
		foreach ( $decoded['data'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['d'] ) || ! is_array( $item['d'] ) ) {
				continue;
			}

			$d = $item['d'];
			if ( count( $d ) < 10 ) {
				continue;
			}

			$ticker_full = strtoupper( trim( (string) ( $item['s'] ?? '' ) ) );
			if ( '' !== $ticker_full && ! str_starts_with( $ticker_full, 'PSX:' ) ) {
				continue;
			}

			$symbol = strtoupper( trim( (string) ( $d[0] ?? '' ) ) );
			if ( '' === $symbol || 1 !== preg_match( '/^[A-Z0-9\-]{1,20}$/', $symbol ) ) {
				continue;
			}

			$price = is_numeric( $d[2] ) ? (float) $d[2] : 0.0;
			if ( $price <= 0.0 ) {
				continue;
			}

			$change_pct = is_numeric( $d[3] ) ? round( (float) $d[3], 2 ) : 0.0;
			$change     = is_numeric( $d[4] ) ? round( (float) $d[4], 4 ) : 0.0;
			$open       = is_numeric( $d[5] ) && (float) $d[5] > 0.0 ? (float) $d[5] : $price;
			$high       = is_numeric( $d[6] ) && (float) $d[6] > 0.0 ? (float) $d[6] : $price;
			$low        = is_numeric( $d[7] ) && (float) $d[7] > 0.0 ? (float) $d[7] : $price;
			$volume     = is_numeric( $d[8] ) ? max( 0, (int) round( (float) $d[8] ) ) : 0;
			$sector     = is_string( $d[9] ) && '' !== trim( $d[9] ) ? trim( $d[9] ) : 'PSX Listed';
			$name       = is_string( $d[1] ) && '' !== trim( $d[1] ) ? rtrim( trim( $d[1] ), '.' ) : $symbol;
			$ldcp       = round( $price - $change, 4 );
			if ( $ldcp <= 0.0 ) {
				$ldcp = $price;
			}

			$flags = PsxIndexMembership::get_flags( $symbol );
			$perf  = array();
			$keys  = array(
				10 => '1W',
				11 => '1M',
				12 => '3M',
				13 => '6M',
				14 => '1Y',
			);
			foreach ( $keys as $idx => $label ) {
				if ( isset( $d[ $idx ] ) && is_numeric( $d[ $idx ] ) ) {
					$perf[ $label ] = round( (float) $d[ $idx ], 2 );
				}
			}

			$quotes[ $symbol ] = array(
				'symbol'      => $symbol,
				'name'        => substr( $name, 0, 180 ),
				'sector'      => substr( $sector, 0, 100 ),
				'asset_class' => str_ends_with( $symbol, 'ETF' ) ? 'PSX_ETF' : 'PSX_EQUITY',
				'is_kse100'   => ! empty( $flags['is_kse100'] ),
				'is_kmi30'    => ! empty( $flags['is_kmi30'] ),
				'is_shariah'  => ! empty( $flags['is_shariah'] ),
				'ldcp'        => $ldcp,
				'open'        => $open,
				'high'        => max( $high, $price ),
				'low'         => min( $low, $price ),
				'price'       => $price,
				'change'      => $change,
				'change_pct'  => $change_pct,
				'volume'      => $volume,
				'perf'        => $perf,
			);
		}

		return $quotes;
	}

	/**
	 * Parse TradingView `/global/scan` JSON response into normalized PSX indices.
	 *
	 * @param string $json Raw JSON response string.
	 * @return array<string, array<string, mixed>>
	 */
	public static function parse_indices_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
			return array();
		}

		$indices = array();
		foreach ( $decoded['data'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['d'] ) || ! is_array( $item['d'] ) || count( $item['d'] ) < 8 ) {
				continue;
			}

			$d      = $item['d'];
			$symbol = strtoupper( trim( (string) ( $d[0] ?? '' ) ) );
			$price  = is_numeric( $d[2] ) ? round( (float) $d[2], 2 ) : 0.0;
			if ( '' === $symbol || $price <= 0.0 ) {
				continue;
			}

			$change_pct = is_numeric( $d[3] ) ? round( (float) $d[3], 2 ) : 0.0;
			$change     = is_numeric( $d[4] ) ? round( (float) $d[4], 2 ) : 0.0;
			$high       = is_numeric( $d[6] ) && (float) $d[6] > 0.0 ? round( (float) $d[6], 2 ) : $price;
			$low        = is_numeric( $d[7] ) && (float) $d[7] > 0.0 ? round( (float) $d[7], 2 ) : $price;
			$desc       = is_string( $d[1] ) && '' !== trim( $d[1] ) ? trim( $d[1] ) : $symbol;

			$indices[ $symbol ] = array(
				'symbol'     => $symbol,
				'name'       => PsxDpsParser::INDEX_LABELS[ $symbol ] ?? $desc,
				'price'      => $price,
				'high'       => max( $high, $price ),
				'low'        => min( $low, $price ),
				'ldcp'       => round( $price - $change, 2 ),
				'change'     => $change,
				'change_pct' => $change_pct,
				'is_shariah' => str_contains( $symbol, 'KMI' ) || str_contains( $symbol, 'MII' ) || str_contains( $symbol, 'MZN' ),
			);
		}

		return $indices;
	}

	/**
	 * Execute a JSON POST request via `wp_remote_post()`.
	 *
	 * @param string               $url     Endpoint URL.
	 * @param array<string, mixed> $payload Request body payload.
	 * @param int                  $timeout Timeout in seconds.
	 * @return string|null Response body or null on failure.
	 */
	private function post_scan( string $url, array $payload, int $timeout = 15 ): ?string {
		$encoded = wp_json_encode( $payload );
		if ( ! is_string( $encoded ) ) {
			return null;
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'httpversion' => '1.1',
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => $encoded,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = (string) wp_remote_retrieve_body( $response );

		return '' !== $body ? $body : null;
	}
}
