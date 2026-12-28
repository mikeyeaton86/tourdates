/**
 * Laminate Tour Dates: the Customize panel. Loaded only for people who can change Laminate's settings.
 *
 * Changes are drawn on the page straight away, in this browser only. Save sends just the values that were
 * changed; Cancel puts the page back. Unsaved changes follow the artist from page to page in the same tab.
 * The panel lives in a shadow root, so the theme's styles can't reach it and its styles can't leak out.
 */
( function () {
	'use strict';

	var C = window.lamtdCustomize;
	if ( ! C || window.self !== window.top || ! document.querySelector( '.lamtd' ) ) {
		return;
	}
	var T = C.i18n, FP = window.LaminateFontPicker, FONTS = [ 'head', 'body', 'btn' ];
	var KEEP = 'laminate-customize-' + C.user, PLACE = 'laminate-customize-place';
	var calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );

	function copy( o ) {
		return JSON.parse( JSON.stringify( o ) );
	}
	function store( key, value ) {
		try {
			if ( value ) {
				sessionStorage.setItem( key, JSON.stringify( value ) );
			} else {
				sessionStorage.removeItem( key );
			}
			return true;
		} catch ( e ) {
			return false;
		}
	}
	function stored( key ) {
		try {
			return JSON.parse( sessionStorage.getItem( key ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	/* ---------- Values ----------
	 * page: what this page was printed with. saved: what is stored on the site. now: what the panel shows. */
	var page = {}, saved = {}, now = {}, away = {}, cur = 'main';
	Object.keys( C.scopes ).forEach( function ( id ) {
		page[ id ] = C.scopes[ id ].values;
		saved[ id ] = copy( page[ id ] );
		now[ id ] = copy( page[ id ] );
	} );
	function isStyle( id ) {
		return id === 'main' || id.indexOf( 'style-' ) === 0;
	}
	function val( scope, key ) {
		var v = now[ scope ][ key ];
		return v === undefined ? '' : v;
	}
	function differences( a, b ) {
		var out = {};
		Object.keys( Object.assign( {}, a, b ) ).forEach( function ( k ) {
			var x = a[ k ] === undefined ? '' : String( a[ k ] ), y = b[ k ] === undefined ? '' : String( b[ k ] );
			if ( x !== y ) {
				out[ k ] = y;
			}
		} );
		return out;
	}
	// Everything not saved yet, including changes to styles that are only used on another page.
	function unsaved() {
		var out = {};
		Object.keys( away ).forEach( function ( id ) {
			out[ id ] = away[ id ];
		} );
		Object.keys( now ).forEach( function ( id ) {
			var d = differences( saved[ id ], now[ id ] );
			if ( Object.keys( d ).length ) {
				out[ id ] = { label: C.scopes[ id ].label, changes: d };
			}
		} );
		return out;
	}
	function dirty() {
		return Object.keys( unsaved() ).length > 0;
	}

	/* ---------- The page ---------- */
	function scopeOf( el ) {
		var m = /(?:^|\s)lamtd-s-([^\s]+)/.exec( el.className );
		return ! m ? 'main' : now[ 'style-' + m[ 1 ] ] ? 'style-' + m[ 1 ] : '';
	}
	function blocks( scope ) {
		return Array.prototype.filter.call( document.querySelectorAll( '.lamtd' ), function ( el ) {
			return scopeOf( el ) === scope;
		} );
	}
	function palette( v ) {
		var pal = copy( ( C.presets[ v.preset ] || C.presets.stadium ).pal );
		Object.keys( pal ).forEach( function ( k ) {
			pal[ k ] = v[ 'c_' + k ] || pal[ k ];
		} );
		return pal;
	}
	function gradient( pal, v ) {
		var n = Math.max( 2, Math.min( 4, +v.s_grad_count || 4 ) ), stops = [];
		for ( var i = 1; i <= n; i++ ) {
			stops.push( pal[ 'grad' + ( n === 2 && i === 2 ? 4 : i ) ] + ' ' + Math.round( ( i - 1 ) / ( n - 1 ) * 100 ) + '%' );
		}
		return 'linear-gradient(' + ( +v.s_grad_angle || 0 ) + 'deg,' + stops.join( ',' ) + ')';
	}
	function plain( s ) {
		return String( s ).replace( /['"\\(){};<>\u0000-\u001f]/g, '' );
	}
	var dateVars = {}; // Written by the server: how wide a column of dates needs to be.
	// The browser's version of LAMTD_Settings::css_vars().
	function cssFor( scope, v ) {
		var pal = palette( v ), css = '', faces = '';
		Object.keys( pal ).forEach( function ( k ) {
			css += '--lamtd-' + k.replace( /_/g, '-' ) + ':' + plain( pal[ k ] ) + ';';
		} );
		css += '--lamtd-grad:' + gradient( pal, v ) + ';';
		css += '--lamtd-btn-radius:' + C.maps.btn_shape[ v.s_btn_shape ] + ';--lamtd-btn-h:' + C.maps.btn_size[ v.s_btn_size ] + ';';
		css += '--lamtd-btn-minw:' + ( v.s_btn_width === 'equal' ? '150px' : '0px' ) + ';';
		css += '--lamtd-btn-case:' + ( v.s_btn_case === 'upper' ? 'uppercase' : 'none' ) + ';--lamtd-btn-weight:' + ( +v.s_btn_weight ) + ';';
		css += '--lamtd-radius:' + C.maps.radius[ v.s_radius ] + ';--lamtd-tracking:' + C.maps.tracking[ v.s_tracking ] + ';';
		css += '--lamtd-head-case:' + ( v.s_head_case === 'upper' ? 'uppercase' : 'none' ) + ';--lamtd-head-weight:' + ( +v.s_head_weight ) + ';';
		css += ( dateVars[ scope ] || '' );
		[ 'venue', 'date', 'dtext', 'body', 'notice' ].forEach( function ( k ) {
			css += '--lamtd-size-' + k + ':' + ( +v[ 's_size_' + k ] ) + 'px;';
		} );
		css += '--lamtd-lines:' + ( +v.s_lines_pct ) + '%;';
		FONTS.forEach( function ( k ) {
			var f = plain( v[ 'font_' + k ] ), url = v[ 'file_' + k ] || '';
			css += '--lamtd-font-' + k + ':' + ( f ? "'" + f + "',sans-serif" : k === 'btn' ? 'var(--lamtd-font-body)' : 'initial' ) + ';';
			if ( f && /^https?:\/\/[^'"()\\\s]+$/.test( url ) ) {
				faces += "@font-face{font-family:'" + f + "';src:url('" + url + "');font-weight:100 900;font-display:swap}";
			}
		} );
		var sel = scope === 'main' ? '.lamtd:not([class*="lamtd-s-"])' : '.lamtd.lamtd-s-' + scope.slice( 6 );
		return faces + 'html body ' + sel + ',html body ' + sel + '[class]{' + css + '}';
	}
	function classes( el, v ) {
		Object.keys( C.classes ).forEach( function ( k ) {
			var start = 'lamtd--' + C.classes[ k ] + '-', want = start + v[ 's_' + k ];
			if ( el.classList.contains( want ) ) {
				return;
			}
			Array.prototype.slice.call( el.classList ).forEach( function ( c ) {
				if ( c.indexOf( start ) === 0 ) {
					el.classList.replace( c, want );
				}
			} );
		} );
	}
	var styleEl = document.createElement( 'style' );
	document.head.appendChild( styleEl );
	// Draw the page with these values. `swap` tries one scope at other values, for the marker.
	function draw( swap ) {
		var css = '';
		Object.keys( now ).filter( isStyle ).forEach( function ( id ) {
			var v = swap && swap[ id ] || now[ id ];
			// As the site printed it: leave it to the site's own CSS.
			if ( Object.keys( differences( page[ id ], v ) ).length || dateVars[ id ] ) {
				css += cssFor( id, v );
			}
			blocks( id ).forEach( function ( el ) {
				classes( el, v );
			} );
		} );
		styleEl.textContent = css;
	}
	// Pop-ups and tabs add new blocks: give them the look too.
	new MutationObserver( function ( ms ) {
		ms.forEach( function ( m ) {
			m.addedNodes.forEach( function ( n ) {
				if ( n.nodeType !== 1 ) {
					return;
				}
				( n.classList.contains( 'lamtd' ) ? [ n ] : [] ).concat( Array.prototype.slice.call( n.querySelectorAll( '.lamtd' ) ) ).forEach( function ( el ) {
					var id = scopeOf( el );
					if ( id ) {
						classes( el, now[ id ] );
					}
				} );
			} );
		} );
	} ).observe( document.body, { childList: true, subtree: true } );

	/* ---------- Parts the server writes: dates and wording ----------
	 * The page is fetched again with the unsaved values, and only those parts are copied over. */
	var redrawn = '', redrawTimer = 0, redrawRun = 0, REDRAW = {};
	C.sections.forEach( function ( s ) {
		( s.fields || [] ).forEach( function ( f ) {
			if ( f.redraw ) {
				REDRAW[ f.key ] = 1;
			}
		} );
	} );
	function redrawQuery() {
		var q = [];
		Object.keys( now ).filter( isStyle ).forEach( function ( id ) {
			var d = differences( page[ id ], now[ id ] );
			Object.keys( d ).forEach( function ( k ) {
				if ( REDRAW[ k ] || k === 's_size_dtext' ) {
					q.push( encodeURIComponent( 'lamtd_draft[' + id + '][' + k + ']' ) + '=' + encodeURIComponent( d[ k ] ) );
				}
			} );
		} );
		return q.join( '&' );
	}
	function html( el, from ) {
		if ( el && from && el.innerHTML !== from.innerHTML ) {
			el.innerHTML = from.innerHTML;
		}
	}
	function tokens( el, from, start ) {
		if ( ! el || ! from ) {
			return;
		}
		Array.prototype.slice.call( el.classList ).forEach( function ( c ) {
			if ( start.test( c ) && ! from.classList.contains( c ) ) {
				el.classList.remove( c );
			}
		} );
		from.classList.forEach( function ( c ) {
			if ( start.test( c ) ) {
				el.classList.add( c );
			}
		} );
	}
	function parts( el, from ) {
		html( el.querySelector( '.lamtd-day.is-play' ), from.querySelector( '.lamtd-day.is-play' ) );
		html( el.querySelector( '.lamtd-nt__was' ), from.querySelector( '.lamtd-nt__was' ) );
		tokens( el.querySelector( '.lamtd-badge--out' ), from.querySelector( '.lamtd-badge--out' ), /^lamtd-stamp$/ );
	}
	function patch( doc ) {
		var lists = doc.querySelectorAll( '.lamtd-list' ), shows = doc.querySelectorAll( '.lamtd-single' );
		document.querySelectorAll( '.lamtd-list' ).forEach( function ( list, i ) {
			var fresh = {};
			( lists[ i ] ? lists[ i ].querySelectorAll( '.lamtd-row' ) : [] ).forEach( function ( r ) {
				fresh[ r.getAttribute( 'data-id' ) ] = r;
			} );
			list.querySelectorAll( '.lamtd-row' ).forEach( function ( r ) {
				var from = fresh[ r.getAttribute( 'data-id' ) ], date = r.querySelector( '.lamtd-date' );
				if ( ! from ) {
					return;
				}
				tokens( r, from, /^lamtd-row--d/ );
				tokens( date, from.querySelector( '.lamtd-date' ), /^lamtd-date--/ );
				html( date, from.querySelector( '.lamtd-date' ) );
				parts( r, from );
			} );
		} );
		document.querySelectorAll( '.lamtd-single' ).forEach( function ( show, i ) {
			var from = shows[ i ];
			if ( from ) {
				html( show.querySelector( '.lamtd-kicker > span:last-child' ), from.querySelector( '.lamtd-kicker > span:last-child' ) );
				html( show.querySelector( '.lamtd-times' ), from.querySelector( '.lamtd-times' ) );
				parts( show, from );
			}
		} );
		var vars = doc.querySelector( '[data-lamtd-draftvars]' );
		dateVars = vars ? JSON.parse( vars.getAttribute( 'data-lamtd-draftvars' ) ) : {};
		draw();
		tell( 'lamtd:redraw', { doc: doc } );
	}
	function redraw() {
		var q = redrawQuery();
		if ( q === redrawn ) {
			return;
		}
		clearTimeout( redrawTimer );
		redrawTimer = setTimeout( function () {
			var run = ++redrawRun, url = new URL( location.href );
			url.searchParams.delete( 'lamtd_customize' );
			url.hash = '';
			var s = url.toString();
			// Always with the nonce, also to get the original back: a cache must not answer.
			s += ( s.indexOf( '?' ) < 0 ? '?' : '&' ) + ( q || 'lamtd_draft[main][s_date_fmt]=' + encodeURIComponent( page.main.s_date_fmt ) ) + '&lamtd_nonce=' + C.draft;
			fetch( s, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( r ) {
				if ( ! r.ok ) {
					throw r;
				}
				return r.text();
			} ).then( function ( text ) {
				var doc = new DOMParser().parseFromString( text, 'text/html' );
				if ( ! doc.querySelector( '[data-lamtd-draftvars]' ) ) {
					throw doc;
				}
				if ( run === redrawRun ) {
					redrawn = q;
					note( '' );
					patch( doc );
				}
			} ).catch( function () {
				if ( run === redrawRun ) {
					note( T.noPreview );
				}
			} );
		}, 220 );
	}

	/* ---------- Fonts ---------- */
	var fontList = [];
	function isGoogle( name ) {
		return fontList.some( function ( f ) {
			return f[ 0 ] === name;
		} );
	}
	function hasFont( name ) {
		var there = false;
		if ( document.fonts ) {
			document.fonts.forEach( function ( f ) {
				there = there || f.family.replace( /['"]/g, '' ) === name;
			} );
		}
		return there;
	}
	function loadFonts() {
		if ( ! FP || ! fontList.length || val( 'main', 'google_fonts' ) === '0' ) {
			return;
		}
		Object.keys( now ).filter( isStyle ).forEach( function ( id ) {
			FONTS.forEach( function ( k ) {
				var name = now[ id ][ 'font_' + k ];
				if ( name && ! now[ id ][ 'file_' + k ] && ! hasFont( name ) ) {
					FP.load( name, fontList );
				}
			} );
		} );
	}

	/* ---------- Building the panel ---------- */
	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) {
				el.textContent = attrs[ k ];
			} else if ( attrs[ k ] !== null ) {
				el.setAttribute( k, attrs[ k ] );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				el.appendChild( c );
			}
		} );
		return el;
	}
	function btn( cls, text, on ) {
		var b = h( 'button', { type: 'button', 'class': cls, text: text } );
		b.addEventListener( 'click', on );
		return b;
	}
	var host = h( 'div', { id: 'lamtd-customize', style: 'display:none' } ), shadow = host.attachShadow( { mode: 'open' } );
	var panel = h( 'aside', { 'class': 'panel', id: 'panel', 'aria-label': T.title, hidden: '' } );
	var toggle = h( 'button', { type: 'button', 'class': 'toggle', 'aria-controls': 'panel', 'aria-expanded': 'false' }, [ h( 'span', { 'class': 'toggle__dot' } ), h( 'span', { text: T.customize } ) ] );
	var grip = h( 'button', { type: 'button', 'class': 'grip' } );
	var mini = h( 'button', { type: 'button', 'class': 'round mini', 'aria-controls': 'panel-body' } );
	var close = h( 'button', { type: 'button', 'class': 'round x', 'aria-label': T.close, text: '×' } );
	var head = h( 'header', { 'class': 'head' }, [ grip, h( 'h2', { text: T.title } ), mini, close ] );
	var body = h( 'div', { 'class': 'body', id: 'panel-body' } );
	var status = h( 'p', { 'class': 'status', role: 'status' } );
	var saveBtn = btn( 'btn btn--save', T.save, function () { save( false ); } );
	var cancelBtn = btn( 'btn', T.cancel, leave );
	var foot = h( 'footer', { 'class': 'foot' }, [ status, h( 'div', { 'class': 'acts' }, [ cancelBtn, saveBtn ] ) ] );
	var wash = h( 'div', { 'class': 'wash', 'aria-hidden': 'true' } );
	[ head, body, foot, wash ].forEach( function ( el ) {
		panel.appendChild( el );
	} );
	body.appendChild( h( 'p', { 'class': 'note intro', text: T.intro } ) );

	// Which style is being changed, when a list on this page uses a saved style of its own.
	var styles = Object.keys( now ).filter( isStyle ), scopeNote = null, scopeSel = null;
	if ( styles.length > 1 ) {
		var first = document.querySelector( '.lamtd-list, .lamtd-single' ) || document.querySelector( '.lamtd' );
		cur = scopeOf( first ) || 'main';
		scopeSel = h( 'select', {}, styles.map( function ( id ) {
			return h( 'option', { value: id, text: C.scopes[ id ].label } );
		} ) );
		scopeNote = h( 'p', { 'class': 'note' } );
		scopeSel.addEventListener( 'change', function () {
			cur = scopeSel.value;
			sync();
			marker.blocks();
		} );
		body.appendChild( h( 'section', { 'class': 'which' }, [ h( 'label', { 'class': 'field' }, [ h( 'span', { 'class': 'label', text: T.whichStyle } ), scopeSel ] ), scopeNote ] ) );
	}

	var presetRow = h( 'div', { 'class': 'presets', role: 'radiogroup', 'aria-label': T.presets } );
	Object.keys( C.presets ).forEach( function ( k ) {
		var p = C.presets[ k ];
		var b = h( 'button', { type: 'button', role: 'radio', 'data-preset': k, style: 'background:' + p.pal.bg + ';color:' + p.pal.text + ';--g:' + p.grad }, [ h( 'b', { text: 'Aa' } ), h( 'span', { text: p.label } ) ] );
		b.addEventListener( 'click', function () {
			Object.keys( now[ cur ] ).forEach( function ( key ) {
				if ( key.indexOf( 'c_' ) === 0 ) {
					delete now[ cur ][ key ];
				}
			} );
			now[ cur ].preset = k;
			changed();
			marker.blocks();
		} );
		presetRow.appendChild( b );
	} );
	body.appendChild( h( 'section', { 'class': 'group' }, [ h( 'p', { 'class': 'label', text: T.presets } ), presetRow, h( 'p', { 'class': 'note', text: T.presetsNote } ) ] ) );

	/* Fields. Each has the row it sits in and a sync() that shows the current value. */
	var fields = [];
	function scopeFor( f ) {
		return f.scope || cur;
	}
	function set( f, v, quiet ) {
		now[ scopeFor( f ) ][ f.key ] = String( v );
		changed();
		if ( ! quiet ) {
			reveal( f );
		}
	}
	function follows( f ) {
		return palette( now[ cur ] )[ f.follows || f.key.slice( 2 ) ] || '#000000';
	}
	function hex6( c ) {
		c = String( c );
		var rgb = /^rgba?\((\d+),(\d+),(\d+)/.exec( c );
		if ( rgb ) {
			return '#' + rgb.slice( 1 ).map( function ( n ) { return ( '0' + ( +n ).toString( 16 ) ).slice( -2 ); } ).join( '' );
		}
		return /^#[0-9a-f]{3}$/i.test( c ) ? c.replace( /[0-9a-f]/gi, '$&$&' ) : /^#[0-9a-f]{6}/i.test( c ) ? c.slice( 0, 7 ) : '#000000';
	}
	var MAKE = {
		colour: function ( f ) {
			var inp = h( 'input', { type: 'color' } );
			var undo = btn( 'back', '↺', function () { set( f, '' ); } );
			undo.setAttribute( 'aria-label', T.reset + ': ' + f.label );
			undo.title = T.reset;
			inp.addEventListener( 'input', function () { set( f, inp.value ); } );
			f.row = h( 'div', { 'class': 'colour' }, [ h( 'label', {}, [ inp, h( 'span', { text: f.label } ) ] ), undo ] );
			f.sync = function ( v ) {
				inp.value = hex6( v || follows( f ) );
				undo.hidden = ! v;
			};
		},
		range: function ( f ) {
			var inp = h( 'input', { type: 'range', min: f.min, max: f.max, step: 1 } ), out = h( 'output' );
			inp.addEventListener( 'input', function () { set( f, inp.value ); } );
			f.row = h( 'label', { 'class': 'field range' }, [ h( 'span', { 'class': 'label', text: f.label } ), inp, out ] );
			f.sync = function ( v ) {
				inp.value = v;
				out.textContent = v + ( f.unit || '' );
			};
		},
		choice: function ( f ) {
			var long = f.choices.some( function ( c ) { return c[ 1 ].length > 16; } ) || f.choices.length > 4 || f.choices.map( function ( c ) { return c[ 1 ]; } ).join( '' ).length > 34;
			if ( long ) {
				var s = h( 'select', {}, f.choices.map( function ( c ) { return h( 'option', { value: c[ 0 ], text: c[ 1 ] } ); } ) );
				s.addEventListener( 'change', function () { set( f, s.value ); } );
				f.row = h( 'label', { 'class': 'field' }, [ h( 'span', { 'class': 'label', text: f.label } ), s ] );
				f.sync = function ( v ) { s.value = v; };
				return;
			}
			var wrap = h( 'div', { 'class': 'seg', role: 'radiogroup', 'aria-label': f.label }, f.choices.map( function ( c ) {
				var b = h( 'button', { type: 'button', role: 'radio', 'data-v': c[ 0 ], text: c[ 1 ] } );
				b.addEventListener( 'click', function () { set( f, c[ 0 ] ); } );
				return b;
			} ) );
			f.row = h( 'div', { 'class': 'field' }, [ h( 'span', { 'class': 'label', text: f.label } ), wrap ] );
			f.sync = function ( v ) {
				wrap.childNodes.forEach( function ( b ) {
					b.setAttribute( 'aria-checked', b.getAttribute( 'data-v' ) === v ? 'true' : 'false' );
				} );
			};
		},
		radio: function ( f ) {
			f.row = h( 'fieldset', { 'class': 'field radios' }, [ h( 'legend', { 'class': 'label', text: f.label } ) ].concat( f.choices.map( function ( c ) {
				var inp = h( 'input', { type: 'radio', name: f.key, value: c[ 0 ] } );
				inp.addEventListener( 'change', function () { set( f, c[ 0 ], true ); } );
				return h( 'label', {}, [ inp, h( 'span', { text: c[ 1 ] } ) ] );
			} ) ) );
			f.sync = function ( v ) {
				f.row.querySelectorAll( 'input' ).forEach( function ( i ) { i.checked = i.value === v; } );
			};
		},
		text: function ( f ) {
			var inp = h( 'input', { type: 'text', maxlength: f.max || 60, placeholder: f.placeholder || '', autocomplete: 'off' } );
			inp.addEventListener( 'input', function () { set( f, inp.value ); } );
			f.row = h( 'label', { 'class': 'field' }, [ h( 'span', { 'class': 'label', text: f.label } ), inp, f.hint ? h( 'span', { 'class': 'note', text: f.hint } ) : null ] );
			f.sync = function ( v ) {
				if ( inp.value !== v ) {
					inp.value = v;
				}
			};
		},
		font: function ( f ) {
			var k = f.key.slice( 5 ), inp = h( 'input', { type: 'text', placeholder: T.themeFont, 'aria-label': f.label, spellcheck: 'false' } );
			var off = h( 'p', { 'class': 'note warn', text: T.fontOff, hidden: '' } );
			function pick() {
				var name = inp.value.replace( /[^A-Za-z0-9 \-]/g, '' ).trim(), id = scopeFor( f );
				if ( name === val( id, f.key ) ) {
					return;
				}
				// An uploaded file belongs to its own font name.
				now[ id ][ 'file_' + k ] = name && name === saved[ id ][ f.key ] ? saved[ id ][ 'file_' + k ] || '' : '';
				set( f, name );
			}
			inp.addEventListener( 'change', pick );
			f.row = h( 'div', { 'class': 'field font' }, [ h( 'span', { 'class': 'label', text: f.label } ), inp, off ] );
			f.sync = function ( v ) {
				if ( shadow.activeElement !== inp || ! v ) {
					inp.value = v;
				}
				off.hidden = ! v || val( 'main', 'google_fonts' ) !== '0' || !! val( scopeFor( f ), 'file_' + k ) || ! isGoogle( v ) || hasFont( v );
			};
			f.attach = function () {
				FP.attach( inp, fontList, { labels: { results: T.fontResults, none: T.fontNone } } );
			};
		}
	};
	// Date settings that only matter with some of the other date settings.
	function written() {
		var fmt = val( cur, 's_date_fmt' ), lay = val( cur, 's_date_layout' );
		return lay === 'line' || lay === 'col' || ( lay === 'auto' && ( fmt === 'custom' ? val( cur, 's_date_custom' ).trim() : fmt !== 'std' ) );
	}
	var WHEN = {
		s_date_custom: function () { return val( cur, 's_date_fmt' ) === 'custom'; },
		s_date_sep: function () { return val( cur, 's_date_fmt' ).indexOf( '_num' ) > 0; },
		s_size_date: function () { return ! written(); },
		s_size_dtext: written
	};

	function build( list, into ) {
		list.forEach( function ( f ) {
			if ( ! MAKE[ f.type ] || ( f.scope && ! now[ f.scope ] ) ) {
				return;
			}
			MAKE[ f.type ]( f );
			fields.push( f );
			into.appendChild( f.row );
		} );
	}
	C.sections.forEach( function ( s ) {
		var d = h( 'details', { 'class': 'group', 'data-id': s.id }, [ h( 'summary', { text: s.title } ) ] ), from = fields.length;
		// Nothing on this page it could change: leave it out, rather than let someone change what they can't see.
		d.hidden = !! s.needs && ! document.querySelector( s.needs );
		( s.groups || [] ).forEach( function ( g ) {
			var grid = h( 'div', { 'class': 'colours' } );
			build( g.fields, grid );
			d.appendChild( h( 'details', { 'class': 'sub' }, [ h( 'summary', { text: g.title } ), grid ] ) );
		} );
		if ( s.groups ) {
			d.querySelector( '.sub' ).open = true;
		}
		build( s.fields || [], d );
		if ( fields.length === from ) {
			return;
		}
		var lead = fields[ from ];
		d.querySelector( 'summary' ).addEventListener( 'click', function () {
			// The section opens just after this click.
			if ( ! d.open && ! s.groups ) {
				setTimeout( function () { reveal( lead, true ); }, 60 );
			}
		} );
		body.appendChild( d );
	} );

	var earlierList = h( 'div', { 'class': 'earlier' } );
	var earlierBox = h( 'details', { 'class': 'group' }, [ h( 'summary', { text: T.earlier } ), h( 'p', { 'class': 'note', text: T.earlierNote } ), earlierList ] );
	body.appendChild( earlierBox );
	body.appendChild( h( 'p', { 'class': 'more' }, [ h( 'a', { href: C.settings, text: T.more } ) ] ) );

	// Put an earlier look in the panel. Nothing is saved until Save.
	function bring( look ) {
		var lost = [];
		Object.keys( look.scopes ).forEach( function ( id ) {
			var old = look.scopes[ id ];
			if ( ! now[ id ] ) {
				lost.push( id );
				return;
			}
			var next = Object.assign( {}, now[ id ] );
			Object.keys( next ).forEach( function ( k ) {
				if ( k.indexOf( 'c_' ) === 0 ) {
					delete next[ k ];
				}
			} );
			now[ id ] = Object.assign( next, old );
		} );
		changed();
		return ! lost.length;
	}
	function earlier() {
		// Only looks this page can show: a style used elsewhere is brought back from a page that uses it.
		var list = C.earlier.filter( function ( e ) {
			return Object.keys( e.scopes ).every( function ( id ) { return now[ id ]; } );
		} );
		earlierBox.hidden = ! list.length;
		earlierList.textContent = '';
		list.forEach( function ( e ) {
			var id = Object.keys( e.scopes ).filter( isStyle )[ 0 ], v = e.scopes[ id ] || now.main, pal = palette( v );
			var names = Object.keys( e.scopes ).map( function ( s ) { return C.scopes[ s ].label; } ).join( ', ' );
			var b = h( 'button', { type: 'button' }, [
				h( 'i', { 'aria-hidden': 'true', style: 'background:' + pal.bg + ';color:' + pal.text + ';--g:' + gradient( pal, v ), text: 'Aa' } ),
				h( 'span', {}, [ h( 'b', { text: T.until.replace( '%s', e.when ) } ), h( 'small', { text: names } ) ] )
			] );
			b.addEventListener( 'click', function () {
				bring( e );
				if ( id ) {
					cur = id;
					sync();
				}
				marker.blocks();
			} );
			earlierList.appendChild( b );
		} );
	}

	/* ---------- Keeping it all in step ---------- */
	function tell( name, detail ) {
		document.dispatchEvent( new CustomEvent( name, { detail: Object.assign( { now: now, page: page, palette: palette( now.main ) }, detail ) } ) );
	}
	function sync() {
		fields.forEach( function ( f ) {
			f.sync( val( scopeFor( f ), f.key ) );
			f.row.hidden = WHEN[ f.key ] ? ! WHEN[ f.key ]() : false;
		} );
		presetRow.childNodes.forEach( function ( b ) {
			b.setAttribute( 'aria-checked', b.getAttribute( 'data-preset' ) === now[ cur ].preset ? 'true' : 'false' );
		} );
		if ( scopeSel ) {
			scopeSel.value = cur;
			scopeNote.textContent = cur === 'main' ? T.mainNote : T.styleNote.replace( '%s', C.scopes[ cur ].label );
		}
		toggle.style.setProperty( '--g', gradient( palette( now[ cur ] ), now[ cur ] ) );
	}
	function footer( words, undo ) {
		var open = unsaved(), ids = Object.keys( open );
		saveBtn.disabled = ! ids.length;
		toggle.classList.toggle( 'has-changes', ids.length > 0 );
		status.classList.toggle( 'is-open', ids.length > 0 );
		if ( ! words ) {
			words = ! ids.length ? T.noChanges : styles.length > 1 || ids.length > 1 ? T.willSave.replace( '%s', ids.map( function ( id ) { return open[ id ].label; } ).join( ', ' ) ) : T.unsaved;
		}
		status.textContent = words;
		if ( undo ) {
			status.appendChild( document.createTextNode( ' ' ) );
			status.appendChild( btn( 'link', T.undo, undo ) );
		}
	}
	function changed() {
		draw();
		redraw();
		loadFonts();
		sync();
		var open = unsaved();
		kept = store( KEEP, Object.keys( open ).length ? open : null );
		footer();
		tell( 'lamtd:look', {} );
	}
	var kept = true; // Whether unsaved changes survive going to another page.

	var noteEl = null;
	// One small message at a time, under the field it is about.
	function note( words, f, link ) {
		if ( noteEl ) {
			noteEl.remove();
			noteEl = null;
		}
		if ( ! words ) {
			return;
		}
		noteEl = h( 'p', { 'class': 'note missing', role: 'status', text: words + ' ' } );
		if ( link ) {
			noteEl.appendChild( link );
		}
		if ( f ) {
			( f.row.closest( '.colours' ) || f.row ).insertAdjacentElement( 'afterend', noteEl );
		} else {
			foot.insertBefore( noteEl, status );
		}
	}

	/* ---------- Showing what a setting changes ---------- */
	var marker = window.lamtdMarker( {
		blocks: function () { return blocks( cur ); },
		owns: function ( el ) {
			var b = el.closest( '.lamtd' );
			return ! b || scopeOf( b ) === cur || el.hasAttribute( 'data-lamtdp-map' );
		},
		panel: function () { return panel.hidden ? null : panel.getBoundingClientRect(); },
		tryOn: function ( v ) {
			var swap = {};
			swap[ cur ] = v;
			draw( v ? swap : null );
		}
	} );
	// The current look with this one setting at another value.
	function other( f ) {
		var v = copy( now[ cur ] ), is = val( cur, f.key );
		if ( f.type === 'colour' ) {
			v[ f.key ] = String( is || follows( f ) ).toLowerCase() === '#12b76a' ? '#e11d48' : '#12b76a';
		} else if ( f.type === 'range' ) {
			v[ f.key ] = +is > ( f.min + f.max ) / 2 ? f.min : f.max;
		} else if ( f.type === 'choice' ) {
			v[ f.key ] = f.choices.filter( function ( c ) { return c[ 0 ] !== is; } )[ 0 ][ 0 ];
		} else if ( f.type === 'font' ) {
			v[ f.key ] = is === 'Courier New' ? 'Georgia' : 'Courier New';
		}
		return v;
	}
	function reveal( f, quiet ) {
		if ( panel.hidden || body.inert || ( f.scope && ! f.mark ) ) {
			return;
		}
		var found = marker.reveal( scopeFor( f ) + f.key, f.mark || '', f.mark ? null : other( f ) ), link = null;
		if ( ! found && ! quiet ) {
			if ( C.list && ! document.querySelector( '.lamtd-list' ) ) {
				link = h( 'a', { href: C.list, text: T.seeList } );
			}
			note( T.missing, f, link );
		} else {
			note( '' );
		}
	}

	/* ---------- Save, cancel, undo ---------- */
	var busy = false;
	function save( undoing ) {
		var open = unsaved(), changes = {};
		if ( busy || ! Object.keys( open ).length ) {
			return;
		}
		Object.keys( open ).forEach( function ( id ) {
			changes[ id ] = open[ id ].changes;
		} );
		busy = true;
		hush();
		panel.classList.add( 'is-busy' );
		body.inert = true;
		saveBtn.disabled = cancelBtn.disabled = true;
		status.textContent = T.saving;
		fetch( C.rest, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce },
			body: JSON.stringify( { changes: changes } )
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw j;
				}
				return j;
			} );
		} ).then( function ( j ) {
			done();
			Object.keys( j.values ).forEach( function ( id ) {
				if ( now[ id ] ) {
					saved[ id ] = copy( j.values[ id ] );
					now[ id ] = copy( j.values[ id ] );
				}
			} );
			away = {};
			C.earlier = j.earlier;
			changed();
			earlier();
			var last = C.earlier[ 0 ];
			footer( undoing ? T.undone : T.saved, undoing || ! last ? null : function () {
				if ( bring( last ) ) {
					save( true );
				}
			} );
			note( j.warning );
			if ( ! undoing && ! calm.matches ) {
				panel.classList.add( 'is-saved' );
				setTimeout( function () { panel.classList.remove( 'is-saved' ); }, 1300 );
			}
		} ).catch( function ( e ) {
			done();
			var code = e && e.code || '', status = e && e.data && e.data.status;
			footer( code === 'lamtd_no_style' ? e.message : status === 401 || status === 403 ? T.expired : T.failed );
		} );
		function done() {
			busy = false;
			panel.classList.remove( 'is-busy' );
			body.inert = false;
			cancelBtn.disabled = false;
		}
	}
	function throwAway() {
		away = {};
		Object.keys( now ).forEach( function ( id ) {
			now[ id ] = copy( saved[ id ] );
		} );
		changed();
	}

	// A question over the foot of the panel. `go` is where a link was leading, if that is what asked.
	var asking = null;
	function hush() {
		if ( asking ) {
			asking.remove();
			asking = null;
		}
		panel.classList.remove( 'is-asking' );
		body.inert = panel.hidden;
	}
	function ask( go ) {
		hush();
		var stay = btn( 'btn', T.keep, function () {
			hush();
			saveBtn.focus();
		} );
		asking = h( 'div', { 'class': 'ask', role: 'alertdialog', 'aria-label': T.ask }, [
			h( 'p', { text: go ? T.askLeave : T.ask } ),
			h( 'div', { 'class': 'acts' }, [
				stay,
				btn( 'btn btn--bad', go ? T.leave : T.throw, function () {
					hush();
					throwAway();
					if ( go ) {
						leaving = true;
						location.href = go;
					} else {
						setOpen( false );
					}
				} ),
				go ? null : btn( 'btn btn--save', T.save, function () { save( false ); } )
			] )
		] );
		place.mini = false;
		setPlace( true );
		body.inert = true;
		panel.classList.add( 'is-asking' );
		foot.appendChild( asking );
		stay.focus();
	}
	function leave() {
		if ( busy ) {
			return;
		}
		if ( dirty() ) {
			ask();
		} else {
			setOpen( false );
		}
	}
	// Pages on this site keep unsaved changes; anything else would lose them.
	var leaving = false;
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( 'a[href]' );
		leaving = false;
		if ( ! a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || a.hasAttribute( 'download' ) || ( a.target && a.target !== '_self' ) || ! /^https?:$/.test( a.protocol ) || ! dirty() ) {
			return;
		}
		if ( a.origin === location.origin && kept ) {
			leaving = true;
			setTimeout( function () { leaving = false; }, 4000 );
			return;
		}
		if ( a.origin !== location.origin ) {
			e.preventDefault();
			setOpen( true, true );
			ask( a.href );
		}
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! leaving && dirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ---------- Moving the panel ----------
	 * Tablets and computers: drag the header to put the panel anywhere on screen.
	 * Phones: the panel is a sheet, and dragging its header makes it taller or shorter.
	 * Either way it can shrink to just its header. The place is kept while the tab is open. */
	var sheet = window.matchMedia( '(max-width: 639px)' ), EDGE = 8;
	var place = Object.assign( { x: null, y: null, h: null, mini: false }, stored( PLACE ) || {} );
	function between( n, lo, hi ) {
		return Math.max( lo, Math.min( n, hi ) );
	}
	function tallest() {
		return Math.round( window.innerHeight * 0.88 );
	}
	function setPlace( keep ) {
		var phone = sheet.matches, moved = ! phone && place.x !== null, st = panel.style;
		panel.classList.toggle( 'is-mini', place.mini );
		panel.classList.toggle( 'is-moved', moved );
		st.height = phone && ! place.mini && place.h ? Math.min( place.h, tallest() ) + 'px' : '';
		if ( moved && ! panel.hidden ) {
			// Always wholly on screen, also after the tablet is turned. The chosen spot itself is kept.
			st.left = between( place.x, EDGE, Math.max( EDGE, document.documentElement.clientWidth - panel.offsetWidth - EDGE ) ) + 'px';
			st.top = between( place.y, EDGE, Math.max( EDGE, window.innerHeight - panel.offsetHeight - EDGE ) ) + 'px';
		} else if ( ! moved ) {
			st.left = st.top = '';
		}
		mini.setAttribute( 'aria-expanded', place.mini ? 'false' : 'true' );
		mini.setAttribute( 'aria-label', place.mini ? T.grow : T.shrink );
		grip.setAttribute( 'aria-label', phone ? T.resize : T.move );
		if ( keep ) {
			store( PLACE, place );
		}
	}
	mini.addEventListener( 'click', function () {
		place.mini = ! place.mini;
		setPlace( true );
	} );
	var drag = null;
	head.addEventListener( 'pointerdown', function ( e ) {
		if ( drag || ( e.pointerType === 'mouse' && e.button !== 0 ) || e.target.closest( '.round' ) ) {
			return;
		}
		if ( moving ) {
			moving.stop();
		}
		var r = panel.getBoundingClientRect();
		drag = { id: e.pointerId, x: e.clientX, y: e.clientY, left: r.left, top: r.top, h: r.height, on: false };
		head.setPointerCapture( e.pointerId );
	} );
	head.addEventListener( 'pointermove', function ( e ) {
		if ( ! drag || e.pointerId !== drag.id ) {
			return;
		}
		var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
		if ( ! drag.on ) {
			if ( Math.abs( dx ) + Math.abs( dy ) < 5 ) {
				return; // A tap, not a drag.
			}
			drag.on = true;
			panel.classList.add( 'is-dragging' );
		}
		if ( sheet.matches ) {
			place.mini = false;
			place.h = between( drag.h - dy, head.offsetHeight, tallest() );
		} else {
			place.x = drag.left + dx;
			place.y = drag.top + dy;
		}
		setPlace( false );
	} );
	function drop( e ) {
		if ( ! drag || e.pointerId !== drag.id ) {
			return;
		}
		var was = drag;
		drag = null;
		panel.classList.remove( 'is-dragging' );
		if ( ! was.on ) {
			if ( e.type === 'pointerup' && place.mini ) {
				place.mini = false;
				setPlace( true );
			}
			return;
		}
		if ( sheet.matches ) {
			// Pulled almost all the way down: leave just the header. It opens at its usual height next time.
			if ( place.h < head.offsetHeight + 130 ) {
				place.mini = true;
				place.h = null;
			}
		} else {
			var r = panel.getBoundingClientRect();
			place.x = r.left;
			place.y = r.top;
		}
		setPlace( true );
	}
	head.addEventListener( 'pointerup', drop );
	head.addEventListener( 'pointercancel', drop );
	grip.addEventListener( 'keydown', function ( e ) {
		var to = { ArrowLeft: [ -1, 0 ], ArrowRight: [ 1, 0 ], ArrowUp: [ 0, -1 ], ArrowDown: [ 0, 1 ] }[ e.key ], r = panel.getBoundingClientRect();
		if ( ! to ) {
			return;
		}
		e.preventDefault();
		if ( sheet.matches ) {
			place.mini = false;
			place.h = between( r.height - to[ 1 ] * 40, 220, tallest() );
		} else {
			place.x = r.left + to[ 0 ] * 24;
			place.y = r.top + to[ 1 ] * 24;
			setPlace( false );
			r = panel.getBoundingClientRect();
			place.x = r.left;
			place.y = r.top;
		}
		setPlace( true );
	} );
	window.addEventListener( 'resize', function () { setPlace( false ); } );
	// Opening a section can make the panel taller: keep its foot on screen.
	panel.addEventListener( 'toggle', function () { setPlace( false ); }, true );

	/* The panel grows out of the Customize button, and folds back into it. */
	var moving = null;
	function morph( open, after ) {
		var t = toggle.getBoundingClientRect(), p = panel.getBoundingClientRect();
		var small = {
			transform: 'translate(' + ( t.right - p.right ) + 'px,' + ( t.bottom - p.bottom ) + 'px)',
			clipPath: 'inset(' + Math.max( 0, p.height - t.height ) + 'px 0px 0px ' + Math.max( 0, p.width - t.width ) + 'px round ' + t.height / 2 + 'px)'
		};
		var full = { transform: 'translate(0,0)', clipPath: 'inset(0px 0px 0px 0px round 22px)' };
		var all = [ panel.animate( open ? [ small, full ] : [ full, small ], { duration: open ? 520 : 300, easing: open ? 'cubic-bezier(.2,.9,.2,1)' : 'cubic-bezier(.5,0,.3,1)', fill: 'both' } ) ];
		// The button's rainbow washes over the panel and clears.
		all.push( wash.animate( { opacity: open ? [ 1, 0.85, 0 ] : [ 0, 1 ] }, { duration: open ? 460 : 260, easing: 'ease-out', fill: 'both' } ) );
		if ( open ) {
			Array.prototype.slice.call( body.children, 0, 8 ).forEach( function ( k, i ) {
				all.push( k.animate( [ { opacity: 0, transform: 'translateY(22px)' }, { opacity: 1, transform: 'none' } ], { duration: 420, delay: 130 + i * 45, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' } ) );
			} );
		}
		var run = { stop: function () {
			moving = null;
			all.forEach( function ( a ) { a.cancel(); } );
			panel.classList.remove( 'is-morphing' );
		} };
		moving = run;
		panel.classList.add( 'is-morphing' );
		all[ 0 ].onfinish = function () {
			if ( moving !== run ) {
				return;
			}
			if ( after ) {
				after();
			}
			run.stop();
		};
	}
	function setOpen( open, quick ) {
		var root = document.documentElement;
		if ( moving ) {
			moving.stop();
		}
		hush();
		quick = quick || calm.matches || ! panel.animate;
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		body.inert = ! open;
		if ( open ) {
			var was = panel.hidden;
			panel.hidden = false;
			place.mini = false;
			setPlace( true );
			if ( ! quick && was ) {
				morph( true );
			}
			root.classList.add( 'lamtd-cz-open' );
			toggle.classList.add( 'is-away' );
			return;
		}
		marker.stop(); // Any marks still showing dissolve with it.
		note( '' );
		var back = !! shadow.activeElement;
		var shut = function () {
			panel.hidden = true;
			root.classList.remove( 'lamtd-cz-open' );
			toggle.classList.remove( 'is-away' );
			setPlace( false );
			if ( back ) {
				toggle.focus( { preventScroll: true } );
			}
		};
		if ( quick ) {
			shut();
		} else {
			morph( false, shut );
		}
	}
	toggle.addEventListener( 'click', function () {
		setOpen( true );
		close.focus( { preventScroll: true } );
	} );
	close.addEventListener( 'click', leave );
	shadow.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'Escape' || panel.hidden ) {
			return;
		}
		if ( asking ) {
			hush();
			saveBtn.focus();
			return;
		}
		leave();
	} );

	/* ---------- Start ---------- */
	if ( FP ) {
		FP.google = function () { return val( 'main', 'google_fonts' ) !== '0'; };
		fetch( C.fonts ).then( function ( r ) { return r.json(); } ).then( function ( list ) {
			fontList = list;
			fields.forEach( function ( f ) {
				if ( f.attach ) {
					f.attach();
				}
			} );
			loadFonts();
			sync();
		} ).catch( function () { /* The names can still be typed. */ } );
	}
	// Add-ons' own floating buttons make room for this one.
	document.head.appendChild( h( 'style', { text: '.lamtdp-top{margin-bottom:70px!important}.lamtd-cz-open .lamtdp-top{opacity:0!important;pointer-events:none!important}' } ) );
	var link = h( 'link', { rel: 'stylesheet', href: C.css } );
	link.addEventListener( 'load', function () { host.style.display = ''; begin(); } );
	[ link, panel, toggle ].forEach( function ( el ) { shadow.appendChild( el ); } );
	document.documentElement.appendChild( host );

	function begin() {
		var before = stored( KEEP ), had = false;
		Object.keys( before || {} ).forEach( function ( id ) {
			had = true;
			if ( now[ id ] ) {
				Object.keys( before[ id ].changes ).forEach( function ( k ) {
					if ( before[ id ].changes[ k ] === '' && k.indexOf( 'c_' ) === 0 ) {
						delete now[ id ][ k ];
					} else {
						now[ id ][ k ] = before[ id ].changes[ k ];
					}
				} );
			} else {
				away[ id ] = before[ id ];
			}
		} );
		earlier();
		changed();
		if ( had && dirty() ) {
			setOpen( true, true );
			footer( T.restored );
		} else if ( /[?&]lamtd_customize=/.test( location.search ) ) {
			setOpen( true );
		}
	}
}() );
