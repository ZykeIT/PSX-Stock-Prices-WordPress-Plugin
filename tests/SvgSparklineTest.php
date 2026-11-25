<?php
/**
 * Unit tests for pure inline SVG sparkline rendering.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\SvgSparkline;

final class SvgSparklineTest extends TestCase {
	public function test_returns_empty_string_when_insufficient_points(): void {
		$this->assertSame( '', SvgSparkline::render( array() ) );
		$this->assertSame( '', SvgSparkline::render( array( array( 't' => 1, 'close' => 50.0 ) ) ) );
	}

	public function test_renders_upward_downward_and_flat_sparklines(): void {
		$up = SvgSparkline::render(
			array(
				array( 't' => 1, 'close' => 90.0 ),
				array( 't' => 2, 'close' => 92.5 ),
				array( 't' => 3, 'close' => 96.0 ),
			),
			array( 'symbol' => 'FABL', 'range' => '1M' )
		);

		$this->assertStringContainsString( '<svg ', $up );
		$this->assertStringContainsString( 'spfpsx-spark--up', $up );
		$this->assertStringContainsString( '<polyline ', $up );
		$this->assertStringContainsString( '<circle ', $up );

		$down = SvgSparkline::render(
			array(
				array( 't' => 1, 'close' => 100.0 ),
				array( 't' => 2, 'close' => 94.0 ),
			),
			array( 'symbol' => 'OGDC', 'range' => '1W' )
		);
		$this->assertStringContainsString( 'spfpsx-spark--down', $down );

		$flat = SvgSparkline::render(
			array(
				array( 't' => 1, 'close' => 50.0 ),
				array( 't' => 2, 'close' => 50.0 ),
				array( 't' => 3, 'close' => 50.0 ),
			)
		);
		$this->assertStringContainsString( 'spfpsx-spark--flat', $flat );
	}

	public function test_escapes_untrusted_symbol_in_aria_label(): void {
		$svg = SvgSparkline::render(
			array(
				array( 't' => 1, 'close' => 10.0 ),
				array( 't' => 2, 'close' => 12.0 ),
			),
			array( 'symbol' => '"><script>alert(1)</script>' )
		);

		$this->assertStringNotContainsString( '<script>', $svg );
	}
}
