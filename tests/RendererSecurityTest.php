<?php
/**
 * Security, escaping, legacy shortcode, and settings sanitization tests.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\CacheRepository;
use StockPricesForPSX\Providers\ProviderInterface;
use StockPricesForPSX\Renderer;
use StockPricesForPSX\Settings;
use StockPricesForPSX\Shortcodes;

final class RendererSecurityTest extends TestCase {
	protected function setUp(): void {
		spfpsx_test_reset_state();
	}

	public function test_renderer_escapes_untrusted_inputs_and_supports_legacy_shortcode(): void {
		$provider = new class() implements ProviderInterface {
			public function get_id(): string {
				return 'mock';
			}
			public function get_label(): string {
				return 'Mock';
			}
			public function fetch_market_snapshot(): array {
				return array(
					'quotes'     => array(
						'MEBL' => array(
							'symbol'      => 'MEBL',
							'name'        => 'Meezan <script>alert("xss")</script> Bank',
							'sector'      => 'Commercial Banks',
							'asset_class' => 'PSX_EQUITY',
							'is_shariah'  => true,
							'is_kse100'   => true,
							'is_kmi30'    => true,
							'price'       => 245.50,
							'ldcp'        => 240.00,
							'open'        => 241.00,
							'high'        => 247.00,
							'low'         => 240.50,
							'change'      => 5.50,
							'change_pct'  => 2.29,
							'volume'      => 3250000,
						),
					),
					'indices'    => array(
						'KSE100' => array(
							'symbol'     => 'KSE100',
							'name'       => 'KSE-100 Index',
							'price'      => 178121.25,
							'high'       => 178917.91,
							'low'        => 178106.73,
							'change'     => -421.03,
							'change_pct' => -0.24,
							'is_shariah' => false,
						),
					),
					'fetched_at' => 1764000000,
					'source'     => 'mock',
				);
			}
			public function fetch_single_quote( string $symbol ): ?array {
				return null;
			}
			public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
				return array(
					array( 't' => 1700000000, 'close' => 235.0, 'volume' => 1000 ),
					array( 't' => 1700086400, 'close' => 245.5, 'volume' => 2000 ),
				);
			}
		};

		$renderer   = new Renderer( new CacheRepository( $provider ) );
		$shortcodes = new Shortcodes( $renderer );

		// Rich quote card escapes upstream script tags and renders badges + SVG sparkline.
		$card = $shortcodes->handle_quote( array( 'symbol' => 'MEBL', 'show_chart' => 'yes' ) );
		$this->assertStringNotContainsString( '<script>', $card );
		$this->assertStringContainsString( 'Shariah', $card );
		$this->assertStringContainsString( 'KSE-100', $card );
		$this->assertStringContainsString( 'KMI-30', $card );
		$this->assertStringContainsString( '<svg ', $card );
		$this->assertStringContainsString( 'Rs. 245.50', $card );

		// Malicious symbol in inline price is rejected cleanly.
		$bad = $shortcodes->handle_price( array( 'symbol' => '<img src=x onerror=alert(1)>' ) );
		$this->assertStringNotContainsString( '<img', $bad );
		$this->assertStringContainsString( 'Invalid PSX symbol', $bad );

		// Backward-compatible v1.0 legacy shortcode works & escapes output.
		$legacy = $shortcodes->handle_legacy( array( 'symbol' => 'MEBL' ) );
		$this->assertStringContainsString( '<strong>MEBL</strong>', $legacy );
		$this->assertStringContainsString( '<strong>Rs. 245.50</strong>', $legacy );

		// Ticker tape mixes index and equity smoothly.
		$ticker = $shortcodes->handle_ticker( array( 'symbols' => 'KSE100,MEBL' ) );
		$this->assertStringContainsString( 'KSE100', $ticker );
		$this->assertStringContainsString( '178,121.25', $ticker );
		$this->assertStringContainsString( 'MEBL', $ticker );

		// Indices widget renders KSE100.
		$indices = $shortcodes->handle_indices( array( 'indices' => 'KSE100' ) );
		$this->assertStringContainsString( 'KSE-100 Index', $indices );
		$this->assertStringContainsString( '178,121.25', $indices );
	}

	public function test_settings_sanitize_blocks_unsafe_urls_and_clamps_ranges(): void {
		$sanitized = Settings::sanitize(
			array(
				'provider'              => 'openkhazana',
				'custom_api_url'        => 'javascript:alert(1)',
				'cache_ttl_open'        => 1,
				'cache_ttl_closed'      => 99999,
				'live_refresh_interval' => 5,
				'decimals'              => 99,
				'default_theme'         => 'evil',
				'default_symbol'        => '<script>bad</script>',
			)
		);

		$this->assertSame( '', $sanitized['custom_api_url'] );
		$this->assertSame( 5, $sanitized['cache_ttl_open'] );
		$this->assertSame( 1440, $sanitized['cache_ttl_closed'] );
		$this->assertSame( 30, $sanitized['live_refresh_interval'] );
		$this->assertSame( 4, $sanitized['decimals'] );
		$this->assertSame( 'auto', $sanitized['default_theme'] );
		$this->assertSame( 'FABL', $sanitized['default_symbol'] );

		$valid_https = Settings::sanitize( array( 'custom_api_url' => 'https://openkhazana.example.com/' ) );
		$this->assertSame( 'https://openkhazana.example.com', $valid_https['custom_api_url'] );

		$rejected_http = Settings::sanitize( array( 'custom_api_url' => 'http://remote.example.com' ) );
		$this->assertSame( '', $rejected_http['custom_api_url'], 'Remote plain HTTP must be rejected.' );

		$allowed_local = Settings::sanitize( array( 'custom_api_url' => 'http://127.0.0.1:8000/' ) );
		$this->assertSame( 'http://127.0.0.1:8000', $allowed_local['custom_api_url'] );
	}
}
