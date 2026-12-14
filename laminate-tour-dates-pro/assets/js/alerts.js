/**
 * Laminate Pro tour alerts: the sign-up box.
 *
 * @package LaminateTourDatesPro
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Laminate Lite plays these in as they come into view).
	( window.lamtdPlayInMore = window.lamtdPlayInMore || [] ).push( [ '.lamtdp-alerts', { step: 80 } ] );

	var C = window.LAMTDP_ALERTS || { rest: '', i18n: {} };
	function t( k ) {
		return C.i18n[ k ] || k;
	}

	function init( form ) {
		var msg = form.querySelector( '[data-lamtdp-msg]' ), btn = form.querySelector( '[type="submit"]' );
		var ok = form.querySelector( '.lamtdp-alerts__ok' );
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
		dlg.lamtdpFrom = from || document.activeElement;
		if ( dlg.showModal ) {
			dlg.showModal();
		} else {
			dlg.setAttribute( 'open', '' );
		}
		document.documentElement.classList.add( 'lamtdp-pop-lock' );
		requestAnimationFrame( function () {
			dlg.classList.add( 'is-in' );
		} );
		var first = dlg.querySelector( 'input[type="email"]' );
		if ( first && ! dlg.querySelector( '.lamtdp-alerts.is-sent' ) ) {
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
			document.documentElement.classList.remove( 'lamtdp-pop-lock' );
			if ( dlg.lamtdpFrom && dlg.lamtdpFrom.focus ) {
				dlg.lamtdpFrom.focus( { preventScroll: true } );
			}
		}, reduce ? 0 : 280 );
	}
	function initPop( wrap ) {
		var dlg = wrap.querySelector( '.lamtdp-alerts-dlg' );
		wrap.querySelectorAll( '[data-lamtdp-alerts-open]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				openPop( dlg, b );
			} );
		} );
		dlg.addEventListener( 'click', function ( e ) {
			// A tap on the dimmed backdrop (outside the panel) or the close button closes it.
			if ( e.target === dlg || e.target.closest( '[data-lamtdp-alerts-close]' ) ) {
				closePop( dlg );
			}
		} );
		dlg.addEventListener( 'cancel', function ( e ) {
			e.preventDefault();
			closePop( dlg );
		} );
		// Back from the confirm email link: show the result in the pop-up.
		if ( dlg.querySelector( '[data-lamtdp-msg]' ).textContent.trim() ) {
			openPop( dlg );
		}
	}

	function boot() {
		document.querySelectorAll( '[data-lamtdp-alerts]' ).forEach( function ( f ) {
			if ( ! f.lamtdp ) {
				f.lamtdp = true;
				init( f );
			}
		} );
		document.querySelectorAll( '.lamtdp-alerts-wrap.is-pop' ).forEach( function ( w ) {
			if ( ! w.lamtdp ) {
				w.lamtdp = true;
				initPop( w );
			}
		} );
	}
	// Menu links to #laminate-alerts (or #lamtdp-alerts) open the first pop-up on the page.
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( 'a[href$="#laminate-alerts"], a[href$="#lamtdp-alerts"]' );
		var dlg = document.querySelector( '.lamtdp-alerts-dlg' );
		if ( ! a || ! dlg ) {
			return;
		}
		e.preventDefault();
		openPop( dlg, a );
	} );
	if ( /^#laminate-?(tdp-)?alerts$/.test( location.hash ) ) {
		window.addEventListener( 'load', function () {
			openPop( document.querySelector( '.lamtdp-alerts-dlg' ) );
		} );
	}
	window.lamtdpAlertsBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
