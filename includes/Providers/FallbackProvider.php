<?php
/**
 * Auto-Fallback provider: PSX DPS primary -> TradingView PSX Scanner cloud fallback.
 *
 * When a WordPress hosting server's datacenter IP is blocked by PSX DPS's DOSarrest WAF
 * (e.g. HTTP 462), enters a 6-hour cooldown and seamlessly serves exact PSX prices & indices
 * from TradingView without wasting seconds retrying a blocked endpoint on every request.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FallbackProvider implements ProviderInterface {
	public const COOLDOWN_TRANSIENT = 'spfpsx_dps_cooldown';
	private const COOLDOWN_SECONDS  = 21600; // 6 hours.

	private ProviderInterface $primary;
	private ProviderInterface $fallback;

	public function __construct( ProviderInterface $primary, ProviderInterface $fallback ) {
		$this->primary  = $primary;
		$this->fallback = $fallback;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'auto';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return 'Auto (PSX DPS + TradingView Cloud Fallback)';
	}

	/**
	 * Clear the primary-provider cooldown so the next refresh re-tests PSX DPS.
	 */
	public static function clear_cooldown(): void {
		delete_transient( self::COOLDOWN_TRANSIENT );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_market_snapshot(): array {
		$cooldown_reason = get_transient( self::COOLDOWN_TRANSIENT );

		if ( false === $cooldown_reason ) {
			try {
				$snapshot                    = $this->primary->fetch_market_snapshot();
				$snapshot['source']          = $this->primary->get_id();
				$snapshot['fallback_reason'] = '';
				return $snapshot;
			} catch ( \Throwable $primary_err ) {
				$reason = sanitize_text_field( $primary_err->getMessage() );
				set_transient( self::COOLDOWN_TRANSIENT, $reason, self::COOLDOWN_SECONDS );
				$cooldown_reason = $reason;
			}
		}

		$snapshot                    = $this->fallback->fetch_market_snapshot();
		$snapshot['source']          = $this->fallback->get_id();
		$snapshot['fallback_reason'] = is_string( $cooldown_reason ) ? $cooldown_reason : 'Primary provider unavailable.';

		return $snapshot;
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_single_quote( string $symbol ): ?array {
		if ( false === get_transient( self::COOLDOWN_TRANSIENT ) ) {
			try {
				$quote = $this->primary->fetch_single_quote( $symbol );
				if ( null !== $quote ) {
					return $quote;
				}
			} catch ( \Throwable $e ) {
				set_transient( self::COOLDOWN_TRANSIENT, sanitize_text_field( $e->getMessage() ), self::COOLDOWN_SECONDS );
			}
		}

		return $this->fallback->fetch_single_quote( $symbol );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
		if ( false !== get_transient( self::COOLDOWN_TRANSIENT ) ) {
			return $this->fallback->fetch_timeseries( $symbol, $range );
		}

		try {
			$points = $this->primary->fetch_timeseries( $symbol, $range );
			if ( ! empty( $points ) ) {
				return $points;
			}
		} catch ( \Throwable $e ) {
			set_transient( self::COOLDOWN_TRANSIENT, sanitize_text_field( $e->getMessage() ), self::COOLDOWN_SECONDS );
		}

		return $this->fallback->fetch_timeseries( $symbol, $range );
	}
}
