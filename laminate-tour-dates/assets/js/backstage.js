/**
 * Laminate Tour Dates: Backstage, the full-screen place for shows.
 *
 * The list, adding shows by writing them the way you'd text them, and the show form. Shows keep the
 * plugin's own field names throughout. Every change is drawn at once, then saved; Undo sends the old
 * values back. "What fans see" is drawn by the server with the same code as the real page.
 */
( function () {
	'use strict';

	const B = window.lamtdBackstage, read = window.lamtdRead, { __, _n, sprintf } = window.wp.i18n, api = window.wp.apiFetch;
	const $ = ( s, r = document ) => r.querySelector( s ), $$ = ( s, r = document ) => [ ...r.querySelectorAll( s ) ];
	const h = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
	const clone = ( o ) => JSON.parse( JSON.stringify( o ) );
	const calm = () => window.matchMedia( '(prefers-reduced-motion:reduce)' ).matches;

	/* What a tap does, what typing does, what sending a small form does: looked up by data-a, data-i and data-f. */
	const A = {}, I = {}, F = {};
	/* Other places on this screen, such as Look: { title, draw( part ), leave(), unsaved() } */
	const P = {};

	/* ---------- Icons and colours ---------- */
	const PATHS = {
		shows: 'M4 6.5h16v13H4zM4 10.5h16M8.5 4v4M15.5 4v4',
		fans: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M2.8 20c.4-3.6 2.8-5.6 6.2-5.6s5.8 2 6.2 5.6M16 4.3a3.5 3.5 0 0 1 0 6.4M18 14.8c1.9.8 3 2.6 3.2 5.2',
		music: 'M9 18V5.5l11-2V16M9 18a2.8 2.8 0 1 1-5.6 0A2.8 2.8 0 0 1 9 18M20 16a2.8 2.8 0 1 1-5.6 0A2.8 2.8 0 0 1 20 16',
		merch: 'M8 4L3 7l2 4 2-1v10h10V10l2 1 2-4-5-3c-.8 1.7-2.2 2.5-4 2.5S8.8 5.7 8 4',
		look: 'M12 3.5a8.5 8.5 0 1 0 0 17c1.6 0 2.2-1 1.8-2.2-.5-1.6.4-2.8 2-2.8H18c1.6 0 2.5-1.2 2.5-3 0-5-3.8-9-8.500-9M7.500 12v.1M9.500 8v.1M14.500 8v.1',
		prefs: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.800a2.200 2.200 0 1 0 0 4.400 2.200 2.200 0 0 0 0-4.400M9 14.800a2.200 2.200 0 1 0 0 4.400 2.200 2.200 0 0 0 0-4.400',
		help: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M9.6 9.4a2.500 2.500 0 1 1 3.400 2.300c-.7.300-1 .8-1 1.700M12 16.600v.1',
		plus: 'M12 5v14M5 12h14', x: 'M6 6l12 12M18 6L6 18', check: 'M5 12.500l4.500 4.500L19 7.500', left: 'M15 5l-7 7 7 7', right: 'M9 5l7 7-7 7', down: 'M6 9l6 6 6-6', back: 'M19 12H5M11 6l-6 6 6 6',
		search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M16 16l4.500 4.500', dots: 'M5 12v.1M12 12v.1M19 12v.1', edit: 'M4 20l1-4L16 5l3 3L8 19z', copy: 'M9 9h11v11H9zM15 9V4H4v11h5', eye: 'M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12M12 14.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5',
		pause: 'M9 5v14M15 5v14', bin: 'M5 7h14M10 4h4M7 7l1 13h8l1-13M10.500 11v5M13.500 11v5', pin: 'M12 21c-4-4.200-6.500-7.300-6.500-10.500a6.500 6.500 0 0 1 13 0C18.500 13.700 16 16.800 12 21M12 12.500a2 2 0 1 0 0-4 2 2 0 0 0 0 4', select: 'M4 12.500l3 3 5-6M14 8h6M14 16h6', out: 'M10 5H5v14h14v-5M14 4h6v6M20 4l-9 9'
	};
	const ico = ( k ) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${ PATHS[ k ] || PATHS.shows }"/></svg>`;
	const STAT = { on: [ '#7AE582' ], soon: [ '#C9D0EE' ], pre: [ '#7B3FD6', '#fff' ], near: [ '#FFC93C' ], out: [ '#FF6B6B' ], cancelled: [ '#DDE0EE' ] };
	const TONE = { new: '#7AE582', change: '#FFC93C', moment: '#4CC9F0', off: '#FF6B6B' };
	const paint = ( k ) => `--c:${ ( STAT[ k ] || STAT.on )[ 0 ] };--f:${ ( STAT[ k ] || STAT.on )[ 1 ] || '#0A1033' }`;

	/* ---------- Dates: days are "2027-03-14", in the site's own time zone ---------- */
	const LANG = ( () => {
		try {
			return Intl.getCanonicalLocales( B.locale )[ 0 ];
		} catch ( e ) {
			return 'en';
		}
	} )();
	const TODAY = B.today, p2 = ( n ) => String( n ).padStart( 2, '0' );
	const day = ( s ) => {
		const [ y, m, d ] = s.split( '-' );
		return new Date( +y, m - 1, +d, 12 );
	};
	const iso = ( d ) => `${ d.getFullYear() }-${ p2( d.getMonth() + 1 ) }-${ p2( d.getDate() ) }`;
	const plus = ( s, n ) => {
		const d = day( s );
		d.setDate( d.getDate() + n );
		return iso( d );
	};
	const between = ( a, b ) => Math.round( ( day( b ) - day( a ) ) / 864e5 );
	const gap = ( s ) => between( TODAY, s );
	const fmt = ( o ) => {
		const f = new Intl.DateTimeFormat( LANG, o );
		return ( s ) => f.format( day( s ) );
	};
	const wd = fmt( { weekday: 'short' } ), wdLong = fmt( { weekday: 'long' } ), mon = fmt( { month: 'long' } ), mon3 = fmt( { month: 'short' } ), monYear = fmt( { month: 'long', year: 'numeric' } );
	const dayShort = fmt( { weekday: 'short', day: 'numeric', month: 'short' } ), dayYear = fmt( { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' } ), dayMonth = fmt( { day: 'numeric', month: 'long' } );
	const dnum = ( s ) => day( s ).getDate();
	const nice = ( s, year ) => ! s ? '' : ( year || ( s.slice( 0, 4 ) !== TODAY.slice( 0, 4 ) && Math.abs( gap( s ) ) > 330 ) ? dayYear : dayShort )( s );
	const clk = ( t ) => {
		if ( ! t ) {
			return '';
		}
		const [ a, b ] = t.split( ':' );
		return B.clock === 24 ? t : `${ a % 12 || 12 }:${ b } ${ a < 12 ? 'am' : 'pm' }`;
	};
	const ymAdd = ( ym, n ) => {
		const [ y, m ] = ym.split( '-' ).map( Number );
		return iso( new Date( y, m - 1 + n, 1, 12 ) ).slice( 0, 7 );
	};

	/* ---------- Counting, in words ---------- */
	/* translators: %d: number of shows */
	const nShows = ( n ) => sprintf( _n( '%d show', '%d shows', n, 'laminate-tour-dates' ), n );
	/* translators: %d: number of dates */
	const nDates = ( n ) => sprintf( _n( '%d date', '%d dates', n, 'laminate-tour-dates' ), n );
	const soonness = ( s ) => {
		const n = gap( s );
		return n <= 0 ? __( 'Today', 'laminate-tour-dates' ) : n === 1 ? __( 'Tomorrow', 'laminate-tour-dates' ) : sprintf( /* translators: %d: number of days until the next show */ _n( 'Next up, in %d day', 'Next up, in %d days', n, 'laminate-tour-dates' ), n );
	};

	/* ---------- Places ---------- */
	let regions = null;
	try {
		regions = new Intl.DisplayNames( [ LANG ], { type: 'region' } );
	} catch ( e ) {}
	// Countries are stored as the plugin always has: a two-letter code with UK for Britain, or the artist's own words.
	const stored = ( cc ) => cc === 'GB' ? 'UK' : cc || '';
	const codeOf = ( c ) => c === 'UK' ? 'GB' : /^[A-Z]{2}$/.test( c || '' ) ? c : '';
	const land = ( c ) => {
		if ( c === 'UK' || c === 'GB' ) {
			return __( 'UK', 'laminate-tour-dates' );
		}
		if ( c === 'US' ) {
			return __( 'USA', 'laminate-tour-dates' );
		}
		try {
			return codeOf( c ) && regions ? regions.of( c ) : c || '';
		} catch ( e ) {
			return c;
		}
	};
	const place = ( s ) => [ s.city, s.country === 'CA' ? land( 'CA' ) : s.country ].filter( Boolean ).join( ', ' );
	const placeLong = ( s ) => [ s.city, land( s.country ) ].filter( Boolean ).join( ', ' );

	/* ---------- Everything on the site, and where we are ---------- */
	const S = { shows: B.shows, tours: B.tours };
	const U = { place: 'shows', tab: 'up', view: 'list', sel: null, fresh: [], ym: '', add: null, f: null, cal: null, bit: null };
	const BLANK = {
		id: 0, post: 'draft', type: 'show', title: '', date: '', end_date: '', play_days: [], doors: '', time: '', city: '', country: '', region: '', stage: '', status: 'on', left: 0, near_mode: 'text', near_text: '', near_fill: '',
		ticket_url: '', outlet: '', outlet_note: '', outlets: [], price: '', price_from: '', onsale: '', size: '', access: [], age: 'all', secret: false, tour: 0, photo: 0, running: [], run_show: '', run_times: '', run_past: '',
		notice: '', notice_text: '', notice_tone: 'new', notice_note: '', notice_until: '', old_date: '', old_venue: '', setlist: '', gallery: '', playlist: '', media: '', video: ''
	};
	const FIELDS = Object.keys( BLANK ).filter( ( k ) => k !== 'id' && k !== 'post' );
	const blank = ( o ) => Object.assign( clone( BLANK ), { tour: S.tours[ 0 ]?.id || 0 }, o );
	const get = ( id ) => S.shows.find( ( s ) => s.id === +id );
	const byDate = ( a, b ) => ( a.date || '9' ) < ( b.date || '9' ) ? -1 : ( a.date || '9' ) > ( b.date || '9' ) ? 1 : a.id - b.id;
	const last = ( s ) => s.end_date > s.date ? s.end_date : s.date;
	const onPage = ( s ) => s.post === 'publish' || s.post === 'private';
	const been = ( s ) => !! s.date && last( s ) < TODAY;
	const coming = () => S.shows.filter( ( s ) => onPage( s ) && ! been( s ) ).sort( byDate );
	const lists = () => ( { up: coming(), past: S.shows.filter( ( s ) => onPage( s ) && been( s ) ).sort( byDate ).reverse(), drafts: S.shows.filter( ( s ) => ! onPage( s ) ).sort( byDate ) } );
	const tabOf = ( s ) => ! onPage( s ) ? 'drafts' : been( s ) ? 'past' : 'up';
	const live = ( s ) => s.status !== 'cancelled' && s.notice !== 'postponed';
	const tourOf = ( s ) => S.tours.find( ( t ) => t.id === +s.tour );
	const noticeOf = ( s ) => B.notices[ s.status === 'cancelled' ? 'cancelled' : s.notice ];
	const noticeWords = ( s ) => s.status !== 'cancelled' && s.notice_text || ( noticeOf( s ) || [ '' ] )[ 0 ];
	const fill = ( s ) => s.near_mode === 'text' ? ( s.near_fill === '' ? 85 : +s.near_fill ) : s.left ? 100 - s.left : 85;
	/* translators: %d: percent of tickets left */
	const badge = ( s ) => s.notice === 'postponed' && s.status !== 'cancelled' ? B.notices.postponed[ 0 ] : s.status !== 'near' ? B.status[ s.status ] : s.near_mode === 'text' ? s.near_text || B.status.near : s.left ? sprintf( __( '%d%% left', 'laminate-tour-dates' ), s.left ) : B.status.near;
	const songless = ( s ) => ! s.setlist.trim() && ! s.gallery;
	const needsLink = ( s ) => live( s ) && [ 'on', 'near', 'pre' ].includes( s.status ) && ! s.ticket_url;

	/* "Nearly sold out" needs something to draw. Start with the plain words over a nearly full bar. */
	const toStatus = ( s, k ) => Object.assign( { status: k }, k === 'near' && s.near_mode !== 'text' && ! s.left ? { near_mode: 'text', near_text: '', near_fill: '90' } : {}, s.status === 'cancelled' && k !== 'cancelled' && ! s.notice ? { notice_note: '' } : {} );
	/* Move a show to another day. A festival keeps its length and the days played. */
	const toDate = ( s, d ) => {
		const n = s.date ? between( s.date, d ) : 0;
		return { date: d, end_date: s.end_date > s.date ? plus( s.end_date, n ) : '', play_days: s.play_days.map( ( x ) => plus( x, n ) ) };
	};
	/* The number for the price filter follows the price, until the artist writes a different one. */
	const priceNumber = ( t ) => ( String( t ).replace( /(\d),(?=\d{3}\b)/g, '$1' ).replace( /(\d),(\d{1,2})\b/, '$1.$2' ).match( /\d+(?:\.\d+)?/ ) || [ '' ] )[ 0 ];

	/* ---------- Saving ---------- */
	let line = Promise.resolve(), waiting = 0;
	const post = ( path, data ) => api( { path: 'laminate/v1/backstage/' + path, method: 'POST', data } );
	const put = ( show ) => {
		S.shows = S.shows.filter( ( s ) => s.id !== show.id ).concat( show );
	};
	/**
	 * Make changes: draw them now, save them, and offer to undo them.
	 *
	 * ops: { do: 'save', id, fields, post } | { do: 'bin', id } | { do: 'restore', id }.
	 * Gives a promise of the server's answer. Changes wait for each other, so quick taps can't cross.
	 */
	function commit( say, ops, o = {} ) {
		const before = {}, back = [];
		ops.forEach( ( op ) => {
			const s = op.id && get( op.id );
			if ( ! s ) {
				return;
			}
			before[ op.id ] = before[ op.id ] || clone( s );
			if ( op.do === 'save' ) {
				const old = { do: 'save', id: op.id, fields: {} };
				Object.keys( op.fields || {} ).forEach( ( k ) => {
					old.fields[ k ] = clone( s[ k ] );
				} );
				if ( op.post && ( op.post === 'publish' ) !== onPage( s ) ) {
					old.post = onPage( s ) ? 'publish' : 'draft';
				}
				back.unshift( old );
				Object.assign( s, clone( op.fields || {} ) );
				if ( op.post ) {
					s.post = op.post === 'publish' && ! B.can.publish ? 'pending' : op.post;
				}
			} else if ( op.do === 'bin' ) {
				S.shows = S.shows.filter( ( x ) => x !== s );
				if ( B.can.bin ) {
					back.unshift( { do: 'restore', id: op.id } );
				}
			}
		} );
		if ( ! o.quiet ) {
			render();
		}
		waiting++;
		const job = line.then( () => post( 'save', { ops } ) ).then( ( r ) => {
			r.gone.forEach( ( id ) => {
				S.shows = S.shows.filter( ( s ) => s.id !== id );
			} );
			r.shows.forEach( put );
			S.tours = r.tours;
			ops.forEach( ( op, i ) => {
				if ( op.do === 'save' && ! op.id && r.ids[ i ] ) {
					back.unshift( { do: 'bin', id: r.ids[ i ] } );
				}
			} );
			r.back = back;
			r.errors.forEach( ( e ) => {
				const id = ops[ e.op ].id;
				if ( before[ id ] ) {
					put( before[ id ] );
				}
			} );
			if ( r.errors.length ) {
				toast( r.errors[ 0 ].message );
			} else if ( say ) {
				toast( say, o.undo === false || ! back.length ? null : back );
			}
			return r;
		}, ( e ) => {
			Object.values( before ).forEach( put );
			toast( navigator.onLine === false ? __( 'You’re offline, so that wasn’t saved. Try again when you’re back.', 'laminate-tour-dates' ) : /* translators: %s: reason */ sprintf( __( 'That wasn’t saved. %s', 'laminate-tour-dates' ), e?.message || '' ) );
			return null;
		} ).then( ( r ) => {
			waiting--;
			if ( ! o.quiet || ! r ) {
				render();
			}
			return r;
		} );
		line = job;
		return job;
	}
	const change = ( say, id, fields, o ) => commit( say, [ { do: 'save', id, fields } ], o );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( waiting || unsaved() || Object.values( P ).some( ( p ) => p.unsaved?.() ) ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ---------- Messages ---------- */
	let undo = null, toastOff;
	function toast( say, back ) {
		const t = $( '#lbs-toast' );
		undo = back || null;
		t.innerHTML = `<span>${ h( say ) }</span>${ undo ? `<button data-a="undo">${ __( 'Undo', 'laminate-tour-dates' ) }</button>` : '' }`;
		t.classList.add( 'on' );
		clearTimeout( toastOff );
		toastOff = setTimeout( hideToast, undo ? 9000 : 5000 );
	}
	const hideToast = () => $( '#lbs-toast' ).classList.remove( 'on' );
	A.undo = () => {
		const back = undo;
		if ( typeof back === 'function' ) {
			hideToast();
			back();
		} else if ( back ) {
			hideToast();
			U.fresh = [];
			commit( __( 'Undone', 'laminate-tour-dates' ), back, { undo: false } );
		}
	};

	/* ---------- Pop-overs: beside what was tapped, a sheet on phones ---------- */
	let popBack = null;
	const host = $( '#lbs' );
	function pop( at, html, o = {} ) {
		unpop( true );
		hideToast();
		popBack = at || document.activeElement;
		host.insertAdjacentHTML( 'beforeend', `<div id="scrim" class="${ o.wide ? '' : 'clear' }" data-a="unpop"></div><div id="pop" class="${ o.wide ? 'wide ' : '' }${ o.cls || '' }" role="dialog" aria-modal="true" aria-label="${ h( o.label || __( 'Options', 'laminate-tour-dates' ) ) }" tabindex="-1">${ html }</div>` );
		const p = $( '#pop' );
		hush();
		if ( window.innerWidth > 760 ) {
			const w = p.offsetWidth, ht = p.offsetHeight, W = window.innerWidth, H = window.innerHeight, r = at && ! o.wide ? at.getBoundingClientRect() : null;
			const x = r ? Math.max( 12, Math.min( W - w - 12, r.left + w > W - 12 ? r.right - w : r.left ) ) : ( W - w ) / 2;
			const under = r && r.bottom + ht + 20 < H;
			const y = ! r ? Math.max( 20, ( H - ht ) / 2.4 ) : under ? r.bottom + 8 : r.top - ht - 8 > 0 ? r.top - ht - 8 : Math.max( 12, H - ht - 12 );
			p.style.left = x + 'px';
			p.style.top = y + 'px';
		} else {
			$( '#scrim' ).className = '';
		}
		( o.focus && $( o.focus, p ) || p ).focus( { preventScroll: true } );
	}
	function unpop( quiet ) {
		if ( ! $( '#pop' ) ) {
			return;
		}
		$( '#pop' ).remove();
		$( '#scrim' ).remove();
		hush();
		if ( ! quiet && popBack ) {
			const again = popBack.isConnected ? popBack : popBack.id && document.getElementById( popBack.id );
			( again || $( '#ov' ) || $( '#lbs-main' ) ).focus( { preventScroll: true } );
		}
	}
	A.unpop = () => unpop();
	/* Only the topmost layer can be reached */
	function hush() {
		const top = $( '#pop' ), over2 = $( '#ov' ) || $( '#lam' );
		[ '#lbs-app', '#lbs-mob' ].forEach( ( s ) => {
			$( s ).inert = !! ( top || over2 );
		} );
		if ( $( '#ov' ) ) {
			$( '#ov' ).inert = !! ( top || $( '#lam' ) );
		}
	}
	const item = ( a, v, icon, label, more = '' ) => `<button class="mi" data-a="${ a }" data-v="${ h( v ) }" ${ more }>${ icon ? ( icon[ 0 ] === '#' ? `<i style="--c:${ icon }"></i>` : ico( icon ) ) : '' }<span>${ label }</span></button>`;

	/* ---------- Full screen steps, each with its own address ---------- */
	function over( html, label, hash ) {
		shut( true );
		const o = document.createElement( 'div' );
		o.id = 'ov';
		o.setAttribute( 'role', 'dialog' );
		o.setAttribute( 'aria-modal', 'true' );
		o.setAttribute( 'aria-label', label );
		o.tabIndex = -1;
		o.innerHTML = html;
		host.insertBefore( o, $( '#lbs-toast' ) );
		hush();
		if ( window.location.hash !== '#/' + hash ) {
			window.history.pushState( null, '', '#/' + hash );
		}
	}
	function shut( keep ) {
		unpop( true );
		$( '#ov' )?.remove();
		$( '#lam' )?.remove();
		hush();
		if ( ! keep ) {
			U.f = null;
			U.add = null;
			window.history.replaceState( null, '', window.location.pathname + window.location.search + ( U.place === 'shows' ? '' : '#/' + U.place ) );
		}
	}
	const unsaved = () => U.f ? changed( U.f ) : U.add ? !! U.add.text.trim() && !! ( U.add.res?.length || U.add.ch?.length ) : false;
	/* The address says what is open, so links, the back button and a refresh all work */
	function route() {
		const [ what, id ] = window.location.hash.replace( /^#\//, '' ).split( '/' );
		if ( what === 'add' ) {
			A.add();
		} else if ( what === 'new' ) {
			A.new();
		} else if ( what === 'show' && get( id ) ) {
			A.edit( { dataset: { v: id } } );
		} else {
			if ( what === 'show' ) {
				toast( __( 'That show isn’t there any more.', 'laminate-tour-dates' ) );
			}
			const was = U.place;
			U.place = P[ what ] ? what : 'shows';
			if ( was !== U.place ) {
				P[ was ]?.leave?.();
				$( '#lbs-main' ).innerHTML = '';
				$( '#lbs-main' ).scrollTop = 0;
			}
			if ( U.place === 'shows' ) {
				shut();
			} else {
				shut( true );
				U.f = U.add = null;
			}
			document.title = `${ P[ U.place ]?.title || B.nav[ 0 ].label } ‹ ${ B.site }`;
			drawNav();
			render( P[ U.place ] ? id || '' : '' );
		}
	}
	/* To another place, or to one part of it: "look", "look/layout" */
	A.go = ( el ) => {
		const to = el.dataset.v;
		unpop( true );
		window.history.pushState( null, '', window.location.pathname + window.location.search + ( to === 'shows' ? '' : '#/' + to ) );
		route();
	};
	window.addEventListener( 'popstate', () => {
		if ( $( '#ov' ) && unsaved() ) {
			// Stay, and ask first.
			window.history.pushState( null, '', U.f ? U.f.hash : '#/add' );
			( U.f ? A.fshut : A.shut )();
			return;
		}
		route();
	} );

	/* ---------- A month to tap on ---------- */
	const weekdays = () => Array.from( { length: 7 }, ( x, i ) => wd( plus( '2023-01-01', i + B.week ) ) );
	const leadOf = ( ym ) => ( day( ym + '-01' ).getDay() - B.week + 7 ) % 7;
	const daysIn = ( ym ) => {
		const [ y, m ] = ym.split( '-' ).map( Number );
		return new Date( y, m, 0 ).getDate();
	};
	function cal( ym, on, act, o = {} ) {
		let g = weekdays().map( ( x ) => `<span aria-hidden="true">${ h( x.slice( 0, 2 ) ) }</span>` ).join( '' ) + '<i></i>'.repeat( leadOf( ym ) );
		for ( let d = 1; d <= daysIn( ym ); d++ ) {
			const s = `${ ym }-${ p2( d ) }`, at = S.shows.find( ( x ) => x.date === s && onPage( x ) ), rng = o.from && o.to && s > o.from && s < o.to;
			g += `<button type="button" data-a="${ act }" data-v="${ s }" aria-pressed="${ on.includes( s ) }" aria-label="${ h( nice( s, true ) + ( at ? ', ' + at.title : '' ) ) }" class="${ s < TODAY ? 'past ' : '' }${ s === TODAY ? 'today ' : '' }${ at ? 'has ' : '' }${ rng ? 'rng' : '' }" ${ at ? `style="${ paint( at.status ) }"` : '' }>${ d }</button>`;
		}
		return `<div class="cal"><header>${ o.nav !== 2 ? `<button type="button" class="ic" data-a="calgo" data-v="-1" aria-label="${ __( 'Month before', 'laminate-tour-dates' ) }">${ ico( 'left' ) }</button>` : '' }<h3>${ h( monYear( ym + '-01' ) ) }</h3>${ o.nav !== 1 ? `<button type="button" class="ic" data-a="calgo" data-v="1" aria-label="${ __( 'Next month', 'laminate-tour-dates' ) }">${ ico( 'right' ) }</button>` : '' }</header><div class="g">${ g }</div></div>`;
	}
	function pickDate( at, title, start, fn, extra = '' ) {
		U.cal = { ym: ( start || TODAY ).slice( 0, 7 ), on: start ? [ start ] : [], fn };
		U.cal.draw = () => `<h2>${ h( title ) }</h2>${ cal( U.cal.ym, U.cal.on, 'calpick' ) }${ extra }`;
		pop( at, U.cal.draw(), { label: title } );
	}
	A.calgo = ( el ) => {
		const v = el.dataset.v;
		if ( el.closest( '#pop' ) ) {
			U.cal.ym = ymAdd( U.cal.ym, +v );
			$( '#pop' ).innerHTML = U.cal.draw();
			$( `#pop [data-a=calgo][data-v="${ v }"]` ).focus();
		} else {
			U.f.ym = ymAdd( U.f.ym, +v );
			drawStep();
			$( `#step [data-a=calgo][data-v="${ v }"]` )?.focus( { preventScroll: true } );
		}
	};
	A.calpick = ( el ) => {
		const c = U.cal, v = el.dataset.v;
		if ( ! c.many ) {
			unpop();
			c.fn( v );
			return;
		}
		c.on = c.on.includes( v ) ? c.on.filter( ( x ) => x !== v ) : [ ...c.on, v ].sort();
		$( '#pop' ).innerHTML = c.draw();
		$( `#pop [data-v="${ v }"]` ).focus();
	};

	/* ---------- What fans see: drawn by the server, so it is exactly the real thing ---------- */
	const wire = ( s ) => {
		const o = { id: s.id || 0 };
		FIELDS.forEach( ( k ) => {
			if ( s[ k ] !== undefined ) {
				o[ k ] = s[ k ];
			}
		} );
		return o;
	};
	/* Names wrap between words, as on the real page: laminate.js makes a name smaller when one word is too long for its line */
	function fitName( a ) {
		const words = document.createRange(), node = a.firstChild;
		if ( ! node || node.nodeType !== 3 || ! a.offsetWidth ) {
			return;
		}
		const broken = () => {
			const edge = a.parentNode.getBoundingClientRect().right;
			return [ ...node.data.matchAll( /\S+/g ) ].some( ( m ) => {
				words.setStart( node, m.index );
				words.setEnd( node, m.index + m[ 0 ].length );
				const at = words.getClientRects();
				return at.length && ( at[ at.length - 1 ].top - at[ 0 ].top > 2 || at[ 0 ].right > edge + 1 );
			} );
		};
		a.style.fontSize = '';
		for ( let size = parseFloat( getComputedStyle( a ).fontSize ); size > 13 && broken(); ) {
			size = Math.max( 13, size - 1 );
			a.style.fontSize = size + 'px';
		}
	}
	/* Fits again when the panel changes width, such as when an iPad is turned */
	const nameWidths = new WeakMap(), nameSizes = new ResizeObserver( ( all ) => all.forEach( ( e ) => {
		const w = Math.round( e.contentRect.width );
		if ( w && nameWidths.get( e.target ) !== w ) {
			nameWidths.set( e.target, w );
			fitName( e.target.querySelector( 'a' ) );
		}
	} ) );
	function fitNames( box ) {
		const names = [ ...box.querySelectorAll( '.lamtd-row .lamtd-venue > a' ) ];
		names.forEach( ( a ) => {
			fitName( a );
			nameSizes.observe( a.parentNode );
		} );
		document.fonts.ready.then( () => names.forEach( fitName ) );
	}
	let seeing = 0, seeLater;
	function fanSee( sel, shows, o = {} ) {
		const me = ++seeing;
		clearTimeout( seeLater );
		if ( ! shows.length ) {
			if ( $( sel ) ) {
				$( sel ).innerHTML = '';
			}
			return;
		}
		seeLater = setTimeout( () => {
			post( 'preview', { shows: shows.map( ( s, i ) => Object.assign( wire( s ), o.lineUp && ! i ? { line_up: 1 } : {} ) ) } ).then( ( r ) => {
				if ( me === seeing && $( sel ) ) {
					$( sel ).innerHTML = `<div inert>${ r.html }</div>${ o.more ? `<p class="moreq">${ h( o.more ) }</p>` : '' }`;
					fitNames( $( sel ) );
				}
			}, () => {} );
		}, o.now ? 0 : 220 );
	}
	const photos = {};
	/* Addresses for photo IDs, fetched once each */
	function withPhotos( ids, fn ) {
		const need = ids.filter( ( id ) => id && ! ( id in photos ) );
		if ( ! need.length ) {
			return;
		}
		need.forEach( ( id ) => {
			photos[ id ] = '';
		} );
		api( { path: 'laminate/v1/backstage/photos?ids=' + need.join( ',' ) } ).then( ( r ) => {
			Object.assign( photos, r );
			fn();
		}, () => {} );
	}
	/* The show as a tour pass */
	function pass( s ) {
		const t = tourOf( s ), n = noticeOf( s ), pic = s.photo && photos[ s.photo ] || B.photo;
		const when = ! s.date ? __( 'Which day?', 'laminate-tour-dates' ) : s.end_date > s.date ? `${ dnum( s.date ) }–${ s.end_date.slice( 0, 7 ) === s.date.slice( 0, 7 ) ? '' : mon3( s.date ) + ' ' }${ dnum( s.end_date ) } ${ mon3( s.end_date ) }` : dayShort( s.date ).replace( ',', '' );
		return `<div class="pass ${ s.date && s.title ? '' : 'none' }"><div class="ph" ${ pic ? `style="background-image:url('${ h( encodeURI( decodeURI( pic ) ) ) }')"` : '' }></div>${ n && noticeWords( s ) ? `<span class="ng" style="--c:${ TONE[ s.notice === 'custom' ? s.notice_tone : n[ 1 ] ] }">${ h( noticeWords( s ) ) }</span>` : '' }<div class="tx"><div class="dt">${ h( when ) }</div><div class="vn">${ h( s.title || __( 'Which venue?', 'laminate-tour-dates' ) ) }</div><div class="ci">${ h( placeLong( s ) ) }${ s.time ? `<br>${ clk( s.time ) }` : '' }</div><div class="ft"><span>${ h( t && s.type !== 'festival' ? t.name : B.artist ) }</span>${ B.mark }</div></div></div>`;
	}

	/* ---------- Around the page ---------- */
	function drawNav() {
		const one = ( n ) => `${ ico( n.key ) }<span>${ h( n.label ) }</span>${ n.count ? `<b class="n">${ +n.count }</b>` : '' }`;
		const link = ( n ) => n.key === U.place ? `<button data-a="home" aria-current="page">${ one( n ) }</button>` : n.here || n.key === 'shows' ? `<button data-a="go" data-v="${ n.key }">${ one( n ) }</button>` : `<a href="${ h( n.url ) }">${ one( n ) }</a>`;
		$( '#lbs-rail' ).innerHTML = `<span class="logo">${ B.mark }</span>${ B.nav.map( link ).join( '' ) }<span class="gap"></span><button id="helpb" data-a="help">${ ico( 'help' ) }<span>${ __( 'Help', 'laminate-tour-dates' ) }</span></button><a href="${ h( B.urls.wp ) }">${ ico( 'back' ) }<span>WordPress</span></a>`;
		const look = B.nav.find( ( n ) => n.key === 'look' ), second = B.nav.find( ( n ) => n.key !== 'shows' && n.key !== 'look' );
		$( '#lbs-mob' ).innerHTML = link( B.nav[ 0 ] ) + ( second ? link( second ) : '<i></i>' ) + `<button class="add" data-a="add" aria-label="${ __( 'Add shows', 'laminate-tour-dates' ) }"><span>${ ico( 'plus' ) }</span></button>` + ( look ? link( look ) : '<i></i>' ) + `<button data-a="mobmore" id="mobm">${ ico( 'dots' ) }<span>${ __( 'More', 'laminate-tour-dates' ) }</span></button>`;
	}
	const helpItems = () => `<a class="mi" href="${ h( B.urls.help ) }" target="_blank" rel="noopener">${ ico( 'help' ) }<span>${ __( 'Read the guide', 'laminate-tour-dates' ) }</span></a><a class="mi" href="${ h( B.urls.classic ) }">${ ico( 'select' ) }<span>${ __( 'WordPress list', 'laminate-tour-dates' ) }<small>${ __( 'The plain list of shows, with WordPress’s own tools', 'laminate-tour-dates' ) }</small></span></a>${ B.binned ? `<a class="mi" href="${ h( B.urls.bin ) }">${ ico( 'bin' ) }<span>${ __( 'Open the bin', 'laminate-tour-dates' ) }</span></a>` : '' }`;
	A.help = ( el ) => pop( el, `<h2>${ __( 'Help', 'laminate-tour-dates' ) }</h2>${ helpItems() }`, { label: __( 'Help', 'laminate-tour-dates' ) } );
	A.mobmore = ( el ) => {
		const second = B.nav.find( ( n ) => n.key !== 'shows' && n.key !== 'look' );
		pop( el, B.nav.filter( ( n ) => n.key !== 'shows' && n.key !== 'look' && n !== second ).map( ( n ) => n.here ? item( 'go', n.key, n.key, h( n.label ) ) : `<a class="mi" href="${ h( n.url ) }">${ ico( n.key ) }<span>${ h( n.label ) }</span></a>` ).join( '' ) + `<hr>${ helpItems() }<hr><a class="mi" href="${ h( B.urls.wp ) }">${ ico( 'back' ) }<span>WordPress</span></a>`, { label: __( 'More', 'laminate-tour-dates' ) } );
	};
	A.home = () => {
		$( '#lbs-main' ).scrollTo( { top: 0, behavior: calm() ? 'auto' : 'smooth' } );
	};

	/* ---------- The front page ---------- */
	const ticketButton = ( s ) => `<button class="st ${ s.status === 'near' && s.notice !== 'postponed' ? 'pct' : '' }" id="st${ s.id }" data-a="status" data-v="${ s.id }" style="${ s.notice === 'postponed' && s.status !== 'cancelled' ? '--c:#FFC93C;--f:#0A1033' : paint( s.status ) };--p:${ fill( s ) }%" aria-label="${ /* translators: %s: ticket status */ h( sprintf( __( 'Tickets: %s. Change', 'laminate-tour-dates' ), badge( s ) ) ) }"><span>${ h( badge( s ) ) }</span>${ ico( 'down' ) }</button>`;
	function row( s ) {
		const n = noticeOf( s ), t = s.type === 'festival' ? null : tourOf( s ), on = U.sel && U.sel.includes( s.id ), acts = s.running.filter( ( r ) => r.kind === 'act' && r.name && r.name !== B.artist ).map( ( r ) => r.name );
		const facts = [
			s.type === 'festival' ? __( 'Festival', 'laminate-tour-dates' ) : '', place( s ), clk( s.time ),
			/* translators: %s: support acts */
			acts.length ? sprintf( __( 'with %s', 'laminate-tour-dates' ), acts.slice( 0, 2 ).join( ', ' ) ) : '',
			s.secret ? __( 'Secret show', 'laminate-tour-dates' ) : '',
			/* translators: %s: date */
			s.live_on ? sprintf( __( 'goes live %s', 'laminate-tour-dates' ), nice( s.live_on ) ) : '',
			s.post === 'pending' ? __( 'waiting for review', 'laminate-tour-dates' ) : ''
		];
		const note = s.notice_note ? ', ' + s.notice_note : '';
		return `<li class="row ${ s.status === 'cancelled' ? 'off' : '' } ${ on ? 'sel' : '' } ${ U.fresh.includes( s.id ) ? 'fresh' : '' }" id="r${ s.id }"><div class="d"><b>${ s.date ? dnum( s.date ) + ( s.end_date > s.date ? '–' + dnum( s.end_date ) : '' ) : '?' }</b>${ s.date ? h( wd( s.date ) ) : '' }</div>
			<button class="m" data-a="${ U.sel ? 'tick' : 'edit' }" data-v="${ s.id }" ${ U.sel ? `aria-pressed="${ !! on }"` : '' }>${ n && noticeWords( s ) ? `<em style="--n:${ TONE[ s.notice === 'custom' ? s.notice_tone : n[ 1 ] ] }">${ n[ 2 ] }${ h( noticeWords( s ) + note ) }</em>` : '' }<strong>${ h( s.title || __( 'Venue to come', 'laminate-tour-dates' ) ) }</strong><span>${ t ? `<i style="--t:${ h( t.color ) }" title="${ h( t.name ) }"></i>` : '' }${ h( facts.filter( Boolean ).join( ', ' ) ) }</span></button>
			${ s.post === 'pending' && ! B.can.publish ? '<span></span>' : ! onPage( s ) ? `<button class="btn" data-a="golive" data-v="${ s.id }">${ B.can.publish ? __( 'Publish', 'laminate-tour-dates' ) : __( 'Send for review', 'laminate-tour-dates' ) }</button>` : been( s ) ? `<button class="btn" data-a="edit" data-v="${ s.id }" data-s="After">${ songless( s ) ? __( 'Add set list and photos', 'laminate-tour-dates' ) : __( 'Set list and photos', 'laminate-tour-dates' ) }</button>` : ticketButton( s ) }${ U.sel ? `<button class="ic more" data-a="tick" data-v="${ s.id }" aria-label="${ /* translators: %s: venue */ h( sprintf( __( 'Choose %s', 'laminate-tour-dates' ), s.title ) ) }" aria-pressed="${ !! on }"><span class="ck">${ on ? ico( 'check' ) : '' }</span></button>` : `<button class="ic more" id="mo${ s.id }" data-a="more" data-v="${ s.id }" aria-label="${ /* translators: %s: venue */ h( sprintf( __( 'More for %s', 'laminate-tour-dates' ), s.title ) ) }">${ ico( 'dots' ) }</button>` }</li>`;
	}
	function months( l ) {
		const groups = [];
		l.forEach( ( s ) => {
			const k = s.date.slice( 0, 7 );
			if ( ! groups.length || groups[ groups.length - 1 ].k !== k ) {
				groups.push( { k, l: [] } );
			}
			groups[ groups.length - 1 ].l.push( s );
		} );
		return groups.map( ( g ) => `<h2 class="mon">${ g.k ? h( g.k.slice( 0, 4 ) === TODAY.slice( 0, 4 ) ? mon( g.k + '-01' ) : monYear( g.k + '-01' ) ) : __( 'No date yet', 'laminate-tour-dates' ) } <span>${ nShows( g.l.length ) }</span></h2><ul class="rows">${ g.l.map( row ).join( '' ) }</ul>` ).join( '' );
	}
	function month() {
		U.ym = U.ym || ( coming()[ 0 ]?.date || TODAY ).slice( 0, 7 );
		let c = '<i></i>'.repeat( leadOf( U.ym ) );
		for ( let d = 1; d <= daysIn( U.ym ); d++ ) {
			const s = `${ U.ym }-${ p2( d ) }`, on = S.shows.filter( ( x ) => x.date && x.date <= s && last( x ) >= s ).sort( byDate );
			c += `<div class="c ${ s === TODAY ? 'today' : '' }"><b>${ d }</b>${ on.map( ( e ) => `<button class="ev ${ onPage( e ) ? '' : 'dr' }" data-a="edit" data-v="${ e.id }" style="${ paint( e.status ) }" aria-label="${ h( e.title + ', ' + nice( s ) ) }">${ h( e.city || e.title ) }</button>` ).join( '' ) || ( s >= TODAY ? `<button class="plus" data-a="add" data-s="${ s }" aria-label="${ /* translators: %s: date */ h( sprintf( __( 'Add a show on %s', 'laminate-tour-dates' ), nice( s ) ) ) }">${ ico( 'plus' ) }</button>` : '' ) }</div>`;
		}
		return `<div class="month"><header><h2>${ h( monYear( U.ym + '-01' ) ) }</h2><button class="ic" data-a="ym" data-v="-1" aria-label="${ __( 'Month before', 'laminate-tour-dates' ) }">${ ico( 'left' ) }</button><button class="ic" data-a="ym" data-v="1" aria-label="${ __( 'Next month', 'laminate-tour-dates' ) }">${ ico( 'right' ) }</button></header><div class="g">${ weekdays().map( ( x ) => `<span>${ h( x ) }</span>` ).join( '' ) }${ c }</div></div>`;
	}
	function empty() {
		const [ t, p ] = {
			up: [ __( 'Nothing coming up', 'laminate-tour-dates' ), __( 'Type a date the way you’d text it and it lands here.', 'laminate-tour-dates' ) ],
			past: [ __( 'No past shows yet', 'laminate-tour-dates' ), __( 'The morning after a show, it moves here so you can add the set list and photos.', 'laminate-tour-dates' ) ],
			drafts: [ __( 'No drafts', 'laminate-tour-dates' ), __( 'Shows you’re not ready to announce wait here. Fans can’t see them.', 'laminate-tour-dates' ) ]
		}[ U.tab ];
		return `<div class="empty"><h2>${ t }</h2><p class="quiet">${ p }</p>${ U.tab === 'up' ? `<button class="btn go" data-a="add">${ __( 'Add shows', 'laminate-tour-dates' ) }</button>` : '' }</div>`;
	}
	function hero( up ) {
		const next = up.find( live );
		let m = '', road = '';
		up.slice( 0, 60 ).forEach( ( s ) => {
			const k = s.date.slice( 0, 7 );
			if ( k !== m ) {
				m = k;
				road += `<span class="mo">${ h( mon3( s.date ) ) }</span>`;
			}
			road += `<button data-a="jump" data-v="${ s.id }" style="${ paint( s.status ) }" aria-label="${ h( [ nice( s.date ), s.title, badge( s ) ].join( ', ' ) ) }">${ h( wd( s.date ) ) }<b>${ dnum( s.date ) }</b></button>`;
		} );
		const at = next && [ nice( next.date ), next.city, next.doors ? /* translators: %s: time */ sprintf( __( 'doors %s', 'laminate-tour-dates' ), clk( next.doors ) ) : '' ].filter( Boolean ).join( ', ' );
		const pic = next && next.photo && photos[ next.photo ] || B.photo;
		return `<header class="hero ${ pic ? 'pic' : '' }" ${ pic ? `style="background-image:url('${ h( encodeURI( decodeURI( pic ) ) ) }')"` : '' }><div class="top"><h1 tabindex="-1">${ __( 'Shows', 'laminate-tour-dates' ) }</h1><button class="find" id="findb" data-a="find" aria-label="${ __( 'Search', 'laminate-tour-dates' ) }">${ ico( 'search' ) }<span class="hide-s">${ __( 'Search', 'laminate-tour-dates' ) }</span></button><button class="btn rb" data-a="add">${ ico( 'plus' ) }${ __( 'Add shows', 'laminate-tour-dates' ) }</button></div>
			<div class="next">${ next ? `<p class="when">${ h( soonness( next.date ) ) }</p><h2>${ h( next.title ) }</h2><p class="at">${ h( at ) }</p><div class="acts"><button class="btn" data-a="edit" data-v="${ next.id }">${ ico( 'edit' ) }${ __( 'Edit', 'laminate-tour-dates' ) }</button>${ next.status === 'out' ? '' : `<button class="btn" data-a="setst" data-v="${ next.id }" data-s="out">${ __( 'Mark sold out', 'laminate-tour-dates' ) }</button>` }</div>` : `<h2>${ __( 'Nothing coming up', 'laminate-tour-dates' ) }</h2><div class="acts"><button class="btn" data-a="add">${ __( 'Add shows', 'laminate-tour-dates' ) }</button></div>` }</div>
			${ road ? `<div class="road" role="group" aria-label="${ __( 'The road ahead', 'laminate-tour-dates' ) }" tabindex="-1">${ road }</div>` : '' }</header>`;
	}
	function nudges( up ) {
		const n = up.filter( needsLink ).length, sale = up.find( ( s ) => s.status === 'soon' && s.onsale && s.onsale.slice( 0, 10 ) >= TODAY );
		let o = '';
		if ( n ) {
			/* translators: %d: number of dates */
			o += `<button data-a="links"><i></i>${ sprintf( _n( '%d date needs a ticket link', '%d dates need a ticket link', n, 'laminate-tour-dates' ), n ) }</button>`;
		}
		if ( sale ) {
			const g = gap( sale.onsale.slice( 0, 10 ) );
			/* translators: %s: venue */
			const words = ! g ? sprintf( __( '%s goes on sale today', 'laminate-tour-dates' ), sale.title ) : /* translators: 1: venue, 2: number of days */ sprintf( _n( '%1$s goes on sale in %2$d day', '%1$s goes on sale in %2$d days', g, 'laminate-tour-dates' ), sale.title, g );
			o += `<button data-a="edit" data-v="${ sale.id }" data-s="Tickets"><i style="--c:var(--sky)"></i>${ h( words ) }</button>`;
		}
		return o ? `<div class="nudges">${ o }</div>` : '';
	}
	function first() {
		return `<div class="page"><div class="ph1"><h1 tabindex="-1">${ __( 'Shows', 'laminate-tour-dates' ) }</h1></div><div class="empty"><h2>${ __( 'Your first show', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Type it the way you’d text it, or paste your whole tour.', 'laminate-tour-dates' ) }</p><button class="btn rb" data-a="add">${ ico( 'plus' ) }${ __( 'Add shows', 'laminate-tour-dates' ) }</button>${ B.can.manage ? `<p class="quiet or"><button data-a="setup">${ __( 'Set up your name, look and page first', 'laminate-tour-dates' ) }</button><button data-a="sample">${ __( 'Or try it with a sample tour', 'laminate-tour-dates' ) }</button></p>` : '' }</div></div>`;
	}
	let drawn = '';
	function render( part ) {
		if ( U.place !== 'shows' ) {
			P[ U.place ].draw( part );
			return;
		}
		const m = $( '#lbs-main' ), y = m.scrollTop, x = $( '.road' )?.scrollLeft || 0, was = drawn, held = document.activeElement?.id;
		const l = lists(), up = l.up;
		drawn = U.tab + U.view;
		if ( up[ 0 ]?.photo ) {
			withPhotos( [ up.find( live )?.photo ], render );
		}
		if ( ! S.shows.length ) {
			m.innerHTML = first();
			return;
		}
		const tabs = [ [ 'up', __( 'Coming up', 'laminate-tour-dates' ) ], [ 'past', __( 'Past', 'laminate-tour-dates' ) ], [ 'drafts', __( 'Drafts', 'laminate-tour-dates' ) + ( l.drafts.length ? ' ' + l.drafts.length : '' ) ] ];
		m.innerHTML = `${ hero( up ) }<div class="page"><div class="bar"><div class="seg" role="group" aria-label="${ __( 'Which shows', 'laminate-tour-dates' ) }">${ tabs.map( ( [ k, t ] ) => `<button id="tab-${ k }" data-a="tab" data-v="${ k }" aria-pressed="${ U.tab === k && U.view === 'list' }">${ t }</button>` ).join( '' ) }</div><span class="sp"></span><div class="seg" role="group" aria-label="${ __( 'View', 'laminate-tour-dates' ) }"><button id="v-list" data-a="view" data-v="list" aria-pressed="${ U.view === 'list' }">${ __( 'List', 'laminate-tour-dates' ) }</button><button id="v-cal" data-a="view" data-v="cal" aria-pressed="${ U.view === 'cal' }">${ __( 'Calendar', 'laminate-tour-dates' ) }</button></div>${ U.view === 'list' ? `<button class="btn" id="selb" data-a="select" aria-pressed="${ !! U.sel }">${ U.sel ? __( 'Done', 'laminate-tour-dates' ) : ico( 'select' ) + __( 'Select', 'laminate-tour-dates' ) }</button>` : '' }</div>
			${ U.view === 'cal' ? month() : ( U.tab === 'up' && ! U.sel ? nudges( up ) : '' ) + ( l[ U.tab ].length ? months( l[ U.tab ] ) : empty() ) }</div>
			${ U.sel ? `<div class="bulk"><div><b>${ /* translators: %d: number of shows */ sprintf( __( '%d chosen', 'laminate-tour-dates' ), U.sel.length ) }</b>${ [ [ 'bulkst', __( 'Tickets', 'laminate-tour-dates' ) ], [ 'bulknt', __( 'Notice', 'laminate-tour-dates' ) ] ].map( ( [ a, t ] ) => `<button class="btn" data-a="${ a }" ${ U.sel.length ? '' : 'disabled' }>${ t }</button>` ).join( '' ) }<button class="btn" data-a="bulkbin" ${ U.sel.length ? '' : 'disabled' } aria-label="${ __( 'Move to the bin', 'laminate-tour-dates' ) }">${ ico( 'bin' ) }</button></div></div>` : '' }`;
		m.scrollTop = was === drawn ? y : 0;
		if ( $( '.road' ) ) {
			$( '.road' ).scrollLeft = x;
		}
		if ( held && ! $( '#pop' ) && ! $( '#ov' ) ) {
			document.getElementById( held )?.focus( { preventScroll: true } );
		}
	}
	const showFresh = ( ids ) => {
		U.fresh = ids;
		render();
		$( '#r' + ids[ 0 ] )?.scrollIntoView( { block: 'center', behavior: calm() ? 'auto' : 'smooth' } );
		setTimeout( () => {
			U.fresh = [];
		}, 1900 );
	};
	A.ym = ( el ) => {
		U.ym = ymAdd( U.ym, +el.dataset.v );
		render();
		$( `.month [data-a=ym][data-v="${ el.dataset.v }"]` ).focus( { preventScroll: true } );
	};
	A.tab = ( el ) => {
		Object.assign( U, { tab: el.dataset.v, sel: null, view: 'list' } );
		render();
	};
	A.view = ( el ) => {
		Object.assign( U, { view: el.dataset.v, sel: null } );
		render();
	};
	A.select = () => {
		U.sel = U.sel ? null : [];
		render();
	};
	A.tick = ( el ) => {
		const v = +el.dataset.v, a = el.dataset.a, more = el.classList.contains( 'more' );
		U.sel = U.sel.includes( v ) ? U.sel.filter( ( x ) => x !== v ) : [ ...U.sel, v ];
		render();
		$( `#r${ v } ${ more ? '.more' : '.m' }[data-a=${ a }]` ).focus( { preventScroll: true } );
	};
	A.links = () => A.edit( { dataset: { v: coming().find( needsLink ).id, s: 'Tickets' } } );
	A.jump = ( el ) => {
		Object.assign( U, { tab: 'up', view: 'list', sel: null } );
		showFresh( [ +el.dataset.v ] );
	};

	/* Search */
	A.find = ( el ) => {
		pop( el, `<label class="lab" for="fq">${ __( 'Find a show', 'laminate-tour-dates' ) }</label><input class="in big" id="fq" data-i="fq" placeholder="${ __( 'A city, a venue, a tour', 'laminate-tour-dates' ) }" autocomplete="off"><div id="fr"></div>`, { wide: 1, focus: '#fq', label: __( 'Search', 'laminate-tour-dates' ) } );
		I.fq( $( '#fq' ) );
	};
	I.fq = ( el ) => {
		const q = read.fold( el.value ), all = [ ...coming(), ...lists().drafts, ...lists().past ];
		const hit = ! q ? all.slice( 0, 6 ) : all.filter( ( s ) => read.fold( [ s.title, s.city, land( s.country ), tourOf( s )?.name || '', s.date ? nice( s.date, true ) + ' ' + mon( s.date ) : '' ].join( ' ' ) ).includes( q ) ).slice( 0, 12 );
		$( '#fr' ).innerHTML = hit.map( ( s ) => `<button class="mi" data-a="edit" data-v="${ s.id }"><i style="${ paint( s.status ) }"></i><span>${ h( s.title || __( 'Venue to come', 'laminate-tour-dates' ) ) }<small>${ h( [ nice( s.date, been( s ) ), place( s ), onPage( s ) ? '' : __( 'Draft', 'laminate-tour-dates' ) ].filter( Boolean ).join( ', ' ) ) }</small></span></button>` ).join( '' ) || `<p class="quiet none">${ __( 'Nothing matches that.', 'laminate-tour-dates' ) }</p>`;
	};

	/* Tickets, from the list */
	const statusMenu = ( title, on, act, v = '' ) => `<h2>${ h( title ) }</h2>${ Object.keys( STAT ).map( ( k ) => `<button class="mi" data-a="${ act }" data-v="${ h( v ) }" data-s="${ k }" aria-pressed="${ on === k }"><i style="${ paint( k ) }"></i><span>${ h( B.status[ k ] ) }</span>${ on === k ? ico( 'check' ) : '' }</button>` ).join( '' ) }`;
	const slider = ( v, act, id = '' ) => `<span class="rg"><input type="range" min="1" max="99" value="${ v }" data-i="${ act }" data-v="${ id }" style="--v:${ v }%"><output>${ v }%</output></span>`;
	const slid = ( el ) => {
		el.style.setProperty( '--v', el.value + '%' );
		el.nextElementSibling.value = el.value + '%';
	};
	const fullTo = ( s, v ) => s.near_mode === 'text' ? { near_fill: String( v ) } : { left: 100 - v };
	A.status = ( el ) => {
		const s = get( el.dataset.v );
		pop( el, statusMenu( s.title, s.status, 'setst', s.id ) + ( s.status === 'near' ? `<hr><label class="f in-pop"><b>${ __( 'How full it looks', 'laminate-tour-dates' ) }</b>${ slider( fill( s ), 'full', s.id ) }</label>` : '' ), { label: /* translators: %s: venue */ sprintf( __( 'Tickets for %s', 'laminate-tour-dates' ), s.title ) } );
	};
	A.setst = ( el ) => {
		const s = get( el.dataset.v ), k = el.dataset.s;
		unpop();
		if ( k === s.status ) {
			return;
		}
		if ( k === 'cancelled' ) {
			A.cancel( { dataset: { v: s.id } } );
			return;
		}
		U.fresh = [ s.id ];
		change( `${ s.title }: ${ B.status[ k ] }`, s.id, toStatus( s, k ) );
	};
	I.full = ( el ) => {
		slid( el );
		$( '#st' + el.dataset.v )?.style.setProperty( '--p', el.value + '%' );
	};
	/* Saved once the slider is let go */
	document.addEventListener( 'change', ( e ) => {
		if ( e.target.dataset?.i === 'full' ) {
			const s = get( e.target.dataset.v );
			change( '', s.id, fullTo( s, +e.target.value ), { quiet: true } );
		}
	} );
	const noticeMenu = ( act, v = '' ) => `<h2>${ __( 'Notice', 'laminate-tour-dates' ) }</h2>` + Object.entries( B.notices ).filter( ( [ k ] ) => ! [ 'custom', 'cancelled' ].includes( k ) ).map( ( [ k, [ t, c ] ] ) => item( act, v, TONE[ c ], h( t ), `data-s="${ k }"` ) ).join( '' ) + item( act, v, '', __( 'No notice', 'laminate-tour-dates' ), 'data-s=""' );
	const bulk = ( make ) => {
		const ids = U.sel;
		unpop( true );
		U.sel = null;
		U.fresh = ids;
		/* translators: %d: number of shows */
		commit( sprintf( _n( '%d show changed', '%d shows changed', ids.length, 'laminate-tour-dates' ), ids.length ), ids.map( ( id ) => ( { do: 'save', id, fields: make( get( id ) ) } ) ) );
	};
	A.bulkst = ( el ) => pop( el, statusMenu( __( 'Tickets', 'laminate-tour-dates' ), '', 'bulkset' ) );
	A.bulkset = ( el ) => bulk( ( s ) => toStatus( s, el.dataset.s ) );
	A.bulknt = ( el ) => pop( el, noticeMenu( 'bulkntset' ) );
	A.bulkntset = ( el ) => bulk( () => ( { notice: el.dataset.s, notice_text: '', notice_note: '' } ) );
	/* The bin can be undone, unless this site deletes at once. Then ask first. */
	const toBin = ( ids, at ) => {
		const one = ids.length === 1 && get( ids[ 0 ] ).title;
		const go = () => {
			shut();
			U.sel = null;
			B.binned += ids.length;
			/* translators: %s: venue */
			commit( one ? sprintf( __( '%s moved to the bin', 'laminate-tour-dates' ), one ) : /* translators: %d: number of shows */ sprintf( _n( '%d show moved to the bin', '%d shows moved to the bin', ids.length, 'laminate-tour-dates' ), ids.length ), ids.map( ( id ) => ( { do: 'bin', id } ) ) );
		};
		if ( B.can.bin ) {
			go();
			return;
		}
		U.sure = go;
		pop( at, `<h2>${ __( 'Delete for good?', 'laminate-tour-dates' ) }</h2><p>${ __( 'This site has no bin, so this can’t be undone.', 'laminate-tour-dates' ) }</p><div class="end"><button class="btn" data-a="unpop">${ __( 'Keep it', 'laminate-tour-dates' ) }</button><button class="btn bad" data-a="sure">${ __( 'Delete', 'laminate-tour-dates' ) }</button></div>`, { wide: 1 } );
	};
	A.sure = () => U.sure();
	A.bulkbin = ( el ) => toBin( U.sel, el );
	A.bin = ( el ) => toBin( [ +el.dataset.v ], el );
	A.more = ( el ) => {
		const s = get( el.dataset.v ), v = s.id;
		pop( el, item( 'edit', v, 'edit', __( 'Edit', 'laminate-tour-dates' ) ) + item( 'copy', v, 'copy', __( 'Copy to other dates', 'laminate-tour-dates' ) ) + `<a class="mi" href="${ h( s.url ) }" target="_blank" rel="noopener">${ ico( 'eye' ) }<span>${ __( 'See its page', 'laminate-tour-dates' ) }</span></a>` +
			( ! onPage( s ) || been( s ) ? '' : item( 'postpone', v, 'pause', __( 'Postpone or move', 'laminate-tour-dates' ) ) + ( s.status === 'cancelled' ? '' : item( 'cancel', v, 'x', __( 'Cancel the show', 'laminate-tour-dates' ) ) ) ) + ( onPage( s ) ? item( 'hide', v, 'back', __( 'Back to drafts', 'laminate-tour-dates' ) ) : '' ) +
			( s.bin ? `<hr><button class="mi bad" data-a="bin" data-v="${ v }">${ ico( 'bin' ) }<span>${ __( 'Move to the bin', 'laminate-tour-dates' ) }</span></button>` : '' ), { label: /* translators: %s: venue */ sprintf( __( 'More for %s', 'laminate-tour-dates' ), s.title ) } );
	};
	A.hide = ( el ) => {
		const s = get( el.dataset.v );
		unpop();
		/* translators: %s: venue */
		commit( sprintf( __( '%s is a draft now. Fans can’t see it', 'laminate-tour-dates' ), s.title ), [ { do: 'save', id: s.id, fields: {}, post: 'draft' } ] );
	};
	A.golive = ( el ) => {
		const s = get( el.dataset.v );
		if ( ! s.date || ! s.title ) {
			A.edit( { dataset: { v: s.id, s: s.date ? 'Where' : 'When' } } );
			return;
		}
		commit( B.can.publish ? /* translators: %s: venue */ sprintf( __( '%s is live', 'laminate-tour-dates' ), s.title ) : __( 'Sent for review', 'laminate-tour-dates' ), [ { do: 'save', id: s.id, fields: {}, post: 'publish' } ] ).then( ( r ) => {
			if ( r && ! r.errors.length && B.can.publish ) {
				U.tab = tabOf( get( s.id ) );
				showFresh( [ s.id ] );
			}
		} );
	};
	A.copy = ( el ) => {
		const s = get( el.dataset.v ), title = /* translators: %s: venue */ sprintf( __( 'Copy %s', 'laminate-tour-dates' ), s.title );
		U.cal = { many: 1, on: [], ym: ( s.date > TODAY ? s.date : TODAY ).slice( 0, 7 ) };
		U.cal.draw = () => `<h2>${ h( title ) }</h2>${ cal( U.cal.ym, U.cal.on, 'calpick' ) }<div class="end"><button class="btn go" data-a="copygo" data-v="${ s.id }" ${ U.cal.on.length ? '' : 'disabled' }>${ U.cal.on.length ? /* translators: %d: number of dates */ sprintf( _n( 'Add %d date', 'Add %d dates', U.cal.on.length, 'laminate-tour-dates' ), U.cal.on.length ) : __( 'Tap the dates', 'laminate-tour-dates' ) }</button></div>`;
		pop( $( '#mo' + s.id ), U.cal.draw(), { label: title } );
	};
	A.copygo = ( el ) => {
		const s = get( el.dataset.v ), on = U.cal.on;
		unpop();
		commit( /* translators: %d: number of dates */ sprintf( _n( '%d date added', '%d dates added', on.length, 'laminate-tour-dates' ), on.length ), on.map( ( d ) => ( {
			do: 'save', post: onPage( s ) ? 'publish' : 'draft',
			// Everything about the night, without what belongs to that one date.
			fields: Object.assign( wire( s ), toDate( s, d ), { id: undefined, status: [ 'cancelled', 'out' ].includes( s.status ) ? 'on' : s.status, onsale: s.onsale.slice( 0, 10 ) >= TODAY ? s.onsale : '', notice: '', notice_text: '', notice_note: '', notice_until: '', old_date: '', old_venue: '', setlist: '', gallery: '', playlist: '', media: '', video: '' } )
		} ) ) ).then( ( r ) => {
			if ( r && r.shows.length ) {
				Object.assign( U, { tab: tabOf( r.shows[ 0 ] ), view: 'list' } );
				showFresh( r.shows.map( ( x ) => x.id ) );
			}
		} );
	};
	A.postpone = ( el ) => {
		const s = get( el.dataset.v );
		pickDate( $( '#mo' + s.id ) || el, __( 'When is it now?', 'laminate-tour-dates' ), s.date, ( d ) => {
			if ( d === s.date ) {
				return;
			}
			shut();
			U.fresh = [ s.id ];
			/* translators: 1: venue, 2: date */
			change( sprintf( __( '%1$s moved to %2$s', 'laminate-tour-dates' ), s.title, nice( d ) ), s.id, Object.assign( toDate( s, d ), { notice: 'rescheduled', notice_text: '', notice_note: '', notice_until: '', old_date: s.date, old_venue: '' } ) );
		}, `<hr>${ item( 'tbc', s.id, 'pause', __( 'No new date yet', 'laminate-tour-dates' ) + `<small>${ h( sprintf( /* translators: %s: the word for postponed */ __( 'Fans see “%s” until you pick one', 'laminate-tour-dates' ), B.notices.postponed[ 0 ] ) ) }</small>` ) }` );
	};
	A.tbc = ( el ) => {
		const s = get( el.dataset.v );
		shut();
		U.fresh = [ s.id ];
		/* translators: %s: venue */
		change( sprintf( __( '%s postponed', 'laminate-tour-dates' ), s.title ), s.id, { notice: 'postponed', notice_text: '', notice_note: __( 'New date coming soon', 'laminate-tour-dates' ), notice_until: '' } );
	};
	A.cancel = ( el ) => {
		const s = get( el.dataset.v );
		pop( $( '#mo' + s.id ), `<h2>${ /* translators: %s: venue */ h( sprintf( __( 'Cancel %s?', 'laminate-tour-dates' ), s.title ) ) }</h2><p>${ __( 'It stays on your page, marked as cancelled, so fans know. The Tickets button goes away.', 'laminate-tour-dates' ) }</p><label class="f"><b>${ __( 'A note for fans', 'laminate-tour-dates' ) }</b><input class="in" id="cnote" maxlength="120" value="${ h( s.notice_note || __( 'Refunds from your ticket seller', 'laminate-tour-dates' ) ) }"></label><div class="end"><button class="btn" data-a="unpop">${ __( 'Keep the show', 'laminate-tour-dates' ) }</button><button class="btn go" data-a="cancelgo" data-v="${ s.id }">${ __( 'Cancel the show', 'laminate-tour-dates' ) }</button></div>`, { wide: 1, label: __( 'Cancel the show', 'laminate-tour-dates' ) } );
	};
	A.cancelgo = ( el ) => {
		const s = get( el.dataset.v ), note = $( '#cnote' ).value.trim();
		shut();
		U.fresh = [ s.id ];
		/* translators: %s: venue */
		change( sprintf( __( '%s cancelled', 'laminate-tour-dates' ), s.title ), s.id, { status: 'cancelled', notice: '', notice_text: '', notice_note: note } );
	};

	/* ---------- Tours ---------- */
	function toursSheet() {
		return `<h2>${ __( 'Tours', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Each tour gets its own button and colour on your page.', 'laminate-tour-dates' ) }</p><ul class="tourl">${ S.tours.map( ( t ) => `<li><span class="nm"><b>${ __( 'Colour', 'laminate-tour-dates' ) }</b><label class="tcol" style="--c:${ h( t.color ) }"><span class="sr">${ /* translators: %s: tour */ h( sprintf( __( 'Colour of %s', 'laminate-tour-dates' ), t.name ) ) }</span><input type="color" value="${ h( t.color ) }" data-c="tour" data-v="${ t.id }" data-s="color"></label></span><div><label class="nm"><b>${ __( 'Tour name', 'laminate-tour-dates' ) }</b><input class="in" data-c="tour" data-v="${ t.id }" data-s="name" value="${ h( t.name ) }"></label><label class="nm"><b>${ __( 'Line under the name', 'laminate-tour-dates' ) }</b><input class="in" data-c="tour" data-v="${ t.id }" data-s="subtitle" value="${ h( t.subtitle ) }" placeholder="${ __( 'Like Stadiums 2027', 'laminate-tour-dates' ) }"></label><small>${ nShows( S.shows.filter( ( s ) => +s.tour === t.id ).length ) }</small></div><button class="ic" data-a="tourdel" data-v="${ t.id }" aria-label="${ /* translators: %s: tour */ h( sprintf( __( 'Remove %s', 'laminate-tour-dates' ), t.name ) ) }">${ ico( 'x' ) }</button></li>` ).join( '' ) }</ul><form data-f="touradd" class="lkadd"><label class="nm"><b>${ __( 'New tour name', 'laminate-tour-dates' ) }</b><input class="in" id="tna"></label><button class="btn go">${ __( 'Add', 'laminate-tour-dates' ) }</button></form><div class="end"><button class="btn" data-a="unpop">${ __( 'Done', 'laminate-tour-dates' ) }</button></div>`;
	}
	A.tours = ( el ) => pop( el, toursSheet(), { wide: 1, label: __( 'Tours', 'laminate-tour-dates' ) } );
	const afterTours = () => {
		if ( $( '#pop .tourl' ) ) {
			$( '#pop' ).innerHTML = toursSheet();
		}
		if ( U.f ) {
			drawStep();
		} else if ( U.add ) {
			drawGot();
		}
	};
	const TOURCOL = [ '#FFC93C', '#4CC9F0', '#FF6B6B', '#7AE582', '#7B3FD6' ];
	const newTour = ( name ) => commit( '', [ { do: 'tour', fields: { name, color: TOURCOL[ S.tours.length % TOURCOL.length ] } } ], { quiet: true } ).then( ( r ) => r && r.ids[ 0 ] );
	F.touradd = () => {
		const name = $( '#tna' ).value.trim();
		if ( name ) {
			newTour( name ).then( ( id ) => {
				if ( id && U.f ) {
					U.f.s.tour = id;
				}
				afterTours();
				$( '#tna' )?.focus();
			} );
		}
	};
	A.tourdel = ( el ) => {
		const t = S.tours.find( ( x ) => x.id === +el.dataset.v ), n = S.shows.filter( ( s ) => +s.tour === t.id ).length;
		U.sure = () => commit( /* translators: %s: tour */ sprintf( __( '%s removed', 'laminate-tour-dates' ), t.name ), [ { do: 'tour_del', id: t.id } ], { quiet: true } ).then( () => {
			S.shows.concat( U.f ? [ U.f.s, U.f.was ] : [] ).forEach( ( s ) => {
				if ( +s.tour === t.id ) {
					s.tour = 0;
				}
			} );
			unpop();
			afterTours();
		} );
		pop( null, `<h2>${ /* translators: %s: tour */ h( sprintf( __( 'Remove %s?', 'laminate-tour-dates' ), t.name ) ) }</h2><p>${ n ? /* translators: %d: number of shows */ sprintf( _n( 'Its %d show stays on your page, without a tour.', 'Its %d shows stay on your page, without a tour.', n, 'laminate-tour-dates' ), n ) : __( 'It has no shows.', 'laminate-tour-dates' ) } ${ __( 'This can’t be undone.', 'laminate-tour-dates' ) }</p><div class="end"><button class="btn" data-a="tours">${ __( 'Keep it', 'laminate-tour-dates' ) }</button><button class="btn bad" data-a="sure">${ __( 'Remove', 'laminate-tour-dates' ) }</button></div>`, { wide: 1 } );
	};
	document.addEventListener( 'change', ( e ) => {
		const d = e.target.dataset || {};
		if ( d.c === 'tour' && ( d.s !== 'name' || e.target.value.trim() ) ) {
			commit( '', [ { do: 'tour', id: +d.v, fields: { [ d.s ]: e.target.value } } ], { quiet: true } ).then( () => {
				if ( d.s === 'color' ) {
					e.target.parentNode.style.setProperty( '--c', e.target.value );
				}
				if ( U.f ) {
					drawStep();
				}
			} );
		}
	} );

	/* ---------- Write it like you'd text it ---------- */
	const nd = ( n ) => `${ dnum( plus( TODAY, n ) ) } ${ 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split( ' ' )[ day( plus( TODAY, n ) ).getMonth() ] }`, nus = ( n ) => nd( n ).split( ' ' ).reverse().join( ' ' );
	const TRY = {
		one: [ __( 'One show', 'laminate-tour-dates' ), () => `${ nd( 131 ) } Rogers Arena Vancouver 7.30pm on sale` ],
		tour: [ __( 'A whole tour', 'laminate-tour-dates' ), () => `UK\n${ nd( 152 ) } - Leeds, O2 Academy\n${ nd( 153 ) } - Glasgow, Barrowlands SOLD OUT\n${ nd( 155 ) } - Manchester, Albert Hall\n${ nd( 157 ) } - Bristol, SWX (low tickets)\n${ nd( 158 ) } - London, Roundhouse £32\nAll shows doors 7pm, 14+` ],
		messy: [ __( 'A messy one', 'laminate-tour-dates' ), () => `ok so ${ nus( 164 ) } its the fillmore in san fran, doors 7\n${ nus( 166 ) } two shows LA the wiltern w/ Night Buses\n${ nus( 170 ) } Portland @ crystal ballroom 8pm $38 21+\n${ nus( 172 ) } Vancuover, commodore ballroom` ],
		change: [ __( 'A change', 'laminate-tour-dates' ), () => {
			const l = coming().filter( ( s ) => live( s ) && s.city );
			return l.length ? `${ l[ 0 ].city } is sold out${ l[ 1 ] && l[ 1 ].city !== l[ 0 ].city ? `\n${ l[ 1 ].city } moved to ${ nd( gap( l[ 1 ].date ) + 9 ) }` : '' }` : '';
		} ]
	};
	A.add = ( el ) => {
		const s = el?.dataset?.s;
		U.f = null;
		U.add = { text: s ? `${ dnum( s ) } ${ 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split( ' ' )[ day( s ).getMonth() ] } ` : '', fix: {}, drop: {}, tour: S.tours[ 0 ]?.id || 0, each: {}, order: '', res: [], ch: [] };
		over( `<div class="oh"><button class="ic" data-a="shut" aria-label="${ __( 'Close', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button><h1 class="hs">${ __( 'Add shows', 'laminate-tour-dates' ) }</h1><button class="btn ghost" data-a="new"><span>${ __( 'Use a form', 'laminate-tour-dates' ) }</span></button><button class="btn rb" id="addgo" data-a="addgo" disabled>${ goWord() }</button></div>
			<div class="ob"><div class="form"><h2 class="q" tabindex="-1">${ __( 'Write it like you’d text it', 'laminate-tour-dates' ) }</h2><label class="lab" for="say">${ __( 'Your shows', 'laminate-tour-dates' ) }</label><textarea class="in say" id="say" data-i="say" rows="3" spellcheck="false" autocapitalize="sentences" placeholder="${ h( TRY.one[ 1 ]() ) }">${ h( U.add.text ) }</textarea>
			<div class="tries"><span>${ __( 'Try', 'laminate-tour-dates' ) }</span>${ Object.keys( TRY ).filter( ( k ) => TRY[ k ][ 1 ]() ).map( ( k ) => `<button class="chip" data-a="try" data-v="${ k }">${ TRY[ k ][ 0 ] }</button>` ).join( '' ) }${ B.import ? `<a class="chip" href="${ h( B.import.url ) }">${ h( B.import.label ) }</a>` : '' }</div><div id="got"></div></div><aside class="see" aria-label="${ __( 'What fans see', 'laminate-tour-dates' ) }"><h2>${ __( 'What fans see', 'laminate-tour-dates' ) }</h2><div id="fan"></div><div class="passw" id="ps"></div></aside></div>
			<button class="btn go fab" data-a="seeit">${ ico( 'eye' ) }${ __( 'What fans see', 'laminate-tour-dates' ) }</button><p class="sr" id="tell" role="status"></p>`, __( 'Add shows', 'laminate-tour-dates' ), 'add' );
		const t = $( '#say' );
		t.focus();
		t.setSelectionRange( t.value.length, t.value.length );
		reread();
	};
	const goWord = () => B.can.publish ? __( 'Publish', 'laminate-tour-dates' ) : __( 'Send for review', 'laminate-tour-dates' );
	A.shut = () => {
		if ( ! unsaved() ) {
			A.shut2();
			return;
		}
		pop( $( '.oh .ic' ), `<h2>${ __( 'Keep these for later?', 'laminate-tour-dates' ) }</h2>${ U.add.res.length ? item( 'adddraft', '', 'check', __( 'Save as drafts', 'laminate-tour-dates' ) ) : item( 'unpop', '', 'edit', __( 'Keep going', 'laminate-tour-dates' ) ) }<button class="mi bad" data-a="shut2">${ ico( 'bin' ) }<span>${ __( 'Don’t keep them', 'laminate-tour-dates' ) }</span></button>` );
	};
	A.shut2 = () => {
		shut();
		render();
	};
	let typing = 0, later;
	A.try = ( el ) => {
		const t = $( '#say' ), full = TRY[ el.dataset.v ][ 1 ](), me = ++typing, step = Math.max( 1, Math.round( full.length / 70 ) );
		Object.assign( U.add, { fix: {}, drop: {}, order: '' } );
		let i = calm() ? full.length - step : 0;
		( function go() {
			if ( me !== typing || ! t.isConnected ) {
				return;
			}
			i = Math.min( full.length, i + step );
			t.value = U.add.text = full.slice( 0, i );
			if ( i % 4 < step || i === full.length ) {
				reread();
			}
			if ( i < full.length ) {
				setTimeout( go, 22 );
			}
		} )();
	};
	I.say = ( el ) => {
		typing++;
		U.add.text = el.value;
		clearTimeout( later );
		later = setTimeout( reread, 90 );
	};

	/* "Paris is sold out", "Dublin moved to 3 March": changes to shows that are already there */
	const wordsOf = ( t ) => ' ' + read.fold( t ).replace( /[^\p{L}\d%£$€]+/gu, ' ' ).trim() + ' ';
	function changesIn( text ) {
		const out = [], keep = [];
		let lastAt = -2;
		text.split( '\n' ).forEach( ( ln, i, all ) => {
			const k = wordsOf( ln ), before = ( all[ i - 1 ] || '' ).trim();
			const hit = coming().filter( ( s ) => s.title && k.includes( wordsOf( s.title ) ) || s.city && k.includes( wordsOf( s.city.split( ',' )[ 0 ] ) ) );
			const mv = / (moved?|moving|moves|rescheduled|changed|pushed|now) (?:back )?(to|on|for) /.test( k ), hasDate = /\d{1,2}(st|nd|rd|th)? ?[a-z]{3}|[a-z]{3,9} \d|\d[/.]\d|tomorrow|next /i.test( ln );
			const st = / cancell?(ed)? | called off /.test( k ) ? 'cancelled' : / postponed? /.test( k ) ? 'postponed' : / (nearly|almost) (sold out|gone|full) | low tickets | last few | selling fast /.test( k ) ? 'near' : / sold ?out /.test( k ) ? 'out' : / pre ?sale /.test( k ) ? 'pre' : / on sale /.test( k ) ? 'on' : '';
			const pc = ln.match( /(\d\d?) ?% (sold|gone|full)/i ), lf = ln.match( /(\d\d?) ?% left/i );
			// "Paris is sold out" is about a show you have. "Paris sold out" under another line could belong to that line.
			const says = / (is|are|has|have|got) /.test( k );
			const moves = mv && hasDate, tells = ! hasDate && ( st || pc || lf ) && ( says || ! before || lastAt === i - 1 );
			if ( ! hit.length || ! ( moves || tells ) ) {
				keep.push( ln );
				return;
			}
			const to = moves ? read( ln.slice( ln.search( /\b(to|on|for)\b/i ) + 3 ), { today: TODAY, order: U.add.order || ORDER } ).shows[ 0 ]?.date || '' : '';
			out.push( { line: ln, hit, st: st || ( pc || lf ? 'near' : '' ), to, left: pc ? 100 - pc[ 1 ] : lf ? +lf[ 1 ] : 0, key: 'c' + read.fold( ln ) } );
			keep.push( '' );
			lastAt = i;
		} );
		return { out, rest: keep.join( '\n' ) };
	}
	/* What a change does to its show */
	const changeOf = ( c ) => {
		const s = c.s, o = {};
		if ( c.to ) {
			Object.assign( o, toDate( s, c.to ), { notice: 'rescheduled', notice_text: '', notice_note: '', notice_until: '', old_date: s.date, old_venue: '' } );
		}
		if ( c.st === 'postponed' ) {
			Object.assign( o, { notice: 'postponed', notice_text: '', notice_note: '', notice_until: '' } );
		} else if ( c.st ) {
			Object.assign( o, toStatus( s, c.st ), c.left ? { near_mode: 'pct', left: c.left } : {} );
		}
		return o;
	};
	const ORDER = /^en-US\b/.test( LANG ) ? 'mdy' : 'dmy';
	/* The reader's words for a show, as the plugin stores them */
	function fromReader( r ) {
		const age = String( r.age ).match( /\d+/ ), acts = r.support ? r.support.split( /\s*,\s*|\s+and\s+|\s+&\s+/ ).filter( Boolean ) : [];
		return blank( {
			type: r.type === 'festival' ? 'festival' : 'show', date: r.date, end_date: r.end || '', title: r.venue, city: r.city, country: stored( r.cc ), time: r.time, doors: r.doors, status: r.status, near_fill: r.status === 'near' ? '90' : '',
			onsale: r.onsale ? ( r.onsale + ' 10:00' ).slice( 0, 16 ).replace( ' ', 'T' ) : '', price: r.price, price_from: priceNumber( r.price ), ticket_url: r.url && ! /^https?:/i.test( r.url ) ? 'https://' + r.url : r.url, notice: r.notice, tour: r.type === 'festival' ? 0 : U.add.tour,
			age: age && B.ages[ age[ 0 ] ] ? age[ 0 ] : 'all', running: acts.map( ( name ) => ( { time: '', name, kind: 'act', note: __( 'Support', 'laminate-tour-dates' ), url: '' } ) )
		} );
	}
	function reread() {
		const a = U.add, t = $( '#say' );
		if ( ! a || ! t ) {
			return;
		}
		t.style.height = 'auto';
		t.style.height = Math.min( t.scrollHeight + 4, window.innerHeight * .42 ) + 'px';
		const ch = changesIn( a.text );
		a.ch = ch.out.filter( ( c ) => ! a.drop[ c.key ] );
		const r = ch.rest.trim() ? read( ch.rest, { today: TODAY, order: a.order || ORDER, shows: S.shows.filter( ( s ) => s.title && s.date ).map( ( s ) => ( { date: s.date, venue: s.title, city: s.city, cc: codeOf( s.country ) } ) ) } ) : { shows: [], ignored: [] };
		const seen = {};
		a.either = r.askOrder && ! a.order ? r.shows.find( ( s ) => s.either )?.either : null;
		a.ignored = r.ignored;
		a.res = r.shows.map( ( s ) => {
			// The same words keep their corrections while the rest of the text changes.
			const w = s.written.toLowerCase().replace( /\s+/g, ' ' );
			seen[ w ] = ( seen[ w ] || 0 ) + 1;
			const key = w + '#' + seen[ w ], f = a.fix[ key ] || {}, x = Object.assign( fromReader( s ), a.each, f, { key } ), asked = f.asked || {};
			if ( x.type === 'festival' && ! x.end_date && x.date ) {
				x.play_days = [ x.date ];
			}
			const settled = { venue: x.title, where: x.city, city: f.city, typo: f.city, date: f.date, weekday: f.date };
			x.ask = s.ask.filter( ( q ) => ! asked[ q.k ] && ! settled[ q.k ] );
			x.have = S.shows.some( ( o ) => o.date === x.date && x.title && read.fold( o.title ) === read.fold( x.title ) );
			return x;
		} ).filter( ( x ) => ! a.drop[ x.key ] ).sort( byDate );
		const twice = {};
		a.res.forEach( ( x ) => {
			const k = x.date + x.title;
			x.dupe = !! x.title && !! twice[ k ];
			twice[ k ] = 1;
		} );
		drawGot();
	}
	const ready = () => U.add.res.filter( ( x ) => ! x.have && ! x.dupe && x.date );
	const readyCh = () => U.add.ch.filter( ( c ) => c.s && ( c.st || c.to ) );
	const at = ( key ) => U.add.res.find( ( x ) => x.key === key );
	function fix( key, o, asked ) {
		const f = U.add.fix[ key ] || { asked: {} };
		U.add.fix[ key ] = Object.assign( f, o );
		if ( asked ) {
			f.asked[ asked ] = 1;
		}
		reread();
	}
	const supports = ( s ) => s.running.filter( ( r ) => r.kind === 'act' ).map( ( r ) => r.name ).join( ', ' );
	const bitOf = ( x, k, label, val, c ) => `<button class="bit ${ val ? '' : 'gap' }" id="b-${ k }-${ U.add.res.indexOf( x ) }" data-a="bit" data-v="${ h( x.key ) }" data-s="${ k }" ${ val && c ? `style="--c:${ c }"` : '' } aria-label="${ h( val ? /* translators: 1: what it is, such as Venue, 2: its value */ sprintf( __( '%1$s: %2$s. Change', 'laminate-tour-dates' ), label, val ) : label ) }">${ val ? h( val ) : ico( 'plus' ) + label }</button>`;
	function asks( x ) {
		const key = h( x.key );
		const b = ( t, k, v, go ) => `<button class="btn ${ go ? 'go' : '' }" data-a="ans" data-v="${ key }" data-s="${ k }" data-w="${ h( v ) }">${ h( t ) }</button>`;
		const open = ( t, k ) => `<button class="btn go" data-a="bit" data-v="${ key }" data-s="${ k }">${ t }</button>`;
		const l = x.ask.map( ( q ) => {
			let say = '', o = '';
			if ( q.k === 'weekday' ) {
				const want = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ].indexOf( q.wd );
				let near = x.date, k = 1;
				while ( day( near ).getDay() !== want ) {
					near = plus( x.date, k );
					k = k > 0 ? -k : -k + 1;
				}
				/* translators: 1: date, 2: weekday it falls on, 3: weekday that was written */
				say = sprintf( __( '%1$s is a %2$s, not a %3$s.', 'laminate-tour-dates' ), dayMonth( x.date ), wdLong( x.date ), wdLong( near ) );
				o = b( nice( x.date ), q.k, x.date, 1 ) + b( nice( near ), q.k, near );
			} else if ( q.k === 'date' ) {
				say = __( 'That isn’t a real date. Which day is it?', 'laminate-tour-dates' );
				o = open( __( 'Pick the day', 'laminate-tour-dates' ), 'date' );
			} else if ( q.k === 'city' ) {
				/* translators: %s: city name shared by several places */
				say = sprintf( __( 'Which %s?', 'laminate-tour-dates' ), q.opts[ 0 ].name );
				o = q.opts.map( ( c, i ) => b( `${ c.name }, ${ land( stored( c.cc ) ) }${ c.cc === q.opts[ 1 - i ]?.cc ? ' ' + c.ad : '' }`, q.k, c.name + '|' + c.cc, ! i ) ).join( '' );
			} else if ( q.k === 'typo' ) {
				/* translators: %s: city */
				say = sprintf( __( 'Did you mean %s?', 'laminate-tour-dates' ), q.to );
				o = b( sprintf( /* translators: %s: city */ __( 'Yes, %s', 'laminate-tour-dates' ), q.to ), q.k, q.to + '|' + codeOf( x.country ), 1 ) + b( sprintf( /* translators: %s: city, as it was written */ __( 'No, it’s “%s”', 'laminate-tour-dates' ), q.from ), q.k, q.from + '|' );
			} else if ( q.k === 'play' ) {
				say = __( 'Which day do you play?', 'laminate-tour-dates' );
				o = days( x ).map( ( d ) => `<button class="chip" data-a="playday" data-v="${ key }" data-w="${ d }" aria-pressed="${ x.play_days.includes( d ) }">${ h( nice( d ) ) }</button>` ).join( '' );
			} else if ( q.k === 'venue' ) {
				say = __( 'Where is this one? Without a venue it waits in Drafts.', 'laminate-tour-dates' );
				o = open( __( 'Add the venue', 'laminate-tour-dates' ), 'title' );
			} else if ( q.k === 'where' ) {
				/* translators: %s: venue */
				say = sprintf( __( 'Which city is %s in?', 'laminate-tour-dates' ), x.title );
				o = open( __( 'Pick the city', 'laminate-tour-dates' ), 'city' );
			}
			return say ? `<div class="ask"><p>${ h( say ) }</p><div>${ o }</div></div>` : '';
		} ).join( '' );
		return l + ( x.have ? `<div class="ask have"><p>${ __( 'Already on your list, so this one is skipped.', 'laminate-tour-dates' ) }</p></div>` : x.dupe ? `<div class="ask have"><p>${ __( 'You wrote this one twice. It’s added once.', 'laminate-tour-dates' ) }</p></div>` : '' );
	}
	const days = ( s ) => Array.from( { length: Math.min( 14, s.end_date > s.date ? between( s.date, s.end_date ) + 1 : 1 ) }, ( x, i ) => plus( s.date, i ) );
	const tourChip = () => {
		const t = S.tours.find( ( x ) => x.id === +U.add.tour );
		return `<button class="chip" data-a="every" data-v="tour" id="ev-tour"><i style="--c:${ h( t?.color || '#A8B3E0' ) }"></i>${ h( t?.name || __( 'No tour', 'laminate-tour-dates' ) ) }${ ico( 'down' ) }</button>`;
	};
	function gotRow( x, one ) {
		const i = U.add.res.indexOf( x ), key = h( x.key ), n = B.notices[ x.notice ], tickets = B.status[ x.status ] + ( x.onsale ? ', ' + nice( x.onsale.slice( 0, 10 ) ) : '' );
		const host1 = x.ticket_url.replace( /^https?:\/\/(www\.)?/, '' ).split( '/' )[ 0 ] + ( x.outlets.length ? ' +' + x.outlets.length : '' );
		return `<li class="got ${ one ? 'one' : '' } ${ x.have || x.dupe ? 'skip' : '' }"><button class="gd" id="b-date-${ i }" data-a="bit" data-v="${ key }" data-s="date" aria-label="${ h( x.date ? /* translators: %s: date */ sprintf( __( 'Date: %s. Change', 'laminate-tour-dates' ), nice( x.date, 1 ) ) : __( 'Pick the day', 'laminate-tour-dates' ) ) }">${ x.date ? `<span>${ h( mon3( x.date ) ) }</span><b>${ dnum( x.date ) }${ x.end_date ? '–' + dnum( x.end_date ) : '' }</b><span>${ h( wd( x.date ) ) }</span><span>${ x.date.slice( 0, 4 ) }</span>` : '<b>?</b>' }</button>
			<div class="gx"><div class="bits">${ bitOf( x, 'title', x.type === 'festival' ? __( 'Festival', 'laminate-tour-dates' ) : __( 'Venue', 'laminate-tour-dates' ), x.title, '#FFC93C' ) }${ bitOf( x, 'city', __( 'City', 'laminate-tour-dates' ), placeLong( x ), '#7AE582' ) }</div><div class="bits">${ bitOf( x, 'time', __( 'Time', 'laminate-tour-dates' ), x.time ? clk( x.time ) : '', '#4CC9F0' ) }${ x.doors ? bitOf( x, 'doors', __( 'Doors', 'laminate-tour-dates' ), /* translators: %s: time */ sprintf( __( 'Doors %s', 'laminate-tour-dates' ), clk( x.doors ) ), '#4CC9F0' ) : '' }<button class="bit" id="b-st-${ i }" data-a="bit" data-v="${ key }" data-s="status" style="${ paint( x.status ) }" aria-label="${ /* translators: %s: ticket status */ h( sprintf( __( 'Tickets: %s. Change', 'laminate-tour-dates' ), tickets ) ) }">${ h( tickets ) }</button>${ one || x.price ? bitOf( x, 'price', __( 'Price', 'laminate-tour-dates' ), x.price, '#E8EAF5' ) : '' }${ one || x.ticket_url ? bitOf( x, 'ticket_url', __( 'Ticket link', 'laminate-tour-dates' ), host1, '#E8EAF5' ) : '' }${ x.running.length ? bitOf( x, 'support', __( 'Support', 'laminate-tour-dates' ), /* translators: %s: support acts */ sprintf( __( 'with %s', 'laminate-tour-dates' ), supports( x ) ), '#E8EAF5' ) : '' }${ x.age !== 'all' ? bitOf( x, 'age', __( 'Age', 'laminate-tour-dates' ), B.ages[ x.age ], '#E8EAF5' ) : '' }${ n ? `<button class="bit" id="b-nt-${ i }" data-a="bitnews" data-v="${ key }" style="--c:${ TONE[ n[ 1 ] ] }">${ h( n[ 0 ] ) }</button>` : '' }<button class="bit gap" id="b-more-${ i }" data-a="bitmore" data-v="${ key }" aria-label="${ /* translators: %s: venue */ h( sprintf( __( 'Add more to %s', 'laminate-tour-dates' ), x.title || nice( x.date ) ) ) }">${ ico( 'plus' ) }${ one ? __( 'More', 'laminate-tour-dates' ) : '' }</button></div>${ asks( x ) }</div><button class="ic" data-a="dropit" data-v="${ key }" aria-label="${ /* translators: %s: venue */ h( sprintf( __( 'Leave out %s', 'laminate-tour-dates' ), x.title || nice( x.date ) ) ) }">${ ico( 'x' ) }</button></li>`;
	}
	function changeRow( c ) {
		const picked = U.add.fix[ c.key ]?.id, s = picked ? get( picked ) : c.hit[ 0 ], unsure = c.hit.length > 1 && ! picked;
		c.s = unsure ? null : s;
		/* translators: %s: date */
		const what = c.to ? sprintf( __( 'moves to %s', 'laminate-tour-dates' ), nice( c.to ) ) : c.st === 'postponed' ? B.notices.postponed[ 0 ] : c.st ? B.status[ c.st ] : __( 'needs a date', 'laminate-tour-dates' );
		return `<li class="got chg"><div class="gd"><span>${ h( mon3( s.date ) ) }</span><b>${ dnum( s.date ) }</b><span>${ h( wd( s.date ) ) }</span></div><div class="gx">${ unsure ? `<div class="ask"><p>${ /* translators: %s: what changes, such as Sold out */ h( sprintf( __( 'Which show? (%s)', 'laminate-tour-dates' ), what ) ) }</p><div>${ c.hit.slice( 0, 5 ).map( ( o ) => `<button class="btn" data-a="which" data-v="${ h( c.key ) }" data-w="${ o.id }">${ h( o.title + ', ' + nice( o.date ) ) }</button>` ).join( '' ) }</div></div>` : `<p class="big">${ h( s.title ) }${ c.to || ! c.st ? ` <span>${ h( what ) }</span>` : '' }</p>${ c.st ? `<span class="bit" style="${ c.st === 'postponed' ? '--c:#FFC93C' : paint( c.st ) }">${ h( c.left ? /* translators: %d: percent of tickets left */ sprintf( __( '%d%% left', 'laminate-tour-dates' ), c.left ) : c.st === 'postponed' ? B.notices.postponed[ 0 ] : B.status[ c.st ] ) }</span>` : '' }` }</div><button class="ic" data-a="dropit" data-v="${ h( c.key ) }" aria-label="${ __( 'Leave this out', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button></li>`;
	}
	function drawGot() {
		const a = U.add, L = a.res, one = L.length === 1 && ! a.ch.length, held = document.activeElement?.id, chHtml = a.ch.map( changeRow ).join( '' );
		const go = ready(), cN = readyCh().length, noTime = L.filter( ( x ) => ! x.time && x.type !== 'festival' ).length;
		const which = ( d, m ) => dayMonth( `2024-${ p2( m ) }-${ p2( d ) }` );
		$( '#got' ).innerHTML = `${ a.either ? `<div class="ask top"><p>${ /* translators: %s: a date such as 3/4 */ h( sprintf( __( 'Which day is %s?', 'laminate-tour-dates' ), a.either.slice( 0, 2 ).join( '/' ) ) ) }</p><div><button class="btn ${ ORDER === 'dmy' ? 'go' : '' }" data-a="order" data-v="dmy">${ h( which( a.either[ 0 ], a.either[ 1 ] ) ) }</button><button class="btn ${ ORDER === 'mdy' ? 'go' : '' }" data-a="order" data-v="mdy">${ h( which( a.either[ 1 ], a.either[ 0 ] ) ) }</button></div></div>` : '' }
			${ L.length > 1 ? `<div class="every"><h3>${ nShows( L.length ) }</h3>${ tourChip() }${ noTime ? `<button class="chip" data-a="every" data-v="time" id="ev-time">${ ico( 'plus' ) }${ noTime === L.length ? __( 'Same time for all', 'laminate-tour-dates' ) : /* translators: %d: number of shows without a time */ sprintf( __( 'Same time for the other %d', 'laminate-tour-dates' ), noTime ) }</button>` : '' }<button class="chip" data-a="every" data-v="url" id="ev-url">${ ico( 'plus' ) }${ __( 'Same ticket link', 'laminate-tour-dates' ) }</button></div>` : '' }
			<ul class="gots">${ chHtml }${ L.map( ( x ) => gotRow( x, one ) ).join( '' ) }</ul>${ L.length === 1 ? `<div class="every">${ tourChip() }</div>` : '' }
			${ a.ignored.length ? `<p class="left">${ /* translators: %s: words that weren't understood */ h( sprintf( __( 'Not sure about %s.', 'laminate-tour-dates' ), a.ignored.slice( 0, 4 ).map( ( x ) => `“${ x }”` ).join( ', ' ) ) ) } ${ L.length || a.ch.length ? __( 'It’s left out.', 'laminate-tour-dates' ) : /* translators: %s: an example date */ h( sprintf( __( 'Start with the date, like “%s”.', 'laminate-tour-dates' ), nd( 131 ) ) ) }</p>` : '' }`;
		if ( held && /^(b|ev)-/.test( held ) ) {
			document.getElementById( held )?.focus( { preventScroll: true } );
		}
		const g = $( '#addgo' ), n = go.length;
		g.disabled = ! n && ! cN;
		/* translators: 1: number of new shows, 2: number of changed shows */
		g.textContent = n && cN ? sprintf( __( 'Publish %1$d, change %2$d', 'laminate-tour-dates' ), n, cN ) : cN ? /* translators: %d: number of shows */ sprintf( _n( 'Change %d show', 'Change %d shows', cN, 'laminate-tour-dates' ), cN ) : n > 1 && B.can.publish ? /* translators: %d: number of shows */ sprintf( _n( 'Publish %d show', 'Publish %d shows', n, 'laminate-tour-dates' ), n ) : goWord();
		const see = [ ...readyCh().map( ( c ) => Object.assign( clone( c.s ), changeOf( c ) ) ), ...( n ? go : L.filter( ( x ) => x.date ) ) ];
		/* translators: %d: number of shows */
		fanSee( '#fan', see.slice( 0, 4 ), { more: see.length > 4 ? sprintf( __( 'and %d more', 'laminate-tour-dates' ), see.length - 4 ) : '' } );
		$( '#ps' ).innerHTML = pass( see[ 0 ] || blank( { tour: a.tour } ) );
		clearTimeout( drawGot.t );
		drawGot.t = setTimeout( () => {
			if ( $( '#tell' ) ) {
				$( '#tell' ).textContent = L.length + cN ? [ L.length ? nShows( L.length ) : '', cN ? g.textContent : '' ].filter( Boolean ).join( ', ' ) : '';
			}
		}, 900 );
	}
	A.order = ( el ) => {
		U.add.order = el.dataset.v;
		reread();
	};
	A.which = ( el ) => {
		U.add.fix[ el.dataset.v ] = { id: +el.dataset.w };
		reread();
	};
	A.dropit = ( el ) => {
		U.add.drop[ el.dataset.v ] = 1;
		reread();
		$( '#say' ).focus();
	};
	A.ans = ( el ) => {
		const { v, s, w } = el.dataset;
		if ( s === 'weekday' ) {
			fix( v, { date: w }, s );
		} else {
			const [ city, cc ] = w.split( '|' );
			fix( v, { city, country: stored( cc ) }, s );
		}
	};
	A.playday = ( el ) => {
		const x = at( el.dataset.v ), d = el.dataset.w;
		fix( x.key, { play_days: x.play_days.includes( d ) ? x.play_days.filter( ( y ) => y !== d ) : [ ...x.play_days, d ].sort() } );
	};
	/* The same for all of them */
	const timeMenu = ( on, act, title ) => `<h2>${ title }</h2><div class="tgrid">${ [ '18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00' ].map( ( t ) => `<button class="chip" data-a="${ act }" data-v="${ t }" aria-pressed="${ on === t }">${ clk( t ) }</button>` ).join( '' ) }</div><form data-f="${ act }" class="f"><label class="nm"><b>${ __( 'Another time', 'laminate-tour-dates' ) }</b><input class="in" type="time" value="${ h( on ) }"></label><div class="end"><button class="btn go">${ __( 'Use it', 'laminate-tour-dates' ) }</button></div></form>`;
	A.every = ( el ) => {
		const k = el.dataset.v;
		if ( k === 'tour' ) {
			pop( el, `<h2>${ __( 'Which tour?', 'laminate-tour-dates' ) }</h2>${ S.tours.map( ( t ) => item( 'evtour', t.id, t.color, h( t.name ), `aria-pressed="${ +U.add.tour === t.id }"` ) ).join( '' ) }${ item( 'evtour', 0, '', __( 'No tour', 'laminate-tour-dates' ), `aria-pressed="${ ! U.add.tour }"` ) }${ B.can.tours ? `<hr><form data-f="newtour" class="lkadd"><label class="nm"><b>${ __( 'New tour name', 'laminate-tour-dates' ) }</b><input class="in" id="nt"></label><button class="btn go">${ __( 'Add', 'laminate-tour-dates' ) }</button></form>` : '' }` );
		} else if ( k === 'time' ) {
			pop( el, timeMenu( '', 'evtime', __( 'Show time', 'laminate-tour-dates' ) ) );
		} else {
			pop( el, `<h2>${ __( 'Same ticket link', 'laminate-tour-dates' ) }</h2><form data-f="evurl"><label class="nm"><b>${ __( 'Ticket link', 'laminate-tour-dates' ) }</b><input class="in" id="evu" type="url" inputmode="url" placeholder="https://"></label><div class="end"><button class="btn go">${ __( 'Use it', 'laminate-tour-dates' ) }</button></div></form>`, { focus: '#evu' } );
		}
	};
	A.evtour = ( el ) => {
		U.add.tour = +el.dataset.v;
		unpop();
		reread();
	};
	F.newtour = () => {
		const name = $( '#nt' ).value.trim();
		if ( name ) {
			newTour( name ).then( ( id ) => id && A.evtour( { dataset: { v: id } } ) );
		}
	};
	const sameTime = ( t ) => {
		unpop();
		U.add.res.filter( ( x ) => ! x.time && x.type !== 'festival' ).forEach( ( x ) => {
			U.add.fix[ x.key ] = Object.assign( { asked: {} }, U.add.fix[ x.key ], { time: t } );
		} );
		reread();
	};
	A.evtime = ( el ) => sameTime( el.dataset.v );
	F.evtime = ( f ) => $( 'input', f ).value && sameTime( $( 'input', f ).value );
	F.evurl = () => {
		U.add.each.ticket_url = $( '#evu' ).value.trim();
		unpop();
		reread();
	};
	/* Tap any piece to correct it */
	A.bit = ( el, from ) => {
		const x = at( el.dataset.v ), k = el.dataset.s, by = from instanceof Element ? from : el;
		U.bit = [ x.key, k ];
		if ( k === 'date' ) {
			pickDate( by, __( 'Which day?', 'laminate-tour-dates' ), x.date, ( d ) => fix( x.key, x.date ? toDate( x, d ) : { date: d }, 'date' ) );
		} else if ( k === 'status' ) {
			pop( by, statusMenu( x.title || __( 'Tickets', 'laminate-tour-dates' ), x.status, 'bitset' ) );
		} else if ( k === 'time' || k === 'doors' ) {
			pop( by, timeMenu( x[ k ], 'bittime', k === 'time' ? __( 'Show time', 'laminate-tour-dates' ) : __( 'Doors', 'laminate-tour-dates' ) ) );
		} else if ( k === 'age' ) {
			pop( by, `<h2>${ __( 'Age', 'laminate-tour-dates' ) }</h2>` + Object.entries( B.ages ).map( ( [ v, t ] ) => item( 'bitset', '', '', h( t ), `data-s="${ v }" aria-pressed="${ x.age === v }"` ) ).join( '' ) );
		} else {
			const [ t, ph, type, name ] = { title: [ __( 'Venue or festival', 'laminate-tour-dates' ), 'Rogers Arena' ], city: [ __( 'City', 'laminate-tour-dates' ), __( 'Start typing a city', 'laminate-tour-dates' ) ], price: [ __( 'Price', 'laminate-tour-dates' ), '£32' ], ticket_url: [ __( 'Where to buy tickets', 'laminate-tour-dates' ), 'https://', 'url', __( 'Ticket link', 'laminate-tour-dates' ) ], support: [ __( 'Support', 'laminate-tour-dates' ), 'Night Buses', '', __( 'Names, with a comma between them', 'laminate-tour-dates' ) ] }[ k ];
			pop( by, `<h2>${ name ? t : `<label for="bi">${ t }</label>` }</h2><form data-f="bit"><label class="nm">${ name ? `<b>${ name }</b>` : '' }<input class="in" id="bi" ${ type ? 'type="url" inputmode="url"' : '' } autocomplete="off" placeholder="${ h( ph ) }" value="${ h( k === 'support' ? supports( x ) : x[ k ] ) }" ${ k === 'city' || k === 'title' ? 'data-i="bitsug"' : '' }></label><div id="bs"></div>${ k === 'ticket_url' ? `<div id="bsell">${ x.outlets.map( ( r ) => sellerRow( r.url ) ).join( '' ) }</div><button type="button" class="btn" data-a="bitsell">${ ico( 'plus' ) }${ __( 'Add another seller', 'laminate-tour-dates' ) }</button><p class="help">${ __( 'With more than one, the Tickets button opens a menu of sellers.', 'laminate-tour-dates' ) }</p>` : '' }<div class="end"><button class="btn go">${ __( 'Done', 'laminate-tour-dates' ) }</button></div></form>`, { focus: '#bi', label: t } );
			$( '#bi' ).select();
		}
	};
	const sellerRow = ( url ) => `<div class="sellr"><label class="nm"><b>${ __( 'Another ticket link', 'laminate-tour-dates' ) }</b><input class="in" type="url" inputmode="url" autocomplete="off" placeholder="https://" value="${ h( url ) }"></label><button type="button" class="ic" data-a="bitsellx" aria-label="${ __( 'Remove this seller', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button></div>`;
	A.bitsell = () => {
		$( '#bsell' ).insertAdjacentHTML( 'beforeend', sellerRow( '' ) );
		$( '#bsell .sellr:last-child input' ).focus();
	};
	A.bitsellx = ( el ) => {
		el.closest( '.sellr' ).remove();
		$( '#bi' ).focus();
	};
	A.bitset = ( el ) => {
		unpop();
		fix( U.bit[ 0 ], { [ U.bit[ 1 ] ]: el.dataset.s } );
	};
	A.bittime = ( el ) => {
		unpop();
		fix( U.bit[ 0 ], { [ U.bit[ 1 ] ]: el.dataset.v } );
	};
	F.bittime = ( f ) => A.bittime( { dataset: { v: $( 'input', f ).value } } );
	F.bit = () => {
		const [ key, k ] = U.bit, v = $( '#bi' ).value.trim(), x = at( key ), links = $$( '#bsell input' ).map( ( e ) => e.value.trim() );
		unpop();
		if ( k === 'city' ) {
			fix( key, cityWords( v, x ), 'where' );
		} else if ( k === 'support' ) {
			fix( key, { running: v.split( /\s*,\s*/ ).filter( Boolean ).map( ( name ) => ( { time: '', name, kind: 'act', note: __( 'Support', 'laminate-tour-dates' ), url: '' } ) ) } );
		} else if ( k === 'ticket_url' ) {
			const [ first = '', ...rest ] = [ v, ...links ].filter( Boolean );
			fix( key, { ticket_url: first, outlets: rest.map( ( url ) => ( { o: '', url, note: '', out: false } ) ) } );
		} else {
			fix( key, Object.assign( { [ k ]: v }, k === 'price' ? { price_from: priceNumber( v ) } : {} ), k === 'title' ? 'venue' : '' );
		}
	};
	A.bitmore = ( el ) => {
		const x = at( el.dataset.v ), l = [ [ 'time', __( 'Show time', 'laminate-tour-dates' ), x.time ], [ 'doors', __( 'Doors', 'laminate-tour-dates' ), x.doors ], [ 'price', __( 'Price', 'laminate-tour-dates' ), x.price ], [ 'ticket_url', __( 'Ticket link', 'laminate-tour-dates' ), x.ticket_url ], [ 'support', __( 'Support', 'laminate-tour-dates' ), x.running.length ], [ 'age', __( 'Age', 'laminate-tour-dates' ), x.age !== 'all' ] ];
		pop( el, `<h2>${ __( 'Add', 'laminate-tour-dates' ) }</h2>` + l.filter( ( b ) => ! b[ 2 ] ).map( ( [ k, t ] ) => item( 'bitgo', x.key, '', t, `data-s="${ k }"` ) ).join( '' ) + item( 'bitnews', x.key, '', `${ __( 'A notice', 'laminate-tour-dates' ) }<small>${ __( 'Just added, hometown show and so on', 'laminate-tour-dates' ) }</small>` ) );
	};
	A.bitgo = ( el ) => A.bit( el, popBack );
	A.bitnews = ( el ) => pop( el.closest( '#pop' ) ? popBack : el, noticeMenu( 'bitnt', el.dataset.v ) );
	A.bitnt = ( el ) => {
		unpop();
		fix( el.dataset.v, { notice: el.dataset.s } );
	};
	/* Suggestions: cities from the list that comes with the plugin, venues from your own shows */
	const cityList = ( q, act ) => read.cities( q, 6 ).map( ( c ) => `<button type="button" data-a="${ act }" data-v="${ h( c.name + '|' + c.cc ) }">${ ico( 'pin' ) }<span><b>${ h( c.name ) }</b>${ h( land( stored( c.cc ) ) ) }${ /US|CA/.test( c.cc ) && /^[A-Z]/.test( c.ad ) ? ', ' + h( c.ad ) : '' }</span></button>` ).join( '' );
	const venueList = ( q, act ) => {
		const f = read.fold( q ), l = [];
		if ( f.length > 1 ) {
			S.shows.forEach( ( s ) => {
				if ( s.title !== q && read.fold( s.title ).includes( f ) && ! l.some( ( o ) => o.title === s.title ) ) {
					l.push( s );
				}
			} );
		}
		return l.slice( 0, 4 ).map( ( s ) => `<button type="button" data-a="${ act }" data-v="${ s.id }">${ ico( 'pin' ) }<span><b>${ h( s.title ) }</b>${ h( place( s ) ) }</span></button>` ).join( '' );
	};
	/* "Leeds, UK" typed by hand: the country after the comma, or the one Leeds is known for */
	function cityWords( v, old ) {
		const [ city, ...rest ] = v.split( ',' ).map( ( x ) => x.trim() ), said = rest.join( ', ' ), known = read.cities( city, 1 )[ 0 ];
		if ( said ) {
			const code = said.length === 2 ? said.toUpperCase() : Object.keys( landNames() ).find( ( c ) => read.fold( landNames()[ c ] ) === read.fold( said ) );
			return { city, country: code ? stored( code ) : said };
		}
		return { city, country: city === old.city ? old.country : known && read.fold( known.name ) === read.fold( city ) ? stored( known.cc ) : '' };
	}
	let lands;
	const landNames = () => {
		if ( ! lands ) {
			lands = { US: land( 'US' ), GB: land( 'UK' ) };
			window.lamtdCities.replace( /\|([A-Z]{2})\|/g, ( m, c ) => {
				lands[ c ] = lands[ c ] || land( c );
			} );
		}
		return lands;
	};
	const suggest = ( sel, html ) => {
		$( sel ).innerHTML = html ? `<div class="sug">${ html }</div>` : '';
	};
	I.bitsug = ( el ) => suggest( '#bs', U.bit[ 1 ] === 'city' ? cityList( el.value, 'bitcity' ) : venueList( el.value, 'bitven' ) );
	A.bitcity = ( el ) => {
		const [ city, cc ] = el.dataset.v.split( '|' );
		unpop();
		fix( U.bit[ 0 ], { city, country: stored( cc ) }, 'where' );
	};
	A.bitven = ( el ) => {
		const s = get( el.dataset.v );
		unpop();
		fix( U.bit[ 0 ], { title: s.title, city: s.city, country: s.country }, 'venue' );
	};
	A.seeit = () => {
		pop( null, `<h2>${ __( 'What fans see', 'laminate-tour-dates' ) }</h2>${ $( '#fan' ).innerHTML }<div class="passw">${ $( '#ps' ).innerHTML }</div>`, { wide: 1, cls: 'see2', label: __( 'What fans see', 'laminate-tour-dates' ) } );
		fitNames( $( '#pop' ) );
	};

	/* Send them all */
	function addAll( draft ) {
		const go = ready(), ch = draft ? [] : readyCh();
		const ops = [ ...ch.map( ( c ) => ( { do: 'save', id: c.s.id, fields: changeOf( c ) } ) ), ...go.map( ( x ) => ( { do: 'save', fields: Object.assign( wire( x ), { id: undefined, play_days: x.type !== 'festival' ? [] : x.play_days.length ? x.play_days : [ x.date ] } ), post: draft || ! x.title ? 'draft' : 'publish' } ) ) ];
		busy( true );
		return commit( '', ops, { quiet: true } ).then( ( r ) => {
			busy( false );
			return r && ! r.errors.length ? { r, go, ch } : null;
		} );
	}
	const busy = ( on ) => {
		$$( '.oh .btn' ).forEach( ( b ) => {
			b.disabled = on;
		} );
		$( '#ov' )?.classList.toggle( 'busy', on );
	};
	A.adddraft = () => {
		unpop();
		addAll( true ).then( ( done ) => {
			if ( done ) {
				shut();
				Object.assign( U, { tab: 'drafts', view: 'list', sel: null } );
				showFresh( done.r.shows.map( ( s ) => s.id ) );
				/* translators: %d: number of drafts */
				toast( sprintf( _n( '%d draft saved', '%d drafts saved', done.go.length, 'laminate-tour-dates' ), done.go.length ) );
			}
		} );
	};
	A.addgo = () => addAll( false ).then( ( done ) => {
		if ( ! done ) {
			return;
		}
		const { r, go, ch } = done, ids = r.ids.filter( Boolean ), first1 = go.find( ( x ) => x.title ), holes = go.filter( ( x ) => ! x.title ).length;
		Object.assign( U, { view: 'list', sel: null } );
		if ( ! go.length ) {
			shut();
			U.tab = 'up';
			showFresh( ids );
			/* translators: %d: number of shows */
			toast( sprintf( _n( '%d show changed', '%d shows changed', ch.length, 'laminate-tour-dates' ), ch.length ), r.back );
			return;
		}
		U.tab = first1 ? tabOf( get( r.ids[ ch.length + go.indexOf( first1 ) ] ) ) : 'drafts';
		laminate( first1 || go[ 0 ], go.length - holes, holes, ids.slice( ch.length ), r.back );
	} );
	/* The show goes through the laminator */
	function laminate( s, n, holes, ids, back ) {
		shut();
		U.fresh = [];
		render();
		const o = document.createElement( 'div' );
		o.id = 'lam';
		o.setAttribute( 'role', 'dialog' );
		o.setAttribute( 'aria-modal', 'true' );
		o.setAttribute( 'aria-label', __( 'Saved', 'laminate-tour-dates' ) );
		U.done = { ids, back };
		const title = ! B.can.publish ? __( 'Sent for review', 'laminate-tour-dates' ) : n > 1 ? /* translators: %d: number of shows */ sprintf( _n( '%d show is on', '%d shows are on', n, 'laminate-tour-dates' ), n ) : n ? __( 'It’s on', 'laminate-tour-dates' ) : __( 'Saved as a draft', 'laminate-tour-dates' );
		/* translators: %d: number of dates */
		o.innerHTML = `${ pass( s ) }<div class="r"><h2 tabindex="-1">${ title }</h2>${ holes && n ? `<p>${ sprintf( _n( '%d date with no venue yet is in Drafts.', '%d dates with no venue yet are in Drafts.', holes, 'laminate-tour-dates' ), holes ) }</p>` : '' }<div class="chips"><button class="btn rb" data-a="lamsee">${ __( 'See it on the list', 'laminate-tour-dates' ) }</button><button class="btn" data-a="add">${ __( 'Add more', 'laminate-tour-dates' ) }</button>${ back.length && B.can.bin ? `<button class="btn" data-a="lamundo">${ __( 'Undo', 'laminate-tour-dates' ) }</button>` : '' }</div></div>`;
		host.append( o );
		hush();
		$( 'h2', o ).focus( { preventScroll: true } );
	}
	A.lamsee = () => {
		shut();
		showFresh( U.done.ids );
	};
	A.lamundo = () => {
		shut();
		commit( __( 'Undone', 'laminate-tour-dates' ), U.done.back, { undo: false } );
	};

	/* ---------- The form: one show, step by step ---------- */
	const STEPS = { After: __( 'After the show', 'laminate-tour-dates' ), When: __( 'When', 'laminate-tour-dates' ), Where: __( 'Where', 'laminate-tour-dates' ), Tickets: __( 'Tickets', 'laminate-tour-dates' ), News: __( 'News', 'laminate-tour-dates' ), Line: __( 'Line-up', 'laminate-tour-dates' ), More: __( 'More', 'laminate-tour-dates' ) };
	const stepsOf = ( f ) => Object.keys( STEPS ).filter( ( k ) => k !== 'After' || f.s.id && been( f.was ) );
	const done = ( s, k ) => ( { When: s.date, Where: s.title && s.city, Tickets: s.ticket_url || ! [ 'on', 'near', 'pre' ].includes( s.status ), News: s.notice, Line: s.running.some( ( r ) => r.name ), More: +s.tour || s.type === 'festival', After: ! songless( s ) }[ k ] );
	/* Only what is different, so nobody else's change to the same show is written over */
	const changesOf = ( f ) => {
		const o = {};
		FIELDS.forEach( ( k ) => {
			if ( JSON.stringify( f.s[ k ] ) !== JSON.stringify( f.was[ k ] ) ) {
				o[ k ] = f.s[ k ];
			}
		} );
		return o;
	};
	const changed = ( f ) => !! Object.keys( changesOf( f ) ).length;
	A.new = () => {
		const text = U.add?.res?.length === 1 ? U.add.res[ 0 ] : null, was = blank();
		// Anything already written comes along.
		openForm( { s: text ? Object.assign( clone( was ), wire( text ), { id: 0 } ) : clone( was ), was, step: 'When', hash: '#/new' } );
	};
	A.edit = ( el ) => {
		const s = get( el.dataset.v );
		openForm( { s: Object.assign( clone( BLANK ), clone( s ) ), was: Object.assign( clone( BLANK ), clone( s ) ), step: el.dataset.s || ( been( s ) ? 'After' : 'When' ), hash: '#/show/' + s.id } );
	};
	function openForm( f ) {
		const s = f.s, neu = ! s.id;
		U.add = null;
		f.ym = ( s.date || TODAY ).slice( 0, 7 );
		U.f = f;
		over( `<div class="oh"><button class="ic" data-a="fshut" aria-label="${ __( 'Close', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button><h1 id="ft">${ h( neu ? __( 'New show', 'laminate-tour-dates' ) : s.title || __( 'Show', 'laminate-tour-dates' ) ) }</h1>${ onPage( s ) ? '' : `<button class="btn hide-s" id="fdraft" data-a="fsave" data-v="draft">${ __( 'Save as draft', 'laminate-tour-dates' ) }</button>` }<button class="btn rb" id="fsave" data-a="fsave">${ onPage( s ) ? __( 'Save', 'laminate-tour-dates' ) : goWord() }</button></div><div class="ob"><div class="form"><div class="steps" id="steps"></div><div id="step"></div></div><aside class="see" aria-label="${ __( 'What fans see', 'laminate-tour-dates' ) }"><h2>${ __( 'What fans see', 'laminate-tour-dates' ) }</h2><div id="fan"></div><div class="passw" id="ps"></div></aside></div><div class="of" id="of"></div>`, neu ? __( 'New show', 'laminate-tour-dates' ) : /* translators: %s: venue */ sprintf( __( 'Edit %s', 'laminate-tour-dates' ), s.title ), f.hash.slice( 2 ) );
		drawStep( true );
		$( '#ov' ).focus();
		withPhotos( [ s.photo, ...idsOf( s.gallery ), ...idsOf( s.media ) ], () => U.f === f && drawStep() );
	}
	const idsOf = ( g ) => String( g || '' ).split( ',' ).map( Number ).filter( Boolean );
	const fin = ( k, label, ph = '', more = '', help = '' ) => `<label class="f"><b>${ label }</b><input class="in" id="f-${ k }" data-i="f" data-v="${ k }" value="${ h( U.f.s[ k ] ) }" placeholder="${ h( ph ) }" ${ more }>${ help ? `<small>${ help }</small>` : '' }</label>`;
	const chips = ( k, label, l ) => `<div class="f"><b>${ label }</b><div class="chips" role="group" aria-label="${ h( label ) }">${ l.map( ( [ v, t ] ) => `<button type="button" class="chip" id="c-${ k }-${ v }" data-a="fset" data-v="${ k }" data-s="${ h( v ) }" aria-pressed="${ String( U.f.s[ k ] ) === String( v ) }">${ h( t ) }</button>` ).join( '' ) }</div></div>`;
	const pick = ( k, label, l ) => `<label class="f"><b>${ label }</b><select class="in" data-i="f" data-v="${ k }">${ l.map( ( [ v, t ] ) => `<option value="${ h( v ) }" ${ U.f.s[ k ] === v ? 'selected' : '' }>${ h( t ) }</option>` ).join( '' ) }</select></label>`;
	const sw = ( on, act, label, sub = '' ) => `<button type="button" class="sw" id="sw-${ act }" role="switch" aria-checked="${ !! on }" data-a="${ act }"><span><b>${ label }</b>${ sub ? `<small>${ sub }</small>` : '' }</span></button>`;
	const usual = ( k, l ) => [ [ '', /* translators: %s: the choice made in Settings */ sprintf( __( 'My usual (%s)', 'laminate-tour-dates' ), l[ B.usual[ k ] ] ) ], ...Object.entries( l ) ];
	/* Rows of photos that can be added to, moved and taken off: name => { get, set, title, again } */
	const strips = {};
	const photoTools = ( k, i, n ) => `<div class="ptools">${ i ? `<button type="button" class="ic" data-a="gmove" data-n="${ k }" data-v="${ i }" data-s="-1" aria-label="${ __( 'Move earlier', 'laminate-tour-dates' ) }">${ ico( 'left' ) }</button>` : '<i></i>' }<button type="button" class="ic" data-a="gdel" data-n="${ k }" data-v="${ i }" aria-label="${ __( 'Take this photo off', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button>${ i < n - 1 ? `<button type="button" class="ic" data-a="gmove" data-n="${ k }" data-v="${ i }" data-s="1" aria-label="${ __( 'Move later', 'laminate-tour-dates' ) }">${ ico( 'right' ) }</button>` : '<i></i>' }</div>`;
	// The same addresses LAMTD_Showpage::video() can play.
	const plays = ( u ) => ! u || /^https?:\/\/((www\.|m\.|music\.)?(youtube(-nocookie)?\.com\/(watch\?([^#]*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)[\w-]{11}|(www\.|player\.)?vimeo\.com\/(video\/)?\d+|[^\s"'<>]+\.(mp4|m4v|webm|mov)(\?.*)?$)/i.test( u );
	const NOPLAY = __( 'Laminate can’t play that link. Use a YouTube or Vimeo video, or a video file.', 'laminate-tour-dates' );
	const strip = ( k ) => {
		const ids = strips[ k ].get();
		return `<div class="photos" data-strip="${ k }">${ ids.map( ( id, i ) => `<div class="photo"><button type="button" class="pshow" data-a="shotpic" data-v="${ id }" aria-label="${ h( sprintf( /* translators: %d: the photo's place in the list */ __( 'Photo %d: crop and credit', 'laminate-tour-dates' ), i + 1 ) ) }">${ photos[ id ] ? `<img src="${ h( photos[ id ] ) }" alt="">` : '<span class="nopic"></span>' }<span>${ __( 'Crop and credit', 'laminate-tour-dates' ) }</span></button>${ photoTools( k, i, ids.length ) }</div>` ).join( '' ) }${ B.can.upload ? `<button type="button" class="photo addp" data-a="gadd" data-n="${ k }">${ ico( 'plus' ) }${ __( 'Add photos', 'laminate-tour-dates' ) }</button>` : '' }</div>`;
	};

	const BODY = {
		After( s ) {
			return `<h2 class="q">${ __( 'How did it go?', 'laminate-tour-dates' ) }</h2><label class="f"><b>${ __( 'Set list', 'laminate-tour-dates' ) }</b><textarea class="in" id="f-setlist" rows="9" data-i="f" data-v="setlist" placeholder="${ __( 'One song on each line, or paste the lot', 'laminate-tour-dates' ) }">${ h( s.setlist ) }</textarea><small>${ __( 'A line that says Encore starts the encore. Add a note after a | sign, like “Kites | Live debut”.', 'laminate-tour-dates' ) }</small></label><div class="chips under"><button class="btn" data-a="encore">${ __( 'Add “Encore”', 'laminate-tour-dates' ) }</button></div>
				<div class="f"><b>${ __( 'Photos', 'laminate-tour-dates' ) }</b>${ strip( 'gallery' ) }</div>${ fin( 'playlist', __( 'Playlist link', 'laminate-tour-dates' ), 'https://', 'type="url" inputmode="url"', __( 'Spotify, Apple Music or any other', 'laminate-tour-dates' ) ) }`;
		},
		When( s, f ) {
			const two = window.innerWidth > 1200, on = [ s.date, s.end_date ], range = { from: s.date, to: s.end_date }, fest = s.type === 'festival';
			return `<h2 class="q">${ __( 'When is it?', 'laminate-tour-dates' ) }</h2><div class="seg full" role="group" aria-label="${ __( 'Kind of date', 'laminate-tour-dates' ) }"><button id="k-show" data-a="ftype" data-v="show" aria-pressed="${ ! fest }">${ __( 'Show', 'laminate-tour-dates' ) }</button><button id="k-fest" data-a="ftype" data-v="festival" aria-pressed="${ fest }">${ __( 'Festival', 'laminate-tour-dates' ) }</button></div><div class="card"><div class="cals">${ cal( f.ym, on, 'fday', { nav: two ? 1 : 0, ...range } ) }${ two ? cal( ymAdd( f.ym, 1 ), on, 'fday', { nav: 2, ...range } ) : '' }</div></div>${ fest ? `<p class="help">${ __( 'Tap the first day, then the last.', 'laminate-tour-dates' ) }</p>${ s.end_date > s.date ? `<div class="f"><b>${ __( 'Which days do you play?', 'laminate-tour-dates' ) }</b><div class="chips">${ days( s ).map( ( d ) => `<button class="chip" id="pd-${ d }" data-a="fplay" data-v="${ d }" aria-pressed="${ s.play_days.includes( d ) }">${ h( nice( d ) ) }</button>` ).join( '' ) }</div></div>` : '' }` : '' }<div class="two">${ fin( 'doors', __( 'Doors', 'laminate-tour-dates' ), '', 'type="time"' ) }${ fin( 'time', __( 'Show time', 'laminate-tour-dates' ), '', 'type="time"' ) }</div>${ fest ? fin( 'stage', __( 'Stage', 'laminate-tour-dates' ), __( 'Main stage', 'laminate-tour-dates' ) ) : '' }`;
		},
		Where( s ) {
			return `<h2 class="q">${ __( 'Where is it?', 'laminate-tour-dates' ) }</h2><label class="lab" for="fv">${ __( 'Venue or festival', 'laminate-tour-dates' ) }</label><input class="in big" id="fv" data-i="fv" value="${ h( s.title ) }" placeholder="${ s.type === 'festival' ? __( 'Festival', 'laminate-tour-dates' ) : __( 'Venue', 'laminate-tour-dates' ) }" autocomplete="off"><div id="vs"></div><label class="f"><b>${ __( 'City', 'laminate-tour-dates' ) }</b><input class="in" id="fc" data-i="fc" value="${ h( placeLong( s ) ) }" placeholder="${ __( 'Start typing a city', 'laminate-tour-dates' ) }" autocomplete="off"></label><div id="cs"></div>${ pick( 'region', __( 'Region, for the location menu', 'laminate-tour-dates' ), [ [ '', __( 'Work it out from the country', 'laminate-tour-dates' ) ], ...Object.entries( B.regions ) ] ) }`;
		},
		Tickets( s ) {
			const near = s.status === 'near', auto = B.outlets[ spot( s.ticket_url ) ];
			return `<h2 class="q">${ __( 'How are tickets looking?', 'laminate-tour-dates' ) }</h2><div class="pick">${ Object.keys( STAT ).filter( ( k ) => k !== 'cancelled' || s.status === k ).map( ( k ) => `<button id="fst-${ k }" data-a="fst" data-v="${ k }" aria-pressed="${ s.status === k }" style="${ paint( k ) }"><i></i>${ h( B.status[ k ] ) }</button>` ).join( '' ) }</div>
				${ near ? chips( 'near_mode', __( 'What the badge says', 'laminate-tour-dates' ), [ [ 'text', __( 'Your words', 'laminate-tour-dates' ) ], [ 'pct', __( '% left', 'laminate-tour-dates' ) ] ] ) + ( s.near_mode === 'text' ? fin( 'near_text', __( 'Your words', 'laminate-tour-dates' ), B.status.near, 'maxlength="40"' ) : '' ) + `<label class="f"><b>${ s.near_mode === 'text' ? __( 'How full it looks', 'laminate-tour-dates' ) : __( 'How much has sold', 'laminate-tour-dates' ) }</b>${ slider( fill( s ), 'ffull' ) }</label>` : '' }
				${ s.status === 'cancelled' ? fin( 'notice_note', __( 'A note for fans', 'laminate-tour-dates' ), __( 'Refunds from your ticket seller', 'laminate-tour-dates' ), 'maxlength="120"' ) : '' }
				${ fin( 'ticket_url', __( 'Ticket link', 'laminate-tour-dates' ), 'https://', 'type="url" inputmode="url"' ) }${ s.outlets.length || s.outlet || s.outlet_note ? `<div class="two">${ pick( 'outlet', __( 'Who this link sells through', 'laminate-tour-dates' ), [ [ '', auto ? /* translators: %s: ticket seller */ sprintf( __( 'Spotted: %s', 'laminate-tour-dates' ), auto[ 0 ] ) : __( 'Spot it from the link', 'laminate-tour-dates' ) ], ...Object.entries( B.outlets ).map( ( [ k, o ] ) => [ k, o[ 0 ] ] ) ] ) }${ fin( 'outlet_note', __( 'Note for fans', 'laminate-tour-dates' ), __( 'Like Official or VIP', 'laminate-tour-dates' ), 'maxlength="40"' ) }</div>` : '' }<div class="two">${ fin( 'price', __( 'Ticket price', 'laminate-tour-dates' ), '£32' ) }${ [ 'soon', 'pre' ].includes( s.status ) ? fin( 'onsale', __( 'On sale from', 'laminate-tour-dates' ), '', 'type="datetime-local"', __( 'Shows a countdown', 'laminate-tour-dates' ) ) : '' }</div>
				<div class="f"><b>${ __( 'Other places to buy', 'laminate-tour-dates' ) }</b><small>${ __( 'Add more and the Tickets button opens a menu of sellers.', 'laminate-tour-dates' ) }</small>${ s.outlets.map( ( r, i ) => `<div class="line"><div class="lg"><label class="nm"><b>${ __( 'Ticket link', 'laminate-tour-dates' ) }</b><input class="in" type="url" inputmode="url" value="${ h( r.url ) }" placeholder="https://" data-i="lrow" data-v="outlets" data-n="${ i }" data-s="url"></label><label class="nm"><b>${ __( 'Seller', 'laminate-tour-dates' ) }</b><select class="in" id="sn${ i }" data-i="lrow" data-v="outlets" data-n="${ i }" data-s="o"><option value="">${ __( 'Spot it from the link', 'laminate-tour-dates' ) }</option>${ Object.entries( B.outlets ).map( ( [ k, o ] ) => `<option value="${ h( k ) }" ${ r.o === k ? 'selected' : '' }>${ h( o[ 0 ] ) }</option>` ).join( '' ) }</select></label><label class="nm"><b>${ __( 'Note for fans', 'laminate-tour-dates' ) }</b><input class="in" maxlength="40" value="${ h( r.note ) }" placeholder="${ __( 'Like Resale or VIP', 'laminate-tour-dates' ) }" data-i="lrow" data-v="outlets" data-n="${ i }" data-s="note"></label>${ sw( r.out, 'lout', __( 'Sold out here', 'laminate-tour-dates' ) ).replace( 'id="sw-lout"', `id="lo${ i }" data-n="${ i }"` ) }</div><button class="ic" data-a="ldel" data-v="outlets" data-n="${ i }" aria-label="${ __( 'Remove this seller', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button></div>` ).join( '' ) }<button class="btn" data-a="ladd" data-v="outlets">${ ico( 'plus' ) }${ __( 'Add a seller', 'laminate-tour-dates' ) }</button></div>`;
		},
		News( s ) {
			const k = s.notice, moved = [ 'rescheduled', 'venue', 'bigger' ].includes( k );
			return `<h2 class="q">${ __( 'Any news?', 'laminate-tour-dates' ) }</h2>${ s.status === 'cancelled' ? `<p class="quiet">${ __( 'This show is cancelled, so fans see that instead.', 'laminate-tour-dates' ) }</p>` : '' }<div class="pick nt">${ Object.entries( B.notices ).filter( ( [ n ] ) => n !== 'cancelled' ).map( ( [ n, [ t, tone, svg ] ] ) => `<button id="nt-${ n }" data-a="fnt" data-v="${ n }" aria-pressed="${ k === n }" style="--c:${ TONE[ tone ] }">${ svg }<span>${ h( t ) }</span></button>` ).join( '' ) }</div>
				${ ! k ? '' : ( k === 'custom' ? fin( 'notice_text', __( 'What should it say?', 'laminate-tour-dates' ), __( 'Doors moved to 6pm', 'laminate-tour-dates' ), 'maxlength="80"' ) + chips( 'notice_tone', __( 'Colour', 'laminate-tour-dates' ), Object.entries( B.tones ) ) : fin( 'notice_text', __( 'What the notice says', 'laminate-tour-dates' ), B.notices[ k ][ 0 ], 'maxlength="80"' ) ) + ( moved ? `<div class="two">${ fin( 'old_date', __( 'Old date', 'laminate-tour-dates' ), '', 'type="date"' ) }${ fin( 'old_venue', __( 'Old venue', 'laminate-tour-dates' ), '', 'maxlength="80"' ) }</div><p class="help">${ __( 'Fans see these crossed out.', 'laminate-tour-dates' ) }</p>` : '' ) + fin( 'notice_note', __( 'An extra line under the notice', 'laminate-tour-dates' ), __( 'Original tickets are still valid', 'laminate-tour-dates' ), 'maxlength="120"' ) + ( k === 'postponed' ? `<p class="help">${ __( 'While it’s postponed, the Tickets button and calendar buttons are hidden.', 'laminate-tour-dates' ) }</p>` : fin( 'notice_until', __( 'Stop showing it after', 'laminate-tour-dates' ), '', 'type="date"', __( 'Leave it empty and it stays until the show.', 'laminate-tour-dates' ) ) ) }`;
		},
		Line( s ) {
			return `<h2 class="q">${ __( 'Who’s on, and when?', 'laminate-tour-dates' ) }</h2>${ s.running.length ? '' : `<p class="quiet">${ __( 'Support acts, doors and stage times. Leave a time empty until you know it.', 'laminate-tour-dates' ) }</p>` }${ s.running.map( ( r, i ) => `<div class="line"><div class="lg act"><label class="nm"><b>${ __( 'Time', 'laminate-tour-dates' ) }</b><input class="in" type="time" value="${ h( r.time ) }" data-i="lrow" data-v="running" data-n="${ i }" data-s="time"></label><label class="nm"><b>${ __( 'Who or what', 'laminate-tour-dates' ) }</b><input class="in" value="${ h( r.name ) }" placeholder="${ __( 'An act’s name, or Doors', 'laminate-tour-dates' ) }" data-i="lrow" data-v="running" data-n="${ i }" data-s="name"></label><label class="nm"><b>${ __( 'This line is', 'laminate-tour-dates' ) }</b><select class="in" data-i="lrow" data-v="running" data-n="${ i }" data-s="kind"><option value="act">${ __( 'An act', 'laminate-tour-dates' ) }</option><option value="info" ${ r.kind === 'info' ? 'selected' : '' }>${ __( 'Doors etc.', 'laminate-tour-dates' ) }</option></select></label><label class="nm"><b>${ __( 'Label beside the name', 'laminate-tour-dates' ) }</b><input class="in" value="${ h( r.note ) }" list="lnotes" placeholder="${ __( 'Support, Special guest', 'laminate-tour-dates' ) }" data-i="lrow" data-v="running" data-n="${ i }" data-s="note"></label><label class="nm"><b>${ __( 'Their website or Instagram, if you like', 'laminate-tour-dates' ) }</b><input class="in" type="url" inputmode="url" value="${ h( r.url ) }" placeholder="https://" data-i="lrow" data-v="running" data-n="${ i }" data-s="url"></label></div><button class="ic" data-a="ldel" data-v="running" data-n="${ i }" aria-label="${ __( 'Remove this line', 'laminate-tour-dates' ) }">${ ico( 'x' ) }</button></div>` ).join( '' ) }<datalist id="lnotes">${ [ __( 'Support', 'laminate-tour-dates' ), __( 'Special guest', 'laminate-tour-dates' ), __( 'Headliner', 'laminate-tour-dates' ), __( 'DJ set', 'laminate-tour-dates' ) ].map( ( n ) => `<option value="${ h( n ) }"></option>` ).join( '' ) }</datalist><div class="chips"><button class="btn" data-a="ladd" data-v="running">${ ico( 'plus' ) }${ __( 'Add a line', 'laminate-tour-dates' ) }</button>${ s.running.length < 2 ? `<button class="btn" data-a="typical">${ __( 'Start with a typical night', 'laminate-tour-dates' ) }</button>` : '' }</div>
				${ s.running.length ? pick( 'run_show', __( 'When fans see who’s on', 'laminate-tour-dates' ), usual( 'run_show', B.when ) ) + pick( 'run_times', __( 'When fans see the times', 'laminate-tour-dates' ), usual( 'run_times', B.when ) ) + pick( 'run_past', __( 'Running order after the show', 'laminate-tour-dates' ), usual( 'run_past', B.past ) ) : '' }`;
		},
		More( s ) {
			return `<h2 class="q">${ __( 'Anything else?', 'laminate-tour-dates' ) }</h2>${ s.type === 'festival' ? '' : `<div class="f"><b>${ __( 'Tour', 'laminate-tour-dates' ) }</b><div class="chips">${ S.tours.map( ( t ) => `<button class="chip" id="t-${ t.id }" data-a="ftour" data-v="${ t.id }" aria-pressed="${ +s.tour === t.id }"><i style="--c:${ h( t.color ) }"></i>${ h( t.name ) }</button>` ).join( '' ) }<button class="chip" id="t-0" data-a="ftour" data-v="0" aria-pressed="${ ! +s.tour }">${ __( 'No tour', 'laminate-tour-dates' ) }</button>${ B.can.tours ? `<button class="chip" id="tourb" data-a="tours">${ __( 'New tour, or edit', 'laminate-tour-dates' ) }</button>` : '' }</div></div>` }
				${ chips( 'age', __( 'Age', 'laminate-tour-dates' ), Object.entries( B.ages ).sort( ( a, b ) => ( +a[ 0 ] || 0 ) - ( +b[ 0 ] || 0 ) ) ) }<div class="card">${ sw( s.secret, 'fsecret', __( 'Secret show', 'laminate-tour-dates' ), __( 'Only fans with your passcode can see it', 'laminate-tour-dates' ) ) }</div>
				<div class="f vimg"><b>${ __( 'Photo for this show', 'laminate-tour-dates' ) }</b><div>${ s.photo ? ( photos[ s.photo ] ? `<img src="${ h( photos[ s.photo ] ) }" alt="">` : '<span class="nopic"></span>' ) : '' }${ B.can.upload ? `<button class="btn" data-a="fphoto">${ s.photo ? __( 'Change', 'laminate-tour-dates' ) : __( 'Choose a photo', 'laminate-tour-dates' ) }</button>` : '' }${ s.photo ? `<button class="btn" data-a="fnophoto">${ __( 'Remove', 'laminate-tour-dates' ) }</button>` : '' }</div><small>${ __( 'Big on the show’s page, and on the share cards fans post. Best size: 2400 × 1350 pixels, landscape.', 'laminate-tour-dates' ) }</small></div>
				${ been( s ) ? '' : `<div class="f"><b>${ __( 'Photos for this show’s page', 'laminate-tour-dates' ) }</b><small>${ __( 'Fans see these before the show. Leave it empty to use the ones in Settings.', 'laminate-tour-dates' ) }</small>${ strip( 'media' ) }</div>${ fin( 'video', __( 'Video for this show’s page', 'laminate-tour-dates' ), 'https://', 'type="url" inputmode="url"', __( 'A YouTube or Vimeo link, or a video file from your site. Empty uses the one in Settings.', 'laminate-tour-dates' ) ) }${ B.can.upload ? `<div class="chips under"><button type="button" class="btn" data-a="fvideo">${ __( 'Choose a video file', 'laminate-tour-dates' ) }</button></div>` : '' }` }
				<div class="f"><b>${ __( 'Accessibility', 'laminate-tour-dates' ) }</b><div class="chips">${ Object.entries( B.access ).map( ( [ k, t ] ) => `<button class="chip" id="ac-${ k }" data-a="faccess" data-v="${ k }" aria-pressed="${ s.access.includes( k ) }">${ h( t ) }</button>` ).join( '' ) }</div></div>${ chips( 'size', __( 'Venue size', 'laminate-tour-dates' ), [ [ '', __( 'Not said', 'laminate-tour-dates' ) ], ...Object.entries( B.sizes ) ] ) }${ fin( 'price_from', __( 'Lowest price, just the number', 'laminate-tour-dates' ), '32', 'type="number" min="0" step="0.01" inputmode="decimal"', __( 'Only used by the price filter.', 'laminate-tour-dates' ) ) }
				${ s.id ? `<div class="f"><b>${ __( 'More for this show’s page', 'laminate-tour-dates' ) }</b><div class="card deep">${ B.extras.map( ( [ k, label, help ] ) => `<button class="mi" data-a="more1" data-v="${ h( k ) }"><span>${ h( label ) }<small>${ h( help ) }</small></span>${ ico( 'right' ) }</button>` ).join( '' ) }</div></div><div class="end start">${ onPage( s ) && ! been( s ) ? `<button class="btn" data-a="postpone" data-v="${ s.id }">${ __( 'Postpone or move', 'laminate-tour-dates' ) }</button>` : '' }${ s.bin ? `<button class="btn bad" data-a="bin" data-v="${ s.id }">${ ico( 'bin' ) }${ __( 'Move to the bin', 'laminate-tour-dates' ) }</button>` : '' }</div>` : `<p class="help">${ /* translators: %s: list of things, such as "VIP packages, Presale code" */ h( sprintf( __( 'Once it’s saved, this is also where you add: %s.', 'laminate-tour-dates' ), B.extras.map( ( x ) => x[ 1 ] ).join( ', ' ) ) ) }</p>` }`;
		}
	};
	function drawStep( first1 ) {
		const f = U.f, s = f.s, steps = stepsOf( f ), box = $( '.form' ), y = box.scrollTop, held = document.activeElement?.id;
		if ( ! steps.includes( f.step ) ) {
			f.step = 'When';
		}
		const same = ! first1 && f.at === f.step, i = steps.indexOf( f.step );
		f.at = f.step;
		$( '#step' ).innerHTML = `<div class="${ same ? '' : 'stepin' }">${ BODY[ f.step ]( s, f ) }</div>`;
		box.scrollTop = same ? y : 0;
		$( '#steps' ).innerHTML = steps.map( ( k ) => `<button id="s-${ k }" data-a="step" data-v="${ k }" ${ k === f.step ? 'aria-current="step"' : '' } class="${ done( s, k ) ? 'ok' : '' }">${ STEPS[ k ] }</button>` ).join( '' );
		const c = $( '#steps [aria-current]' ), bar = $( '#steps' );
		bar.scrollLeft = c.offsetLeft - bar.offsetLeft - ( bar.clientWidth - c.offsetWidth ) / 2;
		/* translators: %s: next step, such as Tickets */
		$( '#of' ).innerHTML = `${ i ? `<button class="btn" data-a="step" data-v="${ steps[ i - 1 ] }">${ __( 'Back', 'laminate-tour-dates' ) }</button>` : '' }<span class="sp"></span><button class="btn fab" data-a="seeit" aria-label="${ __( 'What fans see', 'laminate-tour-dates' ) }">${ ico( 'eye' ) }</button>${ i < steps.length - 1 ? `<button class="btn go" data-a="step" data-v="${ steps[ i + 1 ] }">${ h( sprintf( /* translators: %s: next step, such as Tickets */ __( 'Next: %s', 'laminate-tour-dates' ), STEPS[ steps[ i + 1 ] ] ) ) }</button>` : '' }`;
		if ( same && held && held !== 'ov' ) {
			document.getElementById( held )?.focus( { preventScroll: true } );
		}
		fsee();
	}
	function fsee() {
		const f = U.f, s = f.s;
		fanSee( '#fan', s.date ? [ s ] : [], { lineUp: f.step === 'Line' } );
		$( '#ps' ).innerHTML = pass( s );
		$( '#fsave' ).disabled = ! s.date || ! s.title.trim() || ( onPage( f.was ) && ! changed( f ) );
		if ( $( '#fdraft' ) ) {
			$( '#fdraft' ).disabled = ! changed( f );
		}
	}
	const set = ( o ) => {
		Object.assign( U.f.s, o );
		drawStep();
	};
	A.step = ( el ) => {
		U.f.step = el.dataset.v;
		drawStep();
		const q = $( '#step .q' );
		q.tabIndex = -1;
		q.focus( { preventScroll: true } );
	};
	A.ftype = ( el ) => {
		const s = U.f.s, fest = el.dataset.v === 'festival';
		set( { type: el.dataset.v, end_date: '', play_days: fest && s.date ? [ s.date ] : [] } );
	};
	A.fday = ( el ) => {
		const s = U.f.s, d = el.dataset.v, fest = s.type === 'festival';
		if ( fest && s.date && ! ( s.end_date > s.date ) && d > s.date && between( s.date, d ) < 14 ) {
			set( { end_date: d } );
		} else {
			set( { date: d, end_date: '', play_days: fest ? [ d ] : [] } );
		}
		$( `#step [data-v="${ d }"]` )?.focus( { preventScroll: true } );
	};
	A.fplay = ( el ) => {
		const l = U.f.s.play_days, d = el.dataset.v;
		set( { play_days: l.includes( d ) ? l.filter( ( x ) => x !== d ) : [ ...l, d ].sort() } );
	};
	A.fset = ( el ) => {
		const s = U.f.s, { v, s: to } = el.dataset;
		// The bar keeps its length when the badge changes between words and a percentage.
		set( v === 'near_mode' && to !== s.near_mode ? Object.assign( { near_mode: to }, to === 'pct' ? { left: 100 - fill( s ) } : { near_fill: String( fill( s ) ) } ) : { [ v ]: to } );
	};
	A.fst = ( el ) => set( toStatus( U.f.s, el.dataset.v ) );
	A.fnt = ( el ) => {
		const s = U.f.s, k = s.notice === el.dataset.v ? '' : el.dataset.v, was = U.f.was;
		set( Object.assign( { notice: k, notice_text: '' }, k === 'rescheduled' && ! s.old_date && was.date && was.date !== s.date ? { old_date: was.date } : {}, [ 'venue', 'bigger' ].includes( k ) && ! s.old_venue && was.title && was.title !== s.title ? { old_venue: was.title } : {} ) );
	};
	A.ftour = ( el ) => set( { tour: +el.dataset.v } );
	A.fsecret = () => set( { secret: ! U.f.s.secret } );
	A.faccess = ( el ) => {
		const l = U.f.s.access, k = el.dataset.v;
		set( { access: Object.keys( B.access ).filter( ( x ) => x === k ? ! l.includes( k ) : l.includes( x ) ) } );
	};
	I.f = ( el ) => {
		const s = U.f.s, k = el.dataset.v, follows = k === 'price' && String( +priceNumber( s.price ) || '' ) === String( +s.price_from || '' );
		s[ k ] = el.value;
		if ( follows ) {
			s.price_from = priceNumber( el.value );
		}
		fsee();
	};
	I.ffull = ( el ) => {
		slid( el );
		Object.assign( U.f.s, fullTo( U.f.s, +el.value ) );
		fsee();
	};
	I.fv = ( el ) => {
		U.f.s.title = el.value;
		suggest( '#vs', venueList( el.value, 'fven' ) );
		fsee();
	};
	/* A region belongs to its country: in another country it is worked out again */
	const moveTo = ( o ) => {
		const { s, was } = U.f, from = s.country;
		Object.assign( s, o );
		if ( s.country !== from ) {
			s.region = s.country === was.country ? was.region : '';
			const list = $( '[data-v="region"]' );
			if ( list ) {
				list.value = s.region;
			}
		}
	};
	I.fc = ( el ) => {
		moveTo( cityWords( el.value.trim(), U.f.s ) );
		suggest( '#cs', el.value.includes( ',' ) ? '' : cityList( el.value, 'fcity' ) );
		fsee();
	};
	A.fven = ( el ) => {
		const o = get( el.dataset.v );
		moveTo( { title: o.title, city: o.city, country: o.country } );
		drawStep();
		$( '#fv' ).focus();
	};
	A.fcity = ( el ) => {
		const [ city, cc ] = el.dataset.v.split( '|' );
		moveTo( { city, country: stored( cc ) } );
		drawStep();
		$( '#fc' ).focus();
	};
	/* Lists inside the form: sellers and the running order */
	const spot = ( url ) => {
		const host1 = ( String( url ).match( /^https?:\/\/([^/?#]+)/i ) || [] )[ 1 ]?.toLowerCase();
		return host1 && Object.keys( B.outlets ).find( ( k ) => B.outlets[ k ][ 1 ] && host1.includes( B.outlets[ k ][ 1 ] ) ) || '';
	};
	A.ladd = ( el ) => {
		const k = el.dataset.v;
		set( { [ k ]: [ ...U.f.s[ k ], k === 'running' ? { time: '', name: '', kind: 'act', note: '', url: '' } : { o: '', url: '', note: '', out: false } ] } );
		$( 'input', $$( '#step .line' ).pop() ).focus();
	};
	A.ldel = ( el ) => {
		const k = el.dataset.v;
		set( { [ k ]: U.f.s[ k ].filter( ( r, i ) => i !== +el.dataset.n ) } );
		$( `#step [data-a=ladd][data-v=${ k }]` ).focus();
	};
	I.lrow = ( el ) => {
		const { v, n, s } = el.dataset, r = U.f.s[ v ][ n ];
		r[ s ] = el.value;
		if ( v === 'outlets' && s === 'url' && spot( el.value ) ) {
			r.o = spot( el.value );
			$( '#sn' + n ).value = r.o;
		}
		fsee();
	};
	A.lout = ( el ) => {
		const r = U.f.s.outlets[ el.dataset.n ];
		r.out = ! r.out;
		drawStep();
	};
	A.typical = () => {
		const s = U.f.s, start = s.doors || '18:30', had = s.running.filter( ( r ) => r.name ), info = ( time, name ) => ( { time, name, kind: 'info', note: '', url: '' } );
		const at1 = ( m ) => {
			const [ a, b ] = start.split( ':' ).map( Number ), t = a * 60 + b + m;
			return p2( Math.floor( t / 60 ) % 24 ) + ':' + p2( t % 60 );
		};
		const support = ( had.length ? had : [ { name: __( 'Support', 'laminate-tour-dates' ), kind: 'act', note: '', url: '' } ] ).map( ( r, i ) => Object.assign( {}, r, { time: r.time || at1( 60 + i * 45 ) } ) );
		set( { running: [ info( start, __( 'Doors', 'laminate-tour-dates' ) ), ...support, { time: s.time && s.time > at1( 60 ) ? s.time : at1( 150 ), name: B.artist || __( 'Headliner', 'laminate-tour-dates' ), kind: 'act', note: '', url: '' }, info( at1( 270 ), __( 'Curfew', 'laminate-tour-dates' ) ) ] } );
	};
	A.encore = () => {
		const t = $( '#f-setlist' );
		t.value = t.value.replace( /\s*$/, '' ) + ( t.value.trim() ? '\n' : '' ) + __( 'Encore', 'laminate-tour-dates' ).replace( /.*/, 'Encore' ) + '\n';
		I.f( t );
		t.focus();
	};
	/* Photos come from WordPress's own library */
	function library( title, many, fn, type = 'image' ) {
		const m = window.wp.media( { title, library: { type }, multiple: many ? 'add' : false } );
		m.on( 'select', () => {
			const l = m.state().get( 'selection' ).toJSON();
			l.forEach( ( p ) => {
				if ( type === 'image' ) {
					photos[ p.id ] = ( p.sizes?.medium || p ).url;
				}
			} );
			fn( l.map( ( p ) => p.id ), l );
		} );
		m.open();
	}
	A.fphoto = () => library( __( 'Photo for this show', 'laminate-tour-dates' ), false, ( [ id ] ) => set( { photo: id } ) );
	A.fvideo = () => library( __( 'Video for this show’s page', 'laminate-tour-dates' ), false, ( ids, [ v ] ) => v && set( { video: v.url } ), 'video' );
	document.addEventListener( 'change', ( e ) => {
		if ( e.target.id === 'f-video' && ! plays( e.target.value.trim() ) ) {
			toast( NOPLAY );
		}
	} );
	A.fnophoto = () => set( { photo: 0 } );
	[ [ 'gallery', __( 'Photos from the night (best size: 2400 × 1350 pixels, landscape)', 'laminate-tour-dates' ) ], [ 'media', __( 'Photos for this show’s page', 'laminate-tour-dates' ) ] ].forEach( ( [ k, title ] ) => {
		strips[ k ] = { title, get: () => idsOf( U.f?.s[ k ] ), set: ( ids ) => set( { [ k ]: ids.join( ',' ) } ) };
	} );
	A.gadd = ( el ) => {
		const o = strips[ el.dataset.n ];
		library( o.title, true, ( ids ) => o.set( [ ...new Set( [ ...o.get(), ...ids ] ) ] ) );
	};
	A.gdel = ( el ) => {
		const o = strips[ el.dataset.n ];
		o.set( o.get().filter( ( x, i ) => i !== +el.dataset.v ) );
	};
	A.gmove = ( el ) => {
		const { n, v, s } = el.dataset, l = strips[ n ].get(), to = +v + +s;
		l.splice( to, 0, l.splice( +v, 1 )[ 0 ] );
		strips[ n ].set( l );
		$( `[data-strip="${ n }"] .photo:nth-child(${ to + 1 }) [data-s="${ s }"]` )?.focus( { preventScroll: true } );
	};
	/* One photo: the part that always stays in view, and who took it */
	let shot = null;
	const cropSpot = () => ( shot.focus || shot.auto ).split( ',' ).map( Number );
	const drawSpot = () => {
		const [ x, y ] = cropSpot(), d = $( '#pop .pdot' );
		d.style.left = x + '%';
		d.style.top = y + '%';
		$$( '#pop .pviews img' ).forEach( ( i ) => {
			i.style.objectPosition = `${ x }% ${ y }%`;
		} );
	};
	const setSpot = ( x, y ) => {
		shot.focus = [ x, y ].map( ( n ) => Math.round( Math.max( 0, Math.min( 100, n ) ) ) ).join( ',' );
		drawSpot();
	};
	A.shotpic = ( el ) => {
		const id = +el.dataset.v;
		api( { path: 'laminate/v1/backstage/photo/' + id } ).then( ( r ) => {
			shot = { id, ...r };
			const img = `<img src="${ h( r.url ) }" alt="">`;
			pop( el, `<h2>${ __( 'This photo', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Photos fill the full width, so some of a photo can be cropped away. Tap the part that should always stay in view.', 'laminate-tour-dates' ) }</p>
				<form data-f="shotpic"><div class="pcrop"><div class="ppick">${ img }<button type="button" class="pdot" aria-label="${ __( 'The part that stays in view. Move it with the arrow keys.', 'laminate-tour-dates' ) }"></button></div>
				<div class="pviews"><figure><div>${ img }</div><figcaption>${ __( 'Computers and tablets', 'laminate-tour-dates' ) }</figcaption></figure><figure class="tall"><div>${ img }</div><figcaption>${ __( 'Phones', 'laminate-tour-dates' ) }</figcaption></figure></div></div>
				<label class="f"><b>${ __( 'Photographer’s Instagram', 'laminate-tour-dates' ) }</b><input class="in" id="pig" value="${ h( r.ig ) }" placeholder="@anaruiz.photo" autocapitalize="none" autocomplete="off" spellcheck="false"></label>
				<label class="f"><b>${ __( 'Credit or caption', 'laminate-tour-dates' ) }</b><input class="in" id="pcap" value="${ h( r.caption ) }"></label>
				<div class="end"><button type="button" class="btn" data-a="shotauto">${ __( 'Automatic crop', 'laminate-tour-dates' ) }</button><button class="btn go">${ __( 'Save', 'laminate-tour-dates' ) }</button></div></form>`, { wide: 1, label: __( 'This photo', 'laminate-tour-dates' ) } );
			drawSpot();
			const box = $( '#pop .ppick' );
			const move = ( e ) => {
				if ( e.type === 'pointermove' && ! ( e.buttons & 1 ) ) {
					return;
				}
				e.preventDefault();
				const q = box.getBoundingClientRect();
				setSpot( ( e.clientX - q.left ) / q.width * 100, ( e.clientY - q.top ) / q.height * 100 );
			};
			box.addEventListener( 'pointerdown', ( e ) => {
				box.setPointerCapture( e.pointerId );
				move( e );
			} );
			box.addEventListener( 'pointermove', move );
			$( '.pdot', box ).addEventListener( 'keydown', ( e ) => {
				const by = { ArrowLeft: [ -2, 0 ], ArrowRight: [ 2, 0 ], ArrowUp: [ 0, -2 ], ArrowDown: [ 0, 2 ] }[ e.key ];
				if ( by ) {
					e.preventDefault();
					const [ x, y ] = cropSpot();
					setSpot( x + by[ 0 ], y + by[ 1 ] );
				}
			} );
		} ).catch( ( e ) => toast( e.message ) );
	};
	A.shotauto = () => {
		shot.focus = '';
		drawSpot();
	};
	F.shotpic = () => api( { path: 'laminate/v1/backstage/photo/' + shot.id, method: 'POST', data: { focus: shot.focus, ig: $( '#pig' ).value, caption: $( '#pcap' ).value } } ).then( () => {
		unpop();
		toast( __( 'Photo saved', 'laminate-tour-dates' ) );
	} ).catch( ( e ) => toast( e.message ) );
	/* Closing and saving */
	A.fshut = () => {
		const f = U.f, s = f.s, on = onPage( f.was );
		if ( ! changed( f ) ) {
			A.shut2();
			return;
		}
		pop( $( '.oh .ic' ), `<h2>${ __( 'Keep your changes?', 'laminate-tour-dates' ) }</h2>${ on && ( ! s.date || ! s.title.trim() ) ? item( 'unpop', '', 'edit', __( 'Keep going', 'laminate-tour-dates' ) ) : item( 'fsave', on ? '' : 'draft', 'check', on ? __( 'Save them', 'laminate-tour-dates' ) : __( 'Save as draft', 'laminate-tour-dates' ) ) }<button class="mi bad" data-a="shut2">${ ico( 'bin' ) }<span>${ __( 'Don’t keep them', 'laminate-tour-dates' ) }</span></button>` );
	};
	function saveForm( want ) {
		const f = U.f;
		unpop( true );
		busy( true );
		return commit( '', [ { do: 'save', id: f.s.id || undefined, fields: f.s.id ? changesOf( f ) : wire( Object.assign( {}, f.s, { id: undefined } ) ), post: want } ], { quiet: true } ).then( ( r ) => {
			busy( false );
			if ( ! r || r.errors.length ) {
				if ( U.f === f ) {
					fsee();
				}
				return null;
			}
			return r.shows[ 0 ];
		} );
	}
	A.fsave = ( el ) => {
		const f = U.f, draft = el.dataset.v === 'draft', going = ! draft && ! onPage( f.was ), before = f.s.id ? { do: 'save', id: f.s.id, fields: {} } : null;
		if ( before ) {
			Object.keys( changesOf( f ) ).forEach( ( k ) => {
				before.fields[ k ] = f.was[ k ];
			} );
			if ( going ) {
				before.post = 'draft';
			}
		}
		saveForm( draft ? 'draft' : going ? 'publish' : '' ).then( ( s ) => {
			if ( ! s ) {
				return;
			}
			Object.assign( U, { view: 'list', sel: null, tab: tabOf( s ) } );
			if ( going ) {
				laminate( s, 1, 0, [ s.id ], before ? [] : [ { do: 'bin', id: s.id } ] );
				return;
			}
			shut();
			showFresh( [ s.id ] );
			toast( draft ? __( 'Draft saved', 'laminate-tour-dates' ) : __( 'Saved', 'laminate-tour-dates' ), before ? [ before ] : null );
		} );
	};
	A.more1 = ( el ) => {
		const f = U.f, go = () => {
			U.f = null;
			window.location.href = B.urls.more.replace( 'show=0', 'show=' + f.s.id ) + '#' + el.dataset.v;
		};
		if ( ! changed( f ) ) {
			go();
			return;
		}
		if ( onPage( f.was ) && ( ! f.s.date || ! f.s.title.trim() ) ) {
			toast( __( 'A show needs a date and a venue before fans can see it.', 'laminate-tour-dates' ) );
			return;
		}
		saveForm( '' ).then( ( s ) => s && go() );
	};

	/* ---------- Taps, typing and keys ---------- */
	host.addEventListener( 'click', ( e ) => {
		const el = e.target.closest( '[data-a]' );
		if ( el && ! el.disabled ) {
			A[ el.dataset.a ]?.( el );
		}
	} );
	host.addEventListener( 'input', ( e ) => {
		I[ e.target.dataset?.i ]?.( e.target );
	} );
	/* A set list pasted from notes or a website loses its numbers, times and bullets */
	host.addEventListener( 'paste', ( e ) => {
		const raw = e.target.id === 'f-setlist' ? e.clipboardData.getData( 'text' ) : '';
		if ( ! raw.trim().includes( '\n' ) ) {
			return;
		}
		e.preventDefault();
		const t = e.target, from = t.selectionStart, to = t.selectionEnd, old = t.value;
		const put = ( v, at ) => {
			t.value = v;
			t.setSelectionRange( at, at );
			I.f( t );
		};
		const drop = ( v ) => put( old.slice( 0, from ) + v + old.slice( to ), from + v.length );
		const tidy = window.lamtdCleanSetlist( raw );
		drop( tidy );
		if ( tidy !== raw.trim() ) {
			toast( __( 'Pasted, without the numbers and times', 'laminate-tour-dates' ), () => $( '#f-setlist' ) === t && drop( raw ) );
		}
	} );
	host.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		F[ e.target.dataset.f ]?.( e.target );
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const p = $( '#pop' ), inMedia = document.body.classList.contains( 'modal-open' );
		if ( inMedia ) {
			return;
		}
		if ( e.key === 'Escape' ) {
			if ( p ) {
				unpop();
			} else if ( $( '#lam' ) ) {
				A.lamsee();
			} else if ( U.f ) {
				A.fshut();
			} else if ( U.add ) {
				A.shut();
			}
		} else if ( e.key === 'Tab' && ( p || $( '#ov' ) || $( '#lam' ) ) ) {
			// Keep the keyboard inside whatever is on top.
			const l = $$( 'a[href],button:not([disabled]),input,select,textarea,summary,[tabindex="0"]', p || $( '#lam' ) || $( '#ov' ) ).filter( ( x ) => x.offsetParent && ! x.closest( '[inert]' ) ), edge = e.shiftKey ? l[ 0 ] : l[ l.length - 1 ];
			if ( l.length && ( document.activeElement === edge || ! l.includes( document.activeElement ) && document.activeElement === document.body ) ) {
				e.preventDefault();
				( e.shiftKey ? l[ l.length - 1 ] : l[ 0 ] ).focus();
			}
		} else if ( e.key === '/' && ! p && ! $( '#ov' ) && ! /^(INPUT|TEXTAREA|SELECT)$/.test( e.target.tagName ) ) {
			e.preventDefault();
			A.find( $( '#findb' ) );
		}
	} );

	/* Shared with the other places, which are files of their own */
	window.lamtdBackstageKit = { A, I, F, P, $, $$, h, clone, calm, ico, api, post, toast, pop, unpop, item, over, shut, library, withPhotos, idsOf, strips, strip, plays, NOPLAY, B, S, at: () => U.place, nav: drawNav, draw: render };
	document.addEventListener( 'DOMContentLoaded', route );
} )();
