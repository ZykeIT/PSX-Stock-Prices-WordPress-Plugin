<?php
/**
 * Shared escaped HTML renderer for all blocks and shortcodes.
 *
 * Conditionally enqueues scoped CSS only when rendered, and keeps frontend JS
 * at 0 KB unless the admin explicitly enables REST live refresh.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Renderer {
	private CacheRepository $cache;

	public function __construct( CacheRepository $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Render compact inline stock price (`[psx_price]` / `stock-prices-for-psx/price`).
	 *
	 * @param array<string, mixed> $args Display options.
	 * @return string Escaped HTML markup.
	 */
	public function render_inline_price( array $args ): string {
		$this->enqueue_assets();

		$symbol        = Settings::sanitize_symbol( (string) ( $args['symbol'] ?? Settings::get( 'default_symbol', 'FABL' ) ) );
		$show_symbol   = self::to_bool( $args['show_symbol'] ?? false );
		$show_currency = self::to_bool( $args['show_currency'] ?? true );
		$show_change   = self::to_bool( $args['show_change'] ?? true );
		$fallback      = sanitize_text_field( (string) ( $args['fallback'] ?? __( 'N/A', 'stock-prices-for-psx' ) ) );
		$theme         = self::resolve_theme( (string) ( $args['theme'] ?? '' ) );

		if ( '' === $symbol ) {
			return '<span class="spfpsx-inline spfpsx-inline--error">' . esc_html__( 'Invalid PSX symbol', 'stock-prices-for-psx' ) . '</span>';
		}

		$quote = $this->cache->get_quote( $symbol );
		if ( null === $quote ) {
			return '<span class="spfpsx-inline spfpsx-inline--empty spfpsx-theme-' . esc_attr( $theme ) . '">' . esc_html( $fallback ) . '</span>';
		}

		$price      = (float) $quote['price'];
		$change     = (float) ( $quote['change'] ?? 0.0 );
		$change_pct = (float) ( $quote['change_pct'] ?? 0.0 );
		$dir_class  = self::direction_class( $change, $change_pct );

		$live_attrs = Settings::get( 'enable_live_refresh', false )
			? ' data-spfpsx-live="inline" data-symbol="' . esc_attr( $symbol ) . '" data-show-currency="' . ( $show_currency ? '1' : '0' ) . '"'
			: '';

		$out = '<span class="spfpsx-inline spfpsx-theme-' . esc_attr( $theme ) . '"' . $live_attrs . '>';

		if ( $show_symbol ) {
			$out .= '<span class="spfpsx-inline__symbol">' . esc_html( $symbol ) . '</span> ';
		}

		$out .= '<span class="spfpsx-inline__price" data-spfpsx-field="price">' . esc_html( self::format_price( $price, $show_currency ) ) . '</span>';

		if ( $show_change ) {
			$out .= ' <span class="spfpsx-inline__change ' . esc_attr( $dir_class ) . '" data-spfpsx-field="change_pct">'
				. esc_html( self::format_arrow( $change, $change_pct ) . ' ' . self::format_signed_pct( $change_pct ) )
				. '</span>';
		}

		$out .= '</span>';

		return $out;
	}

	/**
	 * Backward-compatible renderer for v1.0 shortcode `[fetch_psx_stock_price_with_cache]`.
	 *
	 * @param array<string, mixed> $args Shortcode attributes.
	 * @return string Escaped HTML markup.
	 */
	public function render_legacy_price( array $args ): string {
		$this->enqueue_assets();

		$symbol = Settings::sanitize_symbol( (string) ( $args['symbol'] ?? Settings::get( 'default_symbol', 'FABL' ) ) );
		if ( '' === $symbol ) {
			return '<div class="spfpsx-legacy">' . esc_html__( 'Invalid stock symbol', 'stock-prices-for-psx' ) . '</div>';
		}

		$quote = $this->cache->get_quote( $symbol );
		if ( null === $quote ) {
			return '<div class="spfpsx-legacy">' . esc_html__( 'Price temporarily unavailable', 'stock-prices-for-psx' ) . '</div>';
		}

		$price_str = self::format_price( (float) $quote['price'], true );

		return sprintf(
			'<div class="spfpsx-legacy">%s</div>',
			sprintf(
				/* translators: 1: stock symbol wrapped in strong, 2: formatted stock price wrapped in strong */
				wp_kses(
					__( 'The stock price of %1$s is: %2$s', 'stock-prices-for-psx' ),
					array( 'strong' => array() )
				),
				'<strong>' . esc_html( $symbol ) . '</strong>',
				'<strong>' . esc_html( $price_str ) . '</strong>'
			)
		);
	}

	/**
	 * Render rich responsive stock quote card (`[psx_quote]` / `stock-prices-for-psx/quote-card`).
	 *
	 * @param array<string, mixed> $args Display options.
	 * @return string Escaped HTML markup.
	 */
	public function render_quote_card( array $args ): string {
		$this->enqueue_assets();

		$symbol      = Settings::sanitize_symbol( (string) ( $args['symbol'] ?? Settings::get( 'default_symbol', 'FABL' ) ) );
		$show_chart  = self::to_bool( $args['show_chart'] ?? true );
		$chart_range = strtoupper( sanitize_text_field( (string) ( $args['chart_range'] ?? '1M' ) ) );
		if ( ! in_array( $chart_range, array( '1D', '1W', '1M', '3M', '6M', '1Y' ), true ) ) {
			$chart_range = '1M';
		}
		$show_ohlcv  = self::to_bool( $args['show_ohlcv'] ?? true );
		$show_badges = self::to_bool( $args['show_badges'] ?? true );
		$theme       = self::resolve_theme( (string) ( $args['theme'] ?? '' ) );

		if ( '' === $symbol ) {
			return '<div class="spfpsx-card spfpsx-card--error spfpsx-theme-' . esc_attr( $theme ) . '">'
				. esc_html__( 'Please provide a valid PSX stock symbol (e.g., FABL, MEBL, OGDC).', 'stock-prices-for-psx' )
				. '</div>';
		}

		$quote = $this->cache->get_quote( $symbol );
		if ( null === $quote ) {
			return '<div class="spfpsx-card spfpsx-card--empty spfpsx-theme-' . esc_attr( $theme ) . '">'
				. esc_html(
					sprintf(
						/* translators: %s: stock ticker symbol */
						__( 'Quote for %s is temporarily unavailable.', 'stock-prices-for-psx' ),
						$symbol
					)
				)
				. '</div>';
		}

		$price      = (float) $quote['price'];
		$ldcp       = (float) ( $quote['ldcp'] ?? $price );
		$open       = (float) ( $quote['open'] ?? $price );
		$high       = (float) ( $quote['high'] ?? $price );
		$low        = (float) ( $quote['low'] ?? $price );
		$change     = (float) ( $quote['change'] ?? 0.0 );
		$change_pct = (float) ( $quote['change_pct'] ?? 0.0 );
		$volume     = (int) ( $quote['volume'] ?? 0 );
		$dir_class  = self::direction_class( $change, $change_pct );

		$live_attrs = Settings::get( 'enable_live_refresh', false )
			? ' data-spfpsx-live="card" data-symbol="' . esc_attr( $symbol ) . '"'
			: '';

		$html = '<div class="spfpsx-card spfpsx-theme-' . esc_attr( $theme ) . '"' . $live_attrs . '>';

		// Header: symbol, name, sector, badges.
		$html .= '<div class="spfpsx-card__header">';
		$html .= '<div class="spfpsx-card__identity">';
		$html .= '<div class="spfpsx-card__symbol-row">';
		$html .= '<span class="spfpsx-card__symbol">' . esc_html( $symbol ) . '</span>';

		if ( $show_badges ) {
			if ( ! empty( $quote['is_shariah'] ) ) {
				$html .= '<span class="spfpsx-badge spfpsx-badge--shariah">' . esc_html__( 'Shariah', 'stock-prices-for-psx' ) . '</span>';
			}
			if ( ! empty( $quote['is_kse100'] ) ) {
				$html .= '<span class="spfpsx-badge spfpsx-badge--index">KSE-100</span>';
			}
			if ( ! empty( $quote['is_kmi30'] ) ) {
				$html .= '<span class="spfpsx-badge spfpsx-badge--index">KMI-30</span>';
			}
			if ( 'PSX_ETF' === ( $quote['asset_class'] ?? '' ) ) {
				$html .= '<span class="spfpsx-badge spfpsx-badge--etf">ETF</span>';
			}
		}

		$html .= '</div>';
		$html .= '<div class="spfpsx-card__name">' . esc_html( (string) ( $quote['name'] ?? $symbol ) ) . '</div>';
		if ( ! empty( $quote['sector'] ) ) {
			$html .= '<div class="spfpsx-card__sector">' . esc_html( (string) $quote['sector'] ) . '</div>';
		}
		$html .= '</div>';

		// Price & Change block.
		$html .= '<div class="spfpsx-card__price-box">';
		$html .= '<div class="spfpsx-card__price" data-spfpsx-field="price">' . esc_html( self::format_price( $price, true ) ) . '</div>';
		$html .= '<div class="spfpsx-card__change ' . esc_attr( $dir_class ) . '" data-spfpsx-field="change_full">'
			. esc_html(
				self::format_arrow( $change, $change_pct ) . ' '
				. self::format_signed_number( $change ) . ' ('
				. self::format_signed_pct( $change_pct ) . ')'
			)
			. '</div>';
		$html .= '</div>';
		$html .= '</div>';

		// Pure inline SVG Sparkline, gracefully falling back to Multi-Period Performance Strip on cloud fallback.
		if ( $show_chart ) {
			$points = $this->cache->get_timeseries( $symbol, $chart_range );
			$svg    = SvgSparkline::render(
				$points,
				array(
					'symbol' => $symbol,
					'range'  => $chart_range,
					'width'  => 320,
					'height' => 72,
				)
			);

			if ( '' !== $svg ) {
				$closes  = array_column( $points, 'close' );
				$min_px  = min( $closes );
				$max_px  = max( $closes );
				$html   .= '<div class="spfpsx-card__chart">';
				$html   .= '<div class="spfpsx-card__chart-meta">';
				$html   .= '<span class="spfpsx-card__chart-range">' . esc_html( $chart_range ) . '</span>';
				$html   .= '<span class="spfpsx-card__chart-bounds">'
					. esc_html( self::format_price( (float) $min_px, false ) . ' – ' . self::format_price( (float) $max_px, false ) )
					. '</span>';
				$html   .= '</div>';
				$html   .= wp_kses( $svg, SvgSparkline::allowed_svg_tags() );
				$html   .= '</div>';
			} elseif ( ! empty( $quote['perf'] ) && is_array( $quote['perf'] ) ) {
				$html .= '<div class="spfpsx-card__perf" aria-label="' . esc_attr__( 'Multi-period price performance', 'stock-prices-for-psx' ) . '">';
				foreach ( array( '1W', '1M', '3M', '6M', '1Y' ) as $horizon ) {
					if ( ! isset( $quote['perf'][ $horizon ] ) || ! is_numeric( $quote['perf'][ $horizon ] ) ) {
						continue;
					}
					$val = (float) $quote['perf'][ $horizon ];
					$cls = self::direction_class( $val, $val );
					$html .= '<div class="spfpsx-perf-item">'
						. '<span class="spfpsx-perf-item__lbl">' . esc_html( $horizon ) . '</span>'
						. '<span class="spfpsx-perf-item__val ' . esc_attr( $cls ) . '">' . esc_html( self::format_signed_pct( $val ) ) . '</span>'
						. '</div>';
				}
				$html .= '</div>';
			}
		}

		// OHLCV & Day Range Bar.
		if ( $show_ohlcv ) {
			$range_pct = 50.0;
			if ( $high > $low ) {
				$range_pct = max( 0.0, min( 100.0, ( ( $price - $low ) / ( $high - $low ) ) * 100.0 ) );
			}

			$html .= '<div class="spfpsx-card__range">';
			$html .= '<div class="spfpsx-card__range-labels">'
				. '<span>' . esc_html__( 'Day Low', 'stock-prices-for-psx' ) . ': <strong>' . esc_html( self::format_price( $low, false ) ) . '</strong></span>'
				. '<span>' . esc_html__( 'Day High', 'stock-prices-for-psx' ) . ': <strong>' . esc_html( self::format_price( $high, false ) ) . '</strong></span>'
				. '</div>';
			$html .= '<div class="spfpsx-range-bar" aria-hidden="true">'
				. '<span class="spfpsx-range-bar__fill" style="width:' . esc_attr( (string) round( $range_pct, 1 ) ) . '%;"></span>'
				. '<span class="spfpsx-range-bar__dot" style="left:' . esc_attr( (string) round( $range_pct, 1 ) ) . '%;"></span>'
				. '</div>';
			$html .= '</div>';

			$html .= '<dl class="spfpsx-card__stats">';
			$html .= '<div><dt>' . esc_html__( 'Open', 'stock-prices-for-psx' ) . '</dt><dd>' . esc_html( self::format_price( $open, false ) ) . '</dd></div>';
			$html .= '<div><dt>' . esc_html__( 'Prev Close', 'stock-prices-for-psx' ) . '</dt><dd>' . esc_html( self::format_price( $ldcp, false ) ) . '</dd></div>';
			$html .= '<div><dt>' . esc_html__( 'Volume', 'stock-prices-for-psx' ) . '</dt><dd>' . esc_html( self::format_volume( $volume ) ) . '</dd></div>';
			$html .= '</dl>';
		}

		// Subtle attribution & timestamp footer.
		if ( Settings::get( 'show_attribution', true ) ) {
			$html .= $this->render_footer( (int) ( $quote['fetched_at'] ?? 0 ), ! empty( $quote['is_stale'] ) );
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Render pure-CSS scrolling market ticker tape (`[psx_ticker]` / `stock-prices-for-psx/ticker`).
	 *
	 * @param array<string, mixed> $args Display options.
	 * @return string Escaped HTML markup.
	 */
	public function render_ticker_tape( array $args ): string {
		$this->enqueue_assets();

		$symbols_raw    = sanitize_text_field( (string) ( $args['symbols'] ?? '' ) );
		$preset         = sanitize_key( (string) ( $args['preset'] ?? '' ) );
		$limit          = max( 3, min( 25, (int) ( $args['limit'] ?? 10 ) ) );
		$speed          = max( 10, min( 120, (int) ( $args['speed'] ?? 32 ) ) );
		$pause_on_hover = self::to_bool( $args['pause_on_hover'] ?? true );
		$theme          = self::resolve_theme( (string) ( $args['theme'] ?? '' ) );

		$items = array();
		if ( '' !== $preset ) {
			$items = $this->cache->get_preset_ticker_items( $preset, $limit );
		} else {
			if ( '' === $symbols_raw ) {
				$symbols_raw = 'KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB';
			}
			$parts = array_slice( array_filter( array_map( 'trim', explode( ',', $symbols_raw ) ) ), 0, 25 );
			foreach ( $parts as $sym ) {
				$resolved = $this->cache->get_ticker_item( $sym );
				if ( null !== $resolved ) {
					$items[] = $resolved;
				}
			}
		}

		if ( empty( $items ) ) {
			return '<div class="spfpsx-ticker spfpsx-ticker--empty spfpsx-theme-' . esc_attr( $theme ) . '">'
				. esc_html__( 'PSX ticker data is temporarily unavailable.', 'stock-prices-for-psx' )
				. '</div>';
		}

		$track_items = '';
		foreach ( $items as $item ) {
			$sym        = (string) $item['symbol'];
			$is_index   = ! empty( $item['is_index'] );
			$price      = (float) $item['price'];
			$change     = (float) ( $item['change'] ?? 0.0 );
			$change_pct = (float) ( $item['change_pct'] ?? 0.0 );
			$dir_class  = self::direction_class( $change, $change_pct );

			$price_text = $is_index
				? number_format( $price, 2 )
				: self::format_price( $price, true );

			$track_items .= '<span class="spfpsx-ticker__item" data-symbol="' . esc_attr( $sym ) . '">'
				. '<span class="spfpsx-ticker__sym">' . esc_html( $sym ) . '</span>'
				. '<span class="spfpsx-ticker__price">' . esc_html( $price_text ) . '</span>'
				. '<span class="spfpsx-ticker__chg ' . esc_attr( $dir_class ) . '">'
				. esc_html( self::format_arrow( $change, $change_pct ) . ' ' . self::format_signed_pct( $change_pct ) )
				. '</span>'
				. '</span>';
		}

		$pause_class = $pause_on_hover ? ' spfpsx-ticker--pausable' : '';

		$html  = '<div class="spfpsx-ticker spfpsx-theme-' . esc_attr( $theme ) . esc_attr( $pause_class ) . '" role="region" aria-label="' . esc_attr__( 'Pakistan Stock Exchange Market Ticker', 'stock-prices-for-psx' ) . '" style="--spfpsx-ticker-speed:' . esc_attr( (string) $speed ) . 's;">';
		$html .= '<div class="spfpsx-ticker__viewport">';
		$html .= '<div class="spfpsx-ticker__track">' . $track_items . '</div>';
		$html .= '<div class="spfpsx-ticker__track" aria-hidden="true">' . $track_items . '</div>';
		$html .= '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render site-wide Top Bar Rolling Ticker ribbon.
	 *
	 * @param array<string, mixed> $args Display options (symbols, preset, limit, speed, position, label, theme).
	 * @return string Escaped HTML markup or empty string if no data available.
	 */
	public function render_topbar_ticker( array $args ): string {
		$this->enqueue_assets();

		$symbols_raw = sanitize_text_field( (string) ( $args['symbols'] ?? '' ) );
		$preset      = sanitize_key( (string) ( $args['preset'] ?? '' ) );
		$limit       = max( 3, min( 25, (int) ( $args['limit'] ?? 12 ) ) );
		$speed       = max( 10, min( 120, (int) ( $args['speed'] ?? 34 ) ) );
		$position    = sanitize_key( (string) ( $args['position'] ?? 'sticky' ) );
		$label       = trim( sanitize_text_field( (string) ( $args['label'] ?? 'PSX' ) ) );
		$theme       = self::resolve_theme( (string) ( $args['theme'] ?? 'dark' ) );

		if ( ! in_array( $position, array( 'sticky', 'static' ), true ) ) {
			$position = 'sticky';
		}

		$items = array();
		if ( '' !== $preset ) {
			$items = $this->cache->get_preset_ticker_items( $preset, $limit );
		} else {
			if ( '' === $symbols_raw ) {
				$symbols_raw = 'KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB';
			}
			$parts = array_slice( array_filter( array_map( 'trim', explode( ',', $symbols_raw ) ) ), 0, 25 );
			foreach ( $parts as $sym ) {
				$resolved = $this->cache->get_ticker_item( $sym );
				if ( null !== $resolved ) {
					$items[] = $resolved;
				}
			}
		}

		if ( empty( $items ) ) {
			return '';
		}

		$track_items = '';
		foreach ( $items as $item ) {
			$sym        = (string) $item['symbol'];
			$is_index   = ! empty( $item['is_index'] );
			$price      = (float) $item['price'];
			$change     = (float) ( $item['change'] ?? 0.0 );
			$change_pct = (float) ( $item['change_pct'] ?? 0.0 );
			$dir_class  = self::direction_class( $change, $change_pct );
			$price_text = $is_index ? number_format( $price, 2 ) : self::format_price( $price, true );

			$track_items .= '<span class="spfpsx-ticker__item" data-symbol="' . esc_attr( $sym ) . '">'
				. '<span class="spfpsx-ticker__sym">' . esc_html( $sym ) . '</span>'
				. '<span class="spfpsx-ticker__price">' . esc_html( $price_text ) . '</span>'
				. '<span class="spfpsx-ticker__chg ' . esc_attr( $dir_class ) . '">'
				. esc_html( self::format_arrow( $change, $change_pct ) . ' ' . self::format_signed_pct( $change_pct ) )
				. '</span>'
				. '</span>';
		}

		$status    = MarketHours::get_status();
		$dot_class = $status['is_open'] ? 'spfpsx-dot--open' : 'spfpsx-dot--closed';

		$html  = '<div class="spfpsx-topbar spfpsx-topbar--' . esc_attr( $position ) . ' spfpsx-theme-' . esc_attr( $theme ) . ' spfpsx-ticker--pausable" role="region" aria-label="' . esc_attr__( 'PSX Live Market Top Bar', 'stock-prices-for-psx' ) . '" style="--spfpsx-ticker-speed:' . esc_attr( (string) $speed ) . 's;">';
		if ( '' !== $label ) {
			$html .= '<div class="spfpsx-topbar__brand">'
				. '<span class="spfpsx-dot ' . esc_attr( $dot_class ) . '" aria-hidden="true"></span>'
				. '<span class="spfpsx-topbar__label">' . esc_html( $label ) . '</span>'
				. '</div>';
		}
		$html .= '<div class="spfpsx-topbar__scroller">';
		$html .= '<div class="spfpsx-ticker__viewport">';
		$html .= '<div class="spfpsx-ticker__track">' . $track_items . '</div>';
		$html .= '<div class="spfpsx-ticker__track" aria-hidden="true">' . $track_items . '</div>';
		$html .= '</div>';
		$html .= '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render PSX market indices widget (`[psx_indices]` / `stock-prices-for-psx/indices`).
	 *
	 * @param array<string, mixed> $args Display options.
	 * @return string Escaped HTML markup.
	 */
	public function render_indices( array $args ): string {
		$this->enqueue_assets();

		$indices_raw = sanitize_text_field( (string) ( $args['indices'] ?? 'KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR' ) );
		$layout      = sanitize_key( (string) ( $args['layout'] ?? 'grid' ) );
		if ( ! in_array( $layout, array( 'grid', 'strip' ), true ) ) {
			$layout = 'grid';
		}
		$show_status = self::to_bool( $args['show_status'] ?? true );
		$theme       = self::resolve_theme( (string) ( $args['theme'] ?? '' ) );

		$symbols = array_values( array_filter( array_map( 'trim', explode( ',', $indices_raw ) ) ) );
		$rows    = $this->cache->get_indices( $symbols );

		if ( empty( $rows ) ) {
			return '<div class="spfpsx-indices spfpsx-indices--empty spfpsx-theme-' . esc_attr( $theme ) . '">'
				. esc_html__( 'PSX market indices are temporarily unavailable.', 'stock-prices-for-psx' )
				. '</div>';
		}

		$status     = MarketHours::get_status();
		$fetched_at = (int) ( $rows[0]['fetched_at'] ?? 0 );
		$is_stale   = ! empty( $rows[0]['is_stale'] );

		$html = '<div class="spfpsx-indices spfpsx-indices--' . esc_attr( $layout ) . ' spfpsx-theme-' . esc_attr( $theme ) . '">';

		if ( $show_status ) {
			$dot_class   = $status['is_open'] ? 'spfpsx-dot--open' : 'spfpsx-dot--closed';
			$status_text = $status['is_open']
				? __( 'PSX Market Open', 'stock-prices-for-psx' )
				: __( 'PSX Market Closed', 'stock-prices-for-psx' );

			$html .= '<div class="spfpsx-indices__topbar">';
			$html .= '<span class="spfpsx-status-pill"><span class="spfpsx-dot ' . esc_attr( $dot_class ) . '"></span>' . esc_html( $status_text ) . '</span>';
			$html .= '<span class="spfpsx-indices__clock">' . esc_html( $status['pkt_time'] ) . '</span>';
			$html .= '</div>';
		}

		$html .= '<div class="spfpsx-indices__list">';
		foreach ( $rows as $row ) {
			$sym        = (string) $row['symbol'];
			$name       = (string) ( $row['name'] ?? $sym );
			$price      = (float) $row['price'];
			$high       = (float) ( $row['high'] ?? $price );
			$low        = (float) ( $row['low'] ?? $price );
			$change     = (float) ( $row['change'] ?? 0.0 );
			$change_pct = (float) ( $row['change_pct'] ?? 0.0 );
			$dir_class  = self::direction_class( $change, $change_pct );

			$live_attrs = Settings::get( 'enable_live_refresh', false )
				? ' data-spfpsx-live="index" data-symbol="' . esc_attr( $sym ) . '"'
				: '';

			$html .= '<div class="spfpsx-index-card"' . $live_attrs . '>';
			$html .= '<div class="spfpsx-index-card__head">';
			$html .= '<span class="spfpsx-index-card__sym">' . esc_html( $sym ) . '</span>';
			if ( ! empty( $row['is_shariah'] ) ) {
				$html .= '<span class="spfpsx-badge spfpsx-badge--shariah">' . esc_html__( 'Islamic', 'stock-prices-for-psx' ) . '</span>';
			}
			$html .= '</div>';
			$html .= '<div class="spfpsx-index-card__name">' . esc_html( $name ) . '</div>';
			$html .= '<div class="spfpsx-index-card__val" data-spfpsx-field="price">' . esc_html( number_format( $price, 2 ) ) . '</div>';
			$html .= '<div class="spfpsx-index-card__chg ' . esc_attr( $dir_class ) . '" data-spfpsx-field="change_full">'
				. esc_html(
					self::format_arrow( $change, $change_pct ) . ' '
					. self::format_signed_number( $change ) . ' ('
					. self::format_signed_pct( $change_pct ) . ')'
				)
				. '</div>';

			if ( 'grid' === $layout ) {
				$html .= '<div class="spfpsx-index-card__hl">'
					. esc_html( 'L: ' . number_format( $low, 2 ) . ' · H: ' . number_format( $high, 2 ) )
					. '</div>';
			}

			$html .= '</div>';
		}
		$html .= '</div>';

		if ( Settings::get( 'show_attribution', true ) ) {
			$html .= $this->render_footer( $fetched_at, $is_stale );
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Render subtle attribution & PKT last-updated footer.
	 *
	 * @param int  $fetched_at Unix timestamp of cached data.
	 * @param bool $is_stale   Whether stale fallback snapshot is being served.
	 * @return string
	 */
	private function render_footer( int $fetched_at, bool $is_stale ): string {
		$attribution = trim( (string) Settings::get( 'attribution_text', 'Delayed market data · PSX DPS' ) );
		$parts       = array();

		if ( '' !== $attribution ) {
			$parts[] = $attribution;
		}

		if ( $fetched_at > 0 ) {
			$pkt = MarketHours::to_pkt( ( new \DateTimeImmutable( '@' . $fetched_at ) ) );
			$parts[] = sprintf(
				/* translators: %s: formatted date/time in PKT */
				__( 'Updated %s', 'stock-prices-for-psx' ),
				$pkt->format( 'M j, H:i' ) . ' PKT'
			);
		}

		if ( $is_stale ) {
			$parts[] = __( 'Cached fallback', 'stock-prices-for-psx' );
		}

		if ( empty( $parts ) ) {
			return '';
		}

		return '<div class="spfpsx-footer">' . esc_html( implode( ' · ', $parts ) ) . '</div>';
	}

	/**
	 * Conditionally enqueue scoped stylesheet (and opt-in JS only when enabled).
	 */
	private function enqueue_assets(): void {
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'spfpsx-frontend' );
		}

		if ( Settings::get( 'enable_live_refresh', false ) && function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'spfpsx-live-refresh' );
		}
	}

	/**
	 * Format a numeric stock price with optional currency prefix.
	 *
	 * @param float $price         Numeric price.
	 * @param bool  $with_currency Include configured currency label.
	 * @return string
	 */
	public static function format_price( float $price, bool $with_currency = true ): string {
		$decimals  = max( 0, min( 4, (int) Settings::get( 'decimals', 2 ) ) );
		$formatted = number_format( $price, $decimals );

		if ( ! $with_currency ) {
			return $formatted;
		}

		$currency = (string) Settings::get( 'currency_label', 'Rs.' );

		return $currency . ' ' . $formatted;
	}

	/**
	 * Format volume concisely (e.g., 123.42M, 45.2K, 850).
	 *
	 * @param int $volume Share volume.
	 * @return string
	 */
	public static function format_volume( int $volume ): string {
		if ( $volume >= 1000000 ) {
			return number_format( $volume / 1000000, 2 ) . 'M';
		}
		if ( $volume >= 1000 ) {
			return number_format( $volume / 1000, 1 ) . 'K';
		}

		return number_format( $volume );
	}

	/**
	 * Format signed number (+1.25 / -0.50 / 0.00).
	 *
	 * @param float $value Numeric delta.
	 * @return string
	 */
	public static function format_signed_number( float $value ): string {
		$decimals = max( 0, min( 4, (int) Settings::get( 'decimals', 2 ) ) );
		$prefix   = $value > 0.0 ? '+' : '';

		return $prefix . number_format( $value, $decimals );
	}

	/**
	 * Format signed percentage (+1.63% / -0.24% / 0.00%).
	 *
	 * @param float $pct Percentage value.
	 * @return string
	 */
	public static function format_signed_pct( float $pct ): string {
		$prefix = $pct > 0.0 ? '+' : '';

		return $prefix . number_format( $pct, 2 ) . '%';
	}

	/**
	 * Directional arrow glyph.
	 *
	 * @param float $change     Absolute change.
	 * @param float $change_pct Percentage change.
	 * @return string
	 */
	public static function format_arrow( float $change, float $change_pct ): string {
		if ( $change > 0.0 || $change_pct > 0.0 ) {
			return '▲';
		}
		if ( $change < 0.0 || $change_pct < 0.0 ) {
			return '▼';
		}

		return '•';
	}

	/**
	 * Return directional semantic CSS class.
	 *
	 * @param float $change     Absolute change.
	 * @param float $change_pct Percentage change.
	 * @return string
	 */
	public static function direction_class( float $change, float $change_pct ): string {
		if ( $change > 0.0 || $change_pct > 0.0 ) {
			return 'spfpsx-is-up';
		}
		if ( $change < 0.0 || $change_pct < 0.0 ) {
			return 'spfpsx-is-down';
		}

		return 'spfpsx-is-flat';
	}

	/**
	 * Resolve effective theme token (`auto`, `light`, `dark`).
	 *
	 * @param string $requested Requested theme override.
	 * @return string
	 */
	private static function resolve_theme( string $requested ): string {
		$theme = sanitize_key( $requested );
		if ( in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
			return $theme;
		}

		$default = (string) Settings::get( 'default_theme', 'auto' );

		return in_array( $default, array( 'auto', 'light', 'dark' ), true ) ? $default : 'auto';
	}

	/**
	 * Coerce shortcode/block boolean values flexibly (`yes`, `true`, `1`, bool).
	 *
	 * @param mixed $val Raw attribute value.
	 * @return bool
	 */
	public static function to_bool( mixed $val ): bool {
		if ( is_bool( $val ) ) {
			return $val;
		}
		if ( is_numeric( $val ) ) {
			return (int) $val > 0;
		}

		return in_array( strtolower( trim( (string) $val ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
