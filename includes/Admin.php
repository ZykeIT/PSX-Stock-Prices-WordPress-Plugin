<?php
/**
 * WordPress Admin Settings & Diagnostics dashboard (`Settings -> Stock Prices for PSX`).
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {
	public const MENU_SLUG = 'stock-prices-for-psx';

	private CacheRepository $cache;

	public function __construct( CacheRepository $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Register admin hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_spfpsx_refresh_now', array( $this, 'handle_refresh_now' ) );
		add_action( 'admin_post_spfpsx_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'update_option_' . Settings::OPTION_KEY, array( $this, 'handle_settings_updated' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SPFPSX_FILE ), array( $this, 'add_action_links' ) );
	}

	/**
	 * Clear cached snapshots & cooldown automatically when data source settings change.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value Updated option value.
	 */
	public function handle_settings_updated( mixed $old_value, mixed $new_value ): void {
		$old = is_array( $old_value ) ? $old_value : array();
		$new = is_array( $new_value ) ? $new_value : array();

		if (
			( $old['provider'] ?? '' ) !== ( $new['provider'] ?? '' )
			|| ( $old['custom_api_url'] ?? '' ) !== ( $new['custom_api_url'] ?? '' )
		) {
			$this->cache->clear_all( false );
		}
	}

	/**
	 * Add quick Settings link on the Plugins screen.
	 *
	 * @param mixed $links Existing plugin action links.
	 * @return array<int|string, string>
	 */
	public function add_action_links( mixed $links ): array {
		$list = is_array( $links ) ? $links : array();
		$url  = admin_url( 'options-general.php?page=' . self::MENU_SLUG );
		array_unshift(
			$list,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'stock-prices-for-psx' ) . '</a>'
		);

		return $list;
	}

	/**
	 * Register submenu under Settings.
	 */
	public function add_menu_page(): void {
		add_options_page(
			__( 'Stock Prices for PSX', 'stock-prices-for-psx' ),
			__( 'PSX Stock Prices', 'stock-prices-for-psx' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin stylesheet only on this plugin's settings page.
	 *
	 * @param mixed $hook_suffix Current admin screen hook suffix.
	 */
	public function enqueue_admin_assets( mixed $hook_suffix = '' ): void {
		if ( ! is_string( $hook_suffix ) || 'settings_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'spfpsx-admin',
			SPFPSX_URL . 'assets/css/admin.css',
			array(),
			SPFPSX_VERSION
		);
	}

	/**
	 * Register option group, sections, and fields via Settings API.
	 */
	public function register_settings(): void {
		register_setting(
			'spfpsx_settings_group',
			Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		add_settings_section(
			'spfpsx_section_data',
			__( 'Data Source & Smart Caching', 'stock-prices-for-psx' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Configure how PSX market quotes and indices are fetched and cached around Pakistan Stock Exchange (PKT) trading hours.', 'stock-prices-for-psx' ) . '</p>';
			},
			self::MENU_SLUG
		);

		add_settings_field(
			'provider',
			__( 'Market Data Provider', 'stock-prices-for-psx' ),
			array( $this, 'field_provider' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_field(
			'custom_api_url',
			__( 'OpenKhazana / Custom API URL', 'stock-prices-for-psx' ),
			array( $this, 'field_custom_api_url' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_field(
			'cache_ttl_open',
			__( 'Market-Hours Cache TTL (Minutes)', 'stock-prices-for-psx' ),
			array( $this, 'field_cache_ttl_open' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_field(
			'cache_ttl_closed',
			__( 'After-Hours / Weekend TTL (Minutes)', 'stock-prices-for-psx' ),
			array( $this, 'field_cache_ttl_closed' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_field(
			'enable_cron',
			__( 'WP-Cron Background Warmup', 'stock-prices-for-psx' ),
			array( $this, 'field_enable_cron' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_field(
			'enable_live_refresh',
			__( 'Live Browser Refresh (Cached Sites)', 'stock-prices-for-psx' ),
			array( $this, 'field_enable_live_refresh' ),
			self::MENU_SLUG,
			'spfpsx_section_data'
		);

		add_settings_section(
			'spfpsx_section_display',
			__( 'Display & Formatting', 'stock-prices-for-psx' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Default formatting and theme tokens for blocks and shortcodes (can be overridden per block/shortcode).', 'stock-prices-for-psx' ) . '</p>';
			},
			self::MENU_SLUG
		);

		add_settings_field(
			'default_symbol',
			__( 'Default Stock Symbol', 'stock-prices-for-psx' ),
			array( $this, 'field_default_symbol' ),
			self::MENU_SLUG,
			'spfpsx_section_display'
		);

		add_settings_field(
			'currency_label',
			__( 'Currency & Precision', 'stock-prices-for-psx' ),
			array( $this, 'field_currency' ),
			self::MENU_SLUG,
			'spfpsx_section_display'
		);

		add_settings_field(
			'default_theme',
			__( 'Default Color Theme', 'stock-prices-for-psx' ),
			array( $this, 'field_default_theme' ),
			self::MENU_SLUG,
			'spfpsx_section_display'
		);

		add_settings_field(
			'show_attribution',
			__( 'Attribution & Timestamp Footer', 'stock-prices-for-psx' ),
			array( $this, 'field_attribution' ),
			self::MENU_SLUG,
			'spfpsx_section_display'
		);

		add_settings_section(
			'spfpsx_section_topbar',
			__( 'Site-Wide Top Bar Rolling Ticker', 'stock-prices-for-psx' ),
			static function (): void {
				echo '<p>' . esc_html__( 'Optionally display a sleek, zero-JS rolling PSX market ticker bar across the top of your website without inserting shortcodes manually.', 'stock-prices-for-psx' ) . '</p>';
			},
			self::MENU_SLUG
		);

		add_settings_field(
			'topbar_enabled',
			__( 'Enable Top Bar Ticker', 'stock-prices-for-psx' ),
			array( $this, 'field_topbar_enabled' ),
			self::MENU_SLUG,
			'spfpsx_section_topbar'
		);

		add_settings_field(
			'topbar_placement',
			__( 'Display Scope & Position', 'stock-prices-for-psx' ),
			array( $this, 'field_topbar_placement' ),
			self::MENU_SLUG,
			'spfpsx_section_topbar'
		);

		add_settings_field(
			'topbar_source',
			__( 'Symbols / Preset & Brand Label', 'stock-prices-for-psx' ),
			array( $this, 'field_topbar_source' ),
			self::MENU_SLUG,
			'spfpsx_section_topbar'
		);

		add_settings_field(
			'topbar_style',
			__( 'Scroll Speed & Bar Theme', 'stock-prices-for-psx' ),
			array( $this, 'field_topbar_style' ),
			self::MENU_SLUG,
			'spfpsx_section_topbar'
		);
	}

	/**
	 * Handle nonce-protected "Refresh Market Data Now" action.
	 */
	public function handle_refresh_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'stock-prices-for-psx' ) );
		}
		check_admin_referer( 'spfpsx_refresh_now' );

		$snapshot = $this->cache->get_snapshot( true );
		$status   = empty( $snapshot['is_stale'] ) && ! empty( $snapshot['quotes'] ) ? 'refreshed' : 'refresh_failed';

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::MENU_SLUG,
					'spfpsx_notice' => $status,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Handle nonce-protected "Clear All Caches" action.
	 */
	public function handle_clear_cache(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'stock-prices-for-psx' ) );
		}
		check_admin_referer( 'spfpsx_clear_cache' );

		$this->cache->clear_all( false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::MENU_SLUG,
					'spfpsx_notice' => 'cleared',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render the Settings & Diagnostics screen.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$diag   = $this->cache->get_diagnostics();
		$market = MarketHours::get_status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_notice = isset( $_GET['spfpsx_notice'] ) && is_string( $_GET['spfpsx_notice'] ) ? wp_unslash( $_GET['spfpsx_notice'] ) : '';
		$notice     = sanitize_key( $raw_notice );
		?>
		<div class="wrap spfpsx-admin-wrap">
			<h1><?php echo esc_html__( 'Stock Prices for PSX', 'stock-prices-for-psx' ); ?> <span class="spfpsx-admin-ver">v<?php echo esc_html( SPFPSX_VERSION ); ?></span></h1>

			<?php if ( 'refreshed' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'PSX market snapshot refreshed successfully.', 'stock-prices-for-psx' ); ?></p></div>
			<?php elseif ( 'refresh_failed' === $notice ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php echo esc_html__( 'Live refresh failed — serving cached fallback snapshot. Check the diagnostics panel below for details.', 'stock-prices-for-psx' ); ?></p></div>
			<?php elseif ( 'cleared' === $notice ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo esc_html__( 'Cached transients cleared. The next request or cron run will fetch fresh PSX data.', 'stock-prices-for-psx' ); ?></p></div>
			<?php endif; ?>

			<div class="spfpsx-admin-panel">
				<div class="spfpsx-admin-panel__head">
					<h2><?php echo esc_html__( 'Market & Cache Health', 'stock-prices-for-psx' ); ?></h2>
					<div class="spfpsx-admin-actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'spfpsx_refresh_now' ); ?>
							<input type="hidden" name="action" value="spfpsx_refresh_now" />
							<button type="submit" class="button button-primary"><?php echo esc_html__( 'Refresh Market Data Now', 'stock-prices-for-psx' ); ?></button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'spfpsx_clear_cache' ); ?>
							<input type="hidden" name="action" value="spfpsx_clear_cache" />
							<button type="submit" class="button"><?php echo esc_html__( 'Clear Cache', 'stock-prices-for-psx' ); ?></button>
						</form>
					</div>
				</div>

				<div class="spfpsx-admin-kpis">
					<div class="spfpsx-admin-kpi">
						<span class="spfpsx-admin-kpi__label"><?php echo esc_html__( 'PSX Session', 'stock-prices-for-psx' ); ?></span>
						<strong class="spfpsx-admin-kpi__val">
							<span class="spfpsx-admin-dot <?php echo $market['is_open'] ? 'is-open' : 'is-closed'; ?>"></span>
							<?php echo esc_html( $market['is_open'] ? __( 'Open', 'stock-prices-for-psx' ) : __( 'Closed', 'stock-prices-for-psx' ) ); ?>
						</strong>
						<span class="spfpsx-admin-kpi__sub"><?php echo esc_html( $market['pkt_time'] ); ?></span>
					</div>
					<div class="spfpsx-admin-kpi">
						<span class="spfpsx-admin-kpi__label"><?php echo esc_html__( 'Cached Equities / ETFs', 'stock-prices-for-psx' ); ?></span>
						<strong class="spfpsx-admin-kpi__val"><?php echo esc_html( number_format( (int) $diag['quote_count'] ) ); ?></strong>
						<span class="spfpsx-admin-kpi__sub"><?php echo esc_html( sprintf( /* translators: %d: number of indices */ __( '%d market indices', 'stock-prices-for-psx' ), (int) $diag['index_count'] ) ); ?></span>
					</div>
					<div class="spfpsx-admin-kpi">
						<span class="spfpsx-admin-kpi__label"><?php echo esc_html__( 'Last Successful Sync', 'stock-prices-for-psx' ); ?></span>
						<strong class="spfpsx-admin-kpi__val">
							<?php
							if ( ! empty( $diag['last_sync'] ) ) {
								$pkt = MarketHours::to_pkt( new \DateTimeImmutable( '@' . (int) $diag['last_sync'] ) );
								echo esc_html( $pkt->format( 'M j, H:i' ) . ' PKT' );
							} else {
								echo esc_html__( 'Not synced yet', 'stock-prices-for-psx' );
							}
							?>
						</strong>
						<span class="spfpsx-admin-kpi__sub">
							<?php
							$active_src = (string) ( $diag['active_source'] ?? $diag['provider'] );
							echo esc_html(
								sprintf(
									/* translators: 1: active data source id, 2: latency in ms */
									__( 'Active source: %1$s (%2$dms)', 'stock-prices-for-psx' ),
									$active_src,
									(int) $diag['last_duration_ms']
								)
							);
							?>
						</span>
					</div>
				</div>

				<?php if ( ! empty( $diag['fallback_reason'] ) && empty( $diag['last_error'] ) ) : ?>
					<div class="spfpsx-admin-info">
						<strong><?php echo esc_html__( 'Cloud Fallback Active:', 'stock-prices-for-psx' ); ?></strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: active fallback source, 2: primary error reason */
								__( 'Serving live PSX prices via %1$s because PSX DPS was blocked or unreachable from this hosting server (%2$s).', 'stock-prices-for-psx' ),
								(string) ( $diag['active_source'] ?? 'tradingview' ),
								(string) $diag['fallback_reason']
							)
						);
						?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $diag['last_error'] ) ) : ?>
					<div class="spfpsx-admin-error">
						<strong><?php echo esc_html__( 'Last Fetch Warning:', 'stock-prices-for-psx' ); ?></strong>
						<?php echo esc_html( (string) $diag['last_error'] ); ?>
						<?php if ( 'psx_dps' === (string) Settings::get( 'provider', 'auto' ) ) : ?>
							<br />
							<em><?php echo esc_html__( 'Tip: Many cloud/shared WordPress hosts are blocked by PSX DPS WAF (HTTP 462). Switch Market Data Provider below to "Auto (Recommended)" or "TradingView PSX Scanner" and save.', 'stock-prices-for-psx' ); ?></em>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php" class="spfpsx-admin-form">
				<?php
				settings_fields( 'spfpsx_settings_group' );
				do_settings_sections( self::MENU_SLUG );
				submit_button();
				?>
			</form>

			<div class="spfpsx-admin-panel">
				<h2><?php echo esc_html__( 'Shortcode & Gutenberg Block Quick Reference', 'stock-prices-for-psx' ); ?></h2>
				<p><?php echo esc_html__( 'Search "PSX" in the Block Editor to insert native blocks with live previews, or paste any of these shortcodes:', 'stock-prices-for-psx' ); ?></p>
				<table class="widefat striped spfpsx-ref-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Widget', 'stock-prices-for-psx' ); ?></th>
							<th><?php echo esc_html__( 'Shortcode Example', 'stock-prices-for-psx' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><strong><?php echo esc_html__( 'Inline Stock Price', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[psx_price symbol="FABL" show_symbol="yes" show_change="yes"]</code></td>
						</tr>
						<tr>
							<td><strong><?php echo esc_html__( 'Rich Stock Quote Card + SVG Sparkline', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[psx_quote symbol="MEBL" show_chart="yes" chart_range="1M" show_ohlcv="yes" show_badges="yes"]</code></td>
						</tr>
						<tr>
							<td><strong><?php echo esc_html__( 'Scrolling Market Ticker Tape', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[psx_ticker symbols="KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO" speed="32"]</code></td>
						</tr>
						<tr>
							<td><strong><?php echo esc_html__( 'Preset Top-Volume Ticker', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[psx_ticker preset="top_volume" limit="10"]</code></td>
						</tr>
						<tr>
							<td><strong><?php echo esc_html__( 'PSX Market Indices Grid', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[psx_indices indices="KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR" layout="grid"]</code></td>
						</tr>
						<tr>
							<td><strong><?php echo esc_html__( 'v1.0 Legacy Alias', 'stock-prices-for-psx' ); ?></strong></td>
							<td><code>[fetch_psx_stock_price_with_cache symbol="FABL"]</code></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	public function field_provider(): void {
		$val = (string) Settings::get( 'provider', 'auto' );
		?>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[provider]" id="spfpsx_provider">
			<option value="auto" <?php selected( $val, 'auto' ); ?>><?php echo esc_html__( 'Auto (Recommended) — PSX DPS with TradingView Cloud Fallback', 'stock-prices-for-psx' ); ?></option>
			<option value="psx_dps" <?php selected( $val, 'psx_dps' ); ?>><?php echo esc_html__( 'PSX Data Portal (dps.psx.com.pk) — Direct Only', 'stock-prices-for-psx' ); ?></option>
			<option value="tradingview" <?php selected( $val, 'tradingview' ); ?>><?php echo esc_html__( 'TradingView PSX Scanner — Cloud/Shared Hosting Friendly', 'stock-prices-for-psx' ); ?></option>
			<option value="openkhazana" <?php selected( $val, 'openkhazana' ); ?>><?php echo esc_html__( 'OpenKhazana API / Custom JSON Feed', 'stock-prices-for-psx' ); ?></option>
		</select>
		<p class="description"><?php echo esc_html__( 'Auto tries PSX DPS first and automatically falls back to TradingView PSX Scanner if your hosting server IP is blocked by DOSarrest WAF (HTTP 462). Developers can also plug in custom providers via the spfpsx_data_provider filter.', 'stock-prices-for-psx' ); ?></p>
		<?php
	}

	public function field_custom_api_url(): void {
		$val = (string) Settings::get( 'custom_api_url', '' );
		?>
		<input type="url" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[custom_api_url]" value="<?php echo esc_attr( $val ); ?>" placeholder="https://api.your-openkhazana-host.com" />
		<p class="description"><?php echo esc_html__( 'Optional HTTPS base URL of your self-hosted OpenKhazana instance (or a .json snapshot URL) when using the OpenKhazana / Custom provider.', 'stock-prices-for-psx' ); ?></p>
		<?php
	}

	public function field_cache_ttl_open(): void {
		$val = (int) Settings::get( 'cache_ttl_open', 15 );
		?>
		<input type="number" min="5" max="60" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[cache_ttl_open]" value="<?php echo esc_attr( (string) $val ); ?>" class="small-text" />
		<p class="description"><?php echo esc_html__( 'Cache duration during PSX trading hours (Mon–Thu 09:30–15:30 PKT; Fri split session). Range: 5–60 min.', 'stock-prices-for-psx' ); ?></p>
		<?php
	}

	public function field_cache_ttl_closed(): void {
		$val = (int) Settings::get( 'cache_ttl_closed', 360 );
		?>
		<input type="number" min="60" max="1440" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[cache_ttl_closed]" value="<?php echo esc_attr( (string) $val ); ?>" class="small-text" />
		<p class="description"><?php echo esc_html__( 'Cache duration after market close and on weekends (default 360 min = 6 hours). Range: 60–1440 min.', 'stock-prices-for-psx' ); ?></p>
		<?php
	}

	public function field_enable_cron(): void {
		$val = (bool) Settings::get( 'enable_cron', true );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_cron]" value="1" <?php checked( $val ); ?> />
			<?php echo esc_html__( 'Keep market cache warm in the background via WP-Cron during trading hours', 'stock-prices-for-psx' ); ?>
		</label>
		<?php
	}

	public function field_enable_live_refresh(): void {
		$enabled  = (bool) Settings::get( 'enable_live_refresh', false );
		$interval = (int) Settings::get( 'live_refresh_interval', 60 );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_live_refresh]" value="1" <?php checked( $enabled ); ?> />
			<?php echo esc_html__( 'Enable lightweight REST live refresh (~1.5 KB JS) to update prices on full-page-cached sites', 'stock-prices-for-psx' ); ?>
		</label>
		<p class="description">
			<?php echo esc_html__( 'Off by default (0 KB frontend JS). Refresh interval (seconds, 30–300):', 'stock-prices-for-psx' ); ?>
			<input type="number" min="30" max="300" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[live_refresh_interval]" value="<?php echo esc_attr( (string) $interval ); ?>" class="small-text" />
		</p>
		<?php
	}

	public function field_default_symbol(): void {
		$val = (string) Settings::get( 'default_symbol', 'FABL' );
		?>
		<input type="text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[default_symbol]" value="<?php echo esc_attr( $val ); ?>" class="small-text" maxlength="20" />
		<?php
	}

	public function field_currency(): void {
		$currency = (string) Settings::get( 'currency_label', 'Rs.' );
		$decimals = (int) Settings::get( 'decimals', 2 );
		?>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[currency_label]">
			<option value="Rs." <?php selected( $currency, 'Rs.' ); ?>>Rs.</option>
			<option value="PKR" <?php selected( $currency, 'PKR' ); ?>>PKR</option>
			<option value="Rs" <?php selected( $currency, 'Rs' ); ?>>Rs</option>
		</select>
		<label style="margin-left: 12px;">
			<?php echo esc_html__( 'Decimals:', 'stock-prices-for-psx' ); ?>
			<input type="number" min="0" max="4" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[decimals]" value="<?php echo esc_attr( (string) $decimals ); ?>" class="small-text" />
		</label>
		<?php
	}

	public function field_default_theme(): void {
		$val = (string) Settings::get( 'default_theme', 'auto' );
		?>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[default_theme]">
			<option value="auto" <?php selected( $val, 'auto' ); ?>><?php echo esc_html__( 'Auto (Follow Visitor System Theme)', 'stock-prices-for-psx' ); ?></option>
			<option value="light" <?php selected( $val, 'light' ); ?>><?php echo esc_html__( 'Light', 'stock-prices-for-psx' ); ?></option>
			<option value="dark" <?php selected( $val, 'dark' ); ?>><?php echo esc_html__( 'Dark', 'stock-prices-for-psx' ); ?></option>
		</select>
		<?php
	}

	public function field_attribution(): void {
		$show = (bool) Settings::get( 'show_attribution', true );
		$text = (string) Settings::get( 'attribution_text', 'Delayed PSX market data' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[show_attribution]" value="1" <?php checked( $show ); ?> />
			<?php echo esc_html__( 'Show subtle delayed-data attribution & last-updated PKT timestamp on quote cards and indices', 'stock-prices-for-psx' ); ?>
		</label>
		<p>
			<input type="text" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[attribution_text]" value="<?php echo esc_attr( $text ); ?>" maxlength="120" />
		</p>
		<?php
	}

	public function field_topbar_enabled(): void {
		$enabled = (bool) Settings::get( 'topbar_enabled', false );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_enabled]" value="1" <?php checked( $enabled ); ?> />
			<?php echo esc_html__( 'Show a rolling PSX ticker ribbon across the top of the frontend site', 'stock-prices-for-psx' ); ?>
		</label>
		<?php
	}

	public function field_topbar_placement(): void {
		$scope    = (string) Settings::get( 'topbar_scope', 'all' );
		$position = (string) Settings::get( 'topbar_position', 'sticky' );
		?>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_scope]">
			<option value="all" <?php selected( $scope, 'all' ); ?>><?php echo esc_html__( 'Entire Site', 'stock-prices-for-psx' ); ?></option>
			<option value="front_page" <?php selected( $scope, 'front_page' ); ?>><?php echo esc_html__( 'Homepage Only', 'stock-prices-for-psx' ); ?></option>
			<option value="singular" <?php selected( $scope, 'singular' ); ?>><?php echo esc_html__( 'Posts & Pages Only', 'stock-prices-for-psx' ); ?></option>
		</select>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_position]" style="margin-left: 8px;">
			<option value="sticky" <?php selected( $position, 'sticky' ); ?>><?php echo esc_html__( 'Sticky (Stays Visible on Scroll)', 'stock-prices-for-psx' ); ?></option>
			<option value="static" <?php selected( $position, 'static' ); ?>><?php echo esc_html__( 'Static (Top of Page)', 'stock-prices-for-psx' ); ?></option>
		</select>
		<?php
	}

	public function field_topbar_source(): void {
		$preset  = (string) Settings::get( 'topbar_preset', '' );
		$symbols = (string) Settings::get( 'topbar_symbols', 'KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB' );
		$label   = (string) Settings::get( 'topbar_label', 'PSX' );
		?>
		<p style="margin-top: 0;">
			<label>
				<?php echo esc_html__( 'Badge Label:', 'stock-prices-for-psx' ); ?>
				<input type="text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_label]" value="<?php echo esc_attr( $label ); ?>" class="small-text" maxlength="24" />
			</label>
			<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_preset]" style="margin-left: 8px;">
				<option value="" <?php selected( $preset, '' ); ?>><?php echo esc_html__( 'Custom Symbols Below', 'stock-prices-for-psx' ); ?></option>
				<option value="top_volume" <?php selected( $preset, 'top_volume' ); ?>><?php echo esc_html__( 'Preset: Top Volume Stocks', 'stock-prices-for-psx' ); ?></option>
				<option value="kse100_movers" <?php selected( $preset, 'kse100_movers' ); ?>><?php echo esc_html__( 'Preset: KSE-100 Top Movers', 'stock-prices-for-psx' ); ?></option>
				<option value="kmi30" <?php selected( $preset, 'kmi30' ); ?>><?php echo esc_html__( 'Preset: KMI-30 Active Islamic', 'stock-prices-for-psx' ); ?></option>
			</select>
		</p>
		<p>
			<input type="text" class="large-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_symbols]" value="<?php echo esc_attr( $symbols ); ?>" placeholder="KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO,FABL,MCB" />
		</p>
		<p class="description"><?php echo esc_html__( 'Comma-separated PSX indices and stock tickers (up to 25). Used when "Custom Symbols Below" is selected.', 'stock-prices-for-psx' ); ?></p>
		<?php
	}

	public function field_topbar_style(): void {
		$speed = (int) Settings::get( 'topbar_speed', 34 );
		$theme = (string) Settings::get( 'topbar_theme', 'dark' );
		?>
		<label>
			<?php echo esc_html__( 'Duration (sec):', 'stock-prices-for-psx' ); ?>
			<input type="number" min="10" max="120" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_speed]" value="<?php echo esc_attr( (string) $speed ); ?>" class="small-text" />
		</label>
		<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[topbar_theme]" style="margin-left: 10px;">
			<option value="dark" <?php selected( $theme, 'dark' ); ?>><?php echo esc_html__( 'Dark Bar', 'stock-prices-for-psx' ); ?></option>
			<option value="light" <?php selected( $theme, 'light' ); ?>><?php echo esc_html__( 'Light Bar', 'stock-prices-for-psx' ); ?></option>
			<option value="auto" <?php selected( $theme, 'auto' ); ?>><?php echo esc_html__( 'Auto (Follow System)', 'stock-prices-for-psx' ); ?></option>
		</select>
		<?php
	}
}
