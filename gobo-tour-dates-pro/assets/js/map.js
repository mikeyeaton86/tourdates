/**
 * Gobo Pro tour map: vector world map, pins coloured by ticket status, the tour route, smooth
 * zoom and pan (mouse, trackpad, touch), and "Play the tour". It mirrors the tour list below:
 * dates hidden by tour buttons or filters disappear from the map too.
 */
( function () {
	'use strict';

	var NS = 'http://www.w3.org/2000/svg';
	// Must match tools/build-world.js.
	var W = 2000, LAT_MIN = -58, LAT_MAX = 83;
	function merc( lat ) {
		return Math.log( Math.tan( Math.PI / 4 + lat * Math.PI / 360 ) );
	}
	var YMAX = merc( LAT_MAX ), YMIN = merc( LAT_MIN ), H = Math.round( W * ( YMAX - YMIN ) / ( 2 * Math.PI ) );
	function project( lat, lng ) {
		lat = Math.max( LAT_MIN, Math.min( LAT_MAX, lat ) );
		return [ ( lng + 180 ) / 360 * W, ( YMAX - merc( lat ) ) / ( YMAX - YMIN ) * H ];
	}
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var worldCache = {};

	function svg( tag, attrs, parent ) {
		var n = document.createElementNS( NS, tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		if ( parent ) {
			parent.appendChild( n );
		}
		return n;
	}
	function ease( t ) {
		return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
	}

	function init( box ) {
		var pins = JSON.parse( box.getAttribute( 'data-pins' ) || '[]' );
		var L = JSON.parse( box.getAttribute( 'data-labels' ) || '{}' );
		var stage = box.querySelector( '[data-stage]' );
		var list = box.parentNode.querySelector( '.gobotd-list' ) || document.querySelector( '.gobotd-list' );
		var root = svg( 'svg', { class: 'gobotdp-map__svg', role: 'img', 'aria-label': L.map || 'Tour map' }, stage );
		var defs = svg( 'defs', {}, root );
		var grad = svg( 'linearGradient', { id: 'gobotdp-g-' + Math.random().toString( 36 ).slice( 2 ), gradientUnits: 'userSpaceOnUse' }, defs );
		[ 1, 2, 3, 4 ].forEach( function ( n, i ) {
			svg( 'stop', { offset: ( i / 3 * 100 ) + '%', class: 'gobotdp-g' + n }, grad );
		} );
		var gLand = svg( 'g', { class: 'gobotdp-map__land' }, root );
		var route = svg( 'path', { class: 'gobotdp-map__route', fill: 'none', stroke: 'url(#' + grad.id + ')', 'vector-effect': 'non-scaling-stroke' }, root );
		var gPins = svg( 'g', { class: 'gobotdp-map__pins' }, root );
		var runner = svg( 'circle', { class: 'gobotdp-map__runner', r: 7 }, root );
		runner.style.display = 'none';

		// Controls.
		var ui = document.createElement( 'div' );
		ui.className = 'gobotdp-map__ui';
		ui.innerHTML = '<button type="button" class="gobotdp-map__play" data-play><span class="gobotdp-map__playicon" aria-hidden="true"></span><span data-playtext></span></button>' +
			'<div class="gobotdp-map__zoom"><button type="button" data-zin aria-label="">+</button><button type="button" data-zout aria-label="">−</button><button type="button" data-fit aria-label=""><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M2 6V2h4M10 2h4v4M14 10v4h-4M6 14H2v-4" fill="none" stroke="currentColor" stroke-width="1.8"/></svg></button></div>';
		box.appendChild( ui );
		ui.querySelector( '[data-playtext]' ).textContent = L.play;
		ui.querySelector( '[data-zin]' ).setAttribute( 'aria-label', L.zoomIn );
		ui.querySelector( '[data-zout]' ).setAttribute( 'aria-label', L.zoomOut );
		ui.querySelector( '[data-fit]' ).setAttribute( 'aria-label', L.fit );
		var hint = document.createElement( 'div' );
		hint.className = 'gobotdp-map__hint';
		hint.textContent = L.hint;
		box.appendChild( hint );
		var card = document.createElement( 'div' );
		card.className = 'gobotdp-map__card';
		card.hidden = true;
		box.appendChild( card );

		// Pins.
		pins.forEach( function ( p ) {
			var xy = project( p.lat, p.lng );
			p.x = xy[ 0 ];
			p.y = xy[ 1 ];
			p.g = svg( 'g', { class: 'gobotdp-pin is-' + p.status + ( p.fest ? ' is-fest' : '' ), tabindex: 0, role: 'button', 'aria-label': p.venue + ', ' + p.city + ', ' + p.date }, gPins );
			svg( 'circle', { class: 'gobotdp-pin__halo', r: 13 }, p.g );
			if ( p.fest ) {
				svg( 'rect', { class: 'gobotdp-pin__dot', x: -6.5, y: -6.5, width: 13, height: 13, rx: 3.5 }, p.g );
			} else {
				svg( 'circle', { class: 'gobotdp-pin__dot', r: 6.5 }, p.g );
			}
			var t = svg( 'text', { class: 'gobotdp-pin__label', x: 12, y: 4 }, p.g );
			var c = svg( 'tspan', { class: 'gobotdp-pin__city' }, t );
			c.textContent = p.city + ' ';
			var d = svg( 'tspan', { class: 'gobotdp-pin__date' }, t );
			d.textContent = p.date;
			p.label = t;
			p.on = true;
			p.g.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				pick( p );
			} );
			p.g.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' || e.key === ' ' ) {
					e.preventDefault();
					pick( p );
				}
			} );
			p.g.addEventListener( 'mouseenter', function () {
				p.hover = true;
				labels();
			} );
			p.g.addEventListener( 'mouseleave', function () {
				p.hover = false;
				labels();
			} );
		} );

		// View box state.
		var vb = { x: 0, y: 0, w: W, h: H }, anim = null;
		function aspect() {
			return Math.max( 0.3, stage.clientHeight / Math.max( 1, stage.clientWidth ) );
		}
		function clamp( v ) {
			var a = aspect();
			v.w = Math.max( 18, Math.min( W * 1.15, v.w ) );
			v.h = v.w * a;
			v.x = Math.max( -v.w * 0.4, Math.min( W - v.w * 0.6, v.x ) );
			v.y = Math.max( -v.h * 0.4, Math.min( H - v.h * 0.6, v.y ) );
			return v;
		}
		function draw() {
			root.setAttribute( 'viewBox', vb.x + ' ' + vb.y + ' ' + vb.w + ' ' + vb.h );
			var s = vb.w / Math.max( 1, stage.clientWidth );
			pins.forEach( function ( p ) {
				p.g.setAttribute( 'transform', 'translate(' + p.x + ' ' + p.y + ') scale(' + s + ')' );
			} );
			if ( runner.style.display !== 'none' ) {
				runner.setAttribute( 'r', 7 * s );
			}
			labels();
		}
		function go( to, ms ) {
			to = clamp( { x: to.x, y: to.y, w: to.w, h: to.h } );
			if ( anim ) {
				cancelAnimationFrame( anim );
			}
			if ( reduce || ! ms ) {
				vb = to;
				draw();
				return;
			}
			var from = { x: vb.x, y: vb.y, w: vb.w }, t0 = performance.now();
			( function step( now ) {
				var k = ease( Math.min( 1, ( now - t0 ) / ms ) );
				vb = { x: from.x + ( to.x - from.x ) * k, y: from.y + ( to.y - from.y ) * k, w: from.w + ( to.w - from.w ) * k };
				vb.h = vb.w * aspect();
				draw();
				anim = k < 1 ? requestAnimationFrame( step ) : null;
			} )( t0 );
		}
		function fit( ms ) {
			var on = pins.filter( function ( p ) {
				return p.on;
			} );
			if ( ! on.length ) {
				on = pins;
			}
			var x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
			on.forEach( function ( p ) {
				x0 = Math.min( x0, p.x );
				y0 = Math.min( y0, p.y );
				x1 = Math.max( x1, p.x );
				y1 = Math.max( y1, p.y );
			} );
			var a = aspect(), w = Math.max( 60, ( x1 - x0 ) * 1.35 ), h = Math.max( 60 * a, ( y1 - y0 ) * 1.5 );
			if ( h / w > a ) {
				w = h / a;
			}
			go( { x: ( x0 + x1 ) / 2 - w / 2, y: ( y0 + y1 ) / 2 - w * a / 2 + w * a * 0.04, w: w, h: w * a }, ms );
		}
		function zoomAt( f, cx, cy, ms ) {
			var w = vb.w * f, a = aspect();
			var x = cx - ( cx - vb.x ) * f, y = cy - ( cy - vb.y ) * f;
			go( { x: x, y: y, w: w, h: w * a }, ms );
		}
		function toMap( clientX, clientY ) {
			var r = stage.getBoundingClientRect();
			return [ vb.x + ( clientX - r.left ) / r.width * vb.w, vb.y + ( clientY - r.top ) / r.height * vb.h ];
		}

		// Labels: city and date, hidden where they would overlap (hovered and picked pins always show).
		var picked = null;
		function labels() {
			var s = vb.w / Math.max( 1, stage.clientWidth ), boxes = [];
			var order = pins.filter( function ( p ) {
				return p.on;
			} ).sort( function ( a, b ) {
				return ( b === picked || b.hover ? 1 : 0 ) - ( a === picked || a.hover ? 1 : 0 ) || ( a.iso < b.iso ? -1 : 1 );
			} );
			pins.forEach( function ( p ) {
				p.label.style.opacity = 0;
			} );
			var dots = order.map( function ( p ) {
				var px = ( p.x - vb.x ) / s, py = ( p.y - vb.y ) / s;
				return { p: p, b: [ px - 8, py - 8, px + 8, py + 8 ] };
			} );
			var clash = function ( b, self ) {
				return boxes.some( function ( o ) {
					return b[ 0 ] < o[ 2 ] && b[ 2 ] > o[ 0 ] && b[ 1 ] < o[ 3 ] && b[ 3 ] > o[ 1 ];
				} ) || dots.some( function ( o ) {
					return o.p !== self && b[ 0 ] < o.b[ 2 ] && b[ 2 ] > o.b[ 0 ] && b[ 1 ] < o.b[ 3 ] && b[ 3 ] > o.b[ 1 ];
				} );
			};
			order.forEach( function ( p ) {
				var px = ( p.x - vb.x ) / s, py = ( p.y - vb.y ) / s, cw = stage.clientWidth;
				var w = ( p.city.length + p.date.length + 1 ) * 7.2 + 4;
				// Right of the pin first, then left; never past the edge of the map.
				var right = [ px + 10, py - 9, px + 10 + w, py + 9 ], left = [ px - 10 - w, py - 9, px - 10, py + 9 ];
				var fitsR = right[ 2 ] < cw - 6, fitsL = left[ 0 ] > 6;
				var flip = ( ! fitsR && fitsL ) || ( fitsL && clash( right, p ) && ! clash( left, p ) );
				var b = flip ? left : right, must = p === picked || p.hover;
				p.label.setAttribute( 'x', flip ? -12 : 12 );
				p.label.setAttribute( 'text-anchor', flip ? 'end' : 'start' );
				if ( must || ( ( flip ? fitsL : fitsR ) && ! clash( b, p ) ) ) {
					p.label.style.opacity = 1;
					boxes.push( b );
				}
			} );
		}

		// The route joins the visible shows (not festivals) in date order.
		var stops = [];
		function drawRoute() {
			stops = pins.filter( function ( p ) {
				return p.on && ! p.fest;
			} ).sort( function ( a, b ) {
				return a.iso < b.iso ? -1 : 1;
			} );
			var d = '';
			stops.forEach( function ( p, i ) {
				if ( ! i ) {
					d = 'M' + p.x + ' ' + p.y;
					return;
				}
				var q = stops[ i - 1 ], mx = ( q.x + p.x ) / 2, my = ( q.y + p.y ) / 2, dist = Math.hypot( p.x - q.x, p.y - q.y );
				d += ' Q' + mx + ' ' + ( my - dist * 0.18 ) + ' ' + p.x + ' ' + p.y;
			} );
			route.setAttribute( 'd', d );
			if ( stops.length ) {
				grad.setAttribute( 'x1', stops[ 0 ].x );
				grad.setAttribute( 'y1', stops[ 0 ].y );
				grad.setAttribute( 'x2', stops[ stops.length - 1 ].x );
				grad.setAttribute( 'y2', stops[ stops.length - 1 ].y );
			}
			if ( ! reduce && route.getTotalLength ) {
				var len = route.getTotalLength();
				route.style.transition = 'none';
				route.style.strokeDasharray = len;
				route.style.strokeDashoffset = len;
				route.getBoundingClientRect();
				route.style.transition = 'stroke-dashoffset 1.4s cubic-bezier(.6,0,.2,1) .25s';
				route.style.strokeDashoffset = 0;
			}
		}

		// Follow the list: rows hidden by tour buttons or filters hide their pins.
		function rowOf( p ) {
			return list ? list.querySelector( '.gobotd-row[data-id="' + p.id + '"]' ) : null;
		}
		function sync() {
			var changed = false;
			pins.forEach( function ( p ) {
				var r = rowOf( p ), on = ! r || ! r.hidden;
				if ( on !== p.on ) {
					changed = true;
					p.on = on;
				}
				p.g.style.display = p.on ? '' : 'none';
			} );
			if ( changed ) {
				stop();
				closeCard();
				drawRoute();
				fit( 700 );
			}
		}
		if ( list ) {
			new MutationObserver( function () {
				clearTimeout( sync.t );
				sync.t = setTimeout( sync, 30 );
			} ).observe( list, { subtree: true, attributes: true, attributeFilter: [ 'hidden' ] } );
		}

		// Picking a pin: a small card, and the row lights up in the list.
		function closeCard() {
			card.hidden = true;
			if ( picked ) {
				picked.g.classList.remove( 'is-picked' );
				var r = rowOf( picked );
				if ( r ) {
					r.classList.remove( 'is-mapped' );
				}
			}
			picked = null;
			labels();
		}
		function pick( p, quiet ) {
			closeCard();
			picked = p;
			p.g.classList.add( 'is-picked' );
			var r = rowOf( p );
			if ( r ) {
				r.classList.add( 'is-mapped' );
			}
			if ( ! quiet ) {
				card.innerHTML = '';
				var b = document.createElement( 'b' );
				b.textContent = p.venue;
				var s = document.createElement( 'span' );
				s.textContent = p.city + ' · ' + p.date;
				var a = document.createElement( 'a' );
				a.href = p.url;
				a.className = 'gobotd-btn gobotd-btn--line';
				a.textContent = L.see;
				card.append( b, s, a );
				card.hidden = false;
			}
			labels();
		}
		root.addEventListener( 'click', function () {
			if ( ! moved ) {
				closeCard();
			}
		} );

		// Play the tour: a dot travels the route; each stop lights up on the map and in the list.
		var playing = null;
		var playBtn = ui.querySelector( '[data-play]' );
		function stop() {
			if ( playing ) {
				cancelAnimationFrame( playing );
			}
			playing = null;
			runner.style.display = 'none';
			box.classList.remove( 'is-playing' );
			playBtn.querySelector( '[data-playtext]' ).textContent = L.play;
		}
		function play() {
			if ( stops.length < 2 ) {
				return;
			}
			closeCard();
			box.classList.add( 'is-playing' );
			playBtn.querySelector( '[data-playtext]' ).textContent = L.stop;
			fit( 500 );
			var len = route.getTotalLength(), dur = Math.min( 14000, 1600 * stops.length ), t0 = performance.now() + 500;
			var marks = [];
			// Where each stop sits along the path.
			for ( var i = 0, n = 0; i <= 400; i++ ) {
				var pt = route.getPointAtLength( len * i / 400 );
				while ( n < stops.length && Math.hypot( pt.x - stops[ n ].x, pt.y - stops[ n ].y ) < Math.max( 2, vb.w / 300 ) ) {
					marks[ n ] = i / 400;
					n++;
				}
			}
			runner.style.display = '';
			var last = -1;
			( function step( now ) {
				var k = Math.max( 0, Math.min( 1, ( now - t0 ) / dur ) );
				var pt = route.getPointAtLength( len * ease( k ) );
				runner.setAttribute( 'cx', pt.x );
				runner.setAttribute( 'cy', pt.y );
				runner.setAttribute( 'r', 7 * vb.w / Math.max( 1, stage.clientWidth ) );
				for ( var j = stops.length - 1; j >= 0; j-- ) {
					if ( marks[ j ] !== undefined && ease( k ) >= marks[ j ] - 0.002 ) {
						if ( j !== last ) {
							last = j;
							pick( stops[ j ], true );
						}
						break;
					}
				}
				playing = k < 1 ? requestAnimationFrame( step ) : null;
				if ( ! playing ) {
					setTimeout( function () {
						stop();
						closeCard();
					}, 1200 );
				}
			} )( performance.now() );
		}
		playBtn.addEventListener( 'click', function () {
			if ( playing ) {
				stop();
				closeCard();
			} else {
				play();
			}
		} );

		// Zoom buttons.
		ui.querySelector( '[data-zin]' ).addEventListener( 'click', function () {
			zoomAt( 0.6, vb.x + vb.w / 2, vb.y + vb.h / 2, 350 );
		} );
		ui.querySelector( '[data-zout]' ).addEventListener( 'click', function () {
			zoomAt( 1 / 0.6, vb.x + vb.w / 2, vb.y + vb.h / 2, 350 );
		} );
		ui.querySelector( '[data-fit]' ).addEventListener( 'click', function () {
			fit( 600 );
		} );

		// Wheel and trackpad: pinch always zooms; scrolling zooms once the map has been clicked,
		// so the page still scrolls past it.
		var active = false, hintT;
		stage.addEventListener( 'wheel', function ( e ) {
			if ( ! active && ! e.ctrlKey ) {
				box.classList.add( 'is-hinting' );
				clearTimeout( hintT );
				hintT = setTimeout( function () {
					box.classList.remove( 'is-hinting' );
				}, 1300 );
				return;
			}
			e.preventDefault();
			var m = toMap( e.clientX, e.clientY );
			var f = Math.exp( e.deltaY * ( e.ctrlKey ? 0.012 : 0.0022 ) );
			zoomAt( f, m[ 0 ], m[ 1 ], 0 );
		}, { passive: false } );
		document.addEventListener( 'pointerdown', function ( e ) {
			active = box.contains( e.target );
			box.classList.toggle( 'is-active', active );
		} );

		// Drag to pan, two fingers to pinch.
		var ptrs = {}, moved = false, startVb = null, startPts = null;
		stage.addEventListener( 'pointerdown', function ( e ) {
			ptrs[ e.pointerId ] = [ e.clientX, e.clientY ];
			stage.setPointerCapture( e.pointerId );
			startVb = { x: vb.x, y: vb.y, w: vb.w, h: vb.h };
			startPts = JSON.parse( JSON.stringify( ptrs ) );
			moved = false;
		} );
		stage.addEventListener( 'pointermove', function ( e ) {
			if ( ! ptrs[ e.pointerId ] ) {
				return;
			}
			ptrs[ e.pointerId ] = [ e.clientX, e.clientY ];
			var ids = Object.keys( ptrs ), r = stage.getBoundingClientRect(), s = startVb.w / r.width;
			if ( ids.length === 1 && startPts[ ids[ 0 ] ] ) {
				var dx = ptrs[ ids[ 0 ] ][ 0 ] - startPts[ ids[ 0 ] ][ 0 ], dy = ptrs[ ids[ 0 ] ][ 1 ] - startPts[ ids[ 0 ] ][ 1 ];
				if ( Math.abs( dx ) + Math.abs( dy ) > 4 ) {
					moved = true;
					stage.classList.add( 'is-dragging' );
				}
				if ( moved ) {
					vb = clamp( { x: startVb.x - dx * s, y: startVb.y - dy * s, w: startVb.w, h: startVb.h } );
					draw();
				}
			} else if ( ids.length === 2 && startPts[ ids[ 0 ] ] && startPts[ ids[ 1 ] ] ) {
				moved = true;
				var a0 = startPts[ ids[ 0 ] ], b0 = startPts[ ids[ 1 ] ], a1 = ptrs[ ids[ 0 ] ], b1 = ptrs[ ids[ 1 ] ];
				var f = Math.hypot( a0[ 0 ] - b0[ 0 ], a0[ 1 ] - b0[ 1 ] ) / Math.max( 1, Math.hypot( a1[ 0 ] - b1[ 0 ], a1[ 1 ] - b1[ 1 ] ) );
				var c0 = [ ( a0[ 0 ] + b0[ 0 ] ) / 2 - r.left, ( a0[ 1 ] + b0[ 1 ] ) / 2 - r.top ], c1 = [ ( a1[ 0 ] + b1[ 0 ] ) / 2 - r.left, ( a1[ 1 ] + b1[ 1 ] ) / 2 - r.top ];
				var mx = startVb.x + c0[ 0 ] * s, my = startVb.y + c0[ 1 ] * s, w = startVb.w * f, s2 = w / r.width;
				vb = clamp( { x: mx - c1[ 0 ] * s2, y: my - c1[ 1 ] * s2, w: w, h: w * aspect() } );
				draw();
			}
		} );
		function up( e ) {
			delete ptrs[ e.pointerId ];
			startVb = { x: vb.x, y: vb.y, w: vb.w, h: vb.h };
			startPts = JSON.parse( JSON.stringify( ptrs ) );
			stage.classList.remove( 'is-dragging' );
			setTimeout( function () {
				moved = false;
			}, 0 );
		}
		stage.addEventListener( 'pointerup', up );
		stage.addEventListener( 'pointercancel', up );
		stage.addEventListener( 'dblclick', function ( e ) {
			var m = toMap( e.clientX, e.clientY );
			zoomAt( 0.5, m[ 0 ], m[ 1 ], 400 );
		} );

		window.addEventListener( 'resize', function () {
			vb.h = vb.w * aspect();
			draw();
		} );

		// Load the world, then show everything with an entrance.
		function world( data ) {
			svg( 'path', { d: data.land, class: 'gobotdp-map__shape' }, gLand );
			svg( 'path', { d: data.borders, class: 'gobotdp-map__borders', fill: 'none', 'vector-effect': 'non-scaling-stroke' }, gLand );
			box.classList.add( 'is-loaded' );
		}
		var url = box.getAttribute( 'data-world' );
		( worldCache[ url ] = worldCache[ url ] || fetch( url ).then( function ( r ) {
			return r.json();
		} ) ).then( world ).catch( function () {} );
		vb = clamp( { x: 0, y: 0, w: W, h: W * aspect() } );
		draw();
		sync();
		drawRoute();
		fit( reduce ? 0 : 1100 );
	}

	function boot() {
		document.querySelectorAll( '[data-gobotdp-map]' ).forEach( function ( m ) {
			if ( ! m.gobotdpMap ) {
				m.gobotdpMap = true;
				init( m );
			}
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
