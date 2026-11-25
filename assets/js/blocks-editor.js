/**
 * Zero-build Block API v3 registrations for Stock Prices for PSX.
 * Uses native WordPress globals (`wp.blocks`, `wp.blockEditor`, `wp.components`, `wp.serverSideRender`).
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el                = wp.element.createElement;
	var Fragment          = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var PanelBody         = wp.components.PanelBody;
	var TextControl       = wp.components.TextControl;
	var ToggleControl     = wp.components.ToggleControl;
	var SelectControl     = wp.components.SelectControl;
	var RangeControl      = wp.components.RangeControl;
	var ServerSideRender  = wp.serverSideRender;
	var __                = wp.i18n.__;

	var THEME_OPTIONS = [
		{ label: __( 'Auto (Follow System)', 'stock-prices-for-psx' ), value: 'auto' },
		{ label: __( 'Light', 'stock-prices-for-psx' ), value: 'light' },
		{ label: __( 'Dark', 'stock-prices-for-psx' ), value: 'dark' }
	];

	var RANGE_OPTIONS = [
		{ label: __( '1 Day (Intraday)', 'stock-prices-for-psx' ), value: '1D' },
		{ label: __( '1 Week', 'stock-prices-for-psx' ), value: '1W' },
		{ label: __( '1 Month', 'stock-prices-for-psx' ), value: '1M' },
		{ label: __( '3 Months', 'stock-prices-for-psx' ), value: '3M' },
		{ label: __( '6 Months', 'stock-prices-for-psx' ), value: '6M' },
		{ label: __( '1 Year', 'stock-prices-for-psx' ), value: '1Y' }
	];

	function cleanSymbol( value ) {
		return String( value || '' ).toUpperCase().replace( /[^A-Z0-9\-]/g, '' ).slice( 0, 20 );
	}

	// 1. Inline Stock Price Block
	registerBlockType( 'stock-prices-for-psx/price', {
		edit: function ( props ) {
			var attrs       = props.attributes;
			var setAttrs    = props.setAttributes;
			var blockProps  = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Stock Price Settings', 'stock-prices-for-psx' ), initialOpen: true },
						el( TextControl, {
							label: __( 'PSX Ticker Symbol', 'stock-prices-for-psx' ),
							help: __( 'Example: FABL, MEBL, OGDC, LUCK, SYS', 'stock-prices-for-psx' ),
							value: attrs.symbol,
							onChange: function ( val ) {
								setAttrs( { symbol: cleanSymbol( val ) } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show Ticker Symbol', 'stock-prices-for-psx' ),
							checked: !! attrs.showSymbol,
							onChange: function ( val ) {
								setAttrs( { showSymbol: !! val } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show Currency Label', 'stock-prices-for-psx' ),
							checked: !! attrs.showCurrency,
							onChange: function ( val ) {
								setAttrs( { showCurrency: !! val } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show Change %', 'stock-prices-for-psx' ),
							checked: !! attrs.showChange,
							onChange: function ( val ) {
								setAttrs( { showChange: !! val } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Color Theme', 'stock-prices-for-psx' ),
							value: attrs.theme || 'auto',
							options: THEME_OPTIONS,
							onChange: function ( val ) {
								setAttrs( { theme: val } );
							}
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'stock-prices-for-psx/price',
						attributes: attrs
					} )
				)
			);
		},
		save: function () {
			return null;
		}
	} );

	// 2. Rich Stock Quote Card Block
	registerBlockType( 'stock-prices-for-psx/quote-card', {
		edit: function ( props ) {
			var attrs      = props.attributes;
			var setAttrs   = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Quote Card Settings', 'stock-prices-for-psx' ), initialOpen: true },
						el( TextControl, {
							label: __( 'PSX Ticker Symbol', 'stock-prices-for-psx' ),
							help: __( 'Enter any PSX symbol (e.g., MEBL, OGDC, LUCK, HUBC).', 'stock-prices-for-psx' ),
							value: attrs.symbol,
							onChange: function ( val ) {
								setAttrs( { symbol: cleanSymbol( val ) } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show Inline SVG Sparkline', 'stock-prices-for-psx' ),
							checked: !! attrs.showChart,
							onChange: function ( val ) {
								setAttrs( { showChart: !! val } );
							}
						} ),
						attrs.showChart ? el( SelectControl, {
							label: __( 'Chart Timeframe', 'stock-prices-for-psx' ),
							value: attrs.chartRange || '1M',
							options: RANGE_OPTIONS,
							onChange: function ( val ) {
								setAttrs( { chartRange: val } );
							}
						} ) : null,
						el( ToggleControl, {
							label: __( 'Show Day Range & OHLCV Stats', 'stock-prices-for-psx' ),
							checked: !! attrs.showOhlcv,
							onChange: function ( val ) {
								setAttrs( { showOhlcv: !! val } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show Shariah & Index Badges', 'stock-prices-for-psx' ),
							checked: !! attrs.showBadges,
							onChange: function ( val ) {
								setAttrs( { showBadges: !! val } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Color Theme', 'stock-prices-for-psx' ),
							value: attrs.theme || 'auto',
							options: THEME_OPTIONS,
							onChange: function ( val ) {
								setAttrs( { theme: val } );
							}
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'stock-prices-for-psx/quote-card',
						attributes: attrs
					} )
				)
			);
		},
		save: function () {
			return null;
		}
	} );

	// 3. Scrolling Market Ticker Tape Block
	registerBlockType( 'stock-prices-for-psx/ticker', {
		edit: function ( props ) {
			var attrs      = props.attributes;
			var setAttrs   = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Ticker Tape Settings', 'stock-prices-for-psx' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Symbol Source', 'stock-prices-for-psx' ),
							value: attrs.preset || '',
							options: [
								{ label: __( 'Custom Symbol List', 'stock-prices-for-psx' ), value: '' },
								{ label: __( 'Preset: Top Volume Stocks', 'stock-prices-for-psx' ), value: 'top_volume' },
								{ label: __( 'Preset: KSE-100 Top Movers', 'stock-prices-for-psx' ), value: 'kse100_movers' },
								{ label: __( 'Preset: KMI-30 Active Islamic', 'stock-prices-for-psx' ), value: 'kmi30' }
							],
							onChange: function ( val ) {
								setAttrs( { preset: val } );
							}
						} ),
						! attrs.preset ? el( TextControl, {
							label: __( 'Symbols (Comma-Separated)', 'stock-prices-for-psx' ),
							help: __( 'Mix indices and stocks, e.g., KSE100,KMI30,OGDC,MEBL,LUCK,SYS', 'stock-prices-for-psx' ),
							value: attrs.symbols,
							onChange: function ( val ) {
								setAttrs( { symbols: val } );
							}
						} ) : el( RangeControl, {
							label: __( 'Number of Preset Stocks', 'stock-prices-for-psx' ),
							value: attrs.limit || 10,
							min: 3,
							max: 25,
							onChange: function ( val ) {
								setAttrs( { limit: val } );
							}
						} ),
						el( RangeControl, {
							label: __( 'Scroll Duration (Seconds)', 'stock-prices-for-psx' ),
							help: __( 'Higher value = slower scroll speed.', 'stock-prices-for-psx' ),
							value: attrs.speed || 32,
							min: 10,
							max: 120,
							onChange: function ( val ) {
								setAttrs( { speed: val } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Pause on Hover', 'stock-prices-for-psx' ),
							checked: !! attrs.pauseOnHover,
							onChange: function ( val ) {
								setAttrs( { pauseOnHover: !! val } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Color Theme', 'stock-prices-for-psx' ),
							value: attrs.theme || 'auto',
							options: THEME_OPTIONS,
							onChange: function ( val ) {
								setAttrs( { theme: val } );
							}
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'stock-prices-for-psx/ticker',
						attributes: attrs
					} )
				)
			);
		},
		save: function () {
			return null;
		}
	} );

	// 4. Market Indices Block
	registerBlockType( 'stock-prices-for-psx/indices', {
		edit: function ( props ) {
			var attrs      = props.attributes;
			var setAttrs   = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'PSX Indices Settings', 'stock-prices-for-psx' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Indices (Comma-Separated)', 'stock-prices-for-psx' ),
							help: __( 'Available: KSE100, KMI30, KSE30, ALLSHR, KMIALLSHR, BKTI, OGTI, PSXDIV20', 'stock-prices-for-psx' ),
							value: attrs.indices,
							onChange: function ( val ) {
								setAttrs( { indices: val } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Layout', 'stock-prices-for-psx' ),
							value: attrs.layout || 'grid',
							options: [
								{ label: __( 'Responsive Card Grid', 'stock-prices-for-psx' ), value: 'grid' },
								{ label: __( 'Compact Horizontal Strip', 'stock-prices-for-psx' ), value: 'strip' }
							],
							onChange: function ( val ) {
								setAttrs( { layout: val } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Show PKT Market Open/Closed Header', 'stock-prices-for-psx' ),
							checked: !! attrs.showStatus,
							onChange: function ( val ) {
								setAttrs( { showStatus: !! val } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Color Theme', 'stock-prices-for-psx' ),
							value: attrs.theme || 'auto',
							options: THEME_OPTIONS,
							onChange: function ( val ) {
								setAttrs( { theme: val } );
							}
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'stock-prices-for-psx/indices',
						attributes: attrs
					} )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
