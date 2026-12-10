/* Gobo Pro: countdown on the fan presale panel. */
( function () {
	'use strict';
	function init( el ) {
		var at = +el.getAttribute( 'data-gobotdp-clock' ), L = JSON.parse( el.getAttribute( 'data-labels' ) || '{}' ), prev = {};
		var keys = [ 'd', 'h', 'm', 's' ], cells = {};
		el.innerHTML = '';
		keys.forEach( function ( k ) {
			var c = document.createElement( 'span' );
			c.innerHTML = '<b></b><small></small>';
			c.lastChild.textContent = L[ k ] || k;
			cells[ k ] = c;
			el.appendChild( c );
		} );
		function tick() {
			var left = Math.max( 0, at - Date.now() ), v = {
				d: Math.floor( left / 864e5 ),
				h: Math.floor( left / 36e5 ) % 24,
				m: Math.floor( left / 6e4 ) % 60,
				s: Math.floor( left / 1e3 ) % 60,
			};
			cells.d.hidden = ! v.d;
			keys.forEach( function ( k ) {
				var t = k === 'd' ? String( v[ k ] ) : ( '0' + v[ k ] ).slice( -2 );
				if ( prev[ k ] !== t ) {
					cells[ k ].firstChild.textContent = t;
					if ( prev[ k ] !== undefined && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
						cells[ k ].classList.remove( 'is-tick' );
						void cells[ k ].offsetWidth;
						cells[ k ].classList.add( 'is-tick' );
					}
					prev[ k ] = t;
				}
			} );
			if ( ! left ) {
				clearInterval( timer );
				setTimeout( function () { location.reload(); }, 1500 );
			}
		}
		var timer = setInterval( tick, 1000 );
		tick();
	}
	function boot() {
		[].forEach.call( document.querySelectorAll( '[data-gobotdp-clock]' ), function ( el ) {
			if ( ! el.gobotdpOn ) {
				el.gobotdpOn = true;
				init( el );
			}
		} );
	}
	window.gobotdpPresaleBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
