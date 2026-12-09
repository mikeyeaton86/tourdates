/* Gobo Pro: show-day mode. Lights up the running order and counts down to what's next. */
( function () {
	'use strict';
	function fmt( ms, L ) {
		var m = Math.max( 1, Math.ceil( ms / 60000 ) ), h = Math.floor( m / 60 );
		m = m % 60;
		return h ? h + L.h + ( m ? ' ' + m + L.m : '' ) : m + L.m;
	}
	function esc( t ) {
		var d = document.createElement( 'span' );
		d.textContent = t;
		return d.innerHTML;
	}
	function init( box ) {
		var L = JSON.parse( box.getAttribute( 'data-labels' ) || '{}' );
		var run = box.querySelector( '.gobotdp-tonight__run' );
		var items = run ? [].slice.call( run.children ) : [];
		var status = box.querySelector( '[data-status]' );
		var at = items.map( function ( li ) { return +li.getAttribute( 'data-at' ); } );
		var shift = 0;
		// Previewing: pretend it is partway through the night, so the artist sees it live.
		if ( box.hasAttribute( 'data-preview' ) && at.length ) {
			var mid = at.length > 1 ? at[ Math.max( 0, Math.floor( at.length / 2 ) - 1 ) ] + ( at[ Math.floor( at.length / 2 ) ] - at[ Math.max( 0, Math.floor( at.length / 2 ) - 1 ) ] ) * 0.7 : at[ 0 ] - 30 * 60000;
			shift = mid - Date.now();
		}
		var last = '';
		function tick() {
			var now = Date.now() + shift, cur = -1;
			at.forEach( function ( t, i ) { if ( now >= t ) { cur = i; } } );
			items.forEach( function ( li, i ) {
				li.classList.toggle( 'is-done', i < cur );
				li.classList.toggle( 'is-now', i === cur );
				li.classList.toggle( 'is-next', i === cur + 1 );
			} );
			if ( run && items.length ) {
				var tgt = items[ Math.max( 0, cur ) ];
				var p = cur < 0 ? 0 : tgt.offsetTop + tgt.offsetHeight / 2 - 10;
				if ( cur >= 0 && cur < items.length - 1 ) {
					var nx = items[ cur + 1 ], f = ( now - at[ cur ] ) / ( at[ cur + 1 ] - at[ cur ] );
					p += ( nx.offsetTop - tgt.offsetTop ) * Math.min( 1, f );
				}
				run.style.setProperty( '--t-prog', p + 'px' );
			}
			var html = '';
			var label = function ( i ) { return items[ i ].querySelector( 'span' ).textContent; };
			if ( cur + 1 < items.length && items.length ) {
				html = esc( L.in || '%1$s in %2$s' ).replace( '%1$s', esc( label( cur + 1 ) ) ).replace( '%2$s', '<b>' + esc( fmt( at[ cur + 1 ] - now, L ) ) + '</b>' );
			} else if ( items.length && now - at[ cur ] < 3 * 3600000 ) {
				html = esc( L.now || 'Now: %s' ).replace( '%s', '<b>' + esc( label( cur ) ) + '</b>' );
			} else if ( items.length ) {
				html = esc( L.done || '' );
			}
			if ( status && html !== last ) {
				status.innerHTML = html;
				last = html;
			}
		}
		tick();
		setInterval( tick, 15000 );
		window.addEventListener( 'resize', tick );
	}
	function boot() {
		[].forEach.call( document.querySelectorAll( '[data-gobotdp-tonight]' ), function ( el ) {
			if ( ! el.gobotdpOn ) {
				el.gobotdpOn = true;
				init( el );
			}
		} );
	}
	window.gobotdpTonightBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
