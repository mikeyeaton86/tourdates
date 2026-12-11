/**
 * Gobo Tour Dates Pro: Squad up. Start a squad for a show, invite friends with a link,
 * see who's in and who has tickets, and chat in the squad room.
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Gobo Lite plays these in as they come into view).
	( window.gobotdPlayInMore = window.gobotdPlayInMore || [] ).push( [ '.gobotdp-sq__head, .gobotdp-sq__card, .gobotdp-sq__steps > li, .gobotdp-sq__mine', { step: 80 } ] );

	var C = window.GOBOTDP_SQUAD || { rest: '', i18n: {} }, L = C.i18n || {};
	var KEY = 'gobotdp_squads';
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var room = null;

	/* ------------------------------------------------------------ storage */

	function mine() {
		try {
			return JSON.parse( localStorage.getItem( KEY ) || '{}' ) || {};
		} catch ( e ) {
			return {};
		}
	}
	function keep( code, data ) {
		var all = mine();
		if ( data ) {
			all[ code ] = Object.assign( all[ code ] || {}, data );
		} else {
			delete all[ code ];
		}
		try {
			localStorage.setItem( KEY, JSON.stringify( all ) );
		} catch ( e ) {}
		return all;
	}

	/* ------------------------------------------------------------ helpers */

	function api( method, path, body, token ) {
		if ( window.gobotdpPreviewRest ) {
			return window.gobotdpPreviewRest( path, body, method, token );
		}
		var url = C.rest + path, opt = { method: method, headers: {} };
		if ( token ) {
			opt.headers[ 'X-Gobo-Squad' ] = token;
		}
		if ( 'GET' === method && token ) {
			// Members' reads must never come from a page cache, or a fresh join looks like it failed.
			body = Object.assign( {}, body || {}, { _: Date.now() } );
			opt.cache = 'no-store';
		}
		if ( 'GET' === method && body ) {
			url += ( url.indexOf( '?' ) > -1 ? '&' : '?' ) + new URLSearchParams( body ).toString();
		} else if ( body ) {
			opt.headers[ 'Content-Type' ] = 'application/json';
			opt.body = JSON.stringify( body );
		}
		return fetch( url, opt ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					var e = new Error( j && j.message ? j.message : L.failed );
					e.code = j && j.code;
					throw e;
				}
				return j;
			} );
		} );
	}
	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( null != text ) {
			n.textContent = text;
		}
		return n;
	}
	function fmt( s ) {
		var a = [].slice.call( arguments, 1 ), i = 0;
		return String( s || '' ).replace( /%(\d\$)?[sd]/g, function ( m, pos ) {
			return pos ? a[ parseInt( pos, 10 ) - 1 ] : a[ i++ ];
		} );
	}
	function initial( name ) {
		var m = String( name || '?' ).trim().match( /\S/u );
		return m ? m[ 0 ].toUpperCase() : '?';
	}
	function face( p, size ) {
		var f = el( 'span', 'gobotdp-sq__face' + ( p.tickets ? ' has-tix' : '' ) + ( p.you ? ' is-you' : '' ), initial( p.name ) );
		f.style.setProperty( '--h', p.hue );
		if ( size ) {
			f.style.setProperty( '--s', size + 'px' );
		}
		f.title = p.name;
		return f;
	}
	function ago( t ) {
		var s = Math.max( 0, Date.now() / 1000 - t );
		if ( s < 60 ) {
			return L.now || 'now';
		}
		if ( s < 3600 ) {
			return fmt( L.min, Math.floor( s / 60 ) );
		}
		if ( s < 86400 ) {
			return fmt( L.hr, Math.floor( s / 3600 ) );
		}
		return fmt( L.day, Math.floor( s / 86400 ) );
	}
	function codeFromUrl() {
		var m = /[?&]squad=([a-z0-9]{6,12})/i.exec( location.search );
		return m ? m[ 1 ].toLowerCase() : '';
	}

	/* ------------------------------------------------------------ "your squads" */

	function paintMine( box ) {
		var wrap = box.closest( '[data-gobotdp-squad]' ), show = wrap && wrap.getAttribute( 'data-show' ), all = mine(), codes = Object.keys( all );
		if ( show ) {
			codes = codes.filter( function ( c ) {
				return String( all[ c ].show ) === show;
			} );
		}
		box.textContent = '';
		box.hidden = ! codes.length;
		codes.forEach( function ( c, i ) {
			var s = all[ c ], b = el( 'button', 'gobotdp-sq__pill' );
			b.type = 'button';
			b.style.setProperty( '--i', i );
			var faces = el( 'span', 'gobotdp-sq__pill-faces' );
			( s.faces || [] ).slice( 0, 3 ).forEach( function ( p ) {
				faces.appendChild( face( p ) );
			} );
			b.appendChild( faces );
			var t = el( 'span', 'gobotdp-sq__pill-t' );
			t.appendChild( el( 'b', '', s.name ) );
			t.appendChild( el( 'small', '', [ s.date, s.city ].filter( Boolean ).join( ' · ' ) ) );
			b.appendChild( t );
			if ( s.unread ) {
				b.appendChild( el( 'i', 'gobotdp-sq__dot', String( s.unread ) ) );
			}
			b.appendChild( el( 'span', 'gobotdp-sq__pill-go', L.open || 'Open' ) );
			b.addEventListener( 'click', function () {
				open( c, b );
			} );
			box.appendChild( b );
		} );
	}
	function paintAllMine() {
		document.querySelectorAll( '[data-sq-mine]' ).forEach( paintMine );
	}

	/* ------------------------------------------------------------ start form */

	function bootStart( wrap ) {
		var btn = wrap.querySelector( '[data-sq-new]' ), form = wrap.querySelector( '[data-sq-start]' );
		if ( ! btn || ! form || form.gobotdpReady ) {
			return;
		}
		form.gobotdpReady = true;
		var crew = form.querySelector( '[data-sq-crew]' ), pick = form.querySelector( 'select[name=show]' ), touched = false;
		crew.addEventListener( 'input', function () {
			touched = true;
		} );
		if ( pick ) {
			var sync = function () {
				if ( ! touched ) {
					crew.value = pick.selectedOptions[ 0 ] ? pick.selectedOptions[ 0 ].getAttribute( 'data-crew' ) : '';
				}
			};
			pick.addEventListener( 'change', sync );
			sync();
		}
		btn.addEventListener( 'click', function () {
			var on = form.hidden;
			form.hidden = ! on;
			btn.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			btn.hidden = on;
			if ( on ) {
				form.classList.remove( 'is-in' );
				void form.offsetWidth;
				form.classList.add( 'is-in' );
				( form.querySelector( 'input[name=you]' ) || crew ).focus( { preventScroll: true } );
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var fd = new FormData( form ), msg = form.querySelector( '.gobotdp-sq__msg' ), go = form.querySelector( 'button[type=submit]' );
			var body = { show: fd.get( 'show' ), name: fd.get( 'name' ), you: fd.get( 'you' ), website: fd.get( 'website' ) || '' };
			go.disabled = true;
			msg.textContent = '';
			api( 'POST', 'squads', body ).then( function ( r ) {
				keep( r.code, { token: r.token, show: body.show, name: body.name } );
				form.reset();
				form.hidden = true;
				btn.setAttribute( 'aria-expanded', 'false' );
				btn.hidden = false;
				open( r.code, btn, true );
			} ).catch( function ( err ) {
				msg.textContent = err.message || L.failed;
			} ).then( function () {
				go.disabled = false;
			} );
		} );
	}

	/* ------------------------------------------------------------ the room */

	function layer() {
		var l = document.querySelector( '[data-gobotdp-squad-layer]' );
		if ( ! l ) {
			l = el( 'div', 'gobotd gobotdp-sq-layer' );
			l.setAttribute( 'data-gobotdp-squad-layer', '' );
			document.body.appendChild( l );
		}
		return l;
	}

	function close() {
		if ( ! room ) {
			return;
		}
		var r = room;
		room = null;
		clearInterval( r.timer );
		document.removeEventListener( 'keydown', r.onKey );
		r.root.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'gobotdp-sq-locked' );
		setTimeout( function () {
			r.root.remove();
		}, reduce ? 0 : 420 );
		if ( r.from && r.from.focus ) {
			r.from.focus( { preventScroll: true } );
		}
		if ( codeFromUrl() && history.replaceState ) {
			history.replaceState( null, '', location.pathname + location.search.replace( /([?&])squad=[^&]*&?/, '$1' ).replace( /[?&]$/, '' ) + location.hash );
		}
		paintAllMine();
	}

	// The room sits outside the list, so it takes the list's colours and fonts with it.
	var VARS = [ 'bg', 'surface', 'text', 'muted', 'line', 'accent', 'accent2', 'grad', 'grad1', 'grad2', 'grad3', 'grad4', 'font-head', 'font-body', 'font-btn', 'head-weight', 'head-case', 'tracking', 'btn-radius', 'radius', 'btn-bg', 'btn-text', 'st-out' ];
	function dress( l, from ) {
		var src = ( from && from.closest && from.closest( '.gobotd' ) ) || document.querySelector( '.gobotd[data-gobotdp-squad], [data-gobotdp-squad] .gobotd, .gobotd:not(.gobotdp-sq-layer)' );
		if ( ! src ) {
			return;
		}
		var cs = getComputedStyle( src );
		VARS.forEach( function ( v ) {
			var val = cs.getPropertyValue( '--gobotd-' + v );
			if ( val && val.trim() ) {
				l.style.setProperty( '--gobotd-' + v, val.trim() );
			}
		} );
		[ 'font-head', 'font-body', 'font-btn' ].forEach( function ( v ) {
			if ( ! cs.getPropertyValue( '--gobotd-' + v ).trim() ) {
				l.style.setProperty( '--gobotd-' + v, cs.fontFamily );
			}
		} );
	}

	function open( code, from, fresh ) {
		close();
		var l = layer();
		dress( l, from );
		var root = el( 'div', 'gobotdp-sq-room' );
		root.setAttribute( 'role', 'dialog' );
		root.setAttribute( 'aria-modal', 'true' );
		root.innerHTML = '<div class="gobotdp-sq-room__veil" data-x></div><div class="gobotdp-sq-room__panel"><div class="gobotdp-sq-room__grip" aria-hidden="true"></div><div class="gobotdp-sq-room__body"><div class="gobotdp-sq-room__load"><i></i><i></i><i></i></div></div></div>';
		l.appendChild( root );
		document.documentElement.classList.add( 'gobotdp-sq-locked' );
		requestAnimationFrame( function () {
			root.classList.add( 'is-open' );
		} );
		room = { code: code, root: root, body: root.querySelector( '.gobotdp-sq-room__body' ), from: from, last: 0, seen: {}, fresh: fresh, data: null };
		room.onKey = function ( e ) {
			if ( 'Escape' === e.key ) {
				close();
			}
		};
		document.addEventListener( 'keydown', room.onKey );
		root.querySelector( '[data-x]' ).addEventListener( 'click', close );
		swipeToClose( root );
		load( true );
	}

	function swipeToClose( root ) {
		var panel = root.querySelector( '.gobotdp-sq-room__panel' ), grip = root.querySelector( '.gobotdp-sq-room__grip' ), y0 = null, dy = 0;
		grip.addEventListener( 'pointerdown', function ( e ) {
			y0 = e.clientY;
			dy = 0;
			grip.setPointerCapture( e.pointerId );
			panel.style.transition = 'none';
		} );
		grip.addEventListener( 'pointermove', function ( e ) {
			if ( null === y0 ) {
				return;
			}
			dy = Math.max( 0, e.clientY - y0 );
			panel.style.transform = 'translateY(' + dy + 'px)';
		} );
		var end = function () {
			if ( null === y0 ) {
				return;
			}
			y0 = null;
			panel.style.transition = '';
			panel.style.transform = '';
			if ( dy > 110 ) {
				close();
			}
		};
		grip.addEventListener( 'pointerup', end );
		grip.addEventListener( 'pointercancel', end );
	}

	function token() {
		var s = mine()[ room.code ];
		return s ? s.token : '';
	}

	function load( first ) {
		if ( ! room ) {
			return;
		}
		var r = room;
		api( 'GET', 'squads/' + r.code, { after: first ? 0 : r.last }, token() ).then( function ( d ) {
			if ( room !== r ) {
				return;
			}
			if ( ! d.me && token() && token() !== r.joined ) {
				keep( r.code, null );
			}
			if ( ! d.me && r.joined && token() === r.joined ) {
				// Just joined but the answer is stale: ask again in a moment rather than show the form.
				setTimeout( function () {
					load( true );
				}, 800 );
				return;
			}
			r.data = d;
			if ( first || ! r.built || !! d.me !== r.member ) {
				build( d );
			} else {
				people( d );
			}
			if ( d.me ) {
				msgs( d.msgs, ! first );
				keep( r.code, { name: d.name, show: d.show.id, city: d.show.city, date: d.show.date, faces: d.people.slice( 0, 3 ), unread: 0 } );
				if ( ! r.timer ) {
					r.timer = setInterval( function () {
						if ( ! document.hidden ) {
							load( false );
						}
					}, 12000 );
				}
			}
		} ).catch( function ( err ) {
			if ( room !== r ) {
				return;
			}
			if ( first ) {
				r.body.textContent = '';
				var g = el( 'div', 'gobotdp-sq-room__gone' );
				g.appendChild( el( 'p', '', 'gobotdp_gone' === err.code ? L.gone : ( err.message || L.failed ) ) );
				var b = el( 'button', 'gobotd-btn', L.close );
				b.type = 'button';
				b.addEventListener( 'click', close );
				g.appendChild( b );
				r.body.appendChild( g );
				if ( 'gobotdp_gone' === err.code ) {
					keep( r.code, null );
				}
			}
		} );
	}

	function head( d ) {
		var h = el( 'header', 'gobotdp-sq-room__head' );
		var t = el( 'div', 'gobotdp-sq-room__t' );
		t.appendChild( el( 'h2', 'gobotdp-sq-room__name', d.name ) );
		var sub = el( 'a', 'gobotdp-sq-room__show' );
		sub.href = d.show.url;
		sub.textContent = [ d.show.date, d.show.city, d.show.title ].filter( Boolean ).join( ' · ' );
		t.appendChild( sub );
		h.appendChild( t );
		var x = el( 'button', 'gobotdp-sq-room__x' );
		x.type = 'button';
		x.setAttribute( 'aria-label', L.close );
		x.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		x.addEventListener( 'click', close );
		h.appendChild( x );
		return h;
	}

	function countdown( ts ) {
		var s = ts - Date.now() / 1000;
		if ( s <= 0 ) {
			return '';
		}
		var d = Math.floor( s / 86400 );
		return d > 0 ? d + 'd' : Math.floor( s / 3600 ) + 'h';
	}

	function build( d ) {
		var r = room;
		r.built = true;
		r.member = !! d.me;
		r.body.textContent = '';
		r.last = 0;
		r.seen = {};
		var panel = r.root.querySelector( '.gobotdp-sq-room__panel' );
		panel.classList.toggle( 'is-member', r.member );
		r.body.appendChild( head( d ) );

		var crew = el( 'section', 'gobotdp-sq-room__crew' );
		r.faces = el( 'div', 'gobotdp-sq-room__faces' );
		r.count = el( 'p', 'gobotdp-sq-room__count' );
		crew.appendChild( r.faces );
		var row = el( 'div', 'gobotdp-sq-room__row' );
		row.appendChild( r.count );
		var left = countdown( d.show.ts );
		if ( left ) {
			var cd = el( 'span', 'gobotdp-sq-room__cd' );
			cd.appendChild( el( 'b', '', left ) );
			cd.appendChild( document.createTextNode( ' ' + ( L.toGo || 'to go' ) ) );
			row.appendChild( cd );
		}
		crew.appendChild( row );
		r.body.appendChild( crew );

		if ( ! d.me ) {
			joinForm( d );
			people( d );
			return;
		}

		var acts = el( 'div', 'gobotdp-sq-room__acts' );
		var inv = el( 'button', 'gobotdp-sq-room__act is-invite' );
		inv.type = 'button';
		inv.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M15 8a3 3 0 1 0-3-3M9 11a4 4 0 1 0 0 .01M3 21c0-3.3 2.7-6 6-6s6 2.7 6 6M19 8v6M16 11h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		inv.appendChild( el( 'span', '', L.invite ) );
		inv.addEventListener( 'click', function () {
			invite( d, inv );
		} );
		var tix = el( 'button', 'gobotdp-sq-room__act is-tix' );
		tix.type = 'button';
		tix.setAttribute( 'role', 'switch' );
		tix.innerHTML = '<i class="gobotdp-sq-room__tick" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></i>';
		tix.appendChild( el( 'span', '', L.iHave ) );
		tix.addEventListener( 'click', function () {
			var on = 'true' !== tix.getAttribute( 'aria-checked' );
			tix.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			if ( on ) {
				burst( tix );
			}
			var me = r.data.people.filter( function ( p ) {
				return p.you;
			} )[ 0 ];
			if ( me ) {
				me.tickets = on;
				people( r.data );
			}
			api( 'POST', 'squads/' + r.code, { do: 'tickets', on: on ? 1 : 0 }, token() ).catch( function () {} );
		} );
		r.tix = tix;
		acts.appendChild( inv );
		acts.appendChild( tix );
		r.body.appendChild( acts );

		var chat = el( 'section', 'gobotdp-sq-room__chat' );
		chat.setAttribute( 'aria-live', 'polite' );
		r.list = el( 'ol', 'gobotdp-sq-room__list' );
		r.empty = el( 'p', 'gobotdp-sq-room__empty', L.empty );
		chat.appendChild( r.empty );
		chat.appendChild( r.list );
		r.chat = chat;
		r.body.appendChild( chat );

		var form = el( 'form', 'gobotdp-sq-room__say' );
		var ta = el( 'textarea' );
		ta.rows = 1;
		ta.maxLength = 500;
		ta.placeholder = L.say;
		ta.setAttribute( 'aria-label', L.say );
		var send = el( 'button', 'gobotdp-sq-room__send' );
		send.type = 'submit';
		send.setAttribute( 'aria-label', L.send );
		send.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 12l16-8-6 16-2.5-6.5L4 12z" fill="currentColor"/></svg>';
		form.appendChild( ta );
		form.appendChild( send );
		var grow = function () {
			ta.style.height = 'auto';
			ta.style.height = Math.min( 120, ta.scrollHeight ) + 'px';
			form.classList.toggle( 'has-text', !! ta.value.trim() );
		};
		ta.addEventListener( 'input', grow );
		ta.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				form.requestSubmit ? form.requestSubmit() : form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var body = ta.value.trim();
			if ( ! body ) {
				return;
			}
			ta.value = '';
			grow();
			var temp = { id: 'tmp' + Date.now(), who: r.data.me, body: body, at: Date.now() / 1000, sending: true };
			msgs( [ temp ], true );
			api( 'POST', 'squads/' + r.code, { do: 'say', body: body }, token() ).then( function ( res ) {
				var li = r.list.querySelector( '[data-id="' + temp.id + '"]' );
				if ( li ) {
					li.setAttribute( 'data-id', res.id );
					li.classList.remove( 'is-sending' );
					r.seen[ res.id ] = 1;
					r.last = Math.max( r.last, res.id );
					if ( res.held ) {
						li.classList.add( 'is-held' );
						li.querySelector( '.gobotdp-sq-room__bub' ).appendChild( el( 'small', 'gobotdp-sq-room__held', L.held ) );
					}
				}
			} ).catch( function ( err ) {
				var li = r.list.querySelector( '[data-id="' + temp.id + '"]' );
				if ( li ) {
					li.classList.add( 'is-failed' );
					li.querySelector( '.gobotdp-sq-room__bub' ).appendChild( el( 'small', 'gobotdp-sq-room__held', err.message || L.failed ) );
				}
			} );
		} );
		r.body.appendChild( form );

		var foot = el( 'footer', 'gobotdp-sq-room__foot' );
		var leave = el( 'button', 'gobotdp-sq-room__leave', L.leave );
		leave.type = 'button';
		leave.addEventListener( 'click', function () {
			if ( ! leave.classList.contains( 'is-sure' ) ) {
				leave.classList.add( 'is-sure' );
				leave.textContent = ( L.sure || 'Tap again to leave' );
				return;
			}
			api( 'POST', 'squads/' + r.code, { do: 'leave' }, token() ).catch( function () {} );
			keep( r.code, null );
			close();
		} );
		foot.appendChild( leave );
		r.body.appendChild( foot );

		people( d );
		if ( r.fresh ) {
			r.fresh = false;
			setTimeout( function () {
				invite( d, inv, true );
			}, reduce ? 0 : 520 );
		}
		if ( window.matchMedia( '(min-width: 700px)' ).matches ) {
			setTimeout( function () {
				ta.focus( { preventScroll: true } );
			}, 450 );
		}
	}

	function joinForm( d ) {
		var r = room, f = el( 'form', 'gobotdp-sq-room__join' );
		f.appendChild( el( 'h3', '', fmt( L.joinT, d.name ) ) );
		f.appendChild( el( 'p', '', d.full ? L.full : L.joinB ) );
		if ( ! d.full ) {
			var lab = el( 'label' ), inp = el( 'input' );
			lab.appendChild( el( 'span', '', L.yourName ) );
			inp.name = 'name';
			inp.maxLength = 30;
			inp.required = true;
			inp.autocomplete = 'given-name';
			lab.appendChild( inp );
			f.appendChild( lab );
			var b = el( 'button', 'gobotd-btn', L.join );
			b.type = 'submit';
			f.appendChild( b );
			var m = el( 'p', 'gobotdp-sq__msg' );
			m.setAttribute( 'role', 'status' );
			f.appendChild( m );
			f.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				b.disabled = true;
				api( 'POST', 'squads/' + r.code, { do: 'join', name: inp.value }, '' ).then( function ( res ) {
					if ( ! res || ! res.token ) {
						throw new Error( L.failed );
					}
					r.joined = res.token;
					keep( r.code, { token: res.token, show: d.show.id, name: d.name } );
					load( true );
				} ).catch( function ( err ) {
					m.textContent = err.message || L.failed;
					b.disabled = false;
				} );
			} );
			setTimeout( function () {
				inp.focus( { preventScroll: true } );
			}, 450 );
		}
		r.body.appendChild( f );
	}

	function people( d ) {
		var r = room;
		if ( ! r || ! r.faces ) {
			return;
		}
		var have = {};
		r.faces.querySelectorAll( '[data-p]' ).forEach( function ( n ) {
			have[ n.getAttribute( 'data-p' ) ] = n;
		} );
		var keepIds = {}, order = d.people.filter( function ( p ) {
			return p.you;
		} ).concat( d.people.filter( function ( p ) {
			return ! p.you;
		} ) );
		order.forEach( function ( p, i ) {
			keepIds[ p.id ] = 1;
			var n = have[ p.id ];
			var label = ( p.you ? L.you : p.name ) + ( p.owner ? ' · ' + L.owner : '' ) + ' · ' + ( p.tickets ? L.tickets : L.noTix );
			if ( ! n ) {
				n = el( 'div', 'gobotdp-sq-room__p' );
				n.setAttribute( 'data-p', p.id );
				n.style.setProperty( '--i', i );
				n.appendChild( face( p, 44 ) );
				n.appendChild( el( 'span', 'gobotdp-sq-room__pn', p.you ? L.you : p.name ) );
				r.faces.appendChild( n );
			}
			if ( p.you && r.faces.firstChild !== n ) {
				r.faces.insertBefore( n, r.faces.firstChild );
			}
			n.title = label;
			n.setAttribute( 'aria-label', label );
			n.querySelector( '.gobotdp-sq__face' ).classList.toggle( 'has-tix', !! p.tickets );
			if ( p.you && r.tix ) {
				r.tix.setAttribute( 'aria-checked', p.tickets ? 'true' : 'false' );
			}
		} );
		Object.keys( have ).forEach( function ( id ) {
			if ( ! keepIds[ id ] ) {
				have[ id ].remove();
			}
		} );
		var withTix = d.people.filter( function ( p ) {
			return p.tickets;
		} ).length;
		r.count.textContent = fmt( L.count, d.people.length, withTix );
		r.names = {};
		d.people.forEach( function ( p ) {
			r.names[ p.id ] = p;
		} );
	}

	function msgs( list, animate ) {
		var r = room;
		if ( ! r || ! r.list ) {
			return;
		}
		var nearBottom = r.chat.scrollHeight - r.chat.scrollTop - r.chat.clientHeight < 80;
		list.forEach( function ( m ) {
			if ( r.seen[ m.id ] ) {
				return;
			}
			r.seen[ m.id ] = 1;
			if ( 'number' === typeof m.id ) {
				r.last = Math.max( r.last, m.id );
			}
			var p = r.names[ m.who ] || { name: '?', hue: 0 }, mineMsg = m.who === r.data.me;
			var prev = r.list.lastElementChild;
			var li = el( 'li', 'gobotdp-sq-room__m' + ( mineMsg ? ' is-mine' : '' ) + ( m.sending ? ' is-sending' : '' ) + ( m.held ? ' is-held' : '' ) );
			li.setAttribute( 'data-id', m.id );
			li.setAttribute( 'data-who', m.who );
			if ( prev && prev.getAttribute( 'data-who' ) === String( m.who ) ) {
				li.classList.add( 'is-cont' );
			}
			if ( ! mineMsg ) {
				li.appendChild( face( p, 30 ) );
			}
			var bub = el( 'div', 'gobotdp-sq-room__bub' );
			if ( ! mineMsg ) {
				var nm = el( 'b', 'gobotdp-sq-room__who', p.name );
				nm.style.setProperty( '--h', p.hue );
				bub.appendChild( nm );
			}
			bub.appendChild( el( 'p', '', m.body ) );
			var meta = el( 'span', 'gobotdp-sq-room__at', ago( m.at ) );
			meta.setAttribute( 'data-at', m.at );
			bub.appendChild( meta );
			if ( m.held ) {
				bub.appendChild( el( 'small', 'gobotdp-sq-room__held', L.held ) );
			}
			if ( ! mineMsg ) {
				var rep = el( 'button', 'gobotdp-sq-room__rep', L.report );
				rep.type = 'button';
				rep.addEventListener( 'click', function () {
					api( 'POST', 'squads/' + r.code, { do: 'report', msg: m.id }, token() ).catch( function () {} );
					rep.replaceWith( el( 'small', 'gobotdp-sq-room__held', L.reported ) );
				} );
				bub.appendChild( rep );
			}
			li.appendChild( bub );
			if ( animate && ! reduce ) {
				li.classList.add( 'is-new' );
			}
			r.list.appendChild( li );
		} );
		r.empty.hidden = !! r.list.children.length;
		r.list.querySelectorAll( '[data-at]' ).forEach( function ( n ) {
			n.textContent = ago( parseFloat( n.getAttribute( 'data-at' ) ) );
		} );
		if ( nearBottom || ! animate || list.some( function ( m ) {
			return m.sending;
		} ) ) {
			r.chat.scrollTo( { top: r.chat.scrollHeight, behavior: animate && ! reduce ? 'smooth' : 'auto' } );
		}
	}

	function invite( d, btn, auto ) {
		var text = fmt( L.shareMsg, d.show.city ? d.show.city + ' (' + d.show.date + ')' : d.name );
		if ( ! auto && navigator.share && matchMedia( '(pointer: coarse)' ).matches ) {
			navigator.share( { title: d.name, text: text, url: d.url } ).catch( function () {} );
			return;
		}
		var done = function () {
			toast( L.copied );
			btn.classList.add( 'is-done' );
			setTimeout( function () {
				btn.classList.remove( 'is-done' );
			}, 1600 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( d.url ).then( done, function () {
				linkBox( d );
			} );
		} else {
			linkBox( d );
		}
	}

	function linkBox( d ) {
		var r = room, box = r.body.querySelector( '.gobotdp-sq-room__link' );
		if ( box ) {
			box.querySelector( 'input' ).select();
			return;
		}
		box = el( 'div', 'gobotdp-sq-room__link' );
		var inp = el( 'input' );
		inp.readOnly = true;
		inp.value = d.url;
		box.appendChild( inp );
		r.body.querySelector( '.gobotdp-sq-room__acts' ).after( box );
		inp.focus( { preventScroll: true } );
		inp.select();
	}

	function toast( text ) {
		if ( ! room ) {
			return;
		}
		var t = el( 'div', 'gobotdp-sq-room__toast', text );
		room.root.querySelector( '.gobotdp-sq-room__panel' ).appendChild( t );
		setTimeout( function () {
			t.classList.add( 'is-out' );
		}, 1600 );
		setTimeout( function () {
			t.remove();
		}, 2100 );
	}

	function burst( btn ) {
		if ( reduce ) {
			return;
		}
		for ( var i = 0; i < 10; i++ ) {
			var s = el( 'i', 'gobotdp-sq-room__spark' );
			var a = ( i / 10 ) * Math.PI * 2;
			s.style.setProperty( '--x', Math.cos( a ) * 34 + 'px' );
			s.style.setProperty( '--y', Math.sin( a ) * 26 + 'px' );
			s.style.setProperty( '--h', i * 36 );
			btn.appendChild( s );
			setTimeout( s.remove.bind( s ), 700 );
		}
	}

	/* ------------------------------------------------------------ boot */

	function boot() {
		document.querySelectorAll( '[data-gobotdp-squad]' ).forEach( bootStart );
		paintAllMine();
		var c = codeFromUrl();
		if ( c && ! room ) {
			open( c, null );
		}
	}
	window.gobotdpSquadBoot = boot;
	window.gobotdpSquadOpen = open;
	window.gobotdpSquadRefresh = function () {
		load( false );
	};
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
