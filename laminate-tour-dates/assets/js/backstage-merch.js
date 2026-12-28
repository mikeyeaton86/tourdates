/**
 * Laminate Tour Dates: Backstage's Merch screen. Every product is a card that looks the way fans see it,
 * and what's typed on it is stored as it changes.
 */
( function () {
	'use strict';

	const K = window.lamtdBackstageKit;
	if ( ! K ) {
		return;
	}
	const { __, sprintf } = window.wp.i18n, { A, P, $, h, ico, api, post, toast, pop, unpop, item, B, library } = K;
	let D = null, failed = false, asked = false;
	const here = () => K.at() === 'merch';
	const get = ( id ) => D.items.find( ( x ) => x.id === +id );
	const num = ( v ) => parseFloat( String( v ).replace( ',', '.' ).replace( /[^0-9.]/g, '' ) ) || 0;

	let line = Promise.resolve();
	const send = ( data, say, back ) => {
		line = line.then( () => post( 'merch', data ) ).then( ( r ) => {
			D = r;
			again();
			if ( say ) {
				toast( say, back );
			}
			return r;
		}, ( e ) => {
			toast( e?.message || __( 'That didn’t save. Check your connection and try again.', 'laminate-tour-dates' ) );
			return load().then( () => {
				again();
				return null;
			} );
		} );
		return line;
	};
	const save = ( id, fields, say ) => {
		const g = get( id ), was = {};
		Object.keys( fields ).forEach( ( k ) => {
			was[ k ] = g[ k ];
		} );
		return send( { do: 'save', id: +id, fields }, say || __( 'Saved', 'laminate-tour-dates' ), 'photo' in fields ? null : () => send( { do: 'save', id: +id, fields: was }, __( 'Put back', 'laminate-tour-dates' ) ) );
	};

	/* ---------- Drawing ---------- */
	function off( g ) {
		const p = num( g.price ), w = num( g.was );
		if ( ! p || w <= p || D.mode === 'off' ) {
			return '';
		}
		return D.mode === 'amount' ? /* translators: %s: amount saved */ sprintf( __( 'Save %s', 'laminate-tour-dates' ), D.currency + ( Math.round( ( w - p ) * 100 ) / 100 ) ) : /* translators: %d: percent off */ sprintf( __( '%d%% off', 'laminate-tour-dates' ), Math.round( ( 1 - p / w ) * 100 ) );
	}
	const box = ( g, k, label, more = '' ) => `<label>${ label }<input class="in" id="g-${ k }-${ g.id }" data-c="good" data-v="${ g.id }" data-s="${ k }" value="${ h( g[ k ] ) }" ${ g.from ? 'readonly' : '' } ${ more }></label>`;
	function card( g ) {
		const sale = off( g );
		return `<div class="good ${ g.on ? '' : 'no' }" id="good-${ g.id }"><button type="button" class="gpic ${ g.cut ? 'cut' : '' }" id="g-pic-${ g.id }" data-a="gpic" data-v="${ g.id }" style="background:${ h( D.bg ) }" aria-label="${ /* translators: %s: product */ h( sprintf( g.photo ? __( 'Change the photo of %s', 'laminate-tour-dates' ) : __( 'Choose a photo of %s', 'laminate-tour-dates' ), g.name ) ) }">${ g.photo ? `<img src="${ h( g.photo ) }" alt="">` : `<span>${ ico( 'merch' ) }${ __( 'Add a photo', 'laminate-tour-dates' ) }</span>` }${ sale ? `<b class="goff">${ h( sale ) }</b>` : '' }${ g.label ? `<b class="glab">${ h( g.label ) }</b>` : '' }</button>
			<label>${ __( 'Name', 'laminate-tour-dates' ) }<input class="in gn" id="g-name-${ g.id }" data-c="good" data-v="${ g.id }" data-s="name" value="${ h( g.name ) }" ${ g.from ? 'readonly' : '' }></label>
			<div class="gprice">${ box( g, 'price', /* translators: %s: currency sign */ h( sprintf( __( 'Price, %s', 'laminate-tour-dates' ), D.currency ) ), 'inputmode="decimal"' ) }${ box( g, 'was', __( 'Old price', 'laminate-tour-dates' ), `inputmode="decimal" placeholder="${ __( 'Not on sale', 'laminate-tour-dates' ) }"` ) }</div>
			${ box( g, 'url', __( 'Link to buy it', 'laminate-tour-dates' ), 'type="url" inputmode="url" placeholder="https://" autocapitalize="none"' ) }
			${ g.from ? `<p class="quiet gfrom">${ /* translators: %s: shop, such as Shopify */ h( sprintf( __( 'Kept up to date from %s', 'laminate-tour-dates' ), g.from ) ) }</p>` : '' }
			<div class="gend"><button type="button" class="sw" id="g-on-${ g.id }" role="switch" aria-checked="${ g.on }" data-a="gon" data-v="${ g.id }"><span><b>${ __( 'On your page', 'laminate-tour-dates' ) }</b></span></button><button type="button" class="ic" id="g-more-${ g.id }" data-a="gmore" data-v="${ g.id }" aria-label="${ /* translators: %s: product */ h( sprintf( __( 'More for %s', 'laminate-tour-dates' ), g.name ) ) }">${ ico( 'dots' ) }</button></div></div>`;
	}
	function page() {
		const add = `<button type="button" class="btn go" id="g-add" data-a="gadd2">${ ico( 'plus' ) }${ __( 'Add a product', 'laminate-tour-dates' ) }</button>`, shop = B.shop ? `<a class="btn" href="${ h( B.shop.url ) }">${ h( B.shop.label ) }</a>` : '';
		const on = D.items.some( ( g ) => g.on );
		return `<div class="page"><div class="ph1 phm"><h1 tabindex="-1">${ __( 'Merch', 'laminate-tour-dates' ) }</h1>${ D.items.length ? ( D.page ? `<a class="btn" href="${ h( D.page ) }" target="_blank" rel="noopener">${ __( 'See your page', 'laminate-tour-dates' ) }</a>` : '' ) + shop + add : '' }</div>
			${ ! D.page && on && B.can.manage ? `<div class="say">${ ico( 'merch' ) }<p>${ __( 'Your merch isn’t on a page yet.', 'laminate-tour-dates' ) }</p><button type="button" class="btn go" data-a="gpage">${ __( 'Make one', 'laminate-tour-dates' ) }</button></div>` : '' }
			${ D.items.length ? `<div class="goods">${ D.items.map( card ).join( '' ) }</div>` : `<div class="empty">${ ico( 'merch' ) }<h2>${ __( 'What are you selling?', 'laminate-tour-dates' ) }</h2><p class="quiet">${ __( 'Add a photo, a price and a link to wherever you sell it. Fans buy it there.', 'laminate-tour-dates' ) }</p><div class="chips">${ add }${ shop }</div></div>` }</div>`;
	}
	function again() {
		const m = $( '#lbs-main' );
		if ( ! here() || ! D ) {
			return;
		}
		const el = document.activeElement, inside = m.contains( el ), y = m.scrollTop;
		if ( inside && el.matches( 'input' ) && el.value !== el.defaultValue ) {
			// Someone is typing in the next box: draw when they're done.
			return;
		}
		const id = inside ? el.id : '', at = inside && el.matches( 'input' ) ? [ el.selectionStart, el.selectionEnd ] : null;
		m.innerHTML = page();
		m.scrollTop = y;
		const same = id && document.getElementById( id );
		if ( same && ! $( '#pop' ) ) {
			same.focus( { preventScroll: true } );
			if ( at ) {
				try {
					same.setSelectionRange( ...at );
				} catch ( e ) {
					// Web address boxes have no caret to put back.
				}
			}
		}
	}
	function load() {
		asked = true;
		return api( { path: 'laminate/v1/backstage/merch' } ).then( ( r ) => {
			D = r;
			failed = false;
		}, () => {
			failed = true;
		} );
	}
	function draw() {
		if ( D ) {
			$( '#lbs-main' ).innerHTML = page();
			return;
		}
		$( '#lbs-main' ).innerHTML = `<div class="page"><div class="ph1"><h1 tabindex="-1">${ __( 'Merch', 'laminate-tour-dates' ) }</h1></div>${ failed ? `<div class="empty"><h2>${ __( 'Your merch didn’t load', 'laminate-tour-dates' ) }</h2><button type="button" class="btn go" data-a="gagain">${ __( 'Try again', 'laminate-tour-dates' ) }</button></div>` : `<p class="quiet">${ __( 'One moment…', 'laminate-tour-dates' ) }</p>` }</div>`;
		if ( ! asked && ! failed ) {
			load().then( () => here() && draw() );
		}
	}
	A.gagain = () => {
		failed = asked = false;
		draw();
	};
	P.merch = {
		title: __( 'Merch', 'laminate-tour-dates' ),
		draw,
		leave() {
			line.then( () => {
				if ( ! here() ) {
					D = null;
					asked = false;
				}
			} );
		}
	};

	/* ---------- Changes ---------- */
	document.addEventListener( 'change', ( e ) => {
		const el = e.target, d = el.dataset;
		if ( d?.c !== 'good' ) {
			return;
		}
		const v = el.value.trim();
		if ( d.s === 'name' && ! v ) {
			el.value = el.defaultValue;
			return;
		}
		el.defaultValue = el.value;
		save( d.v, { [ d.s ]: v } );
	} );
	A.gon = ( el ) => {
		const g = get( el.dataset.v ), on = ! g.on;
		el.setAttribute( 'aria-checked', on );
		save( g.id, { on }, on ? /* translators: %s: product */ sprintf( __( '%s is on your page', 'laminate-tour-dates' ), g.name ) : /* translators: %s: product */ sprintf( __( '%s is off your page', 'laminate-tour-dates' ), g.name ) );
	};
	A.gadd2 = ( el ) => {
		el.disabled = true;
		send( { do: 'add' } ).then( ( r ) => {
			const n = r && document.getElementById( 'g-name-' + r.made );
			if ( n ) {
				n.closest( '.good' ).scrollIntoView( { block: 'center' } );
				n.focus();
				n.select();
			}
		} );
	};
	A.gpic = ( el ) => {
		const g = get( el.dataset.v );
		if ( ! B.can.upload ) {
			toast( __( 'Your account can’t add photos.', 'laminate-tour-dates' ) );
			return;
		}
		library( __( 'Product photo. Plain backgrounds are taken off, so it sits on your colour', 'laminate-tour-dates' ), false, ( [ id ] ) => id && save( g.id, { photo: id } ) );
	};
	A.gmore = ( el ) => {
		const g = get( el.dataset.v ), i = D.items.indexOf( g );
		pop( el, `<h2>${ h( g.name ) }</h2><label class="f in-pop"><b>${ __( 'Small label', 'laminate-tour-dates' ) }</b><input class="in" id="g-label-${ g.id }" data-c="good" data-v="${ g.id }" data-s="label" value="${ h( g.label ) }" placeholder="${ __( 'Tour exclusive', 'laminate-tour-dates' ) }" maxlength="60"></label><hr>${ i ? item( 'gmv', g.id, 'left', __( 'Move earlier', 'laminate-tour-dates' ), 'data-s="-1"' ) : '' }${ i < D.items.length - 1 ? item( 'gmv', g.id, 'right', __( 'Move later', 'laminate-tour-dates' ), 'data-s="1"' ) : '' }${ g.photo ? item( 'gnopic', g.id, 'x', __( 'Take the photo off', 'laminate-tour-dates' ) ) : '' }${ g.bin ? `<button class="mi bad" data-a="gbin" data-v="${ g.id }">${ ico( 'bin' ) }<span>${ __( 'Delete it', 'laminate-tour-dates' ) }</span></button>` : '' }`, { label: g.name } );
	};
	A.gmv = ( el ) => {
		const ids = D.items.map( ( x ) => x.id ), i = ids.indexOf( +el.dataset.v ), was = [ ...ids ];
		ids.splice( i + +el.dataset.s, 0, ids.splice( i, 1 )[ 0 ] );
		unpop();
		send( { do: 'order', ids }, __( 'Moved', 'laminate-tour-dates' ), () => send( { do: 'order', ids: was }, __( 'Put back', 'laminate-tour-dates' ) ) );
	};
	A.gnopic = ( el ) => {
		unpop();
		save( el.dataset.v, { photo: 0 } );
	};
	A.gbin = ( el ) => {
		const g = get( el.dataset.v );
		unpop();
		send( { do: 'bin', id: g.id }, /* translators: %s: product */ sprintf( __( '%s deleted', 'laminate-tour-dates' ), g.name ), B.can.bin ? () => send( { do: 'unbin', id: g.id }, __( 'Put back', 'laminate-tour-dates' ) ) : null );
	};
	A.gpage = ( el ) => {
		el.disabled = true;
		post( 'do', { do: 'make', id: 'merch' } ).then( () => load() ).then( () => {
			again();
			toast( __( 'Your page is ready. Add it to your site’s menu when you like it.', 'laminate-tour-dates' ) );
		}, ( e ) => {
			el.disabled = false;
			toast( e.message );
		} );
	};
} )();
