<?php
/**
 * PSX Data Portal (dps.psx.com.pk) HTTP provider built strictly on WordPress HTTP API.
 *
 * Uses the OpenKhazana-proven `window.__ps._k` -> `X-Req-Id` + session cookie handshake
 * to batch-fetch all ~500 equities and 18 indices cleanly via `wp_remote_get()`.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PsxDpsProvider implements ProviderInterface {
	private const BASE_URL   = 'https://dps.psx.com.pk';
	private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

	/**
	 * Timeframe to bar count mapping for EOD / intraday sparklines.
	 *
	 * @var array<string, int>
	 */
	private const RANGE_LIMITS = array(
		'1D' => 120,
		'1W' => 7,
		'1M' => 22,
		'3M' => 65,
		'6M' => 130,
		'1Y' => 250,
	);

	/**
	 * Cached session handshake for the current PHP request.
	 *
	 * @var array{token: string, cookies: array<int, mixed>}|null
	 */
	private ?array $handshake = null;

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'psx_dps';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return 'PSX Data Portal (dps.psx.com.pk)';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_market_snapshot(): array {
		$session = $this->get_handshake();

		// 1. Optional symbol metadata enrichment (/symbols).
		$symbol_meta = array();
		$sym_body    = $this->request( '/symbols', $session, true, 12 );
		if ( null !== $sym_body ) {
			$symbol_meta = PsxDpsParser::parse_symbols_json( $sym_body );
		}

		// 2. Primary batch table of all PSX listed equities & ETFs (/market-watch).
		$mw_body = $this->request( '/market-watch', $session, true, 20 );
		if ( null === $mw_body ) {
			throw new \RuntimeException( 'Failed to retrieve PSX DPS /market-watch feed.' );
		}

		$quotes = PsxDpsParser::parse_market_watch_html( $mw_body, $symbol_meta );
		if ( empty( $quotes ) ) {
			throw new \RuntimeException( 'PSX DPS /market-watch returned zero parseable stock rows.' );
		}

		// 3. Market indices table (/indices).
		$indices  = array();
		$idx_body = $this->request( '/indices', $session, false, 15 );
		if ( null !== $idx_body ) {
			$indices = PsxDpsParser::parse_indices_html( $idx_body );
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

		$html = $this->request( '/company/' . rawurlencode( $clean ), null, false, 12 );
		if ( null === $html ) {
			return null;
		}

		return PsxDpsParser::parse_company_html( $html, $clean );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
		$clean = strtoupper( trim( $symbol ) );
		if ( '' === $clean || 1 !== preg_match( '/^[A-Z0-9\-]{1,20}$/', $clean ) ) {
			return array();
		}

		$range_key = strtoupper( trim( $range ) );
		if ( ! isset( self::RANGE_LIMITS[ $range_key ] ) ) {
			$range_key = '1M';
		}

		$limit    = self::RANGE_LIMITS[ $range_key ];
		$endpoint = ( '1D' === $range_key ? '/timeseries/int/' : '/timeseries/eod/' ) . rawurlencode( $clean );

		$session = $this->get_handshake();
		$body    = $this->request( $endpoint, $session, true, 12 );
		if ( null === $body ) {
			return array();
		}

		return PsxDpsParser::parse_timeseries_json( $body, $limit );
	}

	/**
	 * Perform the PSX DPS homepage handshake to obtain cookies and the `window.__ps._k` token.
	 *
	 * @return array{token: string, cookies: array<int, mixed>}
	 */
	private function get_handshake(): array {
		if ( null !== $this->handshake ) {
			return $this->handshake;
		}

		$response = wp_remote_get(
			self::BASE_URL . '/',
			array(
				'timeout'     => 12,
				'redirection' => 3,
				'httpversion' => '1.1',
				'user-agent'  => self::USER_AGENT,
				'headers'     => array(
					'Accept'                    => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
					'Accept-Language'           => 'en-US,en;q=0.9',
					'Upgrade-Insecure-Requests' => '1',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( 'PSX DPS handshake error: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$raw_dis = wp_remote_retrieve_header( $response, 'x-dis-request-id' );
			$dis_id  = is_array( $raw_dis ) ? implode( ', ', array_map( 'strval', $raw_dis ) ) : (string) $raw_dis;
			$detail  = '' !== $dis_id ? ' (DOSarrest WAF edge block; X-DIS-Request-ID: ' . $dis_id . ')' : '';
			throw new \RuntimeException( 'PSX DPS handshake returned HTTP ' . $code . $detail . '.' );
		}

		$body    = (string) wp_remote_retrieve_body( $response );
		$cookies = wp_remote_retrieve_cookies( $response );
		$token   = PsxDpsParser::extract_request_token( $body );

		$this->handshake = array(
			'token'   => $token,
			'cookies' => is_array( $cookies ) ? $cookies : array(),
		);

		return $this->handshake;
	}

	/**
	 * Execute a GET request against PSX DPS via `wp_remote_get()`.
	 *
	 * @param string                                           $path    Relative endpoint path.
	 * @param array{token: string, cookies: array<int, mixed>}|null $session Optional handshake state.
	 * @param bool                                             $is_ajax Whether to include AJAX/token headers.
	 * @param int                                              $timeout Request timeout in seconds.
	 * @return string|null Response body or null on HTTP/network failure.
	 */
	private function request( string $path, ?array $session, bool $is_ajax, int $timeout = 15 ): ?string {
		$headers = array(
			'Accept'  => 'text/html,application/json,*/*;q=0.8',
			'Referer' => self::BASE_URL . '/',
		);

		if ( $is_ajax && null !== $session && '' !== $session['token'] ) {
			$headers['X-Req-Id']         = $session['token'];
			$headers['X-Requested-With'] = 'XMLHttpRequest';
		}

		$args = array(
			'timeout'     => $timeout,
			'redirection' => 3,
			'httpversion' => '1.1',
			'user-agent'  => self::USER_AGENT,
			'headers'     => $headers,
		);

		if ( null !== $session && ! empty( $session['cookies'] ) ) {
			$args['cookies'] = $session['cookies'];
		}

		$response = wp_remote_get( self::BASE_URL . $path, $args );
		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return null;
		}

		$body = (string) wp_remote_retrieve_body( $response );

		return '' !== $body ? $body : null;
	}
}
