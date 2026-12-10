/**
 * Gobo Tour Dates Pro: giveaways. Countdown, entry form, confetti and the share link
 * that earns extra entries.
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Gobo Lite plays these in as they come into view).
	( window.gobotdPlayInMore = window.gobotdPlayInMore || [] ).push( [ '.gobotdp-gv__head, .gobotdp-gv__card', { step: 90 } ] );

	var C = window.GOBOTDP_GIVE || { rest: '', i18n: {} }, L = C.i18n || {};
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var KEY = 'gobotdp_give';

	function store( id, ref ) {
		var all = {};
		try {
			all = JSON.parse( localStorage.getItem( KEY ) || '{}' ) || {};
			if ( id ) {
				all[ id ] = ref || 1;
				localStorage.setItem( KEY, JSON.stringify( all ) );
			}
		} catch ( e ) {}
		return all;
	}
	function refFromUrl() {
		var m = /[?&]gw=([a-z0-9]{4,12})/i.exec( location.search );
		return m ? m[ 1 ].toLowerCase() : '';
	}
	function fmt( s, n ) {
		return String( s || '%d' ).replace( '%d', n );
	}

	function tick() {
		var now = Date.now() / 1000;
		document.querySelectorAll( '.gobotdp-gv__card[data-ends] [data-clock]' ).forEach( function ( el ) {
			var left = Math.max( 0, parseInt( el.closest( '[data-ends]' ).getAttribute( 'data-ends' ), 10 ) - now );
			if ( ! left ) {
				el.textContent = L.closed || 'Closed';
				return;
			}
			var d = Math.floor( left / 86400 ), h = Math.floor( left % 86400 / 3600 ), m = Math.floor( left % 3600 / 60 ), s = Math.floor( left % 60 );
			var parts = d ? [ fmt( L.d, d ), fmt( L.h, h ), fmt( L.m, m ) ] : [ fmt( L.h, h ), fmt( L.m, m ), fmt( L.s, s ) ];
			el.textContent = parts.join( ' ' );
			el.classList.toggle( 'is-soon', left < 86400 );
		} );
	}

	// A short burst of confetti in the list's gradient colours, from the button.
	function confetti( from ) {
		if ( reduce || ! from ) {
			return;
		}
		var cs = getComputedStyle( from ), cols = [ '--gobotd-grad1', '--gobotd-grad2', '--gobotd-grad3', '--gobotd-grad4', '--gobotd-accent' ].map( function ( v ) {
			return cs.getPropertyValue( v ).trim();
		} ).filter( Boolean );
		cols = cols.length ? cols : [ '#ff5fa2', '#7c5cff', '#28d7ff', '#ffd23f' ];
		var r = from.getBoundingClientRect(), cv = document.createElement( 'canvas' ), dpr = Math.min( 2, window.devicePixelRatio || 1 );
		cv.className = 'gobotdp-gv__confetti';
		cv.width = innerWidth * dpr;
		cv.height = innerHeight * dpr;
		document.body.appendChild( cv );
		var ctx = cv.getContext( '2d' ), bits = [], t0 = performance.now();
		ctx.scale( dpr, dpr );
		for ( var i = 0; i < 90; i++ ) {
			var a = -Math.PI / 2 + ( Math.random() - 0.5 ) * 2.2, v = 7 + Math.random() * 9;
			bits.push( { x: r.left + r.width / 2, y: r.top + r.height / 2, vx: Math.cos( a ) * v, vy: Math.sin( a ) * v, w: 5 + Math.random() * 6, h: 3 + Math.random() * 5, r: Math.random() * 6, vr: ( Math.random() - 0.5 ) * 0.4, c: cols[ i % cols.length ] } );
		}
		var step = function ( now ) {
			var t = ( now - t0 ) / 1000;
			ctx.clearRect( 0, 0, innerWidth, innerHeight );
			bits.forEach( function ( b ) {
				b.vy += 0.32;
				b.vx *= 0.985;
				b.x += b.vx;
				b.y += b.vy;
				b.r += b.vr;
				ctx.save();
				ctx.globalAlpha = Math.max( 0, 1 - t / 1.8 );
				ctx.translate( b.x, b.y );
				ctx.rotate( b.r );
				ctx.fillStyle = b.c;
				ctx.fillRect( -b.w / 2, -b.h / 2, b.w, b.h * Math.abs( Math.cos( b.r * 2 ) ) + 1 );
				ctx.restore();
			} );
			if ( t < 1.9 ) {
				requestAnimationFrame( step );
			} else {
				cv.remove();
			}
		};
		requestAnimationFrame( step );
	}

	function done( card, state, ref ) {
		var form = card.querySelector( '[data-form]' ), box = card.querySelector( '.gobotdp-gv__done' ), btn = card.querySelector( '[data-enter]' );
		if ( form ) {
			form.hidden = true;
		}
		if ( btn ) {
			btn.hidden = true;
		}
		if ( ! box ) {
			return;
		}
		box.hidden = false;
		box.querySelector( '.gobotdp-gv__yay' ).innerHTML = '<b>' + ( 'already' === state ? '' : ( L.in || '' ) ) + '</b> ' + ( 'check' === state ? L.check : ( 'already' === state ? L.already : '' ) );
		var bonus = box.querySelector( '.gobotdp-gv__bonus' ), link = box.querySelector( '.gobotdp-gv__link input' );
		if ( bonus && link && ref && 'string' === typeof ref ) {
			bonus.textContent = L.share || '';
			var u = new URL( location.href );
			u.searchParams.set( 'gw', ref );
			u.hash = 'give-' + card.getAttribute( 'data-give' );
			link.value = u.toString();
		} else if ( bonus ) {
			bonus.parentNode.removeChild( bonus );
			var l = box.querySelector( '.gobotdp-gv__link' );
			if ( l ) {
				l.remove();
			}
		}
	}

	function boot() {
		var mine = store();
		document.querySelectorAll( '[data-gobotdp-give] .gobotdp-gv__card' ).forEach( function ( card ) {
			if ( card.gobotdpGv ) {
				return;
			}
			card.gobotdpGv = true;
			var id = card.getAttribute( 'data-give' );
			card.id = card.id || 'give-' + id;
			if ( mine[ id ] && card.classList.contains( 'is-open' ) ) {
				done( card, 'already', mine[ id ] );
			}
		} );
		tick();
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.gobotdp-gv [data-enter]' );
		if ( b ) {
			var card = b.closest( '.gobotdp-gv__card' ), form = card.querySelector( '[data-form]' ), open = form.hidden;
			form.hidden = ! open;
			b.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			card.classList.toggle( 'is-entering', open );
			if ( open ) {
				var f = form.querySelector( 'input[name=name]' );
				setTimeout( function () {
					f.focus( { preventScroll: true } );
				}, 60 );
			}
			return;
		}
		var t = e.target.closest( '.gobotdp-gv [data-terms]' );
		if ( t ) {
			var box = t.closest( 'form' ).querySelector( '.gobotdp-gv__terms' );
			box.hidden = ! box.hidden;
			return;
		}
		var c = e.target.closest( '.gobotdp-gv [data-copy]' );
		if ( c ) {
			var inp = c.parentNode.querySelector( 'input' ), url = inp.value;
			var ok = function () {
				c.textContent = L.copied || 'Copied';
				c.classList.add( 'is-done' );
			};
			if ( navigator.share && window.matchMedia( '(pointer: coarse)' ).matches ) {
				navigator.share( { url: url } ).catch( function () {} );
			} else if ( navigator.clipboard ) {
				navigator.clipboard.writeText( url ).then( ok, function () {
					inp.select();
				} );
			} else {
				inp.select();
			}
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest( '.gobotdp-gv [data-form]' );
		if ( ! form ) {
			return;
		}
		e.preventDefault();
		var card = form.closest( '.gobotdp-gv__card' ), msg = form.querySelector( '.gobotdp-gv__msg' ), go = form.querySelector( '.gobotdp-gv__go' );
		if ( ! form.checkValidity() ) {
			form.reportValidity();
			return;
		}
		var body = {};
		new FormData( form ).forEach( function ( v, k ) {
			body[ k ] = v;
		} );
		body.ref = refFromUrl();
		go.disabled = true;
		go.classList.add( 'is-busy' );
		msg.textContent = '';
		var call = window.gobotdpPreviewRest ? window.gobotdpPreviewRest( 'give/' + card.getAttribute( 'data-give' ), body ) : fetch( C.rest + 'give/' + card.getAttribute( 'data-give' ), {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( body ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw j;
				}
				return j;
			} );
		} );
		call.then( function ( j ) {
			store( card.getAttribute( 'data-give' ), j.ref );
			var n = card.querySelector( '[data-count]' );
			if ( n && j.count ) {
				n.textContent = Number( j.count ).toLocaleString();
				n.classList.add( 'is-bump' );
			}
			confetti( go );
			done( card, j.state, j.ref );
		} ).catch( function ( err ) {
			msg.textContent = err && err.message ? err.message : L.failed;
		} ).then( function () {
			go.disabled = false;
			go.classList.remove( 'is-busy' );
		} );
	} );

	window.gobotdpGiveBoot = boot;
	setInterval( tick, 1000 );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
