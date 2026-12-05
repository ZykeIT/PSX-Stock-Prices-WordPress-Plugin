# Stock Prices for PSX — WordPress Plugin

A lightweight, responsive **WordPress 6.6–7.1** plugin (PHP 8.0+) for displaying live/delayed **Pakistan Stock Exchange (PSX)** stock prices, rich quote cards, market indices (`KSE-100`, `KMI-30`, `KSE-30`, `ALLSHR`, `KMIALLSHR`), scrolling ticker tapes, and pure inline SVG sparklines.

Inspired by the PSX Data Portal (`dps.psx.com.pk`) batch-scraping architecture pioneered in [OpenKhazana](https://github.com/Khashif-Finance/OpenKhazana).

---

## Highlights

- **WordPress 7.1 & WordPress.org Ready** — Built with strict output escaping, WordPress HTTP API (`wp_remote_get()`), Block API v3 (`block.json`), zero external CDNs, clean `uninstall.php`, and trademark-compliant slug `stock-prices-for-psx`.
- **Site-Wide Top Bar Rolling Ticker** — Enable a sleek sticky or static PSX ticker ribbon site-wide, on the homepage, or on posts/pages from **Settings → PSX Stock Prices** (0 KB JS, automatic WordPress Admin Bar offset, customizable badge label, custom tickers or dynamic presets).
- **Ultra-Lightweight Frontend** — **0 KB frontend JS** by default (pure inline SVG sparklines + pure CSS scrolling ticker tape with `prefers-reduced-motion` support) and ~6 KB scoped CSS enqueued **only** on pages rendering a PSX block, shortcode, or top bar ticker.
- **Smart PKT Market-Hours Caching** — Batch-fetches all ~500 PSX equities + 18 market indices in a single pass with the `window.__ps._k` → `X-Req-Id` handshake, adapts cache TTL to official PSX trading hours (Mon–Thu `09:30–15:30` PKT, Fri split session), warms caches via WP-Cron, and serves last-known-good stale snapshots if upstream fails (errors are never cached).
- **Opt-In REST Live Refresh** — Toggle a ~1.5 KB vanilla JS poller in Settings to refresh prices cleanly on full-page-cached WordPress sites.
- **Cloud-Host Auto-Fallback & Pluggable Providers** — Uses an automatic provider chain by default: tries **PSX DPS** (`dps.psx.com.pk`) first and automatically falls back (with a 6-hour cooldown) to **TradingView PSX Scanner** (`scanner.tradingview.com` — 484 PSX equities + major indices matching PSX DPS to the paisa) whenever shared/cloud hosting datacenter IPs hit DOSarrest WAF HTTP 462 blocks. Quote cards automatically render pure inline SVG sparklines when DPS/OpenKhazana timeseries is available, or a sleek `1W`–`1Y` Multi-Period Performance Strip on cloud fallback, with bundled official KSE-100 / KMI-30 / Shariah badge metadata. Also supports self-hosted **OpenKhazana** APIs, custom JSON feeds, and PHP filter hooks (`spfpsx_data_provider`, `spfpsx_quote_data`, `spfpsx_index_membership`).

---

## Gutenberg Blocks & Shortcodes

Search **PSX** in the WordPress Block Editor (all 4 blocks support live server-rendered preview), or use shortcodes anywhere:

| Widget | Gutenberg Block | Shortcode Example |
|---|---|---|
| **Inline Stock Price** | `stock-prices-for-psx/price` | `[psx_price symbol="FABL" show_symbol="yes" show_change="yes"]` |
| **Rich Quote Card + SVG Sparkline** | `stock-prices-for-psx/quote-card` | `[psx_quote symbol="MEBL" show_chart="yes" chart_range="1M" show_ohlcv="yes" show_badges="yes"]` |
| **Scrolling Market Ticker Tape** | `stock-prices-for-psx/ticker` | `[psx_ticker symbols="KSE100,KMI30,OGDC,MEBL,LUCK,SYS,HUBC,ENGRO" speed="32"]` |
| **Preset Dynamic Ticker** | `stock-prices-for-psx/ticker` | `[psx_ticker preset="top_volume" limit="10"]` (`top_volume`, `kse100_movers`, `kmi30`) |
| **Market Indices Widget** | `stock-prices-for-psx/indices` | `[psx_indices indices="KSE100,KMI30,KSE30,ALLSHR,KMIALLSHR" layout="grid"]` |
| **v1.0 Backward-Compatible Alias** | — | `[fetch_psx_stock_price_with_cache symbol="FABL"]` |

All blocks and shortcodes accept `theme="auto"`, `theme="light"`, or `theme="dark"`.

---

## Installation

### Option 1: Install from GitHub Release / Archive ZIP
1. Download the latest Release ZIP from GitHub (or generate a clean archive directly via `git archive --format=zip --prefix=stock-prices-for-psx/ HEAD -o stock-prices-for-psx.zip` — `.gitattributes` automatically excludes all dev/test files).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate.
3. Visit **Settings → PSX Stock Prices** to configure cache lifetimes, currency display, theme, optional **Site-Wide Top Bar Rolling Ticker**, or an optional OpenKhazana API URL.

### Option 2: Direct Clone (Zero Build Step)
No `npm` or `composer` build is required for production use:
```bash
git clone https://github.com/ZykeIT/PSX-Stock-Prices-WordPress-Plugin.git wp-content/plugins/stock-prices-for-psx
```

---

## Developer Hooks

```php
// Supply a custom licensed or self-hosted ProviderInterface implementation:
add_filter( 'spfpsx_data_provider', function ( \StockPricesForPSX\Providers\ProviderInterface $provider ) {
    return $provider;
} );

// Adjust or enrich a normalized stock quote before rendering:
add_filter( 'spfpsx_quote_data', function ( array $quote, string $symbol ) {
    return $quote;
}, 10, 2 );
```

---

## Local Development, Testing & Packaging

```bash
# Install dev dependencies (PHPUnit)
composer install

# Run PHP syntax check across all files + PHPUnit test suite
composer lint
composer test
```

---

## Disclaimer & External Data Notice

Market quotes, indices, and historical bars are provided for informational and educational display only and do not constitute investment or financial advice. By default, the plugin queries publicly accessible pages on `https://dps.psx.com.pk` server-side with polite batch caching (no visitor data or PII is sent). Site owners using PSX data for commercial redistribution should review PSX's Terms of Use and obtain appropriate market data licensing from PSX (`marketdatarequest@psx.com.pk`), or connect a licensed feed via the pluggable provider settings.

## Author, Contributors & License

- **Author:** [ZykeIT](https://github.com/ZykeIT)
- **Contributor:** **Khashif Finance** (`khashif.finance@gmail.com`)

Licensed under **GPL-2.0-or-later** — see [LICENSE](./LICENSE).
