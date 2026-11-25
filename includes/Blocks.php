<?php
/**
 * Native Gutenberg Block API v3 registration (zero-build server-rendered blocks).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blocks {
	private Renderer $renderer;
	private CacheRepository $cache;

	public function __construct( Renderer $renderer, CacheRepository $cache ) {
		$this->renderer = $renderer;
		$this->cache    = $cache;
	}

	/**
	 * Hook block registration on `init`.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register shared editor assets and all four Block API v3 blocks from block.json.
	 */
	public function register_blocks(): void {
		wp_register_style(
			'spfpsx-frontend',
			SPFPSX_URL . 'assets/css/frontend.css',
			array(),
			SPFPSX_VERSION
		);

		wp_register_script(
			'spfpsx-blocks-editor',
			SPFPSX_URL . 'assets/js/blocks-editor.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-components',
				'wp-block-editor',
				'wp-server-side-render',
				'wp-i18n',
			),
			SPFPSX_VERSION,
			true
		);

		wp_localize_script(
			'spfpsx-blocks-editor',
			'spfpsxEditorDefaults',
			array(
				'defaultSymbol' => (string) Settings::get( 'default_symbol', 'FABL' ),
				'defaultTheme'  => (string) Settings::get( 'default_theme', 'auto' ),
				'popularSymbols' => array( 'FABL', 'MEBL', 'OGDC', 'LUCK', 'SYS', 'HUBC', 'ENGRO', 'MCB', 'PPL', 'MARI', 'UBL', 'HBL' ),
			)
		);

		register_block_type(
			SPFPSX_DIR . 'blocks/price',
			array(
				'render_callback' => array( $this, 'render_price_block' ),
			)
		);

		register_block_type(
			SPFPSX_DIR . 'blocks/quote-card',
			array(
				'render_callback' => array( $this, 'render_quote_card_block' ),
			)
		);

		register_block_type(
			SPFPSX_DIR . 'blocks/ticker',
			array(
				'render_callback' => array( $this, 'render_ticker_block' ),
			)
		);

		register_block_type(
			SPFPSX_DIR . 'blocks/indices',
			array(
				'render_callback' => array( $this, 'render_indices_block' ),
			)
		);
	}

	/**
	 * Render callback for `stock-prices-for-psx/price`.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_price_block( mixed $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$wrapper    = get_block_wrapper_attributes( array( 'class' => 'spfpsx-block-wrap' ) );

		return '<div ' . $wrapper . '>' . $this->renderer->render_inline_price(
			array(
				'symbol'        => $attributes['symbol'] ?? Settings::get( 'default_symbol', 'FABL' ),
				'show_symbol'   => $attributes['showSymbol'] ?? true,
				'show_currency' => $attributes['showCurrency'] ?? true,
				'show_change'   => $attributes['showChange'] ?? true,
				'theme'         => $attributes['theme'] ?? 'auto',
			)
		) . '</div>';
	}

	/**
	 * Render callback for `stock-prices-for-psx/quote-card`.
	 *
	 * @param mixed $attributes Block attributes.
	 * @return string
	 */
	public function render_quote_card_block( mixed $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$wrapper    = get_block_wrapper_attributes( array( 'class' => 'spfpsx-block-wrap' ) );

		return '<div ' . $wrapper . '>' . $this->renderer->render_quote_card(
			array(
				'symbol'      => $attributes['symbol'] ?? Settings::get( 'default_symbol', 'FABL' ),
				'show_chart'  => $attributes['showChart'] ?? true,
				'chart_range' => $attributes['chartRange'] ?? '1M',
				'show_ohlcv'  => $attributes['showOhlcv'] ?? true,
				'show_badges' => $attributes['showBadges'] ?? true,
				'theme'       => $attributes['theme'] ?? 'auto',
			)
		) . '</div>';
	}

	/**
	 * Render callback for `stock-prices-for-psx/ticker`.
	 *
	 * @param mixed $attributes Block attributes.
	 * @return string
	 */
	public function render_ticker_block( mixed $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$wrapper    = get_block_wrapper_attributes( array( 'class' => 'spfpsx-block-wrap' ) );

		return '<div ' . $wrapper . '>' . $this->renderer->render_ticker_tape(
			array(
				'symbols'        => $attributes['symbols'] ?? '',
				'preset'         => $attributes['preset'] ?? '',
				'limit'          => $attributes['limit'] ?? 10,
				'speed'          => $attributes['speed'] ?? 32,
				'pause_on_hover' => $attributes['pauseOnHover'] ?? true,
				'theme'          => $attributes['theme'] ?? 'auto',
			)
		) . '</div>';
	}

	/**
	 * Render callback for `stock-prices-for-psx/indices`.
	 *
	 * @param mixed $attributes Block attributes.
	 * @return string
	 */
	public function render_indices_block( mixed $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$wrapper    = get_block_wrapper_attributes( array( 'class' => 'spfpsx-block-wrap' ) );

		return '<div ' . $wrapper . '>' . $this->renderer->render_indices(
			array(
				'indices'     => $attributes['indices'] ?? 'KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR',
				'layout'      => $attributes['layout'] ?? 'grid',
				'show_status' => $attributes['showStatus'] ?? true,
				'theme'       => $attributes['theme'] ?? 'auto',
			)
		) . '</div>';
	}
}
