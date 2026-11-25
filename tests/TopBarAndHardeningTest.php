<?php
/**
 * Unit tests for Site-Wide Top Bar Rolling Ticker and WordPress hook hardening.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use StockPricesForPSX\Admin;
use StockPricesForPSX\CacheRepository;
use StockPricesForPSX\Cron;
use StockPricesForPSX\Providers\FallbackProvider;
use StockPricesForPSX\Providers\ProviderInterface;
use StockPricesForPSX\Renderer;
use StockPricesForPSX\Settings;
use StockPricesForPSX\Shortcodes;
use StockPricesForPSX\TopBarTicker;

final class TopBarAndHardeningTest extends TestCase {
	protected function setUp(): void {
		spfpsx_test_reset_state();
	}

	private function make_mock_repo(): CacheRepository {
		$provider = new class() implements ProviderInterface {
			public function get_id(): string {
				return 'mock';
			}
			public function get_label(): string {
				return 'Mock';
			}
			public function fetch_market_snapshot(): array {
				return array(
					'quotes'     => array(
						'MEBL' => array(
							'symbol'     => 'MEBL',
							'name'       => 'Meezan Bank Limited',
							'sector'     => 'Commercial Banks',
							'price'      => 552.54,
							'ldcp'       => 551.39,
							'open'       => 551.39,
							'high'       => 554.0,
							'low'        => 550.5,
							'change'     => 1.15,
							'change_pct' => 0.21,
							'volume'     => 337524,
							'is_shariah' => true,
							'is_kse100'  => true,
							'is_kmi30'   => true,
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
				return null;
			}
			public function fetch_timeseries( string $symbol, string $range = '1M' ): array {
				return array();
			}
		};

		return new CacheRepository( $provider );
	}

	public function test_topbar_ticker_respects_settings_and_renders_clean_html(): void {
		$renderer = new Renderer( $this->make_mock_repo() );
		$topbar   = new TopBarTicker( $renderer );

		// Off by default.
		$this->assertFalse( $topbar->should_display() );
		$this->assertSame( array( 'home' ), $topbar->filter_body_class( array( 'home' ) ) );

		// Enable with sanitized custom settings.
		update_option(
			Settings::OPTION_KEY,
			Settings::sanitize(
				array(
					'topbar_enabled'  => 1,
					'topbar_position' => 'sticky',
					'topbar_theme'    => 'dark',
					'topbar_label'    => 'PSX <script>x</script> LIVE',
					'topbar_symbols'  => 'KSE100, mebl, <bad>',
					'topbar_speed'    => 200,
				)
			)
		);

		$this->assertTrue( $topbar->should_display() );
		$classes = $topbar->filter_body_class( null );
		$this->assertContains( 'spfpsx-has-topbar', $classes );
		$this->assertContains( 'spfpsx-has-topbar-sticky', $classes );

		$html = $topbar->get_bar_html();
		$this->assertStringContainsString( 'spfpsx-topbar--sticky', $html );
		$this->assertStringContainsString( 'spfpsx-theme-dark', $html );
		$this->assertStringContainsString( '--spfpsx-ticker-speed:120s;', $html );
		$this->assertStringContainsString( 'KSE100', $html );
		$this->assertStringContainsString( 'MEBL', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_wp_hook_callbacks_never_throw_type_error_on_null_or_unexpected_types(): void {
		$repo       = $this->make_mock_repo();
		$admin      = new Admin( $repo );
		$shortcodes = new Shortcodes( new Renderer( $repo ) );

		// Admin hooks survive null arguments (common on custom WP admin screens).
		$admin->enqueue_admin_assets( null );
		$links = $admin->add_action_links( null );
		$this->assertCount( 1, $links );
		$this->assertStringContainsString( 'options-general.php?page=stock-prices-for-psx', $links[0] );

		// Cron schedules survive null input and pre-init execution.
		$schedules = Cron::add_cron_schedule( null );
		$this->assertArrayHasKey( Cron::SCHEDULE, $schedules );
		$this->assertSame( 900, $schedules[ Cron::SCHEDULE ]['interval'] );

		// Shortcodes survive null attributes from page builders.
		$out = $shortcodes->handle_price( null );
		$this->assertStringContainsString( 'spfpsx-inline', $out );

		// Switching provider clears cached snapshot & DPS cooldown automatically.
		set_transient( CacheRepository::TRANSIENT_SNAPSHOT, array( 'quotes' => array( 'MEBL' => array() ) ), 600 );
		set_transient( FallbackProvider::COOLDOWN_TRANSIENT, 'HTTP 462', 600 );

		$admin->handle_settings_updated(
			array( 'provider' => 'psx_dps', 'custom_api_url' => '' ),
			array( 'provider' => 'auto', 'custom_api_url' => '' )
		);

		$this->assertFalse( get_transient( CacheRepository::TRANSIENT_SNAPSHOT ) );
		$this->assertFalse( get_transient( FallbackProvider::COOLDOWN_TRANSIENT ) );
	}
}
