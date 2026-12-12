/**
 * Gobo Pro tour alerts: the sign-up box.
 *
 * @package GoboTourDatesPro
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Gobo Lite plays these in as they come into view).
	( window.gobotdPlayInMore = window.gobotdPlayInMore || [] ).push( [ '.gobotdp-alerts', { step: 80 } ] );

	var C = window.GOBOTDP_ALERTS || { rest: '', i18n: {} };
	function t( k ) {
		return C.i18n[ k ] || k;
	}

	function init( form ) {
		var msg = form.querySelector( '[data-gobotdp-msg]' ), btn = form.querySelector( '[type="submit"]' );
		var ok = form.querySelector( '.gobotdp-alerts__ok' );
		function say( text, state ) {
			msg.textContent = text || '';
			form.classList.toggle( 'is-bad', state === 'bad' );
			form.classList.toggle( 'is-done', state === 'done' );
		}
		if ( msg.textContent.trim() ) {
			form.classList.add( 'is-done' );
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var email = form.elements.email.value.trim();
			if ( ! email || ! /.+@.+\..+/.test( email ) ) {
				say( t( 'email' ), 'bad' );
				form.elements.email.focus();
				return;
			}
			if ( ! form.elements.consent.checked ) {
				say( t( 'consent' ), 'bad' );
				ok.classList.remove( 'is-nudge' );
				void ok.offsetWidth;
				ok.classList.add( 'is-nudge' );
				return;
			}
			btn.disabled = true;
			say( t( 'sending' ) );
			fetch( C.rest + ( form.getAttribute( 'data-endpoint' ) || 'alerts' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					email: email,
					city: form.elements.city ? form.elements.city.value.trim() : '',
					show: Number( form.getAttribute( 'data-show' ) ) || 0,
					consent: 1,
					website: form.elements.website.value,
				} ),
			} )
				.then( function ( r ) {
					return r.json().then( function ( j ) {
						return { ok: r.ok, j: j };
					} );
				} )
				.then( function ( res ) {
					if ( ! res.ok ) {
						say( ( res.j && res.j.message ) || t( 'failed' ), 'bad' );
						return;
					}
					var st = res.j && res.j.state;
					var own = JSON.parse( form.getAttribute( 'data-msgs' ) || '{}' );
					say( own[ st ] || ( st === 'watching' ? t( 'watching' ) : st === 'already' ? t( 'already' ) : t( 'check' ) ), 'done' );
					form.classList.add( 'is-sent' );
				} )
				.catch( function () {
					say( t( 'failed' ), 'bad' );
				} )
				.then( function () {
					btn.disabled = false;
				} );
		} );
	}

	/* ------------------------------------------------------------ pop-up */

	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	function openPop( dlg, from ) {
		if ( ! dlg || dlg.open ) {
			return;
		}
		dlg.gobotdpFrom = from || document.activeElement;
		if ( dlg.showModal ) {
			dlg.showModal();
		} else {
			dlg.setAttribute( 'open', '' );
		}
		document.documentElement.classList.add( 'gobotdp-pop-lock' );
		requestAnimationFrame( function () {
			dlg.classList.add( 'is-in' );
		} );
		var first = dlg.querySelector( 'input[type="email"]' );
		if ( first && ! dlg.querySelector( '.gobotdp-alerts.is-sent' ) ) {
			setTimeout( function () {
				first.focus( { preventScroll: true } );
			}, reduce ? 0 : 260 );
		}
	}
	function closePop( dlg ) {
		if ( ! dlg || ! dlg.open || dlg.classList.contains( 'is-out' ) ) {
			return;
		}
		dlg.classList.remove( 'is-in' );
		dlg.classList.add( 'is-out' );
		setTimeout( function () {
			dlg.classList.remove( 'is-out' );
			if ( dlg.close ) {
				dlg.close();
			} else {
				dlg.removeAttribute( 'open' );
			}
			document.documentElement.classList.remove( 'gobotdp-pop-lock' );
			if ( dlg.gobotdpFrom && dlg.gobotdpFrom.focus ) {
				dlg.gobotdpFrom.focus( { preventScroll: true } );
			}
		}, reduce ? 0 : 280 );
	}
	function initPop( wrap ) {
		var dlg = wrap.querySelector( '.gobotdp-alerts-dlg' );
		wrap.querySelectorAll( '[data-gobotdp-alerts-open]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				openPop( dlg, b );
			} );
		} );
		dlg.addEventListener( 'click', function ( e ) {
			// A tap on the dimmed backdrop (outside the panel) or the close button closes it.
			if ( e.target === dlg || e.target.closest( '[data-gobotdp-alerts-close]' ) ) {
				closePop( dlg );
			}
		} );
		dlg.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
			closePop( dlg );
		} );
		// Back from the confirm email link: show the result in the pop-up.
		if ( dlg.querySelector( '[data-gobotdp-msg]' ).textContent.trim() ) {
			openPop( dlg );
		}
	}

	function boot() {
		document.querySelectorAll( '[data-gobotdp-alerts]' ).forEach( function ( f ) {
			if ( ! f.gobotdp ) {
				f.gobotdp = true;
				init( f );
			}
		} );
		document.querySelectorAll( '.gobotdp-alerts-wrap.is-pop' ).forEach( function ( w ) {
			if ( ! w.gobotdp ) {
				w.gobotdp = true;
				initPop( w );
			}
		} );
	}
	// Menu links to #gobo-alerts (or #gobotdp-alerts) open the first pop-up on the page.
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( 'a[href$="#gobo-alerts"], a[href$="#gobotdp-alerts"]' );
		var dlg = document.querySelector( '.gobotdp-alerts-dlg' );
		if ( ! a || ! dlg ) {
			return;
		}
		e.preventDefault();
		openPop( dlg, a );
	} );
	if ( /^#gobo-?(tdp-)?alerts$/.test( location.hash ) ) {
		window.addEventListener( 'load', function () {
			openPop( document.querySelector( '.gobotdp-alerts-dlg' ) );
		} );
	}
	window.gobotdpAlertsBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
