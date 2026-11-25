<?php
/**
 * Unit tests for CacheRepository (batch caching, stale-while-error fallback, never caching errors).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\CacheRepository;
use StockPricesForPSX\Providers\ProviderInterface;

final class CacheRepositoryTest extends TestCase {
	protected function setUp(): void {
		spfpsx_test_reset_state();
	}

	public function test_caches_snapshot_and_serves_stale_on_upstream_error(): void {
		$provider = new class() implements ProviderInterface {
			public int $calls   = 0;
			public bool $fail  = false;
			public function get_id(): string {
				return 'mock';
			}
			public function get_label(): string {
				return 'Mock';
			}
			public function fetch_market_snapshot(): array {
				++$this->calls;
				if ( $this->fail ) {
					throw new \RuntimeException( 'Upstream timeout' );
				}
				return array(
					'quotes'     => array(
						'FABL' => array(
							'symbol'     => 'FABL',
							'name'       => 'Faysal Bank Limited',
							'sector'     => 'Commercial Banks',
							'price'      => 93.64,
							'ldcp'       => 93.55,
							'open'       => 94.30,
							'high'       => 94.30,
							'low'        => 93.50,
							'change'     => 0.09,
							'change_pct' => 0.10,
							'volume'     => 122314,
							'is_shariah' => true,
							'is_kse100'  => true,
							'is_kmi30'   => false,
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
				return 'CUSTOM' === $symbol ? array( 'symbol' => 'CUSTOM', 'name' => 'Custom Co', 'price' => 42.0 ) : null;
			}
			public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
				return array(
					array( 't' => 1700000000, 'close' => 90.0, 'volume' => 100 ),
					array( 't' => 1700086400, 'close' => 93.64, 'volume' => 200 ),
				);
			}
		};

		$repo = new CacheRepository( $provider );

		// 1. Cold fetch hits provider once.
		$q1 = $repo->get_quote( 'fabl' );
		$this->assertNotNull( $q1 );
		$this->assertEqualsWithDelta( 93.64, $q1['price'], 0.001 );
		$this->assertFalse( $q1['is_stale'] );
		$this->assertSame( 1, $provider->calls );

		// 2. Warm read does NOT call provider again.
		$q2 = $repo->get_quote( 'FABL' );
		$this->assertSame( 1, $provider->calls );
		$this->assertEqualsWithDelta( 93.64, $q2['price'], 0.001 );

		// 3. Single-quote fallback works for symbol absent from snapshot.
		$custom = $repo->get_quote( 'CUSTOM' );
		$this->assertNotNull( $custom );
		$this->assertEqualsWithDelta( 42.0, $custom['price'], 0.001 );

		// 4. Expire transient & simulate upstream failure -> stale fallback is served and error is NOT cached.
		$repo->clear_all( false );
		$provider->fail = true;

		$q_stale = $repo->get_quote( 'FABL' );
		$this->assertNotNull( $q_stale );
		$this->assertTrue( $q_stale['is_stale'] );
		$this->assertEqualsWithDelta( 93.64, $q_stale['price'], 0.001 );

		$diag = $repo->get_diagnostics();
		$this->assertSame( 'error', $diag['last_status'] );
		$this->assertStringContainsString( 'Upstream timeout', $diag['last_error'] );
		$this->assertFalse( get_transient( CacheRepository::TRANSIENT_SNAPSHOT ), 'Errors must never be stored in the fresh transient.' );
	}
}
