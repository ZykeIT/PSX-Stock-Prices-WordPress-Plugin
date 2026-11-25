<?php
/**
 * Read-only REST API endpoints for optional live client-side refresh on page-cached sites.
 *
 * Serves strictly from the smart batch cache (never triggers unthrottled per-symbol scraping).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RestApi {
	public const NAMESPACE_SLUG = 'stock-prices-for-psx/v1';

	private CacheRepository $cache;

	public function __construct( CacheRepository $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Hook REST route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register public read-only quote and index endpoints.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE_SLUG,
			'/quotes',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_quotes' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'symbols' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static fn( mixed $v ): bool => is_string( $v ) && '' !== trim( $v ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_SLUG,
			'/indices',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_indices' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'symbols' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Handle `GET /wp-json/stock-prices-for-psx/v1/quotes?symbols=FABL,MEBL`.
	 *
	 * @param \WP_REST_Request $request REST request object.
	 * @return \WP_REST_Response
	 */
	public function get_quotes( \WP_REST_Request $request ): \WP_REST_Response {
		$raw     = (string) $request->get_param( 'symbols' );
		$symbols = array_slice( array_unique( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) ), 0, 25 );

		$snapshot = $this->cache->get_snapshot();
		$all_q    = is_array( $snapshot['quotes'] ?? null ) ? $snapshot['quotes'] : array();
		$all_i    = is_array( $snapshot['indices'] ?? null ) ? $snapshot['indices'] : array();

		$quotes  = array();
		$indices = array();

		foreach ( $symbols as $raw_sym ) {
			$sym = Settings::sanitize_symbol( $raw_sym );
			if ( '' === $sym ) {
				continue;
			}
			if ( isset( $all_q[ $sym ] ) ) {
				$quotes[ $sym ] = $this->slim_quote_payload( $all_q[ $sym ] );
			} elseif ( isset( $all_i[ $sym ] ) ) {
				$indices[ $sym ] = $this->slim_quote_payload( $all_i[ $sym ] );
			}
		}

		$response = new \WP_REST_Response(
			array(
				'quotes'     => $quotes,
				'indices'    => $indices,
				'fetched_at' => (int) ( $snapshot['fetched_at'] ?? 0 ),
				'market'     => MarketHours::get_status(),
			),
			200
		);
		$response->header( 'Cache-Control', 'public, max-age=30' );

		return $response;
	}

	/**
	 * Handle `GET /wp-json/stock-prices-for-psx/v1/indices`.
	 *
	 * @param \WP_REST_Request $request REST request object.
	 * @return \WP_REST_Response
	 */
	public function get_indices( \WP_REST_Request $request ): \WP_REST_Response {
		$raw     = (string) $request->get_param( 'symbols' );
		$symbols = array_slice( array_unique( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) ), 0, 20 );
		$rows    = $this->cache->get_indices( $symbols );

		$indexed = array();
		foreach ( $rows as $row ) {
			$indexed[ $row['symbol'] ] = $this->slim_quote_payload( $row );
		}

		$response = new \WP_REST_Response(
			array(
				'indices' => $indexed,
				'market'  => MarketHours::get_status(),
			),
			200
		);
		$response->header( 'Cache-Control', 'public, max-age=30' );

		return $response;
	}

	/**
	 * Return minimal numeric quote payload for bandwidth-friendly refreshes.
	 *
	 * @param array<string, mixed> $row Normalized quote or index row.
	 * @return array<string, mixed>
	 */
	private function slim_quote_payload( array $row ): array {
		return array(
			'symbol'     => (string) ( $row['symbol'] ?? '' ),
			'price'      => (float) ( $row['price'] ?? 0.0 ),
			'change'     => (float) ( $row['change'] ?? 0.0 ),
			'change_pct' => (float) ( $row['change_pct'] ?? 0.0 ),
			'high'       => (float) ( $row['high'] ?? 0.0 ),
			'low'        => (float) ( $row['low'] ?? 0.0 ),
			'volume'     => (int) ( $row['volume'] ?? 0 ),
		);
	}
}
