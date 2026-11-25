<?php
/**
 * Plugin Name:       Stock Prices for PSX
 * Plugin URI:        https://github.com/Khashif-Finance/PSX-Stock-Prices-WordPress-Plugin
 * Description:       Lightweight, responsive Pakistan Stock Exchange (PSX) stock prices, rich quote cards, market indices, scrolling ticker tape, and pure SVG sparklines with smart PKT market-hours caching.
 * Version:           2.0.0
 * Requires at least: 6.6
 * Tested up to:      7.1
 * Requires PHP:      8.0
 * Author:            Khashif Sarfraz
 * Author URI:        https://github.com/Khashif-Finance
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stock-prices-for-psx
 * Domain Path:       /languages
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SPFPSX_VERSION', '2.0.0' );
define( 'SPFPSX_FILE', __FILE__ );
define( 'SPFPSX_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPFPSX_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'StockPricesForPSX\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$path     = SPFPSX_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		\StockPricesForPSX\Settings::ensure_defaults();
		\StockPricesForPSX\Cron::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		\StockPricesForPSX\Cron::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		\StockPricesForPSX\Plugin::instance()->init();
	}
);
