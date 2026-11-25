/**
 * Lightweight optional REST live-refresh client for Stock Prices for PSX.
 * Enqueued ONLY when "Enable Live Refresh on Cached Pages" is enabled in Settings.
 */
( function () {
	'use strict';

	var cfg = window.spfpsxConfig;
	if ( ! cfg || ! cfg.restUrl || ! window.fetch ) {
		return;
	}

	var nodes = Array.prototype.slice.call( document.querySelectorAll( '[data-spfpsx-live][data-symbol]' ) );
	if ( ! nodes.length ) {
		return;
	}

	var decimals = typeof cfg.decimals === 'number' ? cfg.decimals : 2;
	var currency = String( cfg.currency || 'Rs.' );

	function fmtNum( n ) {
		return Number( n || 0 ).toLocaleString( 'en-US', {
			minimumFractionDigits: decimals,
			maximumFractionDigits: decimals
		} );
	}

	function fmtPct( p ) {
		var num = Number( p || 0 );
		return ( num > 0 ? '+' : '' ) + num.toFixed( 2 ) + '%';
	}

	function arrow( chg, pct ) {
		if ( chg > 0 || pct > 0 ) return '▲';
		if ( chg < 0 || pct < 0 ) return '▼';
		return '•';
	}

	function dirClass( chg, pct ) {
		if ( chg > 0 || pct > 0 ) return 'spfpsx-is-up';
		if ( chg < 0 || pct < 0 ) return 'spfpsx-is-down';
		return 'spfpsx-is-flat';
	}

	function updateNode( el, row, isIndex ) {
		var priceEl = el.querySelector( '[data-spfpsx-field="price"]' );
		if ( priceEl ) {
			var showCur = ! isIndex && el.getAttribute( 'data-show-currency' ) !== '0';
			priceEl.textContent = ( showCur ? currency + ' ' : '' ) + fmtNum( row.price );
		}

		var dir = dirClass( row.change, row.change_pct );
		var chgPctEl = el.querySelector( '[data-spfpsx-field="change_pct"]' );
		if ( chgPctEl ) {
			chgPctEl.textContent = arrow( row.change, row.change_pct ) + ' ' + fmtPct( row.change_pct );
			chgPctEl.classList.remove( 'spfpsx-is-up', 'spfpsx-is-down', 'spfpsx-is-flat' );
			chgPctEl.classList.add( dir );
		}

		var chgFullEl = el.querySelector( '[data-spfpsx-field="change_full"]' );
		if ( chgFullEl ) {
			var signedChg = ( row.change > 0 ? '+' : '' ) + fmtNum( row.change );
			chgFullEl.textContent = arrow( row.change, row.change_pct ) + ' ' + signedChg + ' (' + fmtPct( row.change_pct ) + ')';
			chgFullEl.classList.remove( 'spfpsx-is-up', 'spfpsx-is-down', 'spfpsx-is-flat' );
			chgFullEl.classList.add( dir );
		}
	}

	function refresh() {
		if ( document.hidden ) {
			return;
		}
		var seen = {};
		var symbols = [];
		nodes.forEach( function ( el ) {
			var sym = ( el.getAttribute( 'data-symbol' ) || '' ).toUpperCase();
			if ( sym && ! seen[ sym ] ) {
				seen[ sym ] = true;
				symbols.push( sym );
			}
		} );

		if ( ! symbols.length ) {
			return;
		}

		var url = cfg.restUrl + 'quotes?symbols=' + encodeURIComponent( symbols.slice( 0, 25 ).join( ',' ) );
		window.fetch( url, { credentials: 'same-origin' } )
			.then( function ( r ) { return r.ok ? r.json() : null; } )
			.then( function ( payload ) {
				if ( ! payload ) {
					return;
				}
				var quotes  = payload.quotes || {};
				var indices = payload.indices || {};
				nodes.forEach( function ( el ) {
					var sym  = ( el.getAttribute( 'data-symbol' ) || '' ).toUpperCase();
					var mode = el.getAttribute( 'data-spfpsx-live' );
					if ( 'index' === mode && indices[ sym ] ) {
						updateNode( el, indices[ sym ], true );
					} else if ( quotes[ sym ] ) {
						updateNode( el, quotes[ sym ], false );
					} else if ( indices[ sym ] ) {
						updateNode( el, indices[ sym ], true );
					}
				} );
			} )
			.catch( function () {
				// Fail silently; SSR snapshot remains visible.
			} );
	}

	var intervalMs = Math.max( 30000, Number( cfg.interval || 60000 ) );
	refresh();
	window.setInterval( refresh, intervalMs );
} )();
