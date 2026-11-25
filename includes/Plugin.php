<?php
/**
 * Main plugin service container and bootstrapper.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

use StockPricesForPSX\Providers\FallbackProvider;
use StockPricesForPSX\Providers\OpenKhazanaProvider;
use StockPricesForPSX\Providers\ProviderInterface;
use StockPricesForPSX\Providers\PsxDpsProvider;
use StockPricesForPSX\Providers\TradingViewProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {
	private static ?self $instance = null;

	private ?CacheRepository $cache = null;
	private ?Renderer $renderer     = null;
	private bool $initialized       = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Wire all plugin modules.
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$provider       = $this->resolve_provider();
		$this->cache    = new CacheRepository( $provider );
		$this->renderer = new Renderer( $this->cache );

		( new Cron( $this->cache ) )->register();
		( new Shortcodes( $this->renderer ) )->register();
		( new Blocks( $this->renderer, $this->cache ) )->register();
		( new TopBarTicker( $this->renderer ) )->register();
		( new RestApi( $this->cache ) )->register();

		if ( is_admin() ) {
			( new Admin( $this->cache ) )->register();
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
	}

	/**
	 * Register (but do NOT enqueue globally) frontend stylesheet and opt-in refresh script.
	 * Assets are enqueued conditionally only when a shortcode or block actually renders.
	 */
	public function register_frontend_assets(): void {
		wp_register_style(
			'spfpsx-frontend',
			SPFPSX_URL . 'assets/css/frontend.css',
			array(),
			SPFPSX_VERSION
		);

		wp_register_script(
			'spfpsx-live-refresh',
			SPFPSX_URL . 'assets/js/live-refresh.js',
			array(),
			SPFPSX_VERSION,
			true
		);

		wp_localize_script(
			'spfpsx-live-refresh',
			'spfpsxConfig',
			array(
				'restUrl'  => esc_url_raw( rest_url( RestApi::NAMESPACE_SLUG . '/' ) ),
				'interval' => max( 30, (int) Settings::get( 'live_refresh_interval', 60 ) ) * 1000,
				'currency' => (string) Settings::get( 'currency_label', 'Rs.' ),
				'decimals' => (int) Settings::get( 'decimals', 2 ),
			)
		);
	}

	/**
	 * Access the active CacheRepository instance.
	 *
	 * @return CacheRepository
	 */
	public function cache(): CacheRepository {
		if ( null === $this->cache ) {
			$this->cache = new CacheRepository( $this->resolve_provider() );
		}

		return $this->cache;
	}

	/**
	 * Resolve the configured data provider (extensible via `spfpsx_data_provider` filter).
	 *
	 * @return ProviderInterface
	 */
	private function resolve_provider(): ProviderInterface {
		$provider_key = (string) Settings::get( 'provider', 'auto' );
		$custom_url   = (string) Settings::get( 'custom_api_url', '' );

		if ( 'openkhazana' === $provider_key && '' !== $custom_url ) {
			$provider = new OpenKhazanaProvider( $custom_url );
		} elseif ( 'tradingview' === $provider_key ) {
			$provider = new TradingViewProvider();
		} elseif ( 'psx_dps' === $provider_key ) {
			$provider = new PsxDpsProvider();
		} else {
			$provider = new FallbackProvider( new PsxDpsProvider(), new TradingViewProvider() );
		}

		/**
		 * Filter the active PSX data provider implementation.
		 *
		 * @param ProviderInterface $provider Resolved provider instance.
		 */
		$filtered = apply_filters( 'spfpsx_data_provider', $provider );

		return $filtered instanceof ProviderInterface ? $filtered : $provider;
	}
}
