<?php
/**
 * Pure inline SVG sparkline and area chart generator (zero frontend JS).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SvgSparkline {
	/**
	 * Render a responsive inline SVG area sparkline from chronological price points.
	 *
	 * @param array<int, array{t: int, close: float, volume?: int}> $points Chronological price points.
	 * @param array<string, mixed>                                  $args   Optional width, height, symbol, range.
	 * @return string Safe SVG markup or empty string if fewer than 2 valid points.
	 */
	public static function render( array $points, array $args = array() ): string {
		$values = array();
		foreach ( $points as $pt ) {
			if ( isset( $pt['close'] ) && is_numeric( $pt['close'] ) && (float) $pt['close'] > 0.0 ) {
				$values[] = (float) $pt['close'];
			}
		}

		$count = count( $values );
		if ( $count < 2 ) {
			return '';
		}

		$width  = max( 120, min( 600, (int) ( $args['width'] ?? 280 ) ) );
		$height = max( 36, min( 200, (int) ( $args['height'] ?? 68 ) ) );
		$pad_x  = 4.0;
		$pad_y  = 6.0;
		$plot_w = $width - ( $pad_x * 2.0 );
		$plot_h = $height - ( $pad_y * 2.0 );

		$min_val = min( $values );
		$max_val = max( $values );
		$spread  = $max_val - $min_val;

		$first = $values[0];
		$last  = $values[ $count - 1 ];

		if ( $last > $first ) {
			$trend_class = 'spfpsx-spark--up';
		} elseif ( $last < $first ) {
			$trend_class = 'spfpsx-spark--down';
		} else {
			$trend_class = 'spfpsx-spark--flat';
		}

		$coords = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$x = $pad_x + ( ( $i / ( $count - 1 ) ) * $plot_w );
			if ( $spread > 0.0 ) {
				$norm = ( $values[ $i ] - $min_val ) / $spread;
				$y    = $pad_y + ( ( 1.0 - $norm ) * $plot_h );
			} else {
				$y = $pad_y + ( $plot_h / 2.0 );
			}
			$coords[] = array(
				'x' => round( $x, 2 ),
				'y' => round( $y, 2 ),
			);
		}

		$line_parts = array();
		foreach ( $coords as $c ) {
			$line_parts[] = $c['x'] . ',' . $c['y'];
		}
		$line_points = implode( ' ', $line_parts );

		$first_c     = $coords[0];
		$last_c      = $coords[ $count - 1 ];
		$baseline_y  = round( $height - $pad_y, 2 );
		$area_points = sprintf(
			'%s %s,%s %s,%s',
			$line_points,
			$last_c['x'],
			$baseline_y,
			$first_c['x'],
			$baseline_y
		);

		$symbol  = strtoupper( sanitize_text_field( (string) ( $args['symbol'] ?? '' ) ) );
		$range   = strtoupper( sanitize_text_field( (string) ( $args['range'] ?? '1M' ) ) );
		$grad_id = 'spfpsx-grad-' . substr( md5( $symbol . '|' . $range . '|' . $line_points ), 0, 10 );

		$aria_label = sprintf(
			/* translators: 1: stock symbol, 2: timeframe range, 3: starting price, 4: latest price */
			__( '%1$s %2$s price trend from %3$s to %4$s', 'stock-prices-for-psx' ),
			'' !== $symbol ? $symbol : 'PSX',
			$range,
			number_format( $first, 2 ),
			number_format( $last, 2 )
		);

		$mid_y = round( $pad_y + ( $plot_h / 2.0 ), 2 );

		$svg = sprintf(
			'<svg class="spfpsx-spark %1$s" viewBox="0 0 %2$d %3$d" preserveAspectRatio="none" role="img" aria-label="%4$s" focusable="false">'
			. '<defs>'
			. '<linearGradient id="%5$s" x1="0" y1="0" x2="0" y2="1">'
			. '<stop offset="0%%" class="spfpsx-spark__stop-top" />'
			. '<stop offset="100%%" class="spfpsx-spark__stop-bottom" />'
			. '</linearGradient>'
			. '</defs>'
			. '<line class="spfpsx-spark__guide" x1="%6$s" y1="%7$s" x2="%8$s" y2="%7$s" />'
			. '<polygon class="spfpsx-spark__area" points="%9$s" fill="url(#%5$s)" />'
			. '<polyline class="spfpsx-spark__line" points="%10$s" />'
			. '<circle class="spfpsx-spark__dot" cx="%11$s" cy="%12$s" r="2.75" />'
			. '</svg>',
			esc_attr( $trend_class ),
			$width,
			$height,
			esc_attr( $aria_label ),
			esc_attr( $grad_id ),
			esc_attr( (string) $pad_x ),
			esc_attr( (string) $mid_y ),
			esc_attr( (string) ( $width - $pad_x ) ),
			esc_attr( $area_points ),
			esc_attr( $line_points ),
			esc_attr( (string) $last_c['x'] ),
			esc_attr( (string) $last_c['y'] )
		);

		return $svg;
	}

	/**
	 * Return strict `wp_kses()` allowlist for inline sparkline SVG output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_svg_tags(): array {
		return array(
			'svg'            => array(
				'class'               => true,
				'viewbox'             => true,
				'preserveaspectratio' => true,
				'role'                => true,
				'aria-label'          => true,
				'focusable'           => true,
			),
			'defs'           => array(),
			'lineargradient' => array(
				'id' => true,
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'stop'           => array(
				'offset' => true,
				'class'  => true,
			),
			'line'           => array(
				'class' => true,
				'x1'    => true,
				'y1'    => true,
				'x2'    => true,
				'y2'    => true,
			),
			'polygon'        => array(
				'class'  => true,
				'points' => true,
				'fill'   => true,
			),
			'polyline'       => array(
				'class'  => true,
				'points' => true,
			),
			'circle'         => array(
				'class' => true,
				'cx'    => true,
				'cy'    => true,
				'r'     => true,
			),
		);
	}
}
