<?php
/**
 * Unit tests for PSX Data Portal HTML & JSON parsers.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\Providers\PsxDpsParser;

final class PsxDpsParserTest extends TestCase {
	public function test_extract_request_token(): void {
		$html  = '<script>window.__ps = {"_k": "Rh10qDRpaVH2-h04lM0MjO2Fz9oWg2kZ1G4tL7CDeVY"};</script>';
		$token = PsxDpsParser::extract_request_token( $html );

		$this->assertSame( 'Rh10qDRpaVH2-h04lM0MjO2Fz9oWg2kZ1G4tL7CDeVY', $token );
		$this->assertSame( '', PsxDpsParser::extract_request_token( '<html><body>No token</body></html>' ) );
	}

	public function test_parse_number_handles_currency_commas_percents_and_negatives(): void {
		$this->assertEqualsWithDelta( 93.64, PsxDpsParser::parse_number( 'Rs.93.64' ), 0.0001 );
		$this->assertEqualsWithDelta( 1234.50, PsxDpsParser::parse_number( 'Rs. 1,234.50' ), 0.0001 );
		$this->assertEqualsWithDelta( 178121.25, PsxDpsParser::parse_number( '178,121.25' ), 0.0001 );
		$this->assertEqualsWithDelta( -10.02, PsxDpsParser::parse_number( '-10.02%' ), 0.0001 );
		$this->assertEqualsWithDelta( -42.5, PsxDpsParser::parse_number( '(42.50)' ), 0.0001 );
		$this->assertSame( 0.0, PsxDpsParser::parse_number( '--' ) );
		$this->assertSame( 0.0, PsxDpsParser::parse_number( 'N/A' ) );
	}

	public function test_parse_symbols_json_and_market_watch_html(): void {
		$symbols_json = json_encode(
			array(
				array(
					'symbol'     => 'MEBL',
					'name'       => 'Meezan Bank Limited',
					'sectorName' => 'COMMERCIAL BANKS',
					'isETF'      => false,
					'isDebt'     => false,
				),
				array(
					'symbol'     => 'MZNPETF',
					'name'       => 'Meezan Pakistan ETF',
					'sectorName' => 'EXCHANGE TRADED FUNDS',
					'isETF'      => true,
					'isDebt'     => false,
				),
				array(
					'symbol'     => 'AKBLTFC6',
					'name'       => 'Askari Bank(TFC6)',
					'sectorName' => 'BILLS AND BONDS',
					'isETF'      => false,
					'isDebt'     => true,
				),
			)
		);

		$meta = PsxDpsParser::parse_symbols_json( (string) $symbols_json );
		$this->assertArrayHasKey( 'MEBL', $meta );
		$this->assertSame( 'Commercial Banks', $meta['MEBL']['sector_name'] );
		$this->assertTrue( $meta['AKBLTFC6']['is_debt'] );

		$mw_html = <<<'HTML'
		<table>
			<thead>
				<tr><th>SYMBOL</th><th>SECTOR</th><th>LISTED IN</th><th>LDCP</th><th>OPEN</th><th>HIGH</th><th>LOW</th><th>CURRENT</th><th>CHANGE</th><th>CHANGE (%)</th><th>VOLUME</th></tr>
			</thead>
			<tbody>
				<tr>
					<td>MEBL</td><td>0807</td><td>ALLSHR,KSE100,KMI30,KMIALLSHR</td>
					<td>240.00</td><td>241.50</td><td>246.00</td><td>240.50</td><td>245.25</td><td>5.25</td><td>2.19%</td><td>4,520,100</td>
				</tr>
				<tr>
					<td>MZNPETF</td><td>0837</td><td>ALLSHR,KMIALLSHR</td>
					<td>16.10</td><td>16.20</td><td>16.50</td><td>16.05</td><td>16.35</td><td>0.25</td><td>1.55%</td><td>125,000</td>
				</tr>
				<tr>
					<td>AKBLTFC6</td><td>0838</td><td>ALLSHR</td>
					<td>100.00</td><td>100.00</td><td>100.00</td><td>100.00</td><td>100.00</td><td>0.00</td><td>0.00%</td><td>10</td>
				</tr>
			</tbody>
		</table>
		HTML;

		$quotes = PsxDpsParser::parse_market_watch_html( $mw_html, $meta );

		$this->assertArrayHasKey( 'MEBL', $quotes );
		$this->assertArrayHasKey( 'MZNPETF', $quotes );
		$this->assertArrayNotHasKey( 'AKBLTFC6', $quotes, 'Debt securities must be excluded.' );

		$mebl = $quotes['MEBL'];
		$this->assertSame( 'Meezan Bank Limited', $mebl['name'] );
		$this->assertSame( 'Commercial Banks', $mebl['sector'] );
		$this->assertSame( 'PSX_EQUITY', $mebl['asset_class'] );
		$this->assertTrue( $mebl['is_kse100'] );
		$this->assertTrue( $mebl['is_kmi30'] );
		$this->assertTrue( $mebl['is_shariah'] );
		$this->assertEqualsWithDelta( 245.25, $mebl['price'], 0.001 );
		$this->assertEqualsWithDelta( 2.19, $mebl['change_pct'], 0.001 );
		$this->assertSame( 4520100, $mebl['volume'] );

		$this->assertSame( 'PSX_ETF', $quotes['MZNPETF']['asset_class'] );
	}

	public function test_parse_indices_html(): void {
		$html = <<<'HTML'
		<table>
			<thead>
				<tr><th>Index</th><th>High</th><th>Low</th><th>Current</th><th>Change</th><th>% Change</th></tr>
			</thead>
			<tbody>
				<tr><td>KSE100</td><td>178,917.91</td><td>178,106.73</td><td>178,121.25</td><td>-421.03</td><td>-0.24%</td></tr>
				<tr><td>KMI30</td><td>258,200.00</td><td>256,900.00</td><td>257,356.09</td><td>-761.79</td><td>-0.30%</td></tr>
			</tbody>
		</table>
		HTML;

		$indices = PsxDpsParser::parse_indices_html( $html );

		$this->assertCount( 2, $indices );
		$this->assertEqualsWithDelta( 178121.25, $indices['KSE100']['price'], 0.001 );
		$this->assertEqualsWithDelta( -421.03, $indices['KSE100']['change'], 0.001 );
		$this->assertEqualsWithDelta( -0.24, $indices['KSE100']['change_pct'], 0.001 );
		$this->assertFalse( $indices['KSE100']['is_shariah'] );
		$this->assertTrue( $indices['KMI30']['is_shariah'] );
	}

	public function test_parse_company_html_handles_comma_prices_and_stats(): void {
		$html = <<<'HTML'
		<div class="quote__details">
			<div class="quote__name">Nestle Pakistan Limited</div>
			<div class="quote__sector">FOOD &amp; PERSONAL CARE PRODUCTS</div>
			<div class="quote__close">Rs.7,450.00</div>
			<div class="quote__change">+45.50 (0.61%)</div>
			<div class="stats_item"><div class="stats_label">Open</div><div class="stats_value">7,410.00</div></div>
			<div class="stats_item"><div class="stats_label">High</div><div class="stats_value">7,490.00</div></div>
			<div class="stats_item"><div class="stats_label">Low</div><div class="stats_value">7,400.00</div></div>
			<div class="stats_item"><div class="stats_label">Volume</div><div class="stats_value">1,250</div></div>
		</div>
		HTML;

		$quote = PsxDpsParser::parse_company_html( $html, 'nestle' );

		$this->assertNotNull( $quote );
		$this->assertSame( 'NESTLE', $quote['symbol'] );
		$this->assertSame( 'Nestle Pakistan Limited', $quote['name'] );
		$this->assertEqualsWithDelta( 7450.00, $quote['price'], 0.001 );
		$this->assertEqualsWithDelta( 45.50, $quote['change'], 0.001 );
		$this->assertEqualsWithDelta( 0.61, $quote['change_pct'], 0.001 );
		$this->assertSame( 1250, $quote['volume'] );
	}

	public function test_parse_timeseries_json_sorts_ascending_and_limits(): void {
		$json = json_encode(
			array(
				'status' => 1,
				'data'   => array(
					array( 1700000300, 95.0, 1000 ),
					array( 1700000100, 91.5, 500 ),
					array( 1700000400, 96.2, 2000 ),
					array( 1700000200, 93.0, 800 ),
				),
			)
		);

		$points = PsxDpsParser::parse_timeseries_json( (string) $json, 3 );

		$this->assertCount( 3, $points );
		$this->assertSame( 1700000200, $points[0]['t'] );
		$this->assertSame( 1700000300, $points[1]['t'] );
		$this->assertSame( 1700000400, $points[2]['t'] );
		$this->assertEqualsWithDelta( 96.2, $points[2]['close'], 0.001 );
	}
}
