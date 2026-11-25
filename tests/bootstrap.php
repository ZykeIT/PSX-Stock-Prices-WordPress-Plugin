<?php
/**
 * PHPUnit bootstrap with lightweight, deterministic WordPress function stubs.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'SPFPSX_VERSION' ) ) {
	define( 'SPFPSX_VERSION', '2.0.0' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * In-memory WP option & transient store for isolated unit tests.
 */
$GLOBALS['spfpsx_test_options']    = array();
$GLOBALS['spfpsx_test_transients'] = array();

function spfpsx_test_reset_state(): void {
	$GLOBALS['spfpsx_test_options']    = array();
	$GLOBALS['spfpsx_test_transients'] = array();
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $key, mixed $default = false ): mixed {
		return array_key_exists( $key, $GLOBALS['spfpsx_test_options'] )
			? $GLOBALS['spfpsx_test_options'][ $key ]
			: $default;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $key, mixed $value = '', string $deprecated = '', bool|string $autoload = true ): bool {
		if ( array_key_exists( $key, $GLOBALS['spfpsx_test_options'] ) ) {
			return false;
		}
		$GLOBALS['spfpsx_test_options'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $key, mixed $value, bool|string|null $autoload = null ): bool {
		$GLOBALS['spfpsx_test_options'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $key ): bool {
		unset( $GLOBALS['spfpsx_test_options'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $key ): mixed {
		if ( ! array_key_exists( $key, $GLOBALS['spfpsx_test_transients'] ) ) {
			return false;
		}
		$entry = $GLOBALS['spfpsx_test_transients'][ $key ];
		if ( $entry['expires'] > 0 && $entry['expires'] < time() ) {
			unset( $GLOBALS['spfpsx_test_transients'][ $key ] );
			return false;
		}
		return $entry['value'];
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $key, mixed $value, int $expiration = 0 ): bool {
		$GLOBALS['spfpsx_test_transients'][ $key ] = array(
			'value'   => $value,
			'expires' => $expiration > 0 ? time() + $expiration : 0,
		);
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $key ): bool {
		unset( $GLOBALS['spfpsx_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		$clean = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $str ) ?? $str;
		$clean = strip_tags( $clean );
		$clean = preg_replace( '/[\r\n\t ]+/', ' ', $clean ) ?? '';
		return trim( $clean );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? '';
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( string $url, array $protocols = array( 'http', 'https' ) ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}
		$scheme = strtolower( (string) parse_url( $trimmed, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, $protocols, true ) ) {
			return '';
		}
		return filter_var( $trimmed, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ): mixed {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( string $value ): string {
		return rtrim( $value, '/\\' );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return esc_html( $text );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return esc_attr( $text );
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( string $content, array $allowed_html ): string {
		$allowed_tags = '';
		foreach ( array_keys( $allowed_html ) as $tag ) {
			$allowed_tags .= '<' . $tag . '>';
		}
		return strip_tags( $content, $allowed_tags );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook_name, mixed $value, mixed ...$args ): mixed {
		return $value;
	}
}

if ( ! function_exists( 'shortcode_atts' ) ) {
	function shortcode_atts( array $pairs, array $atts, string $shortcode = '' ): array {
		$out = array();
		foreach ( $pairs as $name => $default ) {
			$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
		}
		return $out;
	}
}

if ( ! function_exists( 'did_action' ) ) {
	function did_action( string $hook_name ): int {
		return 0;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'https://example.com/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return htmlspecialchars( $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
