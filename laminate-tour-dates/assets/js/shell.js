/**
 * Laminate Tour Dates: small helpers for the dashboard screens.
 *
 * Long screens come in tabs. A screen marks its sections with data-lamtd-tab="Name"; sections with the
 * same name share a tab. A form can hold sections of several tabs and is still saved whole. Without this
 * script every section simply shows, one after another.
 */
( function () {
	'use strict';

	const $$ = ( s, el ) => Array.from( ( el || document ).querySelectorAll( s ) );
	const id = ( s ) => s.toLowerCase().replace( /[^\p{L}\p{N}]+/gu, '-' );

	function tabs() {
		const parts = $$( '[data-lamtd-tab]' );
		if ( parts.length < 2 ) {
			return;
		}
		const names = [ ...new Set( parts.map( ( p ) => p.dataset.lamtdTab ) ) ];
		const keyOf = ( n ) => parts.find( ( p ) => p.dataset.lamtdTab === n ).dataset.lamtdKey || id( n );
		const nav = document.createElement( 'div' );
		const store = 'lamtdTab:' + ( new URLSearchParams( window.location.search ).get( 'page' ) || '' );
		nav.className = 'lamtd-tabs';
		nav.setAttribute( 'role', 'group' );
		names.forEach( ( n ) => {
			const b = document.createElement( 'button' );
			b.type = 'button';
			b.textContent = n;
			b.addEventListener( 'click', () => show( n, true ) );
			nav.append( b );
		} );
		let first = parts[ 0 ];
		while ( ! first.parentElement.classList.contains( 'wrap' ) && first.parentElement !== document.body ) {
			first = first.parentElement;
		}
		first.before( nav );
		function show( name, tapped ) {
			parts.forEach( ( p ) => {
				p.hidden = p.dataset.lamtdTab !== name;
			} );
			// What belongs to a form, such as its Save button, goes with its sections.
			new Set( parts.map( ( p ) => p.parentElement.closest( 'form' ) ).filter( Boolean ) ).forEach( ( f ) => {
				f.hidden = ! $$( '[data-lamtd-tab]', f ).some( ( p ) => ! p.hidden );
			} );
			$$( 'button', nav ).forEach( ( b ) => {
				const on = b.textContent === name;
				b.setAttribute( 'aria-pressed', on );
				if ( on && nav.scrollWidth > nav.clientWidth ) {
					nav.scrollLeft = b.offsetLeft - nav.offsetLeft - ( nav.clientWidth - b.offsetWidth ) / 2;
				}
			} );
			if ( tapped ) {
				window.history.replaceState( null, '', '#' + keyOf( name ) );
			}
			window.sessionStorage.setItem( store, keyOf( name ) );
			document.dispatchEvent( new window.CustomEvent( 'lamtd-tab', { detail: keyOf( name ) } ) );
		}
		const pick = () => {
			const want = decodeURIComponent( window.location.hash.slice( 1 ) );
			return names.find( ( n ) => keyOf( n ) === want );
		};
		const kept = window.sessionStorage.getItem( store );
		show( pick() || names.find( ( n ) => keyOf( n ) === kept ) || names[ 0 ] );
		window.addEventListener( 'hashchange', () => pick() && show( pick() ) );
		// A field that needs attention may be on a tab that isn't showing.
		document.addEventListener( 'invalid', ( e ) => {
			const p = e.target.closest( '[data-lamtd-tab]' );
			if ( p?.hidden ) {
				show( p.dataset.lamtdTab );
			}
		}, true );
	}

	/**
	 * Ask before something that can't be undone.
	 *
	 * @param {Object} o title, text, yes, no, bad.
	 * @return {Promise<boolean>} The answer.
	 */
	function ask( o ) {
		return new Promise( ( done ) => {
			const d = document.createElement( 'dialog' ), acts = document.createElement( 'div' );
			d.className = 'lamtd-ask';
			const h = document.createElement( 'h2' ), p = document.createElement( 'p' );
			h.textContent = o.title;
			p.textContent = o.text || '';
			const button = ( label, cls, value ) => {
				const b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'button ' + cls;
				b.textContent = label;
				b.addEventListener( 'click', () => d.close( value ) );
				acts.append( b );
			};
			button( o.no, '', '' );
			button( o.yes, o.bad ? 'lamtdp-danger' : 'button-primary', 'yes' );
			d.append( h, p, acts );
			d.addEventListener( 'close', () => {
				d.remove();
				done( d.returnValue === 'yes' );
			} );
			( document.getElementById( 'wpbody' ) || document.body ).append( d );
			d.showModal();
		} );
	}

	/* data-lamtd-ask="Question" on a link or button: go on only after a yes. */
	document.addEventListener( 'click', ( e ) => {
		const el = e.target.closest( '[data-lamtd-ask]' );
		if ( ! el || el.dataset.lamtdSure ) {
			return;
		}
		e.preventDefault();
		const words = window.lamtdShell || {};
		ask( { title: el.dataset.lamtdAsk, text: el.dataset.lamtdText || '', yes: el.dataset.lamtdYes || el.textContent.trim(), no: words.no || 'Cancel', bad: true } ).then( ( yes ) => {
			if ( yes ) {
				el.dataset.lamtdSure = '1';
				el.click();
				delete el.dataset.lamtdSure;
			}
		} );
	} );

	/**
	 * A colour box: tap the round to pick, or go back to the colour that follows the design.
	 *
	 * @param {HTMLInputElement} el A text box marked data-colour.
	 */
	function colour( el ) {
		const words = window.lamtdShell || {};
		const box = document.createElement( 'span' ), pick = document.createElement( 'input' ), back = document.createElement( 'button' );
		box.className = 'lamtd-colour';
		pick.type = 'color';
		pick.setAttribute( 'aria-label', el.labels?.[ 0 ]?.textContent.trim() || el.getAttribute( 'aria-label' ) || '' );
		back.type = 'button';
		back.className = 'button-link';
		back.textContent = words.own || 'Follow my design';
		el.placeholder = words.auto || 'Automatic';
		const draw = () => {
			const v = el.value.trim();
			box.classList.toggle( 'is-auto', ! v );
			box.style.setProperty( '--c', v || 'transparent' );
			if ( /^#[0-9a-f]{6}$/i.test( v ) ) {
				pick.value = v;
			}
		};
		el.before( box );
		box.append( pick, el, back );
		pick.addEventListener( 'input', () => {
			el.value = pick.value;
			draw();
		} );
		el.addEventListener( 'input', draw );
		back.addEventListener( 'click', () => {
			el.value = '';
			draw();
		} );
		draw();
	}

	window.lamtdAsk = ask;
	const start = () => {
		$$( '.lamtd-shell input[data-colour]' ).forEach( colour );
		tabs();
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
