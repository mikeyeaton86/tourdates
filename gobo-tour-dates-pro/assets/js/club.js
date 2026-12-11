/**
 * Gobo Pro: super-fan tiers and the fan pass.
 *
 * @package GoboTourDatesPro
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Gobo Lite plays these in as they come into view).
	( window.gobotdPlayInMore = window.gobotdPlayInMore || [] ).push( [ '.gobotdp-club__intro, .gobotdp-club__ladder > li, .gobotdp-club__cta', { step: 70 } ] );
	var C = window.GOBOTDP_CLUB || { rest: '', i18n: {}, earn: [] };
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var boxes = [], last = null;
	function t( k ) {
		return C.i18n[ k ] || k;
	}
	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( null !== text && undefined !== text ) {
			e.textContent = text;
		}
		return e;
	}
	function countUp( node, from, to ) {
		if ( reduce || from === to ) {
			node.textContent = to.toLocaleString();
			return;
		}
		var ts = performance.now();
		( function step( now ) {
			var k = Math.min( 1, ( now - ts ) / 900 );
			node.textContent = Math.round( from + ( to - from ) * ( 1 - Math.pow( 1 - k, 3 ) ) ).toLocaleString();
			if ( k < 1 ) {
				requestAnimationFrame( step );
			}
		} )( ts );
	}

	// The signed-in card: tier, points, progress to the next tier, perks, code.
	function draw( box, d, prev ) {
		var tiers = JSON.parse( box.getAttribute( 'data-tiers' ) || '[]' );
		var wrap = box.querySelector( '[data-in]' ), out = box.querySelector( '[data-out]' );
		wrap.innerHTML = '';
		box.style.setProperty( '--lvl', d.level );
		box.setAttribute( 'data-level', d.level );

		var card = el( 'div', 'gobotdp-club__card' );
		var top = el( 'div', 'gobotdp-club__top' );
		var who = el( 'div', 'gobotdp-club__who' );
		who.appendChild( el( 'p', 'gobotdp-club__kick', out.querySelector( '.gobotdp-club__kick' ).textContent ) );
		who.appendChild( el( 'h2', 'gobotdp-club__tier', d.tier ) );
		var pts = el( 'p', 'gobotdp-club__pts' );
		var num = el( 'b', '', '' );
		pts.appendChild( num );
		pts.appendChild( document.createTextNode( ' ' + t( 'pts' ) ) );
		top.appendChild( who );
		top.appendChild( pts );
		card.appendChild( top );

		var prog = el( 'div', 'gobotdp-club__prog' );
		var bar = el( 'div', 'gobotdp-club__track' );
		var fill = el( 'span', 'gobotdp-club__fill' );
		bar.appendChild( fill );
		prog.appendChild( bar );
		prog.appendChild( el( 'p', 'gobotdp-club__need', d.next ? t( 'need' ).replace( '%1$d', d.need ).replace( '%2$s', d.next ) : t( 'top' ) ) );
		card.appendChild( prog );

		var lad = el( 'ol', 'gobotdp-club__steps' );
		tiers.forEach( function ( tr, i ) {
			var li = el( 'li', i < d.level ? 'is-done' : ( i === d.level ? 'is-here' : '' ) );
			li.appendChild( el( 'span', 'gobotdp-club__dot' ) );
			li.appendChild( el( 'b', '', tr[ 0 ] ) );
			lad.appendChild( li );
		} );
		card.appendChild( lad );
		wrap.appendChild( card );

		var side = el( 'div', 'gobotdp-club__side' );
		if ( d.perks.length ) {
			side.appendChild( el( 'h3', 'gobotdp-club__h3', t( 'perks' ) ) );
			var ul = el( 'ul', 'gobotdp-club__perks' );
			d.perks.forEach( function ( p, i ) {
				var li = el( 'li', '', p );
				li.style.setProperty( '--i', i );
				ul.appendChild( li );
			} );
			side.appendChild( ul );
		}
		if ( d.code ) {
			var code = el( 'div', 'gobotdp-club__code' );
			code.appendChild( el( 'span', '', t( 'code' ) ) );
			code.appendChild( el( 'b', '', d.code ) );
			var cp = el( 'button', 'gobotdp-club__copy', t( 'copy' ) );
			cp.type = 'button';
			cp.addEventListener( 'click', function () {
				( navigator.clipboard ? navigator.clipboard.writeText( d.code ) : Promise.reject() ).then( function () {
					cp.textContent = t( 'copied' );
					setTimeout( function () {
						cp.textContent = t( 'copy' );
					}, 1600 );
				} ).catch( function () {} );
			} );
			code.appendChild( cp );
			side.appendChild( code );
		}
		if ( C.earn.length ) {
			var how = el( 'details', 'gobotdp-club__how' );
			how.appendChild( el( 'summary', '', t( 'earn' ) ) );
			var hl = el( 'ul' );
			C.earn.forEach( function ( e ) {
				var li = el( 'li' );
				li.appendChild( el( 'span', '', e[ 0 ] ) );
				li.appendChild( el( 'b', '', '+' + e[ 1 ] ) );
				hl.appendChild( li );
			} );
			how.appendChild( hl );
			side.appendChild( how );
		}
		if ( window.GOBOTDP_ME && window.GOBOTDP_ME.page && ! box.querySelector( '.gobotdp-club__me' ) ) {
			var me = el( 'a', 'gobotd-btn gobotd-btn--line gobotdp-club__me', ( window.GOBOTDP_ME.i18n || {} ).me || 'My profile' );
			me.href = window.GOBOTDP_ME.page;
			side.appendChild( me );
		}
		wrap.appendChild( side );

		out.hidden = true;
		wrap.hidden = false;
		box.classList.add( 'is-member' );
		var from = prev && prev.level === d.level ? prev.pct : 0;
		fill.style.width = from + '%';
		countUp( num, prev ? prev.points : 0, d.points );
		requestAnimationFrame( function () {
			requestAnimationFrame( function () {
				fill.style.width = Math.max( 3, d.pct ) + '%';
			} );
		} );
	}

	// A little "+10 points" pill when a fan earns something anywhere on the page.
	function pop( d ) {
		var gain = d.gain || 0, up = d.level > d.was;
		if ( gain <= 0 ) {
			return;
		}
		document.querySelectorAll( '.gobotdp-club-pop' ).forEach( function ( o ) {
			o.remove();
		} );
		var p = el( 'div', 'gobotdp-club-pop' + ( up ? ' is-up' : '' ) );
		p.setAttribute( 'role', 'status' );
		// The pill lives on <body>, outside the list, so borrow the list's colours.
		var src = document.querySelector( '.gobotdp-club, .gobotd-list, .gobotd' );
		if ( src ) {
			var cs = getComputedStyle( src );
			[ '--gobotd-bg', '--gobotd-text', '--gobotd-line', '--gobotd-grad', '--gobotd-accent', '--gobotd-font-body' ].forEach( function ( v ) {
				var val = cs.getPropertyValue( v );
				if ( val ) {
					p.style.setProperty( v, val.trim() );
				}
			} );
		}
		p.appendChild( el( 'b', '', t( 'plus' ).replace( '%d', gain ) ) );
		p.appendChild( el( 'span', '', up ? t( 'up' ) + ' ' + d.tier : d.tier ) );
		document.body.appendChild( p );
		setTimeout( function () {
			p.classList.add( 'is-out' );
			setTimeout( function () {
				p.remove();
			}, 400 );
		}, 2600 );
	}

	function update( d ) {
		if ( d && false === d.in && last ) {
			// Signed out on this device: back to the join card.
			last = null;
			boxes.forEach( function ( b ) {
				b.querySelector( '[data-in]' ).hidden = true;
				b.querySelector( '[data-out]' ).hidden = false;
				b.classList.remove( 'is-member' );
			} );
			return;
		}
		if ( ! d || ! d.in ) {
			return;
		}
		var prev = last;
		last = d;
		boxes.forEach( function ( b ) {
			draw( b, d, prev );
		} );
		if ( undefined !== d.gain ) {
			pop( d );
		}
	}

	// Points earned elsewhere (I'm going, votes, I was there) come back on those replies.
	if ( window.fetch && C.rest ) {
		var real = window.fetch;
		window.fetch = function ( url ) {
			var p = real.apply( this, arguments );
			var u = typeof url === 'string' ? url : ( url && url.url ) || '';
			if ( /(?:^|[/:])(?:going|there)\/\d+|(?:^|[/:])(?:vote|setlist)(?:$|\?)/.test( u ) ) {
				p.then( function ( r ) {
					( r.clone ? r.clone() : r ).json().then( function ( j ) {
						if ( j && j.club ) {
							update( j.club );
						}
					} ).catch( function () {} );
				} ).catch( function () {} );
			}
			return p;
		};
	}

	function init( box ) {
		boxes.push( box );
		var join = box.querySelector( '[data-join]' );
		if ( join ) {
			join.addEventListener( 'click', function ( e ) {
				var f = document.getElementById( 'gobotdp-alerts' );
				if ( ! f ) {
					return;
				}
				e.preventDefault();
				f.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'center' } );
				setTimeout( function () {
					var i = f.querySelector( 'input[type="email"]' );
					if ( i ) {
						i.focus( { preventScroll: true } );
					}
				}, reduce ? 0 : 500 );
			} );
		}
		var lf = box.querySelector( '[data-link]' ), lm = box.querySelector( '[data-link-msg]' );
		if ( lf ) {
			lf.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var b = lf.querySelector( 'button' );
				b.disabled = true;
				fetch( C.rest + 'pass', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( { email: lf.elements.email.value } ),
				} ).then( function ( r ) {
					return r.json().then( function ( j ) {
						lm.textContent = r.ok ? t( 'sent' ) : ( j.message || t( 'failed' ) );
					} );
				} ).catch( function () {
					lm.textContent = t( 'failed' );
				} ).then( function () {
					b.disabled = false;
				} );
			} );
		}
	}

	function boot() {
		var found = false;
		document.querySelectorAll( '[data-gobotdp-club]' ).forEach( function ( b ) {
			if ( ! b.gobotdpOn ) {
				b.gobotdpOn = true;
				init( b );
				found = true;
			}
		} );
		if ( found && C.rest ) {
			fetch( C.rest + 'pass', { credentials: 'same-origin' } ).then( function ( r ) {
				return r.json();
			} ).then( update ).catch( function () {} );
		}
	}
	window.gobotdpClubBoot = boot;
	window.gobotdpClubUpdate = update;
	window.gobotdpClubRefresh = function () {
		if ( C.rest ) {
			fetch( C.rest + 'pass', { credentials: 'same-origin' } ).then( function ( r ) {
				return r.json();
			} ).then( update ).catch( function () {} );
		}
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
