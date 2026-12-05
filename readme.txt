=== Stock Prices for PSX ===
Contributors: zykeit, khashiffinance
Tags: psx, pakistan stock exchange, stock prices, kse100, stock ticker
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, responsive Pakistan Stock Exchange (PSX) stock prices, rich quote cards, market indices, scrolling ticker tape, and pure SVG sparklines.

== Description ==

**Stock Prices for PSX** brings Pakistan Stock Exchange (PSX) equity prices, market indices (`KSE100`, `KMI30`, `KSE30`, `ALLSHR`, `KMIALLSHR`), scrolling ticker tapes, and inline SVG price sparklines into WordPress posts, pages, and templates—built for speed, modern Block Editor compatibility, and zero frontend bloat.

### Key Features

* **Four Native Gutenberg Blocks (Block API v3)** — Live server-rendered previews directly inside the WordPress Block Editor (`PSX Inline Stock Price`, `PSX Stock Quote Card`, `PSX Scrolling Ticker Tape`, `PSX Market Indices`).
* **Clean Shortcodes + v1.0 Backward Compatibility** — Works seamlessly in Block Editor, Classic Editor, Elementor, Divi, and widgets (`[psx_price]`, `[psx_quote]`, `[psx_ticker]`, `[psx_indices]`, plus legacy `[fetch_psx_stock_price_with_cache]`).
* **Site-Wide Top Bar Rolling Ticker** — Optional one-click sticky or static PSX ticker ribbon across your entire site, homepage, or posts/pages with automatic WordPress Admin Bar spacing and zero JavaScript.
* **Zero Frontend JavaScript by Default** — Sparkline charts are rendered as crisp, responsive inline SVGs and ticker tapes run on pure CSS with `prefers-reduced-motion` support. Scoped CSS (~6 KB) loads only on pages containing a PSX block, shortcode, or top bar ticker.
* **Smart PKT Market-Hours Caching** — Batch-fetches all PSX equities and indices via WordPress's native HTTP API (`wp_remote_get()`), refreshes more frequently during official PSX trading sessions (Mon–Thu 09:30–15:30 PKT; Fri split session), caches longer after market close/weekends, warms caches via WP-Cron, and serves a last-known-good stale fallback if upstream data is temporarily unavailable.
* **Opt-In Live Browser Refresh** — Sites using aggressive full-page caching can optionally enable a tiny (~1.5 KB) REST-backed refresh script in Settings.
* **Shariah & Benchmark Badges** — Displays Shariah (`KMI`), `KSE-100`, `KMI-30`, and `ETF` indicators alongside OHLCV day-range bars.
* **Pluggable Data Providers & Cloud-Host Auto-Fallback** — Defaults to an automatic chain: tries PSX Data Portal (`dps.psx.com.pk`) first and seamlessly falls back to TradingView's public PSX scanner (`scanner.tradingview.com`) when a shared/cloud hosting IP is blocked by DOSarrest WAF (e.g., HTTP 462), rendering a responsive multi-period performance strip (`1W`–`1Y`) alongside bundled PSX Shariah/KSE-100/KMI-30 constituent badges. Also supports self-hosted **OpenKhazana** APIs, custom JSON feeds, and PHP filter hooks (`spfpsx_data_provider`, `spfpsx_quote_data`, `spfpsx_index_membership`).

### Shortcode Examples

* Inline price: `[psx_price symbol="FABL" show_symbol="yes" show_change="yes"]`
* Rich quote card with SVG sparkline: `[psx_quote symbol="MEBL" show_chart="yes" chart_range="1M" show_ohlcv="yes" show_badges="yes"]`
* Scrolling ticker tape: `[psx_ticker symbols="KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO" speed="32"]`
* Dynamic preset ticker: `[psx_ticker preset="top_volume" limit="10"]` (also supports `kse100_movers` and `kmi30`)
* Market indices: `[psx_indices indices="KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR" layout="grid"]`
* Legacy v1.0 alias: `[fetch_psx_stock_price_with_cache symbol="FABL"]`

== External Services ==

This plugin connects to external market data endpoints from your WordPress server (never sending visitor PII, cookies, or site tracking data) to retrieve Pakistan Stock Exchange (PSX) quotes, indices, and historical price series:

1. **Pakistan Stock Exchange Data Portal (PSX DPS)** — `https://dps.psx.com.pk`
   * **What is retrieved:** Publicly displayed market watch tables (`/market-watch`), symbol metadata (`/symbols`), index levels (`/indices`), company quote fallback (`/company/{SYMBOL}`), and chart timeseries (`/timeseries/eod/{SYMBOL}`, `/timeseries/int/{SYMBOL}`).
   * **When it is called:** Server-side only when the smart cache expires (default 15 minutes during PSX trading hours; 6 hours after close/weekends) or when an administrator clicks **Refresh Market Data Now**.
   * **Data sent:** Standard HTTP request headers only. No WordPress user data, visitor IP addresses, or analytics are transmitted.
   * **Service Terms & Notice:** Provided by Pakistan Stock Exchange Limited (`https://dps.psx.com.pk`). Site owners are responsible for ensuring their display of PSX market data complies with PSX's Terms of Use and Data Legal Notice (for commercial redistribution licenses, contact `marketdatarequest@psx.com.pk`).

