/**
 * Fan insights demand map: land dots, fan glows, vote rings and show pins on a flat map
 * fitted to where the fans are. Hover a city for its numbers.
 */
( function () {
	'use strict';

	var onResize = null;

	function boot() {
		var box = document.querySelector( '[data-lamtdp-insights]' );
		if ( ! box ) {
			return;
		}
		var cv = box.querySelector( 'canvas' );
		var tip = box.querySelector( '.lamtdp-in__tip' );
		var ctx = cv.getContext( '2d' );
		var J = function ( k ) {
			try {
				return JSON.parse( box.getAttribute( k ) || 'null' );
			} catch ( e ) {
				return null;
			}
		};
		var cl = J( 'data-clusters' ) || [];
		var pins = J( 'data-pins' ) || [];
		var L = J( 'data-labels' ) || {};
		var dots = [];
		var on = { fans: true, votes: true, shows: true };
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var t0 = 0;
		var W = 0;
		var H = 0;
		var dpr = 1;
		var view = { x0: -170, x1: 190, y0: 78, y1: -58 };
		var maxFans = 1;
		var maxVotes = 1;
		var hover = -1;
		var running = false;

		cl.forEach( function ( c ) {
			maxFans = Math.max( maxFans, c[ 3 ] );
			maxVotes = Math.max( maxVotes, c[ 4 ] );
		} );

		// Fit the view to the data, with room around it, at least a continent wide.
		( function fit() {
			var pts = cl.map( function ( c ) {
				return [ c[ 0 ], c[ 1 ] ];
			} ).concat( pins.map( function ( p ) {
				return [ p[ 0 ], p[ 1 ] ];
			} ) );
			if ( ! pts.length ) {
				return;
			}
			var a0 = 90, a1 = -90, o0 = 180, o1 = -180;
			pts.forEach( function ( p ) {
				a0 = Math.min( a0, p[ 0 ] );
				a1 = Math.max( a1, p[ 0 ] );
				o0 = Math.min( o0, p[ 1 ] );
				o1 = Math.max( o1, p[ 1 ] );
			} );
			var cx = ( o0 + o1 ) / 2;
			var cy = ( a0 + a1 ) / 2;
			var sw = Math.max( 50, ( o1 - o0 ) * 1.25 + 14 );
			var sh = Math.max( 24, ( a1 - a0 ) * 1.3 + 10 );
			view = { cx: cx, cy: cy, sw: sw, sh: sh };
		}() );

		function size() {
			dpr = Math.min( 2, window.devicePixelRatio || 1 );
			W = box.clientWidth;
			H = Math.round( Math.max( 280, Math.min( 520, W * 0.5 ) ) );
			box.style.height = H + 'px';
			cv.width = W * dpr;
			cv.height = H * dpr;
			cv.style.width = W + 'px';
			cv.style.height = H + 'px';
			// Keep the aspect: widen whichever side is short.
			var v = view.sw ? view : { cx: 10, cy: 10, sw: 360, sh: 136 };
			var kx = W / v.sw;
			var ky = H / ( v.sh * 1.25 );
			var k = Math.min( kx, ky );
			view.k = k;
			view.ox = W / 2 - v.cx * k;
			view.oy = H / 2 + v.cy * k * 1.25;
			home = { k: k };
			if ( ! running ) {
				draw();
			}
		}

		function px( lat, lng ) {
			return [ view.ox + lng * view.k, view.oy - lat * view.k * 1.25 ];
		}

		function ease( t ) {
			return t <= 0 ? 0 : t >= 1 ? 1 : 1 - Math.pow( 1 - t, 3 );
		}

		function draw( now ) {
			now = now || performance.now();
			if ( ! t0 ) {
				t0 = now;
			}
			var el = reduce ? 9999 : now - t0;
			ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
			ctx.clearRect( 0, 0, W, H );

			// Land.
			// Dots grow with the zoom so land stays solid-looking close up.
			var r = Math.max( 0.8, Math.min( 7, view.k * 0.42 ) );
			var round = r > 2.4;
			ctx.fillStyle = 'rgba(255,255,255,' + ( round ? 0.12 : 0.2 ) + ')';
			if ( round ) {
				ctx.beginPath();
			}
			for ( var i = 0; i < dots.length; i += 2 ) {
				var p = px( dots[ i ], dots[ i + 1 ] );
				if ( p[ 0 ] < -r || p[ 0 ] > W + r || p[ 1 ] < -r || p[ 1 ] > H + r ) {
					continue;
				}
				if ( round ) {
					ctx.moveTo( p[ 0 ] + r / 2, p[ 1 ] );
					ctx.arc( p[ 0 ], p[ 1 ], r / 2, 0, 7 );
				} else {
					ctx.fillRect( p[ 0 ] - r / 2, p[ 1 ] - r / 2, r, r );
				}
			}
			if ( round ) {
				ctx.fill();
			}

			// Fan glows.
			var busy = false;
			cl.forEach( function ( c, n ) {
				var a = ease( ( el - 150 - n * 40 ) / 900 );
				if ( a < 1 ) {
					busy = true;
				}
				var q = px( c[ 0 ], c[ 1 ] );
				if ( on.fans && c[ 3 ] ) {
					var rr = ( 6 + 30 * Math.sqrt( c[ 3 ] / maxFans ) ) * a;
					var g = ctx.createRadialGradient( q[ 0 ], q[ 1 ], 0, q[ 0 ], q[ 1 ], rr * 1.6 );
					g.addColorStop( 0, 'rgba(255,107,190,' + ( 0.85 * a ) + ')' );
					g.addColorStop( 0.35, 'rgba(160,90,255,' + ( 0.45 * a ) + ')' );
					g.addColorStop( 1, 'rgba(90,60,255,0)' );
					ctx.fillStyle = g;
					ctx.beginPath();
					ctx.arc( q[ 0 ], q[ 1 ], rr * 1.6, 0, 7 );
					ctx.fill();
					ctx.fillStyle = 'rgba(255,255,255,' + a + ')';
					ctx.beginPath();
					ctx.arc( q[ 0 ], q[ 1 ], hover === n ? 3.6 : 2.4, 0, 7 );
					ctx.fill();
				}
				if ( on.votes && c[ 4 ] ) {
					var vr = ( 8 + 26 * Math.sqrt( c[ 4 ] / maxVotes ) ) * a;
					ctx.strokeStyle = 'rgba(76,201,240,' + ( 0.9 * a ) + ')';
					ctx.lineWidth = 1.6;
					ctx.beginPath();
					ctx.arc( q[ 0 ], q[ 1 ], vr, 0, 7 );
					ctx.stroke();
				}
				if ( c[ 5 ] && ( on.fans || on.votes ) ) {
					// No date nearby: a slow dashed ring that breathes.
					var ph = reduce ? 0.5 : ( Math.sin( now / 700 + n ) + 1 ) / 2;
					var gr = ( 14 + 30 * Math.sqrt( Math.max( c[ 3 ] / maxFans, c[ 4 ] / maxVotes ) ) + ph * 5 ) * a;
					ctx.save();
					ctx.setLineDash( [ 3, 4 ] );
					ctx.lineDashOffset = reduce ? 0 : -now / 90;
					ctx.strokeStyle = 'rgba(255,201,60,' + ( ( 0.55 + 0.35 * ph ) * a ) + ')';
					ctx.lineWidth = 1.4;
					ctx.beginPath();
					ctx.arc( q[ 0 ], q[ 1 ], gr, 0, 7 );
					ctx.stroke();
					ctx.restore();
					busy = busy || ! reduce;
				}
			} );

			// Show pins.
			if ( on.shows ) {
				ctx.font = '600 11px -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, sans-serif';
				ctx.textBaseline = 'middle';
				pins.forEach( function ( s, n ) {
					var a = ease( ( el - 500 - n * 30 ) / 600 );
					if ( a < 1 ) {
						busy = true;
					}
					var q = px( s[ 0 ], s[ 1 ] );
					ctx.globalAlpha = a;
					ctx.fillStyle = '#fff';
					ctx.beginPath();
					ctx.moveTo( q[ 0 ], q[ 1 ] - 5 );
					ctx.lineTo( q[ 0 ] + 5, q[ 1 ] );
					ctx.lineTo( q[ 0 ], q[ 1 ] + 5 );
					ctx.lineTo( q[ 0 ] - 5, q[ 1 ] );
					ctx.closePath();
					ctx.fill();
					ctx.globalAlpha = 1;
				} );
			}

			running = busy;
			if ( busy ) {
				window.requestAnimationFrame( draw );
			}
		}

		function hit( e ) {
			var b = cv.getBoundingClientRect();
			var x = e.clientX - b.left;
			var y = e.clientY - b.top;
			var best = -1;
			var bd = 22;
			cl.forEach( function ( c, n ) {
				if ( ! ( ( on.fans && c[ 3 ] ) || ( on.votes && c[ 4 ] ) ) ) {
					return;
				}
				var q = px( c[ 0 ], c[ 1 ] );
				var d = Math.hypot( q[ 0 ] - x, q[ 1 ] - y );
				if ( d < bd ) {
					bd = d;
					best = n;
				}
			} );
			var show = -1;
			if ( best < 0 && on.shows ) {
				pins.forEach( function ( s, n ) {
					var q = px( s[ 0 ], s[ 1 ] );
					if ( Math.hypot( q[ 0 ] - x, q[ 1 ] - y ) < 10 ) {
						show = n;
					}
				} );
			}
			hover = best;
			if ( best < 0 && show < 0 ) {
				tip.hidden = true;
				if ( ! running ) {
					draw();
				}
				return;
			}
			var lines;
			var q;
			if ( best >= 0 ) {
				var c = cl[ best ];
				q = px( c[ 0 ], c[ 1 ] );
				lines = [ c[ 2 ] ];
				if ( c[ 3 ] ) {
					lines.push( ( L.fans || '%s fans' ).replace( '%s', c[ 3 ].toLocaleString() ) );
				}
				if ( c[ 4 ] ) {
					lines.push( ( L.votes || '%s votes' ).replace( '%s', c[ 4 ].toLocaleString() ) );
				}
				if ( c[ 5 ] ) {
					lines.push( L.gap || '' );
				}
			} else {
				var s = pins[ show ];
				q = px( s[ 0 ], s[ 1 ] );
				lines = [ s[ 2 ], ( L.show || 'Show' ) + ' · ' + s[ 3 ] ];
			}
			tip.innerHTML = '';
			lines.forEach( function ( t, n ) {
				var el = document.createElement( n ? 'span' : 'b' );
				el.textContent = t;
				if ( best >= 0 && cl[ best ][ 5 ] && n === lines.length - 1 ) {
					el.className = 'is-gap';
				}
				tip.appendChild( el );
			} );
			tip.hidden = false;
			tip.style.transform = 'translate(' + Math.round( Math.min( W - 170, Math.max( 8, q[ 0 ] + 14 ) ) ) + 'px,' + Math.round( Math.max( 8, q[ 1 ] - 20 ) ) + 'px)';
			if ( ! running ) {
				draw();
			}
		}

		// Wheel or pinch to zoom, drag to move, double-click to fit again.
		var home = null;
		var drag = null;
		function zoomAt( x, y, f ) {
			var k = Math.max( home.k * 0.8, Math.min( home.k * 12, view.k * f ) );
			f = k / view.k;
			view.ox = x - ( x - view.ox ) * f;
			view.oy = y - ( y - view.oy ) * f;
			view.k = k;
			tip.hidden = true;
			if ( ! running ) {
				draw();
			}
		}
		cv.addEventListener( 'wheel', function ( e ) {
			e.preventDefault();
			var b = cv.getBoundingClientRect();
			zoomAt( e.clientX - b.left, e.clientY - b.top, Math.exp( -e.deltaY * ( e.ctrlKey ? 0.01 : 0.0022 ) ) );
		}, { passive: false } );
		cv.addEventListener( 'pointerdown', function ( e ) {
			drag = { x: e.clientX, y: e.clientY, ox: view.ox, oy: view.oy };
			cv.setPointerCapture( e.pointerId );
			box.classList.add( 'is-drag' );
		} );
		cv.addEventListener( 'pointermove', function ( e ) {
			if ( ! drag ) {
				return;
			}
			view.ox = drag.ox + e.clientX - drag.x;
			view.oy = drag.oy + e.clientY - drag.y;
			tip.hidden = true;
			if ( ! running ) {
				draw();
			}
		} );
		cv.addEventListener( 'pointerup', function () {
			drag = null;
			box.classList.remove( 'is-drag' );
		} );
		cv.addEventListener( 'dblclick', function () {
			size();
		} );
		box.querySelectorAll( '[data-zoom]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var z = b.getAttribute( 'data-zoom' );
				if ( 'fit' === z ) {
					size();
					return;
				}
				zoomAt( W / 2, H / 2, 'in' === z ? 1.6 : 1 / 1.6 );
			} );
		} );

		cv.addEventListener( 'mousemove', function ( e ) {
			if ( ! drag ) {
				hit( e );
			}
		} );
		cv.addEventListener( 'mouseleave', function () {
			hover = -1;
			tip.hidden = true;
			draw();
		} );

		document.querySelectorAll( '.lamtdp-in__key' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var k = b.getAttribute( 'data-layer' );
				on[ k ] = ! on[ k ];
				b.classList.toggle( 'is-on', on[ k ] );
				b.setAttribute( 'aria-pressed', on[ k ] ? 'true' : 'false' );
				tip.hidden = true;
				draw();
			} );
		} );

		if ( onResize ) {
			window.removeEventListener( 'resize', onResize );
		}
		onResize = size;
		window.addEventListener( 'resize', size );
		size();

		fetch( box.getAttribute( 'data-dots' ) )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				dots = ( j.d || [] ).map( function ( v ) {
					return v / 10;
				} );
				draw();
			} )
			.catch( function () {} );
	}

	// The page comes alive: stats rise in and count up, bars grow, the growth line draws itself.
	function intro() {
		var wrap = document.querySelector( '.lamtdp-wrap.lamtdp-in' );
		if ( ! wrap || wrap.lamtdpIntro ) {
			return;
		}
		wrap.lamtdpIntro = true;
		var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( still ) {
			return;
		}
		wrap.classList.add( 'is-intro' );
		wrap.querySelectorAll( '.lamtdp-stat' ).forEach( function ( st, k ) {
			st.style.setProperty( '--k', k );
			var b = st.querySelector( 'b' ), node = b && b.firstChild;
			if ( ! node || 3 !== node.nodeType ) {
				return;
			}
			var m = node.nodeValue.match( /^(\s*[+]?)([\d.,\s]+)(.*)$/ );
			if ( ! m ) {
				return;
			}
			var digits = m[ 2 ].replace( /[^\d]/g, '' ), to = parseInt( digits, 10 ), sep = ( m[ 2 ].match( /[^\d\s]/ ) || [ '' ] )[ 0 ];
			if ( ! to ) {
				return;
			}
			var fmt = function ( n ) {
				var t = String( n );
				return sep ? t.replace( /\B(?=(\d{3})+(?!\d))/g, sep ) : t;
			};
			var t0 = null, delay = 150 + k * 90, dur = 1100;
			node.nodeValue = m[ 1 ] + fmt( 0 ) + m[ 3 ];
			( function step( now ) {
				t0 = t0 || now;
				var x = Math.max( 0, Math.min( 1, ( now - t0 - delay ) / dur ) );
				node.nodeValue = m[ 1 ] + fmt( Math.round( to * ( 1 - Math.pow( 1 - x, 4 ) ) ) ) + m[ 3 ];
				if ( x < 1 ) {
					window.requestAnimationFrame( step );
				}
			} )( performance.now() );
		} );
		wrap.querySelectorAll( '.lamtdp-cities li, .lamtdp-in__gaps > li' ).forEach( function ( li, k ) {
			li.style.setProperty( '--k', k % 10 );
		} );
		var pl = wrap.querySelector( '.lamtdp-in__spark polyline' ), len = 0;
		if ( pl && pl.getTotalLength ) {
			len = pl.getTotalLength() || 1000;
			pl.style.strokeDasharray = len;
			pl.style.strokeDashoffset = len;
		}
		// Each card plays its part when it scrolls into view.
		var seen = function ( card ) {
			card.classList.add( 'is-seen' );
			var line = card.querySelector( '.lamtdp-in__spark polyline' );
			if ( line && len ) {
				line.getBoundingClientRect();
				line.style.transition = 'stroke-dashoffset 1.6s cubic-bezier(.22,1,.36,1) .3s';
				line.style.strokeDashoffset = 0;
			}
		};
		var cards = wrap.querySelectorAll( '.lamtdp-card' );
		if ( 'IntersectionObserver' in window ) {
			var io = new IntersectionObserver( function ( en ) {
				en.forEach( function ( e ) {
					if ( e.isIntersecting ) {
						seen( e.target );
						io.unobserve( e.target );
					}
				} );
			}, { rootMargin: '0px 0px -12% 0px' } ); // Not a share of the card: a long one never fits on a phone.
			cards.forEach( function ( c ) {
				io.observe( c );
			} );
		} else {
			cards.forEach( seen );
		}
	}

	window.lamtdpInsights = boot;
	boot();
	intro();
}() );
