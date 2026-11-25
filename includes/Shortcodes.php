<?php
/**
 * WordPress shortcodes registration, including v1.0 legacy alias.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcodes {
	private Renderer $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Register all public shortcodes.
	 */
	public function register(): void {
		add_shortcode( 'psx_price', array( $this, 'handle_price' ) );
		add_shortcode( 'psx_quote', array( $this, 'handle_quote' ) );
		add_shortcode( 'psx_ticker', array( $this, 'handle_ticker' ) );
		add_shortcode( 'psx_indices', array( $this, 'handle_indices' ) );

		// Backward-compatible v1.0 shortcode alias.
		add_shortcode( 'fetch_psx_stock_price_with_cache', array( $this, 'handle_legacy' ) );
	}

	/**
	 * `[psx_price symbol="FABL" show_symbol="no" show_currency="yes" show_change="yes" fallback="N/A" theme="auto"]`
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_price( mixed $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'symbol'        => (string) Settings::get( 'default_symbol', 'FABL' ),
				'show_symbol'   => 'no',
				'show_currency' => 'yes',
				'show_change'   => 'yes',
				'fallback'      => __( 'N/A', 'stock-prices-for-psx' ),
				'theme'         => '',
			),
			is_array( $atts ) ? $atts : array(),
			'psx_price'
		);

		return $this->renderer->render_inline_price( $parsed );
	}

	/**
	 * `[psx_quote symbol="MEBL" show_chart="yes" chart_range="1M" show_ohlcv="yes" show_badges="yes" theme="auto"]`
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_quote( mixed $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'symbol'      => (string) Settings::get( 'default_symbol', 'FABL' ),
				'show_chart'  => 'yes',
				'chart_range' => '1M',
				'show_ohlcv'  => 'yes',
				'show_badges' => 'yes',
				'theme'       => '',
			),
			is_array( $atts ) ? $atts : array(),
			'psx_quote'
		);

		return $this->renderer->render_quote_card( $parsed );
	}

	/**
	 * `[psx_ticker symbols="KSE100,KMI30,OGDC,MEBL,LUCK,SYS" preset="" limit="10" speed="32" pause_on_hover="yes" theme="auto"]`
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_ticker( mixed $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'symbols'        => '',
				'preset'         => '',
				'limit'          => 10,
				'speed'          => 32,
				'pause_on_hover' => 'yes',
				'theme'          => '',
			),
			is_array( $atts ) ? $atts : array(),
			'psx_ticker'
		);

		return $this->renderer->render_ticker_tape( $parsed );
	}

	/**
	 * `[psx_indices indices="KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR" layout="grid" show_status="yes" theme="auto"]`
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_indices( mixed $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'indices'     => 'KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR',
				'layout'      => 'grid',
				'show_status' => 'yes',
				'theme'       => '',
			),
			is_array( $atts ) ? $atts : array(),
			'psx_indices'
		);

		return $this->renderer->render_indices( $parsed );
	}

	/**
	 * Legacy v1.0 shortcode `[fetch_psx_stock_price_with_cache symbol="FABL"]`.
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_legacy( mixed $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'symbol' => (string) Settings::get( 'default_symbol', 'FABL' ),
			),
			is_array( $atts ) ? $atts : array(),
			'fetch_psx_stock_price_with_cache'
		);

		return $this->renderer->render_legacy_price( $parsed );
	}
}