2. **TradingView Public Market Scanner** — `https://scanner.tradingview.com` (Automatic cloud-hosting fallback or selectable primary)
   * **What is retrieved:** Batch PSX equity quotes (`POST /pakistan/scan`) and major PSX index levels (`POST /global/scan` for `PSX:KSE100`, `PSX:KMI30`, `PSX:KSE30`, `PSX:ALLSHR`, `PSX:KMIALLSHR`, `PSX:BKTI`, `PSX:OGTI`, `PSX:PSXDIV20`), including OHLCV and `1W`/`1M`/`3M`/`6M`/`1Y` performance figures.
   * **When it is called:** Server-side only when PSX DPS is blocked/unreachable on your hosting server (such as HTTP 462 WAF responses on datacenter IPs) or when **TradingView PSX Scanner** is selected in Settings.
   * **Data sent:** Only the JSON column/ticker query payload. Zero WordPress user data, visitor IPs, cookies, or tracking identifiers are sent.
   * **Terms & Privacy:** Subject to TradingView's Terms of Use (`https://www.tradingview.com/policies/`) and Privacy Policy (`https://www.tradingview.com/privacy-policy/`).

3. **Optional Custom / OpenKhazana API Feed** (Disabled by default)
   * If you switch the provider in **Settings → PSX Stock Prices** to **OpenKhazana API / Custom JSON Feed**, the plugin requests market data from the HTTPS URL you explicitly configure (e.g., your own self-hosted OpenKhazana instance or licensed market feed).

== Installation ==

1. Upload the `stock-prices-for-psx` folder to `/wp-content/plugins/` or install via **Plugins → Add New → Upload Plugin**.
2. Activate **Stock Prices for PSX** in the WordPress Plugins screen.
3. Visit **Settings → PSX Stock Prices** to review cache lifetimes, currency format, theme mode, and click **Refresh Market Data Now** to verify connectivity.
4. Insert any **PSX** block in the Block Editor or add a shortcode such as `[psx_quote symbol="MEBL"]`.

== Frequently Asked Questions ==

= Does this plugin slow down my website? =

No. All ~500 PSX equities and 18 market indices are cached together in a single batch snapshot via WordPress Transients (with optional WP-Cron background warmup). Frontend CSS (~5 KB) loads only on pages that use a PSX block or shortcode, sparklines are pure inline SVG, and frontend JavaScript is 0 KB unless you enable live browser refresh.

= What happens if PSX DPS is temporarily down or slow? =

Errors are never cached. The plugin automatically falls back to the last-known-good cached snapshot so your posts and pages stay intact, and logs the warning in **Settings → PSX Stock Prices**.

= Is this compatible with full-page caching plugins (WP Rocket, LiteSpeed, Cloudflare)? =

Yes. Enable **Live Browser Refresh** in **Settings → PSX Stock Prices** to load a ~1.5 KB script that refreshes visible prices from the plugin's cache-backed WordPress REST endpoint without bypassing your page cache.

= Will my old v1.0 `[fetch_psx_stock_price_with_cache]` shortcode still work? =

Yes. It is preserved as a fully escaped, cache-backed backward-compatible alias.

= Can I use a self-hosted OpenKhazana backend or my own licensed PSX feed? =

Yes. In **Settings → PSX Stock Prices**, switch the provider to **OpenKhazana API / Custom JSON Feed** and enter your HTTPS base URL, or hook into the `spfpsx_data_provider` PHP filter.

== Changelog ==

= 2.0.0 =
* Full modern rewrite targeting WordPress 6.6–7.1 and PHP 8.0+.
* Renamed plugin and slug to `Stock Prices for PSX` (`stock-prices-for-psx`) for WordPress.org Guideline #17 compliance.
* Replaced per-symbol regex scraping with OpenKhazana-inspired batch PSX DPS fetching (`/symbols`, `/market-watch`, `/indices`, `/timeseries/*`, `/company/{SYM}` fallback) via `wp_remote_get()` and `DOMDocument`/`DOMXPath`.
* Added smart PKT trading-hours TTL, WP-Cron background warmup, and stale-while-error fallback (errors are never cached).
* Added 4 zero-build Block API v3 Gutenberg blocks, 4 new shortcodes (`[psx_price]`, `[psx_quote]`, `[psx_ticker]`, `[psx_indices]`), a site-wide sticky/static **Top Bar Rolling Ticker**, and preserved `[fetch_psx_stock_price_with_cache]`.
* Added pure inline SVG sparklines, graceful `1W`–`1Y` multi-period performance strip on TradingView cloud fallback, bundled official PSX constituent badges, scoped Light/Dark/Auto CSS, opt-in REST live-refresh, pluggable OpenKhazana/Custom API provider, Admin Settings & Diagnostics dashboard, and clean `uninstall.php`.

= 1.0.0 =
* Initial draft shortcode `[fetch_psx_stock_price_with_cache]` with 12-hour transient caching.

== Upgrade Notice ==

= 2.0.0 =
Major rewrite for WordPress 6.6–7.1 and PHP 8.0+ featuring Gutenberg blocks, batch PKT-aware caching, pure SVG sparklines, and full output escaping. Legacy `[fetch_psx_stock_price_with_cache]` shortcodes continue to work automatically.
