/**
 * Laminate Pro: Tour map look settings. Colour sliders and a live preview.
 *
 * @package LaminateTourDatesPro
 */
( function () {
	'use strict';
	var root = document.querySelector( '[data-lamtdp-look]' );
	if ( ! root ) {
		return;
	}
	var form = root.closest( 'form' );
	var FALL = { land: 'muted', lit: 'accent', globe: 'bg', glow: 'accent', label: 'text', r1: 'grad1', r2: 'grad2', r3: 'grad3', r4: 'grad4' };

	function clamp( v, a, b ) {
		return Math.max( a, Math.min( b, v ) );
	}
	function toRgb( css ) {
		var n = ( css.match( /[\d.]+/g ) || [ 0, 0, 0 ] ).map( Number );
		if ( /^color\(/.test( css ) ) {
			n = [ n[ 0 ] * 255, n[ 1 ] * 255, n[ 2 ] * 255, n.length > 3 ? n[ 3 ] : 1 ];
		}
		return { r: n[ 0 ], g: n[ 1 ], b: n[ 2 ], a: n.length > 3 ? n[ 3 ] : 1 };
	}
	function rgbToHsl( c ) {
		var r = c.r / 255, g = c.g / 255, b = c.b / 255, mx = Math.max( r, g, b ), mn = Math.min( r, g, b ), h = 0, s = 0, l = ( mx + mn ) / 2;
		if ( mx !== mn ) {
			var d = mx - mn;
			s = l > 0.5 ? d / ( 2 - mx - mn ) : d / ( mx + mn );
			h = mx === r ? ( g - b ) / d + ( g < b ? 6 : 0 ) : mx === g ? ( b - r ) / d + 2 : ( r - g ) / d + 4;
			h *= 60;
		}
		return { h: h, s: s * 100, l: l * 100, a: c.a * 100 };
	}
	function hslToRgb( h, s, l ) {
		s /= 100;
		l /= 100;
		var k = function ( n ) {
			return ( n + h / 30 ) % 12;
		}, a = s * Math.min( l, 1 - l ), f = function ( n ) {
			return l - a * Math.max( -1, Math.min( k( n ) - 3, Math.min( 9 - k( n ), 1 ) ) );
		};
		return [ Math.round( f( 0 ) * 255 ), Math.round( f( 8 ) * 255 ), Math.round( f( 4 ) * 255 ) ];
	}
	function hex( rgb ) {
		return '#' + rgb.map( function ( v ) {
			return ( '0' + v.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}
	function design( key ) {
		var map = document.querySelector( '.lamtdp-map-preview [data-lamtdp-map]' ) || document.body, i = document.createElement( 'i' );
		i.style.display = 'none';
		i.style.color = 'var(--lamtd-' + FALL[ key ] + ')';
		map.appendChild( i );
		var c = getComputedStyle( i ).color;
		i.remove();
		return c;
	}

	// One colour: a swatch that opens hue, saturation, lightness and opacity sliders.
	var L = { h: 'Hue', s: 'Saturation', l: 'Lightness', a: 'Opacity', hex: 'Colour code', reset: 'Use my design colour', own: 'Design colour' };
	try {
		Object.assign( L, JSON.parse( root.getAttribute( 'data-l10n' ) || '{}' ) );
	} catch ( e ) {}
	root.querySelectorAll( '[data-lamtdp-colour]' ).forEach( function ( el ) {
		var key = el.getAttribute( 'data-key' ), input = el.querySelector( 'input' ), head = el.querySelector( '.lamtdp-colour__head' ), panel = el.querySelector( '.lamtdp-colour__panel' );
		var sw = el.querySelector( '.lamtdp-colour__swatch' ), val = el.querySelector( '[data-val]' ), hsl;
		panel.innerHTML = [ 'h', 's', 'l', 'a' ].map( function ( k ) {
			var max = 'h' === k ? 360 : 100;
			return '<label class="lamtdp-slide lamtdp-slide--' + k + '"><span>' + L[ k ] + '</span><input type="range" min="0" max="' + max + '" step="1" data-k="' + k + '"><output></output></label>';
		} ).join( '' ) + '<div class="lamtdp-colour__row"><label class="lamtdp-named"><b>' + L.hex + '</b><input type="text" class="lamtdp-colour__hex" spellcheck="false"></label><button type="button" class="button-link" data-reset>' + L.reset + '</button></div>';
		var R = {};
		panel.querySelectorAll( '[data-k]' ).forEach( function ( r ) {
			R[ r.getAttribute( 'data-k' ) ] = r;
		} );
		var hexIn = panel.querySelector( '.lamtdp-colour__hex' );
		function seed() {
			hsl = rgbToHsl( toRgb( input.value ? cssOf( input.value ) : design( key ) ) );
		}
		function cssOf( v ) {
			var i = document.createElement( 'i' );
			i.style.color = v;
			document.body.appendChild( i );
			var c = getComputedStyle( i ).color;
			i.remove();
			return c;
		}
		function paint() {
			var rgb = hslToRgb( hsl.h, hsl.s, hsl.l ), a = Math.round( hsl.a ) / 100, shown = input.value ? input.value : '';
			sw.style.background = shown ? shown : design( key );
			val.textContent = shown ? shown : L.own;
			el.classList.toggle( 'is-own', ! shown );
			Object.keys( R ).forEach( function ( k ) {
				R[ k ].value = Math.round( hsl[ k ] );
				R[ k ].nextElementSibling.textContent = Math.round( hsl[ k ] ) + ( 'h' === k ? '°' : '%' );
			} );
			R.s.style.setProperty( '--track', 'linear-gradient(90deg,hsl(' + hsl.h + ',0%,' + hsl.l + '%),hsl(' + hsl.h + ',100%,' + hsl.l + '%))' );
			R.l.style.setProperty( '--track', 'linear-gradient(90deg,#000,hsl(' + hsl.h + ',' + hsl.s + '%,50%),#fff)' );
			R.a.style.setProperty( '--track', 'linear-gradient(90deg,transparent,' + hex( rgb ) + ')' );
			if ( document.activeElement !== hexIn ) {
				hexIn.value = shown || hex( rgb );
			}
			void a;
		}
		function commit() {
			var rgb = hslToRgb( hsl.h, hsl.s, hsl.l ), a = Math.round( hsl.a ) / 100;
			input.value = a < 1 ? 'rgba(' + rgb.join( ',' ) + ',' + a + ')' : hex( rgb );
			paint();
			changed();
		}
		Object.keys( R ).forEach( function ( k ) {
			R[ k ].addEventListener( 'input', function () {
				hsl[ k ] = +this.value;
				commit();
			} );
		} );
		hexIn.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				hexIn.dispatchEvent( new Event( 'change' ) );
			}
		} );
		hexIn.addEventListener( 'change', function () {
			var v = this.value.trim();
			if ( /^#?[0-9a-f]{6}$/i.test( v ) || /^rgba?\(/i.test( v ) ) {
				input.value = /^[0-9a-f]{6}$/i.test( v ) ? '#' + v : v;
				seed();
				paint();
				changed();
			}
		} );
		panel.querySelector( '[data-reset]' ).addEventListener( 'click', function () {
			input.value = '';
			seed();
			paint();
			changed();
		} );
		head.addEventListener( 'click', function () {
			var open = panel.hidden;
			root.querySelectorAll( '.lamtdp-colour__panel' ).forEach( function ( p ) {
				p.hidden = true;
				p.previousElementSibling.previousElementSibling.setAttribute( 'aria-expanded', 'false' );
			} );
			panel.hidden = ! open;
			head.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
		el.lamtdpRefresh = function () {
			if ( ! input.value ) {
				seed();
			}
			paint();
		};
		seed();
		paint();
	} );

	// Strength sliders show their value.
	root.querySelectorAll( '.lamtdp-range input' ).forEach( function ( r ) {
		r.addEventListener( 'input', function () {
			r.nextElementSibling.textContent = r.value + '%';
		} );
	} );

	// The preview follows every change.
	function look() {
		var f = new FormData( form ), on = f.getAll( 'look[on][]' ), off = [];
		root.querySelectorAll( '.lamtdp-parts input' ).forEach( function ( c ) {
			if ( on.indexOf( c.value ) < 0 ) {
				off.push( c.value );
			}
		} );
		return {
			style: f.get( 'look[style]' ) || 'dots',
			grid: f.get( 'look[grid]' ) ? 1 : 0,
			land: +f.get( 'look[land]' ),
			glow: +f.get( 'look[glow]' ),
			dot: +f.get( 'look[dot]' ),
			off: off,
		};
	}
	var timer = null;
	function changed() {
		clearTimeout( timer );
		timer = setTimeout( rebuild, 120 );
	}
	function rebuild() {
		var o = document.querySelector( '.lamtdp-map-preview [data-lamtdp-map]' );
		if ( ! o ) {
			return;
		}
		var css = '';
		root.querySelectorAll( '[data-lamtdp-colour]' ).forEach( function ( el ) {
			var v = el.querySelector( 'input' ).value;
			if ( v ) {
				css += '--lamtdp-' + el.getAttribute( 'data-key' ) + ':' + v + ';';
			}
		} );
		var n = document.createElement( 'div' );
		n.className = o.className.replace( /\b(is|lamtdp-off)-[a-z-]+/g, '' ).replace( /\s+/g, ' ' );
		[ 'data-lamtdp-map', 'data-pins', 'data-labels', 'data-world', 'data-regions', 'data-area', 'data-area-name', 'data-unit', 'data-continents', 'data-rowmap', 'data-land', 'data-tiles', 'role', 'aria-label' ].forEach( function ( a ) {
			if ( o.hasAttribute( a ) ) {
				n.setAttribute( a, o.getAttribute( a ) );
			}
		} );
		n.setAttribute( 'data-look', JSON.stringify( look() ) );
		n.setAttribute( 'style', css );
		n.setAttribute( 'data-quiet', '' );
		n.innerHTML = '<div class="lamtdp-map__stage" data-stage></div>';
		o.parentNode.replaceChild( n, o );
		if ( window.lamtdpMapBoot ) {
			window.lamtdpMapBoot();
		}
	}
	form.addEventListener( 'input', function ( e ) {
		if ( root.contains( e.target ) && ! e.target.closest( '[data-lamtdp-colour]' ) ) {
			changed();
		}
	} );
	form.addEventListener( 'change', function ( e ) {
		if ( root.contains( e.target ) && ! e.target.closest( '[data-lamtdp-colour]' ) ) {
			changed();
		}
	} );
}() );
