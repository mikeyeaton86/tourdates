/**
 * Gobo Pro map area picker: turns the plain "Map area" menu into a searchable picker with
 * flags, continent chips and keyboard support. The original <select> stays in the form
 * (hidden) and still holds the value, so saving works exactly as before.
 */
( function () {
	'use strict';

	var GLOBE = { africa: '🌍', europe: '🌍', asia: '🌏', oceania: '🌏', 'north-america': '🌎', 'south-america': '🌎', world: '🌐' };
	function flag( code ) {
		if ( ! /^[A-Z]{2}$/.test( code ) ) {
			return GLOBE[ code ] || '🌐';
		}
		return String.fromCodePoint( 0x1f1e6 + code.charCodeAt( 0 ) - 65, 0x1f1e6 + code.charCodeAt( 1 ) - 65 );
	}
	function norm( s ) {
		return ( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function enhance( sel ) {
		if ( sel.gobotdpPicker ) {
			return;
		}
		sel.gobotdpPicker = true;
		var L = {};
		try {
			L = JSON.parse( sel.getAttribute( 'data-labels' ) || '{}' );
		} catch ( e ) {}
		var items = [];
		Array.prototype.forEach.call( sel.options, function ( o ) {
			var g = o.parentNode.tagName === 'OPTGROUP' ? o.parentNode.label : '';
			items.push( { value: o.value, label: o.textContent, group: g, kind: o.value === 'world' ? 'world' : ( /^[A-Z]{2}$/.test( o.value ) ? 'country' : 'continent' ) } );
		} );

		var wrap = document.createElement( 'div' );
		wrap.className = 'gobotdp-ap';
		var uid = 'gobotdp-ap-' + Math.random().toString( 36 ).slice( 2, 8 );
		wrap.innerHTML = '<button type="button" class="gobotdp-ap__btn" aria-haspopup="listbox" aria-expanded="false"><span class="gobotdp-ap__flag" aria-hidden="true"></span><span class="gobotdp-ap__txt"><b></b><small></small></span><svg class="gobotdp-ap__chev" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
			'<div class="gobotdp-ap__pop" hidden><div class="gobotdp-ap__head"><svg viewBox="0 0 16 16" width="15" height="15" aria-hidden="true"><circle cx="7" cy="7" r="4.8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10.6 10.6L14 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg><input type="search" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-controls="' + uid + '"><button type="button" class="gobotdp-ap__x" aria-label="">×</button></div>' +
			'<div class="gobotdp-ap__body"><div class="gobotdp-ap__chips"></div><p class="gobotdp-ap__lbl"></p><ul class="gobotdp-ap__list" role="listbox" id="' + uid + '"></ul><p class="gobotdp-ap__none" hidden></p></div></div>';
		sel.parentNode.insertBefore( wrap, sel );
		sel.hidden = true;
		sel.setAttribute( 'aria-hidden', 'true' );
		sel.tabIndex = -1;

		var btn = wrap.querySelector( '.gobotdp-ap__btn' ), pop = wrap.querySelector( '.gobotdp-ap__pop' ), input = wrap.querySelector( 'input' );
		var chips = wrap.querySelector( '.gobotdp-ap__chips' ), list = wrap.querySelector( '.gobotdp-ap__list' ), none = wrap.querySelector( '.gobotdp-ap__none' );
		input.placeholder = L.search || 'Search countries';
		input.setAttribute( 'aria-label', L.search || 'Search countries' );
		wrap.querySelector( '.gobotdp-ap__x' ).setAttribute( 'aria-label', L.close || 'Close' );
		wrap.querySelector( '.gobotdp-ap__lbl' ).textContent = L.countries || 'Countries';
		none.textContent = L.none || 'No matches';
		if ( sel.id ) {
			var lab = document.querySelector( 'label[for="' + sel.id + '"]' );
			if ( lab ) {
				btn.id = sel.id + '-btn';
				lab.setAttribute( 'for', btn.id );
			}
		}

		var byEl = new Map();
		// Continents and the world as chips; countries as a list.
		items.forEach( function ( it ) {
			var el;
			if ( it.kind === 'country' ) {
				el = document.createElement( 'li' );
				el.className = 'gobotdp-ap__opt';
				el.setAttribute( 'role', 'option' );
				el.innerHTML = '<span class="gobotdp-ap__flag" aria-hidden="true"></span><span class="gobotdp-ap__name"></span>';
				el.querySelector( '.gobotdp-ap__name' ).textContent = it.label;
				list.appendChild( el );
			} else {
				el = document.createElement( 'button' );
				el.type = 'button';
				el.className = 'gobotdp-ap__chip gobotdp-ap__opt';
				el.innerHTML = '<span class="gobotdp-ap__flag" aria-hidden="true"></span><span class="gobotdp-ap__name"></span>';
				el.querySelector( '.gobotdp-ap__name' ).textContent = it.kind === 'world' ? ( L.world || 'World' ) : it.label;
				chips.appendChild( el );
			}
			el.querySelector( '.gobotdp-ap__flag' ).textContent = flag( it.value );
			el.id = uid + '-' + it.value;
			it.el = el;
			byEl.set( el, it );
			it.key = norm( it.label + ' ' + it.value + ( it.value === 'GB' ? ' uk britain england scotland wales' : '' ) + ( it.value === 'US' ? ' usa america' : '' ) );
			el.addEventListener( 'click', function () {
				pick( it );
			} );
			el.addEventListener( 'mousemove', function () {
				activate( it, true );
			} );
		} );

		function current() {
			return items.filter( function ( it ) {
				return it.value === sel.value;
			} )[ 0 ] || items[ 0 ];
		}
		function show() {
			var it = current();
			btn.querySelector( '.gobotdp-ap__flag' ).textContent = flag( it.value );
			btn.querySelector( 'b' ).textContent = it.kind === 'world' ? ( L.world || 'World' ) : it.label;
			btn.querySelector( 'small' ).textContent = it.kind === 'country' ? ( L.country || 'Country' ) : ( it.kind === 'continent' ? ( L.continent || 'Continent' ) : ( L.globe || '3D globe' ) );
			items.forEach( function ( x ) {
				x.el.setAttribute( 'aria-selected', x === it ? 'true' : 'false' );
				x.el.classList.toggle( 'is-on', x === it );
			} );
		}
		var active = null;
		function visible() {
			return Array.prototype.map.call( wrap.querySelectorAll( '.gobotdp-ap__opt' ), function ( el ) {
				return byEl.get( el );
			} ).filter( function ( it ) {
				return it && ! it.el.hidden;
			} );
		}
		function activate( it, noScroll ) {
			if ( active ) {
				active.el.classList.remove( 'is-active' );
			}
			active = it;
			if ( it ) {
				it.el.classList.add( 'is-active' );
				input.setAttribute( 'aria-activedescendant', it.el.id );
				if ( ! noScroll && it.el.scrollIntoView ) {
					it.el.scrollIntoView( { block: 'nearest' } );
				}
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		}
		function filter() {
			var q = norm( input.value.trim() ), n = 0;
			items.forEach( function ( it, i ) {
				var name = norm( it.label );
				// Best first: the name starts with it, then a word does, then it appears anywhere.
				it.rank = ! q ? i : ( name.indexOf( q ) === 0 ? 0 : ( it.key.split( /[\s,()-]+/ ).some( function ( w ) {
					return w.indexOf( q ) === 0;
				} ) ? 1 : ( it.key.indexOf( q ) > -1 ? 2 : -1 ) ) );
				it.el.hidden = it.rank < 0;
				if ( ! it.el.hidden && it.kind === 'country' ) {
					n++;
				}
			} );
			items.filter( function ( it ) {
				return it.kind === 'country';
			} ).slice().sort( function ( a, c ) {
				return q ? ( a.rank - c.rank ) || a.label.localeCompare( c.label ) : a.rank - c.rank;
			} ).forEach( function ( it ) {
				list.appendChild( it.el );
			} );
			wrap.querySelector( '.gobotdp-ap__lbl' ).hidden = ! n;
			none.hidden = visible().length > 0;
			var v = visible().slice().sort( function ( a, c ) {
				return q ? a.rank - c.rank : 0;
			} );
			activate( v[ 0 ] || null );
		}
		function open() {
			pop.hidden = false;
			wrap.classList.add( 'is-open' );
			btn.setAttribute( 'aria-expanded', 'true' );
			input.value = '';
			filter();
			activate( current() );
			setTimeout( function () {
				input.focus( { preventScroll: true } );
			}, 30 );
			document.addEventListener( 'pointerdown', outside, true );
		}
		function close( refocus ) {
			pop.hidden = true;
			wrap.classList.remove( 'is-open' );
			btn.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'pointerdown', outside, true );
			if ( refocus ) {
				btn.focus();
			}
		}
		function outside( e ) {
			if ( ! wrap.contains( e.target ) ) {
				close( false );
			}
		}
		function pick( it ) {
			var changed = sel.value !== it.value;
			sel.value = it.value;
			show();
			close( true );
			if ( changed ) {
				sel.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
		btn.addEventListener( 'click', function () {
			if ( pop.hidden ) {
				open();
			} else {
				close( true );
			}
		} );
		wrap.querySelector( '.gobotdp-ap__x' ).addEventListener( 'click', function () {
			close( true );
		} );
		input.addEventListener( 'input', filter );
		input.addEventListener( 'keydown', function ( e ) {
			var v = visible(), i = v.indexOf( active );
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				activate( v[ Math.min( v.length - 1, i + 1 ) ] );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				activate( v[ Math.max( 0, i - 1 ) ] );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( active ) {
					pick( active );
				}
			} else if ( e.key === 'Escape' ) {
				e.preventDefault();
				close( true );
			}
		} );
		pop.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				close( true );
			}
		} );
		sel.addEventListener( 'change', show );
		show();
	}

	function boot() {
		document.querySelectorAll( 'select[data-gobotdp-areas]' ).forEach( enhance );
	}
	window.gobotdpAreaPicker = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
