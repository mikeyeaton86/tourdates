/**
 * Laminate Pro tour map: a tilted 3D globe of fine land dots, set off to one side so the numbers
 * get the empty space. Shows stand up from the surface as thin pins coloured by ticket status,
 * the tour route arcs between them, and "Play the tour" flies the camera from stop to stop.
 * It mirrors the tour list below: dates hidden by tour buttons or filters leave the globe too.
 * Every colour and font is read from the Laminate design settings, so Customize changes it live.
 */
( function () {
	'use strict';

	var D2R = Math.PI / 180;
	// The camera looks from a little south of the dates, so the pins lean up and the globe reads as 3D.
	var TILT = 16 * D2R;
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var worldCache = {}, landCache = {};

	function ease( t ) {
		return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
	}
	function clamp( v, a, b ) {
		return Math.max( a, Math.min( b, v ) );
	}
	function unit( lat, lng ) {
		var p = lat * D2R, l = lng * D2R, c = Math.cos( p );
		return [ c * Math.cos( l ), c * Math.sin( l ), Math.sin( p ) ];
	}
	function dot( a, b ) {
		return a[ 0 ] * b[ 0 ] + a[ 1 ] * b[ 1 ] + a[ 2 ] * b[ 2 ];
	}
	function slerp( a, b, t ) {
		var w = Math.acos( clamp( dot( a, b ), -1, 1 ) ), s = Math.sin( w );
		if ( s < 1e-6 ) {
			return a.slice();
		}
		var p = Math.sin( ( 1 - t ) * w ) / s, q = Math.sin( t * w ) / s;
		return [ a[ 0 ] * p + b[ 0 ] * q, a[ 1 ] * p + b[ 1 ] * q, a[ 2 ] * p + b[ 2 ] * q ];
	}
	function latLng( v ) {
		return [ Math.asin( clamp( v[ 2 ], -1, 1 ) ), Math.atan2( v[ 1 ], v[ 0 ] ) ];
	}
	// Colours come back from the browser as rgb() or color(srgb ...); keep them as numbers.
	function parse( str ) {
		var n = ( str.match( /-?[\d.]+(e-?\d+)?/g ) || [ '0', '0', '0' ] ).map( Number );
		if ( /^color\(/.test( str ) ) {
			return [ n[ 0 ] * 255, n[ 1 ] * 255, n[ 2 ] * 255, n.length > 3 ? n[ 3 ] : 1 ];
		}
		return [ n[ 0 ], n[ 1 ], n[ 2 ], n.length > 3 ? n[ 3 ] : 1 ];
	}
	function rgba( c, a ) {
		return 'rgba(' + Math.round( c[ 0 ] ) + ',' + Math.round( c[ 1 ] ) + ',' + Math.round( c[ 2 ] ) + ',' + ( c[ 3 ] * ( a === undefined ? 1 : a ) ) + ')';
	}

	function init( box ) {
		var pins = JSON.parse( box.getAttribute( 'data-pins' ) || '[]' );
		var L = JSON.parse( box.getAttribute( 'data-labels' ) || '{}' );
		var stage = box.querySelector( '[data-stage]' );
		// A small map inside an opened list row shows just that one show.
		var mini = box.hasAttribute( 'data-mini' );
		var list = mini ? null : ( box.parentNode.querySelector( '.lamtd-list' ) || document.querySelector( '.lamtd-list' ) );
		var canvas = document.createElement( 'canvas' );
		canvas.className = 'lamtdp-map__canvas';
		canvas.setAttribute( 'aria-hidden', 'true' );
		stage.appendChild( canvas );
		var ctx = canvas.getContext( '2d' );
		var starEl = document.createElement( 'div' );
		starEl.className = 'lamtdp-map__star';
		starEl.hidden = true;
		starEl.setAttribute( 'aria-hidden', 'true' );
		starEl.innerHTML = '<i></i><em><b></b><span></span></em>';
		stage.appendChild( starEl );
		// Hovering a show with a mouse: a small glass hint says it can be clicked.
		var hintEl = document.createElement( 'div' );
		hintEl.className = 'lamtdp-map__hint';
		hintEl.setAttribute( 'aria-hidden', 'true' );
		hintEl.innerHTML = '<span></span><svg viewBox="0 0 16 16" width="12" height="12"><path d="M8 3v10m0 0 4-4m-4 4-4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		stage.appendChild( hintEl );

		// The numbers, in the empty space beside the globe.
		var meta = document.createElement( 'div' );
		meta.className = 'lamtdp-map__meta';
		meta.innerHTML = '<div class="lamtdp-map__stats"><div class="lamtdp-map__stat"><b data-shows>0</b><span data-shows-l></span></div><div class="lamtdp-map__stat" data-cbox><b data-countries>0</b><span data-countries-l></span></div><div class="lamtdp-map__stat" data-kbox><b data-km>0</b><span data-km-l></span></div></div>' +
			'<button type="button" class="lamtdp-map__next" data-next><span data-next-l></span><b data-next-v></b><em data-next-w></em></button>';
		box.appendChild( meta );
		meta.querySelector( '[data-next-l]' ).textContent = L.next;

		// Controls.
		var ui = document.createElement( 'div' );
		ui.className = 'lamtdp-map__ui';
		ui.innerHTML = '<button type="button" class="lamtdp-map__play" data-play><span class="lamtdp-map__playicon" aria-hidden="true"></span><span data-playtext></span></button>' +
			'<div class="lamtdp-map__zoom"><button type="button" data-zin aria-label="">+</button><button type="button" data-zout aria-label="">−</button><button type="button" data-fit aria-label=""><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><circle cx="8" cy="8" r="5.5" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="8" cy="8" r="1.6" fill="currentColor"/></svg></button></div>';
		box.appendChild( ui );
		var playBtn = ui.querySelector( '[data-play]' );
		playBtn.querySelector( '[data-playtext]' ).textContent = L.play;
		ui.querySelector( '[data-zin]' ).setAttribute( 'aria-label', L.zoomIn );
		ui.querySelector( '[data-zout]' ).setAttribute( 'aria-label', L.zoomOut );
		ui.querySelector( '[data-fit]' ).setAttribute( 'aria-label', L.fit );
		var hint = document.createElement( 'div' );
		hint.className = 'lamtdp-map__hint';
		hint.textContent = L.hint;
		box.appendChild( hint );
		var card = document.createElement( 'div' );
		card.className = 'lamtdp-map__card';
		card.hidden = true;
		box.appendChild( card );

		// Pins, plus a hidden button for each so keyboards and screen readers can reach them.
		var sr = document.createElement( 'ul' );
		sr.className = 'lamtdp-map__sr';
		box.appendChild( sr );
		pins.forEach( function ( p ) {
			p.v = unit( p.lat, p.lng );
			p.on = true;
			p.inArea = true;
			p.grow = reduce ? 1 : 0;
			var li = document.createElement( 'li' );
			p.btn = document.createElement( 'button' );
			p.btn.type = 'button';
			p.btn.textContent = p.venue + ', ' + p.city + ', ' + p.date;
			p.btn.addEventListener( 'click', function () {
				pick( p, false, true );
				flashRow( p );
			} );
			li.appendChild( p.btn );
			sr.appendChild( li );
		} );

		// Colours and type from the design settings.
		var probe = document.createElement( 'i' );
		probe.style.display = 'none';
		box.appendChild( probe );
		var C = {}, font = 'sans-serif', sig = '';
		var VARS = { text: 'text', muted: 'muted', accent: 'accent', bg: 'bg', line: 'line', g1: 'grad1', g2: 'grad2', g3: 'grad3', g4: 'grad4', on: 'st-on', pre: 'st-pre', soon: 'st-soon', near: 'st-near', out: 'st-out', fest: 'fest' };
		// The map's own colours (Tour map settings), each falling back to the design settings.
		var MAPV = { land: [ 'land', 'muted' ], lit: [ 'lit', 'accent' ], globe: [ 'globe', 'bg' ], glow: [ 'glow', 'accent' ], label: [ 'label', 'text' ], r1: [ 'r1', 'grad1' ], r2: [ 'r2', 'grad2' ], r3: [ 'r3', 'grad3' ], r4: [ 'r4', 'grad4' ] };
		// Terrain style, strengths and what's switched off.
		var LOOK = {};
		try {
			LOOK = JSON.parse( box.getAttribute( 'data-look' ) || '{}' ) || {};
		} catch ( e ) {}
		var OFF = {};
		( LOOK.off || [] ).forEach( function ( k ) {
			OFF[ k ] = true;
		} );
		var landA = clamp( ( +LOOK.land || 100 ) / 100, 0.1, 1.5 ), glowA = LOOK.glow === undefined ? 1 : clamp( +LOOK.glow / 100, 0, 2 ), dotK = clamp( ( +LOOK.dot || 100 ) / 100, 0.4, 1.8 ), terrain = LOOK.style || 'dots';
		[ 'stats', 'shows', 'places', 'km', 'next', 'play', 'zoom', 'labels', 'route', 'glow' ].forEach( function ( k ) {
			box.classList.toggle( 'lamtdp-off-' + k, !! OFF[ k ] );
		} );
		function readColours() {
			var s = '';
			Object.keys( MAPV ).forEach( function ( k ) {
				probe.style.color = 'var(--lamtdp-' + MAPV[ k ][ 0 ] + ', var(--lamtd-' + MAPV[ k ][ 1 ] + '))';
				var c = getComputedStyle( probe ).color;
				s += c;
				C[ k ] = parse( c );
			} );
			Object.keys( VARS ).forEach( function ( k ) {
				probe.style.color = 'var(--lamtd-' + VARS[ k ] + ')';
				var c = getComputedStyle( probe ).color;
				s += c;
				C[ k ] = parse( c );
			} );
			font = getComputedStyle( box ).fontFamily || font;
			s += font;
			if ( s !== sig ) {
				sig = s;
				return true;
			}
			return false;
		}
		function pinColour( p ) {
			if ( p.fest ) {
				return C.fest;
			}
			return C[ { pre: 'pre', soon: 'soon', near: 'near', out: 'out', cancelled: 'out' }[ p.status ] || 'on' ];
		}

		// Geometry.
		var dpr = 1, W = 0, H = 0, cx = 0, cy = 0, R0 = 1, narrow = false;
		function layout() {
			W = stage.clientWidth;
			H = stage.clientHeight;
			dpr = Math.min( 2, window.devicePixelRatio || 1 );
			canvas.width = Math.round( W * dpr );
			canvas.height = Math.round( H * dpr );
			canvas.style.width = W + 'px';
			canvas.style.height = H + 'px';
			narrow = W < 640;
			box.classList.toggle( 'is-narrow', narrow );
			// On a short, wide map (an iPad, say) the big numbers can crowd the next show
			// and Play the tour: step the numbers down until everything fits.
			var meta = box.querySelector( '.lamtdp-map__meta' );
			box.classList.remove( 'is-tight', 'is-tighter' );
			if ( meta && ! narrow && ! mini && meta.scrollHeight > meta.clientHeight + 1 ) {
				box.classList.add( 'is-tight' );
				if ( meta.scrollHeight > meta.clientHeight + 1 ) {
					box.classList.add( 'is-tighter' );
				}
			}
			if ( mini ) {
				cx = W / 2;
				cy = H * 0.55;
				R0 = region ? Math.min( W * 0.4, H * 0.4 ) : Math.min( W * 0.34, H * 0.4 );
			} else if ( narrow ) {
				cx = W / 2;
				cy = H * 0.62;
				R0 = region ? Math.min( W * 0.46, H * 0.36 ) : Math.min( W * 0.36, H * 0.3 );
			} else {
				cx = W * 0.64;
				cy = H * 0.5;
				R0 = region ? Math.min( H * 0.44, W * 0.3 ) : Math.min( H * 0.39, W * 0.25 );
			}
			request();
		}

		// The camera: centre longitude and latitude, and zoom.
		var view = { l: 0, p: 0.5, k: 1 }, base = { l: 0, p: 0.5 };
		var sl = 0, cl = 1, sp = 0, cp = 1, Rk = 1;
		// A country or continent lies on a tilted plane seen in perspective; the world is a globe.
		var region = null, ct = 1, st = 0, Dp = 1000;
		function camera() {
			sl = Math.sin( view.l );
			cl = Math.cos( view.l );
			sp = Math.sin( view.p );
			cp = Math.cos( view.p );
			Rk = R0 * view.k;
			var tb = region ? 0.62 : 0;
			ct = Math.cos( tb );
			st = Math.sin( tb );
			Dp = Math.max( W, H, 300 ) * 1.6;
		}
		// How far south of a place to aim so it sits in the open part of the globe. The same distance on
		// screen at every zoom, so a close zoom doesn't land somewhere else entirely.
		function tiltOff( k ) {
			return region ? 0 : Math.asin( Math.sin( TILT ) / Math.max( 1, k || view.k ) );
		}
		// Screen x, y, depth, and whether it can be seen (a raised point can peek over the edge).
		function proj( v, lift ) {
			var f = 1 + ( lift || 0 ), X = v[ 0 ], Y = v[ 1 ], Z = v[ 2 ];
			var x = ( -sl * X + cl * Y ) * f, t = cl * X + sl * Y, y = ( cp * Z - sp * t ) * f, z = ( sp * Z + cp * t ) * f;
			if ( region ) {
				var zz = z - 1, y2 = y * ct + zz * st, z2 = -y * st + zz * ct, k = Dp / ( Dp - Rk * z2 );
				return { x: cx + Rk * x * k, y: cy - Rk * y2 * k, z: z, s: k, vis: z > 0 };
			}
			return { x: cx + Rk * x, y: cy - Rk * y, z: z, s: 1, vis: z > 0 || x * x + y * y > 1 };
		}

		// Land dots.
		var DX = null, DY = null, DZ = null, lit = null, nDots = 0, gridStep = 0.9;
		function world( data ) {
			var ll = [], i, j;
			region = null;
			if ( data.r ) {
				// Rows of dots on a staggered grid (see tools/build-regions.js).
				data.r.forEach( function ( row ) {
					var lat = data.lat0 - ( row[ 0 ] + 0.5 ) * data.step, ls = data.step / Math.cos( lat * D2R ), off = ( row[ 0 ] & 1 ) * 0.5;
					for ( j = 1; j < row.length; j += 2 ) {
						for ( var c = row[ j ]; c < row[ j ] + row[ j + 1 ]; c++ ) {
							ll.push( lat, data.lng0 + ( c + off ) * ls );
						}
					}
				} );
				gridStep = data.step;
				region = { c: data.c, f: data.f };
			} else {
				for ( i = 0; i < data.d.length; i++ ) {
					ll.push( data.d[ i ] / 10 );
				}
				gridStep = data.step || 0.9;
			}
			nDots = ll.length / 2;
			DX = new Float32Array( nDots );
			DY = new Float32Array( nDots );
			DZ = new Float32Array( nDots );
			lit = new Uint8Array( nDots );
			for ( i = 0; i < nDots; i++ ) {
				var u = unit( ll[ i * 2 ], ll[ i * 2 + 1 ] );
				DX[ i ] = u[ 0 ];
				DY[ i ] = u[ 1 ];
				DZ[ i ] = u[ 2 ];
			}
			box.classList.toggle( 'is-region', !! region );
			layout();
			var rc = region ? unit( region.c[ 0 ], region.c[ 1 ] ) : null, reach = region ? Math.cos( Math.min( 80, region.f * 1.35 + 0.6 ) * D2R ) : -2;
			var area = box.getAttribute( 'data-area' ) || '', conts = {};
			try {
				conts = JSON.parse( box.getAttribute( 'data-continents' ) || '{}' );
			} catch ( e ) {}
			pins.forEach( function ( p ) {
				var cc = p.cc || [ '', '' ];
				if ( ! region ) {
					p.inArea = true;
				} else if ( cc[ 0 ] && /^[A-Z]{2}$/.test( area ) ) {
					// One country: only its own shows (a map of the USA never shows Toronto).
					p.inArea = cc[ 0 ] === area;
				} else if ( cc[ 0 ] && conts[ area ] ) {
					p.inArea = conts[ area ].indexOf( cc[ 1 ] ) > -1 || conts[ area ].indexOf( cc[ 0 ] ) > -1;
				} else {
					p.inArea = dot( p.v, rc ) >= reach;
				}
			} );
			route();
			light();
			stats();
			box.classList.add( 'is-loaded' );
			if ( mini ) {
				picked = pins[ 0 ] || null;
			}
			entrance();
		}
		// Land near a show glows faintly in the accent colour.
		function light() {
			if ( ! lit ) {
				return;
			}
			var on = pins.filter( function ( p ) {
				return p.on;
			} );
			var c1 = Math.cos( 1.8 * gridStep * D2R ), c2 = Math.cos( 3.8 * gridStep * D2R );
			for ( var i = 0; i < nDots; i++ ) {
				var best = -1;
				for ( var j = 0; j < on.length; j++ ) {
					var v = on[ j ].v, dd = DX[ i ] * v[ 0 ] + DY[ i ] * v[ 1 ] + DZ[ i ] * v[ 2 ];
					if ( dd > best ) {
						best = dd;
					}
				}
				lit[ i ] = best > c1 ? 2 : ( best > c2 ? 1 : 0 );
			}
		}

		// The route joins the visible shows (not festivals) in date order.
		var stops = [], arcs = [], prog = 0, routeKm = 0;
		function route() {
			stops = pins.filter( function ( p ) {
				return p.on && p.inArea && ! p.fest;
			} ).sort( function ( a, b ) {
				return a.iso < b.iso ? -1 : 1;
			} );
			arcs = [];
			routeKm = 0;
			for ( var i = 1; i < stops.length; i++ ) {
				var a = stops[ i - 1 ].v, b = stops[ i ].v, w = Math.acos( clamp( dot( a, b ), -1, 1 ) );
				routeKm += w * 6371;
				var hgt = 0.01 + 0.2 * Math.min( w, 0.7 ), n = Math.max( 8, Math.round( 10 + w * 40 ) ), pts = [];
				for ( var j = 0; j <= n; j++ ) {
					var t = j / n;
					pts.push( [ slerp( a, b, t ), hgt * Math.sin( Math.PI * t ) ] );
				}
				arcs.push( pts );
			}
		}
		// While the tour plays, only the city it is at and the two stops either side are named.
		// Returns how many stops away a city is (fractional, so names fade as the dot moves).
		function playNear( p ) {
			var best = 99;
			( p.members || [ p ] ).forEach( function ( m ) {
				var i = stops.indexOf( m );
				if ( i > -1 ) {
					best = Math.min( best, Math.abs( i - prog ) );
				}
			} );
			return best;
		}
		// Brightness for a name that far from the dot: full at the dot, darker with each stop
		// into the past or the future, gone beyond two.
		function playLit( p ) {
			var d = playNear( p );
			return clamp( ( 2.7 - d ) / 0.7, 0, 1 ) * ( 1 - 0.28 * Math.min( d, 2 ) );
		}
		function along( q ) {
			var i = clamp( Math.floor( q ), 0, arcs.length - 1 ), pts = arcs[ i ], f = clamp( q - i, 0, 1 ) * ( pts.length - 1 );
			var j = Math.min( pts.length - 2, Math.floor( f ) ), t = f - j;
			return [ slerp( pts[ j ][ 0 ], pts[ j + 1 ][ 0 ], t ), pts[ j ][ 1 ] + ( pts[ j + 1 ][ 1 ] - pts[ j ][ 1 ] ) * t ];
		}

		// Drawing.
		var hoverMoving = false;
		// Zooming in on the world: past the globe's own dots, finer dots are made from the country outlines
		// (assets/data/land.json, drawn once into a land mask), so a small country like the UK stays crisp.
		var KMAX_WORLD = 24, landMask = null, maskBusy = false, MW = 4096, MH = 2048;
		function loadMask() {
			var url = box.getAttribute( 'data-land' );
			if ( landMask || maskBusy || ! url || ! window.lamtdpGeo ) {
				return;
			}
			maskBusy = true;
			fetch( url ).then( function ( r ) {
				return r.json();
			} ).then( function ( d ) {
				var t = d.topo, all = window.lamtdpGeo.merge( t, t.objects.countries.geometries );
				var cv = document.createElement( 'canvas' );
				cv.width = MW;
				cv.height = MH;
				var c2 = cv.getContext( '2d', { willReadFrequently: true } );
				c2.fillStyle = '#000';
				c2.beginPath();
				( 'MultiPolygon' === all.type ? all.coordinates : [ all.coordinates ] ).forEach( function ( poly ) {
					poly.forEach( function ( ring ) {
						ring.forEach( function ( q, i ) {
							var x = ( q[ 0 ] + 180 ) / 360 * MW, y = ( 90 - q[ 1 ] ) / 180 * MH;
							if ( i ) {
								c2.lineTo( x, y );
							} else {
								c2.moveTo( x, y );
							}
						} );
						c2.closePath();
					} );
				} );
				c2.fill( 'evenodd' );
				var px = c2.getImageData( 0, 0, MW, MH ).data, m = new Uint8Array( MW * MH );
				for ( var i = 0; i < m.length; i++ ) {
					m[ i ] = px[ i * 4 + 3 ] > 100 ? 1 : 0;
				}
				landMask = m;
				request();
			} ).catch( function () {
				maskBusy = false;
			} );
		}
		function onLand( lat, lng ) {
			var x = Math.floor( ( ( ( lng + 180 ) % 360 + 360 ) % 360 ) / 360 * MW ), y = Math.floor( ( 90 - lat ) / 180 * MH );
			return y >= 0 && y < MH && landMask[ y * MW + x ] === 1;
		}
		// The point on the globe under a screen pixel, or null for sky.
		function unproj( px, py ) {
			var x = ( px - cx ) / Rk, y = ( cy - py ) / Rk, q = x * x + y * y;
			if ( q > 1 ) {
				return null;
			}
			var z = Math.sqrt( 1 - q ), Z = cp * y + sp * z, t = -sp * y + cp * z, X = -sl * x + cl * t, Y = cl * x + sl * t;
			return [ Math.asin( Math.max( -1, Math.min( 1, Z ) ) ) * 180 / Math.PI, Math.atan2( Y, X ) * 180 / Math.PI ];
		}
		// The latitude/longitude box the screen shows, when the whole screen is land or sea
		// (no sky). Longitudes are kept next to the centre's so the box never wraps.
		function screenWindow() {
			var mid = unproj( W / 2, H / 2 );
			if ( ! mid ) {
				return null;
			}
			var la1 = 90, la2 = -90, dl = 0, N = 6;
			for ( var i = 0; i <= N; i++ ) {
				for ( var j = 0; j <= N; j++ ) {
					var g = unproj( W * i / N, H * j / N );
					if ( ! g ) {
						return null;
					}
					var d = ( ( g[ 1 ] - mid[ 1 ] ) % 360 + 540 ) % 360 - 180;
					la1 = Math.min( la1, g[ 0 ] );
					la2 = Math.max( la2, g[ 0 ] );
					dl = Math.max( dl, Math.abs( d ) );
				}
			}
			if ( la2 - la1 > 120 ) {
				return null;
			}
			return { lat: mid[ 0 ], lng: mid[ 1 ], la1: la1, la2: la2, dl: dl * 1.08 };
		}
		// One level of fine dots: a staggered grid every s degrees, like the globe's own dots.
		function detailDots( paths, B, s, mark, dotSize, litPins ) {
			var D = 180 / Math.PI, lat0 = view.p * D, lng0 = view.l * D, dmax = 0, win = screenWindow();
			[ [ 0, 0 ], [ W, 0 ], [ 0, H ], [ W, H ] ].forEach( function ( c ) {
				dmax = Math.max( dmax, Math.hypot( c[ 0 ] - cx, c[ 1 ] - cy ) );
			} );
			var ang = dmax >= Rk ? 90 : Math.asin( dmax / Rk ) * D + s;
			var la1 = Math.max( -85, lat0 - ang ), la2 = Math.min( 85, lat0 + ang );
			if ( win ) {
				// Zoomed in, the globe's centre is far off screen: only walk the patch of land
				// the screen shows, not the whole half of the globe (that made long tours stutter).
				lat0 = win.lat;
				lng0 = win.lng;
				la1 = Math.max( -85, win.la1 - s );
				la2 = Math.min( 85, win.la2 + s );
			}
			var c1 = Math.cos( 1.8 * s * D2R ), c2 = Math.cos( 3.8 * s * D2R ), step = Rk * s * D2R;
			for ( var r = Math.ceil( la1 / s ); r * s <= la2; r++ ) {
				var lat = r * s, cl2 = Math.cos( lat * D2R ), ls = s / Math.max( 0.05, cl2 ), off = ( r & 1 ) * 0.5;
				var span = win ? Math.min( 180, win.dl + ls ) : ( ang >= 89 || Math.abs( lat ) + ang > 88 ? 180 : Math.min( 180, ang / Math.max( 0.05, cl2 ) ) );
				var sz = Math.sin( lat * D2R );
				for ( var c = Math.ceil( ( lng0 - span ) / ls - off ); ( c + off ) * ls <= lng0 + span; c++ ) {
					var lng = ( c + off ) * ls;
					if ( ! onLand( lat, lng ) ) {
						continue;
					}
					var lo = lng * D2R, X = cl2 * Math.cos( lo ), Y = cl2 * Math.sin( lo );
					var x = -sl * X + cl * Y, t = cl * X + sl * Y, y = cp * sz - sp * t, z = sp * sz + cp * t;
					if ( z <= 0 ) {
						continue;
					}
					var px = cx + Rk * x, py = cy - Rk * y;
					if ( px < -10 || py < -10 || px > W + 10 || py > H + 10 ) {
						continue;
					}
					var best = -1;
					for ( var j = 0; j < litPins.length; j++ ) {
						var v = litPins[ j ].v, dd = X * v[ 0 ] + Y * v[ 1 ] + sz * v[ 2 ];
						if ( dd > best ) {
							best = dd;
						}
					}
					var lv = best > c1 ? 2 : ( best > c2 ? 1 : 0 ), b = Math.min( B - 1, Math.floor( z * B ) ), zk = 0.55 + 0.45 * z;
					mark( paths[ b + B * lv ], px, py, clamp( step * 0.52, 0.8, dotCap ) * dotSize * zk, 'lines' === terrain ? Math.max( zk, z ) : zk, step );
				}
			}
		}

		var picked = null, hover = null, playing = false, runner = null, t0 = performance.now();
		var dotCap = 9;
		function draw( now ) {
			camera();
			// On the way down to the street map the dots stay fine instead of swelling into blocks.
			dotCap = TILES && pins[ 0 ] ? 9 - 6.5 * clamp( ( zoomNow() - 4.6 ) / 2.6, 0, 1 ) : 9;
			if ( TILES ) {
				tA = pins[ 0 ] ? streetA( zoomNow() ) : 0;
			}
			ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
			ctx.clearRect( 0, 0, W, H );
			if ( ! C.text ) {
				return;
			}

			// Atmosphere and the sphere itself: barely there.
			if ( region && ! OFF.glow ) {
				var rg = ctx.createRadialGradient( cx, cy, 0, cx, cy, Math.max( W, H ) * 0.6 );
				rg.addColorStop( 0, rgba( C.glow, 0.08 * glowA ) );
				rg.addColorStop( 1, rgba( C.glow, 0 ) );
				ctx.fillStyle = rg;
				ctx.fillRect( 0, 0, W, H );
			}
			var g = ctx.createRadialGradient( cx, cy, Rk, cx, cy, Rk * 1.3 );
			g.addColorStop( 0, rgba( C.glow, Math.min( 1, 0.16 * glowA ) ) );
			g.addColorStop( 0.3, rgba( C.glow, Math.min( 1, 0.06 * glowA ) ) );
			g.addColorStop( 1, rgba( C.glow, 0 ) );
			ctx.fillStyle = g;
			if ( ! region && ! OFF.glow ) {
				ctx.fillRect( 0, 0, W, H );
			}
			ctx.beginPath();
			ctx.arc( cx, cy, Rk, 0, Math.PI * 2 );
			ctx.fillStyle = rgba( C.globe );
			if ( ! region ) {
				ctx.fill();
			}
			var s = ctx.createRadialGradient( cx - Rk * 0.35, cy - Rk * 0.4, Rk * 0.05, cx, cy, Rk );
			s.addColorStop( 0, rgba( C.text, 0.045 ) );
			s.addColorStop( 1, rgba( C.text, 0 ) );
			ctx.lineWidth = 1;
			ctx.strokeStyle = rgba( C.text, 0.12 );
			if ( ! region ) {
				ctx.fillStyle = s;
				ctx.fill();
				ctx.stroke();
			}

			var landV = landA * ( 1 - tA );
			// Land: one path per depth band, so the far side fades and shrinks like a real sphere.
			var smooth = shaped(), dotStyle = smooth ? standIn() : terrain;
			if ( smooth && shapes ) {
				// The outlines ease in once they arrive.
				shapeT = shapeT || now || performance.now();
				var sA = reduce ? 1 : clamp( ( ( now || performance.now() ) - shapeT ) / 450, 0, 1 );
				drawShapes( landV * sA );
				if ( sA < 1 ) {
					request();
				}
			} else if ( smooth ) {
				loadShapes();
			}
			if ( DX && dotStyle ) {
				var B = 5, paths = [], i, b;
				for ( b = 0; b < B * 3 + 1; b++ ) {
					paths.push( new Path2D() );
				}
				var stepW = Rk * gridStep * D2R, size = clamp( stepW * 0.52, 0.8, dotCap ) * dotK, back = view.k < 1.4 && ! region;
				// Fine dots take over from the globe's dots as you zoom in (world map only).
				var dA = 0;
				if ( ! region && view.k > 2.6 ) {
					if ( landMask ) {
						dA = clamp( ( view.k - 2.6 ) / 1.4, 0, 1 );
					} else {
						loadMask();
					}
				}
				// One mark of land, in the chosen terrain style.
				var mark = function ( path, x0, y0, d, k, st2 ) {
					var step = st2 || stepW;
					if ( 'round' === dotStyle ) {
						path.moveTo( x0 + d / 2, y0 );
						path.arc( x0, y0, d / 2, 0, 6.2832 );
					} else if ( 'lines' === dotStyle ) {
						var lw = step * k * 1.04;
						path.rect( x0 - lw / 2, y0 - Math.max( 0.6, d * 0.2 ), lw, Math.max( 1.2, d * 0.4 ) );
					} else if ( 'cross' === dotStyle ) {
						var th = Math.max( 0.7, d * 0.22 );
						path.rect( x0 - d / 2, y0 - th / 2, d, th );
						path.rect( x0 - th / 2, y0 - d / 2, th, d );
					} else {
						path.rect( x0 - d / 2, y0 - d / 2, d, d );
					}
				};
				for ( i = 0; region && i < nDots; i++ ) {
					var q = proj( [ DX[ i ], DY[ i ], DZ[ i ] ] );
					if ( ! q.vis || q.x < -10 || q.y < -10 || q.x > W + 10 || q.y > H + 10 ) {
						continue;
					}
					b = isFinite( q.s ) ? clamp( Math.floor( ( q.s - 0.78 ) / 0.42 * B ), 0, B - 1 ) : B - 1;
					mark( paths[ b + B * lit[ i ] ], q.x, q.y, size * q.s, q.s );
				}
				for ( i = 0; ! region && dA < 1 && i < nDots; i++ ) {
					var X = DX[ i ], Y = DY[ i ], Z = DZ[ i ];
					var x = -sl * X + cl * Y, t = cl * X + sl * Y, y = cp * Z - sp * t, z = sp * Z + cp * t;
					var px = cx + Rk * x, py = cy - Rk * y;
					if ( px < -10 || py < -10 || px > W + 10 || py > H + 10 ) {
						continue;
					}
					if ( z <= 0 ) {
						if ( back && z < -0.2 ) {
							paths[ B * 3 ].rect( px - 0.5, py - 0.5, 1, 1 );
						}
						continue;
					}
					b = Math.min( B - 1, Math.floor( z * B ) );
					var zk = 0.55 + 0.45 * z;
					mark( paths[ b + B * lit[ i ] ], px, py, size * zk, 'lines' === dotStyle ? Math.max( zk, z ) : zk );
				}
				var fillBands = function ( ps, v ) {
					for ( b = 0; b < B; b++ ) {
						var a = 0.18 + 0.82 * Math.pow( ( b + 0.5 ) / B, 0.8 );
						ctx.fillStyle = rgba( C.land, Math.min( 1, a * ( region ? 0.7 : 0.5 ) * v ) );
						ctx.fill( ps[ b ] );
						ctx.fillStyle = rgba( C.lit, Math.min( 1, a * 0.55 * v ) );
						ctx.fill( ps[ b + B ] );
						ctx.fillStyle = rgba( C.lit, Math.min( 1, a * v ) );
						ctx.fill( ps[ b + B * 2 ] );
					}
				};
				ctx.fillStyle = rgba( C.land, 0.07 * landV * ( 1 - dA ) );
				ctx.fill( paths[ B * 3 ] );
				if ( dA < 1 ) {
					fillBands( paths, landV * ( 1 - dA ) );
				}
				if ( dA > 0 ) {
					// Pick the grid level that keeps dots about 7px apart; blend two levels so nothing pops.
					var litOn = pins.filter( function ( p ) {
						return p.on;
					} ), lvl = clamp( Math.log( Rk * 0.9 * D2R / 7 ) / Math.LN2, 0, 3 ), n0 = Math.floor( lvl ), fr = n0 >= 3 ? 0 : lvl - n0;
					[ [ n0, 1 - fr ], [ n0 + 1, fr ] ].forEach( function ( L ) {
						if ( L[ 1 ] < 0.02 ) {
							return;
						}
						var dp = [];
						for ( var bb = 0; bb < B * 3; bb++ ) {
							dp.push( new Path2D() );
						}
						detailDots( dp, B, 0.9 / Math.pow( 2, L[ 0 ] ), mark, dotK, litOn );
						fillBands( dp, landV * dA * L[ 1 ] );
					} );
				}
			}
			if ( LOOK.grid ) {
				graticule();
			}
			if ( TILES ) {
				streets();
			}

			// The route, in the gradient colours, drawn on as it arrives.
			if ( arcs.length && ! OFF.route ) {
				var f0 = proj( stops[ 0 ].v ), f1 = proj( stops[ stops.length - 1 ].v );
				if ( ! isFinite( f0.x + f0.y + f1.x + f1.y ) ) {
					f0 = { x: 0, y: 0 };
					f1 = { x: W, y: H };
				}
				var lg = ctx.createLinearGradient( f0.x, f0.y, f1.x + ( f1.x === f0.x ? 1 : 0 ), f1.y );
				lg.addColorStop( 0, rgba( C.r1 ) );
				lg.addColorStop( 0.33, rgba( C.r2 ) );
				lg.addColorStop( 0.66, rgba( C.r3 ) );
				lg.addColorStop( 1, rgba( C.r4 ) );
				ctx.lineCap = 'round';
				ctx.lineJoin = 'round';
				if ( playing ) {
					strokeRoute( arcs.length, rgba( C.text, 0.14 ), 1 );
				}
				strokeRoute( prog, lg, 1.8 );
			}

			// Pins: thin stems standing out of the globe, nearest drawn last.
			var vis = pins.filter( function ( p ) {
				p.seen = false;
				return p.on && p.inArea && p.grow > 0;
			} ).map( function ( p ) {
				p.b = proj( p.v, 0 );
				return p;
			} ).filter( function ( p ) {
				return p.b.z > -0.02;
			} ).sort( function ( a, c ) {
				return a.b.z - c.b.z;
			} );
			var pr = clamp( 3.6 * Math.sqrt( view.k ), 3.6, 6 );
			hoverMoving = false;
			// While the tour plays there are no "N dates" bubbles: just the dots and the city in focus.
			if ( playing ) {
				vis.forEach( function ( p ) {
					p.cl = null;
				} );
				clusters = [];
			} else {
				clusters = group( vis );
			}
			vis.forEach( function ( p ) {
				if ( p.cl ) {
					p.h = null;
					return;
				}
				var hvT = p === hover ? 1 : 0;
				p.hv = p.hv === undefined ? hvT : p.hv + ( hvT - p.hv ) * ( reduce ? 1 : 0.22 );
				if ( Math.abs( hvT - p.hv ) > 0.004 ) {
					hoverMoving = true;
				} else {
					p.hv = hvT;
				}
				var hq = p.hv * p.hv * ( 3 - 2 * p.hv ), lift = p === picked ? 1 : hq;
				var gr = ease( p.grow ), h = proj( p.v, ( 22 + 8 * lift ) / Rk * gr ), col = pinColour( p ), fade = region ? 1 : clamp( p.b.z * 8, 0, 1 );
				p.h = h;
				p.seen = fade > 0.4;
				ctx.globalAlpha = fade * ( 1 - tA );
				ctx.fillStyle = rgba( col, 0.35 );
				ctx.beginPath();
				ctx.ellipse( p.b.x, p.b.y, 3.2, 3.2 * Math.max( 0.25, p.b.z ), 0, 0, Math.PI * 2 );
				ctx.fill();
				ctx.strokeStyle = rgba( col, 0.7 );
				ctx.lineWidth = 1.2;
				ctx.beginPath();
				ctx.moveTo( p.b.x, p.b.y );
				ctx.lineTo( h.x, h.y );
				ctx.stroke();
				if ( p === picked ) {
					var ph = ( ( now - t0 ) % 1600 ) / 1600;
					ctx.strokeStyle = rgba( col, 0.6 * ( 1 - ph ) );
					ctx.lineWidth = 1.5;
					ctx.beginPath();
					ctx.arc( h.x, h.y, pr + 2 + ph * 16, 0, Math.PI * 2 );
					ctx.stroke();
				}
				var r = pr * ( 1 + 0.45 * lift ) * ( 0.4 + 0.6 * gr );
				if ( hq > 0.01 && p !== picked ) {
					// Hover: a soft glow and a ring that opens around the pin, so it reads as something to tap.
					ctx.save();
					ctx.shadowColor = rgba( col, 0.9 * hq );
					ctx.shadowBlur = 18 * hq;
					ctx.fillStyle = rgba( col, 0.16 * hq );
					ctx.beginPath();
					ctx.arc( h.x, h.y, r + 9 * hq, 0, Math.PI * 2 );
					ctx.fill();
					ctx.restore();
					ctx.strokeStyle = rgba( C.text, 0.85 * hq );
					ctx.lineWidth = 1.6;
					ctx.beginPath();
					ctx.arc( h.x, h.y, r + 3 + 5 * hq, 0, Math.PI * 2 );
					ctx.stroke();
				}
				ctx.fillStyle = rgba( col );
				ctx.strokeStyle = rgba( C.bg );
				ctx.lineWidth = 1.5;
				ctx.beginPath();
				if ( p.fest ) {
					if ( ctx.roundRect ) {
						ctx.roundRect( h.x - r, h.y - r, r * 2, r * 2, r * 0.45 );
					} else {
						ctx.rect( h.x - r, h.y - r, r * 2, r * 2 );
					}
				} else {
					ctx.arc( h.x, h.y, r, 0, Math.PI * 2 );
				}
				ctx.fill();
				ctx.stroke();
				ctx.globalAlpha = 1;
			} );

			// The dot that travels the tour.
			if ( runner ) {
				var rp = proj( runner[ 0 ], runner[ 1 ] );
				if ( rp.vis ) {
					ctx.save();
					ctx.shadowColor = rgba( C.accent );
					ctx.shadowBlur = 14;
					ctx.fillStyle = rgba( C.text );
					ctx.beginPath();
					ctx.arc( rp.x, rp.y, 4.5, 0, Math.PI * 2 );
					ctx.fill();
					ctx.restore();
				}
			}
			clusters.forEach( function ( g ) {
				drawCluster( g, now );
			} );
			if ( OFF.labels || tA > 0.5 ) {
				starEl.hidden = true;
			} else {
				// The bubbles say "N dates" themselves, so they get no name beside them.
				labels( vis.filter( function ( p ) {
					return ! p.cl;
				} ), now );
			}
			venuePin( now );
		}


		// Street map: a row map keeps zooming past the globe into the streets around the venue.
		var TILES = null;
		try {
			TILES = mini ? JSON.parse( box.getAttribute( 'data-tiles' ) || 'null' ) : null;
		} catch ( e ) {}
		var tiles = {}, tileN = 0, tc = null, tA = 0, ZS = 16.4, tReady = 0;
		// How far the street map has faded in at a zoom level. It starts while the land dots are still
		// fine and only goes as far as the tiles in view have arrived, so the dots melt into the streets
		// with no blank or blocky moment in between.
		function streetA( zf ) {
			var a = clamp( ( zf - 5 ) / 2.8, 0, 1 );
			return a * a * ( 3 - 2 * a ) * tReady;
		}
		// Start loading the tiles around a place for the zoom levels a street zoom passes through, and
		// call back once the middle tiles of every level have arrived (or after a short wait at most),
		// so the flight shows sharp streets all the way down instead of stretched blur.
		function preloadStreets( lat, lng, done ) {
			var top = Math.min( TILES.max || 19, Math.round( ZS + Math.log( dpr ) / Math.LN2 ) ), mid = [];
			// The middle tile of each level first (the browser fetches in order), then the ring around it.
			for ( var ring = 0; ring <= 1; ring++ ) {
				for ( var z = 6; z <= top; z++ ) {
					var n = Math.pow( 2, z ), X = Math.floor( ( lng + Math.PI ) / ( 2 * Math.PI ) * n ), Y = Math.floor( ( 1 - Math.log( Math.tan( lat ) + 1 / Math.cos( lat ) ) / Math.PI ) / 2 * n );
					for ( var dy = -ring; dy <= ring; dy++ ) {
						for ( var dx = -ring; dx <= ring; dx++ ) {
							if ( ( ring && ! dx && ! dy ) || Y + dy < 0 || Y + dy >= n ) {
								continue;
							}
							tile( z, ( ( X + dx ) % n + n ) % n, Y + dy, true );
						}
					}
					if ( ! ring ) {
						mid.push( z + '/' + ( ( X % n + n ) % n ) + '/' + Y );
					}
				}
			}
			var t0 = performance.now();
			( function wait() {
				var left = mid.filter( function ( id ) {
					return tiles[ id ] && ! tiles[ id ].ok && ! tiles[ id ].bad;
				} );
				if ( ! left.length || performance.now() - t0 > 2500 ) {
					done();
				} else {
					setTimeout( wait, 60 );
				}
			} )();
		}
		var attrEl = null, streetBtn = null;
		if ( TILES && TILES.url ) {
			attrEl = document.createElement( 'div' );
			attrEl.className = 'lamtdp-map__attr';
			attrEl.innerHTML = TILES.link ? '<a target="_blank" rel="noopener"></a>' : '<span></span>';
			attrEl.firstChild.textContent = TILES.attr || '';
			if ( TILES.link ) {
				attrEl.firstChild.href = TILES.link;
			}
			box.appendChild( attrEl );
			streetBtn = document.createElement( 'button' );
			streetBtn.type = 'button';
			streetBtn.className = 'lamtdp-map__street';
			streetBtn.innerHTML = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M8 1.6a4.6 4.6 0 0 0-4.6 4.6C3.4 9.7 8 14.4 8 14.4s4.6-4.7 4.6-8.2A4.6 4.6 0 0 0 8 1.6Z" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="8" cy="6.2" r="1.7" fill="currentColor"/></svg><span></span>';
			box.appendChild( streetBtn );
		} else {
			TILES = null;
		}
		// Web Mercator zoom level that matches the camera at the middle of the map.
		function zoomNow() {
			return Math.log( 2 * Math.PI * Math.max( 0.05, Math.cos( view.p ) ) * Rk / 256 ) / Math.LN2;
		}
		// The camera zoom (view.k) for a Web Mercator zoom level at a latitude.
		function kForZoom( z, lat ) {
			return 256 * Math.pow( 2, z ) / ( 2 * Math.PI * Math.max( 0.05, Math.cos( lat ) ) * R0 );
		}
		function tileSrc( z, x, y ) {
			if ( window.lamtdpTileSrc ) {
				var own = window.lamtdpTileSrc( z, x, y, TILES );
				if ( own ) {
					return own;
				}
			}
			var dark = C.globe && ( C.globe[ 0 ] * 0.3 + C.globe[ 1 ] * 0.59 + C.globe[ 2 ] * 0.11 ) < 110;
			var sub = TILES.sub || '';
			return TILES.url.replace( '{z}', z ).replace( '{x}', x ).replace( '{y}', y )
				.replace( '{s}', sub ? sub.charAt( ( x + y ) % sub.length ) : '' )
				.replace( '{r}', dpr > 1 ? '@2x' : '' )
				.replace( '{v}', TILES.v ? TILES.v[ dark ? 1 : 0 ] : '' );
		}
		// A loaded tile, or null (and start loading it).
		function tile( z, x, y, load ) {
			var id = z + '/' + x + '/' + y, t = tiles[ id ];
			if ( t ) {
				t.used = tileN;
				return t.ok ? t.img : null;
			}
			if ( ! load ) {
				return null;
			}
			var src = tileSrc( z, x, y );
			t = tiles[ id ] = { ok: false, used: tileN, img: null };
			if ( typeof src !== 'string' ) {
				t.img = src;
				t.ok = true;
				return src;
			}
			var img = new Image();
			img.decoding = 'async';
			img.onload = function () {
				t.ok = true;
				request();
			};
			img.onerror = function () {
				t.bad = true;
			};
			img.src = src;
			t.img = img;
			// Forget tiles not drawn for a while.
			var ids = Object.keys( tiles );
			if ( ids.length > 260 ) {
				ids.sort( function ( a, b ) {
					return tiles[ a ].used - tiles[ b ].used;
				} ).slice( 0, 80 ).forEach( function ( k ) {
					delete tiles[ k ];
				} );
			}
			return null;
		}
		// A tile corner in lat/lng (radians) → screen.
		function tilePt( z, px, py ) {
			var n = Math.PI - 2 * Math.PI * py / Math.pow( 2, z );
			var lat = Math.atan( Math.sinh( n ) ), lng = px / Math.pow( 2, z ) * 2 * Math.PI - Math.PI;
			return proj( [ Math.cos( lat ) * Math.cos( lng ), Math.cos( lat ) * Math.sin( lng ), Math.sin( lat ) ] );
		}
		// Draw one source image (or part of one) onto the screen quad of tile z/x/y.
		function quad( g, img, z, x, y, sx, sy, sw ) {
			var a = tilePt( z, x, y ), b = tilePt( z, x + 1, y ), c = tilePt( z, x, y + 1 );
			if ( ! a.vis || ! isFinite( a.x + b.x + c.x + a.y + b.y + c.y ) ) {
				return;
			}
			var iw = img.naturalWidth || img.width || 256, s = iw / 256;
			// A hair of overlap hides the seams between tiles.
			var e = 0.4 / Math.max( 1, Math.hypot( b.x - a.x, b.y - a.y ) );
			g.setTransform( dpr * ( b.x - a.x ) * ( 1 + 2 * e ), dpr * ( b.y - a.y ) * ( 1 + 2 * e ), dpr * ( c.x - a.x ) * ( 1 + 2 * e ), dpr * ( c.y - a.y ) * ( 1 + 2 * e ), dpr * ( a.x - ( b.x - a.x + c.x - a.x ) * e ), dpr * ( a.y - ( b.y - a.y + c.y - a.y ) * e ) );
			g.drawImage( img, sx * s, sy * s, sw * s, sw * s, 0, 0, 1, 1 );
		}
		function streets() {
			var zf = zoomNow();
			if ( ! ( TILES && pins[ 0 ] ) || zf <= 5 ) {
				tReady = 0;
			}
			tA = TILES && pins[ 0 ] ? streetA( zf ) : 0;
			if ( attrEl ) {
				attrEl.style.opacity = tA;
				attrEl.style.visibility = tA > 0.02 ? 'visible' : 'hidden';
				streetBtn.classList.toggle( 'is-in', tA > 0.5 );
				var lab = tA > 0.5 ? L.globe : L.street;
				if ( streetBtn.lastChild.textContent !== lab ) {
					streetBtn.lastChild.textContent = lab;
					streetBtn.setAttribute( 'aria-label', lab );
				}
			}
			if ( ! TILES || ! pins[ 0 ] || zf <= 5 ) {
				return;
			}
			tileN++;
			var want = 0, have = 0;
			var z = clamp( Math.round( zf + Math.log( dpr ) / Math.LN2 - 0.2 ), 0, TILES.max || 19 ), n = Math.pow( 2, z );
			// The screen centre in tile units, and how many tiles reach the edges.
			var X = ( view.l + Math.PI ) / ( 2 * Math.PI ) * n, Y = ( 1 - Math.log( Math.tan( view.p ) + 1 / Math.cos( view.p ) ) / Math.PI ) / 2 * n;
			var tpx = 2 * Math.PI * Math.cos( view.p ) * Rk / n, rx = Math.ceil( ( Math.max( cx, W - cx ) + 40 ) / tpx ), ry = Math.ceil( ( Math.max( cy, H - cy ) + 40 ) / tpx * ( region ? 1.8 : 1 ) );
			if ( rx * ry > 64 ) {
				return;
			}
			if ( ! tc ) {
				tc = document.createElement( 'canvas' );
			}
			if ( tc.width !== canvas.width || tc.height !== canvas.height ) {
				tc.width = canvas.width;
				tc.height = canvas.height;
			}
			var g = tc.getContext( '2d' );
			g.setTransform( 1, 0, 0, 1, 0, 0 );
			g.globalCompositeOperation = 'source-over';
			g.globalAlpha = 1;
			g.fillStyle = rgba( C.globe, 1 );
			g.fillRect( 0, 0, tc.width, tc.height );
			var x0 = Math.floor( X ), y0 = Math.floor( Y );
			for ( var dy = -ry; dy <= ry; dy++ ) {
				for ( var dx = -rx; dx <= rx; dx++ ) {
					var ty = y0 + dy, tx = ( ( x0 + dx ) % n + n ) % n;
					if ( ty < 0 || ty >= n ) {
						continue;
					}
					var img = tile( z, tx, ty, true );
					want++;
					if ( img ) {
						have++;
						quad( g, img, z, x0 + dx, ty, 0, 0, 256 );
						continue;
					}
					// Not loaded yet: stretch the nearest coarser tile that is, so a fast zoom never shows holes.
					for ( var up = 1; up <= 12 && z - up >= 0; up++ ) {
						var f = Math.pow( 2, up ), px = Math.floor( tx / f ), py = Math.floor( ty / f ), pi = tile( z - up, px, py, false );
						if ( pi ) {
							var sw = 256 / f;
							quad( g, pi, z, x0 + dx, ty, ( tx - px * f ) * sw, ( ty - py * f ) * sw, sw );
							have++;
							break;
						}
					}
				}
			}
			// Ease towards how much of the view has tiles, and keep drawing until it settles.
			var cov = want ? have / want : 0;
			if ( Math.abs( cov - tReady ) > 0.004 ) {
				tReady += ( cov - tReady ) * 0.18;
				request();
			} else {
				tReady = cov;
			}
			tA = streetA( zf );
			if ( tA <= 0 ) {
				return;
			}
			g.setTransform( 1, 0, 0, 1, 0, 0 );
			if ( TILES.tint ) {
				// Grey first. Dark designs then keep only the light end of the map, stretched, so roads
				// come out as bright lines on dark blocks; light designs keep the grey. Then the map colours.
				var dark = ( C.globe[ 0 ] * 0.3 + C.globe[ 1 ] * 0.59 + C.globe[ 2 ] * 0.11 ) < 110;
				g.globalCompositeOperation = 'saturation';
				g.fillStyle = '#808080';
				g.fillRect( 0, 0, tc.width, tc.height );
				if ( dark ) {
					g.globalCompositeOperation = 'difference';
					g.fillStyle = '#d4d4d4';
					g.fillRect( 0, 0, tc.width, tc.height );
					g.globalCompositeOperation = 'lighter';
					g.drawImage( tc, 0, 0 );
					g.globalCompositeOperation = 'multiply';
					g.fillStyle = rgba( C.land, 1 );
					g.fillRect( 0, 0, tc.width, tc.height );
					g.globalCompositeOperation = 'lighter';
					g.fillStyle = rgba( C.globe, 1 );
					g.fillRect( 0, 0, tc.width, tc.height );
				} else {
					g.globalCompositeOperation = 'multiply';
					g.fillStyle = rgba( C.globe, 1 );
					g.fillRect( 0, 0, tc.width, tc.height );
				}
				g.globalCompositeOperation = 'color';
				g.globalAlpha = 0.25;
				g.fillStyle = rgba( C.lit, 1 );
				g.fillRect( 0, 0, tc.width, tc.height );
				g.globalAlpha = 1;
				g.globalCompositeOperation = 'source-over';
			}
			ctx.save();
			ctx.setTransform( 1, 0, 0, 1, 0, 0 );
			ctx.globalAlpha = tA;
			ctx.drawImage( tc, 0, 0 );
			ctx.restore();
		}
		// The venue at street level: a proper map pin with its name.
		function venuePin( now ) {
			var p = pins[ 0 ];
			if ( tA <= 0 || ! p ) {
				return;
			}
			var b = proj( p.v, 0 );
			if ( ! b.vis ) {
				return;
			}
			var col = pinColour( p ), drop = ease( clamp( ( tA - 0.35 ) / 0.65, 0, 1 ) ), r = 9, hgt = 30 * drop;
			ctx.save();
			ctx.globalAlpha = tA;
			// Shadow on the ground, then the ring that pulses out from it.
			ctx.fillStyle = 'rgba(0,0,0,.28)';
			ctx.beginPath();
			ctx.ellipse( b.x, b.y, 6, 2.4, 0, 0, Math.PI * 2 );
			ctx.fill();
			var ph = ( ( now - t0 ) % 1800 ) / 1800;
			ctx.strokeStyle = rgba( col, 0.55 * ( 1 - ph ) );
			ctx.lineWidth = 1.5;
			ctx.beginPath();
			ctx.ellipse( b.x, b.y, 6 + ph * 26, ( 6 + ph * 26 ) * 0.42, 0, 0, Math.PI * 2 );
			ctx.stroke();
			// The pin: a teardrop standing on the spot.
			var hx = b.x, hy = b.y - hgt - r * 0.4;
			ctx.shadowColor = 'rgba(0,0,0,.35)';
			ctx.shadowBlur = 10;
			ctx.shadowOffsetY = 3;
			ctx.fillStyle = rgba( col );
			ctx.beginPath();
			ctx.moveTo( b.x, b.y - 1 );
			ctx.bezierCurveTo( b.x - r * 0.3, hy + r * 1.6, hx - r, hy + r * 0.9, hx - r, hy );
			ctx.arc( hx, hy, r, Math.PI, 0 );
			ctx.bezierCurveTo( hx + r, hy + r * 0.9, b.x + r * 0.3, hy + r * 1.6, b.x, b.y - 1 );
			ctx.fill();
			ctx.shadowColor = 'transparent';
			ctx.fillStyle = rgba( C.bg );
			ctx.beginPath();
			ctx.arc( hx, hy, r * 0.38, 0, Math.PI * 2 );
			ctx.fill();
			// Venue name beside the pin.
			if ( drop > 0.6 && p.venue ) {
				ctx.globalAlpha = tA * ( drop - 0.6 ) / 0.4;
				ctx.font = '700 14px ' + font;
				ctx.textBaseline = 'middle';
				ctx.lineJoin = 'round';
				var tx = hx + r + 8, w = ctx.measureText( p.venue ).width;
				if ( tx + w > W - 10 ) {
					tx = hx - r - 8 - w;
				}
				ctx.lineWidth = 4;
				ctx.strokeStyle = rgba( C.globe, 0.9 );
				ctx.strokeText( p.venue, tx, hy );
				ctx.fillStyle = rgba( C.label );
				ctx.fillText( p.venue, tx, hy );
			}
			ctx.restore();
		}


		// Solid and Realistic land: smooth outlines of every country (assets/data/land.json).
		// These two styles never fall back to squares: until the outlines arrive the map keeps the style
		// it had (or shows no land yet), and if they can't be loaded it uses small round dots.
		var LANDURL = box.getAttribute( 'data-land' ), shapes = null, shapeT = 0, shapeBusy = false, shapeFails = 0, lastDots = '';
		function shaped() {
			return 'solid' === terrain || 'real' === terrain;
		}
		// The dot style to draw while the outlines aren't there, or '' for none.
		function standIn() {
			if ( shapes ) {
				// A few tiny places (Gibraltar, Tuvalu) have no outline of their own.
				return landShape() ? '' : 'round';
			}
			return shapeFails > 2 ? 'round' : lastDots;
		}
		function loadShapes() {
			if ( shapes || shapeBusy || shapeFails > 2 || ! shaped() ) {
				return;
			}
			shapeBusy = true;
			landCache[ LANDURL ] = landCache[ LANDURL ] || fetch( LANDURL ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP ' + r.status );
				}
				return r.json();
			} ).then( function ( d ) {
				var G = window.lamtdpGeo, t = d.topo, all = t.objects.countries;
				return { d: d, all: G.merge( t, all.geometries ), borders: G.mesh( t, all, function ( a, b ) {
					return a !== b;
				} ), areas: {} };
			} );
			landCache[ LANDURL ].then( function ( s ) {
				shapes = s;
				shapeBusy = false;
				request();
			} ).catch( function ( e ) {
				delete landCache[ LANDURL ];
				shapeFails++;
				if ( shapeFails > 2 && window.console ) {
					window.console.warn( 'Laminate: the map outlines could not be loaded, so the map shows dots.', e );
				}
				setTimeout( function () {
					shapeBusy = false;
					request();
				}, 800 * shapeFails );
			} );
		}
		// The land to fill: the whole world, or only the country or continent this map shows.
		function landShape() {
			var a = box.getAttribute( 'data-area' ) || 'world';
			if ( ! region || 'world' === a ) {
				return shapes.all;
			}
			if ( ! ( a in shapes.areas ) ) {
				var t = shapes.d.topo, gs = t.objects.countries.geometries.filter( function ( g ) {
					return g.id === a;
				} );
				shapes.areas[ a ] = shapes.d.cont[ a ] ? { type: 'MultiPolygon', coordinates: shapes.d.cont[ a ] } : ( gs.length ? window.lamtdpGeo.merge( t, gs ) : null );
			}
			return shapes.areas[ a ];
		}
		// Borders to draw: all of them on the globe, those inside a continent on a continent map, none on a country map.
		var CONT = { africa: [ 'AF' ], asia: [ 'AS', 'RU' ], europe: [ 'EU' ], 'north-america': [ 'NA' ], 'south-america': [ 'SA' ], oceania: [ 'OC' ] };
		function borderShape() {
			var a = box.getAttribute( 'data-area' ) || 'world';
			if ( ! region || 'world' === a ) {
				return shapes.borders;
			}
			if ( ! CONT[ a ] ) {
				return null;
			}
			var key = 'b:' + a;
			if ( ! ( key in shapes.areas ) ) {
				var t = shapes.d.topo;
				shapes.areas[ key ] = window.lamtdpGeo.mesh( t, { type: 'GeometryCollection', geometries: t.objects.countries.geometries.filter( function ( g ) {
					return CONT[ a ].indexOf( g.properties.c ) > -1 || CONT[ a ].indexOf( g.id ) > -1;
				} ) }, function ( x, y ) {
					return x !== y;
				} );
			}
			return shapes.areas[ key ];
		}
		// Outlines as unit vectors, worked out once per shape.
		function rings( geom ) {
			if ( ! geom._r ) {
				var out = [], polys = 'MultiPolygon' === geom.type ? geom.coordinates : 'Polygon' === geom.type || 'MultiLineString' === geom.type ? [ geom.coordinates ] : [ [ geom.coordinates ] ];
				polys.forEach( function ( poly ) {
					poly.forEach( function ( ring ) {
						var v = new Float64Array( ring.length * 3 );
						ring.forEach( function ( q, i ) {
							var la = q[ 1 ] * D2R, lo = q[ 0 ] * D2R, c = Math.cos( la );
							v[ i * 3 ] = c * Math.cos( lo );
							v[ i * 3 + 1 ] = c * Math.sin( lo );
							v[ i * 3 + 2 ] = Math.sin( la );
						} );
						out.push( v );
					} );
				} );
				geom._r = out;
			}
			return geom._r;
		}
		// Add outlines to the current path, with the same camera as proj(). On the globe, the parts of a
		// shape round the back are pressed onto the rim, so land that runs over the edge still fills
		// cleanly; lines just stop there. Points closer than a pixel are skipped.
		function trace( geom, closed ) {
			rings( geom ).forEach( function ( v ) {
				var n = v.length / 3, i, started = false, any = false, lx = -1e9, ly = -1e9, buf = [];
				for ( i = 0; i < n; i++ ) {
					var X = v[ i * 3 ], Y = v[ i * 3 + 1 ], Z = v[ i * 3 + 2 ];
					var x = -sl * X + cl * Y, t = cl * X + sl * Y, y = cp * Z - sp * t, z = sp * Z + cp * t, sx, sy;
					if ( region ) {
						var zz = z - 1, y2 = y * ct + zz * st, z2 = -y * st + zz * ct, k = Dp / ( Dp - Rk * z2 );
						if ( z < 0.05 || k <= 0 || k > 8 ) {
							if ( ! closed ) {
								started = false;
							}
							continue;
						}
						sx = cx + Rk * x * k;
						sy = cy - Rk * y2 * k;
						any = true;
					} else if ( z > 0 ) {
						sx = cx + Rk * x;
						sy = cy - Rk * y;
						any = true;
					} else if ( closed ) {
						var d = Math.sqrt( x * x + y * y ) || 1;
						sx = cx + Rk * x / d;
						sy = cy - Rk * y / d;
					} else {
						started = false;
						continue;
					}
					if ( closed ) {
						if ( ! buf.length || Math.abs( sx - lx ) + Math.abs( sy - ly ) > 0.8 || i === n - 1 ) {
							buf.push( sx, sy );
							lx = sx;
							ly = sy;
						}
					} else if ( ! started ) {
						ctx.moveTo( sx, sy );
						started = true;
						lx = sx;
						ly = sy;
					} else if ( Math.abs( sx - lx ) + Math.abs( sy - ly ) > 0.8 || i === n - 1 ) {
						ctx.lineTo( sx, sy );
						lx = sx;
						ly = sy;
					}
				}
				if ( closed && any && buf.length > 4 ) {
					ctx.moveTo( buf[ 0 ], buf[ 1 ] );
					// GeoJSON rings end where they start, so no closePath (which is slow on thousands of islands).
					for ( i = 2; i < buf.length; i += 2 ) {
						ctx.lineTo( buf[ i ], buf[ i + 1 ] );
					}
				}
			} );
		}
		function drawShapes( a ) {
			var geom = landShape();
			if ( ! geom || a <= 0 ) {
				return;
			}
			var real = 'real' === terrain;
			ctx.save();
			if ( real && ! region ) {
				// Sea: a little light where the sun is, deeper towards the edge.
				var sea = ctx.createRadialGradient( cx - Rk * 0.35, cy - Rk * 0.4, Rk * 0.05, cx, cy, Rk );
				sea.addColorStop( 0, rgba( C.lit, 0.07 * a ) );
				sea.addColorStop( 0.7, rgba( C.globe, 0 ) );
				sea.addColorStop( 1, 'rgba(0,0,0,' + 0.22 * a + ')' );
				ctx.beginPath();
				ctx.arc( cx, cy, Rk, 0, Math.PI * 2 );
				ctx.fillStyle = sea;
				ctx.fill();
			}
			ctx.beginPath();
			trace( geom, true );
			if ( real ) {
				var lx = region ? cx - W * 0.25 : cx - Rk * 0.4, ly = region ? cy - H * 0.35 : cy - Rk * 0.45, lr = region ? Math.max( W, H ) : Rk * 1.5;
				var sun = ctx.createRadialGradient( lx, ly, lr * 0.05, lx, ly, lr );
				sun.addColorStop( 0, rgba( C.land, Math.min( 1, 0.75 * a ) ) );
				sun.addColorStop( 1, rgba( C.land, Math.min( 1, 0.3 * a ) ) );
				ctx.fillStyle = sun;
				ctx.fill();
				// Coastlines catch the light.
				ctx.lineJoin = 'round';
				ctx.strokeStyle = rgba( C.lit, 0.45 * a );
				ctx.lineWidth = 0.8;
				ctx.stroke();
				// Borders between countries, faint.
				ctx.beginPath();
				var bl = borderShape();
				if ( bl ) {
					trace( bl, false );
				}
				ctx.strokeStyle = rgba( C.label, 0.16 * a );
				ctx.lineWidth = 0.6;
				ctx.stroke();
				// The places on the tour glow like city lights.
				pins.forEach( function ( p ) {
					if ( ! p.on || ! p.inArea ) {
						return;
					}
					var b = proj( p.v, 0 );
					if ( ! b.vis || ( ! region && b.z < 0.08 ) ) {
						return;
					}
					var r = 14 + 10 * clamp( view.k - 1, 0, 2 ), gl = ctx.createRadialGradient( b.x, b.y, 0, b.x, b.y, r );
					gl.addColorStop( 0, rgba( C.lit, 0.4 * a ) );
					gl.addColorStop( 1, rgba( C.lit, 0 ) );
					ctx.fillStyle = gl;
					ctx.fillRect( b.x - r, b.y - r, r * 2, r * 2 );
				} );
			} else {
				ctx.fillStyle = rgba( C.land, Math.min( 1, 0.5 * a ) );
				ctx.fill();
				ctx.strokeStyle = rgba( C.land, Math.min( 1, 0.7 * a ) );
				ctx.lineWidth = 0.8;
				ctx.stroke();
			}
			ctx.restore();
		}

		// Lines of latitude and longitude, very faint.
		function graticule() {
			ctx.save();
			ctx.strokeStyle = rgba( C.land, 0.16 * landA * ( 1 - tA ) );
			ctx.lineWidth = 0.8;
			ctx.beginPath();
			var lat, lng, q, on, v, gs = region ? 10 : 15;
			var ll = function ( a, o ) {
				var A = a * D2R, O = o * D2R;
				return [ Math.cos( A ) * Math.cos( O ), Math.cos( A ) * Math.sin( O ), Math.sin( A ) ];
			};
			for ( lat = -90 + gs; lat < 90; lat += gs ) {
				on = false;
				for ( lng = -180; lng <= 180; lng += 3 ) {
					q = proj( ll( lat, lng ) );
					v = q.z > 0.02 && isFinite( q.x + q.y );
					if ( v && on ) {
						ctx.lineTo( q.x, q.y );
					} else if ( v ) {
						ctx.moveTo( q.x, q.y );
					}
					on = v;
				}
			}
			for ( lng = -180; lng < 180; lng += gs ) {
				on = false;
				for ( lat = -88; lat <= 88; lat += 3 ) {
					q = proj( ll( lat, lng ) );
					v = q.z > 0.02 && isFinite( q.x + q.y );
					if ( v && on ) {
						ctx.lineTo( q.x, q.y );
					} else if ( v ) {
						ctx.moveTo( q.x, q.y );
					}
					on = v;
				}
			}
			ctx.stroke();
			ctx.restore();
		}

		// Dates that sit on top of each other become one bubble with a count; tap it to zoom in.
		var clusters = [];
		function group( vis ) {
			var CR = narrow ? 40 : 36, out = [];
			vis.forEach( function ( p ) {
				p.cl = null;
			} );
			var order = vis.slice().sort( function ( a, b ) {
				return a.iso < b.iso ? -1 : 1;
			} );
			// A grid of CR-sized cells, so each date only checks its neighbours (fast with hundreds of dates).
			var cells = {};
			order.forEach( function ( q ) {
				var key = Math.floor( q.b.x / CR ) + ',' + Math.floor( q.b.y / CR );
				( cells[ key ] = cells[ key ] || [] ).push( q );
			} );
			order.forEach( function ( p ) {
				if ( p.cl || p === picked || p === hover ) {
					return;
				}
				var m = [], cx = Math.floor( p.b.x / CR ), cy = Math.floor( p.b.y / CR );
				for ( var gx = cx - 1; gx <= cx + 1; gx++ ) {
					for ( var gy = cy - 1; gy <= cy + 1; gy++ ) {
						( cells[ gx + ',' + gy ] || [] ).forEach( function ( q ) {
							if ( ! q.cl && q !== picked && q !== hover && Math.pow( q.b.x - p.b.x, 2 ) + Math.pow( q.b.y - p.b.y, 2 ) < CR * CR ) {
								m.push( q );
							}
						} );
					}
				}
				m.sort( function ( a, b ) {
					return a.iso < b.iso ? -1 : 1;
				} );
				if ( m.length < 2 ) {
					return;
				}
				var g = { members: m, v: [ 0, 0, 0 ], z: 0, cl: null, seen: false };
				m.forEach( function ( q ) {
					q.cl = g;
					g.v[ 0 ] += q.v[ 0 ];
					g.v[ 1 ] += q.v[ 1 ];
					g.v[ 2 ] += q.v[ 2 ];
					g.z = Math.max( g.z, q.b.z );
				} );
				var n = Math.hypot( g.v[ 0 ], g.v[ 1 ], g.v[ 2 ] ) || 1;
				g.v = [ g.v[ 0 ] / n, g.v[ 1 ] / n, g.v[ 2 ] / n ];
				var cities = [];
				m.forEach( function ( q ) {
					if ( cities.indexOf( q.city ) < 0 ) {
						cities.push( q.city );
					}
				} );
				g.city = cities[ 0 ] + ( cities.length > 1 ? ' +' + ( cities.length - 1 ) : '' );
				g.date = L.clTap || 'Tap to see them';
				g.iso = m[ 0 ].iso;
				out.push( g );
			} );
			return out;
		}
		function drawCluster( g, now ) {
			var b = proj( g.v, 0 ), h = proj( g.v, ( g === hoverCl ? 30 : 24 ) / Rk ), fade = region ? 1 : clamp( g.z * 8, 0, 1 );
			g.b = b;
			g.h = h;
			g.seen = fade > 0.4 && isFinite( h.x ) && isFinite( h.y );
			if ( ! g.seen ) {
				return;
			}
			// A pill that says what it is ("2 dates"), not a bare number.
			var txt = ( L.nDates || '%d dates' ).replace( '%d', g.members.length ), sc = g === hoverCl ? 1.1 : 1;
			ctx.font = '700 11px ' + font;
			var r = 11 * sc, hw = ( ctx.measureText( txt ).width / 2 + 10 ) * sc;
			g.hw = hw;
			ctx.globalAlpha = fade;
			ctx.strokeStyle = rgba( C.muted, 0.6 );
			ctx.lineWidth = 1.2;
			ctx.beginPath();
			ctx.moveTo( b.x, b.y );
			ctx.lineTo( h.x, h.y );
			ctx.stroke();
			var rg = ctx.createLinearGradient( h.x - hw, h.y - r, h.x + hw, h.y + r );
			rg.addColorStop( 0, rgba( C.g1 ) );
			rg.addColorStop( 0.33, rgba( C.g2 ) );
			rg.addColorStop( 0.66, rgba( C.g3 ) );
			rg.addColorStop( 1, rgba( C.g4 ) );
			ctx.fillStyle = rgba( C.bg, 0.92 );
			ctx.beginPath();
			ctx.moveTo( h.x - hw + r, h.y - r );
			ctx.arcTo( h.x + hw, h.y - r, h.x + hw, h.y + r, r );
			ctx.arcTo( h.x + hw, h.y + r, h.x - hw, h.y + r, r );
			ctx.arcTo( h.x - hw, h.y + r, h.x - hw, h.y - r, r );
			ctx.arcTo( h.x - hw, h.y - r, h.x + hw, h.y - r, r );
			ctx.closePath();
			ctx.fill();
			ctx.strokeStyle = rg;
			ctx.lineWidth = 2;
			ctx.stroke();
			ctx.fillStyle = rgba( C.text );
			ctx.font = '700 11px ' + font;
			ctx.textAlign = 'center';
			ctx.textBaseline = 'middle';
			ctx.fillText( txt, h.x, h.y + 0.5 );
			ctx.textAlign = 'left';
			ctx.globalAlpha = 1;
		}
		function hitCluster( x, y, slop ) {
			var best = null, bd = slop * slop;
			clusters.forEach( function ( g ) {
				if ( ! g.seen || ! g.h ) {
					return;
				}
				var dx = Math.max( 0, Math.abs( g.h.x - x ) - ( g.hw || 0 ) + 11 ), d = dx * dx + Math.pow( g.h.y - y, 2 );
				if ( d < bd ) {
					bd = d;
					best = g;
				}
			} );
			return best;
		}
		function openCluster( g ) {
			var ll = latLng( g.v ), far = 0;
			g.members.forEach( function ( q ) {
				far = Math.max( far, Math.acos( clamp( dot( g.v, q.v ), -1, 1 ) ) );
			} );
			// Close enough that the dates in the bubble sit about 120px apart, and so split into their own pins.
			var want = region ? view.k * 2.2 : Math.max( view.k * 1.8, 60 / ( R0 * Math.max( far, 1e-4 ) ) );
			var k = Math.min( want, kMax );
			flyTo( ll[ 0 ] - tiltOff( k ), ll[ 1 ], k, 800 );
			// Dates too close to ever split (one city, or the same venue on several nights): list them instead.
			if ( ! region && R0 * k * far * 2 < ( narrow ? 40 : 36 ) ) {
				listCard( g );
			}
		}
		function listCard( g ) {
			closeCard();
			card.innerHTML = '';
			var cities = [];
			g.members.forEach( function ( q ) {
				if ( cities.indexOf( q.city ) < 0 ) {
					cities.push( q.city );
				}
			} );
			var b = document.createElement( 'b' );
			b.textContent = ( L.nDates || '%d dates' ).replace( '%d', g.members.length ) + ' · ' + cities.join( ', ' );
			var ul = document.createElement( 'ul' );
			ul.className = 'lamtdp-map__list';
			g.members.forEach( function ( q ) {
				var li = document.createElement( 'li' ), a = document.createElement( 'a' ), v = document.createElement( 'strong' ), d = document.createElement( 'small' );
				a.href = q.url;
				v.textContent = q.venue;
				d.textContent = q.date;
				a.append( v, d );
				li.appendChild( a );
				ul.appendChild( li );
			} );
			card.append( b, ul );
			card.hidden = false;
		}
		var hoverCl = null;
		function strokeRoute( upto, style, width ) {
			ctx.strokeStyle = style;
			ctx.lineWidth = width;
			ctx.beginPath();
			for ( var i = 0; i < arcs.length && i < upto; i++ ) {
				var pts = arcs[ i ], last = Math.min( 1, upto - i ) * ( pts.length - 1 ), pen = false;
				for ( var j = 0; j <= Math.ceil( last ); j++ ) {
					var q = j > last ? along( i + last / ( pts.length - 1 ) ) : pts[ j ], pt = proj( q[ 0 ], q[ 1 ] );
					if ( region ? ! pt.vis : proj( q[ 0 ], 0 ).z < 0.02 ) {
						pen = false;
						continue;
					}
					if ( pen ) {
						ctx.lineTo( pt.x, pt.y );
					} else {
						ctx.moveTo( pt.x, pt.y );
						pen = true;
					}
				}
			}
			ctx.stroke();
		}

		// City and date beside each pin, skipping any that would collide.
		var labelIn = 0, labelsMoving = false;
		function labels( vis, now ) {
			var boxes = [], next = nextShow();
			var order = vis.filter( function ( p ) {
				return p.seen;
			} ).sort( function ( a, b ) {
				return rank( b ) - rank( a ) || ( a.iso < b.iso ? -1 : 1 );
			} );
			function rank( p ) {
				// Names already showing keep their place, so they don't swap in and out.
				return ( p === picked || p === hover || p === hoverCl ? 4 : 0 ) + ( p === next || ( p.members && p.members.indexOf( next ) > -1 ) ? 2 : 0 ) + ( p.members ? 1 : 0 ) + ( p.lv > 0.5 ? 0.5 : 0 );
			}
			var alpha = reduce ? 1 : clamp( ( now - labelIn ) / 500, 0, 1 );
			// Names fade in and out and glide between sides rather than popping or jumping.
			var dt = clamp( now - ( labels.last || now ), 0, 100 ), ease1 = reduce ? 1 : 1 - Math.exp( -dt / 260 ), easeS = reduce ? 1 : 1 - Math.exp( -dt / 420 ), easeF = reduce ? 1 : 1 - Math.exp( -dt / 240 );
			labels.last = now;
			labelsMoving = false;
			if ( ! alpha ) {
				return;
			}
			var dots = order.map( function ( p ) {
				var d = p.members ? 12 : 6, w = p.members && p.hw ? p.hw + 2 : d;
				return [ p.h.x - w, p.h.y - d, p.h.x + w, p.h.y + d, p ];
			} ).concat( clusters.filter( function ( g ) {
				return g.seen && g.h;
			} ).map( function ( g ) {
				return [ g.h.x - ( g.hw || 12 ) - 2, g.h.y - 13, g.h.x + ( g.hw || 12 ) + 2, g.h.y + 13, g ];
			} ) );
			function clash( b, self ) {
				return boxes.some( function ( o ) {
					return b[ 0 ] < o[ 2 ] && b[ 2 ] > o[ 0 ] && b[ 1 ] < o[ 3 ] && b[ 3 ] > o[ 1 ];
				} ) || dots.some( function ( o ) {
					return o[ 4 ] !== self && b[ 0 ] < o[ 2 ] && b[ 2 ] > o[ 0 ] && b[ 1 ] < o[ 3 ] && b[ 3 ] > o[ 1 ];
				} );
			}
			// Keep labels off the big numbers and the next show.
			if ( ! mini ) {
				var sr = stage.getBoundingClientRect();
				[ '.lamtdp-map__stats', '.lamtdp-map__next', '.lamtdp-map__play' ].forEach( function ( sel ) {
					var el = box.querySelector( sel );
					if ( el && ! el.hidden && el.offsetParent ) {
						var r = el.getBoundingClientRect();
						boxes.push( [ r.left - sr.left - 8, r.top - sr.top - 6, r.right - sr.left + 8, r.bottom - sr.top + 6 ] );
					}
				} );
			}
			ctx.textBaseline = 'middle';
			ctx.lineJoin = 'round';
			// Names are set once at full size and scaled, never re-set at a new font size:
			// a changing font size snaps to whole pixels and stutters, a scale glides.
			var F1 = '600 16px ' + font, F2 = '500 16px ' + font;
			function widths( p ) {
				if ( p.wk !== font ) {
					p.wk = font;
					ctx.font = F1;
					p.w1 = ctx.measureText( p.city ).width;
					ctx.font = F2;
					p.w2 = ctx.measureText( p.date ).width;
				}
			}
			function text( str, f, x, y, sc, stroke ) {
				ctx.setTransform( dpr * sc, 0, 0, dpr * sc, dpr * x, dpr * y );
				ctx.font = f;
				if ( stroke ) {
					ctx.lineWidth = 5 / sc;
					ctx.strokeText( str, 0, 0 );
				} else {
					ctx.fillText( str, 0, 0 );
				}
			}
			function paint( p, x, y, s1, s2, gap, fo, dim, lv ) {
				// Cities out of focus step back a little but stay easy to read: a solid halo
				// keeps the land dots from showing through the letters.
				var rest = playing ? playLit( p ) : ( dim ? 0.78 : 1 ), x2 = x + p.w1 * s1 + gap;
				ctx.save();
				ctx.strokeStyle = rgba( C.bg, 0.92 );
				ctx.globalAlpha = alpha * lv;
				text( p.city, F1, x, y, s1, true );
				text( p.date, F2, x2, y, s2, true );
				ctx.globalAlpha = alpha * lv * ( rest + ( 1 - rest ) * fo );
				ctx.fillStyle = rgba( C.label );
				if ( fo > 0.02 ) {
					ctx.shadowColor = rgba( C.label, 0.45 * fo );
					ctx.shadowBlur = 10 * fo * dpr;
				}
				text( p.city, F1, x, y, s1 );
				ctx.shadowBlur = 0;
				ctx.fillStyle = rgba( C.muted );
				text( p.date, F2, x2, y, s2 );
				if ( fo > 0.02 ) {
					// The date warms to the accent colour as it comes into focus.
					ctx.globalAlpha = alpha * lv * fo;
					ctx.fillStyle = rgba( C.accent );
					text( p.date, F2, x2, y, s2 );
				}
				ctx.restore();
			}
			// A name that no longer fits fades out where it was, instead of vanishing.
			function fade( p, b ) {
				paint( p, b[ 0 ], p.h.y, 0.75, 0.75, 5, 0, true, p.lv );
			}
			// The date in focus is bigger and gently pulses; every other city name steps back.
			var focus = hover || hoverCl || picked || next, starOn = false;
			order.forEach( function ( p ) {
				var star = !! focus && ( p === focus || ( p.members && p.members.indexOf( focus ) > -1 ) ), dim = !! focus && ! star;
				if ( playing && ! star ) {
					// On the tour only the current city is named; the two stops either side
					// (in tour order) pulse softly instead, darker the further away they are.
					var d = playNear( p );
					if ( d < 2.7 && p.h ) {
						pulse( p, d, now, alpha );
					}
				}
				// Focus is a value from 0 to 1 that eases over time, so a name grows and
				// brightens smoothly when it becomes the date in focus, and settles back after.
				p.fo = p.fo === undefined ? ( star ? 1 : 0 ) : p.fo + ( ( star ? 1 : 0 ) - p.fo ) * easeF;
				if ( Math.abs( ( star ? 1 : 0 ) - p.fo ) > 0.005 ) {
					labelsMoving = true;
				}
				var fo = p.fo, fo2 = fo * fo * ( 3 - 2 * fo );
				var s1 = ( 12 + 4 * fo2 ) / 16, s2 = ( 12 + fo2 ) / 16;
				widths( p );
				var wc = p.w1 * s1, wd = p.w2 * s2, gap = 5 + 2 * fo2, w = wc + gap + wd, hh = 8 + 3 * fo2;
				var x = p.h.x, y = p.h.y, off = p.members ? 16 : 10 + 3 * fo2;
				var right = [ x + off, y - hh, x + off + w, y + hh ], left = [ x - off - w, y - hh, x - off, y + hh ];
				var fitsR = right[ 2 ] < W - 6, fitsL = left[ 0 ] > 6;
				var must = star || p === picked || p === hover || p === hoverCl;
				// Each name keeps its side. It only changes side while it is hidden, or when
				// the edge of the map pushes it over, and then it glides across.
				if ( p.side === undefined || ( p.lv || 0 ) < 0.05 ) {
					p.side = ( ! fitsR && fitsL ) || ( fitsL && clash( right, p ) && ! clash( left, p ) ) ? 1 : 0;
				} else if ( p.side ? ! fitsL && fitsR : ! fitsR && fitsL ) {
					p.side = 1 - p.side;
				}
				var flip = p.side === 1, b = flip ? left : right;
				// A name waits a moment before it hides or shows, so a passing crowd during a
				// zoom doesn't make it blink.
				var free = must || ( ! playing && ( flip ? fitsL : fitsR ) && ! clash( b, p ) );
				if ( p.want !== free ) {
					p.want = free;
					p.wantAt = now;
				}
				var show = must || ( p.lv > 0.5 ? free || now - p.wantAt < 450 : free && now - p.wantAt > 250 ) || ( p.lv === undefined && free );
				p.lv = ( p.lv || 0 ) + ( ( show ? 1 : 0 ) - ( p.lv || 0 ) ) * ease1;
				p.sm = p.sm === undefined ? p.side : p.sm + ( p.side - p.sm ) * easeS;
				if ( Math.abs( ( show ? 1 : 0 ) - p.lv ) > 0.01 || Math.abs( p.side - p.sm ) > 0.01 || p.want !== show ) {
					labelsMoving = true;
				}
				if ( ! show ) {
					p.lb = null;
					if ( p.lv > 0.01 && ! star ) {
						fade( p, p.sm < 0.5 ? right : left );
					}
					return;
				}
				var bx = right[ 0 ] + ( left[ 0 ] - right[ 0 ] ) * p.sm;
				b = [ bx, b[ 1 ], bx + w, b[ 3 ] ];
				p.lb = p.lv > 0.5 ? b : null;
				boxes.push( flip ? left : right );
				if ( star ) {
					// The pulsing ring is HTML on top, so it can pulse without redrawing the globe;
					// the name itself is drawn on the map below, growing as it comes into focus.
					starOn = true;
					starEl.style.transform = 'translate3d(' + x.toFixed( 1 ) + 'px,' + y.toFixed( 1 ) + 'px,0)';
					starEl.style.opacity = alpha;
					starEl.classList.toggle( 'is-tour', playing );
					if ( playing ) {
						tourName( tourAt ? p : null );
						starEl.classList.toggle( 'is-moving', ! tourAt );
						return;
					}
					starEl.classList.toggle( 'is-left', !! flip );
					starEl.classList.toggle( 'is-group', !! p.members );
					starEl.style.setProperty( '--lamtdp-off', off + 'px' );
					starEl.style.setProperty( '--lamtdp-pin', rgba( p.members ? C.accent : pinColour( p ) ) );
				}
				paint( p, b[ 0 ], y, s1, s2, gap, fo2, dim, p.lv );
			} );
			starEl.hidden = ! starOn;
			var hp = hover && hover.h && ! playing && ! hover.members ? hover : null;
			if ( hp ) {
				if ( hintEl.k !== hp ) {
					hintEl.k = hp;
					hintEl.firstChild.textContent = L.jump || L.see;
				}
				hintEl.style.transform = 'translate3d(' + hp.h.x.toFixed( 1 ) + 'px,' + ( hp.h.y + 16 ).toFixed( 1 ) + 'px,0)';
			}
			hintEl.classList.toggle( 'is-on', !! hp );
			if ( ! playing ) {
				starEl.k = '';
			}
		}
		// The tour's current city: its name rises in letter by letter, and the last one
		// drifts up and away where it was.
		function tourName( p ) {
			var k = p ? p.city + p.date : '';
			if ( starEl.k === k ) {
				return;
			}
			var old = starEl.querySelector( 'em' );
			if ( starEl.k && old && old.textContent ) {
				var ghost = document.createElement( 'div' );
				ghost.className = starEl.className + ' lamtdp-map__star--out';
				ghost.setAttribute( 'aria-hidden', 'true' );
				ghost.style.cssText = starEl.style.cssText;
				ghost.appendChild( old.cloneNode( true ) );
				stage.appendChild( ghost );
				setTimeout( function () {
					ghost.remove();
				}, 700 );
			}
			starEl.k = k;
			var em = document.createElement( 'em' ), b = document.createElement( 'b' ), sp = document.createElement( 'span' );
			if ( ! p ) {
				// In flight: no name until the dot lands.
				if ( old ) {
					old.replaceWith( em );
				}
				return;
			}
			Array.from( p.city ).forEach( function ( ch, i ) {
				var c = document.createElement( 'i' );
				c.textContent = ch === ' ' ? ' ' : ch;
				c.style.setProperty( '--i', i );
				b.appendChild( c );
			} );
			sp.textContent = p.date;
			sp.style.setProperty( '--i', Array.from( p.city ).length );
			em.append( b, sp );
			if ( old ) {
				old.replaceWith( em );
			} else {
				starEl.appendChild( em );
			}
		}
		// A soft pulse on a stop just before or after the tour's current city.
		function pulse( p, d, now, alpha ) {
			var ph = ( ( now / 1600 ) + stops.indexOf( p.members ? p.members[ 0 ] : p ) * 0.27 ) % 1, a = alpha * clamp( ( 2.7 - d ) / 0.7, 0, 1 ) * ( 1 - 0.3 * Math.min( d, 2 ) );
			var col = p.members ? C.accent : pinColour( p );
			ctx.save();
			ctx.globalAlpha = a * ( 1 - ph );
			ctx.strokeStyle = rgba( col );
			ctx.lineWidth = 1.5;
			ctx.beginPath();
			ctx.arc( p.h.x, p.h.y, 5 + 11 * ph, 0, Math.PI * 2 );
			ctx.stroke();
			ctx.globalAlpha = a * 0.35;
			ctx.fillStyle = rgba( col );
			ctx.beginPath();
			ctx.arc( p.h.x, p.h.y, 7, 0, Math.PI * 2 );
			ctx.fill();
			ctx.restore();
		}

		// The loop: runs only while the map is on screen.
		var inView = true, raf = null, need = true, tween = null, inertia = null, lastTouch = 0, driftFrom = 0;
		function request() {
			need = true;
			if ( ! raf ) {
				raf = requestAnimationFrame( frame );
			}
		}
		// Change the terrain style or the grid without starting again (the Tour map settings preview uses this).
		box.lamtdpLook = function ( o ) {
			Object.keys( o || {} ).forEach( function ( k ) {
				LOOK[ k ] = o[ k ];
			} );
			if ( ! shaped() ) {
				lastDots = terrain;
			}
			terrain = LOOK.style || 'dots';
			if ( ! shaped() ) {
				shapeT = 0;
			}
			loadShapes();
			box.setAttribute( 'data-look', JSON.stringify( LOOK ) );
			request();
		};
		// Write the dates another way without starting again: `write` turns YYYY-MM-DD into words.
		box.lamtdpDates = function ( write ) {
			pins.forEach( function ( p ) {
				p.date = write( p.day || p.iso );
				p.wk = '';
				p.btn.textContent = p.venue + ', ' + p.city + ', ' + p.date;
			} );
			var w = box.querySelector( '[data-next-w]' ), n = w && w.closest( '[data-next]' ).pin;
			if ( n ) {
				w.textContent = n.city + ' · ' + n.date;
			}
			request();
		};
		function frame( now ) {
			raf = null;
			var busy = false;
			if ( tween ) {
				var k = ease( clamp( ( now - tween.t ) / tween.ms, 0, 1 ) ), m = k;
				view.k = ( tween.geo ? tween.a.k * Math.pow( tween.b.k / tween.a.k, k ) : tween.a.k + ( tween.b.k - tween.a.k ) * k ) - ( tween.hop || 0 ) * Math.sin( Math.PI * k );
				if ( tween.geo ) {
					// A deep zoom: the gap to the target shrinks with the zoom, so the target glides
					// steadily to the middle of the screen and stays in view the whole way down.
					var r = tween.a.k / tween.b.k;
					m = clamp( 1 - ( tween.a.k / view.k - r ) / ( 1 - r ), 0, 1 );
				}
				view.l = tween.a.l + tween.dl * m;
				view.p = tween.a.p + ( tween.b.p - tween.a.p ) * m;
				base.l = view.l;
				base.p = view.p;
				if ( k >= 1 ) {
					tween = null;
					driftFrom = now;
				}
				busy = true;
			} else if ( inertia ) {
				view.l += inertia.l;
				view.p = clamp( view.p + inertia.p, -1.2, 1.35 );
				base.l = view.l;
				base.p = view.p;
				inertia.l *= 0.93;
				inertia.p *= 0.93;
				if ( Math.abs( inertia.l ) + Math.abs( inertia.p ) < 0.0002 ) {
					inertia = null;
					driftFrom = now;
				}
				busy = true;
			} else if ( ! reduce && ! playing && ! drag ) {
				// A slow sway, so the globe feels alive without spinning away from the dates.
				var idle = clamp( ( now - lastTouch - 2500 ) / 3000, 0, 1 );
				view.l = base.l + idle * Math.sin( ( now - driftFrom ) * 0.00016 ) * 0.1 / Math.max( 1, view.k );
				busy = idle > 0 || busy;
			}
			pins.forEach( function ( p ) {
				if ( p.grow < 1 && p.growAt !== undefined ) {
					p.grow = clamp( ( now - p.growAt ) / 600, 0, 1 );
					busy = true;
				}
			} );
			if ( playing || picked || labelsMoving || hoverMoving || prog < arcs.length || now - labelIn < 600 ) {
				busy = true;
			}
			if ( playStep ) {
				playStep( now );
			}
			if ( need || busy ) {
				need = false;
				draw( now );
			}
			// Only one loop at a time: playStep or a draw may already have asked for the next frame.
			// (Overwriting raf here stacked a new loop at every stop, so long tours got slower.)
			if ( busy && inView && ! document.hidden && ! raf ) {
				raf = requestAnimationFrame( frame );
			}
		}
		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver( function ( e ) {
				inView = e[ 0 ].isIntersecting;
				if ( inView ) {
					request();
				}
			} ).observe( box );
		}
		document.addEventListener( 'visibilitychange', request );

		var kMin = 0.8, kMax = KMAX_WORLD, fromDone = false, glide = false, quiet = box.hasAttribute( 'data-quiet' );
		function flyTo( lat, lng, k, ms, hop ) {
			var a = { l: view.l, p: view.p, k: view.k }, b = { l: lng, p: clamp( lat, -1.2, 1.35 ), k: clamp( k, kMin, kMax ) };
			var dl = b.l - a.l;
			dl = ( ( dl + Math.PI ) % ( 2 * Math.PI ) + 2 * Math.PI ) % ( 2 * Math.PI ) - Math.PI;
			inertia = null;
			if ( reduce || ! ms ) {
				view.l = base.l = a.l + dl;
				view.p = base.p = b.p;
				view.k = b.k;
				tween = null;
				request();
				return;
			}
			tween = { a: a, b: b, dl: dl, ms: ms, t: performance.now(), hop: hop || 0, geo: Math.max( b.k / a.k, a.k / b.k ) > 8 };
			request();
		}
		// Point the globe at the middle of the visible dates, zoomed so they all fit.
		function fit( ms, all ) {
			if ( mini && pins[ 0 ] ) {
				// Close in on the venue: its country around it, or the globe turned to face it.
				var mk = 4.2;
				if ( region ) {
					mk = 2.6 * 0.95 / Math.sin( clamp( region.f, 0.2, 80 ) * D2R );
					kMin = mk * 0.3;
					kMax = mk * 4;
				}
				if ( TILES ) {
					kMax = kForZoom( Math.min( TILES.max || 19, 18.5 ), pins[ 0 ].lat * D2R );
				}
				var fromPin = pins[ 1 ];
				if ( fromPin && ! fromDone && ! reduce ) {
					fromDone = true;
					var sameArea = fromPin.inArea;
					if ( ! sameArea ) {
						flyTo( pins[ 0 ].lat * D2R - tiltOff( 1 ) * ( region ? 1 : 0.2 ), pins[ 0 ].lng * D2R, mk * 0.7, 0 );
					} else if ( ! glide ) {
						flyTo( fromPin.lat * D2R - tiltOff( 1 ) * ( region ? 1 : 0.2 ), fromPin.lng * D2R, mk, 0 );
					}
					glide = false;
					var far = Math.acos( clamp( dot( pins[ 0 ].v, fromPin.v ), -1, 1 ) );
					flyTo( pins[ 0 ].lat * D2R - tiltOff( 1 ) * ( region ? 1 : 0.2 ), pins[ 0 ].lng * D2R, mk, sameArea ? clamp( 1500 + far * 1100, 1650, 3000 ) : 1300, sameArea ? mk * clamp( 0.12 + far * 1.1, 0.12, 0.72 ) : 0 );
					return;
				}
				flyTo( pins[ 0 ].lat * D2R - tiltOff( 1 ) * ( region ? 1 : 0.2 ), pins[ 0 ].lng * D2R, mk, ms );
				return;
			}
			if ( region ) {
				var rk = 0.95 / Math.sin( clamp( region.f, 0.2, 80 ) * D2R );
				kMin = rk * 0.6;
				kMax = rk * 5;
				flyTo( region.c[ 0 ] * D2R, region.c[ 1 ] * D2R, rk, ms );
				return;
			}
			kMin = 0.8;
			kMax = KMAX_WORLD;
			var on = pins.filter( function ( p ) {
				return p.on;
			} );
			if ( ! on.length ) {
				on = pins;
			}
			var c = [ 0, 0, 0 ];
			on.forEach( function ( p ) {
				c[ 0 ] += p.v[ 0 ];
				c[ 1 ] += p.v[ 1 ];
				c[ 2 ] += p.v[ 2 ];
			} );
			var n = Math.hypot( c[ 0 ], c[ 1 ], c[ 2 ] ) || 1;
			c = [ c[ 0 ] / n, c[ 1 ] / n, c[ 2 ] / n ];
			var far = 0;
			on.forEach( function ( p ) {
				far = Math.max( far, Math.acos( clamp( dot( c, p.v ), -1, 1 ) ) );
			} );
			var nx = nextShow();
			if ( nx && ! all && ! mini && on.length > 6 ) {
				// Open on the next show's part of the world, close enough to read the cities.
				var leg = on.filter( function ( p ) {
					return Math.acos( clamp( dot( nx.v, p.v ), -1, 1 ) ) < 0.42;
				} ), lc = [ 0, 0, 0 ], lf = 0;
				leg.forEach( function ( p ) {
					lc[ 0 ] += p.v[ 0 ];
					lc[ 1 ] += p.v[ 1 ];
					lc[ 2 ] += p.v[ 2 ];
				} );
				var ln = Math.hypot( lc[ 0 ], lc[ 1 ], lc[ 2 ] ) || 1;
				lc = [ lc[ 0 ] / ln, lc[ 1 ] / ln, lc[ 2 ] / ln ];
				leg.forEach( function ( p ) {
					lf = Math.max( lf, Math.acos( clamp( dot( lc, p.v ), -1, 1 ) ) );
				} );
				var lll = latLng( lc );
				flyTo( lll[ 0 ] - tiltOff( 1 ) * 0.5, lll[ 1 ], ( narrow ? clamp( 0.45 / Math.sin( Math.max( lf, 0.08 ) + 0.12 ), 1.4, 1.9 ) : clamp( 0.55 / Math.sin( Math.max( lf, 0.08 ) + 0.12 ), 1.8, 2.6 ) ), ms );
				return;
			}
			var ll = latLng( c ), k = clamp( 0.7 / Math.sin( Math.min( far + 0.1, 1.5 ) ), 1, 1.4 );
			flyTo( ll[ 0 ] - tiltOff( 1 ), ll[ 1 ], k, ms );
		}

		// The numbers beside the globe.
		function nextShow() {
			var n = null;
			pins.forEach( function ( p ) {
				if ( p.on && p.inArea && ( ! n || p.iso < n.iso ) ) {
					n = p;
				}
			} );
			return n;
		}
		var counts = { shows: 0, countries: 0, km: 0 };
		var big = window.Intl && Intl.NumberFormat ? new Intl.NumberFormat( document.documentElement.lang || undefined, { notation: 'compact', maximumFractionDigits: 1 } ) : null;
		var big0 = big ? new Intl.NumberFormat( document.documentElement.lang || undefined, { notation: 'compact', maximumFractionDigits: 0 } ) : null;
		function fmt( key, v ) {
			v = Math.round( v );
			return 'km' === key && big && v >= 100000 ? big0.format( v ) : 'km' === key && big && v >= 10000 ? big.format( v ) : ( 'km' === key && v >= 1000 ? v.toLocaleString() : String( v ) );
		}
		function count( key, to ) {
			var el = meta.querySelector( '[data-' + key + ']' ), from = counts[ key ], ts = performance.now();
			counts[ key ] = to;
			if ( reduce || from === to ) {
				el.textContent = fmt( key, to );
				return;
			}
			( function step( now ) {
				var k = ease( clamp( ( now - ts ) / 900, 0, 1 ) );
				el.textContent = fmt( key, from + ( to - from ) * k );
				if ( k < 1 ) {
					requestAnimationFrame( step );
				}
			} )( ts );
		}
		// The numbers describe the map on show: the world, one continent or one country.
		function stats() {
			var on = pins.filter( function ( p ) {
				return p.on && p.inArea;
			} ), seen = {}, nc = 0, has = false, one = region && /^[A-Z]{2}$/.test( box.getAttribute( 'data-area' ) || '' );
			on.forEach( function ( p ) {
				// On a country map count its cities; otherwise count countries.
				var key = one ? ( p.city || '' ).toLowerCase() : ( p.country || '' ).toLowerCase();
				if ( key ) {
					has = true;
					if ( ! seen[ key ] ) {
						seen[ key ] = 1;
						nc++;
					}
				}
			} );
			var name = box.getAttribute( 'data-area-name' ) || '';
			count( 'shows', on.length );
			count( 'countries', nc );
			meta.querySelector( '[data-shows-l]' ).textContent = region && name && L.datesIn ? ( 1 === on.length ? L.dateIn : L.datesIn ).replace( '%s', name ) : ( 1 === on.length ? L.show : L.shows );
			meta.querySelector( '[data-countries-l]' ).textContent = one ? ( 1 === nc ? L.city : L.cities ) : ( 1 === nc ? L.country : L.countries );
			meta.querySelector( '[data-cbox]' ).hidden = ! has || OFF.places;
			// Nothing to count: say nothing rather than "0 dates".
			meta.querySelector( '[data-shows]' ).parentNode.hidden = ! on.length || OFF.shows;
			var mi = 'mi' === box.getAttribute( 'data-unit' );
			count( 'km', routeKm * ( mi ? 0.621371 : 1 ) );
			meta.querySelector( '[data-km-l]' ).textContent = ( mi ? L.mi : L.km ) || '';
			meta.querySelector( '[data-kbox]' ).hidden = routeKm < 1 || OFF.km || OFF.route;
			var n = nextShow(), nb = meta.querySelector( '[data-next]' );
			nb.hidden = ! n || OFF.next;
			if ( n ) {
				nb.querySelector( '[data-next-v]' ).textContent = n.venue;
				nb.querySelector( '[data-next-w]' ).textContent = n.city + ' · ' + n.date;
				nb.pin = n;
			}
		}
		meta.querySelector( '[data-next]' ).addEventListener( 'click', function () {
			if ( this.pin ) {
				pick( this.pin, false, true );
			}
		} );

		// Entrance: the globe turns into place, pins rise one by one, then the route draws on.
		function entrance() {
			var now = performance.now();
			if ( reduce || quiet ) {
				quiet = false;
				prog = arcs.length;
				pins.forEach( function ( p ) {
					p.grow = 1;
				} );
				labelIn = now;
				fit( 0 );
				request();
				return;
			}
			var order = pins.slice().sort( function ( a, b ) {
				return a.iso < b.iso ? -1 : 1;
			} );
			order.forEach( function ( p, i ) {
				p.grow = 0;
				p.growAt = now + 500 + i * 45;
			} );
			labelIn = now + 700 + order.length * 45;
			fit( 0 );
			var to = { l: view.l, p: view.p, k: view.k };
			view.l = base.l = to.l + 0.9;
			view.p = base.p = to.p - 0.25;
			view.k = to.k * 0.82;
			flyTo( to.p, to.l, to.k, 1800 );
			drawOn( 900, 1800 );
		}
		function drawOn( delay, ms ) {
			if ( reduce ) {
				prog = arcs.length;
				request();
				return;
			}
			var ts = performance.now() + delay, total = arcs.length;
			prog = 0;
			( function step( now ) {
				prog = total * ease( clamp( ( now - ts ) / ms, 0, 1 ) );
				request();
				if ( prog < total && ! playing ) {
					requestAnimationFrame( step );
				}
			} )( performance.now() );
		}

		// Follow the list: rows hidden by tour buttons or filters hide their pins.
		function rowOf( p ) {
			return list ? list.querySelector( '.lamtd-row[data-id="' + p.id + '"]' ) : null;
		}
		function sync( first ) {
			var changed = false;
			pins.forEach( function ( p ) {
				var r = rowOf( p ), on = ! r || ! r.hidden;
				if ( on !== p.on ) {
					changed = true;
					p.on = on;
				}
				p.btn.parentNode.hidden = ! p.on;
			} );
			if ( changed || first ) {
				stop();
				closeCard();
				route();
				light();
				stats();
				if ( ! first ) {
					drawOn( 300, 1000 );
					fit( 900 );
				}
			}
		}
		if ( list ) {
			new MutationObserver( function () {
				clearTimeout( sync.t );
				sync.t = setTimeout( sync, 30 );
			} ).observe( list, { subtree: true, attributes: true, attributeFilter: [ 'hidden' ] } );
		}

		var hoverRow = null, hoverT = null, backT = null, holdHover = 0;

		// Tapping a show on the map: a comet of the pin's colour leaves the pin and swoops
		// down to the show's row while the page glides after it; where it lands a ripple
		// spreads through the row and a light runs once around its edge.
		var flight = null;
		function flashRow( p ) {
			var r = rowOf( p );
			if ( ! r || r.hidden || ! r.offsetParent ) {
				return;
			}
			if ( flight ) {
				flight.end( true );
			}
			holdHover = Date.now() + 2600;
			hoverRow = r;
			clearTimeout( hoverT );
			clearTimeout( backT );
			var col = rgba( pinColour( p ) ), dateEl = r.querySelector( '.lamtd-date' ) || r;
			var aim = function () {
				var d = dateEl.getBoundingClientRect();
				return [ d.left + d.width / 2, d.top + d.height / 2 ];
			};
			var land = function () {
				var rr = r.getBoundingClientRect(), a = aim();
				var fx = document.createElement( 'span' );
				fx.className = 'lamtdp-rowfx';
				fx.setAttribute( 'aria-hidden', 'true' );
				fx.style.setProperty( '--lamtdp-pin', col );
				fx.style.setProperty( '--x', ( a[ 0 ] - rr.left ).toFixed( 1 ) + 'px' );
				fx.style.setProperty( '--y', ( a[ 1 ] - rr.top ).toFixed( 1 ) + 'px' );
				fx.innerHTML = '<i class="lamtdp-rowfx__ripple"></i><i class="lamtdp-rowfx__sheen"></i><i class="lamtdp-rowfx__trace"></i>';
				var old = r.querySelector( '.lamtdp-rowfx' );
				if ( old ) {
					old.remove();
				}
				r.classList.add( 'is-land' );
				r.appendChild( fx );
				if ( ! reduce && dateEl.animate ) {
					dateEl.animate( [ { transform: 'scale(1)' }, { transform: 'scale(1.14)', offset: 0.28 }, { transform: 'scale(1)' } ], { duration: 700, easing: 'cubic-bezier(.3,1.5,.5,1)' } );
				}
				clearTimeout( flashRow.t );
				flashRow.t = setTimeout( function () {
					fx.remove();
					r.classList.remove( 'is-land' );
				}, 2200 );
			};
			var se = document.scrollingElement || document.documentElement, vh = window.innerHeight;
			var rc = r.getBoundingClientRect(), y0 = window.pageYOffset;
			var y1 = Math.max( 0, Math.min( se.scrollHeight - vh, y0 + rc.top + rc.height / 2 - vh * 0.52 ) );
			if ( reduce ) {
				window.scrollTo( 0, y1 );
				land();
				return;
			}
			var dist = Math.abs( y1 - y0 ), T = Math.min( 1500, 760 + dist * 0.16 );
			var sb = stage.getBoundingClientRect(), S = [ sb.left + p.h.x, sb.top + p.h.y ];
			var comet = document.createElement( 'span' );
			comet.className = 'lamtdp-comet';
			comet.setAttribute( 'aria-hidden', 'true' );
			comet.style.setProperty( '--lamtdp-pin', col );
			comet.innerHTML = '<i></i>';
			document.body.appendChild( comet );
			var tail = comet.firstChild, t0 = performance.now(), last = S, side = S[ 0 ] > window.innerWidth * 0.55 ? -1 : 1, stopped = false;
			var easeIO = function ( t ) {
				return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
			};
			var quit = function () {
				stopped = true;
			};
			window.addEventListener( 'wheel', quit, { passive: true } );
			window.addEventListener( 'touchstart', quit, { passive: true } );
			flight = {
				end: function ( now ) {
					window.removeEventListener( 'wheel', quit );
					window.removeEventListener( 'touchstart', quit );
					cancelAnimationFrame( flight.raf );
					comet.remove();
					flight = null;
					if ( ! now ) {
						land();
					}
				}
			};
			var step = function ( now ) {
				var t = Math.min( 1, ( now - t0 ) / T ), e = easeIO( t );
				if ( ! stopped && dist > 2 ) {
					window.scrollTo( 0, y0 + ( y1 - y0 ) * e );
				}
				// A curve from the pin to the row's date, bowing out to one side.
				var A = aim(), c = e, mx = ( S[ 0 ] + A[ 0 ] ) / 2 + side * Math.min( 240, 90 + Math.abs( A[ 1 ] - S[ 1 ] ) * 0.25 ), my = ( S[ 1 ] + A[ 1 ] ) / 2;
				var x = ( 1 - c ) * ( 1 - c ) * S[ 0 ] + 2 * ( 1 - c ) * c * mx + c * c * A[ 0 ];
				var y = ( 1 - c ) * ( 1 - c ) * S[ 1 ] + 2 * ( 1 - c ) * c * my + c * c * A[ 1 ];
				var dx = x - last[ 0 ], dy = y - last[ 1 ], v = Math.sqrt( dx * dx + dy * dy );
				last = [ x, y ];
				var len = Math.min( 120, 14 + v * 2.4 ), grow = t < 0.12 ? t / 0.12 : ( t > 0.9 ? ( 1 - t ) / 0.1 * 0.6 + 0.4 : 1 );
				comet.style.transform = 'translate3d(' + x.toFixed( 1 ) + 'px,' + y.toFixed( 1 ) + 'px,0) scale(' + grow.toFixed( 3 ) + ')';
				if ( v > 0.3 ) {
					tail.style.transform = 'rotate(' + Math.atan2( dy, dx ).toFixed( 3 ) + 'rad)';
				}
				tail.style.width = len.toFixed( 1 ) + 'px';
				if ( t < 1 ) {
					flight.raf = requestAnimationFrame( step );
				} else {
					flight.end();
				}
			};
			flight.raf = requestAnimationFrame( step );
		}

		// Back to top: a glass button with a ring that fills as you go down the list. It
		// glides the page back up to the map, and every date lights up as it passes.
		if ( list && box.hasAttribute( 'data-backtop' ) ) {
			// One button per page: a list that is drawn again replaces the old one.
			if ( window.lamtdpTopOff ) {
				window.lamtdpTopOff();
			}
			Array.prototype.forEach.call( document.querySelectorAll( '.lamtdp-top' ), function ( el ) {
				el.remove();
			} );
			var topBtn = document.createElement( 'button' );
			topBtn.type = 'button';
			topBtn.className = 'lamtdp-top';
			topBtn.setAttribute( 'aria-label', L.top || 'Back to top' );
			topBtn.innerHTML = '<svg class="lamtdp-top__ring" viewBox="0 0 52 52" aria-hidden="true"><defs><linearGradient id="lamtdp-top-g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--lamtd-grad1)"/><stop offset=".5" stop-color="var(--lamtd-grad2)"/><stop offset="1" stop-color="var(--lamtd-grad3)"/></linearGradient></defs><circle class="lamtdp-top__track" cx="26" cy="26" r="24"/><circle class="lamtdp-top__fill" cx="26" cy="26" r="24" pathLength="100"/></svg><span class="lamtdp-top__arrow" aria-hidden="true"><svg viewBox="0 0 16 16" width="18" height="18"><path d="M8 13V3m0 0L3.5 7.5M8 3l4.5 4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="lamtdp-top__label">' + ( L.top || 'Back to top' ).replace( /[<>&"]/g, '' ) + '</span>';
			( list.closest( '.lamtd' ) || document.body ).appendChild( topBtn );
			var fillEl = topBtn.querySelector( '.lamtdp-top__fill' ), riding = null, topT = 0;
			var place = function () {
				topT = 0;
				var lb = list.getBoundingClientRect(), mb = box.getBoundingClientRect(), vh = window.innerHeight;
				var on = ! riding && mb.bottom < 0 && lb.bottom > vh * 0.35;
				topBtn.classList.toggle( 'is-on', on );
				topBtn.tabIndex = on ? 0 : -1;
				var done = clamp( ( vh - lb.top ) / Math.max( 1, lb.height ), 0, 1 );
				fillEl.style.strokeDashoffset = ( 100 - done * 100 ).toFixed( 1 );
			};
			var onScroll = function () {
				if ( ! list.isConnected ) {
					topOff();
					return;
				}
				if ( ! topT ) {
					topT = requestAnimationFrame( place );
				}
			};
			window.addEventListener( 'scroll', onScroll, { passive: true } );
			window.addEventListener( 'resize', onScroll );
			var topOff = function () {
				window.removeEventListener( 'scroll', onScroll );
				window.removeEventListener( 'resize', onScroll );
				topBtn.remove();
				if ( window.lamtdpTopOff === topOff ) {
					window.lamtdpTopOff = null;
				}
			};
			window.lamtdpTopOff = topOff;
			place();
			var zap = function ( r, delay ) {
				r.lamtdpZip = true;
				setTimeout( function () {
					var fx = document.createElement( 'span' ), d = r.querySelector( '.lamtd-date' );
					fx.className = 'lamtdp-rowfx lamtdp-rowfx--zip';
					fx.setAttribute( 'aria-hidden', 'true' );
					fx.innerHTML = '<i class="lamtdp-rowfx__sheen"></i><i class="lamtdp-rowfx__trace"></i>';
					r.classList.add( 'is-land' );
					r.appendChild( fx );
					if ( d && d.animate ) {
						d.animate( [ { transform: 'translateY(0) scale(1)', filter: 'brightness(1)' }, { transform: 'translateY(-3px) scale(1.12)', filter: 'brightness(1.5)', offset: 0.3 }, { transform: 'translateY(0) scale(1)', filter: 'brightness(1)' } ], { duration: 620, easing: 'cubic-bezier(.3,1.5,.5,1)' } );
					}
					setTimeout( function () {
						fx.remove();
						if ( ! r.querySelector( '.lamtdp-rowfx' ) ) {
							r.classList.remove( 'is-land' );
						}
					}, 1100 );
				}, delay );
			};
			topBtn.addEventListener( 'click', function () {
				var y0 = window.pageYOffset, y1 = Math.max( 0, y0 + box.getBoundingClientRect().top - 24 ), dist = y0 - y1;
				if ( reduce || dist < 4 ) {
					window.scrollTo( 0, y1 );
					return;
				}
				var rows = Array.prototype.filter.call( list.querySelectorAll( '.lamtd-row' ), function ( r ) {
					r.lamtdpZip = false;
					return ! r.hidden && r.offsetParent !== null;
				} );
				var T = Math.min( 1900, 900 + dist * 0.1 ), t0 = performance.now(), stopped = false, vh = window.innerHeight;
				holdHover = Date.now() + T + 600;
				topBtn.classList.add( 'is-launch' );
				// The dates already on screen go first, from the bottom up.
				var first = rows.filter( function ( r ) {
					var b = r.getBoundingClientRect();
					return b.bottom > 0 && b.top < vh;
				} );
				first.reverse().forEach( function ( r, i ) {
					zap( r, i * 55 );
				} );
				var quit = function () {
					stopped = true;
				};
				window.addEventListener( 'wheel', quit, { passive: true } );
				window.addEventListener( 'touchstart', quit, { passive: true } );
				var ease = function ( t ) {
					return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
				};
				riding = function ( now ) {
					var t = Math.min( 1, ( now - t0 ) / T );
					if ( ! stopped ) {
						window.scrollTo( 0, y0 - dist * ease( t ) );
					}
					for ( var i = rows.length - 1; i >= 0; i-- ) {
						var r = rows[ i ];
						if ( ! r.lamtdpZip ) {
							var b = r.getBoundingClientRect();
							if ( b.bottom > 0 && b.top < vh ) {
								zap( r, 0 );
							}
						}
					}
					if ( t < 1 && ! stopped ) {
						requestAnimationFrame( riding );
						return;
					}
					riding = null;
					window.removeEventListener( 'wheel', quit );
					window.removeEventListener( 'touchstart', quit );
					topBtn.classList.remove( 'is-launch' );
					if ( ! stopped ) {
						box.classList.remove( 'is-arrived' );
						void box.offsetWidth;
						box.classList.add( 'is-arrived' );
						setTimeout( function () {
							box.classList.remove( 'is-arrived' );
						}, 1400 );
					}
					place();
				};
				requestAnimationFrame( riding );
			} );
		}
		if ( list && window.matchMedia && window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			list.addEventListener( 'mouseover', function ( e ) {
				var row = e.target.closest && e.target.closest( '.lamtd-row' );
				if ( Date.now() < holdHover ) {
					hoverRow = row;
					return;
				}
				if ( ! row || row === hoverRow ) {
					return;
				}
				hoverRow = row;
				clearTimeout( hoverT );
				clearTimeout( backT );
				hoverT = setTimeout( function () {
					var id = Number( row.getAttribute( 'data-id' ) ), p = pins.filter( function ( q ) {
						return q.id === id && q.on && q.inArea;
					} )[ 0 ];
					if ( ! p || playing ) {
						return;
					}
					card.hidden = true;
					pick( p, true, ! region );
					if ( region ) {
						request();
					}
				}, 120 );
			} );
			list.addEventListener( 'mouseleave', function () {
				hoverRow = null;
				clearTimeout( hoverT );
				clearTimeout( backT );
				backT = setTimeout( function () {
					if ( playing || ! picked || ! card.hidden ) {
						return;
					}
					closeCard();
					fit( 900 );
				}, 900 );
			} );
		}

		// Open a date in the list to see its own small map underneath (artist can switch this off).
		var regionsUrl = box.getAttribute( 'data-regions' ) || '', rowWorld = regionsUrl ? regionsUrl.replace( 'regions/%s', 'world-dots' ) : box.getAttribute( 'data-world' );
		if ( list && box.hasAttribute( 'data-rowmap' ) ) {
			var openRow = null;
			pins.forEach( function ( p ) {
				var row = rowOf( p ), meta = row && row.querySelector( '.lamtd-meta' );
				if ( ! meta || row.lamtdpRow ) {
					return;
				}
				// A cached or saved copy of the page can carry a button with nothing behind it.
				var stale = row.querySelector( '.lamtdp-rowmap-btn' );
				if ( stale ) {
					stale.parentNode.removeChild( stale );
				}
				row.lamtdpRow = true;
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'lamtdp-rowmap-btn';
				b.setAttribute( 'aria-expanded', 'false' );
				b.innerHTML = '<svg viewBox="0 0 16 16" width="13" height="13" aria-hidden="true"><path d="M8 14.5s4.5-4.2 4.5-8a4.5 4.5 0 0 0-9 0c0 3.8 4.5 8 4.5 8z" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="8" cy="6.5" r="1.6" fill="currentColor"/></svg><span></span>';
				b.querySelector( 'span' ).textContent = L.showMap || 'Map';
				b.title = L.showMap || 'Map';
				// The pin leads the place itself, so it never wraps onto a line of its own or crowds other extras.
				var where = meta.querySelector( '.lamtd-meta__where' );
				if ( where ) {
					where.insertBefore( b, where.firstChild );
				} else {
					meta.insertBefore( b, meta.firstChild );
				}
				row.classList.add( 'has-rowmap' );
				b.addEventListener( 'click', function ( e ) {
					e.stopPropagation();
					toggleRow( row, p );
				} );
				row.addEventListener( 'click', function ( e ) {
					if ( e.target.closest( 'a, button, input, select, label, .lamtdp-rowmap' ) ) {
						return;
					}
					toggleRow( row, p );
				} );
			} );
			var pinOfRow = function ( row ) {
				var id = row.getAttribute( 'data-id' );
				for ( var i = 0; i < pins.length; i++ ) {
					if ( String( pins[ i ].id ) === id ) {
						return pins[ i ];
					}
				}
				return null;
			};
			var neighbours = function ( row ) {
				var rows = Array.prototype.filter.call( list.querySelectorAll( '.lamtd-row.has-rowmap' ), function ( r ) {
					return ! r.hidden && r.offsetParent !== null;
				} ), i = rows.indexOf( row );
				return [ i > 0 ? rows[ i - 1 ] : null, i > -1 && i < rows.length - 1 ? rows[ i + 1 ] : null ];
			};
			var goRow = function ( from, to, dir ) {
				var fp = pinOfRow( from ), tp = pinOfRow( to ), wrap = from.querySelector( '.lamtdp-rowmap' ), m = wrap && wrap.querySelector( '[data-lamtdp-map]' );
				if ( ! tp ) {
					return;
				}
				if ( ! m || ! m.lamtdpGoTo ) {
					toggleRow( to, tp, fp, true );
				} else {
					var y0 = wrap.getBoundingClientRect().top, html = document.documentElement, sb = html.style.scrollBehavior;
					// FLIP: note where every row is, so after the move they glide to their new places instead of jumping.
					var vh = window.innerHeight, others = Array.prototype.filter.call( list.querySelectorAll( '.lamtd-row' ), function ( r ) {
						return r !== to && r.offsetParent !== null;
					} ), before = others.map( function ( r ) {
						return r.getBoundingClientRect().top;
					} ), toTop = to.getBoundingClientRect().top, fromBox = from.getBoundingClientRect(), fromH = wrap.getBoundingClientRect().top - fromBox.top;
					var mapEl = m, mapTop0 = mapEl.getBoundingClientRect().top, cont = to.parentNode, contTop0 = cont.getBoundingClientRect().top;
					others.concat( [ to, wrap ] ).forEach( function ( r ) {
						( r.getAnimations ? r.getAnimations() : [] ).forEach( function ( a ) {
							a.cancel();
						} );
					} );
					from.classList.remove( 'is-open', 'lamtd-nofade' );
					var b1 = from.querySelector( '.lamtdp-rowmap-btn' ), b2 = to.querySelector( '.lamtdp-rowmap-btn' );
					if ( b1 ) {
						b1.setAttribute( 'aria-expanded', 'false' );
					}
					to.appendChild( wrap );
					to.classList.add( 'is-open', 'lamtd-nofade' );
					to.classList.remove( 'is-fading' );
					if ( b2 ) {
						b2.setAttribute( 'aria-expanded', 'true' );
					}
					openRow = to;
					var oa = html.style.overflowAnchor;
					html.style.overflowAnchor = 'none';
					html.style.scrollBehavior = 'auto';
					// Keep the map where it was, unless the new date's heading would end up off the top: then
					// fold that extra distance into the same single move rather than scrolling again after.
					var extra = Math.max( 0, 90 - ( to.getBoundingClientRect().top - ( wrap.getBoundingClientRect().top - y0 ) ) );
					window.scrollBy( 0, wrap.getBoundingClientRect().top - y0 - extra );
					html.style.scrollBehavior = sb;
					requestAnimationFrame( function () {
						html.style.overflowAnchor = oa;
					} );
					if ( ! reduce && to.animate ) {
						// A conveyor: the map stays put as a window, and every date moves the same way at the same pace.
						// Going on, the list rises and the next date climbs out from behind the map's top edge.
						// Going back, the list drops, the date we leave sinks behind the map and comes out under it.
						var ease = { duration: 760, easing: 'cubic-bezier(.65,0,.35,1)' }, add = { duration: 760, easing: 'cubic-bezier(.65,0,.35,1)', composite: 'add' };
						var mapNow = mapEl.getBoundingClientRect().top, toNow = to.getBoundingClientRect().top;
						others.forEach( function ( r, i ) {
							var now = r.getBoundingClientRect().top, dy = before[ i ] - now;
							if ( 'prev' === dir && r === from ) {
								var h = r.offsetHeight;
								r.animate( [ { transform: 'translateY(' + -h + 'px)', clipPath: 'inset(' + h + 'px -40px 0 -40px)' }, { transform: 'translateY(0px)', clipPath: 'inset(0px -40px 0 -40px)' } ], add );
							} else if ( Math.abs( dy ) > 0.5 && Math.min( now, before[ i ] ) < vh + 40 && Math.max( now, before[ i ] ) > -400 ) {
								r.animate( [ { transform: 'translateY(' + dy + 'px)' }, { transform: 'translateY(0px)' } ], add );
							}
						} );
						var d = 'next' === dir ? mapTop0 - toNow : toTop - toNow, w0 = mapTop0 - mapNow - d;
						if ( 'next' !== dir ) {
							// The leaving date's header, copied, sinks behind the map's top edge.
							var ghost = from.cloneNode( true ), gLs = fromBox.top - toTop;
							Array.prototype.forEach.call( ghost.querySelectorAll( '.lamtdp-rowmap, [id]' ), function ( n ) {
								if ( n.classList.contains( 'lamtdp-rowmap' ) ) {
									n.parentNode.removeChild( n );
								} else {
									n.removeAttribute( 'id' );
								}
							} );
							ghost.classList.remove( 'is-open', 'is-arrive', 'is-arrive--next', 'is-arrive--prev', 'is-fading', 'lamtd-nofade' );
							ghost.setAttribute( 'aria-hidden', 'true' );
							// It rides inside the new open row, under the map, so the map covers it as it sinks.
							ghost.style.cssText = 'position:absolute;margin:0;pointer-events:none;z-index:0;left:' + ( fromBox.left - to.getBoundingClientRect().left ) + 'px;top:' + gLs + 'px;width:' + fromBox.width + 'px;height:' + fromH + 'px;overflow:hidden;background:none;border-color:transparent';
							to.style.position = 'relative';
							to.insertBefore( ghost, to.firstChild );
							ghost.animate( [ { transform: 'none' }, { transform: 'translateY(' + ( mapNow - toNow - gLs ) + 'px)' } ], ease ).onfinish = function () {
								ghost.remove();
								to.style.position = '';
							};
						}
						to.animate( [ { transform: 'translateY(' + d + 'px)', clipPath: 'inset(0 -40px ' + Math.max( 0, d ) + 'px -40px)' }, { transform: 'none', clipPath: 'inset(0 -40px 0px -40px)' } ], ease );
						wrap.style.position = 'relative';
						wrap.style.zIndex = '1';
						wrap.animate( [ { transform: 'translateY(' + w0 + 'px)' }, { transform: 'none' } ], ease ).onfinish = function () {
							wrap.style.zIndex = '';
						};
					}
					m.setAttribute( 'aria-label', tp.venue + ', ' + tp.city );
					m.lamtdpGoTo( tp, fp, rowWorld, 'world' );
					buildNav( to, wrap.querySelector( '.lamtdp-rownav' ), dir );
					// If the new date's heading is off screen, ease it into view.
					var rt = reduce || ! to.animate ? to.getBoundingClientRect().top : 999;
					if ( rt < 70 ) {
						window.scrollTo( { top: window.pageYOffset + rt - 90, behavior: reduce ? 'auto' : 'smooth' } );
					}
				}
				to.classList.remove( 'is-arrive', 'is-arrive--next', 'is-arrive--prev' );
				to.getBoundingClientRect();
				to.classList.add( 'is-arrive', 'is-arrive--' + dir );
				setTimeout( function () {
					to.classList.remove( 'is-arrive', 'is-arrive--next', 'is-arrive--prev' );
				}, 1400 );
			};
			// City on one line, the whole date on the next, so a date never breaks in two.
			var navLabel = function ( w, tp ) {
				w.textContent = '';
				if ( ! tp ) {
					w.textContent = '–';
					return;
				}
				var c = document.createElement( 'span' ), dt = document.createElement( 'span' );
				c.className = 'lamtdp-rownav__city';
				dt.className = 'lamtdp-rownav__date';
				c.textContent = tp.city;
				dt.textContent = tp.date;
				w.append( c, dt );
			};
			var buildNav = function ( row, nav, dir ) {
				var nb = neighbours( row ), had = nav.querySelector( ':focus' ), btns = nav.querySelectorAll( '[data-rownav]' );
				// Moving along: keep the buttons and slide their new places in, so nothing flashes.
				if ( dir && btns.length === 2 ) {
					[ [ 0, nb[ 0 ] ], [ 1, nb[ 1 ] ] ].forEach( function ( d ) {
						var b = btns[ d[ 0 ] ], tp = d[ 1 ] && pinOfRow( d[ 1 ] ), w = b.querySelector( 'b' );
						b.lamtdpTo = d[ 1 ];
						b.disabled = ! tp;
						if ( b.disabled && b === document.activeElement ) {
							var other = btns[ 1 - d[ 0 ] ];
							if ( ! other.disabled || nb[ 1 - d[ 0 ] ] ) {
								other.focus( { preventScroll: true } );
							}
						}
						navLabel( w, tp );
						if ( ! reduce && w.animate ) {
							var off = 'next' === dir ? 10 : -10;
							w.animate( [ { opacity: 0, transform: 'translateY(' + off + 'px)' }, { opacity: 1, transform: 'none' } ], { duration: 520, delay: 90 + d[ 0 ] * 50, easing: 'cubic-bezier(.22,1,.36,1)', fill: 'backwards' } );
						}
					} );
					nav.lamtdpRow = row;
					return;
				}
				had = had && had.getAttribute( 'data-rownav' );
				nav.innerHTML = '';
				[ [ 'prev', nb[ 0 ], L.prevShow || 'Previous show' ], [ 'next', nb[ 1 ], L.nextShow || 'Next show' ] ].forEach( function ( d ) {
					var b = document.createElement( 'button' ), tp = d[ 1 ] && pinOfRow( d[ 1 ] );
					b.type = 'button';
					b.className = 'lamtdp-rownav__btn lamtdp-rownav__btn--' + d[ 0 ];
					b.setAttribute( 'data-rownav', d[ 0 ] );
					b.disabled = ! tp;
					var k = document.createElement( 'span' ), w = document.createElement( 'b' );
					k.textContent = d[ 2 ];
					navLabel( w, tp );
					b.append( k, w );
					b.lamtdpTo = d[ 1 ];
					nav.lamtdpRow = row;
					b.addEventListener( 'click', function ( e ) {
						e.stopPropagation();
						if ( b.lamtdpTo ) {
							goRow( nav.lamtdpRow, b.lamtdpTo, d[ 0 ] );
						}
					} );
					nav.appendChild( b );
				} );
				if ( had ) {
					var f = nav.querySelector( '[data-rownav="' + had + '"]' );
					if ( f && ! f.disabled ) {
						f.focus( { preventScroll: true } );
					}
				}
			};
			var toggleRow = function ( row, p, from, instant ) {
				var was = openRow === row;
				if ( openRow ) {
					var old = openRow, box2 = old.querySelector( '.lamtdp-rowmap' ), btn2 = old.querySelector( '.lamtdp-rowmap-btn' );
					old.classList.remove( 'is-open', 'lamtd-nofade' );
					if ( btn2 ) {
						btn2.setAttribute( 'aria-expanded', 'false' );
					}
					if ( box2 && instant ) {
						box2.parentNode.removeChild( box2 );
					} else if ( box2 ) {
						box2.classList.remove( 'is-in' );
						setTimeout( function () {
							if ( box2.parentNode ) {
								box2.parentNode.removeChild( box2 );
							}
						}, reduce ? 0 : 350 );
					}
					openRow = null;
				}
				if ( was ) {
					return;
				}
				var url = rowWorld;
				var wrap = document.createElement( 'div' );
				wrap.className = 'lamtdp-rowmap';
				var m = document.createElement( 'div' );
				m.className = box.className.replace( /\bis-[a-z-]+/g, '' ) + ' lamtdp-map--mini';
				m.setAttribute( 'data-lamtdp-map', '' );
				m.setAttribute( 'data-mini', '' );
				m.setAttribute( 'data-world', url );
				m.setAttribute( 'data-area', 'world' );
				var mp = [ p ];
				if ( from && from !== p ) {
					mp.push( from );
				}
				m.setAttribute( 'data-pins', JSON.stringify( mp.map( function ( q ) {
					return { id: q.id, lat: q.lat, lng: q.lng, city: q.city, venue: q.venue, date: q.date, iso: q.iso, day: q.day, status: q.status, fest: q.fest, country: q.country, cc: q.cc, url: q.url };
				} ) ) );
				m.setAttribute( 'data-labels', box.getAttribute( 'data-labels' ) );
				[ 'data-look', 'data-tiles', 'data-land', 'style' ].forEach( function ( a ) {
					if ( box.hasAttribute( a ) ) {
						m.setAttribute( a, box.getAttribute( a ) );
					}
				} );
				m.setAttribute( 'role', 'img' );
				m.setAttribute( 'aria-label', p.venue + ', ' + p.city );
				m.innerHTML = '<div class="lamtdp-map__stage" data-stage></div>';
				var inner = document.createElement( 'div' );
				inner.className = 'lamtdp-rowmap__in';
				inner.appendChild( m );
				var nav = document.createElement( 'div' );
				nav.className = 'lamtdp-rownav';
				buildNav( row, nav );
				inner.appendChild( nav );
				wrap.appendChild( inner );
				row.appendChild( wrap );
				row.classList.add( 'is-open', 'lamtd-nofade' );
				row.classList.remove( 'is-fading' );
				var btn = row.querySelector( '.lamtdp-rowmap-btn' );
				if ( btn ) {
					btn.setAttribute( 'aria-expanded', 'true' );
				}
				openRow = row;
				boot();
				wrap.getBoundingClientRect();
				wrap.classList.add( 'is-in' );
			};
		}

		// Picking a pin: a small card, and the row lights up in the list.
		function closeCard() {
			card.hidden = true;
			if ( picked ) {
				var r = rowOf( picked );
				if ( r ) {
					r.classList.remove( 'is-mapped' );
				}
			}
			picked = null;
			request();
		}
		function pick( p, quiet, fly ) {
			closeCard();
			picked = p;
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
				a.className = 'lamtd-btn lamtd-btn--line';
				a.textContent = L.see;
				card.append( b, s, a );
				card.hidden = false;
			}
			if ( fly ) {
				flyTo( p.lat * D2R - tiltOff( view.k ), p.lng * D2R, view.k, 900 );
			}
			request();
		}
		function hit( x, y, slop ) {
			var best = null, bd = slop * slop;
			pins.forEach( function ( p ) {
				if ( ! p.on || ! p.inArea || ! p.seen || ! p.h ) {
					return;
				}
				var d = Math.pow( p.h.x - x, 2 ) + Math.pow( p.h.y - y, 2 );
				if ( d < bd ) {
					bd = d;
					best = p;
				}
			} );
			if ( ! best ) {
				// The city name next to a pin can be tapped too.
				pins.forEach( function ( p ) {
					var b = p.on && p.inArea && p.seen && p.h && p.lb;
					if ( ! best && b && x > b[ 0 ] - 4 && x < b[ 2 ] + 4 && y > b[ 1 ] - 4 && y < b[ 3 ] + 4 ) {
						best = p;
					}
				} );
			}
			return best;
		}

		// Play the tour: the camera follows a dot from stop to stop; each stop lights up in the list.
		var playStep = null, tourAt = true;
		function stop() {
			if ( playing ) {
				prog = arcs.length;
			}
			playing = false;
			playStep = null;
			runner = null;
			box.classList.remove( 'is-playing' );
			playBtn.querySelector( '[data-playtext]' ).textContent = L.play;
			request();
		}
		function play() {
			if ( stops.length < 2 ) {
				return;
			}
			closeCard();
			playing = true;
			tourAt = true;
			pick( stops[ 0 ], true );
			box.classList.add( 'is-playing' );
			playBtn.querySelector( '[data-playtext]' ).textContent = L.stop;
			var LEG = reduce ? 900 : 3300, MOVE = reduce ? 1 : 1900, ts = performance.now() + 400, last = -1, legs = arcs.length;
			// The camera closes in on the dot, and pulls back for the long legs.
			var kClose = Math.min( kMax, region ? view.k * 3.2 : 5 ), tOff = region ? tiltOff() : tiltOff( kClose ) * 0.3;
			flyTo( stops[ 0 ].lat * D2R - tOff, stops[ 0 ].lng * D2R, kClose, 900 );
			ts += 1500;
			playStep = function ( now ) {
				var e = now - ts;
				if ( e < 0 ) {
					return;
				}
				var leg = Math.floor( e / LEG ), t = clamp( ( e - leg * LEG ) / MOVE, 0, 1 );
				if ( leg >= legs ) {
					prog = legs;
					runner = null;
					pick( stops[ legs ], true );
					playStep = null;
					setTimeout( function () {
						if ( playing ) {
							stop();
							closeCard();
							fit( 1000 );
						}
					}, 1200 );
					return;
				}
				prog = leg + ease( t );
				// The name shows while the dot rests at a stop, leaves as it sets off, and the
				// next one arrives with it.
				tourAt = t >= 1 || t < 0.04;
				var at = along( prog );
				runner = reduce ? null : at;
				var stopNow = t >= 1 ? leg + 1 : leg;
				if ( stopNow !== last ) {
					last = stopNow;
					pick( stops[ stopNow ], true );
				}
				if ( ! tween ) {
					// Ease the camera towards the dot.
					var ll = latLng( at[ 0 ] ), dl = ll[ 1 ] - view.l;
					dl = ( ( dl + Math.PI ) % ( 2 * Math.PI ) + 2 * Math.PI ) % ( 2 * Math.PI ) - Math.PI;
					view.l += dl * 0.06;
					view.p += ( clamp( ll[ 0 ] - tOff, -1.2, 1.35 ) - view.p ) * 0.06;
					if ( ! reduce && leg < legs ) {
						var w = Math.acos( clamp( dot( stops[ leg ].v, stops[ leg + 1 ].v ), -1, 1 ) );
						// Hold the zoom steady and let the camera glide with the dot; only very long
						// legs (an ocean crossing) pull back, so names don't shuffle on every hop.
						var kFar = w < 0.45 || R0 * kClose * w < 0.42 * Math.min( W, H ) ? kClose : clamp( 0.55 / Math.sin( Math.min( w * 0.75 + 0.06, 1.5 ) ), region ? kMin : 1, kClose );
						var kWant = kClose - ( kClose - kFar ) * Math.sin( Math.PI * t );
						view.k += ( kWant - view.k ) * 0.045;
					}
					base.l = view.l;
					base.p = view.p;
				}
			};
			request();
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
			flyTo( view.p, view.l, view.k * 1.5, 350 );
		} );
		ui.querySelector( '[data-zout]' ).addEventListener( 'click', function () {
			flyTo( view.p, view.l, view.k / 1.5, 350 );
		} );
		ui.querySelector( '[data-fit]' ).addEventListener( 'click', function () {
			stop();
			fit( 700, true );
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
			tween = null;
			lastTouch = performance.now();
			zoomAt( clamp( view.k * Math.exp( -e.deltaY * ( e.ctrlKey ? 0.01 : 0.002 ) ), kMin, kMax ) );
			request();
		}, { passive: false } );
		// Zoom; on a row map with streets, around the venue so it stays in view all the way down.
		function zoomAt( k ) {
			var p = TILES && pins[ 0 ], k0 = view.k;
			view.k = k;
			if ( ! p ) {
				return;
			}
			var b = proj( p.v, 0 );
			if ( ! b.vis || b.x < 0 || b.y < 0 || b.x > W || b.y > H ) {
				return;
			}
			var f = k0 / k, la = p.lat * D2R, lo = p.lng * D2R, dl = view.l - lo;
			dl = ( ( dl + Math.PI ) % ( 2 * Math.PI ) + 2 * Math.PI ) % ( 2 * Math.PI ) - Math.PI;
			view.p = base.p = clamp( la + ( view.p - la ) * f, -1.2, 1.35 );
			view.l = base.l = lo + dl * f;
		}
		document.addEventListener( 'pointerdown', function ( e ) {
			active = box.contains( e.target );
			box.classList.toggle( 'is-active', active );
		} );

		// Drag to turn the globe (with a little momentum), two fingers to pinch.
		var ptrs = {}, drag = false, moved = false, start = null, vel = { l: 0, p: 0 }, lastMove = null;
		function pos( e ) {
			var r = stage.getBoundingClientRect();
			return [ e.clientX - r.left, e.clientY - r.top ];
		}
		stage.addEventListener( 'pointerdown', function ( e ) {
			ptrs[ e.pointerId ] = pos( e );
			stage.setPointerCapture( e.pointerId );
			start = { ptrs: JSON.parse( JSON.stringify( ptrs ) ), l: view.l, p: view.p, k: view.k };
			drag = true;
			moved = false;
			tween = null;
			inertia = null;
			lastTouch = performance.now();
			lastMove = { t: lastTouch, l: view.l, p: view.p };
		} );
		stage.addEventListener( 'pointermove', function ( e ) {
			var at = pos( e );
			if ( ! ptrs[ e.pointerId ] ) {
				if ( e.pointerType === 'mouse' ) {
					var hv = hit( at[ 0 ], at[ 1 ], 14 ), hc = hv ? null : hitCluster( at[ 0 ], at[ 1 ], 16 );
					if ( hv !== hover || hc !== hoverCl ) {
						hover = hv;
						hoverCl = hc;
						stage.style.cursor = hv || hc ? 'pointer' : '';
						request();
					}
				}
				return;
			}
			ptrs[ e.pointerId ] = at;
			var ids = Object.keys( ptrs ), now = performance.now();
			lastTouch = now;
			if ( ids.length === 1 && start.ptrs[ ids[ 0 ] ] ) {
				var dx = at[ 0 ] - start.ptrs[ ids[ 0 ] ][ 0 ], dy = at[ 1 ] - start.ptrs[ ids[ 0 ] ][ 1 ];
				if ( Math.abs( dx ) + Math.abs( dy ) > ( e.pointerType === 'touch' ? 10 : 4 ) ) {
					moved = true;
					stage.classList.add( 'is-dragging' );
				}
				if ( moved ) {
					var cosK = 1 - tA + tA * Math.max( 0.1, Math.cos( view.p ) );
					view.l = base.l = start.l - dx / ( Rk * cosK );
					view.p = base.p = clamp( start.p + dy / Rk, -1.2, 1.35 );
					var dt = Math.max( 1, now - lastMove.t );
					vel = { l: ( view.l - lastMove.l ) / dt * 16, p: ( view.p - lastMove.p ) / dt * 16 };
					lastMove = { t: now, l: view.l, p: view.p };
					request();
				}
			} else if ( ids.length === 2 && start.ptrs[ ids[ 0 ] ] && start.ptrs[ ids[ 1 ] ] ) {
				moved = true;
				var a0 = start.ptrs[ ids[ 0 ] ], b0 = start.ptrs[ ids[ 1 ] ], a1 = ptrs[ ids[ 0 ] ], b1 = ptrs[ ids[ 1 ] ];
				var f = Math.hypot( a1[ 0 ] - b1[ 0 ], a1[ 1 ] - b1[ 1 ] ) / Math.max( 1, Math.hypot( a0[ 0 ] - b0[ 0 ], a0[ 1 ] - b0[ 1 ] ) );
				zoomAt( clamp( start.k * f, kMin, kMax ) );
				vel = { l: 0, p: 0 };
				request();
			}
		} );
		function up( e ) {
			if ( ! ptrs[ e.pointerId ] ) {
				return;
			}
			var at = ptrs[ e.pointerId ];
			delete ptrs[ e.pointerId ];
			stage.classList.remove( 'is-dragging' );
			start = { ptrs: JSON.parse( JSON.stringify( ptrs ) ), l: view.l, p: view.p, k: view.k };
			if ( Object.keys( ptrs ).length ) {
				return;
			}
			drag = false;
			lastTouch = performance.now();
			if ( moved ) {
				if ( ! reduce && performance.now() - lastMove.t < 80 && Math.abs( vel.l ) + Math.abs( vel.p ) > 0.002 ) {
					inertia = vel;
				}
				driftFrom = performance.now();
				request();
				return;
			}
			if ( e.type === 'pointercancel' ) {
				return;
			}
			var p = hit( at[ 0 ], at[ 1 ], e.pointerType === 'touch' ? 24 : 16 ), g = p ? null : hitCluster( at[ 0 ], at[ 1 ], e.pointerType === 'touch' ? 26 : 18 );
			if ( g ) {
				closeCard();
				openCluster( g );
			} else if ( p ) {
				pick( p, false, false );
				flashRow( p );
			} else {
				closeCard();
			}
		}
		stage.addEventListener( 'pointerup', up );
		stage.addEventListener( 'pointercancel', up );
		stage.addEventListener( 'dblclick', function () {
			flyTo( view.p, view.l, view.k * 1.6, 400 );
		} );

		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( layout ).observe( stage );
		} else {
			window.addEventListener( 'resize', layout );
		}
		// Customize changes the colours without reloading the page: keep up with it.
		var poll = setInterval( function () {
			if ( ! box.isConnected ) {
				clearInterval( poll );
				return;
			}
			if ( inView && readColours() ) {
				request();
			}
		}, 800 );

		if ( streetBtn ) {
			streetBtn.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				var p = pins[ 0 ];
				if ( ! p ) {
					return;
				}
				if ( tA > 0.5 ) {
					fit( 1600 );
					return;
				}
				var ks = kForZoom( Math.min( TILES.max || 19, ZS ), p.lat * D2R );
				streetBtn.classList.add( 'is-busy' );
				preloadStreets( p.lat * D2R, p.lng * D2R, function () {
					streetBtn.classList.remove( 'is-busy' );
					flyTo( p.lat * D2R + H * 0.1 / ( R0 * ks ), p.lng * D2R, ks, 2600 );
				} );
			} );
		}
		if ( mini ) {
			box.lamtdpGoTo = function ( np, fp, url, area ) {
				var same = box.getAttribute( 'data-area' ) === area;
				sr.innerHTML = '';
				pins = [ np, fp ].filter( Boolean ).map( function ( q ) {
					var c = {};
					[ 'id', 'lat', 'lng', 'city', 'venue', 'date', 'iso', 'status', 'fest', 'country', 'cc', 'url' ].forEach( function ( k ) {
						c[ k ] = q[ k ];
					} );
					c.v = unit( c.lat, c.lng );
					c.on = true;
					c.inArea = true;
					c.grow = 1;
					return c;
				} );
				picked = pins[ 0 ];
				fromDone = false;
				if ( same ) {
					pins.forEach( function ( q ) {
						var cc = q.cc || [ '', '' ];
						q.inArea = ! /^[A-Z]{2}$/.test( area ) || cc[ 0 ] === area;
					} );
					glide = true;
					route();
					light();
					prog = 0;
					fit( 0 );
					drawOn( 250, 1700 );
					return;
				}
				// Another country: draw it underneath, then fade the old map away.
				var shot = document.createElement( 'canvas' );
				shot.width = canvas.width;
				shot.height = canvas.height;
				shot.className = 'lamtdp-map__canvas lamtdp-map__shot';
				shot.getContext( '2d' ).drawImage( canvas, 0, 0 );
				stage.appendChild( shot );
				var load = worldCache[ url ] = worldCache[ url ] || fetch( url ).then( function ( r ) {
					return r.json();
				} );
				load.then( function ( data ) {
					box.setAttribute( 'data-area', area );
					box.setAttribute( 'data-world', url );
					quiet = true;
					world( data );
					requestAnimationFrame( function () {
						shot.classList.add( 'is-out' );
						setTimeout( function () {
							if ( shot.parentNode ) {
								shot.parentNode.removeChild( shot );
							}
						}, 700 );
					} );
				} ).catch( function () {
					if ( shot.parentNode ) {
						shot.parentNode.removeChild( shot );
					}
				} );
			};
		}

		readColours();
		layout();
		sync( true );
		fit( 0 );
		var url = box.getAttribute( 'data-world' );
		( worldCache[ url ] = worldCache[ url ] || fetch( url ).then( function ( r ) {
			return r.json();
		} ) ).then( world ).catch( function () {
			prog = arcs.length;
			pins.forEach( function ( p ) {
				p.grow = 1;
			} );
			request();
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-lamtdp-map]' ).forEach( function ( m ) {
			if ( ! m.lamtdpMap ) {
				m.lamtdpMap = true;
				init( m );
			}
		} );
	}
	window.lamtdpMapBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
