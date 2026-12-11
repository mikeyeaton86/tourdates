/**
 * Gobo Tour Dates: "Paste set list" helper on the show edit screen.
 * Cleans up a song list copied from anywhere into the Set list box format:
 * one song per line, an "Encore" line before the encore, notes after a | sign.
 * Runs in the browser only; nothing is sent anywhere.
 */
( function () {
	'use strict';
	var L = window.gobotdPaste || {};
	var t = function ( k, d ) {
		return L[ k ] || d;
	};

	var ENC = /^[\s\-–—=*_~#:.()[\]]*(encore|bis|zugabe|rappel)(\s*(\d+|[ivx]+))?[\s\-–—=*_~#:.()[\]]*$/i;
	var ENC_PREFIX = /^\s*(e\d*\s*[.:)]|e\d+\s*[\-–]|encore\s*\d*\s*[:\-–—])\s*/i;
	var ENC_SUFFIX = /\s*[([]\s*encore\s*\d*\s*[)\]]\s*$/i;
	var JUNK = /^(play video|tape|intro tape|outro tape|song info|stats|edit( set ?list)?|add (a )?song|setlist|set ?list|main set|set\s*\d+|songs?|track( list)?|#|no\.?|title|song|time|duration|length|notes?)$/i;
	var NUM = /^\s*(?:#?\s*\d{1,3}\s*[.):\-–—]\s+|#\s*\d{1,3}\s+|[•·▪◦●○*\-–—>]+\s*)/;
	var TIME = /\s*[([]?\s*\d{1,2}:\d{2}(?::\d{2})?\s*[)\]]?\s*$/;
	var NOTE = /\s*[([]\s*([^()[\]]{1,80})\s*[)\]]\s*$/;
	var DASH_NOTE = /\s+[-–—]\s+((?:acoustic|piano|live debut|debut|tour debut|first time|snippet|cover|solo|extended|reprise|with |feat\.?|ft\.?|for )[^|]{0,70})$/i;

	function cells( line ) {
		if ( line.indexOf( '\t' ) === -1 ) {
			return null;
		}
		return line.split( '\t' ).map( function ( c ) {
			return c.trim();
		} ).filter( function ( c ) {
			return c !== '' && ! /^\d{1,3}\.?$/.test( c ) && ! /^\d{1,2}:\d{2}(:\d{2})?$/.test( c );
		} );
	}

	function clean( raw ) {
		var text = String( raw || '' ).replace( / /g, ' ' ).replace( /\r\n?/g, '\n' );
		var lines = text.split( '\n' );
		// One long line separated by commas, semicolons or slashes.
		if ( lines.filter( function ( l ) {
			return l.trim();
		} ).length === 1 ) {
			var one = lines.join( ' ' );
			var parts = one.split( /\s*(?:;|\s\/\s|,(?![^()]*\)))\s*/ );
			if ( parts.length > 2 ) {
				lines = parts;
			}
		}
		var main = [], encore = [], inEnc = false, seenEnc = false;
		// "1 Kites" style numbers without a dot are only removed when most lines are numbered that way,
		// so a song such as "10 Years Gone" keeps its name.
		var filled = lines.filter( function ( l ) {
			return l.trim();
		} );
		var bare = filled.filter( function ( l ) {
			return /^\s*\d{1,3}\s+\D/.test( l );
		} ).length >= Math.max( 2, filled.length * 0.6 );
		lines.forEach( function ( line ) {
			var name, note = '', isEnc = false, c = cells( line );
			if ( c ) {
				if ( ! c.length ) {
					return;
				}
				if ( /^e\d*$/i.test( c[ 0 ] ) && c.length > 1 ) {
					c.shift();
					isEnc = true;
				}
				name = c[ 0 ];
				note = c.slice( 1 ).join( ', ' );
			} else {
				name = line;
			}
			name = name.replace( /\s+/g, ' ' ).trim();
			if ( ! name ) {
				return;
			}
			if ( ENC.test( name ) ) {
				inEnc = true;
				seenEnc = true;
				return;
			}
			// A line that is only "(acoustic)" is a note on the song above it.
			var only = name.match( /^[([]\s*([^()[\]]{1,80})\s*[)\]]$/ );
			if ( only ) {
				var list = inEnc ? encore : main, last = list[ list.length - 1 ];
				if ( last && ! ENC.test( only[ 1 ] ) ) {
					last.note = last.note ? last.note + ', ' + only[ 1 ].trim() : only[ 1 ].trim();
					return;
				}
			}
			if ( ENC_PREFIX.test( name ) ) {
				name = name.replace( ENC_PREFIX, '' );
				isEnc = true;
			}
			if ( ENC_SUFFIX.test( name ) ) {
				name = name.replace( ENC_SUFFIX, '' );
				isEnc = true;
			}
			// An existing "Song | note" line keeps its note.
			var bar = name.indexOf( '|' );
			if ( bar > -1 ) {
				note = ( name.slice( bar + 1 ).trim() + ( note ? ', ' + note : '' ) ).trim();
				name = name.slice( 0, bar ).trim();
			}
			name = name.replace( NUM, '' );
			if ( bare ) {
				name = name.replace( /^\s*\d{1,3}\s+(?=\S)/, '' );
			}
			name = name.replace( TIME, '' ).trim();
			var m;
			while ( ( m = name.match( NOTE ) ) ) {
				note = m[ 1 ].trim() + ( note ? ', ' + note : '' );
				name = name.slice( 0, m.index ).trim();
			}
			m = name.match( DASH_NOTE );
			if ( m ) {
				note = m[ 1 ].trim() + ( note ? ', ' + note : '' );
				name = name.slice( 0, m.index ).trim();
			}
			name = name.replace( /^["'“”‘’]+|["'“”‘’]+$/g, '' ).replace( /\s*[-–—:]+$/, '' ).trim();
			if ( ! name || JUNK.test( name ) || name.length > 120 ) {
				return;
			}
			note = note.replace( /\s+/g, ' ' ).replace( /^[-–—,\s]+/, '' ).slice( 0, 80 );
			var item = { name: name, note: note };
			if ( inEnc || isEnc ) {
				seenEnc = true;
				encore.push( item );
			} else {
				main.push( item );
			}
		} );
		return { main: main, encore: encore, encoreSeen: seenEnc };
	}

	function toText( sl ) {
		var row = function ( it ) {
			return it.name + ( it.note ? ' | ' + it.note : '' );
		};
		var out = sl.main.map( row );
		if ( sl.encore.length ) {
			out.push( 'Encore' );
			out = out.concat( sl.encore.map( row ) );
		}
		return out.join( '\n' );
	}

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text ) {
			e.textContent = text;
		}
		return e;
	}

	function init( box ) {
		var area = box.querySelector( 'textarea[name="gobotd[setlist]"]' );
		if ( ! area || box.querySelector( '.gobotd-paste' ) ) {
			return;
		}
		var wrap = el( 'div', 'gobotd-paste' );
		var open = el( 'button', 'button gobotd-paste__open', t( 'open', 'Paste set list' ) );
		open.type = 'button';
		open.setAttribute( 'aria-expanded', 'false' );
		var panel = el( 'div', 'gobotd-paste__panel' );
		panel.hidden = true;
		var hint = el( 'p', 'gobotd-hint', t( 'hint', 'Paste a song list copied from anywhere: your notes, a set list website, a spreadsheet or an email. Numbers, times and bullets are removed, "Encore" lines start the encore, and words in brackets become notes.' ) );
		var input = el( 'textarea', 'gobotd-paste__in' );
		input.rows = 8;
		input.setAttribute( 'aria-label', t( 'label', 'Pasted set list' ) );
		input.placeholder = t( 'placeholder', '1. Kites (acoustic)\n2. Paper Moon 4:12\n…\nEncore:\n12. Satellite' );
		var preview = el( 'ol', 'gobotd-paste__out' );
		var sum = el( 'p', 'gobotd-paste__sum' );
		var acts = el( 'p', 'gobotd-paste__acts' );
		var rep = el( 'button', 'button button-primary', t( 'replace', 'Use this set list' ) );
		var add = el( 'button', 'button', t( 'append', 'Add to the end' ) );
		var cancel = el( 'button', 'button-link', t( 'cancel', 'Cancel' ) );
		[ rep, add, cancel ].forEach( function ( b ) {
			b.type = 'button';
			acts.appendChild( b );
		} );
		panel.appendChild( hint );
		panel.appendChild( input );
		panel.appendChild( sum );
		panel.appendChild( preview );
		panel.appendChild( acts );
		wrap.appendChild( open );
		wrap.appendChild( panel );
		area.parentNode.insertBefore( wrap, area );

		var current = { main: [], encore: [] };
		function render() {
			current = clean( input.value );
			preview.textContent = '';
			var n = 0;
			var addRow = function ( it, enc ) {
				n++;
				var li = el( 'li', enc ? 'is-enc' : '' );
				li.appendChild( el( 'span', 'gobotd-paste__n', String( n ) ) );
				li.appendChild( el( 'span', 'gobotd-paste__t', it.name ) );
				if ( it.note ) {
					li.appendChild( el( 'em', 'gobotd-paste__note', it.note ) );
				}
				preview.appendChild( li );
			};
			current.main.forEach( function ( it ) {
				addRow( it, false );
			} );
			if ( current.encore.length ) {
				preview.appendChild( el( 'li', 'gobotd-paste__enc', t( 'encore', 'Encore' ) ) );
				current.encore.forEach( function ( it ) {
					addRow( it, true );
				} );
			}
			var notes = current.main.concat( current.encore ).filter( function ( it ) {
				return it.note;
			} ).length;
			sum.textContent = n ? t( 'found', '%1$s songs, %2$s in the encore, %3$s with notes. Check the list, then use it.' ).replace( '%1$s', n ).replace( '%2$s', current.encore.length ).replace( '%3$s', notes ) : '';
			rep.disabled = add.disabled = ! n;
		}
		function close() {
			panel.hidden = true;
			open.setAttribute( 'aria-expanded', 'false' );
			input.value = '';
			render();
			open.focus();
		}
		function put( text ) {
			area.value = text;
			area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			area.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			area.classList.add( 'gobotd-paste__flash' );
			setTimeout( function () {
				area.classList.remove( 'gobotd-paste__flash' );
			}, 1200 );
		}
		open.addEventListener( 'click', function () {
			panel.hidden = ! panel.hidden;
			open.setAttribute( 'aria-expanded', panel.hidden ? 'false' : 'true' );
			if ( ! panel.hidden ) {
				input.focus();
			}
		} );
		input.addEventListener( 'input', render );
		rep.addEventListener( 'click', function () {
			if ( area.value.trim() && ! window.confirm( t( 'confirm', 'Replace the set list that is already there?' ) ) ) {
				return;
			}
			put( toText( current ) );
			close();
		} );
		add.addEventListener( 'click', function () {
			var old = splitSaved( area.value );
			put( toText( { main: old.main.concat( current.main ), encore: old.encore.concat( current.encore ) } ) );
			close();
		} );
		cancel.addEventListener( 'click', close );
		render();
	}

	// The saved Set list box format, read back into songs.
	function splitSaved( raw ) {
		var main = [], encore = [], inEnc = false;
		String( raw || '' ).split( /\r?\n/ ).forEach( function ( line ) {
			line = line.trim();
			if ( ! line ) {
				return;
			}
			if ( line === '---' || /^encore$/i.test( line ) ) {
				inEnc = true;
				return;
			}
			var b = line.split( '|' );
			var it = { name: b[ 0 ].trim(), note: b.length > 1 ? b.slice( 1 ).join( '|' ).trim() : '' };
			if ( it.name ) {
				( inEnc ? encore : main ).push( it );
			}
		} );
		return { main: main, encore: encore };
	}

	window.gobotdCleanSetlist = function ( raw ) {
		return toText( clean( raw ) );
	};

	function boot() {
		var box = document.getElementById( 'gobotd_setlist' );
		if ( box ) {
			init( box );
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
