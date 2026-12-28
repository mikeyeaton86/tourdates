/* Laminate font picker: search every Google font, each name shown in its own font. No dependencies. */
( function () {
	'use strict';

	var CATS = [ [ '', 'All' ], [ 's', 'Sans' ], [ 'e', 'Serif' ], [ 'd', 'Display' ], [ 'h', 'Handwriting' ], [ 'm', 'Mono' ] ];
	var loaded = {};

	// The picker's styles go wherever its input is: the page, or the Customize panel's own shadow root.
	function css( root ) {
		if ( root.getElementById && root.getElementById( 'laminate-fp-css' ) ) {
			return;
		}
		var s = document.createElement( 'style' );
		s.id = 'laminate-fp-css';
		s.textContent = '.laminate-fp{position:relative;display:inline-block;width:100%;max-width:25em}' +
			'.laminate-fp input{width:100%;box-sizing:border-box}' +
			'.laminate-fp-panel{position:absolute;z-index:100000;left:0;right:0;top:calc(100% + 4px);background:#fff;color:#1d2327;border:1px solid #c3c4c7;border-radius:10px;box-shadow:0 12px 32px rgba(0,0,0,.18);overflow:hidden;min-width:260px}' +
			'.laminate-fp-cats{display:flex;gap:4px;overflow-x:auto;padding:8px;border-bottom:1px solid #eee;scrollbar-width:none}' +
			'.laminate-fp-cats button{flex:none;border:1px solid #dcdcde;background:#fff;border-radius:999px;padding:4px 10px;font:500 12px/1.4 system-ui,sans-serif;cursor:pointer;color:#1d2327}' +
			'.laminate-fp-cats button.on{background:#1d2327;border-color:#1d2327;color:#fff}' +
			'.laminate-fp-list{max-height:min(320px,50vh);overflow-y:auto;margin:0;padding:4px;list-style:none;-webkit-overflow-scrolling:touch}' +
			'.laminate-fp-list li{margin:0}' +
			'.laminate-fp-list button{display:flex;justify-content:space-between;align-items:baseline;gap:10px;width:100%;text-align:left;border:0;background:none;padding:9px 10px;border-radius:7px;font-size:19px;line-height:1.2;cursor:pointer;color:inherit}' +
			'.laminate-fp-list button small{font:11px system-ui,sans-serif;color:#787c82;flex:none}' +
			'.laminate-fp-list button:hover,.laminate-fp-list button.is-active{background:#f0f0f1}' +
			'.laminate-fp-none,.laminate-fp-count{padding:8px 12px;font:12px system-ui,sans-serif;color:#787c82;margin:0}' +
			'@media (max-width:600px){.laminate-fp-list button{padding:12px 10px}}';
		( root.head || root ).appendChild( s );
	}

	// Google is only contacted once the artist has chosen to use Google fonts in Settings.
	function googleOn() {
		if ( window.LaminateFontPicker.google ) {
			return window.LaminateFontPicker.google();
		}
		var r = document.querySelector( '[data-fontsrc]:checked' );
		return !! r && r.value !== '0';
	}

	// Load just the letters of each name, so the list shows real fonts without downloading whole families.
	function preview( fams ) {
		if ( ! googleOn() ) {
			return;
		}
		var need = fams.filter( function ( f ) {
			return ! loaded[ f ];
		} );
		if ( ! need.length ) {
			return;
		}
		var chars = {};
		need.forEach( function ( f ) {
			loaded[ f ] = 1;
			f.split( '' ).forEach( function ( c ) {
				chars[ c ] = 1;
			} );
		} );
		var l = document.createElement( 'link' );
		l.rel = 'stylesheet';
		l.href = 'https://fonts.googleapis.com/css2?' + need.map( function ( f ) {
			return 'family=' + encodeURIComponent( f ).replace( /%20/g, '+' );
		} ).join( '&' ) + '&text=' + encodeURIComponent( Object.keys( chars ).join( '' ) ) + '&display=swap';
		document.head.appendChild( l );
	}

	function catLabel( c ) {
		for ( var i = 0; i < CATS.length; i++ ) {
			if ( CATS[ i ][ 0 ] === c ) {
				return CATS[ i ][ 1 ];
			}
		}
		return '';
	}

	/**
	 * Attach a picker to a text input.
	 *
	 * @param {HTMLInputElement} input
	 * @param {Array}            fonts  [[family, category, weights], ...]
	 * @param {Object}           opts   { onPick(family), labels: { none, results } }
	 */
	function attach( input, fonts, opts ) {
		opts = opts || {};
		css( input.getRootNode() );
		var wrap = document.createElement( 'span' ), panel = document.createElement( 'div' ), cats = document.createElement( 'div' ),
			list = document.createElement( 'ul' ), count = document.createElement( 'p' ), cat = '', active = -1, shown = [], all = [];
		wrap.className = 'laminate-fp';
		input.parentNode.insertBefore( wrap, input );
		wrap.appendChild( input );
		panel.className = 'laminate-fp-panel';
		panel.hidden = true;
		cats.className = 'laminate-fp-cats';
		list.className = 'laminate-fp-list';
		list.setAttribute( 'role', 'listbox' );
		count.className = 'laminate-fp-count';
		CATS.forEach( function ( c ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.textContent = c[ 1 ];
			b.dataset.cat = c[ 0 ];
			b.className = c[ 0 ] === '' ? 'on' : '';
			cats.appendChild( b );
		} );
		panel.appendChild( cats );
		panel.appendChild( list );
		panel.appendChild( count );
		wrap.appendChild( panel );
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-expanded', 'false' );

		function render() {
			var q = input.value.trim().toLowerCase(), starts = [], has = [];
			fonts.forEach( function ( f ) {
				if ( cat && f[ 1 ] !== cat ) {
					return;
				}
				var n = f[ 0 ].toLowerCase();
				if ( ! q || n.indexOf( q ) === 0 ) {
					starts.push( f );
				} else if ( n.indexOf( q ) > -1 ) {
					has.push( f );
				}
			} );
			all = starts.concat( has );
			shown = [];
			list.textContent = '';
			active = -1;
			more();
			count.textContent = all.length ? all.length + ' ' + ( opts.labels && opts.labels.results || 'fonts' ) : ( opts.labels && opts.labels.none || 'No Google font matches. You can still use this name for a theme or uploaded font.' );
		}
		// The list grows 80 fonts at a time as it scrolls, so every font can be reached
		// without building 1,800 rows at once.
		function more() {
			var from = shown.length, add = all.slice( from, from + 80 );
			if ( ! add.length ) {
				return;
			}
			shown = shown.concat( add );
			var frag = document.createDocumentFragment();
			add.forEach( function ( f, n ) {
				var i = from + n;
				var li = document.createElement( 'li' ), b = document.createElement( 'button' ), sm = document.createElement( 'small' );
				b.type = 'button';
				b.setAttribute( 'role', 'option' );
				b.dataset.i = i;
				b.style.fontFamily = "'" + f[ 0 ] + "', " + ( f[ 1 ] === 'e' ? 'serif' : f[ 1 ] === 'm' ? 'monospace' : 'sans-serif' );
				b.appendChild( document.createTextNode( f[ 0 ] ) );
				sm.textContent = catLabel( f[ 1 ] );
				b.appendChild( sm );
				li.appendChild( b );
				frag.appendChild( li );
			} );
			list.appendChild( frag );
			if ( ! from ) {
				inView();
			}
		}
		// Load the letters for the rows on screen (and just below), once scrolling settles.
		var timer = 0;
		function inView() {
			var row = list.firstElementChild ? list.firstElementChild.offsetHeight || 40 : 40;
			var top = Math.max( 0, Math.floor( list.scrollTop / row ) - 2 );
			var fams = shown.slice( top, top + Math.ceil( ( list.clientHeight || 320 ) / row ) + 10 ).map( function ( f ) {
				return f[ 0 ];
			} );
			for ( var i = 0; i < fams.length; i += 20 ) {
				preview( fams.slice( i, i + 20 ) );
			}
		}
		function open() {
			if ( panel.hidden ) {
				panel.hidden = false;
				input.setAttribute( 'aria-expanded', 'true' );
				render();
			}
		}
		function close() {
			panel.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
		}
		function pick( i ) {
			var f = shown[ i ];
			if ( ! f ) {
				return;
			}
			input.value = f[ 0 ];
			close();
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			if ( opts.onPick ) {
				opts.onPick( f[ 0 ], f );
			}
		}
		function setActive( i ) {
			if ( i >= shown.length && shown.length < all.length ) {
				more();
			}
			var btns = list.querySelectorAll( 'button' );
			if ( ! btns.length ) {
				return;
			}
			active = ( i + btns.length ) % btns.length;
			btns.forEach( function ( b, n ) {
				b.classList.toggle( 'is-active', n === active );
			} );
			btns[ active ].scrollIntoView( { block: 'nearest' } );
		}
		input.addEventListener( 'focus', open );
		input.addEventListener( 'click', open );
		input.addEventListener( 'input', function ( e ) {
			if ( e.isTrusted ) {
				panel.hidden ? open() : render();
			}
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				open();
				setActive( active + 1 );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				setActive( active - 1 );
			} else if ( e.key === 'Enter' && ! panel.hidden && active > -1 ) {
				e.preventDefault();
				pick( active );
			} else if ( e.key === 'Escape' && ! panel.hidden ) {
				e.stopPropagation();
				close();
			}
		} );
		cats.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( 'button' );
			if ( ! b ) {
				return;
			}
			cat = b.dataset.cat;
			cats.querySelectorAll( 'button' ).forEach( function ( x ) {
				x.classList.toggle( 'on', x === b );
			} );
			render();
			list.scrollTop = 0;
		} );
		list.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( 'button' );
			if ( b ) {
				pick( +b.dataset.i );
			}
		} );
		// Keep the panel open while tapping inside it (inputs blur first on phones).
		panel.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault();
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( e.composedPath().indexOf( wrap ) < 0 ) {
				close();
			}
		} );
		list.addEventListener( 'scroll', function () {
			if ( list.scrollTop + list.clientHeight > list.scrollHeight - 400 ) {
				more();
			}
			clearTimeout( timer );
			timer = setTimeout( inView, 90 );
		}, { passive: true } );
		return { close: close };
	}

	// Load a whole family (the weights it has) for a live preview of the chosen font.
	function load( family, fonts ) {
		var f = null;
		for ( var i = 0; i < fonts.length; i++ ) {
			if ( fonts[ i ][ 0 ] === family ) {
				f = fonts[ i ];
				break;
			}
		}
		if ( ! f || loaded[ 'full:' + family ] || ! googleOn() ) {
			return !! f;
		}
		loaded[ 'full:' + family ] = 1;
		var l = document.createElement( 'link' );
		l.rel = 'stylesheet';
		l.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent( family ).replace( /%20/g, '+' ) + ':wght@' + weights( f[ 2 ] ) + '&display=swap';
		document.head.appendChild( l );
		return true;
	}

	// Weights to request: the ones Laminate uses that the family has, or what it has.
	function weights( list ) {
		var have = String( list ).split( ',' ), want = [ '400', '500', '600', '700', '800', '900' ].filter( function ( w ) {
			return have.indexOf( w ) > -1;
		} );
		return ( want.length ? want : have ).join( ';' );
	}

	window.LaminateFontPicker = { attach: attach, load: load, weights: weights, google: null };
}() );
