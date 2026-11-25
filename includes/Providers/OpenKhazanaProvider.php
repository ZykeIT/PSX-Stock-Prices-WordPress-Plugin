<?php
/**
 * Optional OpenKhazana API / Custom JSON Feed provider.
 *
 * Allows site owners running a self-hosted OpenKhazana instance (or a licensed
 * PSX JSON data proxy) to feed quotes & indices directly into WordPress.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenKhazanaProvider implements ProviderInterface {
	private string $base_url;

	/**
	 * @param string $base_url Sanitized HTTPS (or localhost) base URL.
	 */
	public function __construct( string $base_url ) {
		$this->base_url = untrailingslashit( trim( $base_url ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'openkhazana';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return 'OpenKhazana / Custom JSON API';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_market_snapshot(): array {
		if ( '' === $this->base_url ) {
			throw new \RuntimeException( 'OpenKhazana / Custom API base URL is not configured.' );
		}

		// Support either a direct custom snapshot JSON endpoint (.json) or an OpenKhazana server base URL.
		if ( str_ends_with( strtolower( $this->base_url ), '.json' ) ) {
			return $this->fetch_custom_snapshot_json( $this->base_url );
		}

		$stocks_data = $this->get_json( $this->base_url . '/api/v1/market/stocks?market=PSX' );
		if ( ! is_array( $stocks_data ) ) {
			throw new \RuntimeException( 'Unable to fetch PSX equities from OpenKhazana API.' );
		}

		$quotes = array();
		foreach ( $stocks_data as $row ) {
			if ( ! is_array( $row ) || empty( $row['symbol'] ) ) {
				continue;
			}
			$norm = $this->normalize_openkhazana_row( $row );
			if ( null !== $norm ) {
				$quotes[ $norm['symbol'] ] = $norm;
			}
		}

		if ( empty( $quotes ) ) {
			throw new \RuntimeException( 'OpenKhazana API returned zero PSX stock quotes.' );
		}

		$indices  = array();
		$overview = $this->get_json( $this->base_url . '/api/v1/market/overview' );
		if ( is_array( $overview ) && ! empty( $overview['indices'] ) && is_array( $overview['indices'] ) ) {
			foreach ( $overview['indices'] as $idx ) {
				if ( ! is_array( $idx ) || empty( $idx['symbol'] ) ) {
					continue;
				}
				if ( isset( $idx['asset_class'] ) && 'PSX_INDEX' !== $idx['asset_class'] ) {
					continue;
				}
				$sym = strtoupper( trim( (string) $idx['symbol'] ) );
				$px  = (float) ( $idx['last_price'] ?? 0 );
				$pc  = (float) ( $idx['prev_close'] ?? $px );
				if ( '' === $sym || $px <= 0.0 ) {
					continue;
				}
				$indices[ $sym ] = array(
					'symbol'     => $sym,
					'name'       => (string) ( $idx['name'] ?? PsxDpsParser::INDEX_LABELS[ $sym ] ?? $sym ),
					'price'      => $px,
					'high'       => $px,
					'low'        => $px,
					'ldcp'       => $pc,
					'change'     => round( $px - $pc, 2 ),
					'change_pct' => (float) ( $idx['change_pct'] ?? 0 ),
					'is_shariah' => ! empty( $idx['is_shariah_compliant'] ),
				);
			}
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
		if ( '' === $this->base_url || str_ends_with( strtolower( $this->base_url ), '.json' ) ) {
			return null;
		}

		$data = $this->get_json( $this->base_url . '/api/v1/market/stocks/' . rawurlencode( strtoupper( $symbol ) ) );
		if ( ! is_array( $data ) || empty( $data['asset'] ) || ! is_array( $data['asset'] ) ) {
			return null;
		}

		return $this->normalize_openkhazana_row( $data['asset'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
		if ( '' === $this->base_url || str_ends_with( strtolower( $this->base_url ), '.json' ) ) {
			return array();
		}

		$data = $this->get_json( $this->base_url . '/api/v1/market/stocks/' . rawurlencode( strtoupper( $symbol ) ) );
		if ( ! is_array( $data ) || empty( $data['price_bars'] ) || ! is_array( $data['price_bars'] ) ) {
			return array();
		}

		$limits = array(
			'1D' => 60,
			'1W' => 7,
			'1M' => 22,
			'3M' => 65,
			'6M' => 130,
			'1Y' => 250,
		);
		$limit  = $limits[ strtoupper( $range ) ] ?? 22;

		$points = array();
		foreach ( $data['price_bars'] as $bar ) {
			if ( ! is_array( $bar ) ) {
				continue;
			}
			$ts    = isset( $bar['bar_time'] ) ? strtotime( (string) $bar['bar_time'] ) : 0;
			$close = (float) ( $bar['close'] ?? 0 );
			if ( $ts && $close > 0.0 ) {
				$points[] = array(
					't'      => (int) $ts,
					'close'  => $close,
					'volume' => (int) ( $bar['volume'] ?? 0 ),
				);
			}
		}

		usort( $points, static fn( array $a, array $b ): int => $a['t'] <=> $b['t'] );

		return count( $points ) > $limit ? array_slice( $points, -$limit ) : $points;
	}

	/**
	 * Parse a custom pre-normalized JSON snapshot file `{ "quotes": {...}, "indices": {...} }`.
	 *
	 * @param string $url Full JSON URL.
	 * @return array<string, mixed>
	 */
	private function fetch_custom_snapshot_json( string $url ): array {
		$payload = $this->get_json( $url );
		if ( ! is_array( $payload ) || empty( $payload['quotes'] ) || ! is_array( $payload['quotes'] ) ) {
			throw new \RuntimeException( 'Custom JSON feed must return an object containing a non-empty "quotes" map.' );
		}

		$quotes = array();
		foreach ( $payload['quotes'] as $sym_key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$sym   = strtoupper( trim( (string) ( $row['symbol'] ?? $sym_key ) ) );
			$price = (float) ( $row['price'] ?? $row['last_price'] ?? 0 );
			if ( '' === $sym || $price <= 0.0 ) {
				continue;
			}
			$ldcp = (float) ( $row['ldcp'] ?? $row['prev_close'] ?? $price );
			$quotes[ $sym ] = array(
				'symbol'      => $sym,
				'name'        => (string) ( $row['name'] ?? $sym ),
				'sector'      => (string) ( $row['sector'] ?? 'PSX Listed' ),
				'asset_class' => (string) ( $row['asset_class'] ?? 'PSX_EQUITY' ),
				'is_kse100'   => ! empty( $row['is_kse100'] ),
				'is_kmi30'    => ! empty( $row['is_kmi30'] ),
				'is_shariah'  => ! empty( $row['is_shariah'] ),
				'ldcp'        => $ldcp,
				'open'        => (float) ( $row['open'] ?? $price ),
				'high'        => (float) ( $row['high'] ?? $price ),
				'low'         => (float) ( $row['low'] ?? $price ),
				'price'       => $price,
				'change'      => isset( $row['change'] ) ? (float) $row['change'] : round( $price - $ldcp, 2 ),
				'change_pct'  => (float) ( $row['change_pct'] ?? 0 ),
				'volume'      => max( 0, (int) ( $row['volume'] ?? 0 ) ),
			);
		}

		if ( empty( $quotes ) ) {
			throw new \RuntimeException( 'Custom JSON feed yielded zero valid PSX quotes.' );
		}

		$indices = array();
		if ( ! empty( $payload['indices'] ) && is_array( $payload['indices'] ) ) {
			foreach ( $payload['indices'] as $sym_key => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$sym   = strtoupper( trim( (string) ( $row['symbol'] ?? $sym_key ) ) );
				$price = (float) ( $row['price'] ?? $row['last_price'] ?? 0 );
				if ( '' === $sym || $price <= 0.0 ) {
					continue;
				}
				$ldcp = (float) ( $row['ldcp'] ?? $row['prev_close'] ?? $price );
				$indices[ $sym ] = array(
					'symbol'     => $sym,
					'name'       => (string) ( $row['name'] ?? PsxDpsParser::INDEX_LABELS[ $sym ] ?? $sym ),
					'price'      => $price,
					'high'       => (float) ( $row['high'] ?? $price ),
					'low'        => (float) ( $row['low'] ?? $price ),
					'ldcp'       => $ldcp,
					'change'     => isset( $row['change'] ) ? (float) $row['change'] : round( $price - $ldcp, 2 ),
					'change_pct' => (float) ( $row['change_pct'] ?? 0 ),
					'is_shariah' => ! empty( $row['is_shariah'] ),
				);
			}
		}

		return array(
			'quotes'     => $quotes,
			'indices'    => $indices,
			'fetched_at' => isset( $payload['fetched_at'] ) ? (int) $payload['fetched_at'] : time(),
			'source'     => $this->get_id(),
		);
	}

	/**
	 * Convert an OpenKhazana `PsxScreenerRowOut` / `AssetSummaryOut` dict to plugin quote format.
	 *
	 * @param array<string, mixed> $row OpenKhazana row.
	 * @return array<string, mixed>|null
	 */
	private function normalize_openkhazana_row( array $row ): ?array {
		$sym   = strtoupper( trim( (string) ( $row['symbol'] ?? '' ) ) );
		$price = (float) ( $row['last_price'] ?? 0 );
		if ( '' === $sym || $price <= 0.0 ) {
			return null;
		}
		$ldcp = (float) ( $row['prev_close'] ?? $price );

		return array(
			'symbol'      => $sym,
			'name'        => (string) ( $row['name'] ?? $sym ),
			'sector'      => (string) ( $row['sector_or_category'] ?? 'PSX Listed' ),
			'asset_class' => (string) ( $row['asset_class'] ?? 'PSX_EQUITY' ),
			'is_kse100'   => ! empty( $row['is_kse100'] ),
			'is_kmi30'    => ! empty( $row['is_kmi30'] ),
			'is_shariah'  => ! empty( $row['is_shariah_compliant'] ),
			'ldcp'        => $ldcp,
			'open'        => $price,
			'high'        => $price,
			'low'         => $price,
			'price'       => $price,
			'change'      => round( $price - $ldcp, 2 ),
			'change_pct'  => (float) ( $row['change_pct'] ?? 0 ),
			'volume'      => max( 0, (int) ( $row['volume'] ?? 0 ) ),
		);
	}

	/**
	 * Perform a safe JSON GET request via `wp_remote_get()`.
	 *
	 * @param string $url Target endpoint.
	 * @return mixed Decoded JSON or null.
	 */
	private function get_json( string $url ): mixed {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 2,
				'headers'     => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		return json_decode( (string) wp_remote_retrieve_body( $response ), true );
	}
}
