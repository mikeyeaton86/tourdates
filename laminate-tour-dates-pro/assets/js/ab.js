/**
 * Laminate Pro A/B tests: give each visitor one of the test's styles, remember it, and report
 * one view per visitor and whether they clicked a ticket button.
 */
( function () {
	'use strict';
	var cfg = window.lamtdpAB || {};

	function store( k, v ) {
		try {
			if ( v === undefined ) {
				return window.localStorage.getItem( k );
			}
			window.localStorage.setItem( k, v );
		} catch ( e ) {}
		return null;
	}

	function send( test, variant, event ) {
		if ( ! cfg.url ) {
			return;
		}
		var body = new URLSearchParams( { test: test, variant: variant, event: event } );
		if ( navigator.sendBeacon && navigator.sendBeacon( cfg.url, body ) ) {
			return;
		}
		try {
			fetch( cfg.url, { method: 'POST', body: body, keepalive: true, credentials: 'omit' } );
		} catch ( e ) {}
	}

	function setup( box ) {
		var test = box.getAttribute( 'data-lamtdp-ab' );
		var run = box.getAttribute( 'data-lamtdp-run' );
		var vars = [];
		try {
			vars = JSON.parse( box.getAttribute( 'data-lamtdp-variants' ) ) || [];
		} catch ( e ) {}
		if ( vars.length < 2 ) {
			box.classList.add( 'is-ready' );
			return;
		}
		var key = 'lamtdp_ab_' + test + '_' + run;
		var ids = vars.map( function ( v ) {
			return v.id;
		} );
		// ?laminate_style=style-b shows a style on purpose (for checking), without counting.
		var forced = ( window.location.search.match( /[?&]laminate_style=([^&]+)/ ) || [] )[ 1 ];
		var pick = forced && ids.indexOf( forced ) > -1 ? forced : store( key );
		if ( ids.indexOf( pick ) < 0 ) {
			pick = ids[ Math.floor( Math.random() * ids.length ) ];
			store( key, pick );
		}
		var first = vars[ 0 ], chosen = vars[ ids.indexOf( pick ) ];
		if ( chosen.id !== first.id ) {
			var drop = first.cls.split( /\s+/ ).filter( Boolean ), add = chosen.cls.split( /\s+/ ).filter( Boolean );
			box.querySelectorAll( '.lamtd' ).forEach( function ( el ) {
				drop.forEach( function ( c ) {
					el.classList.remove( c );
				} );
				add.forEach( function ( c ) {
					el.classList.add( c );
				} );
			} );
		}
		box.setAttribute( 'data-lamtdp-variant', chosen.id );
		box.classList.add( 'is-ready' );

		if ( forced || box.hasAttribute( 'data-lamtdp-nocount' ) ) {
			return;
		}
		if ( ! store( key + '_v' ) ) {
			store( key + '_v', '1' );
			send( test, chosen.id, 'view' );
		}
		box.addEventListener( 'click', function ( e ) {
			var a = e.target.closest && e.target.closest( '[data-lamtd-ticket]' );
			if ( a && ! store( key + '_c' ) ) {
				store( key + '_c', '1' );
				send( test, chosen.id, 'click' );
			}
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-lamtdp-ab]' ).forEach( setup );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
