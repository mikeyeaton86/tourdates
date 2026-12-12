/**
 * Gobo Pro: fan profile. Signs fans in by email link, shows their profile, and keeps
 * "I'm going" and squads in step across their devices.
 *
 * @package GoboTourDatesPro
 */
( function () {
	'use strict';
	var C = window.GOBOTDP_ME || { rest: '', i18n: {} };
	var L = C.i18n || {};
	var SQ = 'gobotdp_squads';

	/* ------------------------------------------------------------ helpers */

	function api( path, body ) {
		var method = body ? 'POST' : 'GET';
		if ( window.gobotdpPreviewRest ) {
			return window.gobotdpPreviewRest( path, body || null, method );
		}
		return fetch( C.rest + path, {
			method: method,
			credentials: 'same-origin',
			headers: body ? { 'Content-Type': 'application/json' } : {},
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw j;
				}
				return j;
			} );
		} );
	}
	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( null !== text && undefined !== text ) {
			e.textContent = text;
		}
		return e;
	}
	function fmt( s ) {
		var a = Array.prototype.slice.call( arguments, 1 ), i = 0;
		return String( s || '' ).replace( /%(\d)\$[sd]|%[sd]/g, function ( m, n ) {
			return n ? a[ n - 1 ] : a[ i++ ];
		} );
	}
	function signedIn() {
		return /(?:^|;\s*)gobotdp_in=1/.test( document.cookie ) || !! window.gobotdpPreviewSignedIn;
	}
	function store( k, v ) {
		try {
			if ( undefined === v ) {
				return localStorage.getItem( k );
			}
			if ( null === v ) {
				localStorage.removeItem( k );
			} else {
				localStorage.setItem( k, v );
			}
		} catch ( e ) {}
		return null;
	}
	function face( name, hue, cls ) {
		var f = el( 'span', 'gobotdp-me__face' + ( cls ? ' ' + cls : '' ), ( name || '?' ).trim().charAt( 0 ).toUpperCase() );
		f.style.setProperty( '--h', hue || 0 );
		f.setAttribute( 'aria-hidden', 'true' );
		return f;
	}
	var IG = '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><rect x="2.5" y="2.5" width="19" height="19" rx="5.5" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="12" cy="12" r="4.3" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="17.4" cy="6.6" r="1.4" fill="currentColor"/></svg>';
	function igPill( h ) {
		var a = el( 'a', 'gobotd-ig gobotd-igpill' );
		a.href = 'https://www.instagram.com/' + encodeURIComponent( h ) + '/';
		a.target = '_blank';
		a.rel = 'noopener';
		var m = el( 'span', 'gobotd-igpill__mark' );
		m.innerHTML = IG; // Fixed markup, no fan text.
		a.appendChild( m );
		a.appendChild( el( 'span', 'gobotd-igpill__h', '@' + h ) );
		return a;
	}
	function play( root ) {
		if ( window.gobotdPlayIn ) {
			window.gobotdPlayIn( root.querySelectorAll( '.gobotdp-me__hero, .gobotdp-me__card, .gobotdp-me__foot, .gobotdp-me__pitch > *' ), { step: 80 } );
			window.gobotdPlayIn( root.querySelectorAll( '.gobotdp-me__list > li' ), { step: 45, base: 200 } );
		}
	}

	/* ------------------------------------------------------------ sync */

	function localGoing() {
		var ids = [];
		try {
			for ( var i = 0; i < localStorage.length; i++ ) {
				var m = /^gobotd_going_(\d+)$/.exec( localStorage.key( i ) );
				if ( m && localStorage.getItem( m[ 0 ] ) === '1' ) {
					ids.push( +m[ 1 ] );
				}
			}
		} catch ( e ) {}
		return ids;
	}
	function localSquads() {
		var out = {};
		try {
			var all = JSON.parse( store( SQ ) || '{}' ) || {};
			Object.keys( all ).forEach( function ( c ) {
				if ( all[ c ] && all[ c ].token ) {
					out[ c ] = all[ c ].token;
				}
			} );
		} catch ( e ) {}
		return out;
	}
	function sync() {
		return api( 'me/sync', { going: localGoing(), squads: localSquads() } ).then( function ( r ) {
			( r.going || [] ).forEach( function ( id ) {
				store( 'gobotd_going_' + id, '1' );
				document.querySelectorAll( '[data-gobotd-going="' + id + '"]' ).forEach( function ( b ) {
					if ( b.getAttribute( 'aria-pressed' ) !== 'true' ) {
						b.setAttribute( 'aria-pressed', 'true' );
					}
				} );
			} );
			var all = {};
			try {
				all = JSON.parse( store( SQ ) || '{}' ) || {};
			} catch ( e ) {}
			( r.squads || [] ).forEach( function ( s ) {
				all[ s.code ] = Object.assign( all[ s.code ] || {}, { token: s.token, name: s.name, city: s.city, date: s.when } );
			} );
			store( SQ, JSON.stringify( all ) );
			if ( r.name ) {
				store( 'gobotdp_name', r.name );
			}
			return r;
		} ).catch( function () {} );
	}
	// "I'm going" pressed here: tell the profile, so other devices see it too.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest && e.target.closest( '[data-gobotd-going]' );
		if ( ! b || ! signedIn() ) {
			return;
		}
		var id = b.getAttribute( 'data-gobotd-going' );
		setTimeout( function () {
			api( 'me/going', { id: +id, on: store( 'gobotd_going_' + id ) === '1' } ).catch( function () {} );
		}, 1200 );
	}, true );

	/* ------------------------------------------------------------ join form (any page) */

	function joinForm( opts ) {
		opts = opts || {};
		var f = el( 'form', 'gobotdp-me__join' );
		f.noValidate = true;
		var row = el( 'div', 'gobotdp-me__joinrow' );
		var lab = el( 'label', 'screen-reader-text', L.email );
		var id = 'gobotdp-me-e' + Math.random().toString( 36 ).slice( 2, 7 );
		lab.htmlFor = id;
		var inp = el( 'input', 'gobotd-input' );
		inp.type = 'email';
		inp.name = 'email';
		inp.id = id;
		inp.required = true;
		inp.autocomplete = 'email';
		inp.placeholder = L.email;
		var btn = el( 'button', 'gobotd-btn', opts.label || L.send );
		btn.type = 'submit';
		row.appendChild( lab );
		row.appendChild( inp );
		row.appendChild( btn );
		var hp = el( 'input' );
		hp.type = 'text';
		hp.name = 'website';
		hp.tabIndex = -1;
		hp.autocomplete = 'off';
		hp.className = 'gobotdp-me__hp';
		hp.setAttribute( 'aria-hidden', 'true' );
		var opt = el( 'label', 'gobotdp-me__opt' );
		var cb = el( 'input' );
		cb.type = 'checkbox';
		cb.name = 'alerts';
		cb.checked = opts.alerts !== false;
		opt.appendChild( cb );
		opt.appendChild( el( 'span', '', L.alerts ) );
		var msg = el( 'p', 'gobotdp-me__msg' );
		msg.setAttribute( 'role', 'status' );
		f.appendChild( row );
		f.appendChild( opt );
		f.appendChild( hp );
		f.appendChild( el( 'p', 'gobotdp-me__fine', L.privacy ) );
		f.appendChild( msg );
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! inp.value || ! /.+@.+\..+/.test( inp.value ) ) {
				inp.focus();
				msg.textContent = L.email;
				return;
			}
			btn.disabled = true;
			api( 'me/link', { email: inp.value, alerts: cb.checked ? 1 : 0, website: hp.value, back: location.href.split( '#' )[ 0 ], squads: localSquads(), going: localGoing() } ).then( function () {
				f.classList.add( 'is-sent' );
				msg.textContent = L.sent;
				if ( window.gobotdpPreviewSignIn ) {
					window.gobotdpPreviewSignIn( inp.value, cb.checked );
				}
			} ).catch( function ( err ) {
				msg.textContent = ( err && err.message ) || L.failed;
			} ).then( function () {
				btn.disabled = false;
			} );
		} );
		return f;
	}
	window.gobotdpJoinForm = joinForm;

	/* ------------------------------------------------------------ profile page */

	function card( title, cls ) {
		var c = el( 'section', 'gobotdp-me__card' + ( cls ? ' ' + cls : '' ) );
		if ( title ) {
			c.appendChild( el( 'h3', 'gobotdp-me__h', title ) );
		}
		return c;
	}

	function renderOut( box ) {
		box.textContent = '';
		box.classList.remove( 'is-in' );
		var w = el( 'div', 'gobotdp-me__pitch' );
		w.appendChild( el( 'p', 'gobotdp-me__kick', L.kick ) );
		w.appendChild( el( 'h2', 'gobotdp-me__title', L.head ) );
		w.appendChild( el( 'p', 'gobotdp-me__lede', L.pitch ) );
		var tiers = [];
		try {
			tiers = JSON.parse( box.getAttribute( 'data-tiers' ) || '[]' );
		} catch ( e ) {}
		if ( tiers.length ) {
			var ol = el( 'ol', 'gobotdp-me__ladder' );
			tiers.forEach( function ( t, i ) {
				var li = el( 'li' );
				li.style.setProperty( '--i', i );
				li.appendChild( el( 'b', '', t[ 0 ] ) );
				li.appendChild( el( 'span', '', t[ 1 ] ? t[ 1 ] + ' ' + L.pts : L.join ) );
				ol.appendChild( li );
			} );
			w.appendChild( ol );
		}
		if ( /[?&]gobotdp_profile=expired/.test( location.search ) ) {
			w.appendChild( el( 'p', 'gobotdp-me__warn', L.expired ) );
		}
		w.appendChild( joinForm() );
		box.appendChild( w );
		play( box );
	}

	function hero( box, d ) {
		var h = el( 'header', 'gobotdp-me__hero' );
		h.style.setProperty( '--h', d.hue );
		h.appendChild( face( d.name, d.hue, 'is-big' ) );
		var t = el( 'div', 'gobotdp-me__who' );
		t.appendChild( el( 'h2', 'gobotdp-me__name', d.name ) );
		var sub = el( 'p', 'gobotdp-me__sub' );
		if ( d.ig ) {
			sub.appendChild( igPill( d.ig ) );
		}
		sub.appendChild( el( 'span', '', [ d.city, fmt( L.since, d.since ) ].filter( Boolean ).join( ' · ' ) ) );
		t.appendChild( sub );
		h.appendChild( t );
		if ( d.club ) {
			var lv = el( 'div', 'gobotdp-me__tier' );
			lv.appendChild( el( 'span', 'gobotdp-me__tiername', d.club.tier ) );
			lv.appendChild( el( 'b', 'gobotdp-me__pts', String( d.club.points ) ) );
			lv.appendChild( el( 'span', 'gobotdp-me__ptsl', L.pts ) );
			h.appendChild( lv );
		}
		var ed = el( 'button', 'gobotd-btn gobotd-btn--line gobotdp-me__edit', L.edit );
		ed.type = 'button';
		ed.addEventListener( 'click', function () {
			editor( box, d, h );
		} );
		h.appendChild( ed );
		return h;
	}

	function editor( box, d, h ) {
		var f = el( 'form', 'gobotdp-me__form' );
		var field = function ( name, label, val, type ) {
			var l = el( 'label', 'gobotdp-me__f' );
			l.appendChild( el( 'span', '', label ) );
			var i = el( 'input', 'gobotd-input' );
			i.name = name;
			i.type = type || 'text';
			i.value = val || '';
			i.maxLength = 'city' === name ? 120 : 40;
			if ( 'ig' === name ) {
				i.placeholder = '@';
				i.autocapitalize = 'off';
				i.spellcheck = false;
			}
			l.appendChild( i );
			f.appendChild( l );
			return i;
		};
		field( 'name', L.name, d.named ? d.name : '' );
		field( 'ig', L.ig, d.ig ? '@' + d.ig : '' );
		field( 'city', L.city, d.city );
		var hl = el( 'label', 'gobotdp-me__f gobotdp-me__hue' );
		hl.appendChild( el( 'span', '', L.colour ) );
		var hue = el( 'input' );
		hue.type = 'range';
		hue.name = 'hue';
		hue.min = 0;
		hue.max = 359;
		hue.value = d.hue;
		var pv = face( d.name, d.hue );
		hue.addEventListener( 'input', function () {
			pv.style.setProperty( '--h', hue.value );
			h.style.setProperty( '--h', hue.value );
			h.querySelector( '.gobotdp-me__face' ).style.setProperty( '--h', hue.value );
		} );
		hl.appendChild( hue );
		hl.appendChild( pv );
		f.appendChild( hl );
		var al = el( 'label', 'gobotdp-me__opt' );
		var cb = el( 'input' );
		cb.type = 'checkbox';
		cb.name = 'alerts';
		cb.checked = !! d.alerts;
		al.appendChild( cb );
		al.appendChild( el( 'span', '', L.alerts ) );
		f.appendChild( al );
		var acts = el( 'p', 'gobotdp-me__acts' );
		var sv = el( 'button', 'gobotd-btn', L.save );
		sv.type = 'submit';
		var cn = el( 'button', 'gobotd-btn gobotd-btn--line', L.cancel );
		cn.type = 'button';
		acts.appendChild( sv );
		acts.appendChild( cn );
		f.appendChild( acts );
		var wrap = el( 'div', 'gobotdp-me__editwrap' );
		wrap.appendChild( f );
		h.after( wrap );
		h.classList.add( 'is-editing' );
		requestAnimationFrame( function () {
			wrap.classList.add( 'is-open' );
		} );
		f.querySelector( 'input' ).focus( { preventScroll: true } );
		var close = function () {
			wrap.classList.remove( 'is-open' );
			h.classList.remove( 'is-editing' );
			setTimeout( function () {
				wrap.remove();
			}, 380 );
		};
		cn.addEventListener( 'click', function () {
			h.style.setProperty( '--h', d.hue );
			h.querySelector( '.gobotdp-me__face' ).style.setProperty( '--h', d.hue );
			close();
		} );
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			sv.disabled = true;
			var fd = new FormData( f );
			api( 'me', { name: fd.get( 'name' ), ig: fd.get( 'ig' ), city: fd.get( 'city' ), hue: +fd.get( 'hue' ), alerts: cb.checked } ).then( function ( nd ) {
				close();
				setTimeout( function () {
					renderIn( box, nd, true );
				}, 300 );
			} ).catch( function () {
				sv.disabled = false;
			} );
		} );
	}

	function renderIn( box, d, quiet ) {
		box.textContent = '';
		box.classList.add( 'is-in' );
		if ( ! quiet && /[?&]gobotdp_profile=in/.test( location.search ) ) {
			box.appendChild( el( 'p', 'gobotdp-me__ok', L.welcome ) );
		}
		box.appendChild( hero( box, d ) );
		var grid = el( 'div', 'gobotdp-me__grid' );

		// Level, perks and code.
		if ( d.club ) {
			var c = card( L.level, 'gobotdp-me__club' );
			var bar = el( 'div', 'gobotdp-me__bar' );
			var fill = el( 'i' );
			bar.appendChild( fill );
			c.appendChild( bar );
			setTimeout( function () {
				fill.style.width = Math.max( 4, d.club.pct ) + '%';
			}, 500 );
			c.appendChild( el( 'p', 'gobotdp-me__need', d.club.next ? fmt( L.need, d.club.need, d.club.next ) : L.top ) );
			if ( d.club.perks && d.club.perks.length ) {
				c.appendChild( el( 'p', 'gobotd-lbl', L.perks ) );
				var ul = el( 'ul', 'gobotdp-me__perks' );
				d.club.perks.forEach( function ( p ) {
					ul.appendChild( el( 'li', '', p ) );
				} );
				c.appendChild( ul );
			}
			if ( d.club.code ) {
				var cw = el( 'div', 'gobotdp-me__code' );
				cw.appendChild( el( 'span', 'gobotd-lbl', L.code ) );
				cw.appendChild( el( 'b', '', d.club.code ) );
				var cp = el( 'button', 'gobotd-btn gobotd-btn--line', L.copy );
				cp.type = 'button';
				cp.addEventListener( 'click', function () {
					( navigator.clipboard ? navigator.clipboard.writeText( d.club.code ) : Promise.reject() ).catch( function () {} );
					cp.textContent = L.copied;
					setTimeout( function () {
						cp.textContent = L.copy;
					}, 1600 );
				} );
				cw.appendChild( cp );
				c.appendChild( cw );
			}
			grid.appendChild( c );
		}

		// Shows.
		var sc = card( L.shows, 'gobotdp-me__shows' );
		var next = d.shows.filter( function ( s ) {
			return ! s.past;
		} ), been = d.shows.filter( function ( s ) {
			return s.past;
		} ).reverse();
		var showList = function ( list, label ) {
			if ( ! list.length ) {
				return;
			}
			sc.appendChild( el( 'p', 'gobotd-lbl', label ) );
			var ul = el( 'ul', 'gobotdp-me__list' );
			list.forEach( function ( s ) {
				var li = el( 'li' );
				var a = el( 'a', 'gobotdp-me__show' + ( s.past ? ' is-past' : '' ) );
				a.href = s.url;
				var dt = el( 'span', 'gobotdp-me__date' );
				dt.appendChild( el( 'b', '', s.day ) );
				dt.appendChild( el( 'span', '', s.mon ) );
				a.appendChild( dt );
				var tx = el( 'span', 'gobotdp-me__st' );
				tx.appendChild( el( 'b', '', s.title ) );
				tx.appendChild( el( 'span', '', s.city + ' · ' + s.when ) );
				a.appendChild( tx );
				li.appendChild( a );
				ul.appendChild( li );
			} );
			sc.appendChild( ul );
		};
		showList( next, L.next );
		showList( been, L.been );
		if ( ! d.shows.length ) {
			sc.appendChild( el( 'p', 'gobotdp-me__empty', L.noShows ) );
			var go = el( 'a', 'gobotd-btn gobotd-btn--line', L.browse );
			go.href = box.getAttribute( 'data-tour' ) || '/';
			sc.appendChild( go );
		}
		grid.appendChild( sc );

		// Squads.
		var qc = card( L.squads, 'gobotdp-me__squads' );
		if ( d.squads.length ) {
			var ql = el( 'ul', 'gobotdp-me__list' );
			d.squads.forEach( function ( s ) {
				var li = el( 'li' );
				var a = el( 'a', 'gobotdp-me__sq' );
				a.href = s.url;
				var fs = el( 'span', 'gobotdp-me__faces' );
				( s.faces || [] ).forEach( function ( p ) {
					fs.appendChild( face( p.name, p.hue ) );
				} );
				a.appendChild( fs );
				var tx = el( 'span', 'gobotdp-me__st' );
				tx.appendChild( el( 'b', '', s.name ) );
				tx.appendChild( el( 'span', '', s.show + ' · ' + s.when + ' · ' + fmt( L.in, s.count ) ) );
				a.appendChild( tx );
				a.appendChild( el( 'span', 'gobotdp-me__go', L.open ) );
				li.appendChild( a );
				ql.appendChild( li );
			} );
			qc.appendChild( ql );
		} else {
			qc.appendChild( el( 'p', 'gobotdp-me__empty', L.noSquads ) );
		}
		grid.appendChild( qc );

		// Photos and memories.
		if ( d.posts && d.posts.length ) {
			var pc = card( L.posts, 'gobotdp-me__posts' );
			var pl = el( 'ul', 'gobotdp-me__list' );
			d.posts.forEach( function ( p ) {
				var li = el( 'li', 'gobotdp-me__post' );
				if ( p.photos && p.photos.length ) {
					var ph = el( 'span', 'gobotdp-me__ph' );
					p.photos.slice( 0, 3 ).forEach( function ( src ) {
						var im = el( 'img' );
						im.src = src;
						im.alt = '';
						im.loading = 'lazy';
						ph.appendChild( im );
					} );
					li.appendChild( ph );
				}
				var tx = el( 'span', 'gobotdp-me__st' );
				var a = el( 'a', '', p.show );
				a.href = p.url;
				tx.appendChild( a );
				if ( p.text ) {
					tx.appendChild( el( 'q', '', p.text ) );
				}
				if ( ! p.live ) {
					tx.appendChild( el( 'em', 'gobotdp-me__wait', L.waiting ) );
				}
				li.appendChild( tx );
				pl.appendChild( li );
			} );
			pc.appendChild( pl );
			grid.appendChild( pc );
		}

		// Giveaways.
		if ( d.gives && d.gives.length ) {
			var gc = card( L.gives, 'gobotdp-me__gives' );
			var gl = el( 'ul', 'gobotdp-me__list' );
			d.gives.forEach( function ( g ) {
				var li = el( 'li' );
				var a = el( g.url ? 'a' : 'span', 'gobotdp-me__give' + ( g.won ? ' is-won' : '' ) );
				if ( g.url ) {
					a.href = g.url;
				}
				a.appendChild( el( 'b', '', g.title ) );
				a.appendChild( el( 'span', '', g.won ? L.won : fmt( L.entries, g.entries ) ) );
				li.appendChild( a );
				gl.appendChild( li );
			} );
			gc.appendChild( gl );
			grid.appendChild( gc );
		}
		box.appendChild( grid );

		var foot = el( 'footer', 'gobotdp-me__foot' );
		foot.appendChild( el( 'span', '', d.email ) );
		var out = el( 'button', 'gobotdp-me__link', L.out );
		out.type = 'button';
		out.addEventListener( 'click', function () {
			api( 'me/out', {} ).then( function () {
				window.gobotdpPreviewSignedIn = false;
				if ( window.gobotdpClubRefresh ) {
					window.gobotdpClubRefresh();
				}
				renderOut( box );
			} );
		} );
		var del = el( 'button', 'gobotdp-me__link is-danger', L.del );
		del.type = 'button';
		del.addEventListener( 'click', function () {
			if ( window.confirm( L.delAsk ) ) {
				api( 'me/delete', { confirm: 'delete' } ).then( function () {
					window.gobotdpPreviewSignedIn = false;
					renderOut( box );
				} );
			}
		} );
		foot.appendChild( out );
		foot.appendChild( del );
		box.appendChild( foot );
		play( box );
	}

	function initBox( box ) {
		if ( box.gobotdpMe ) {
			return;
		}
		box.gobotdpMe = true;
		var go = function () {
			api( 'me' ).then( function ( d ) {
				if ( d && d.in ) {
					renderIn( box, d );
				} else {
					renderOut( box );
				}
			} ).catch( function () {
				renderOut( box );
			} );
		};
		if ( signedIn() ) {
			sync().then( go );
		} else {
			go();
		}
	}

	function boot() {
		var boxes = document.querySelectorAll( '[data-gobotdp-me]' );
		boxes.forEach( initBox );
		// The fan club box: "Join the fan club" opens the same sign-in.
		document.querySelectorAll( '[data-gobotdp-join]' ).forEach( function ( slot ) {
			if ( slot.gobotdpJoin ) {
				return;
			}
			slot.gobotdpJoin = true;
			slot.textContent = '';
			slot.appendChild( joinForm( { label: slot.getAttribute( 'data-label' ) || L.send } ) );
		} );
		if ( ! boxes.length && signedIn() ) {
			var last = +( sessionStorage.getItem( 'gobotdp_sync' ) || 0 );
			if ( Date.now() - last > 600000 ) {
				try {
					sessionStorage.setItem( 'gobotdp_sync', String( Date.now() ) );
				} catch ( e ) {}
				sync();
			}
		}
	}
	window.gobotdpProfileBoot = function () {
		document.querySelectorAll( '[data-gobotdp-me]' ).forEach( function ( b ) {
			b.gobotdpMe = false;
		} );
		boot();
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
