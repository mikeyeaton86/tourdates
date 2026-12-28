/**
 * Laminate Pro: Bring us to your city.
 *
 * @package LaminateTourDatesPro
 */
( function () {
	'use strict';
	var C = window.LAMTDP_VOTES || { rest: '', i18n: {} };
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	function t( k ) {
		return C.i18n[ k ] || k;
	}
	function votesText( n ) {
		var f = C.i18n.votes || [ '%d vote', '%d votes' ];
		f = f.singular ? ( 1 === n ? f.singular : f.plural ) : ( 1 === n ? f[ 0 ] : f[ 1 ] );
		return f.replace( '%d', n.toLocaleString() );
	}
	var mine = {};
	try {
		mine = JSON.parse( localStorage.getItem( 'lamtdp_votes' ) || '{}' ) || {};
	} catch ( e ) {}
	function remember( key ) {
		mine[ key ] = Date.now();
		try {
			localStorage.setItem( 'lamtdp_votes', JSON.stringify( mine ) );
		} catch ( e ) {}
	}
	function fresh( key ) {
		return mine[ key ] && Date.now() - mine[ key ] < 864e5;
	}

	function init( box ) {
		var form = box.querySelector( 'form' ), input = form.elements.city, btn = form.querySelector( '[type="submit"]' ), msg = box.querySelector( '[data-msg]' ), board = box.querySelector( '[data-board]' );
		function mark() {
			board.querySelectorAll( 'li' ).forEach( function ( li ) {
				var on = fresh( li.getAttribute( 'data-key' ) ), b = li.querySelector( 'button' );
				li.classList.toggle( 'is-mine', !! on );
				b.disabled = !! on;
				b.textContent = on ? '✓' : '+1';
			} );
		}
		var shown = +board.getAttribute( 'data-shown' ) || 30, moreBtn = box.querySelector( '[data-more]' );
		function moreLabel() {
			if ( ! moreBtn ) {
				return;
			}
			var extra = board.querySelectorAll( 'li.is-more' ).length;
			moreBtn.parentNode.hidden = ! extra;
			moreBtn.textContent = box.classList.contains( 'is-all' ) ? moreBtn.getAttribute( 'data-less' ) : moreBtn.getAttribute( 'data-label' ).replace( '%d', extra );
		}
		if ( moreBtn ) {
			moreBtn.addEventListener( 'click', function () {
				var open = ! box.classList.contains( 'is-all' );
				box.classList.toggle( 'is-all', open );
				if ( open ) {
					board.querySelectorAll( 'li.is-more' ).forEach( function ( li, k ) {
						li.style.setProperty( '--k', Math.min( k, 30 ) );
						li.classList.remove( 'is-rise' );
						void li.offsetWidth;
						li.classList.add( 'is-rise' );
					} );
				} else {
					board.scrollIntoView( { block: 'start', behavior: reduce ? 'auto' : 'smooth' } );
				}
				moreLabel();
			} );
		}
		function row( c, i, max ) {
			var li = document.createElement( 'li' );
			li.setAttribute( 'data-key', c.key );
			li.setAttribute( 'data-votes', c.votes );
			li.style.setProperty( '--i', i );
			li.innerHTML = '<span class="lamtdp-votes__bar" aria-hidden="true"></span><b></b><em data-n></em><button type="button" class="lamtdp-votes__plus"></button>';
			li.querySelector( 'b' ).textContent = c.name;
			var b = li.querySelector( 'button' );
			b.setAttribute( 'data-name', c.name );
			b.setAttribute( 'aria-label', ( C.i18n.voteFor || 'Vote for %s' ).replace( '%s', c.name ) );
			b.textContent = '+1';
			return li;
		}
		// Redraw the board: rows glide to their new places, bars grow, counts tick up.
		function render( top, hot ) {
			var max = top.length ? Math.max( 1, top[ 0 ].votes ) : 1, before = {}, old = {};
			board.querySelectorAll( 'li' ).forEach( function ( li ) {
				before[ li.getAttribute( 'data-key' ) ] = li.getBoundingClientRect().top;
				old[ li.getAttribute( 'data-key' ) ] = li;
			} );
			var frag = document.createDocumentFragment();
			top.forEach( function ( c, i ) {
				var li = old[ c.key ] || row( c, i, max );
				var from = +li.getAttribute( 'data-votes' ) || 0;
				li.setAttribute( 'data-votes', c.votes );
				li.style.setProperty( '--w', ( 100 * c.votes / max ).toFixed( 1 ) + '%' );
				li.style.setProperty( '--i', i );
				var n = li.querySelector( '[data-n]' );
				if ( reduce || from === c.votes || ! old[ c.key ] ) {
					n.textContent = votesText( c.votes );
				} else {
					var ts = performance.now();
					( function step( now ) {
						var k = Math.min( 1, ( now - ts ) / 700 );
						n.textContent = votesText( Math.round( from + ( c.votes - from ) * ( 1 - Math.pow( 1 - k, 3 ) ) ) );
						if ( k < 1 ) {
							requestAnimationFrame( step );
						}
					} )( ts );
				}
				li.classList.toggle( 'is-new', ! old[ c.key ] );
				li.classList.toggle( 'is-more', i >= shown );
				frag.appendChild( li );
			} );
			board.innerHTML = '';
			board.appendChild( frag );
			board.setAttribute( 'data-max', max );
			if ( ! reduce ) {
				board.querySelectorAll( 'li' ).forEach( function ( li ) {
					var k = li.getAttribute( 'data-key' );
					if ( before[ k ] !== undefined && li.animate ) {
						var dy = before[ k ] - li.getBoundingClientRect().top;
						if ( Math.abs( dy ) > 1 ) {
							li.animate( [ { transform: 'translateY(' + dy + 'px)' }, { transform: 'none' } ], { duration: 600, easing: 'cubic-bezier(.22,1,.36,1)' } );
						}
					}
				} );
			}
			mark();
			moreLabel();
			var h = hot && board.querySelector( '[data-key="' + hot + '"]' );
			if ( h ) {
				h.classList.remove( 'is-hot' );
				void h.offsetWidth;
				h.classList.add( 'is-hot' );
			}
		}
		function say( html, bad ) {
			msg.innerHTML = html;
			box.classList.toggle( 'is-bad', !! bad );
		}
		function send( city ) {
			btn.disabled = true;
			return fetch( C.rest + 'vote', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { city: city } ),
			} ).then( function ( r ) {
				return r.json().then( function ( j ) {
					return { ok: r.ok, j: j };
				} );
			} ).then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( ( res.j && res.j.message ) || t( 'failed' ) );
				}
				remember( res.j.key );
				render( res.j.top || [], res.j.key );
				var safe = document.createElement( 'span' );
				safe.textContent = res.j.name;
				var html = t( res.j.again ? 'voted' : 'thanks' ).replace( '%s', safe.innerHTML );
				// Tie it to tour alerts when the sign-up box is on the page.
				if ( document.getElementById( 'lamtdp-alerts' ) ) {
					html += ' <button type="button" class="lamtdp-votes__alert">' + t( 'alert' ).replace( '%s', safe.innerHTML ) + '</button>';
				}
				say( html );
				var a = msg.querySelector( '.lamtdp-votes__alert' );
				if ( a ) {
					a.addEventListener( 'click', function () {
						var f = document.getElementById( 'lamtdp-alerts' );
						if ( f.elements && f.elements.city ) {
							f.elements.city.value = res.j.name;
						}
						f.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'center' } );
						setTimeout( function () {
							if ( f.elements && f.elements.email ) {
								f.elements.email.focus( { preventScroll: true } );
							}
						}, reduce ? 0 : 500 );
					} );
				}
			} ).catch( function ( e ) {
				say( '', true );
				msg.textContent = e.message || t( 'failed' );
			} ).then( function () {
				btn.disabled = false;
			} );
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var v = input.value.trim();
			if ( v.length < 2 ) {
				say( '', true );
				msg.textContent = t( 'city' );
				input.focus();
				return;
			}
			send( v ).then( function () {
				input.value = '';
			} );
		} );
		board.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.lamtdp-votes__plus' );
			if ( b && ! b.disabled ) {
				b.disabled = true;
				send( b.getAttribute( 'data-name' ) );
			}
		} );
		mark();
		// Bars grow in when the board comes into view.
		if ( 'IntersectionObserver' in window && ! reduce ) {
			var io = new IntersectionObserver( function ( en ) {
				if ( en[ 0 ].isIntersecting ) {
					box.classList.add( 'is-in' );
					io.disconnect();
				}
			}, { rootMargin: '0px 0px -20% 0px' } );
			io.observe( box );
		} else {
			box.classList.add( 'is-in' );
		}
	}
	function boot() {
		document.querySelectorAll( '[data-lamtdp-votes]' ).forEach( function ( b ) {
			if ( ! b.lamtdpOn ) {
				b.lamtdpOn = true;
				init( b );
			}
		} );
	}
	window.lamtdpVotesBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
