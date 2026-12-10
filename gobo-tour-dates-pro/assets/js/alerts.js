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

	function boot() {
		document.querySelectorAll( '[data-gobotdp-alerts]' ).forEach( function ( f ) {
			if ( ! f.gobotdp ) {
				f.gobotdp = true;
				init( f );
			}
		} );
	}
	window.gobotdpAlertsBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
