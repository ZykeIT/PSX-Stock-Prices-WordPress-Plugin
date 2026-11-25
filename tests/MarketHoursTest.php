<?php
/**
 * Unit tests for PSX PKT trading hours and smart TTL calculations.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\MarketHours;

final class MarketHoursTest extends TestCase {
	public function test_monday_to_thursday_trading_window(): void {
		$tz = new DateTimeZone( 'Asia/Karachi' );

		$this->assertFalse( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-23 09:29:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-23 09:30:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-25 14:15:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-26 15:30:00', $tz ) ) );
		$this->assertFalse( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-26 15:31:00', $tz ) ) );
	}

	public function test_friday_split_session_and_jummah_break(): void {
		$tz = new DateTimeZone( 'Asia/Karachi' );

		// 2026-11-27 is a Friday.
		$this->assertFalse( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 09:14:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 09:15:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 12:00:00', $tz ) ) );

		$break_time = new DateTimeImmutable( '2026-11-27 13:15:00', $tz );
		$this->assertFalse( MarketHours::is_market_open( $break_time ) );
		$this->assertSame( 'friday_break', MarketHours::get_status( $break_time )['session'] );

		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 14:30:00', $tz ) ) );
		$this->assertTrue( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 16:30:00', $tz ) ) );
		$this->assertFalse( MarketHours::is_market_open( new DateTimeImmutable( '2026-11-27 16:31:00', $tz ) ) );
	}

	public function test_weekend_is_closed_and_ttl_adapts(): void {
		$tz       = new DateTimeZone( 'Asia/Karachi' );
		$saturday = new DateTimeImmutable( '2026-11-28 11:00:00', $tz );
		$monday   = new DateTimeImmutable( '2026-11-23 11:00:00', $tz );

		$this->assertFalse( MarketHours::is_market_open( $saturday ) );
		$this->assertSame( 'weekend', MarketHours::get_status( $saturday )['session'] );

		$this->assertSame( 900, MarketHours::get_recommended_ttl_seconds( 15, 360, $monday ) );
		$this->assertSame( 21600, MarketHours::get_recommended_ttl_seconds( 15, 360, $saturday ) );
	}
}
