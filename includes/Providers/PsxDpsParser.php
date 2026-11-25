<?php
/**
 * Pure PHP HTML and JSON parsers for PSX Data Portal (dps.psx.com.pk).
 *
 * Inspired by OpenKhazana's PSX DPS scraper architecture. Kept free of WordPress
 * runtime calls so every parser is deterministically unit-testable with fixtures.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PsxDpsParser {
	/**
	 * PSX official 4-digit sector code lookup table.
	 *
	 * @var array<string, string>
	 */
	public const SECTOR_CODE_MAP = array(
		'0801' => 'Automobile Assembler',
		'0802' => 'Automobile Parts & Accessories',
		'0803' => 'Cable & Electrical Goods',
		'0804' => 'Cement',
		'0805' => 'Chemical',
		'0806' => 'Close-End Mutual Fund',
		'0807' => 'Commercial Banks',
		'0808' => 'Engineering',
		'0809' => 'Fertilizer',
		'0810' => 'Food & Personal Care Products',
		'0811' => 'Glass & Ceramics',
		'0812' => 'Insurance',
		'0813' => 'Investment Banks & Securities',
		'0814' => 'Jute',
		'0815' => 'Leasing Companies',
		'0816' => 'Leather & Tanneries',
		'0818' => 'Miscellaneous',
		'0819' => 'Modarabas',
		'0820' => 'Oil & Gas Exploration',
		'0821' => 'Oil & Gas Marketing',
		'0822' => 'Paper, Board & Packaging',
		'0823' => 'Pharmaceuticals',
		'0824' => 'Power Generation & Distribution',
		'0825' => 'Refinery',
		'0826' => 'Sugar & Allied Industries',
		'0827' => 'Synthetic & Rayon',
		'0828' => 'Technology & Communication',
		'0829' => 'Textile Composite',
		'0830' => 'Textile Spinning',
		'0831' => 'Textile Weaving',
		'0832' => 'Tobacco',
		'0833' => 'Transport',
		'0834' => 'Vanaspati & Allied Industries',
		'0835' => 'Woollen',
		'0836' => 'Real Estate Investment Trust',
		'0837' => 'Exchange Traded Funds',
		'0838' => 'Property',
	);

	/**
	 * Friendly names for major PSX indices.
	 *
	 * @var array<string, string>
	 */
	public const INDEX_LABELS = array(
		'KSE100'    => 'KSE-100 Index',
		'KSE100PR'  => 'KSE-100 Price Return',
		'KMI30'     => 'KMI-30 Islamic Index',
		'KSE30'     => 'KSE-30 Index',
		'ALLSHR'    => 'PSX All Share Index',
		'KMIALLSHR' => 'KMI All Share Islamic',
		'MII30'     => 'Meezan Pakistan Index',
		'PSXDIV20'  => 'PSX Dividend 20',
		'BKTI'      => 'Banking Tradable Index',
		'OGTI'      => 'Oil & Gas Tradable Index',
	);

	/**
	 * Extract the `window.__ps._k` token required for PSX DPS AJAX endpoints.
	 *
	 * @param string $html Raw homepage HTML from https://dps.psx.com.pk/.
	 * @return string Extracted token or empty string.
	 */
	public static function extract_request_token( string $html ): string {
		if ( 1 === preg_match( '/["\']_k["\']\s*:\s*["\']([^"\']+)["\']/', $html, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Parse a formatted numeric string (handles Rs., PKR, commas, %, parentheses).
	 *
	 * @param string|int|float|null $raw Raw text value.
	 * @return float
	 */
	public static function parse_number( string|int|float|null $raw ): float {
		if ( null === $raw ) {
			return 0.0;
		}
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return (float) $raw;
		}

		$trimmed = trim( $raw );
		if ( '' === $trimmed || in_array( strtolower( $trimmed ), array( '-', '--', 'n/a', 'na' ), true ) ) {
			return 0.0;
		}

		$is_paren_negative = str_starts_with( $trimmed, '(' ) && str_ends_with( $trimmed, ')' );
		$cleaned           = trim( $trimmed, "() \t\n\r\0\x0B" );
		$cleaned           = str_ireplace( array( 'Rs.', 'Rs', 'PKR', ',', '%' ), '', $cleaned );
		$cleaned           = trim( $cleaned );

		if ( ! is_numeric( $cleaned ) ) {
			if ( 1 === preg_match( '/[-+]?\d+(?:\.\d+)?/', $cleaned, $m ) ) {
				$cleaned = $m[0];
			} else {
				return 0.0;
			}
		}

		$value = (float) $cleaned;

		return $is_paren_negative ? -abs( $value ) : $value;
	}

	/**
	 * Parse PSX DPS `/symbols` JSON payload into a symbol-keyed metadata map.
	 *
	 * @param string $json Raw JSON string from /symbols.
	 * @return array<string, array{name: string, sector_name: string, is_etf: bool, is_debt: bool}>
	 */
	public static function parse_symbols_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$map = array();
		foreach ( $decoded as $item ) {
			if ( ! is_array( $item ) || empty( $item['symbol'] ) ) {
				continue;
			}

			$symbol = strtoupper( trim( (string) $item['symbol'] ) );
			if ( '' === $symbol ) {
				continue;
			}

			$sector_raw = trim( (string) ( $item['sectorName'] ?? '' ) );
			$map[ $symbol ] = array(
				'name'        => trim( (string) ( $item['name'] ?? $symbol ) ),
				'sector_name' => self::normalize_sector_name( $sector_raw ),
				'is_etf'      => ! empty( $item['isETF'] ),
				'is_debt'     => ! empty( $item['isDebt'] ),
			);
		}

		return $map;
	}

	/**
	 * Parse PSX DPS `/market-watch` HTML table into normalized quote records.
	 *
	 * Columns: SYMBOL | SECTOR | LISTED IN | LDCP | OPEN | HIGH | LOW | CURRENT | CHANGE | CHANGE (%) | VOLUME
	 *
	 * @param string                                                                            $html        Raw /market-watch HTML.
	 * @param array<string, array{name: string, sector_name: string, is_etf: bool, is_debt: bool}> $symbol_meta Optional /symbols metadata map.
	 * @return array<string, array<string, mixed>> Symbol-keyed normalized quotes.
	 */
	public static function parse_market_watch_html( string $html, array $symbol_meta = array() ): array {
		$xpath = self::create_xpath( $html );
		if ( null === $xpath ) {
			return array();
		}

		$rows   = $xpath->query( '//table//tbody//tr' );
		$quotes = array();

		if ( false === $rows ) {
			return array();
		}

		foreach ( $rows as $tr ) {
			$tds = $xpath->query( './td', $tr );
			if ( false === $tds || $tds->length < 8 ) {
				continue;
			}

			$cols = array();
			foreach ( $tds as $td ) {
				$cols[] = self::clean_text( $td->textContent );
			}

			$first_parts = preg_split( '/\s+/', $cols[0] );
			$symbol      = strtoupper( trim( (string) ( $first_parts[0] ?? '' ) ) );
			if ( '' === $symbol || 1 !== preg_match( '/^[A-Z0-9\-]{1,20}$/', $symbol ) ) {
				continue;
			}

			$meta = $symbol_meta[ $symbol ] ?? array();
			if ( ! empty( $meta['is_debt'] ) ) {
				continue;
			}

			$raw_sector    = trim( $cols[1] ?? '' );
			$listed_in_raw = strtoupper( str_replace( ' ', '', $cols[2] ?? '' ) );
			$listed_tokens = array_values( array_filter( explode( ',', $listed_in_raw ) ) );

			$ldcp    = self::parse_number( $cols[3] ?? '0' );
			$open    = self::parse_number( $cols[4] ?? '0' );
			$high    = self::parse_number( $cols[5] ?? '0' );
			$low     = self::parse_number( $cols[6] ?? '0' );
			$current = self::parse_number( $cols[7] ?? '0' );

			if ( $current <= 0.0 ) {
				continue;
			}

			$change     = isset( $cols[8] ) ? self::parse_number( $cols[8] ) : ( $ldcp > 0.0 ? round( $current - $ldcp, 4 ) : 0.0 );
			$change_pct = isset( $cols[9] ) ? self::parse_number( $cols[9] ) : 0.0;
			if ( 0.0 === $change_pct && $ldcp > 0.0 && 0.0 !== $change ) {
				$change_pct = round( ( ( $current - $ldcp ) / $ldcp ) * 100.0, 2 );
			}

			$volume = (int) round( self::parse_number( $cols[ count( $cols ) - 1 ] ?? '0' ) );

			$sector = '';
			if ( ! empty( $meta['sector_name'] ) ) {
				$sector = (string) $meta['sector_name'];
			} elseif ( isset( self::SECTOR_CODE_MAP[ $raw_sector ] ) ) {
				$sector = self::SECTOR_CODE_MAP[ $raw_sector ];
			} elseif ( '' !== $raw_sector && ! ctype_digit( $raw_sector ) ) {
				$sector = self::normalize_sector_name( $raw_sector );
			} else {
				$sector = 'PSX Listed';
			}

			$is_etf     = ! empty( $meta['is_etf'] ) || str_ends_with( $symbol, 'ETF' ) || '0837' === $raw_sector;
			$is_kse100  = in_array( 'KSE100', $listed_tokens, true );
			$is_kmi30   = in_array( 'KMI30', $listed_tokens, true );
			$is_shariah = ! empty( array_intersect( $listed_tokens, array( 'KMI30', 'KMIALLSHR', 'MII30' ) ) );

			$quotes[ $symbol ] = array(
				'symbol'      => $symbol,
				'name'        => ! empty( $meta['name'] ) ? substr( (string) $meta['name'], 0, 180 ) : $symbol,
				'sector'      => substr( $sector, 0, 100 ),
				'asset_class' => $is_etf ? 'PSX_ETF' : 'PSX_EQUITY',
				'is_kse100'   => $is_kse100,
				'is_kmi30'    => $is_kmi30,
				'is_shariah'  => $is_shariah,
				'ldcp'        => $ldcp > 0.0 ? $ldcp : $current,
				'open'        => $open > 0.0 ? $open : $current,
				'high'        => max( $high > 0.0 ? $high : $current, $current ),
				'low'         => min( $low > 0.0 ? $low : $current, $current ),
				'price'       => $current,
				'change'      => $change,
				'change_pct'  => $change_pct,
				'volume'      => max( 0, $volume ),
			);
		}

		return $quotes;
	}

	/**
	 * Parse PSX DPS `/indices` HTML table into normalized index records.
	 *
	 * Columns: Index | High | Low | Current | Change | % Change
	 *
	 * @param string $html Raw /indices HTML.
	 * @return array<string, array<string, mixed>>
	 */
	public static function parse_indices_html( string $html ): array {
		$xpath = self::create_xpath( $html );
		if ( null === $xpath ) {
			return array();
		}

		$indices = array();
		$tables  = $xpath->query( '//table' );
		if ( false === $tables ) {
			return array();
		}

		foreach ( $tables as $table ) {
			$rows = $xpath->query( './/tbody//tr', $table );
			if ( false === $rows ) {
				continue;
			}

			foreach ( $rows as $tr ) {
				$tds = $xpath->query( './td', $tr );
				if ( false === $tds || $tds->length < 6 ) {
					continue;
				}

				$cols = array();
				foreach ( $tds as $td ) {
					$cols[] = self::clean_text( $td->textContent );
				}

				$symbol = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $cols[0] ) ?? '' );
				if ( '' === $symbol || isset( $indices[ $symbol ] ) ) {
					continue;
				}

				$high       = self::parse_number( $cols[1] );
				$low        = self::parse_number( $cols[2] );
				$current    = self::parse_number( $cols[3] );
				$change     = self::parse_number( $cols[4] );
				$change_pct = self::parse_number( $cols[5] );

				if ( $current <= 0.0 ) {
					continue;
				}

				$indices[ $symbol ] = array(
					'symbol'     => $symbol,
					'name'       => self::INDEX_LABELS[ $symbol ] ?? $symbol,
					'price'      => $current,
					'high'       => max( $high > 0.0 ? $high : $current, $current ),
					'low'        => min( $low > 0.0 ? $low : $current, $current ),
					'ldcp'       => round( $current - $change, 2 ),
					'change'     => $change,
					'change_pct' => $change_pct,
					'is_shariah' => str_contains( $symbol, 'KMI' ) || str_contains( $symbol, 'MII' ) || str_contains( $symbol, 'MZN' ),
				);
			}
		}

		return $indices;
	}

	/**
	 * Parse a single company page `/company/{SYM}` as fallback when symbol is absent from market-watch.
	 *
	 * @param string $html   Raw HTML from /company/{SYM}.
	 * @param string $symbol Normalized uppercase symbol.
	 * @return array<string, mixed>|null
	 */
	public static function parse_company_html( string $html, string $symbol ): ?array {
		$xpath = self::create_xpath( $html );
		if ( null === $xpath ) {
			return null;
		}

		$close_node = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " quote__close ")]' )->item( 0 );
		if ( null === $close_node ) {
			return null;
		}

		$price = self::parse_number( $close_node->textContent );
		if ( $price <= 0.0 ) {
			return null;
		}

		$name_node   = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " quote__name ")]' )->item( 0 );
		$sector_node = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " quote__sector ")]' )->item( 0 );
		$chg_node    = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " quote__change ")]' )->item( 0 );

		$change     = 0.0;
		$change_pct = 0.0;
		if ( null !== $chg_node ) {
			$chg_text = self::clean_text( $chg_node->textContent );
			if ( 1 === preg_match( '/([-+]?\d[\d,]*(?:\.\d+)?)\s*\(\s*([-+]?\d+(?:\.\d+)?)\s*%\s*\)/', $chg_text, $m ) ) {
				$change     = self::parse_number( $m[1] );
				$change_pct = self::parse_number( $m[2] );
			}
		}

		$stats = array();
		$items = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " stats_item ")]' );
		if ( false !== $items ) {
			foreach ( $items as $item ) {
				$lbl = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " stats_label ")]', $item )->item( 0 );
				$val = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " stats_value ")]', $item )->item( 0 );
				if ( null !== $lbl && null !== $val ) {
					$k = strtolower( self::clean_text( $lbl->textContent ) );
					if ( '' !== $k && ! isset( $stats[ $k ] ) ) {
						$stats[ $k ] = self::clean_text( $val->textContent );
					}
				}
			}
		}

		$open   = isset( $stats['open'] ) ? self::parse_number( $stats['open'] ) : $price;
		$high   = isset( $stats['high'] ) ? self::parse_number( $stats['high'] ) : $price;
		$low    = isset( $stats['low'] ) ? self::parse_number( $stats['low'] ) : $price;
		$ldcp   = isset( $stats['ldcp'] ) ? self::parse_number( $stats['ldcp'] ) : round( $price - $change, 2 );
		$volume = isset( $stats['volume'] ) ? (int) round( self::parse_number( $stats['volume'] ) ) : 0;

		$symbol_upper = strtoupper( trim( $symbol ) );
		$name         = null !== $name_node ? self::clean_text( $name_node->textContent ) : $symbol_upper;
		$sector       = null !== $sector_node ? self::normalize_sector_name( self::clean_text( $sector_node->textContent ) ) : 'PSX Listed';

		return array(
			'symbol'      => $symbol_upper,
			'name'        => '' !== $name ? substr( $name, 0, 180 ) : $symbol_upper,
			'sector'      => '' !== $sector ? substr( $sector, 0, 100 ) : 'PSX Listed',
			'asset_class' => str_ends_with( $symbol_upper, 'ETF' ) ? 'PSX_ETF' : 'PSX_EQUITY',
			'is_kse100'   => false,
			'is_kmi30'    => false,
			'is_shariah'  => false,
			'ldcp'        => $ldcp > 0.0 ? $ldcp : $price,
			'open'        => $open > 0.0 ? $open : $price,
			'high'        => max( $high > 0.0 ? $high : $price, $price ),
			'low'         => min( $low > 0.0 ? $low : $price, $price ),
			'price'       => $price,
			'change'      => $change,
			'change_pct'  => $change_pct,
			'volume'      => max( 0, $volume ),
		);
	}

	/**
	 * Parse PSX DPS `/timeseries/eod/{SYM}` or `/timeseries/int/{SYM}` JSON payload.
	 *
	 * @param string $json  Raw JSON string.
	 * @param int    $limit Maximum number of most recent points to retain.
	 * @return array<int, array{t: int, close: float, volume: int}> Chronologically ascending points.
	 */
	public static function parse_timeseries_json( string $json, int $limit = 65 ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
			return array();
		}

		$points = array();
		foreach ( $decoded['data'] as $row ) {
			if ( ! is_array( $row ) || count( $row ) < 2 ) {
				continue;
			}

			$ts    = (int) $row[0];
			$close = self::parse_number( $row[1] );
			$vol   = isset( $row[2] ) ? (int) round( self::parse_number( $row[2] ) ) : 0;

			if ( $ts <= 0 || $close <= 0.0 ) {
				continue;
			}

			$points[] = array(
				't'      => $ts,
				'close'  => $close,
				'volume' => max( 0, $vol ),
			);
		}

		usort(
			$points,
			static fn( array $a, array $b ): int => $a['t'] <=> $b['t']
		);

		if ( $limit > 0 && count( $points ) > $limit ) {
			$points = array_slice( $points, -$limit );
		}

		return array_values( $points );
	}

	/**
	 * Normalize ALL-CAPS PSX sector names to clean Title Case.
	 *
	 * @param string $sector Raw sector string.
	 * @return string
	 */
	private static function normalize_sector_name( string $sector ): string {
		$clean = self::clean_text( $sector );
		if ( '' === $clean ) {
			return '';
		}

		if ( strtoupper( $clean ) === $clean ) {
			return ucwords( strtolower( $clean ) );
		}

		return $clean;
	}

	/**
	 * Build a DOMXPath instance safely from raw HTML.
	 *
	 * @param string $html Raw HTML string.
	 * @return \DOMXPath|null
	 */
	private static function create_xpath( string $html ): ?\DOMXPath {
		if ( '' === trim( $html ) ) {
			return null;
		}

		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$ok   = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( ! $ok ) {
			return null;
		}

		return new \DOMXPath( $dom );
	}

	/**
	 * Collapse internal whitespace cleanly.
	 *
	 * @param string $text Raw node text.
	 * @return string
	 */
	private static function clean_text( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
