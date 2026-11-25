<?php
/**
 * Plugin settings schema, defaults, and strict sanitization.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {
	public const OPTION_KEY = 'spfpsx_settings';

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'provider'              => 'auto',
			'custom_api_url'        => '',
			'cache_ttl_open'        => 15,
			'cache_ttl_closed'      => 360,
			'enable_cron'           => true,
			'enable_live_refresh'   => false,
			'live_refresh_interval' => 60,
			'currency_label'        => 'Rs.',
			'decimals'              => 2,
			'default_theme'         => 'auto',
			'default_symbol'        => 'FABL',
			'show_attribution'      => true,
			'attribution_text'      => 'Delayed PSX market data',
			'topbar_enabled'        => false,
			'topbar_scope'          => 'all',
			'topbar_position'       => 'sticky',
			'topbar_label'          => 'PSX',
			'topbar_preset'         => '',
			'topbar_symbols'        => 'KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB',
			'topbar_speed'          => 34,
			'topbar_theme'          => 'dark',
		);
	}

	/**
	 * Seed default options on plugin activation.
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', 'no' );
		}
	}

	/**
	 * Return all merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Return a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( string $key, mixed $default = null ): mixed {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}

		return $default;
	}

	/**
	 * Sanitize settings submitted via the WordPress Settings API.
	 *
	 * @param mixed $raw Raw user input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $raw ): array {
		$defaults = self::defaults();
		$input    = is_array( $raw ) ? $raw : array();

		$provider = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : $defaults['provider'];
		if ( ! in_array( $provider, array( 'auto', 'psx_dps', 'tradingview', 'openkhazana' ), true ) ) {
			$provider = 'auto';
		}

		$custom_api_url = '';
		if ( ! empty( $input['custom_api_url'] ) && is_string( $input['custom_api_url'] ) ) {
			$candidate = esc_url_raw( trim( $input['custom_api_url'] ), array( 'https', 'http' ) );
			if ( '' !== $candidate ) {
				$scheme = (string) wp_parse_url( $candidate, PHP_URL_SCHEME );
				$host   = strtolower( (string) wp_parse_url( $candidate, PHP_URL_HOST ) );
				// Allow HTTPS anywhere, or HTTP only on loopback for local development.
				if ( 'https' === $scheme || in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
					$custom_api_url = untrailingslashit( $candidate );
				}
			}
		}

		$cache_ttl_open = isset( $input['cache_ttl_open'] ) ? (int) $input['cache_ttl_open'] : (int) $defaults['cache_ttl_open'];
		$cache_ttl_open = max( 5, min( 60, $cache_ttl_open ) );

		$cache_ttl_closed = isset( $input['cache_ttl_closed'] ) ? (int) $input['cache_ttl_closed'] : (int) $defaults['cache_ttl_closed'];
		$cache_ttl_closed = max( 60, min( 1440, $cache_ttl_closed ) );

		$live_refresh_interval = isset( $input['live_refresh_interval'] ) ? (int) $input['live_refresh_interval'] : (int) $defaults['live_refresh_interval'];
		$live_refresh_interval = max( 30, min( 300, $live_refresh_interval ) );

		$currency_label = isset( $input['currency_label'] ) ? sanitize_text_field( (string) $input['currency_label'] ) : (string) $defaults['currency_label'];
		if ( ! in_array( $currency_label, array( 'Rs.', 'PKR', 'Rs' ), true ) ) {
			$currency_label = 'Rs.';
		}

		$decimals = isset( $input['decimals'] ) ? (int) $input['decimals'] : (int) $defaults['decimals'];
		$decimals = max( 0, min( 4, $decimals ) );

		$default_theme = isset( $input['default_theme'] ) ? sanitize_key( (string) $input['default_theme'] ) : (string) $defaults['default_theme'];
		if ( ! in_array( $default_theme, array( 'auto', 'light', 'dark' ), true ) ) {
			$default_theme = 'auto';
		}

		$default_symbol = self::sanitize_symbol( (string) ( $input['default_symbol'] ?? $defaults['default_symbol'] ) );
		if ( '' === $default_symbol ) {
			$default_symbol = 'FABL';
		}

		$attribution_text = isset( $input['attribution_text'] )
			? sanitize_text_field( substr( (string) $input['attribution_text'], 0, 120 ) )
			: (string) $defaults['attribution_text'];

		$topbar_scope = isset( $input['topbar_scope'] ) ? sanitize_key( (string) $input['topbar_scope'] ) : (string) $defaults['topbar_scope'];
		if ( ! in_array( $topbar_scope, array( 'all', 'front_page', 'singular' ), true ) ) {
			$topbar_scope = 'all';
		}

		$topbar_position = isset( $input['topbar_position'] ) ? sanitize_key( (string) $input['topbar_position'] ) : (string) $defaults['topbar_position'];
		if ( ! in_array( $topbar_position, array( 'sticky', 'static' ), true ) ) {
			$topbar_position = 'sticky';
		}

		$topbar_label = isset( $input['topbar_label'] )
			? sanitize_text_field( substr( (string) $input['topbar_label'], 0, 24 ) )
			: (string) $defaults['topbar_label'];

		$topbar_preset = isset( $input['topbar_preset'] ) ? sanitize_key( (string) $input['topbar_preset'] ) : '';
		if ( ! in_array( $topbar_preset, array( '', 'top_volume', 'kse100_movers', 'kmi30' ), true ) ) {
			$topbar_preset = '';
		}

		$topbar_symbols_raw = isset( $input['topbar_symbols'] )
			? sanitize_text_field( (string) $input['topbar_symbols'] )
			: (string) $defaults['topbar_symbols'];
		$clean_syms         = array();
		foreach ( array_slice( explode( ',', $topbar_symbols_raw ), 0, 25 ) as $raw_sym ) {
			$norm = self::sanitize_symbol( $raw_sym );
			if ( '' !== $norm ) {
				$clean_syms[] = $norm;
			}
		}
		$topbar_symbols = ! empty( $clean_syms ) ? implode( ',', array_unique( $clean_syms ) ) : (string) $defaults['topbar_symbols'];

		$topbar_speed = isset( $input['topbar_speed'] ) ? (int) $input['topbar_speed'] : (int) $defaults['topbar_speed'];
		$topbar_speed = max( 10, min( 120, $topbar_speed ) );

		$topbar_theme = isset( $input['topbar_theme'] ) ? sanitize_key( (string) $input['topbar_theme'] ) : (string) $defaults['topbar_theme'];
		if ( ! in_array( $topbar_theme, array( 'dark', 'light', 'auto' ), true ) ) {
			$topbar_theme = 'dark';
		}

		return array(
			'provider'              => $provider,
			'custom_api_url'        => $custom_api_url,
			'cache_ttl_open'        => $cache_ttl_open,
			'cache_ttl_closed'      => $cache_ttl_closed,
			'enable_cron'           => ! empty( $input['enable_cron'] ),
			'enable_live_refresh'   => ! empty( $input['enable_live_refresh'] ),
			'live_refresh_interval' => $live_refresh_interval,
			'currency_label'        => $currency_label,
			'decimals'              => $decimals,
			'default_theme'         => $default_theme,
			'default_symbol'        => $default_symbol,
			'show_attribution'      => ! empty( $input['show_attribution'] ),
			'attribution_text'      => $attribution_text,
			'topbar_enabled'        => ! empty( $input['topbar_enabled'] ),
			'topbar_scope'          => $topbar_scope,
			'topbar_position'       => $topbar_position,
			'topbar_label'          => $topbar_label,
			'topbar_preset'         => $topbar_preset,
			'topbar_symbols'        => $topbar_symbols,
			'topbar_speed'          => $topbar_speed,
			'topbar_theme'          => $topbar_theme,
		);
	}

	/**
	 * Validate and normalize a PSX ticker or index symbol.
	 *
	 * @param string $symbol Raw symbol input.
	 * @return string Normalized uppercase symbol or empty string if invalid.
	 */
	public static function sanitize_symbol( string $symbol ): string {
		$trimmed = trim( $symbol );
		if ( '' === $trimmed || strlen( $trimmed ) > 20 || 1 !== preg_match( '/^[A-Za-z0-9\-]+$/', $trimmed ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( $trimmed ) );
	}
}
