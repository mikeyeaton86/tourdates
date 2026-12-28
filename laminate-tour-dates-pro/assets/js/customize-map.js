/**
 * Laminate Pro: the tour map's part of the on-page Customize panel. Draws the map with the panel's unsaved values.
 *
 * @package LaminateTourDatesPro
 */
( function () {
	'use strict';
	var last = null;

	function maps( fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-lamtdp-map]' ), fn );
	}
	function dress( m, v, all ) {
		for ( var i = 0; i < m.style.length; i++ ) {
			var name = m.style[ i ];
			if ( name.indexOf( '--lamtdp-' ) === 0 && all.indexOf( name.slice( 9 ) ) >= 0 && ! v[ 'c_' + name.slice( 9 ) ] ) {
				m.style.removeProperty( name );
				i--;
			}
		}
		Object.keys( v ).forEach( function ( k ) {
			if ( k.indexOf( 'c_' ) === 0 && v[ k ] ) {
				m.style.setProperty( '--lamtdp-' + k.slice( 2 ), v[ k ] );
			}
		} );
		var look = { style: v.style, grid: +v.grid, land: +v.land, dot: +v.dot, glow: +v.glow };
		if ( typeof m.lamtdpLook === 'function' ) {
			m.lamtdpLook( look );
			return;
		}
		// Not started yet: it reads data-look when it starts.
		try {
			m.setAttribute( 'data-look', JSON.stringify( Object.assign( JSON.parse( m.getAttribute( 'data-look' ) || '{}' ), look ) ) );
		} catch ( e ) { /* Leave it as the page made it. */ }
	}
	document.addEventListener( 'lamtd:look', function ( e ) {
		var v = e.detail.now.map, sig = JSON.stringify( [ v, e.detail.palette ] );
		// The map paints its colours itself, so it also needs telling when the design colours change.
		if ( ! v || sig === last ) {
			return;
		}
		var first = last === null;
		last = sig;
		if ( first && JSON.stringify( v ) === JSON.stringify( e.detail.page.map ) ) {
			return;
		}
		maps( function ( m ) {
			dress( m, v, [ 'land', 'lit', 'globe', 'glow', 'label', 'r1', 'r2', 'r3', 'r4' ] );
		} );
	} );
	// The server has written the dates another way: use its wording on the map too.
	document.addEventListener( 'lamtd:redraw', function ( e ) {
		var days = {};
		Array.prototype.forEach.call( e.detail.doc.querySelectorAll( '[data-lamtdp-map]' ), function ( m ) {
			JSON.parse( m.getAttribute( 'data-pins' ) || '[]' ).forEach( function ( p ) {
				days[ p.day || p.iso ] = p.date;
			} );
		} );
		maps( function ( m ) {
			if ( typeof m.lamtdpDates === 'function' ) {
				m.lamtdpDates( function ( ymd ) {
					return days[ ymd ] || ymd;
				} );
			}
		} );
	} );
}() );
