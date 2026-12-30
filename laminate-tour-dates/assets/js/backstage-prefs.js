/**
 * Laminate Tour Dates: Backstage's Settings screen, and the short set-up for a new artist.
 *
 * There is no Save button. Every change is stored as it's made and can be undone, so the screen always
 * shows what the site is using.
 */
( function () {
	'use strict';

	const K = window.lamtdBackstageKit;
	if ( ! K ) {
		return;
	}
	const { __, sprintf, _n } = window.wp.i18n, { A, I, F, P, $, $$, h, clone, ico, api, post, toast, pop, unpop, item, B, over, shut, library, withPhotos, idsOf, strips, strip, plays, NOPLAY } = K;

	/* D: what the server told us. open: folds that are open. */
	let D = null, asked = false, failed = false;
	const open = {};
	const here = () => K.at() === 'prefs';
	const v = ( k ) => D.values[ k ];

	/* ---------- Saving ---------- */
	function take( r ) {
		D = { ...D, ...r };
		B.artist = D.values.artist;
	}
	// One at a time and in order, so a quick second change can't be overtaken by the first.
	let line = Promise.resolve();
	const queue = ( job ) => {
		line = line.then( job, job );
		return line;
	};
	function save( set, say, quiet ) {
		const was = {};
		Object.keys( set ).forEach( ( k ) => {
			was[ k ] = clone( D.values[ k ] );
		} );
		Object.assign( D.values, set );
		return queue( () => post( 'prefs', { set } ).then( ( r ) => {
			take( r );
			again();
			if ( D.warning && set.google_fonts !== undefined ) {
				toast( D.warning );
			} else if ( ! quiet ) {
				toast( say || __( 'Saved', 'laminate-tour-dates' ), () => save( was, __( 'Put back', 'laminate-tour-dates' ), false ) );
			}
			return true;
		}, ( e ) => {
			Object.assign( D.values, was );
			again();
			toast( e?.message || __( 'That didn’t save. Check your connection and try again.', 'laminate-tour-dates' ) );
			return false;
		} ) );
	}
	const act = ( what, id ) => queue( () => post( 'do', { do: what, id: id || '' } ).then( ( r ) => {
		take( r );
		return r;
	}, ( e ) => {
		toast( e?.message || __( 'That didn’t work. Check your connection and try again.', 'laminate-tour-dates' ) );
		return null;
	} ) );

	/* ---------- Parts ---------- */
	const sw = ( k, label, sub = '', on = !! +v( k ) ) => `<button type="button" class="sw" id="p-${ k }" role="switch" aria-checked="${ on }" data-a="pfsw" data-v="${ k }"><span><b>${ label }</b>${ sub ? `<small>${ sub }</small>` : '' }</span></button>`;
	const text = ( k, label, ph = '', more = '', help = '' ) => `<label class="f"><b>${ label }</b><input class="in" id="p-${ k }" data-c="pref" data-v="${ k }" value="${ h( v( k ) ) }" placeholder="${ h( ph ) }" ${ more }>${ help ? `<small>${ help }</small>` : '' }</label>`;
	const select = ( k, label, list, help = '' ) => `<label class="f"><b>${ label }</b><select class="in" id="p-${ k }" data-c="pref" data-v="${ k }">${ list.map( ( [ id, n ] ) => `<option value="${ h( id ) }" ${ String( v( k ) ) === String( id ) ? 'selected' : '' }>${ h( n ) }</option>` ).join( '' ) }</select>${ help ? `<small>${ help }</small>` : '' }</label>`;
	const card = ( html ) => `<div class="card flat">${ html }</div>`;
	const group = ( id, title, about, html ) => `<section class="setg" id="set-${ id }"><div><h2>${ title }</h2>${ about ? `<p class="quiet">${ about }</p>` : '' }</div><div>${ html }</div></section>`;
	const link = ( url, label ) => `<a class="btn" href="${ h( url ) }">${ label }</a>`;
	const go = ( to, label ) => `<button type="button" class="btn" data-a="go" data-v="${ to }">${ label }</button>`;

	function pageBits() {
		const p = D.pages.find( ( x ) => x[ 0 ] === D.at ), blank = p && ! p[ 2 ];
		const list = [ [ '0', __( 'Find it for me', 'laminate-tour-dates' ) ], ...D.pages.map( ( x ) => [ x[ 0 ], x[ 1 ] ] ) ];
		let o = select( 'list_page', __( 'Your tour page', 'laminate-tour-dates' ), list, __( 'Where your dates live. Show pages link back to it.', 'laminate-tour-dates' ) );
		if ( blank ) {
			o += `<div class="say">${ ico( 'shows' ) }<p>${ /* translators: %s: page title */ h( sprintf( __( 'Your dates aren’t on “%s” yet.', 'laminate-tour-dates' ), p[ 1 ] ) ) } ${ p[ 3 ] ? /* translators: %s: shortcode */ sprintf( __( 'It’s made with a page builder, so add this there: %s', 'laminate-tour-dates' ), '<code>[laminate_tour_dates]</code>' ) : '' }</p>${ p[ 3 ] ? '' : `<button type="button" class="btn go" data-a="pfput" data-v="${ p[ 0 ] }">${ __( 'Put them there', 'laminate-tour-dates' ) }</button>` }</div>`;
		} else if ( p && +v( 'list_page' ) === 0 ) {
			o += `<p class="help">${ /* translators: %s: link to a page */ sprintf( __( 'Found it: %s', 'laminate-tour-dates' ), `<a href="${ h( D.url ) }" target="_blank" rel="noopener">${ h( p[ 1 ] ) }</a>` ) }</p>`;
		} else if ( ! p ) {
			o += `<div class="say">${ ico( 'shows' ) }<p>${ __( 'You don’t have a page for your dates yet.', 'laminate-tour-dates' ) }</p><button type="button" class="btn go" data-a="pfpage">${ __( 'Make one', 'laminate-tour-dates' ) }</button></div>`;
		}
		return o;
	}
	function makers() {
		const all = Object.entries( D.makers || {} );
		return all.length ? `<div class="f"><b>${ __( 'Pages Laminate can make for you', 'laminate-tour-dates' ) }</b><div class="card flat">${ all.map( ( [ k, m ] ) => `<div class="prow"><span><b>${ h( m.label ) }</b><small>${ h( m.help ) }</small></span>${ m.url ? `<a class="btn" href="${ h( m.url ) }" target="_blank" rel="noopener">${ __( 'See it', 'laminate-tour-dates' ) }</a>` : `<button type="button" class="btn" data-a="pfmake" data-v="${ h( k ) }" aria-label="${ /* translators: %s: page */ h( sprintf( __( 'Make the %s page', 'laminate-tour-dates' ), m.label ) ) }">${ __( 'Make it', 'laminate-tour-dates' ) }</button>` }</div>` ).join( '' ) }</div></div>` : '';
	}
	const fold = ( id, title, sub, html ) => `<details class="fold" data-fold="${ h( id ) }" ${ open[ id ] ? 'open' : '' }><summary><span><b>${ title }</b>${ sub ? `<small>${ sub }</small>` : '' }</span>${ ico( 'down' ) }</summary><div>${ html }</div></details>`;
	const known = ( k ) => D.known.find( ( x ) => x[ 0 ] === k ) || [ k, k, '', '' ];
	function seller( c, i ) {
		const k = known( c.key ), name = c.name || k[ 1 ], col = c.color || k[ 2 ] || '#0A1033', at = `data-c="seller" data-v="${ i }"`;
		return fold( 's-' + c.key, h( name ), '', `<div class="two"><label class="f"><b>${ __( 'Name', 'laminate-tour-dates' ) }</b><input class="in" ${ at } data-s="name" value="${ h( c.name ) }" placeholder="${ h( k[ 1 ] ) }" maxlength="40"></label><label class="f"><b>${ __( 'Website', 'laminate-tour-dates' ) }</b><input class="in" ${ at } data-s="domain" value="${ h( c.domain ) }" placeholder="${ h( k[ 3 ] || 'mytickets.com' ) }" maxlength="60" autocapitalize="none" spellcheck="false"><small>${ __( 'Links to it are recognised on their own.', 'laminate-tour-dates' ) }</small></label></div>
			<div class="two"><label class="f"><b>${ __( 'Colour', 'laminate-tour-dates' ) }</b><span class="colin"><input type="color" ${ at } data-s="color" value="${ h( col ) }"><span>${ h( col.toUpperCase() ) }</span></span></label><div class="f vimg"><b>${ __( 'Logo', 'laminate-tour-dates' ) }</b><div>${ c.logo ? `<img src="${ h( c.logo ) }" alt="">` : '' }<button type="button" class="btn" data-a="pflogo" data-v="${ i }">${ c.logo ? __( 'Change', 'laminate-tour-dates' ) : __( 'Choose a picture', 'laminate-tour-dates' ) }</button>${ c.logo ? `<button type="button" class="btn ghost" data-a="pfnologo" data-v="${ i }">${ __( 'Remove', 'laminate-tour-dates' ) }</button>` : '' }</div></div></div>
			<button type="button" class="btn bad" data-a="pfselldel" data-v="${ i }">${ 0 === c.key.indexOf( 'my-' ) ? __( 'Remove this seller', 'laminate-tour-dates' ) : __( 'Put it back how it was', 'laminate-tour-dates' ) }</button>` );
	}
	function sellers() {
		const l = v( 'tix_custom' ), used = l.map( ( c ) => c.key ), rest = D.known.filter( ( k ) => ! used.includes( k[ 0 ] ) && k[ 2 ] );
		return `<p class="help">${ __( 'Laminate knows the big ticket companies already, so just paste your ticket links. Add one it doesn’t know, or give any of them your own name, colour or logo.', 'laminate-tour-dates' ) }</p>${ l.length ? `<div class="folds">${ l.map( seller ).join( '' ) }</div>` : '' }
			<form data-f="pfsell" class="lkadd"><label class="nm"><b>${ __( 'Add a ticket company', 'laminate-tour-dates' ) }</b><input class="in" id="p-newsell" placeholder="${ __( 'Its name', 'laminate-tour-dates' ) }" maxlength="40"></label><button class="btn go">${ __( 'Add', 'laminate-tour-dates' ) }</button></form>
			<label class="f"><b>${ __( 'Change one Laminate knows', 'laminate-tour-dates' ) }</b><select class="in" id="p-known" data-c="pfknown"><option value="">${ __( 'Choose…', 'laminate-tour-dates' ) }</option>${ rest.map( ( k ) => `<option value="${ h( k[ 0 ] ) }">${ h( k[ 1 ] ) }</option>` ).join( '' ) }</select></label>`;
	}
	function photo() {
		return `<div class="f vimg"><b>${ __( 'Your photo', 'laminate-tour-dates' ) }</b><div>${ D.photo ? `<img src="${ h( D.photo ) }" alt="">` : '<span class="nopic"></span>' }<button type="button" class="btn" id="p-photo" data-a="pfphoto">${ D.photo ? __( 'Change', 'laminate-tour-dates' ) : __( 'Choose a photo', 'laminate-tour-dates' ) }</button>${ D.photo ? `<button type="button" class="btn ghost" data-a="pfnophoto">${ __( 'Remove', 'laminate-tour-dates' ) }</button>` : '' }</div><small>${ __( 'For shows with no photo of their own: on share cards, and big on the show’s page. Without one, cards show your gradient.', 'laminate-tour-dates' ) }</small></div>`;
	}
	/* Photos and a video for the shows to come */
	strips.band = {
		title: __( 'Photos for your show pages', 'laminate-tour-dates' ),
		get: () => idsOf( v( 'media' ) ),
		set( ids ) {
			// Drawn right away: a photo that moves should not wait for the server.
			save( { media: ids.join( ',' ) } );
			again();
		}
	};
	const band = () => `<div class="f"><b>${ __( 'Photos', 'laminate-tour-dates' ) }</b><small>${ __( 'For every show that has none of its own. Best size: 2400 × 1350 pixels, landscape.', 'laminate-tour-dates' ) }</small>${ strip( 'band' ) }</div>${ card( sw( 'media_auto', __( 'With none chosen, use photos from your last shows', 'laminate-tour-dates' ), __( 'They come from the photos you added after a show.', 'laminate-tour-dates' ) ) ) }${ text( 'video', __( 'Video', 'laminate-tour-dates' ), 'https://', 'type="url" inputmode="url"', plays( v( 'video' ) ) ? __( 'A YouTube or Vimeo link, or a video file from your site.', 'laminate-tour-dates' ) : NOPLAY ) }<div class="chips under"><button type="button" class="btn" id="p-vfile" data-a="pfvideo">${ __( 'Choose a video file', 'laminate-tour-dates' ) }</button>${ v( 'video' ) ? `<button type="button" class="btn ghost" data-a="pfnovideo">${ __( 'Remove the video', 'laminate-tour-dates' ) }</button>` : '' }${ go( 'look/layout', __( 'Choose the page’s layout', 'laminate-tour-dates' ) ) }</div>`;
	const FONTS = () => [ [ '0', __( 'Don’t use Google fonts', 'laminate-tour-dates' ) ], [ '2', __( 'From your own site', 'laminate-tour-dates' ) ], [ '1', __( 'From Google', 'laminate-tour-dates' ) ] ];

	function page() {
		const words = v( 'notice_words' ) || {}, changed = Object.keys( words ).length, soon = D.when.filter( ( [ k ] ) => k !== 'off' ), links = D.links || [];
		return `<div class="page prefs"><div class="ph1"><h1 tabindex="-1">${ __( 'Settings', 'laminate-tour-dates' ) }</h1><p class="quiet">${ __( 'Changes save as you make them.', 'laminate-tour-dates' ) }</p></div>
		${ group( 'you', __( 'You', 'laminate-tour-dates' ), __( 'Used on your tour page, emails and share cards.', 'laminate-tour-dates' ), text( 'artist', __( 'Artist name', 'laminate-tour-dates' ) ) + pageBits() ) }
		${ group( 'dates', __( 'Your dates', 'laminate-tour-dates' ), __( 'Tours, and bringing dates in from somewhere else.', 'laminate-tour-dates' ), `<div class="chips"><button type="button" class="btn" data-a="tours">${ __( 'Tours and their colours', 'laminate-tour-dates' ) }</button>${ B.import ? link( B.import.url, h( B.import.label ) ) : '' }</div>` ) }
		${ group( 'pages', __( 'Your pages', 'laminate-tour-dates' ), __( 'What’s on them, in what order, and the menus fans use.', 'laminate-tour-dates' ), `<div class="chips">${ go( 'look/layout', __( 'Move or rename sections', 'laminate-tour-dates' ) ) }${ go( 'look/hide', __( 'Show or hide anything', 'laminate-tour-dates' ) ) }</div>${ makers() }${ card( sw( 'customize', __( 'Customize button on your tour pages', 'laminate-tour-dates' ), __( 'Only you see it, when you’re logged in.', 'laminate-tour-dates' ) ) ) }<p class="help">${ /* translators: %s: shortcode */ sprintf( __( 'Want your dates somewhere else too? Add the Laminate tour dates block to any page, or type %s.', 'laminate-tour-dates' ), '<code>[laminate_tour_dates]</code>' ) }</p>` ) }
		${ group( 'band', __( 'Photos and video', 'laminate-tour-dates' ), __( 'On the pages of shows to come.', 'laminate-tour-dates' ), band() ) }
		${ group( 'going', __( 'I’m going', 'laminate-tour-dates' ), __( 'Fans tap it, and you see who’s coming.', 'laminate-tour-dates' ), card( sw( 'going', __( 'Show it on show pages', 'laminate-tour-dates' ) ) + sw( 'going_list', __( 'Show it on every date in the list', 'laminate-tour-dates' ) ) ) + `<div class="chips under">${ go( 'look/layout', __( 'Change the banner’s words', 'laminate-tour-dates' ) ) }</div>` ) }
		${ group( 'cards', __( 'Share cards', 'laminate-tour-dates' ), __( 'What fans post when they’re going.', 'laminate-tour-dates' ), photo() + card( sw( 'card_photo_use', __( 'Use this photo on every card', 'laminate-tour-dates' ), __( 'Also when a show has its own.', 'laminate-tour-dates' ), v( 'card_photo_use' ) === 'always' ) + ( D.branded ? sw( 'share_mark', __( 'A small Laminate mark on the card', 'laminate-tour-dates' ), __( 'Off unless you want it.', 'laminate-tour-dates' ) ) : '' ) ) ) }
		${ group( 'tickets', __( 'Tickets', 'laminate-tour-dates' ), __( 'The names and colours fans see when a show has more than one seller.', 'laminate-tour-dates' ), sellers() + `<div class="two">${ text( 'tix_title', __( 'Heading above the sellers', 'laminate-tour-dates' ), __( 'Choose where to buy', 'laminate-tour-dates' ), 'maxlength="60"' ) }${ text( 'currency', __( 'Currency for the price filter', 'laminate-tour-dates' ), '£', 'maxlength="3"' ) }</div>` ) }
		${ group( 'running', __( 'Running orders', 'laminate-tour-dates' ), __( 'You can choose differently on any show.', 'laminate-tour-dates' ), card( sw( 'running_show', __( 'Show running orders', 'laminate-tour-dates' ), '', v( 'running_show' ) !== 'off' ) + sw( 'running_past', __( 'Keep them up after the show', 'laminate-tour-dates' ), '', v( 'running_past' ) !== 'hide' ) ) + ( v( 'running_show' ) === 'off' ? '' : `<div class="two">${ select( 'running_show', __( 'Show who’s playing', 'laminate-tour-dates' ), soon ) }${ select( 'running_times', __( 'Show the times', 'laminate-tour-dates' ), D.when ) }</div>` ) ) }
		${ group( 'words', __( 'Notices', 'laminate-tour-dates' ), __( 'The lines on your dates, like Just added.', 'laminate-tour-dates' ), `<div class="folds">${ fold( 'words', __( 'Use your own words', 'laminate-tour-dates' ), changed ? /* translators: %d: number of notices */ sprintf( _n( '%d is in your words', '%d are in your words', changed, 'laminate-tour-dates' ), changed ) : __( 'You can still write something different on one show.', 'laminate-tour-dates' ), `<div class="two">${ D.words.map( ( [ k, l ] ) => `<label class="f"><b>${ h( l ) }</b><input class="in" id="p-w-${ h( k ) }" data-c="pfword" data-v="${ h( k ) }" value="${ h( words[ k ] || '' ) }" placeholder="${ h( l ) }" maxlength="80"></label>` ).join( '' ) }</div>` ) }</div>` ) }
		${ group( 'secret', __( 'Secret shows', 'laminate-tour-dates' ), __( 'Fans type this to see where a secret show is.', 'laminate-tour-dates' ), text( 'passcode', __( 'Passcode', 'laminate-tour-dates' ), __( 'No passcode yet', 'laminate-tour-dates' ), 'autocapitalize="none" autocomplete="off" spellcheck="false"' ) ) }
		${ group( 'fonts', __( 'Google fonts', 'laminate-tour-dates' ), __( 'Only needed if you pick one in Look.', 'laminate-tour-dates' ), select( 'google_fonts', __( 'Where they load from', 'laminate-tour-dates' ), FONTS(), +v( 'google_fonts' ) === 1 ? __( 'Your visitors’ IP addresses go to Google. Say so in your privacy policy, or use your own site instead.', 'laminate-tour-dates' ) : +v( 'google_fonts' ) === 2 ? __( 'Your site fetched them from Google once and keeps its own copy, so nothing about your visitors goes to Google.', 'laminate-tour-dates' ) : __( 'Your theme’s fonts and fonts you upload always work.', 'laminate-tour-dates' ) ) + ( D.warning ? `<div class="say bad"><p>${ h( D.warning ) }</p><button type="button" class="btn" data-a="pffonts">${ __( 'Try again', 'laminate-tour-dates' ) }</button></div>` : '' ) ) }
		${ group( 'laminate', 'Laminate', '', ( D.branded ? card( sw( 'badge', __( '“Made with Laminate” under your list', 'laminate-tour-dates' ), __( 'Off unless you want it.', 'laminate-tour-dates' ) ) ) : '' ) + `<div class="chips under">${ links.map( ( l ) => link( l.url, h( l.label ) ) ).join( '' ) }<button type="button" class="btn" data-a="setup">${ __( 'Run the set-up again', 'laminate-tour-dates' ) }</button><button type="button" class="btn" id="p-sample" data-a="pfsample">${ D.sample ? __( 'Remove the sample tour', 'laminate-tour-dates' ) : __( 'Load a sample tour', 'laminate-tour-dates' ) }</button>${ D.bin ? link( B.urls.bin, /* translators: %d: number of shows */ sprintf( __( 'Bin, %d', 'laminate-tour-dates' ), D.bin ) ) : '' }<a class="btn" href="${ h( B.urls.help ) }" target="_blank" rel="noopener">${ __( 'Help', 'laminate-tour-dates' ) }</a></div>` ) }</div>`;
	}

	/* ---------- Drawing ---------- */
	// The same screen after a change: nothing jumps, and the keyboard stays where it was.
	function again() {
		const m = $( '#lbs-main' );
		if ( ! here() || ! D || ! m ) {
			return;
		}
		const el = document.activeElement, y = m.scrollTop, inside = m.contains( el );
		if ( inside && /^(text|)$/.test( el.type || '-' ) && el.value !== el.defaultValue ) {
			// Someone is typing in another box: leave it alone and draw when they're done.
			return;
		}
		const d = inside ? { ...el.dataset } : null, id = inside ? el.id : '';
		m.innerHTML = page();
		m.scrollTop = y;
		if ( inside ) {
			const same = id ? document.getElementById( id ) : $$( `#lbs-main [data-${ d.a ? 'a' : 'c' }="${ d.a || d.c }"]` ).find( ( x ) => x.dataset.v === d.v && x.dataset.s === d.s );
			same?.focus( { preventScroll: true } );
		}
	}
	function load() {
		asked = true;
		failed = false;
		return api( { path: 'laminate/v1/backstage/prefs' } ).then( ( r ) => {
			D = r;
			return true;
		}, () => {
			failed = true;
			asked = false;
			return false;
		} );
	}
	let jump = '';
	function draw() {
		const m = $( '#lbs-main' );
		if ( D ) {
			m.innerHTML = page();
			withPhotos( idsOf( v( 'media' ) ), again );
			if ( jump ) {
				$( '#set-' + jump )?.scrollIntoView( { block: 'start' } );
				jump = '';
			}
			return;
		}
		m.innerHTML = `<div class="page"><div class="ph1"><h1 tabindex="-1">${ __( 'Settings', 'laminate-tour-dates' ) }</h1></div>${ failed ? `<div class="empty"><h2>${ __( 'Settings didn’t load', 'laminate-tour-dates' ) }</h2><button type="button" class="btn go" data-a="pfagain">${ __( 'Try again', 'laminate-tour-dates' ) }</button></div>` : `<p class="quiet">${ __( 'One moment…', 'laminate-tour-dates' ) }</p>` }</div>`;
		if ( ! asked && ! failed ) {
			load().then( () => here() && draw() );
		}
	}
	A.pfagain = () => {
		failed = false;
		draw();
	};
	P.prefs = {
		title: __( 'Settings', 'laminate-tour-dates' ),
		draw( part ) {
			jump = part || '';
			draw();
		},
		// Look and the shows can change what's here, so it's asked for again next time.
		leave() {
			line.then( () => {
				if ( ! here() && ! $( '#ov' ) ) {
					D = null;
					asked = false;
				}
			} );
		}
	};

	/* ---------- Changes ---------- */
	const two = { card_photo_use: [ 'fallback', 'always' ], running_show: [ 'off', 'now' ], running_past: [ 'hide', 'keep' ] };
	let lastShow = '';
	A.pfsw = ( el ) => {
		const k = el.dataset.v, on = el.getAttribute( 'aria-checked' ) !== 'true';
		el.setAttribute( 'aria-checked', on );
		if ( k === 'running_show' ) {
			lastShow = on ? lastShow : v( k );
		}
		save( { [ k ]: two[ k ] ? ( k === 'running_show' && on && lastShow ? lastShow : two[ k ][ +on ] ) : +on } );
	};
	const withSeller = ( i, set ) => v( 'tix_custom' ).map( ( c, n ) => n === +i ? { ...c, ...set } : c );
	document.addEventListener( 'change', ( e ) => {
		const el = e.target, d = el.dataset || {};
		if ( ! D || ! here() ) {
			return;
		}
		if ( d.c === 'pref' ) {
			// What's typed is now the saved value, so drawing again may touch it.
			el.defaultValue = el.value;
			save( { [ d.v ]: el.value.trim() } );
		} else if ( d.c === 'pfword' ) {
			el.defaultValue = el.value;
			save( { notice_words: { ...v( 'notice_words' ), [ d.v ]: el.value.trim() } } );
		} else if ( d.c === 'seller' ) {
			el.defaultValue = el.value;
			save( { tix_custom: withSeller( d.v, { [ d.s ]: el.value.trim() } ) } );
		} else if ( d.c === 'pfknown' && el.value ) {
			open[ 's-' + el.value ] = true;
			save( { tix_custom: [ ...v( 'tix_custom' ), { key: el.value, name: '', color: '', logo: '', domain: '' } ] }, '', true );
		}
	} );
	document.addEventListener( 'toggle', ( e ) => {
		const id = e.target.dataset?.fold;
		if ( id ) {
			open[ id ] = e.target.open;
		}
	}, true );
	F.pfsell = () => {
		const el = $( '#p-newsell' ), name = el.value.trim();
		if ( ! name ) {
			el.focus();
			return;
		}
		const twin = D.known.find( ( k ) => k[ 1 ].toLowerCase() === name.toLowerCase() );
		el.defaultValue = el.value = '';
		if ( twin && v( 'tix_custom' ).some( ( c ) => c.key === twin[ 0 ] ) ) {
			open[ 's-' + twin[ 0 ] ] = true;
			again();
			return;
		}
		save( { tix_custom: [ ...v( 'tix_custom' ), { key: twin ? twin[ 0 ] : 'new', name: twin ? '' : name, color: '', logo: '', domain: '' } ] }, /* translators: %s: ticket company */ sprintf( __( '%s is in', 'laminate-tour-dates' ), name ) ).then( () => {
			const last = v( 'tix_custom' ).slice( -1 )[ 0 ];
			if ( last ) {
				open[ 's-' + last.key ] = true;
				again();
			}
		} );
	};
	A.pfselldel = ( el ) => {
		const c = v( 'tix_custom' )[ el.dataset.v ];
		save( { tix_custom: v( 'tix_custom' ).filter( ( x, i ) => i !== +el.dataset.v ) }, 0 === c.key.indexOf( 'my-' ) ? /* translators: %s: ticket company */ sprintf( __( '%s removed', 'laminate-tour-dates' ), c.name ) : __( 'Back how it was', 'laminate-tour-dates' ) );
	};
	A.pflogo = ( el ) => library( __( 'Logo', 'laminate-tour-dates' ), false, ( [ id ], [ pic ] ) => id && save( { tix_custom: withSeller( el.dataset.v, { logo: pic.url } ) } ) );
	A.pfnologo = ( el ) => save( { tix_custom: withSeller( el.dataset.v, { logo: '' } ) } );
	A.pfphoto = () => library( __( 'Your photo for share cards', 'laminate-tour-dates' ), false, ( [ id ] ) => id && save( { card_photo: id } ) );
	A.pfvideo = () => library( __( 'Video for your show pages', 'laminate-tour-dates' ), false, ( ids, [ f ] ) => f && save( { video: f.url } ), 'video' );
	A.pfnovideo = () => save( { video: '' } );
	A.pfnophoto = () => save( { card_photo: 0 } );
	A.pffonts = () => save( { google_fonts: v( 'google_fonts' ) }, __( 'Your fonts are ready', 'laminate-tour-dates' ) );

	/* ---------- Pages and the sample tour ---------- */
	A.pfput = ( el ) => {
		el.disabled = true;
		act( 'put', el.dataset.v ).then( ( r ) => {
			again();
			if ( r ) {
				toast( __( 'Your dates are on the page', 'laminate-tour-dates' ) );
			}
		} );
	};
	const made = ( el, what, id ) => {
		el.disabled = true;
		return act( what, id ).then( ( r ) => {
			again();
			if ( r?.page ) {
				toast( __( 'Your page is ready. Add it to your site’s menu when you like it.', 'laminate-tour-dates' ) );
			}
			return r;
		} );
	};
	A.pfpage = ( el ) => made( el, 'page' );
	A.pfmake = ( el ) => made( el, 'make', el.dataset.v );
	const home = ( say ) => {
		window.sessionStorage.setItem( 'lamtdSay', say );
		window.location.hash = '';
		window.location.reload();
	};
	const loadSample = ( el ) => {
		el.disabled = true;
		toast( __( 'Adding the sample tour…', 'laminate-tour-dates' ) );
		act( 'sample' ).then( ( r ) => {
			el.disabled = false;
			if ( r ) {
				home( __( 'The sample tour is in. Have a play, and take it out again in Settings.', 'laminate-tour-dates' ) );
			}
		} );
	};
	A.pfsample = ( el ) => {
		if ( ! D?.sample ) {
			loadSample( el );
			return;
		}
		pop( el, `<h2>${ __( 'Remove the sample tour?', 'laminate-tour-dates' ) }</h2><p class="quiet in-pop">${ __( 'Its shows, merch and page go for good. Your own shows stay.', 'laminate-tour-dates' ) }</p>${ item( 'pfunsample', '', 'bin', __( 'Remove it', 'laminate-tour-dates' ) ) }${ item( 'unpop', '', 'back', __( 'Keep it', 'laminate-tour-dates' ) ) }` );
	};
	A.pfunsample = () => {
		unpop();
		act( 'unsample' ).then( ( r ) => r && home( __( 'The sample tour is gone. Your own shows are still here.', 'laminate-tour-dates' ) ) );
	};
	A.sample = loadSample;
	const say = window.sessionStorage.getItem( 'lamtdSay' );
	if ( say ) {
		window.sessionStorage.removeItem( 'lamtdSay' );
		window.addEventListener( 'load', () => toast( say ) );
	}

	/* ---------- The first time in: a name, a look, a page, then the shows ---------- */
	let W = null;
	const STEPS = [
		() => `<h2 class="q">${ __( 'Who’s on tour?', 'laminate-tour-dates' ) }</h2><label class="lab" for="wn">${ __( 'Artist name', 'laminate-tour-dates' ) }</label><input class="in big" id="wn" data-i="wname" value="${ h( W.artist ) }" placeholder="${ __( 'Artist or band', 'laminate-tour-dates' ) }">`,
		() => `<h2 class="q">${ __( 'Pick a look', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'A place to start. You can change every colour and font in Look.', 'laminate-tour-dates' ) }</p><div class="pres big3">${ D.presets.map( ( [ k, n, bg, fg, grad ] ) => `<button type="button" id="w-${ h( k ) }" data-a="wpre" data-v="${ h( k ) }" aria-pressed="${ W.preset === k }" style="background:${ h( bg ) };color:${ h( fg ) }">${ h( n ) }<i style="background:${ h( grad ) }"></i></button>` ).join( '' ) }</div>`,
		() => `<h2 class="q">${ __( 'Where should your dates go?', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Pick a page you have, and your dates go under what’s there. Or get a fresh one.', 'laminate-tour-dates' ) }</p><div class="pick pgs"><button type="button" id="w-new" data-a="wpage" data-v="new" aria-pressed="${ W.page === 'new' }" style="--c:var(--mint)"><i></i>${ __( 'Make a new page', 'laminate-tour-dates' ) }</button>${ D.pages.map( ( p ) => `<button type="button" id="w-p${ p[ 0 ] }" data-a="wpage" data-v="${ p[ 0 ] }" aria-pressed="${ W.page === String( p[ 0 ] ) }" style="--c:var(--mint)"><i></i><span>${ h( p[ 1 ] ) }${ p[ 2 ] ? `<small>${ __( 'Your dates are here', 'laminate-tour-dates' ) }</small>` : '' }</span></button>` ).join( '' ) }</div>`
	];
	function step( focus ) {
		over( `<div class="oh"><span class="ohmark">${ B.mark }</span><h1>${ /* translators: 1: this step, 2: number of steps */ sprintf( __( '%1$d of %2$d', 'laminate-tour-dates' ), W.i + 1, STEPS.length + 1 ) }</h1><button type="button" class="btn ghost" data-a="wskip">${ __( 'Not now', 'laminate-tour-dates' ) }</button></div><div class="ob one"><div class="form setup"><div class="stepin">${ STEPS[ W.i ]() }</div></div></div><div class="of">${ W.i ? `<button type="button" class="btn" data-a="wgo" data-v="-1">${ __( 'Back', 'laminate-tour-dates' ) }</button>` : '' }<span class="sp"></span><button type="button" class="btn go" data-a="wgo" data-v="1">${ W.i === STEPS.length - 1 ? __( 'Next: your shows', 'laminate-tour-dates' ) : __( 'Next', 'laminate-tour-dates' ) }</button></div>`, __( 'Set-up', 'laminate-tour-dates' ), 'setup' );
		( ( focus && document.getElementById( focus ) ) || $( '#wn' ) || $( '#ov' ) ).focus();
	}
	A.setup = () => {
		( D ? Promise.resolve( true ) : load() ).then( ( ok ) => {
			if ( ! ok ) {
				toast( __( 'That didn’t load. Check your connection and try again.', 'laminate-tour-dates' ) );
				return;
			}
			W = { i: 0, artist: v( 'artist' ), preset: v( 'preset' ), page: D.at ? String( D.at ) : 'new' };
			$( '#lbs-toast' ).classList.remove( 'on' );
			step();
		} );
	};
	I.wname = ( el ) => {
		W.artist = el.value;
	};
	A.wpre = ( el ) => {
		W.preset = el.dataset.v;
		step( el.id );
	};
	A.wpage = ( el ) => {
		W.page = el.dataset.v;
		step( el.id );
	};
	A.wskip = () => {
		W = null;
		shut();
		K.draw();
	};
	A.wgo = ( el ) => {
		W.i += +el.dataset.v;
		if ( W.i < STEPS.length ) {
			step();
			return;
		}
		const w = W, set = {}, old = D.pages.find( ( p ) => String( p[ 0 ] ) === w.page );
		W = null;
		if ( w.artist.trim() && w.artist.trim() !== v( 'artist' ) ) {
			set.artist = w.artist.trim();
		}
		if ( w.preset !== v( 'preset' ) ) {
			set.preset = w.preset;
		}
		if ( old && old[ 0 ] !== D.at ) {
			set.list_page = old[ 0 ];
		}
		if ( Object.keys( set ).length ) {
			save( set, '', true );
		}
		if ( w.page === 'new' ) {
			act( 'page' );
		} else if ( old && ! old[ 2 ] && ! old[ 3 ] ) {
			act( 'put', old[ 0 ] );
		} else if ( old && old[ 3 ] && ! old[ 2 ] ) {
			toast( __( 'That page is made with a page builder. Settings says how to put your dates on it.', 'laminate-tour-dates' ) );
		}
		A.add();
	};
} )();
