<?php
/**
 * Site-wide Top Bar Rolling PSX Market Ticker.
 *
 * Renders a lightweight, responsive, 0-KB-JS rolling ticker ribbon at the top of
 * the site (sticky or static) with automatic WordPress Admin Bar offset handling.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TopBarTicker {
	private Renderer $renderer;
	private bool $rendered = false;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Register frontend hooks when the site-wide top bar ticker is enabled.
	 */
	public function register(): void {
		add_filter( 'body_class', array( $this, 'filter_body_class' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 20 );
		add_action( 'wp_body_open', array( $this, 'render_bar' ), 1 );
		add_action( 'wp_footer', array( $this, 'render_bar_fallback' ), 5 );
	}

	/**
	 * Determine whether the top bar should display on the current frontend request.
	 *
	 * @return bool
	 */
	public function should_display(): bool {
		if ( ! Settings::get( 'topbar_enabled', false ) ) {
			return false;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}
		if ( function_exists( 'is_embed' ) && is_embed() ) {
			return false;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		$scope = (string) Settings::get( 'topbar_scope', 'all' );
		if ( 'front_page' === $scope ) {
			$is_front = function_exists( 'is_front_page' ) && is_front_page();
			$is_home  = function_exists( 'is_home' ) && is_home();
			return $is_front || $is_home;
		}

		if ( 'singular' === $scope ) {
			return function_exists( 'is_singular' ) && is_singular();
		}

		return true;
	}

	/**
	 * Add helper body classes for theme compatibility and sticky spacing.
	 *
	 * @param mixed $classes Existing body classes.
	 * @return array<int, string>
	 */
	public function filter_body_class( mixed $classes ): array {
		$list = is_array( $classes ) ? $classes : array();
		if ( ! $this->should_display() ) {
			return $list;
		}

		$list[] = 'spfpsx-has-topbar';
		if ( 'sticky' === (string) Settings::get( 'topbar_position', 'sticky' ) ) {
			$list[] = 'spfpsx-has-topbar-sticky';
		}

		return $list;
	}

	/**
	 * Enqueue frontend stylesheet early in `<head>` when the top bar is active
	 * so there is zero flash of unstyled content (FOUC).
	 */
	public function maybe_enqueue_assets(): void {
		if ( ! $this->should_display() ) {
			return;
		}

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'spfpsx-frontend' );
		}
		if ( Settings::get( 'enable_live_refresh', false ) && function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'spfpsx-live-refresh' );
		}
	}

	/**
	 * Build the top bar rolling ticker HTML string (testable without echo).
	 *
	 * @return string Escaped HTML markup or empty string if unavailable.
	 */
	public function get_bar_html(): string {
		$position = (string) Settings::get( 'topbar_position', 'sticky' );
		if ( ! in_array( $position, array( 'sticky', 'static' ), true ) ) {
			$position = 'sticky';
		}

		$theme = (string) Settings::get( 'topbar_theme', 'dark' );
		if ( ! in_array( $theme, array( 'dark', 'light', 'auto' ), true ) ) {
			$theme = 'dark';
		}

		$label = trim( (string) Settings::get( 'topbar_label', 'PSX' ) );
		$speed = max( 10, min( 120, (int) Settings::get( 'topbar_speed', 34 ) ) );

		return $this->renderer->render_topbar_ticker(
			array(
				'symbols'  => (string) Settings::get( 'topbar_symbols', 'KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB' ),
				'preset'   => (string) Settings::get( 'topbar_preset', '' ),
				'limit'    => 12,
				'speed'    => $speed,
				'position' => $position,
				'label'    => $label,
				'theme'    => $theme,
			)
		);
	}

	/**
	 * Output the top bar immediately after `<body>` via `wp_body_open`.
	 */
	public function render_bar(): void {
		if ( $this->rendered || ! $this->should_display() ) {
			return;
		}

		$html = $this->get_bar_html();
		if ( '' !== $html ) {
			$this->rendered = true;
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fully escaped inside Renderer.
			echo $html;
		}
	}

	/**
	 * Fallback for legacy themes that do not call `wp_body_open()`.
	 */
	public function render_bar_fallback(): void {
		if ( ! $this->rendered ) {
			$this->render_bar();
		}
	}
}
