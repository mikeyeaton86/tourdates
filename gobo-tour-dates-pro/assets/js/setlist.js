/**
 * Gobo Pro: set list voting.
 *
 * @package GoboTourDatesPro
 */
( function () {
	'use strict';
	var C = window.GOBOTDP_SETLIST || { rest: '', i18n: {} };
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	function t( k ) {
		return C.i18n[ k ] || k;
	}
	function votesText( n ) {
		var f = C.i18n.votes || [ '%d vote', '%d votes' ];
		f = f.singular ? ( 1 === n ? f.singular : f.plural ) : ( 1 === n ? f[ 0 ] : f[ 1 ] );
		return f.replace( '%d', n.toLocaleString() );
	}
	function store( id, picks ) {
		try {
			var all = JSON.parse( localStorage.getItem( 'gobotdp_sv' ) || '{}' ) || {};
			if ( picks ) {
				all[ id ] = picks;
				localStorage.setItem( 'gobotdp_sv', JSON.stringify( all ) );
			}
			return all[ id ];
		} catch ( e ) {
			return null;
		}
	}

	function init( box ) {
		var id = box.getAttribute( 'data-show' ), max = +box.getAttribute( 'data-picks' ) || 3;
		var form = box.querySelector( 'form' ), btn = form.querySelector( '[type="submit"]' ), count = box.querySelector( '[data-count]' ), msg = box.querySelector( '[data-msg]' ), list = box.querySelector( '[data-results-list]' );
		var boxes = [].slice.call( form.querySelectorAll( 'input[type="checkbox"]' ) ), order = [];

		function sync() {
			boxes.forEach( function ( b ) {
				var n = order.indexOf( b.value );
				b.checked = n > -1;
				b.parentNode.classList.toggle( 'is-on', n > -1 );
				b.parentNode.setAttribute( 'data-n', n > -1 ? n + 1 : '' );
			} );
			count.textContent = t( 'count' ).replace( '%1$d', order.length ).replace( '%2$d', max );
			box.classList.toggle( 'is-full', order.length >= max );
			btn.disabled = ! order.length;
		}
		boxes.forEach( function ( b ) {
			b.addEventListener( 'change', function () {
				var n = order.indexOf( b.value );
				if ( n > -1 ) {
					order.splice( n, 1 );
				} else {
					if ( order.length >= max ) {
						// Swap out the oldest pick so a fan never hits a dead end.
						order.shift();
						msg.textContent = t( 'full' );
					}
					order.push( b.value );
				}
				sync();
			} );
		} );

		// Results: the form folds away and the bars rise in its place.
		function show( res, picks, animate ) {
			if ( ! res || ! res.list ) {
				msg.textContent = t( 'hidden' );
				boxes.forEach( function ( b ) {
					b.disabled = true;
				} );
				btn.disabled = true;
				return;
			}
			var top = res.list.length ? Math.max( 1, res.list[ 0 ].votes ) : 1;
			list.innerHTML = '';
			// The top eight, plus the fan's own picks wherever they placed.
			res.list.filter( function ( s, i ) {
				return i < 8 || ( picks && picks.indexOf( s.key ) > -1 );
			} ).forEach( function ( s, i ) {
				var li = document.createElement( 'li' ), mine = picks && picks.indexOf( s.key ) > -1;
				li.className = mine ? 'is-mine' : '';
				li.style.setProperty( '--i', i );
				li.style.setProperty( '--w', ( 100 * s.votes / top ).toFixed( 1 ) + '%' );
				li.innerHTML = '<span class="gobotdp-sv__fill" aria-hidden="true"></span><b></b><em></em><strong></strong>';
				li.querySelector( 'b' ).textContent = s.name;
				li.querySelector( 'em' ).textContent = votesText( s.votes );
				li.querySelector( 'strong' ).textContent = s.pct + '%';
				list.appendChild( li );
			} );
			var head = document.createElement( 'p' );
			head.className = 'gobotdp-sv__done';
			head.textContent = t( 'thanks' );
			list.insertBefore( head, list.firstChild );
			if ( ! animate || reduce || ! form.animate ) {
				form.hidden = true;
				list.hidden = false;
				box.classList.add( 'is-voted', 'is-in' );
				return;
			}
			var h = form.offsetHeight;
			list.hidden = false;
			var h2 = list.offsetHeight;
			list.hidden = true;
			form.style.overflow = 'hidden';
			form.animate( [ { height: h + 'px', opacity: 1 }, { height: Math.min( h, h2 ) + 'px', opacity: 0 } ], { duration: 380, easing: 'cubic-bezier(.4,0,.2,1)' } ).onfinish = function () {
				form.hidden = true;
				list.hidden = false;
				box.classList.add( 'is-voted' );
				list.animate( [ { height: Math.min( h, h2 ) + 'px' }, { height: h2 + 'px' } ], { duration: 520, easing: 'cubic-bezier(.22,1,.36,1)' } );
				requestAnimationFrame( function () {
					box.classList.add( 'is-in' );
				} );
			};
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! order.length ) {
				return;
			}
			btn.disabled = true;
			box.classList.add( 'is-busy' );
			fetch( C.rest + 'setlist', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { show: +id, songs: order } ),
			} ).then( function ( r ) {
				return r.json().then( function ( j ) {
					return { ok: r.ok, j: j };
				} );
			} ).then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( ( res.j && res.j.message ) || t( 'failed' ) );
				}
				store( id, res.j.picks );
				show( res.j.results, res.j.picks, true );
			} ).catch( function ( err ) {
				msg.textContent = err.message || t( 'failed' );
				btn.disabled = false;
			} ).then( function () {
				box.classList.remove( 'is-busy' );
			} );
		} );

		sync();
		var had = store( id );
		if ( had && had.length ) {
			var r = box.getAttribute( 'data-results' );
			show( r ? JSON.parse( r ) : null, had, false );
		}
	}

	function boot() {
		document.querySelectorAll( '[data-gobotdp-setlist]' ).forEach( function ( b ) {
			if ( ! b.gobotdpOn ) {
				b.gobotdpOn = true;
				init( b );
			}
		} );
	}
	window.gobotdpSetlistBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
