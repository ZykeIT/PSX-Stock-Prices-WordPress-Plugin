<?php
/**
 * Unit tests for TradingView PSX Scanner parser, bundled constituent enrichment,
 * Auto-Fallback provider cooldown chain, and Quote Card Multi-Period Performance Strip.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\CacheRepository;
use StockPricesForPSX\Providers\FallbackProvider;
use StockPricesForPSX\Providers\ProviderInterface;
use StockPricesForPSX\Providers\PsxIndexMembership;
use StockPricesForPSX\Providers\TradingViewProvider;
use StockPricesForPSX\Renderer;

final class TradingViewAndFallbackTest extends TestCase {
	protected function setUp(): void {
		spfpsx_test_reset_state();
	}

	public function test_tradingview_equities_and_indices_parsers_with_membership_enrichment(): void {
		$eq_json = (string) json_encode(
			array(
				'totalCount' => 2,
				'data'       => array(
					array(
						's' => 'PSX:MEBL',
						'd' => array(
							'MEBL',
							'Meezan Bank Limited.',
							552.54,
							0.2085,
							1.15,
							551.39,
							554.0,
							550.5,
							337524,
							'Finance',
							-0.89,
							3.40,
							-3.37,
							12.72,
							33.27,
						),
					),
					array(
						's' => 'NASDAQ:AAPL',
						'd' => array( 'AAPL', 'Apple Inc', 200.0, 1.0, 2.0, 198.0, 201.0, 197.0, 1000000, 'Tech' ),
					),
				),
			)
		);

		$quotes = TradingViewProvider::parse_equities_json( $eq_json );
		$this->assertArrayHasKey( 'MEBL', $quotes );
		$this->assertArrayNotHasKey( 'AAPL', $quotes, 'Non-PSX tickers must be ignored.' );

		$mebl = $quotes['MEBL'];
		$this->assertSame( 'Meezan Bank Limited', $mebl['name'] );
		$this->assertEqualsWithDelta( 552.54, $mebl['price'], 0.001 );
		$this->assertEqualsWithDelta( 551.39, $mebl['ldcp'], 0.001 );
		$this->assertSame( 337524, $mebl['volume'] );
		$this->assertTrue( $mebl['is_kse100'] );
		$this->assertTrue( $mebl['is_kmi30'] );
		$this->assertTrue( $mebl['is_shariah'] );
		$this->assertEqualsWithDelta( 33.27, $mebl['perf']['1Y'], 0.01 );

		$idx_json = (string) json_encode(
			array(
				'totalCount' => 2,
				'data'       => array(
					array( 's' => 'PSX:KSE100', 'd' => array( 'KSE100', 'KSE 100 Index', 178121.2536, -0.2358, -421.0286, 178879.90, 178917.91, 178106.73 ) ),
					array( 's' => 'PSX:KMI30', 'd' => array( 'KMI30', 'KMI 30 Index', 257356.0962, -0.2951, -761.7914, 258522.97, 258553.16, 257245.26 ) ),
				),
			)
		);

		$indices = TradingViewProvider::parse_indices_json( $idx_json );
		$this->assertCount( 2, $indices );
		$this->assertEqualsWithDelta( 178121.25, $indices['KSE100']['price'], 0.01 );
		$this->assertFalse( $indices['KSE100']['is_shariah'] );
		$this->assertTrue( $indices['KMI30']['is_shariah'] );

		$this->assertCount( 100, PsxIndexMembership::KSE100 );
		$this->assertCount( 30, PsxIndexMembership::KMI30 );
	}

	public function test_fallback_provider_recovers_from_http_462_and_honors_cooldown(): void {
		$primary = new class() implements ProviderInterface {
			public int $calls = 0;
			public function get_id(): string {
				return 'psx_dps';
			}
			public function get_label(): string {
				return 'PSX DPS';
			}
			public function fetch_market_snapshot(): array {
				++$this->calls;
				throw new \RuntimeException( 'PSX DPS handshake returned HTTP 462 (DOSarrest WAF edge block).' );
			}
			public function fetch_single_quote( string $symbol ): ?array {
				return null;
			}
			public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
				return array();
			}
		};

		$fallback = new class() implements ProviderInterface {
			public int $calls = 0;
			public function get_id(): string {
				return 'tradingview';
			}
			public function get_label(): string {
				return 'TradingView';
			}
			public function fetch_market_snapshot(): array {
				++$this->calls;
				return array(
					'quotes'     => array(
						'MEBL' => array(
							'symbol'      => 'MEBL',
							'name'        => 'Meezan Bank Limited',
							'sector'      => 'Finance',
							'asset_class' => 'PSX_EQUITY',
							'is_kse100'   => true,
							'is_kmi30'    => true,
							'is_shariah'  => true,
							'price'       => 552.54,
							'ldcp'        => 551.39,
							'open'        => 551.39,
							'high'        => 554.0,
							'low'         => 550.5,
							'change'      => 1.15,
							'change_pct'  => 0.21,
							'volume'      => 337524,
							'perf'        => array(
								'1W' => -0.89,
								'1M' => 3.40,
								'3M' => -3.37,
								'6M' => 12.72,
								'1Y' => 33.27,
							),
						),
					),
					'indices'    => array(),
					'fetched_at' => 1764000000,
					'source'     => 'tradingview',
				);
			}
			public function fetch_single_quote( string $symbol ): ?array {
				return null;
			}
			public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
				return array();
			}
		};

		$auto = new FallbackProvider( $primary, $fallback );
		$repo = new CacheRepository( $auto );

		// 1. First snapshot tries DPS (fails 462), seamlessly falls back to TradingView, and records diagnostics.
		$snap1 = $repo->get_snapshot();
		$this->assertSame( 1, $primary->calls );
		$this->assertSame( 1, $fallback->calls );
		$this->assertSame( 'tradingview', $snap1['source'] );
		$this->assertStringContainsString( 'HTTP 462', (string) $snap1['fallback_reason'] );

		$diag = $repo->get_diagnostics();
		$this->assertSame( 'ok', $diag['last_status'] );
		$this->assertSame( 'tradingview', $diag['active_source'] );
		$this->assertSame( '', $diag['last_error'] );
		$this->assertStringContainsString( 'HTTP 462', (string) $diag['fallback_reason'] );

		// 2. Subsequent snapshot while in cooldown skips DPS completely (primary calls stays 1).
		delete_transient( CacheRepository::TRANSIENT_SNAPSHOT );
		$auto->fetch_market_snapshot();
		$this->assertSame( 1, $primary->calls, 'Primary DPS should be skipped during cooldown.' );
		$this->assertSame( 2, $fallback->calls );

		// 3. Renderer displays the Multi-Period Performance Strip when timeseries bars are unavailable.
		$renderer = new Renderer( $repo );
		$card     = $renderer->render_quote_card( array( 'symbol' => 'MEBL', 'show_chart' => 'yes' ) );
		$this->assertStringContainsString( 'spfpsx-card__perf', $card );
		$this->assertStringContainsString( '+33.27%', $card );
		$this->assertStringContainsString( 'Shariah', $card );
		$this->assertStringContainsString( 'KSE-100', $card );
	}
}
