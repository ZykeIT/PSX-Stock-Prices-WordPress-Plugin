<?php
/**
 * Pakistan Stock Exchange (PSX) trading hours calculator in PKT (Asia/Karachi, UTC+5).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MarketHours {
	private const TIMEZONE_NAME = 'Asia/Karachi';

	/**
	 * Determine whether PSX regular equity trading is currently open.
	 *
	 * Official PSX trading sessions (PKT):
	 * - Monday–Thursday: 09:30–15:30
	 * - Friday:          09:15–12:00 (Morning) and 14:30–16:30 (Afternoon)
	 * - Saturday–Sunday: Closed
	 *
	 * @param \DateTimeImmutable|null $now Optional timestamp for deterministic testing.
	 * @return bool
	 */
	public static function is_market_open( ?\DateTimeImmutable $now = null ): bool {
		$pkt     = self::to_pkt( $now );
		$weekday = (int) $pkt->format( 'N' ); // 1 (Mon) .. 7 (Sun).

		if ( $weekday >= 6 ) {
			return false;
		}

		$minutes = ( (int) $pkt->format( 'H' ) * 60 ) + (int) $pkt->format( 'i' );

		if ( 5 === $weekday ) {
			// Friday split session: 09:15–12:00 (555–720) & 14:30–16:30 (870–990).
			return ( $minutes >= 555 && $minutes <= 720 ) || ( $minutes >= 870 && $minutes <= 990 );
		}

		// Monday–Thursday: 09:30–15:30 (570–930).
		return $minutes >= 570 && $minutes <= 930;
	}

	/**
	 * Return structured market session status for display and diagnostics.
	 *
	 * @param \DateTimeImmutable|null $now Optional timestamp.
	 * @return array{is_open: bool, session: string, pkt_time: string}
	 */
	public static function get_status( ?\DateTimeImmutable $now = null ): array {
		$pkt     = self::to_pkt( $now );
		$weekday = (int) $pkt->format( 'N' );
		$minutes = ( (int) $pkt->format( 'H' ) * 60 ) + (int) $pkt->format( 'i' );
		$is_open = self::is_market_open( $pkt );

		if ( $is_open ) {
			$session = 'open';
		} elseif ( 5 === $weekday && $minutes > 720 && $minutes < 870 ) {
			$session = 'friday_break';
		} elseif ( $weekday >= 6 ) {
			$session = 'weekend';
		} else {
			$session = 'closed';
		}

		return array(
			'is_open'  => $is_open,
			'session'  => $session,
			'pkt_time' => $pkt->format( 'Y-m-d H:i' ) . ' PKT',
		);
	}

	/**
	 * Compute smart cache TTL in seconds based on whether PSX is open.
	 *
	 * @param int                     $open_minutes   TTL during trading hours (minutes).
	 * @param int                     $closed_minutes TTL outside trading hours (minutes).
	 * @param \DateTimeImmutable|null $now            Optional timestamp.
	 * @return int TTL in seconds.
	 */
	public static function get_recommended_ttl_seconds(
		int $open_minutes = 15,
		int $closed_minutes = 360,
		?\DateTimeImmutable $now = null
	): int {
		$open_minutes   = max( 5, min( 60, $open_minutes ) );
		$closed_minutes = max( 60, min( 1440, $closed_minutes ) );

		return self::is_market_open( $now ) ? $open_minutes * 60 : $closed_minutes * 60;
	}

	/**
	 * Convert a timestamp to PKT (Asia/Karachi).
	 *
	 * @param \DateTimeImmutable|null $now Optional timestamp.
	 * @return \DateTimeImmutable
	 */
	public static function to_pkt( ?\DateTimeImmutable $now = null ): \DateTimeImmutable {
		$tz = new \DateTimeZone( self::TIMEZONE_NAME );
		if ( null === $now ) {
			return new \DateTimeImmutable( 'now', $tz );
		}

		return $now->setTimezone( $tz );
	}
}
