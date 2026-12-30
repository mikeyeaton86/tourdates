/**
 * Laminate Tour Dates: Backstage's Look screen.
 *
 * The real pages, drawn by this site, beside every choice about them. Colours, fonts and sizes change on
 * the page at once, in this browser; anything the server writes (dates, order, words, switches) is drawn
 * again a moment later. Nothing is stored until Save, and only the values that changed are sent.
 *
 * A value has an address, "scope:key". Scopes come from LAMTD_Look::scopes(): the main style or a saved
 * one, "page" (order, names and switches), "parts" (the smaller things) and what add-ons bring.
 */
( function () {
	'use strict';

	const K = window.lamtdBackstageKit;
	if ( ! K ) {
		return;
	}
	const { __, sprintf } = window.wp.i18n, { A, I, F, P, $, $$, h, clone, calm, ico, api, post, toast, pop, unpop, item, B } = K;

	/* D: what the server told us. saved and now: values by scope. L: what is open in the panel. */
	let D = null, saved = {}, now = {}, cur = 'main', fonts = [], loading = null, failed = false;
	const L = { tab: 'style', page: 'tour', part: '', thing: '', inPart: '', col: '', opt: '', hsv: [ 0, 0, 0 ], open: {}, find: '', phone: false, own: '' };

	/* ---------- Values ---------- */
	const at = ( id ) => {
		const i = id.indexOf( ':' ), s = id.slice( 0, i );
		return [ s === 'cur' ? cur : s, id.slice( i + 1 ) ];
	};
	const val = ( id ) => {
		const [ s, k ] = at( id );
		return now[ s ]?.[ k ] ?? '';
	};
	const has = ( id ) => {
		const [ s, k ] = at( id );
		return !! now[ s ] && now[ s ][ k ] !== undefined;
	};
	const put = ( id, v ) => {
		const [ s, k ] = at( id );
		if ( now[ s ] ) {
			now[ s ][ k ] = String( v );
		}
	};
	const differences = ( a, b ) => {
		const out = {};
		Object.keys( { ...a, ...b } ).forEach( ( k ) => {
			if ( String( a[ k ] ?? '' ) !== String( b[ k ] ?? '' ) ) {
				out[ k ] = String( b[ k ] ?? '' );
			}
		} );
		return out;
	};
	const changes = () => {
		const out = {};
		Object.keys( now ).forEach( ( s ) => {
			const d = differences( saved[ s ], now[ s ] );
			if ( Object.keys( d ).length ) {
				out[ s ] = d;
			}
		} );
		return out;
	};
	const dirty = () => !! D && Object.keys( changes() ).length > 0;
	const palette = ( v ) => {
		const pal = { ...( D.presets[ v.preset ] || D.presets.stadium ).pal };
		Object.keys( pal ).forEach( ( k ) => {
			pal[ k ] = v[ 'c_' + k ] || pal[ k ];
		} );
		return pal;
	};
	const gradient = ( pal, v ) => {
		const n = Math.max( 2, Math.min( 4, +v.s_grad_count || 4 ) ), stops = [];
		for ( let i = 1; i <= n; i++ ) {
			stops.push( `${ pal[ 'grad' + ( n === 2 && i === 2 ? 4 : i ) ] } ${ Math.round( ( i - 1 ) / ( n - 1 ) * 100 ) }%` );
		}
		return `linear-gradient(${ +v.s_grad_angle || 0 }deg,${ stops.join( ',' ) })`;
	};
	const hex6 = ( c ) => {
		const rgb = /^rgba?\((\d+)[, ]+(\d+)[, ]+(\d+)/.exec( c );
		if ( rgb ) {
			return '#' + rgb.slice( 1 ).map( ( n ) => ( '0' + ( +n ).toString( 16 ) ).slice( -2 ) ).join( '' ).toUpperCase();
		}
		return ( /^#[0-9a-f]{3}$/i.test( c ) ? c.replace( /[0-9a-f]/gi, '$&$&' ) : /^#[0-9a-f]{6}/i.test( c ) ? c.slice( 0, 7 ) : '#000000' ).toUpperCase();
	};

	/* ---------- Colours, fonts and sizes on the page: this browser's version of LAMTD_Settings::css_vars() ---------- */
	const plain = ( s ) => String( s ).replace( /['"\\(){};<>\u0000-\u001f]/g, '' );
	const FONT = [ 'head', 'body', 'btn' ];
	function cssFor( v ) {
		const pal = palette( v ), M = D.maps;
		let css = '', faces = '';
		Object.keys( pal ).forEach( ( k ) => {
			css += `--lamtd-${ k.replace( /_/g, '-' ) }:${ plain( pal[ k ] ) };`;
		} );
		css += `--lamtd-grad:${ gradient( pal, v ) };--lamtd-btn-radius:${ M.btn_shape[ v.s_btn_shape ] };--lamtd-btn-h:${ M.btn_size[ v.s_btn_size ] };--lamtd-btn-minw:${ v.s_btn_width === 'equal' ? '150px' : '0px' };`;
		css += `--lamtd-btn-case:${ v.s_btn_case === 'upper' ? 'uppercase' : 'none' };--lamtd-btn-weight:${ +v.s_btn_weight };--lamtd-radius:${ M.radius[ v.s_radius ] };--lamtd-tracking:${ M.tracking[ v.s_tracking ] };`;
		css += `--lamtd-head-case:${ v.s_head_case === 'upper' ? 'uppercase' : 'none' };--lamtd-head-weight:${ +v.s_head_weight };--lamtd-lines:${ +v.s_lines_pct }%;`;
		[ 'venue', 'date', 'dtext', 'body', 'notice' ].forEach( ( k ) => {
			css += `--lamtd-size-${ k }:${ +v[ 's_size_' + k ] }px;`;
		} );
		FONT.forEach( ( k ) => {
			const f = plain( v[ 'font_' + k ] ), url = v[ 'file_' + k ] || '';
			css += `--lamtd-font-${ k }:${ f ? `'${ f }',sans-serif` : k === 'btn' ? 'var(--lamtd-font-body)' : 'initial' };`;
			if ( f && /^https?:\/\/[^'"()\\\s]+$/.test( url ) ) {
				faces += `@font-face{font-family:'${ f }';src:url('${ url }');font-weight:100 900;font-display:swap}`;
			}
		} );
		return `${ faces }html body .lamtd,html body .lamtd[class]{${ css }}html,body.lamtd-stage{background:${ plain( pal.bg ) }}`;
	}
	// Choices that need nothing from the server: the look of what is already on the page.
	const INSTANT = /^(preset|c_.+|font_.+|file_.+|s_(size_venue|size_date|size_body|size_notice|btn_.+|grad_.+|radius|tracking|head_.+|lines_pct|badge_fill|left_line|notice_look|ig_look|scroll_fade|play_in|arrive|notice_write|left_anim))$/;
	const STILL = [ 'play_in', 'arrive', 'notice_write', 'left_anim' ];
	function classes( doc, v ) {
		Object.keys( D.classes ).forEach( ( k ) => {
			const start = `lamtd--${ D.classes[ k ] }-`, want = start + v[ 's_' + k ];
			if ( STILL.includes( k ) || ! INSTANT.test( 's_' + k ) ) {
				return;
			}
			$$( `.lamtd[class*="${ start }"]`, doc ).forEach( ( el ) => {
				[ ...el.classList ].forEach( ( c ) => {
					if ( c.startsWith( start ) && c !== want ) {
						el.classList.replace( c, want );
					}
				} );
			} );
		} );
	}
	const google = () => val( 'main:google_fonts' ) !== '0';
	const isGoogle = ( name ) => fonts.some( ( f ) => f[ 0 ] === name );
	function fontLinks( doc ) {
		if ( ! google() ) {
			return;
		}
		FONT.forEach( ( k ) => {
			const name = now[ cur ][ 'font_' + k ], f = fonts.find( ( x ) => x[ 0 ] === name ), id = 'lbs-f-' + String( name ).replace( /\W/g, '-' );
			if ( f && ! now[ cur ][ 'file_' + k ] && ! doc.getElementById( id ) ) {
				const l = doc.createElement( 'link' );
				l.id = id;
				l.rel = 'stylesheet';
				l.href = `https://fonts.googleapis.com/css2?family=${ encodeURIComponent( name ).replace( /%20/g, '+' ) }:wght@${ window.LaminateFontPicker.weights( f[ 2 ] ) }&display=swap`;
				doc.head.append( l );
			}
		} );
	}

	/* ---------- The page itself ---------- */
	/* What can be tapped: [ name, where it is, its colours, its choices, its switches ] */
	const THINGS = {
		btn: [ __( 'Tickets button', 'laminate-tour-dates' ), '.lamtd-btn:not(.lamtd-btn--line)', [ 'btn_bg', 'btn_text' ], [ 'btn_shape', 'btn_size', 'btn_width', 'btn_fill', 'grad', 'btn_case', 'btn_weight', 'btn_hover', 'btnf', 'tix_look', 'tix_hint' ], [ 'row_tickets' ] ],
		btn2: [ __( 'Second button', 'laminate-tour-dates' ), '.lamtd-btn--line', [ 'btn_line_bg', 'btn_line_txt' ], [ 'btn_shape', 'btn_line', 'grad' ], [] ],
		b_on: [ __( 'On sale badge', 'laminate-tour-dates' ), '.lamtd-badge--on', [ 'st_on' ], [ 'badge_fill' ], [ 'row_badge', 'show_badge' ] ],
		b_pre: [ __( 'Pre-sale badge', 'laminate-tour-dates' ), '.lamtd-badge--pre', [ 'st_pre' ], [ 'badge_fill' ], [ 'row_badge', 'show_badge' ] ],
		b_near: [ __( 'Nearly sold out badge', 'laminate-tour-dates' ), '.lamtd-badge--near', [ 'st_near', 'st_fill' ], [ 'left_line', 'left_anim', 'badge_fill' ], [ 'row_badge', 'show_badge' ] ],
		b_out: [ __( 'Sold out', 'laminate-tour-dates' ), '.lamtd-badge--out', [ 'st_stamp', 'st_out' ], [ 'soldout', 'badge_fill' ], [ 'row_badge', 'show_badge' ] ],
		b_soon: [ __( 'Coming soon badge', 'laminate-tour-dates' ), '.lamtd-badge--soon', [ 'st_soon' ], [ 'badge_fill' ], [ 'row_badge', 'show_badge' ] ],
		notice: [ __( 'Notices', 'laminate-tour-dates' ), '.lamtd-nt', [ 'nt_new', 'nt_change', 'nt_moment', 'nt_off', 'nt_text', 'nt_note' ], [ 'notice_look', 'size_notice', 'notice_write' ], [ 'row_notice', 'show_notice', 'notice_icon', 'notice_was', 'notice_note' ] ],
		date: [ __( 'Dates', 'laminate-tour-dates' ), '.lamtd-date', [ 'date', 'text', 'accent' ], [ 'date_fmt', 'date_sep', 'date_layout', 'date_dow', 'date_year', 'date_case', 'size_date', 'head' ], [ 'row_month', 'row_weekday' ] ],
		play: [ __( 'Festival day', 'laminate-tour-dates' ), '.lamtd-day', [ 'fest', 'text' ], [ 'play_label', 'play_pos' ], [ 'row_days', 'show_days' ] ],
		venue: [ __( 'Venue names', 'laminate-tour-dates' ), '.lamtd-venue > a, .lamtd-place', [ 'text' ], [ 'size_venue', 'head_weight', 'tracking', 'head_case', 'head' ], [] ],
		tag: [ __( 'Tour name', 'laminate-tour-dates' ), '.lamtd-tag', [ 'muted', 'fest' ], [ 'body' ], [ 'row_tag' ] ],
		meta: [ __( 'City, time and price', 'laminate-tour-dates' ), '.lamtd-meta, .lamtd-times', [ 'muted' ], [ 'size_body', 'body' ], [ 'row_place', 'row_time', 'row_price' ] ],
		chip: [ __( 'Tour buttons and filters', 'laminate-tour-dates' ), '.lamtd-chip, .lamtd-ddbtn', [ 'chip_bg', 'chip_text', 'surface', 'line' ], [], [ 'tour_buttons', 'location', 'filters', 'count' ] ],
		photos: [ __( 'Photos', 'laminate-tour-dates' ), '.lamtd-gallery', [], [ 'gallery', 'sc_auto', 'sc_fx', 'sc_zoom', 'sc_crop', 'ig_look', 'radius' ], [ 'gallery_tabs', 'sc_bars', 'sc_count', 'sc_arrows', 'sc_pause', 'sc_strip', 'photo_tags', 'photo_credit', 'photo_ig' ] ],
		run: [ __( 'Running order', 'laminate-tour-dates' ), '.lamtd-run', [ 'run_time', 'run_name', 'run_note', 'run_info', 'run_line' ], [], [ 'run_title', 'run_line', 'run_info', 'run_note', 'run_soon' ] ],
		songs: [ __( 'Set list', 'laminate-tour-dates' ), '.lamtd-setlist', [ 'text', 'accent', 'muted' ], [ 'size_body' ], [ 'sl_numbers', 'sl_notes', 'sl_count' ] ],
		merch: [ __( 'Merch', 'laminate-tour-dates' ), '.lamtd-merch', [], [ 'merch_buy', 'merch_cutout', 'merch_discount' ], [ 'merch_title', 'merch_label', 'merch_off', 'merch_price', 'merch_buy' ] ],
		hero: [ __( 'Big photo', 'laminate-tour-dates' ), '.lamtd-show__photo, .lamtd-show__top', [ 'hero_text', 'hero_fade' ], [ 'show_look', 'hero_h' ], [ 'show_photo' ] ],
		where: [ __( 'Getting there', 'laminate-tour-dates' ), '.lamtd-venue-box', [ 'card_bg', 'text', 'accent' ], [ 'radius' ], [ 'show_map', 'show_map_zoom', 'show_directions', 'show_streetview' ] ],
		shots: [ __( 'Photos and video', 'laminate-tour-dates' ), '.lamtd-media', [ 'text', 'accent' ], [ 'radius', 'head' ], [] ],
		card: [ __( 'Ticket card', 'laminate-tour-dates' ), '.lamtd-show__card', [ 'card_bg', 'text', 'muted' ], [ 'show_look', 'radius' ], [ 'show_price', 'countdown' ] ],
		page: [ __( 'Background', 'laminate-tour-dates' ), '.lamtd', [ 'bg', 'surface', 'text', 'muted', 'line', 'accent' ], [ 'radius', 'grad' ], [] ]
	};
	const frame = () => $( '#live iframe.on' ), stageDoc = () => {
		try {
			return frame()?.contentDocument || null;
		} catch ( e ) {
			return null;
		}
	};
	const PAGES = { tour: __( 'Tour page', 'laminate-tour-dates' ), show: __( 'Show page', 'laminate-tour-dates' ), past: __( 'After a show', 'laminate-tour-dates' ) };
	let shown = '', timer = 0, run = 0;
	const forServer = () => {
		const out = {};
		Object.entries( changes() ).forEach( ( [ s, d ] ) => {
			Object.entries( d ).forEach( ( [ k, v ] ) => {
				if ( ! ( ( s === 'main' || s.startsWith( 'style-' ) ) && INSTANT.test( k ) ) ) {
					( out[ s ] = out[ s ] || {} )[ k ] = v;
				}
			} );
		} );
		return JSON.stringify( [ L.page, cur, out ] );
	};
	/* Ask for the page again when something changed that only the server can draw */
	function redraw( hurry ) {
		const want = forServer();
		if ( want === shown && ! hurry ) {
			clearTimeout( timer );
			return;
		}
		clearTimeout( timer );
		timer = setTimeout( () => load( want ), hurry ? 0 : 260 );
	}
	function load( want ) {
		const box = $( '#live' ), me = ++run;
		if ( ! box ) {
			return;
		}
		// A new frame every time: the old page stays up until this one is ready, and the back button never sees it.
		const f = document.createElement( 'iframe' ), form = document.createElement( 'form' );
		f.name = 'lbs-stage-' + me;
		f.title = PAGES[ L.page ];
		box.append( f );
		form.method = 'post';
		form.action = D.stage.url + ( D.stage.url.includes( '?' ) ? '&' : '?' ) + 'lamtd_stage=' + L.page;
		form.target = f.name;
		form.hidden = true;
		Object.entries( { lamtd_nonce: D.stage.nonce, as: cur, changes: JSON.stringify( changes() ) } ).forEach( ( [ name, value ] ) => {
			const i = document.createElement( 'input' );
			i.type = 'hidden';
			i.name = name;
			i.value = value;
			form.append( i );
		} );
		box.classList.add( 'busy2' );
		f.addEventListener( 'load', () => {
			let doc = null;
			try {
				doc = f.contentDocument;
			} catch ( e ) {}
			if ( ! doc || doc.URL === 'about:blank' ) {
				if ( doc ) {
					return;
				}
			}
			if ( me !== run ) {
				f.remove();
				return;
			}
			box.classList.remove( 'busy2' );
			const ok = doc && doc.querySelector( '.lamtd-stage__in' ), old = frame(), y = old && old.dataset.page === L.page ? old.contentWindow?.scrollY || 0 : 0;
			$( '#stno' )?.remove();
			if ( ! ok ) {
				f.remove();
				box.insertAdjacentHTML( 'beforeend', `<p id="stno" class="stno">${ __( 'Your page can’t be shown here right now. Your changes still save.', 'laminate-tour-dates' ) }</p>` );
				return;
			}
			shown = want;
			f.dataset.page = L.page;
			dress( doc );
			f.contentWindow.scrollTo( 0, y );
			f.classList.add( 'on' );
			$$( 'iframe', box ).forEach( ( x ) => x !== f && x.remove() );
			mark();
			usesOwn( doc );
		} );
		document.body.append( form );
		form.submit();
		form.remove();
	}
	/* The page is for tapping, not for using */
	function dress( doc ) {
		const s = doc.createElement( 'style' );
		s.textContent = `html{margin:0!important;scroll-padding-top:90px}body.lamtd-stage{margin:0!important;padding:0!important;min-height:100vh}.lamtd-stage__in{max-width:none!important;margin:0!important;padding:18px clamp(12px,3vw,28px) 90px!important;width:auto!important}.lamtd-stage__in *{cursor:pointer!important}.lbs-ring{outline:3px solid #fff!important;outline-offset:3px;box-shadow:0 0 0 9px #7b3fd6!important;position:relative;z-index:2}.lamtd.lbs-ring{outline-offset:-9px;box-shadow:inset 0 0 0 6px #7b3fd6!important}
			#lbs-part{position:absolute;z-index:99990;border:3px solid #7b3fd6;border-radius:16px;box-shadow:0 0 0 2px #fff;pointer-events:none}#lbs-tool{position:absolute;right:-3px;top:-54px;display:flex;align-items:center;background:#7b3fd6;color:#fff;border-radius:24px;padding:0 6px 0 16px;box-shadow:0 10px 24px rgba(0,0,0,.35);font:600 14px Inter,system-ui,sans-serif;white-space:nowrap;pointer-events:auto}#lbs-part.low #lbs-tool{top:calc(100% + 8px)}#lbs-tool button{all:unset;box-sizing:border-box;min-width:44px;height:44px;display:grid;place-items:center;padding:0 8px;cursor:pointer}#lbs-tool button:focus-visible{outline:3px solid #4cc9f0;outline-offset:-3px;border-radius:12px}#lbs-tool button:disabled{opacity:.35}#lbs-tool svg{width:22px}#lbs-tool [data-by="-1"] svg{transform:rotate(180deg)}@media(max-width:560px){#lbs-tool b{display:none}#lbs-tool{padding-left:6px}}`;
		doc.head.append( s );
		const live = doc.createElement( 'style' );
		live.id = 'lbs-live';
		doc.head.append( live );
		$$( '.lamtd-stage__in :is(a,button,input,select,textarea,summary,[tabindex])', doc ).forEach( ( e ) => {
			e.tabIndex = -1;
		} );
		const stop = ( e ) => {
			if ( ! e.target.closest?.( '#lbs-tool' ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
		};
		[ 'mousedown', 'submit', 'change', 'input', 'dragstart', 'touchend' ].forEach( ( t ) => t !== 'touchend' && doc.addEventListener( t, stop, true ) );
		doc.addEventListener( 'click', ( e ) => {
			const b = e.target.closest?.( '#lbs-tool button' );
			if ( b ) {
				partTool( b );
				return;
			}
			stop( e );
			tap( e.target );
		}, true );
		doc.defaultView.addEventListener( 'resize', () => outline( doc ) );
		// Pictures that arrive late move things down.
		$$( 'img', doc ).forEach( ( i ) => i.addEventListener( 'load', () => outline( doc ) ) );
		style( doc );
	}
	function style( doc ) {
		const el = doc?.getElementById( 'lbs-live' );
		if ( el ) {
			el.textContent = cssFor( now[ cur ] );
			classes( doc, now[ cur ] );
			fontLinks( doc );
		}
	}
	/* The elements of a part: everything between its two marks */
	function partNodes( doc, id ) {
		const out = [], w = doc.createTreeWalker( doc.body, 128 );
		while ( w.nextNode() ) {
			if ( w.currentNode.data.trim() === 'lamtd-part ' + id ) {
				for ( let n = w.currentNode.nextSibling; n && ! ( n.nodeType === 8 && n.data.trim() === 'lamtd-part end' ); n = n.nextSibling ) {
					if ( n.nodeType === 1 ) {
						out.push( n );
					}
				}
			}
		}
		return out;
	}
	function partOf( doc, el ) {
		return ( D.pages[ L.page ] || [] ).map( ( p ) => p.id ).find( ( id ) => partNodes( doc, id ).some( ( n ) => n.contains( el ) ) ) || '';
	}
	function tap( el ) {
		const doc = stageDoc(), part = partOf( doc, el );
		if ( el.closest( '[data-lamtd-none]' ) ) {
			return;
		}
		if ( L.tab === 'layout' && ! L.thing ) {
			if ( part ) {
				L.part = part === L.part ? '' : part;
				panel();
				mark();
				$( '#pn .li.open' )?.scrollIntoView( { block: 'nearest' } );
			}
			return;
		}
		const own = D.sections.find( ( s ) => s.needs && el.closest( s.needs ) );
		L.inPart = part;
		if ( own ) {
			L.thing = '';
			L.tab = 'x-' + own.id;
			panel();
			mark();
			return;
		}
		const hit = Object.keys( THINGS ).find( ( k ) => el.closest( THINGS[ k ][ 1 ] ) ) || 'page';
		L.thing = hit;
		L.col = window.innerWidth > 760 && THINGS[ hit ][ 2 ][ 0 ] ? 'cur:c_' + THINGS[ hit ][ 2 ][ 0 ] : '';
		L.opt = '';
		panel();
		mark();
		$( '#pn .pb' ).scrollTop = 0;
	}
	/* Rings on the page: every one of the things being changed, or the chosen part with its handles */
	function mark() {
		const doc = stageDoc();
		if ( ! doc ) {
			return;
		}
		$$( '.lbs-ring', doc ).forEach( ( e ) => e.classList.remove( 'lbs-ring' ) );
		if ( L.thing && THINGS[ L.thing ] ) {
			$$( THINGS[ L.thing ][ 1 ], doc ).forEach( ( e ) => ! e.parentElement.closest( '.lbs-ring' ) && e.classList.add( 'lbs-ring' ) );
		}
		outline( doc );
	}
	function outline( doc ) {
		doc.getElementById( 'lbs-part' )?.remove();
		if ( L.tab !== 'layout' || L.thing || ! L.part ) {
			return;
		}
		const r = partNodes( doc, L.part ).map( ( n ) => n.getBoundingClientRect() ).filter( ( x ) => x.width && x.height ), list = pageParts().filter( ( x ) => isOn( x ) && ! ( x.pin && L.page === 'show' ) ).map( ( x ) => x.id ), i = list.indexOf( L.part ), p = pageParts().find( ( x ) => x.id === L.part );
		if ( ! r.length || ! p ) {
			return;
		}
		const y = doc.defaultView.scrollY, t = Math.min( ...r.map( ( x ) => x.top ) ) + y, b = Math.max( ...r.map( ( x ) => x.bottom ) ) + y, l = Math.min( ...r.map( ( x ) => x.left ) ), e = Math.max( ...r.map( ( x ) => x.right ) );
		const o = doc.createElement( 'div' );
		o.id = 'lbs-part';
		o.className = t < 70 ? 'low' : '';
		o.style.cssText = `left:${ Math.max( 2, l - 8 ) }px;top:${ Math.max( 2, t - 8 ) }px;width:${ Math.min( doc.documentElement.clientWidth - 4, e - l + 16 ) }px;height:${ b - t + 16 }px`;
		const name = h( p.label );
		o.innerHTML = `<div id="lbs-tool" role="group" aria-label="${ name }"><b>${ name }</b>${ p.pin && L.page === 'show' ? '' : `<button type="button" data-by="-1" ${ i > 0 ? '' : 'disabled' } aria-label="${ __( 'Move up', 'laminate-tour-dates' ) }">${ ico( 'down' ) }</button><button type="button" data-by="1" ${ i < list.length - 1 ? '' : 'disabled' } aria-label="${ __( 'Move down', 'laminate-tour-dates' ) }">${ ico( 'down' ) }</button>` }${ p.keep ? '' : `<button type="button" data-by="0">${ __( 'Hide', 'laminate-tour-dates' ) }</button>` }</div>`;
		doc.body.append( o );
	}
	function partTool( b ) {
		const by = +b.dataset.by, id = L.part;
		if ( by ) {
			nudge( 'sec', id, by, true );
		} else {
			turn( pageParts().find( ( p ) => p.id === id ), false );
			L.part = '';
		}
		changed();
	}
	/* Bring the chosen part into view */
	function showPart() {
		const doc = stageDoc(), e = doc && L.part && partNodes( doc, L.part ).find( ( n ) => n.offsetHeight );
		if ( e ) {
			const r = e.getBoundingClientRect(), H = doc.defaultView.innerHeight;
			if ( r.top < 60 || r.top > H - 120 ) {
				doc.defaultView.scrollBy( { top: r.top - 90, behavior: calm() ? 'auto' : 'smooth' } );
			}
		}
	}
	/* The tour page can use a saved style of its own: say so, or changes would seem to do nothing */
	function usesOwn( doc ) {
		const m = L.page === 'tour' && cur === 'main' && /(?:^|\s)lamtd-s-([^\s]+)/.exec( doc.querySelector( '.lamtd-list' )?.className || '' ), id = m ? 'style-' + m[ 1 ] : '';
		if ( id !== L.own && ( ! id || now[ id ] ) ) {
			L.own = id;
			panel();
		}
	}

	/* ---------- The panel ---------- */
	const TABS = () => [
		[ 'style', __( 'Style', 'laminate-tour-dates' ) ], [ 'layout', __( 'Layout', 'laminate-tour-dates' ) ], [ 'colours', __( 'Colours', 'laminate-tour-dates' ) ], [ 'type', __( 'Type', 'laminate-tour-dates' ) ],
		[ 'details', __( 'Details', 'laminate-tour-dates' ) ], [ 'hide', __( 'Show or hide', 'laminate-tour-dates' ) ],
		...D.sections.map( ( s ) => [ 'x-' + s.id, s.title ] )
	];
	const GROUPS = [
		[ 'buttons', __( 'Buttons', 'laminate-tour-dates' ), [ 'btn_shape', 'btn_size', 'btn_width', 'btn_fill', 'btn_line', 'btn_case', 'btn_weight', 'btn_hover' ] ],
		[ 'gradient', __( 'Gradient', 'laminate-tour-dates' ), [ 'grad_count', 'grad_angle', '#grad1', '#grad2', '#grad3', '#grad4' ] ],
		[ 'dates', __( 'Dates', 'laminate-tour-dates' ), [ 'date_fmt', 'date_sep', 'date_layout', 'date_dow', 'date_year', 'date_case', 'size_date' ] ],
		[ 'badges', __( 'Badges and boxes', 'laminate-tour-dates' ), [ 'soldout', 'badge_fill', 'left_line', 'left_anim', 'radius' ] ],
		[ 'notices', __( 'Notices', 'laminate-tour-dates' ), [ 'notice_look', 'size_notice', 'notice_write', 'lines_pct' ] ],
		[ 'sellers', __( 'Ticket sellers menu', 'laminate-tour-dates' ), [ 'tix_look', 'tix_phone', 'tix_hint', 'tix_logos', 'tix_head', 'tix_notes', 'tix_anim' ] ],
		[ 'festivals', __( 'Festivals', 'laminate-tour-dates' ), [ 'play_label', 'play_pos' ] ],
		[ 'showpage', __( 'Upcoming show pages', 'laminate-tour-dates' ), [ 'show_look', 'hero_h' ] ],
		[ 'photos', __( 'Photos after a show', 'laminate-tour-dates' ), [ 'gallery', 'sc_auto', 'sc_fx', 'sc_zoom', 'sc_crop', 'ig_look' ] ],
		[ 'merch', __( 'Merch', 'laminate-tour-dates' ), [ 'merch_buy', 'merch_cutout', 'merch_discount' ] ],
		[ 'movement', __( 'Movement', 'laminate-tour-dates' ), [ 'scroll_fade', 'arrive', 'play_in' ] ]
	];
	const NUMBERS = {
		size_venue: __( 'Venue name size', 'laminate-tour-dates' ), size_date: __( 'Date size', 'laminate-tour-dates' ), size_dtext: __( 'Date size', 'laminate-tour-dates' ), size_body: __( 'Text size', 'laminate-tour-dates' ),
		size_notice: __( 'Notice size', 'laminate-tour-dates' ), lines_pct: __( 'Lines on cancelled shows', 'laminate-tour-dates' ), grad_angle: __( 'Gradient angle', 'laminate-tour-dates' )
	};
	const TYPE = [ 'size_venue', 'size_body', 'head_weight', 'tracking', 'head_case' ];
	// Choices that aren't in the style options list: [ address, name, choices ].
	const EXTRA = {
		soldout: [ 'cur:soldout', __( 'Sold out shows as', 'laminate-tour-dates' ), [ [ 'stamp', __( 'Bold stamp', 'laminate-tour-dates' ) ], [ 'badge', __( 'Quiet badge', 'laminate-tour-dates' ) ] ] ],
		play_pos: [ 'cur:play_pos', __( 'Where the words go', 'laminate-tour-dates' ), [ [ 'before', __( 'Before the date', 'laminate-tour-dates' ) ], [ 'after', __( 'After the date', 'laminate-tour-dates' ) ] ] ],
		merch_discount: [ 'page:merch_discount', __( 'Show a discount as', 'laminate-tour-dates' ), [ [ 'percent', __( 'Percent off', 'laminate-tour-dates' ) ], [ 'amount', __( 'Amount saved', 'laminate-tour-dates' ) ], [ 'off', __( 'Old price crossed out', 'laminate-tour-dates' ) ] ] ]
	};
	const slug = ( id ) => id.replace( /\W/g, '-' );
	const colourName = ( k ) => {
		for ( const g of D.groups ) {
			const c = g[ 1 ].find( ( x ) => x[ 0 ] === k );
			if ( c ) {
				return c[ 1 ];
			}
		}
		return '';
	};
	/* Dates that are written out have a size of their own, as in LAMTD_Dates */
	const written = () => {
		const f = val( 'cur:s_date_fmt' ), l = val( 'cur:s_date_layout' );
		return l === 'line' || l === 'col' || ( l === 'auto' && ( f === 'custom' ? !! val( 'cur:s_date_custom' ).trim() : f !== 'std' ) );
	};
	const switchRow = ( on, act, v, label, o = {} ) => `<button type="button" class="sw ${ o.cls || '' }" role="switch" id="${ o.id || slug( act + '-' + v ) }" aria-checked="${ !! on }" data-a="${ act }" data-v="${ h( v ) }" ${ o.more || '' }>${ o.bare ? `<span class="sr">${ h( label ) }</span>` : `<span><b>${ h( label ) }</b></span>` }</button>`;
	const fold = ( k, title, body, sub = '' ) => `<details class="fold" data-fold="${ k }" ${ L.open[ k ] ? 'open' : '' }><summary><span><b>${ h( title ) }</b>${ sub ? `<small>${ h( sub ) }</small>` : '' }</span>${ ico( 'down' ) }</summary><div>${ body }</div></details>`;
	/* One colour. `follows` is the palette colour an empty one takes. */
	function colourRow( id, label, follows ) {
		const own = val( id ), k = follows || at( id )[ 1 ].slice( 2 ), c = hex6( own || palette( now[ cur ] )[ k ] || '#000000' ), open = L.col === id;
		return `<button type="button" class="col" data-a="lkcol" data-v="${ id }" data-k="${ k }" aria-expanded="${ open }" id="${ slug( 'col-' + id ) }"><i style="--c:${ c }"></i><span>${ h( label ) }</span><code>${ own ? c : __( 'From the style', 'laminate-tour-dates' ) }</code></button>${ open ? picker( id, c, !! own ) : '' }`;
	}
	const col = ( k ) => {
		const n = colourName( k );
		return n ? colourRow( 'cur:c_' + k, n ) : '';
	};
	const range = ( id, label, a, b, unit ) => {
		const v = +val( id ) || 0;
		return `<label class="f lkr"><b>${ h( label ) }</b><span class="rg"><input type="range" min="${ a }" max="${ b }" value="${ v }" data-i="lkrange" data-v="${ id }" data-s="${ unit }" style="--v:${ ( v - a ) / ( b - a ) * 100 }%"><output>${ v }${ unit }</output></span></label>`;
	};
	/* One choice: its name and what it is now; tap to see them all */
	const short = ( t ) => t.split( /: |, | \(/ )[ 0 ];
	function choice( id, label, list, extra = '' ) {
		const v = val( id ), open = L.opt === id;
		return `<button type="button" class="col opt" id="${ slug( 'opt-' + id ) }" data-a="lkopt" data-v="${ id }" aria-expanded="${ open }"><span>${ h( label ) }</span><code>${ h( short( ( list.find( ( c ) => c[ 0 ] === v ) || list[ 0 ] )[ 1 ] ) ) }</code>${ ico( 'down' ) }</button>${ open ? `<div class="opts">${ list.map( ( [ x, t ] ) => `<button type="button" class="mi" data-a="lkset" data-v="${ id }" data-s="${ h( x ) }" aria-pressed="${ x === v }"><span>${ h( t ) }</span>${ x === v ? ico( 'check' ) : '' }</button>` ).join( '' ) }${ extra }</div>` : '' }`;
	}
	const text = ( id, label, o = {} ) => `<label class="f lkt"><b>${ h( label ) }</b><input class="in" id="${ slug( 'tx-' + id ) }" data-i="lktext" data-v="${ id }" value="${ h( val( id ) ) }" placeholder="${ h( o.ph || '' ) }" maxlength="${ o.max || 60 }" autocomplete="off">${ o.hint ? `<small>${ h( o.hint ) }</small>` : '' }</label>`;
	function option( k ) {
		if ( k === 'grad' ) {
			return fold( 'grad', __( 'Gradient', 'laminate-tour-dates' ), GROUPS[ 1 ][ 2 ].map( option ).join( '' ) );
		}
		if ( k === 'head' || k === 'body' || k === 'btnf' ) {
			return fontFold( k === 'btnf' ? 'btn' : k );
		}
		if ( k[ 0 ] === '#' ) {
			const n = +k.slice( 5 ), many = +val( 'cur:s_grad_count' );
			return many === 2 ? ( n === 2 || n === 3 ? '' : col( k.slice( 1 ) ) ) : n > many ? '' : col( k.slice( 1 ) );
		}
		if ( ( k === 'date_sep' && ! val( 'cur:s_date_fmt' ).includes( '_num' ) ) || ( /^sc_/.test( k ) && val( 'cur:s_gallery' ) !== 'showcase' ) ) {
			return '';
		}
		if ( k === 'size_date' && written() ) {
			k = 'size_dtext';
		}
		if ( k === 'play_label' ) {
			return text( 'cur:play_label', __( 'On the day you play', 'laminate-tour-dates' ), { ph: __( 'We play', 'laminate-tour-dates' ), max: 40 } );
		}
		if ( D.ranges[ k ] ) {
			return range( 'cur:s_' + k, NUMBERS[ k ] || k, D.ranges[ k ][ 0 ], D.ranges[ k ][ 1 ], k === 'lines_pct' ? '%' : k === 'grad_angle' ? '°' : 'px' );
		}
		if ( EXTRA[ k ] ) {
			return has( EXTRA[ k ][ 0 ] ) ? choice( ...EXTRA[ k ] ) : '';
		}
		if ( ! D.options[ k ] ) {
			return '';
		}
		return choice( 'cur:s_' + k, D.options[ k ][ 0 ], D.options[ k ][ 1 ], k === 'date_fmt' && val( 'cur:s_date_fmt' ) === 'custom' ? text( 'cur:s_date_custom', __( 'Your format', 'laminate-tour-dates' ), { ph: 'j M y', max: 30, hint: __( 'j day, S st/nd/th, M or F month, y or Y year, D or l weekday', 'laminate-tour-dates' ) } ) : '' );
	}
	/* Fields that add-ons describe, the same ones the Customize panel shows */
	function field( f ) {
		const id = ( f.scope || 'cur' ) + ':' + f.key;
		if ( ! has( id ) && f.type !== 'colour' ) {
			return '';
		}
		return f.type === 'colour' ? colourRow( id, f.label, f.follows ) : f.type === 'range' ? range( id, f.label, f.min, f.max, f.unit || '' ) : f.type === 'choice' || f.type === 'radio' ? choice( id, f.label, f.choices ) : f.type === 'text' ? text( id, f.label, { ph: f.placeholder, max: f.max, hint: f.hint } ) : f.type === 'switch' ? switchRow( val( id ) !== '0', 'lkflip', id, f.label ) : '';
	}

	/* Fonts */
	const fontNames = { head: __( 'Headline font', 'laminate-tour-dates' ), body: __( 'Text font', 'laminate-tour-dates' ), btn: __( 'Button font', 'laminate-tour-dates' ) };
	function fontFold( k ) {
		const id = 'cur:font_' + k, v = val( id ), off = v && ! google() && ! val( 'cur:file_' + k ) && isGoogle( v );
		return fold( 'font-' + k, fontNames[ k ], `<div class="f lkt"><label class="nm"><b>${ __( 'Font name', 'laminate-tour-dates' ) }</b><input class="in" id="font-${ k }" data-font="${ k }" value="${ h( v ) }" placeholder="${ k === 'btn' ? __( 'Same as text', 'laminate-tour-dates' ) : __( 'My theme’s font', 'laminate-tour-dates' ) }" spellcheck="false" autocomplete="off"></label></div>
			${ off ? `<div class="ask top"><p>${ /* translators: %s: font name */ h( sprintf( __( '%s comes from Google, and Google fonts are off. How should fans get it?', 'laminate-tour-dates' ), v ) ) }</p><div><button type="button" class="btn go" data-a="lkset" data-v="main:google_fonts" data-s="2">${ __( 'Keep a copy on my site', 'laminate-tour-dates' ) }</button><button type="button" class="btn" data-a="lkset" data-v="main:google_fonts" data-s="1">${ __( 'Load it from Google', 'laminate-tour-dates' ) }</button></div></div>` : '' }
			<div class="chips"><button type="button" class="btn" data-a="lkfont" data-v="${ k }">${ __( 'Use your own font file', 'laminate-tour-dates' ) }</button>${ v ? `<button type="button" class="btn" data-a="lkfontoff" data-v="${ k }">${ k === 'btn' ? __( 'Same as text', 'laminate-tour-dates' ) : __( 'My theme’s font', 'laminate-tour-dates' ) }</button>` : '' }</div>`, v || ( k === 'btn' ? __( 'Same as text', 'laminate-tour-dates' ) : __( 'My theme’s font', 'laminate-tour-dates' ) ) );
	}
	function pickFont( k, name, file ) {
		put( 'cur:file_' + k, file || ( name && name === saved[ cur ][ 'font_' + k ] ? saved[ cur ][ 'file_' + k ] || '' : '' ) );
		put( 'cur:font_' + k, name );
		L.open[ 'font-' + k ] = true;
		changed();
	}
	function wireFonts() {
		$$( '#pn [data-font]' ).forEach( ( inp ) => {
			window.LaminateFontPicker?.attach( inp, fonts, { labels: { results: __( 'Google fonts', 'laminate-tour-dates' ), none: __( 'No Google font matches. You can still use this name for a theme or uploaded font.', 'laminate-tour-dates' ) } } );
			inp.addEventListener( 'change', () => {
				const name = inp.value.replace( /[^A-Za-z0-9 -]/g, '' ).trim();
				if ( name !== val( 'cur:font_' + inp.dataset.font ) ) {
					pickFont( inp.dataset.font, name );
				}
			} );
		} );
	}
	A.lkfontoff = ( el ) => pickFont( el.dataset.v, '' );
	A.lkfont = ( el ) => {
		const m = window.wp.media( { title: __( 'Choose a font file (.woff2, .woff, .ttf or .otf)', 'laminate-tour-dates' ), multiple: false } );
		m.on( 'select', () => {
			const a = m.state().get( 'selection' ).first().toJSON();
			if ( ! /\.(woff2?|ttf|otf)(\?.*)?$/i.test( a.url ) ) {
				toast( __( 'That file isn’t a font. Use a .woff2, .woff, .ttf or .otf file.', 'laminate-tour-dates' ) );
				return;
			}
			pickFont( el.dataset.v, String( a.title || a.filename ).replace( /\.\w+$/, '' ).replace( /[-_]+/g, ' ' ).replace( /[^A-Za-z0-9 ]/g, '' ).trim() || 'My font', a.url );
		} );
		m.open();
	};

	/* Colour picker */
	const toHsv = ( x ) => {
		const [ r, g, b ] = [ 1, 3, 5 ].map( ( i ) => parseInt( x.slice( i, i + 2 ), 16 ) / 255 ), mx = Math.max( r, g, b ), d = mx - Math.min( r, g, b );
		const H = ! d ? 0 : mx === r ? ( g - b ) / d % 6 : mx === g ? ( b - r ) / d + 2 : ( r - g ) / d + 4;
		return [ ( H * 60 + 360 ) % 360, mx ? d / mx : 0, mx ];
	};
	const toHex = ( [ H, s, v ] ) => '#' + [ 5, 3, 1 ].map( ( n ) => {
		const k = ( n + H / 60 ) % 6;
		return Math.round( 255 * ( v - v * s * Math.max( 0, Math.min( k, 4 - k, 1 ) ) ) ).toString( 16 ).padStart( 2, '0' );
	} ).join( '' ).toUpperCase();
	function picker( id, c, own ) {
		const v = L.hsv = toHsv( c ), p = palette( now[ cur ] ), sws = [ ...new Set( [ p.bg, p.text, p.accent, p.accent2, p.grad1, p.grad2, p.grad3, p.grad4, '#FFFFFF', '#000000' ].map( hex6 ) ) ];
		return `<div class="cp"><div class="sv" id="sv" tabindex="0" role="slider" aria-label="${ __( 'Shade. The arrow keys change it', 'laminate-tour-dates' ) }" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${ Math.round( v[ 2 ] * 100 ) }" aria-valuetext="${ c }" style="--h:${ v[ 0 ] };--c:${ c }"><b style="left:${ v[ 1 ] * 100 }%;top:${ ( 1 - v[ 2 ] ) * 100 }%"></b></div><input type="range" class="hue" min="0" max="359" value="${ Math.round( v[ 0 ] ) }" data-i="lkhue" aria-label="${ __( 'Colour', 'laminate-tour-dates' ) }"><div class="hx"><label class="nm"><b>${ __( 'Colour code', 'laminate-tour-dates' ) }</b><input class="in" id="hx" data-i="lkhex" value="${ c }" maxlength="7" spellcheck="false" autocapitalize="characters" autocomplete="off"></label>${ own ? `<button type="button" class="btn" data-a="lkcolreset">${ __( 'Reset', 'laminate-tour-dates' ) }</button>` : '' }</div><div class="sws">${ sws.map( ( s ) => `<button type="button" data-a="lkswatch" data-v="${ s }" style="--c:${ s }" aria-label="${ s }"></button>` ).join( '' ) }</div></div>`;
	}
	function paint( typing ) {
		const c = toHex( L.hsv ), sv = $( '#sv' ), row = document.getElementById( slug( 'col-' + L.col ) );
		put( L.col, c );
		sv.style.setProperty( '--h', L.hsv[ 0 ] );
		sv.style.setProperty( '--c', c );
		sv.firstChild.style.cssText = `left:${ L.hsv[ 1 ] * 100 }%;top:${ ( 1 - L.hsv[ 2 ] ) * 100 }%`;
		sv.setAttribute( 'aria-valuetext', c );
		sv.setAttribute( 'aria-valuenow', Math.round( L.hsv[ 2 ] * 100 ) );
		if ( ! typing ) {
			$( '#hx' ).value = c;
		}
		$( 'i', row ).style.setProperty( '--c', c );
		$( 'code', row ).textContent = c;
		drawn();
	}
	A.lkcol = ( el ) => {
		L.col = L.col === el.dataset.v ? '' : el.dataset.v;
		panel();
	};
	A.lkswatch = ( el ) => {
		put( L.col, el.dataset.v );
		changed();
	};
	A.lkcolreset = () => {
		put( L.col, '' );
		changed();
	};
	I.lkhue = ( el ) => {
		L.hsv[ 0 ] = +el.value;
		paint();
	};
	I.lkhex = ( el ) => {
		const v = el.value.trim().replace( /^#?/, '#' );
		if ( /^#[\da-f]{6}$/i.test( v ) ) {
			L.hsv = toHsv( v );
			$( '#pn .hue' ).value = L.hsv[ 0 ];
			paint( true );
		}
	};
	document.addEventListener( 'pointerdown', ( e ) => {
		const sv = e.target.closest?.( '#sv' );
		if ( ! sv ) {
			return;
		}
		const mv = ( ev ) => {
			const r = sv.getBoundingClientRect();
			L.hsv[ 1 ] = Math.min( 1, Math.max( 0, ( ev.clientX - r.left ) / r.width ) );
			L.hsv[ 2 ] = 1 - Math.min( 1, Math.max( 0, ( ev.clientY - r.top ) / r.height ) );
			paint();
		};
		sv.setPointerCapture( e.pointerId );
		mv( e );
		sv.onpointermove = mv;
		sv.onpointerup = sv.onpointercancel = () => {
			sv.onpointermove = null;
		};
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const step = { ArrowLeft: [ 1, -0.02 ], ArrowRight: [ 1, 0.02 ], ArrowUp: [ 2, 0.02 ], ArrowDown: [ 2, -0.02 ] }[ e.key ];
		if ( step && e.target.id === 'sv' ) {
			e.preventDefault();
			L.hsv[ step[ 0 ] ] = Math.min( 1, Math.max( 0, L.hsv[ step[ 0 ] ] + step[ 1 ] ) );
			paint();
		}
	} );

	/* Style */
	const swatch = ( v ) => {
		const p = palette( v );
		return `<i style="--c:${ h( p.bg ) };--d:${ h( p.accent ) }"></i>`;
	};
	const styleIds = () => Object.keys( now ).filter( ( s ) => s.startsWith( 'style-' ) );
	function stylePanel() {
		const own = styleIds();
		return `${ L.own ? `<div class="ask top"><p>${ /* translators: %s: name of a saved style */ h( sprintf( __( 'Your tour page has a look of its own, “%s”. Changes to your main look won’t show there.', 'laminate-tour-dates' ), D.scopes[ L.own ].label ) ) }</p><div><button type="button" class="btn go" data-a="lkedit" data-v="${ L.own }">${ __( 'Change that one', 'laminate-tour-dates' ) }</button></div></div>` : '' }
			<div class="pres" role="group" aria-label="${ __( 'Styles', 'laminate-tour-dates' ) }">${ Object.entries( D.presets ).map( ( [ k, p ] ) => `<button type="button" data-a="lkpreset" data-v="${ k }" aria-pressed="${ now[ cur ].preset === k }" style="background:${ h( p.pal.bg ) };color:${ h( p.pal.text ) }">${ h( p.label ) }<i style="background:${ h( p.grad ) }"></i></button>` ).join( '' ) }</div>
			<p class="help">${ __( 'A style changes your colours. Your fonts, dates and buttons stay as they are.', 'laminate-tour-dates' ) }</p>
			<h2>${ __( 'Your saved styles', 'laminate-tour-dates' ) }</h2>${ own.map( ( s ) => `<div class="own">${ swatch( now[ s ] ) }<b>${ h( D.scopes[ s ].label ) }</b><button type="button" class="btn" data-a="lkuse" data-v="${ s }">${ __( 'Use', 'laminate-tour-dates' ) }</button><button type="button" class="ic" id="${ slug( 'own-' + s ) }" data-a="lkownmore" data-v="${ s }" aria-label="${ /* translators: %s: name of a saved style */ h( sprintf( __( 'More for %s', 'laminate-tour-dates' ), D.scopes[ s ].label ) ) }">${ ico( 'dots' ) }</button></div>` ).join( '' ) }
			<form data-f="lkkeep" class="lkadd"><label class="nm"><b>${ __( 'Name for this look', 'laminate-tour-dates' ) }</b><input class="in" id="ownn" maxlength="40" autocomplete="off"></label><button class="btn go">${ __( 'Keep it', 'laminate-tour-dates' ) }</button></form>`;
	}
	const wearLook = ( from, to ) => {
		Object.keys( now[ to ] ).forEach( ( k ) => k.startsWith( 'c_' ) && delete now[ to ][ k ] );
		Object.assign( now[ to ], from );
	};
	A.lkpreset = ( el ) => {
		wearLook( { preset: el.dataset.v }, cur );
		changed();
	};
	A.lkuse = ( el ) => {
		cur = 'main';
		wearLook( clone( now[ el.dataset.v ] ), 'main' );
		changed();
		toast( __( 'On the page now. Tap Save to keep it.', 'laminate-tour-dates' ) );
	};
	A.lkedit = ( el ) => {
		unpop( true );
		cur = el.dataset.v;
		L.own = '';
		changed();
	};
	A.lkownmore = ( el ) => {
		const s = el.dataset.v;
		pop( el, item( 'lkedit', s, 'edit', __( 'Change this style', 'laminate-tour-dates' ) ) + item( 'lkrename', s, 'select', __( 'Rename it', 'laminate-tour-dates' ) ) + '<hr>' + item( 'lkdrop', s, 'bin', __( 'Delete it', 'laminate-tour-dates' ) ), { label: D.scopes[ s ].label } );
	};
	A.lkrename = ( el ) => {
		const s = el.dataset.v, by = document.getElementById( slug( 'own-' + s ) );
		pop( by, `<h2>${ __( 'Rename this style', 'laminate-tour-dates' ) }</h2><form data-f="lkrename" data-v="${ h( s ) }" class="lkadd"><label class="nm"><b>${ __( 'Name', 'laminate-tour-dates' ) }</b><input class="in" id="rn" value="${ h( D.scopes[ s ].label ) }" maxlength="40"></label><button class="btn go">${ __( 'Save', 'laminate-tour-dates' ) }</button></form>`, { label: __( 'Rename this style', 'laminate-tour-dates' ), focus: '#rn' } );
	};
	const styleDo = ( data, say ) => post( 'style', data ).then( ( r ) => {
		fresh( r );
		draw();
		toast( say );
		return r;
	}, ( e ) => toast( e?.message || failWords() ) );
	F.lkrename = ( f ) => {
		unpop( true );
		styleDo( { do: 'rename', id: f.dataset.v.slice( 6 ), name: $( '#rn', f ).value }, __( 'Renamed', 'laminate-tour-dates' ) );
	};
	A.lkdrop = ( el ) => {
		const s = el.dataset.v, by = document.getElementById( slug( 'own-' + s ) );
		pop( by, `<h2>${ /* translators: %s: name of a saved style */ h( sprintf( __( 'Delete “%s”?', 'laminate-tour-dates' ), D.scopes[ s ].label ) ) }</h2><p class="quiet">${ __( 'Lists that use it will show your main look.', 'laminate-tour-dates' ) }</p><div class="end start"><button type="button" class="btn bad" data-a="lkdropyes" data-v="${ h( s ) }">${ __( 'Delete it', 'laminate-tour-dates' ) }</button><button type="button" class="btn" data-a="unpop">${ __( 'Keep it', 'laminate-tour-dates' ) }</button></div>`, { label: __( 'Delete this style', 'laminate-tour-dates' ) } );
	};
	A.lkdropyes = ( el ) => {
		unpop( true );
		cur = cur === el.dataset.v ? 'main' : cur;
		styleDo( { do: 'delete', id: el.dataset.v.slice( 6 ) }, __( 'Style deleted', 'laminate-tour-dates' ) );
	};
	F.lkkeep = () => {
		const name = $( '#ownn' ).value.trim();
		styleDo( { do: 'keep', name, look: differences( saved.main, now[ cur ] ) }, name ? /* translators: %s: name of a saved style */ sprintf( __( '%s is kept', 'laminate-tour-dates' ), name ) : __( 'Kept', 'laminate-tour-dates' ) );
	};

	/* Layout */
	const pageParts = () => {
		const all = D.pages[ L.page ] || [], o = String( val( 'page:o_' + L.page ) ).split( ',' );
		return [ ...o.map( ( id ) => all.find( ( p ) => p.id === id ) ).filter( Boolean ), ...all.filter( ( p ) => ! o.includes( p.id ) ) ];
	};
	const switchesOf = ( p ) => ( p.on || [] ).map( ( k ) => k.replace( '.', ':' ) ).filter( has );
	const isOn = ( p ) => switchesOf( p ).every( ( k ) => val( k ) !== '0' );
	function turn( p, on ) {
		const k = switchesOf( p );
		( on ? k : k.slice( 0, 1 ) ).forEach( ( id ) => put( id, on ? '1' : '0' ) );
	}
	const menuOf = ( which ) => {
		const all = which === 'tours' ? D.tours : D.filters, o = String( val( 'page:o_' + which ) ).split( ',' );
		return [ ...o.map( ( k ) => all.find( ( x ) => x[ 0 ] === k ) ).filter( Boolean ), ...all.filter( ( x ) => ! o.includes( x[ 0 ] ) ) ];
	};
	const idsOf = ( kind ) => kind === 'sec' ? pageParts().map( ( p ) => p.id ) : menuOf( kind ).map( ( x ) => x[ 0 ] );
	const setOrder = ( kind, ids ) => put( 'page:o_' + ( kind === 'sec' ? L.page : kind ), ids.join( ',' ) );
	/* Move one step; `visible` steps over parts that are hidden */
	function nudge( kind, id, by, visible ) {
		const a = idsOf( kind ), i = a.indexOf( id ), parts = visible && pageParts();
		let j = i + by;
		const pinned = ( k ) => kind === 'sec' && L.page === 'show' && pageParts()[ k ]?.pin;
		while ( ( visible && parts[ j ] && ! isOn( parts[ j ] ) ) || pinned( j ) ) {
			j += by;
		}
		if ( ! a[ j ] ) {
			return false;
		}
		a.splice( j, 0, a.splice( i, 1 )[ 0 ] );
		setOrder( kind, a );
		return true;
	}
	const dots = `<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">${ [ 6, 12, 18 ].map( ( y ) => `<circle cx="9" cy="${ y }" r="1.7"/><circle cx="15" cy="${ y }" r="1.7"/>` ).join( '' ) }</svg>`;
	const elementName = ( k ) => ( D.elements.find( ( e ) => e[ 0 ] === k ) || [] )[ 2 ] || '';
	const bits = ( ks ) => [ ...new Set( ks ) ].filter( ( k ) => has( 'parts:' + k ) ).map( ( k ) => switchRow( val( 'parts:' + k ) !== '0', 'lkflip', 'parts:' + k, elementName( k ) ) ).join( '' );
	function line( kind, id, name, on, o ) {
		return `<li class="li ${ on ? '' : 'off' } ${ o.open ? 'open' : '' }" data-id="${ h( id ) }"><div class="lr ${ o.fixed ? 'fixed' : '' }">${ o.fixed ? '' : `<button type="button" class="grip" data-grip="${ kind }" data-v="${ h( id ) }" id="${ slug( `gr-${ kind }-${ id }` ) }" aria-label="${ /* translators: %s: part of the page */ h( sprintf( __( 'Move %s. Use the up and down arrow keys', 'laminate-tour-dates' ), name ) ) }">${ dots }</button>` }${ o.mid }${ switchRow( on, o.act, id, /* translators: %s: part of the page */ sprintf( __( 'Show %s', 'laminate-tour-dates' ), name ), { bare: true, cls: 'mini', id: slug( `on-${ kind }-${ id }` ), more: `data-s="${ kind }" ${ o.keep ? 'disabled' : '' }` } ) }</div>${ o.open ? `<div class="lin">${ o.inside() }</div>` : '' }</li>`;
	}
	const menuList = ( which ) => `<ul class="lay" data-list="${ which }">${ menuOf( which ).map( ( [ k, n, c ] ) => line( which, k, val( `page:${ which }_n_${ k }` ) || n, val( `page:${ which }_on_${ k }` ) !== '0', { act: 'lkmenu', keep: k === 'all', mid: `${ c && c[ 0 ] === '#' ? `<i class="dot" style="--c:${ h( c ) }"></i>` : '' }<label class="nm"><b>${ h( n ) }</b><input class="in" data-i="lkname" data-v="page:${ which }_n_${ h( k ) }" value="${ h( val( `page:${ which }_n_${ k }` ) ) }" placeholder="${ __( 'New name', 'laminate-tour-dates' ) }" maxlength="40" autocomplete="off"></label>` } ) ).join( '' ) }</ul>`;
	function layoutPanel() {
		const list = pageParts();
		const inside = ( p ) => () => `${ p.name ? text( 'page:n_' + p.id, p.id === 'prompt' ? __( 'What it says', 'laminate-tour-dates' ) : __( 'Heading', 'laminate-tour-dates' ), { ph: p.name, max: p.max || 60 } ) : '' }${ L.page === 'tour' && ( p.id === 'tours' || p.id === 'filters' ) ? menuList( p.id ) : '' }${ ( p.fields || [] ).map( field ).join( '' ) }${ bits( p.bits || [] ) }${ p.pin && L.page === 'show' ? '' : `<div class="chips lkmv"><button type="button" class="btn" data-a="lkmove" data-v="${ p.id }" data-s="-1">${ __( 'Move up', 'laminate-tour-dates' ) }</button><button type="button" class="btn" data-a="lkmove" data-v="${ p.id }" data-s="1">${ __( 'Move down', 'laminate-tour-dates' ) }</button></div>` }`;
		const row = ( p, fixed ) => line( 'sec', p.id, p.label, isOn( p ), { act: 'lkpart', keep: p.keep, fixed, open: L.part === p.id, inside: inside( p ), mid: `<button type="button" class="lname" id="${ slug( 'nm-' + p.id ) }" data-a="lkpartopen" data-v="${ p.id }" aria-expanded="${ L.part === p.id }">${ h( p.label ) }${ ico( 'down' ) }</button>` } );
		// On an upcoming show some parts stay under the heading: they can be hidden, but not moved.
		const pins = L.page === 'show' ? list.filter( ( p ) => p.pin ) : [];
		return `<div class="seg full pgp" role="group" aria-label="${ __( 'Which page', 'laminate-tour-dates' ) }">${ pageButtons() }</div>${ L.page === 'show' ? option( 'show_look' ) + option( 'hero_h' ) : '' }<p class="help">${ __( 'Drag to move. Tap a name for more.', 'laminate-tour-dates' ) }</p>${ L.page === 'tour' ? '' : `<div class="lfix"><b>${ __( 'Heading', 'laminate-tour-dates' ) }</b><span>${ __( 'Always first', 'laminate-tour-dates' ) }</span></div>` }${ pins.length ? `<ul class="lay pins">${ pins.map( ( p ) => row( p, true ) ).join( '' ) }</ul>` : '' }
			<ul class="lay" data-list="sec">${ list.filter( ( p ) => ! pins.includes( p ) ).map( ( p ) => row( p ) ).join( '' ) }</ul>
			${ L.page === 'tour' ? '' : `<h2>${ __( 'In the heading', 'laminate-tour-dates' ) }</h2>${ bits( [ ...( L.page === 'show' ? [ 'show_photo', 'show_venue' ] : [] ), 'crumbs', 'show_notice', 'show_kicker', 'show_place', 'show_times', 'show_days' ] ) }` }<button type="button" class="btn lkback" data-a="lkfresh">${ __( 'Put it all back', 'laminate-tour-dates' ) }</button>`;
	}
	A.lkpartopen = ( el ) => {
		L.part = L.part === el.dataset.v ? '' : el.dataset.v;
		panel();
		mark();
		showPart();
	};
	A.lkmove = ( el ) => {
		const { v, s } = el.dataset;
		nudge( 'sec', v, +s, true );
		changed();
		( $( `#pn [data-a=lkmove][data-v="${ v }"][data-s="${ s }"]` ) || $( '#pn .lname[aria-expanded=true]' ) )?.focus( { preventScroll: true } );
	};
	A.lkpart = ( el ) => {
		const p = pageParts().find( ( x ) => x.id === el.dataset.v ), on = ! isOn( p );
		turn( p, on );
		L.part = on ? p.id : L.part === p.id ? '' : L.part;
		changed();
	};
	A.lkmenu = ( el ) => {
		const id = `page:${ el.dataset.s }_on_${ el.dataset.v }`;
		put( id, val( id ) === '0' ? '1' : '0' );
		changed();
	};
	A.lkflip = ( el ) => {
		put( el.dataset.v, val( el.dataset.v ) === '0' ? '1' : '0' );
		changed();
	};
	A.lkfresh = () => {
		Object.entries( D.fresh ).forEach( ( [ s, v ] ) => Object.assign( now[ s ], clone( v ) ) );
		L.part = '';
		changed();
		toast( __( 'Back to how it came. Nothing is saved until you tap Save.', 'laminate-tour-dates' ) );
	};
	A.lkto = ( el ) => {
		L.part = el.dataset.v;
		L.thing = '';
		L.tab = 'layout';
		panel();
		mark();
		showPart();
	};
	/* Drag by the handle: the list opens up under your finger */
	document.addEventListener( 'pointerdown', ( e ) => {
		const g = e.target.closest?.( '#pn .grip' );
		if ( ! g || e.button ) {
			return;
		}
		e.preventDefault();
		g.focus( { preventScroll: true } );
		const li = g.closest( '.li' ), ul = li.parentNode, box = $( '#pn .pb' ), kind = g.dataset.grip;
		let moved = false, y = e.clientY, raf = 0;
		li.classList.add( 'drag' );
		const tick = () => {
			const r = box.getBoundingClientRect(), others = [ ...ul.children ].filter( ( x ) => x !== li );
			box.scrollTop += y < r.top + 50 ? -7 : y > r.bottom - 50 ? 7 : 0;
			const to = others.find( ( x ) => {
				const q = x.firstElementChild.getBoundingClientRect();
				return y < q.top + q.height / 2;
			} ) || null;
			if ( to !== li.nextElementSibling ) {
				ul.insertBefore( li, to );
				moved = true;
			}
			raf = requestAnimationFrame( tick );
		};
		raf = requestAnimationFrame( tick );
		const mv = ( ev ) => {
			y = ev.clientY;
		};
		const up = () => {
			cancelAnimationFrame( raf );
			window.removeEventListener( 'pointermove', mv );
			window.removeEventListener( 'pointerup', up );
			window.removeEventListener( 'pointercancel', up );
			li.classList.remove( 'drag' );
			if ( moved ) {
				setOrder( kind, [ ...( kind === 'sec' ? $$( '#pn .pins > li' ) : [] ), ...ul.children ].map( ( x ) => x.dataset.id ) );
				changed();
				document.getElementById( g.id )?.focus( { preventScroll: true } );
			}
		};
		window.addEventListener( 'pointermove', mv );
		window.addEventListener( 'pointerup', up );
		window.addEventListener( 'pointercancel', up );
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const g = e.target.closest?.( '#pn .grip' );
		if ( g && /^Arrow(Up|Down)$/.test( e.key ) ) {
			e.preventDefault();
			if ( nudge( g.dataset.grip, g.dataset.v, e.key === 'ArrowUp' ? -1 : 1 ) ) {
				changed();
				document.getElementById( g.id )?.focus();
			}
		}
	} );

	/* Show or hide: every switch there is */
	const folded = ( s ) => s.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
	function hideList() {
		const q = folded( L.find.trim() ), groups = {};
		D.elements.filter( ( e ) => ! q || folded( e[ 1 ] + ' ' + e[ 2 ] ).includes( q ) ).forEach( ( e ) => {
			( groups[ e[ 1 ] ] = groups[ e[ 1 ] ] || [] ).push( e[ 0 ] );
		} );
		return Object.entries( groups ).map( ( [ g, ks ] ) => `<h2>${ h( g ) }</h2>${ bits( ks ) }` ).join( '' ) || `<p class="quiet lknone">${ __( 'Nothing by that name.', 'laminate-tour-dates' ) }</p>`;
	}
	I.lkfind = ( el ) => {
		L.find = el.value;
		$( '#hl' ).innerHTML = hideList();
	};

	/* Everything about the thing that was tapped */
	function thingPanel() {
		const t = THINGS[ L.thing ], p = L.inPart && ( D.pages[ L.page ] || [] ).find( ( x ) => x.id === L.inPart ), sw = t[ 4 ].filter( ( k ) => ! /^(row|show)_/.test( k ) || ( L.page === 'tour' ) === /^row_/.test( k ) );
		return `<div class="thing"><button type="button" class="ic" data-a="lkthing" data-v="" aria-label="${ __( 'Back to everything', 'laminate-tour-dates' ) }">${ ico( 'left' ) }</button><h2 tabindex="-1">${ t[ 0 ] }</h2></div>${ t[ 2 ].map( col ).join( '' ) }${ t[ 3 ].map( option ).join( '' ) }${ sw.length ? `<hr>${ bits( sw ) }` : '' }${ p ? `<button type="button" class="btn lkback" data-a="lkto" data-v="${ p.id }">${ /* translators: %s: part of the page */ h( sprintf( p.keep ? __( 'Move “%s”', 'laminate-tour-dates' ) : __( 'Move or hide “%s”', 'laminate-tour-dates' ), p.label ) ) }</button>` : '' }`;
	}
	A.lkthing = ( el ) => {
		L.thing = el.dataset.v;
		L.col = '';
		panel();
		mark();
		$( '#pn .tabs [aria-pressed=true]' )?.focus( { preventScroll: true } );
	};

	const pageButtons = () => Object.entries( PAGES ).map( ( [ k, n ] ) => `<button type="button" data-a="lkpage" data-v="${ k }" aria-pressed="${ L.page === k }">${ n }</button>` ).join( '' );
	function panel() {
		const pn = $( '#pn' ), key = L.thing || L.tab, y = $( '.pb', pn )?.scrollTop || 0, held = document.activeElement?.id;
		if ( ! pn ) {
			return;
		}
		if ( ! TABS().some( ( t ) => t[ 0 ] === L.tab ) ) {
			L.tab = 'style';
		}
		const x = D.sections.find( ( s ) => 'x-' + s.id === L.tab );
		const gone = x && ! L.thing && L.page === 'tour' && x.needs && $( '.lamtd', stageDoc() || document.createElement( 'i' ) ) && ! $( x.needs, stageDoc() );
		const body = ( gone ? `<div class="say"><p>${ h( x.missing || __( 'This isn’t on your tour page. Switch it on in Layout.', 'laminate-tour-dates' ) ) }</p></div>` : '' ) + ( L.thing ? thingPanel() : {
			style: stylePanel,
			layout: layoutPanel,
			colours: () => D.groups.map( ( [ g, c ], i ) => fold( 'col-' + i, g, c.map( ( k ) => col( k[ 0 ] ) ).join( '' ) ) ).join( '' ) + option( 'grad' ),
			type: () => TYPE.map( option ).join( '' ) + FONT.map( fontFold ).join( '' ),
			details: () => {
				const known = [ ...TYPE, ...GROUPS.flatMap( ( g ) => g[ 2 ] ) ], other = Object.keys( D.options ).filter( ( k ) => ! known.includes( k ) );
				return [ ...GROUPS, ...( other.length ? [ [ 'other', __( 'More', 'laminate-tour-dates' ), other ] ] : [] ) ].map( ( [ k, t, ks ] ) => fold( 'd-' + k, t, ks.map( option ).join( '' ) ) ).join( '' );
			},
			hide: () => `<label class="lab" for="hq">${ __( 'Find a switch', 'laminate-tour-dates' ) }</label><input class="in" id="hq" data-i="lkfind" value="${ h( L.find ) }" placeholder="${ __( 'Find something to hide', 'laminate-tour-dates' ) }" autocomplete="off"><div id="hl">${ hideList() }</div>`
		}[ L.tab ]?.() ?? ( ( x.groups || [] ).map( ( g, i ) => fold( `${ L.tab }-${ i }`, g.title, g.fields.map( field ).join( '' ) ) ).join( '' ) + ( x.fields || [] ).map( field ).join( '' ) ) );
		const links = L.tab.startsWith( 'x-' ) || L.tab === 'style' ? D.links.map( ( l ) => `<a class="btn" href="${ h( l[ 1 ] ) }">${ h( l[ 0 ] ) }</a>` ).join( '' ) : '';
		pn.innerHTML = `${ cur === 'main' ? '' : `<div class="lkcur"><span>${ /* translators: %s: name of a saved style */ h( sprintf( __( 'Changing “%s”', 'laminate-tour-dates' ), D.scopes[ cur ].label ) ) }</span><button type="button" class="btn" data-a="lkedit" data-v="main">${ __( 'Back to my main look', 'laminate-tour-dates' ) }</button></div>` }${ L.thing ? '' : `<div class="tabs" role="group" aria-label="${ __( 'What to change', 'laminate-tour-dates' ) }">${ TABS().map( ( [ k, t ] ) => `<button type="button" data-a="lktab" data-v="${ k }" aria-pressed="${ L.tab === k }">${ h( t ) }</button>` ).join( '' ) }</div>` }<div class="pb">${ body }${ links && ! L.thing ? `<h2>${ __( 'More', 'laminate-tour-dates' ) }</h2><div class="chips">${ links }</div>` : '' }</div>`;
		$( '.pb', pn ).scrollTop = pn.dataset.k === key ? y : 0;
		pn.dataset.k = key;
		$( '.tabs [aria-pressed=true]', pn )?.scrollIntoView( { inline: 'nearest', block: 'nearest' } );
		wireFonts();
		if ( held && held !== 'lbs-main' ) {
			document.getElementById( held )?.focus( { preventScroll: true } );
		}
		foot();
	}
	function foot() {
		const d = $( '#lkdirty' ), on = dirty();
		if ( d ) {
			d.className = on ? 'dirty' : '';
			d.textContent = on ? __( 'Not saved', 'laminate-tour-dates' ) : __( 'Saved', 'laminate-tour-dates' );
			$( '[data-a=lksave]' ).disabled = $( '[data-a=lkcancel]' ).disabled = ! on;
			$( '#pgs' ).innerHTML = pageButtons();
		}
	}
	/* After a change: the page now, or in a moment; `changed` draws the panel too */
	function drawn() {
		style( stageDoc() );
		redraw();
		foot();
	}
	function changed() {
		panel();
		drawn();
		mark();
	}
	document.addEventListener( 'toggle', ( e ) => {
		const k = e.target.closest?.( '#pn' ) && e.target.dataset?.fold;
		if ( k ) {
			L.open[ k ] = e.target.open;
		}
	}, true );
	A.lktab = ( el ) => {
		L.tab = el.dataset.v;
		L.thing = L.col = L.opt = '';
		const own = D.sections.find( ( s ) => 'x-' + s.id === L.tab && s.needs );
		if ( own && L.page !== 'tour' ) {
			// What an add-on brings is on the tour page.
			L.page = 'tour';
			L.part = '';
			redraw( true );
		}
		panel();
		mark();
		if ( own ) {
			$( own.needs, stageDoc() )?.scrollIntoView( { block: 'start', behavior: calm() ? 'auto' : 'smooth' } );
		}
	};
	A.lkpage = ( el ) => {
		L.page = el.dataset.v;
		L.part = L.thing = '';
		panel();
		redraw( true );
	};
	A.lkopt = ( el ) => {
		L.opt = L.opt === el.dataset.v ? '' : el.dataset.v;
		panel();
	};
	A.lkset = ( el ) => {
		const id = el.dataset.v;
		put( id, el.dataset.s );
		if ( ! ( id === 'cur:s_date_fmt' && el.dataset.s === 'custom' ) ) {
			L.opt = '';
		}
		changed();
		document.getElementById( slug( 'opt-' + id ) )?.focus( { preventScroll: true } );
	};
	I.lktext = I.lkname = ( el ) => {
		put( el.dataset.v, el.value );
		drawn();
	};
	I.lkrange = ( el ) => {
		put( el.dataset.v, el.value );
		el.style.setProperty( '--v', ( el.value - el.min ) / ( el.max - el.min ) * 100 + '%' );
		el.nextElementSibling.value = el.value + el.dataset.s;
		drawn();
	};
	A.lkwide = () => {
		L.phone = ! L.phone;
		$( '#live' ).classList.toggle( 'phone', L.phone );
		$( '#lkwide' ).setAttribute( 'aria-pressed', L.phone );
	};

	/* ---------- Saving, and going back ---------- */
	const failWords = () => navigator.onLine === false ? __( 'You’re offline, so that wasn’t saved. Try again when you’re back.', 'laminate-tour-dates' ) : __( 'That wasn’t saved. Try again in a moment. Your changes are still here.', 'laminate-tour-dates' );
	/* Take in the server's answer. Changes that aren't saved yet stay. */
	function fresh( r ) {
		const open = changes();
		Object.assign( D, r );
		saved = {};
		now = {};
		Object.keys( D.scopes ).forEach( ( s ) => {
			saved[ s ] = clone( D.scopes[ s ].values );
			now[ s ] = { ...clone( saved[ s ] ), ...( open[ s ] || {} ) };
		} );
		cur = now[ cur ] ? cur : 'main';
	}
	let busy = false;
	function save( undoing ) {
		const d = changes();
		if ( busy || ! Object.keys( d ).length ) {
			return;
		}
		busy = true;
		$( '[data-a=lksave]' ).disabled = true;
		$( '#lkdirty' ).textContent = __( 'Saving…', 'laminate-tour-dates' );
		const at0 = JSON.stringify( now );
		post( 'look', { changes: d } ).then( ( r ) => {
			busy = false;
			// Anything changed while it was saving is still a change.
			const late = JSON.stringify( now ) === at0 ? null : clone( now );
			now = clone( saved );
			fresh( r );
			if ( late ) {
				Object.keys( late ).forEach( ( s ) => now[ s ] && Object.assign( now[ s ], differences( JSON.parse( at0 )[ s ], late[ s ] ) ) );
			}
			shown = shown && late ? shown : forServer();
			draw();
			const back = D.earlier[ 0 ];
			toast( r.warning || ( undoing ? __( 'Undone. Fans see your earlier look again.', 'laminate-tour-dates' ) : __( 'Saved. Fans see it now.', 'laminate-tour-dates' ) ), undoing || ! back ? null : () => {
				bring( back );
				save( true );
			} );
		}, ( e ) => {
			busy = false;
			foot();
			toast( e?.code === 'rest_cookie_invalid_nonce' ? __( 'You were signed out. Open WordPress in another tab, sign in, and save again.', 'laminate-tour-dates' ) : e?.code === 'lamtd_no_style' ? e.message : failWords() );
		} );
	}
	A.lksave = () => save();
	A.lkcancel = () => {
		now = clone( saved );
		L.part = '';
		changed();
	};
	function bring( look ) {
		Object.keys( look.scopes ).forEach( ( s ) => {
			if ( now[ s ] ) {
				wearLook( clone( look.scopes[ s ] ), s );
			}
		} );
		changed();
	}
	A.lkearlier = ( el ) => {
		const list = D.earlier.filter( ( e ) => Object.keys( e.scopes ).some( ( s ) => now[ s ] ) );
		pop( el, `<h2>${ __( 'Earlier looks', 'laminate-tour-dates' ) }</h2>${ list.length ? `<p class="quiet lkp">${ __( 'Pick one to see it, then tap Save to bring it back.', 'laminate-tour-dates' ) }</p>${ list.map( ( e ) => {
			const ids = Object.keys( e.scopes ).filter( ( s ) => D.scopes[ s ] ), s = ids.find( ( x ) => x === 'main' || x.startsWith( 'style-' ) );
			return `<button type="button" class="mi" data-a="lkearlygo" data-v="${ D.earlier.indexOf( e ) }">${ swatch( s ? { ...now[ s ], ...e.scopes[ s ] } : now.main ) }<span>${ /* translators: %s: date and time */ h( sprintf( __( 'Until %s', 'laminate-tour-dates' ), e.when ) ) }<small>${ h( ids.map( ( x ) => D.scopes[ x ].label ).join( ', ' ) ) }</small></span></button>`;
		} ).join( '' ) }` : `<p class="quiet lkp">${ __( 'Every time you save, the look you had before is kept here, so you can always go back.', 'laminate-tour-dates' ) }</p>` }`, { label: __( 'Earlier looks', 'laminate-tour-dates' ) } );
	};
	A.lkearlygo = ( el ) => {
		unpop();
		bring( D.earlier[ el.dataset.v ] );
	};

	/* ---------- The screen ---------- */
	function draw() {
		const m = $( '#lbs-main' );
		if ( ! D ) {
			m.innerHTML = `<div class="page"><div class="ph1"><h1 tabindex="-1">${ __( 'Look', 'laminate-tour-dates' ) }</h1></div>${ failed ? `<div class="empty"><h2>${ __( 'This didn’t load', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Check your connection and try again.', 'laminate-tour-dates' ) }</p><button class="btn go" data-a="lkagain">${ __( 'Try again', 'laminate-tour-dates' ) }</button></div>` : `<p class="quiet" role="status">${ __( 'Getting your page…', 'laminate-tour-dates' ) }</p>` }</div>`;
			loading = loading || start();
			return;
		}
		if ( ! $( '.look', m ) ) {
			m.innerHTML = `<div class="look"><section class="stage" aria-label="${ __( 'Your page', 'laminate-tour-dates' ) }"><div class="hd"><h1 tabindex="-1">${ __( 'Look', 'laminate-tour-dates' ) }</h1><span class="seg" id="pgs"></span><button type="button" class="ic lkw" id="lkwide" data-a="lkwide" aria-pressed="${ L.phone }" aria-label="${ __( 'See it on a phone', 'laminate-tour-dates' ) }"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3h8a1.500 1.500 0 0 1 1.500 1.500v15A1.500 1.500 0 0 1 16 21H8a1.500 1.500 0 0 1-1.500-1.500v-15A1.500 1.500 0 0 1 8 3M11 18h2"/></svg></button><button type="button" class="btn" id="lkearly" data-a="lkearlier" aria-label="${ __( 'Earlier looks', 'laminate-tour-dates' ) }"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.600-5.900L4 8.500M4 4v4.500h4.500M12 8v4.500l3 2"/></svg><span>${ __( 'Earlier looks', 'laminate-tour-dates' ) }</span></button></div><div id="live" class="${ L.phone ? 'phone' : '' }"></div><p class="hint">${ __( 'Tap anything to change it. To move things, open Layout.', 'laminate-tour-dates' ) }</p></section><section class="panel" aria-label="${ __( 'Choices', 'laminate-tour-dates' ) }"><div id="pn" class="pnl"></div><div class="psave"><p id="lkdirty" role="status"></p><button type="button" class="btn" data-a="lkcancel">${ __( 'Cancel', 'laminate-tour-dates' ) }</button><button type="button" class="btn go" data-a="lksave">${ __( 'Save', 'laminate-tour-dates' ) }</button></div></section></div>`;
			shown = '';
		}
		changed();
	}
	function start() {
		failed = false;
		return api( { path: 'laminate/v1/backstage/look' } ).then( ( r ) => {
			D = r;
			fresh( r );
			window.LaminateFontPicker.google = google;
			window.fetch( D.fonts ).then( ( x ) => x.json() ).then( ( l ) => {
				fonts = Array.isArray( l ) ? l : l.fonts || [];
				if ( K.at() === 'look' && ( L.tab === 'type' || L.thing ) ) {
					panel();
				}
				style( stageDoc() );
			}, () => {} );
			if ( K.at() === 'look' ) {
				draw();
			}
		}, () => {
			failed = true;
			loading = null;
			if ( K.at() === 'look' ) {
				$( '#lbs-main' ).innerHTML = '';
				loading = Promise.resolve();
				draw();
				loading = null;
			}
		} );
	}
	A.lkagain = () => {
		loading = null;
		failed = false;
		draw();
	};
	P.look = {
		title: __( 'Look', 'laminate-tour-dates' ),
		draw( tab ) {
			if ( tab ) {
				L.tab = tab;
				L.thing = '';
			}
			draw();
		},
		// Something in Settings can change what is stored here, so ask again unless there is unsaved work.
		leave() {
			if ( ! dirty() ) {
				D = null;
				loading = null;
			} else {
				toast( __( 'Your new look isn’t saved yet. It’s waiting for you in Look.', 'laminate-tour-dates' ) );
			}
		},
		unsaved: dirty
	};
	B.lookTabs = TABS;
} )();
