/**
 * The street map on a show page. A small canvas map: drag, pinch, double tap or the buttons. It asks for
 * tiles only once it comes near the screen, and takes its colours from the tour map's look.
 */
( function () {
	'use strict';
	function init( box ) {
		if ( box.lamtdpStreet ) {
			return;
		}
		box.lamtdpStreet = true;
		var T;
		try {
			T = JSON.parse( box.getAttribute( 'data-tiles' ) );
		} catch ( e ) {}
		if ( ! T || ! T.url ) {
			box.remove();
			return;
		}
		var canvas = box.querySelector( 'canvas' ), ctx = canvas.getContext( '2d' ), tc = document.createElement( 'canvas' ), g = tc.getContext( '2d' );
		var lat = +box.getAttribute( 'data-lat' ), lng = +box.getAttribute( 'data-lng' ), near = box.hasAttribute( 'data-near' ), big = box.classList.contains( 'is-big' );
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var MAX = Math.min( 18, T.max || 18 ), MIN = 11;
		// The world is a square from 0 to 1. `at` is what sits at the focal point.
		var rad = lat * Math.PI / 180, home = { x: ( lng + 180 ) / 360, y: ( 1 - Math.log( Math.tan( rad ) + 1 / Math.cos( rad ) ) / Math.PI ) / 2 };
		var at = { x: home.x, y: home.y }, zoom = Math.min( MAX, +box.getAttribute( 'data-zoom' ) || 16 ), W = 0, H = 0, dpr = 1, raf = 0, tiles = {}, started = false, C = {}, sig = '', seen = false;
		var pin = document.createElement( 'span' ), by = box.querySelector( '.lamtdp-street__by' ), probe = document.createElement( 'i' );
		pin.className = 'lamtdp-street__pin' + ( near ? ' is-area' : '' );
		pin.setAttribute( 'aria-hidden', 'true' );
		probe.hidden = true;
		box.append( pin, probe );
		if ( by ) {
			by.textContent = T.attr || '';
			if ( T.link ) {
				by.href = T.link;
			}
			by.hidden = ! T.attr;
		}

		function colour( v ) {
			probe.style.color = v;
			return getComputedStyle( probe ).color;
		}
		function colours() {
			var c = { globe: colour( 'var(--lamtdp-globe, var(--lamtd-surface))' ), land: colour( 'var(--lamtdp-land, var(--lamtd-muted))' ), lit: colour( 'var(--lamtdp-lit, var(--lamtd-accent))' ) }, s = c.globe + c.land + c.lit;
			if ( s === sig ) {
				return false;
			}
			sig = s;
			C = c;
			// A colour made with color-mix() comes back as color(srgb …), with 0 to 1 instead of 0 to 255.
			var n = ( c.globe.match( /[\d.]+/g ) || [ 0, 0, 0 ] ).map( Number ), k = /^color\(/.test( c.globe ) ? 255 : 1;
			C.dark = ( n[ 0 ] * 0.3 + n[ 1 ] * 0.59 + n[ 2 ] * 0.11 ) * k < 110;
			box.classList.toggle( 'is-dark', C.dark );
			return true;
		}
		function focal() {
			return big ? { x: W * ( W > 700 ? 0.62 : 0.5 ), y: H * ( W > 700 ? 0.42 : 0.45 ) } : { x: W / 2, y: H / 2 };
		}
		function url( z, x, y ) {
			var v = T.v ? T.v[ C.dark ? 1 : 0 ] : '', s = T.sub ? T.sub.charAt( ( x + y ) % T.sub.length ) : '';
			return T.url.replace( '{z}', z ).replace( '{x}', x ).replace( '{y}', y ).replace( '{v}', v ).replace( '{s}', s ).replace( '{r}', dpr > 1.2 ? '@2x' : '' );
		}
		function tile( z, x, y, load ) {
			var u = url( z, x, y ), t = tiles[ u ];
			if ( ! t && load ) {
				t = tiles[ u ] = new Image();
				t.decoding = 'async';
				t.onload = function () {
					t.ok = true;
					ask();
				};
				t.src = u;
			}
			return t && t.ok ? t : null;
		}
		function ask() {
			raf = raf || requestAnimationFrame( draw );
		}
		function draw() {
			raf = 0;
			if ( ! W || ! started ) {
				return;
			}
			colours();
			var z = Math.max( 0, Math.min( T.max || 19, Math.round( zoom + ( T.url.indexOf( '{r}' ) < 0 ? Math.log( dpr ) / Math.LN2 : 0 ) - 0.2 ) ) );
			var n = Math.pow( 2, z ), px = 256 * Math.pow( 2, zoom - z ) * dpr, f = focal(), cw = canvas.width, ch = canvas.height;
			var left = f.x * dpr - at.x * n * px, top = f.y * dpr - at.y * n * px;
			g.globalCompositeOperation = 'source-over';
			g.globalAlpha = 1;
			g.fillStyle = T.tint && C.dark ? '#ddd' : C.globe;
			g.fillRect( 0, 0, cw, ch );
			for ( var ty = Math.max( 0, Math.floor( -top / px ) ); ty < n && top + ty * px < ch; ty++ ) {
				for ( var tx = Math.floor( -left / px ); left + tx * px < cw; tx++ ) {
					var wx = ( ( tx % n ) + n ) % n, img = tile( z, wx, ty, true ), x = Math.floor( left + tx * px ), y = Math.floor( top + ty * px ), s = Math.ceil( px ) + 1;
					if ( img ) {
						g.drawImage( img, x, y, s, s );
						continue;
					}
					// Until it's here, stretch a coarser one that is.
					for ( var up = 1; up < 6; up++ ) {
						var q = Math.pow( 2, up ), back = tile( z - up, Math.floor( wx / q ), Math.floor( ty / q ), false );
						if ( back ) {
							var bw = back.naturalWidth / q;
							g.drawImage( back, ( wx % q ) * bw, ( ty % q ) * bw, bw, bw, x, y, s, s );
							break;
						}
					}
				}
			}
			if ( T.tint ) {
				tint( cw, ch );
			}
			ctx.drawImage( tc, 0, 0 );
			var size = 256 * Math.pow( 2, zoom );
			pin.style.transform = 'translate(' + ( f.x + ( home.x - at.x ) * size ) + 'px,' + ( f.y + ( home.y - at.y ) * size ) + 'px)';
			canvas.classList.add( 'is-in' );
		}
		// Grey first, dark designs turn the map over, then the map's colours. Quieter than the tour map: the pin leads.
		function wash( how, colour, alpha, w, h ) {
			g.globalCompositeOperation = how;
			g.globalAlpha = alpha;
			g.fillStyle = colour;
			g.fillRect( 0, 0, w, h );
			g.globalAlpha = 1;
		}
		function tint( w, h ) {
			wash( 'saturation', '#808080', 1, w, h );
			if ( C.dark ) {
				wash( 'difference', '#e6e6e6', 1, w, h );
				g.globalCompositeOperation = 'lighter';
				g.drawImage( tc, 0, 0 );
				// Parks, buildings and water step back; names and lines stay readable.
				g.globalCompositeOperation = 'multiply';
				g.globalAlpha = 0.65;
				g.drawImage( tc, 0, 0 );
				g.globalAlpha = 1;
				wash( 'multiply', C.land, 1, w, h );
				wash( 'lighter', C.globe, 1, w, h );
			} else {
				wash( 'multiply', C.globe, 1, w, h );
			}
			wash( 'color', C.lit, 0.12, w, h );
		}
		function size() {
			var w = box.clientWidth, h = box.clientHeight, d = Math.min( 2, window.devicePixelRatio || 1 );
			if ( w === W && h === H && d === dpr ) {
				return;
			}
			W = w;
			H = h;
			dpr = d;
			canvas.width = tc.width = Math.round( W * dpr );
			canvas.height = tc.height = Math.round( H * dpr );
			draw();
		}

		// Zoom towards a point on the map, which stays where it is.
		var target = zoom, run = 0;
		function zoomAt( z, p ) {
			z = Math.max( MIN, Math.min( MAX, z ) );
			var f = focal(), a = 256 * Math.pow( 2, zoom ), b = 256 * Math.pow( 2, z );
			at.x += ( p.x - f.x ) * ( 1 / a - 1 / b );
			at.y += ( p.y - f.y ) * ( 1 / a - 1 / b );
			zoom = z;
			buttons();
			ask();
		}
		function glide( by, p ) {
			target = Math.max( MIN, Math.min( MAX, Math.round( target + by ) ) );
			var id = ++run, from = zoom, t0 = performance.now();
			if ( reduce ) {
				zoomAt( target, p );
				return;
			}
			( function step( now ) {
				if ( id !== run ) {
					return;
				}
				var k = Math.max( 0, Math.min( 1, ( now - t0 ) / 320 ) );
				zoomAt( from + ( target - from ) * ( 1 - Math.pow( 1 - k, 3 ) ), p );
				if ( k < 1 ) {
					requestAnimationFrame( step );
				}
			}( t0 ) );
		}
		function buttons() {
			box.querySelectorAll( '[data-z]' ).forEach( function ( b ) {
				b.setAttribute( 'aria-disabled', +b.getAttribute( 'data-z' ) > 0 ? zoom >= MAX : zoom <= MIN );
			} );
		}
		box.querySelectorAll( '[data-z]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var f = focal();
				glide( +b.getAttribute( 'data-z' ), f );
			} );
		} );
		var fingers = {};
		function local( e ) {
			var r = canvas.getBoundingClientRect();
			return { x: e.clientX - r.left, y: e.clientY - r.top };
		}
		canvas.addEventListener( 'pointerdown', function ( e ) {
			if ( e.button ) {
				return;
			}
			run++;
			fingers[ e.pointerId ] = local( e );
			try {
				canvas.setPointerCapture( e.pointerId );
			} catch ( x ) {}
			box.classList.add( 'is-held' );
		} );
		canvas.addEventListener( 'pointermove', function ( e ) {
			var was = fingers[ e.pointerId ];
			if ( ! was ) {
				return;
			}
			var now = local( e ), ids = Object.keys( fingers ), scale = 256 * Math.pow( 2, zoom ), share = 1 / ids.length;
			at.x -= ( now.x - was.x ) / scale * share;
			at.y -= ( now.y - was.y ) / scale * share;
			if ( 2 === ids.length ) {
				var o = fingers[ ids[ 0 ] === String( e.pointerId ) ? ids[ 1 ] : ids[ 0 ] ], d0 = Math.hypot( was.x - o.x, was.y - o.y ), d1 = Math.hypot( now.x - o.x, now.y - o.y );
				if ( d0 > 10 && d1 > 10 ) {
					zoomAt( zoom + Math.log( d1 / d0 ) / Math.LN2, { x: ( now.x + o.x ) / 2, y: ( now.y + o.y ) / 2 } );
					target = zoom;
				}
			}
			fingers[ e.pointerId ] = now;
			ask();
		} );
		[ 'pointerup', 'pointercancel', 'lostpointercapture' ].forEach( function ( k ) {
			canvas.addEventListener( k, function ( e ) {
				delete fingers[ e.pointerId ];
				if ( ! Object.keys( fingers ).length ) {
					box.classList.remove( 'is-held' );
				}
			} );
		} );
		canvas.addEventListener( 'dblclick', function ( e ) {
			e.preventDefault();
			glide( 1, local( e ) );
		} );
		// Scrolling the page never moves the map; a pinch on a trackpad does.
		canvas.addEventListener( 'wheel', function ( e ) {
			if ( ! e.ctrlKey ) {
				return;
			}
			e.preventDefault();
			run++;
			zoomAt( zoom - e.deltaY * 0.01, local( e ) );
			target = zoom;
		}, { passive: false } );

		function start() {
			if ( started ) {
				return;
			}
			started = true;
			colours();
			buttons();
			size();
			if ( 'ResizeObserver' in window ) {
				new ResizeObserver( size ).observe( box );
			} else {
				window.addEventListener( 'resize', size );
			}
			// Keep up with a change of colours, such as from the Customize panel.
			setInterval( function () {
				if ( seen && ! document.hidden && colours() ) {
					ask();
				}
			}, 700 );
		}
		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver( function ( es ) {
				seen = es[ es.length - 1 ].isIntersecting;
				if ( seen ) {
					start();
				}
			}, { rootMargin: '300px' } ).observe( box );
		} else {
			seen = true;
			start();
		}
	}
	function boot() {
		document.querySelectorAll( '[data-lamtdp-street]' ).forEach( init );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
