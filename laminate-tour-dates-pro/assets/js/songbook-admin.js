/**
 * Laminate Tour Dates Pro: Songbook screen. Shows which service each link belongs to, and
 * matches a pasted list of links to songs. Nothing is saved until the artist presses Save.
 */
( function () {
	'use strict';
	var C = window.LAMTDP_SBA, T = C && C.i18n, card = document.querySelector( '[data-paste]' );
	if ( ! C ) {
		return;
	}

	function service( url ) {
		var host = '';
		try {
			host = new URL( url ).hostname.toLowerCase();
		} catch ( err ) {
			return '';
		}
		var keys = Object.keys( C.services );
		for ( var i = 0; i < keys.length; i++ ) {
			var hosts = C.services[ keys[ i ] ].hosts;
			for ( var j = 0; j < hosts.length; j++ ) {
				if ( host === hosts[ j ] || host.endsWith( '.' + hosts[ j ] ) ) {
					return keys[ i ];
				}
			}
		}
		return 'other';
	}

	function lines( box ) {
		return box.value.split( /\s+/ ).filter( Boolean );
	}

	// Name the services under a links box.
	function label( box ) {
		var out = box.parentNode.querySelector( '[data-links-names]' );
		if ( ! out ) {
			return;
		}
		out.replaceChildren();
		lines( box ).forEach( function ( u ) {
			var k = service( u ), s = document.createElement( 'span' );
			s.textContent = k ? C.services[ k ].name : u + ': ' + T.notlink;
			s.className = k ? '' : 'is-bad';
			out.appendChild( s );
		} );
	}
	var boxes = Array.prototype.slice.call( document.querySelectorAll( '[data-links]' ) );
	boxes.forEach( label );
	document.addEventListener( 'input', function ( e ) {
		if ( e.target.matches( '[data-links]' ) ) {
			label( e.target );
		}
	} );

	// A song on a release has that release's name and year, so the boxes to type them go away.
	function typed( sel ) {
		sel.closest( '.lamtdp-song__row' ).querySelectorAll( '[data-typed]' ).forEach( function ( l ) {
			l.hidden = !! sel.value;
		} );
	}
	document.querySelectorAll( '[data-release]' ).forEach( function ( sel ) {
		typed( sel );
		sel.addEventListener( 'change', function () {
			typed( sel );
		} );
	} );

	var find = document.querySelector( '[data-song-find]' ), songs = Array.prototype.slice.call( document.querySelectorAll( '[data-song]' ) );
	if ( find ) {
		find.addEventListener( 'input', function () {
			var q = find.value.trim().toLowerCase();
			songs.forEach( function ( el ) {
				el.hidden = el.dataset.song.indexOf( q ) < 0;
			} );
		} );
		find.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
			}
		} );
	}

	// One empty release at a time.
	var blanks = Array.prototype.slice.call( document.querySelectorAll( '[data-new]' ) );
	blanks.slice( 1 ).forEach( function ( el ) {
		el.hidden = true;
	} );
	blanks.forEach( function ( el, i ) {
		el.addEventListener( 'toggle', function () {
			if ( el.open && blanks[ i + 1 ] ) {
				blanks[ i + 1 ].hidden = false;
			}
		} );
	} );

	// Send only the songs that changed. See LAMTDP_Songbook::handle().
	function state( el ) {
		return JSON.stringify( Array.prototype.map.call( el.querySelectorAll( '[name]' ), function ( x ) {
			return 'checkbox' === x.type ? x.checked : x.value;
		} ) );
	}
	var before = songs.map( state );
	if ( songs.length ) {
		songs[ 0 ].closest( 'form' ).addEventListener( 'submit', function () {
			songs.forEach( function ( el, i ) {
				if ( state( el ) === before[ i ] ) {
					el.querySelectorAll( '[name]' ).forEach( function ( x ) {
						x.disabled = true;
					} );
				}
			} );
		} );
	}
	if ( ! card ) {
		return;
	}

	var paste = card.querySelector( 'textarea' ), go = card.querySelector( '[data-paste-go]' ),
		status = card.querySelector( '[data-paste-status]' ), left = card.querySelector( '[data-paste-left]' );

	function boxFor( kind, key ) {
		return boxes.filter( function ( b ) {
			return b.getAttribute( 'data-links' ) === kind + ':' + key;
		} )[ 0 ];
	}

	// Put a link in a song's box. Returns added, same or taken.
	function put( box, url, force ) {
		var svc = service( url ), all = lines( box ), old = all.filter( function ( u ) {
			return service( u ) === svc;
		} );
		if ( old.indexOf( url ) > -1 ) {
			return 'same';
		}
		if ( old.length && ! force ) {
			return 'taken';
		}
		box.value = all.filter( function ( u ) {
			return old.indexOf( u ) < 0;
		} ).concat( url ).join( '\n' );
		box.classList.add( 'is-new' );
		label( box );
		return 'added';
	}

	function picker( row ) {
		var sel = document.createElement( 'select' ), first = new Option( T.pick, '' );
		sel.add( first );
		sel.setAttribute( 'aria-label', T.pick + ': ' + ( row.title || row.url ) );
		[ [ 'song', T.songs ], [ 'rel', T.rels ] ].forEach( function ( g ) {
			var og = document.createElement( 'optgroup' );
			og.label = g[ 1 ];
			boxes.forEach( function ( b ) {
				var id = b.getAttribute( 'data-links' );
				if ( 0 === id.indexOf( g[ 0 ] + ':' ) && b.getAttribute( 'data-name' ) ) {
					og.appendChild( new Option( b.getAttribute( 'data-name' ), id ) );
				}
			} );
			if ( og.children.length ) {
				sel.appendChild( og );
			}
		} );
		if ( row.key ) {
			sel.value = row.kind + ':' + row.key;
		}
		return sel;
	}

	function ask( row, why ) {
		var li = document.createElement( 'li' ), text = document.createElement( 'span' ), b = document.createElement( 'b' ), em = document.createElement( 'em' );
		b.textContent = row.title || row.url;
		em.textContent = ( row.service ? C.services[ row.service ].name + ' · ' : '' ) + T[ why ];
		text.append( b, em );
		li.appendChild( text );
		if ( row.url ) {
			var sel = picker( row ), use = document.createElement( 'button' );
			use.type = 'button';
			use.className = 'button';
			use.textContent = T.use;
			use.addEventListener( 'click', function () {
				var box = boxes.filter( function ( x ) {
					return x.getAttribute( 'data-links' ) === sel.value;
				} )[ 0 ];
				if ( ! box ) {
					sel.focus();
					return;
				}
				if ( 'added' === put( box, row.url, true ) ) {
					count.added++;
				} else {
					count.same++;
				}
				li.remove();
				report();
			} );
			li.append( sel, use );
		}
		left.appendChild( li );
	}

	var count = { added: 0, same: 0 }, failed = false, extra = [];
	function report() {
		var out = [ T.added.replace( '%d', count.added ) ];
		if ( count.same ) {
			out.push( T.same.replace( '%d', count.same ) );
		}
		var help = left.querySelectorAll( 'button' ).length;
		if ( help ) {
			out.push( T.left.replace( '%d', help ) );
		}
		if ( failed ) {
			out.push( T.failed );
		}
		if ( count.added ) {
			out.push( T.save );
		}
		status.textContent = out.join( ' ' );
	}

	go.addEventListener( 'click', function () {
		var todo = paste.value.split( '\n' ).map( function ( l ) {
			return l.trim();
		} ).filter( Boolean ), total = todo.length, retry = [];
		if ( ! total ) {
			paste.focus();
			return;
		}
		count = { added: 0, same: 0 };
		failed = false;
		extra = [];
		left.replaceChildren();
		go.disabled = true;
		( function next() {
			var part = todo.splice( 0, C.batch );
			if ( ! part.length ) {
				go.disabled = false;
				paste.value = retry.join( '\n' );
				report();
				if ( extra.length ) {
					ask( { title: extra.join( ', ' ), url: '', service: '' }, 'extra' );
				}
				return;
			}
			status.textContent = T.busy.replace( '%1$d', total - todo.length ).replace( '%2$d', total );
			var body = new FormData();
			body.append( 'action', 'lamtdp_stream_find' );
			body.append( '_ajax_nonce', C.nonce );
			body.append( 'lines', part.join( '\n' ) );
			fetch( C.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
				return r.json();
			} ).then( function ( j ) {
				if ( ! j || ! j.success ) {
					throw j;
				}
				j.data.forEach( function ( row ) {
					if ( 'extra' === row.state ) {
						extra.push( row.title );
						return;
					}
					var box = 'match' === row.state && boxFor( row.kind, row.key );
					if ( ! box ) {
						ask( row, 'match' === row.state ? 'nomatch' : row.state );
						return;
					}
					var did = put( box, row.url );
					if ( 'taken' === did ) {
						ask( row, 'taken' );
					} else {
						count[ did ]++;
					}
				} );
			} ).catch( function () {
				failed = true;
				retry = retry.concat( part );
			} ).then( next );
		}() );
	} );
}() );
