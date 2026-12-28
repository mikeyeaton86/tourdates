/**
 * Laminate Tour Dates Pro: write to your fans. The preview is the real email, built by the site exactly
 * as it will be sent. What's written is kept in this browser until it's sent.
 */
( function () {
	'use strict';

	const box = document.getElementById( 'lamtdp-mail' );
	if ( ! box ) {
		return;
	}
	const { __, _n, sprintf } = window.wp.i18n, api = window.wp.apiFetch;
	const $ = ( s ) => box.querySelector( s ), $$ = ( s ) => Array.from( box.querySelectorAll( s ) );
	const KEY = 'lamtdpMail', frame = $( 'iframe' ), say = $( '[data-mail-say]' );
	let how = 'write', wide = false, count = 0, busy = false, timer = 0, turn = 0;

	const read = () => {
		const m = { how };
		$$( '[data-mail]' ).forEach( ( el ) => {
			m[ el.dataset.mail ] = el.type === 'checkbox' ? el.checked : el.type === 'number' ? +el.value || 100 : el.value;
		} );
		return m;
	};
	const keep = () => window.localStorage.setItem( KEY, JSON.stringify( read() ) );
	const post = ( what, more ) => api( { path: 'laminate-pro/v1/mail', method: 'POST', data: { ...read(), do: what, ...more } } );
	const tell = ( words, bad ) => {
		say.textContent = words;
		say.classList.toggle( 'is-bad', !! bad );
	};
	const wrong = ( e ) => tell( e?.message || __( 'That didn’t work. Check your connection and try again.', 'laminate-tour-dates-pro' ), true );

	function fit() {
		const b = frame.parentElement, w = wide ? 700 : b.clientWidth, z = Math.min( 1, b.clientWidth / w );
		frame.style.width = w + 'px';
		frame.style.height = b.clientHeight / z + 'px';
		frame.style.transform = `scale(${ z })`;
	}
	function button() {
		const m = read(), full = m.subject.trim() && ( how === 'html' ? m.html : m.text ).trim(), b = $( '[data-mail-do=send]' );
		b.disabled = busy || ! full || ! count;
		$( '[data-mail-do=test]' ).disabled = busy || ! full;
		/* translators: %s: number of fans */
		b.textContent = count ? sprintf( _n( 'Send to %s fan', 'Send to %s fans', count, 'laminate-tour-dates-pro' ), count.toLocaleString() ) : __( 'No fans to send to yet', 'laminate-tour-dates-pro' );
	}
	function draw() {
		const mine = ++turn;
		post( 'preview' ).then( ( r ) => {
			if ( mine !== turn ) {
				return;
			}
			count = r.count;
			$( '[data-mail-subject]' ).textContent = r.subject || __( 'Your subject', 'laminate-tour-dates-pro' );
			frame.srcdoc = r.html || `<body style="margin:0;padding:28px;font:16px/1.5 Arial,sans-serif;color:#4a5280">${ __( 'Your email shows here as you write it.', 'laminate-tour-dates-pro' ) }</body>`;
			const l = $( '[data-mail-notes]' );
			l.textContent = '';
			r.notes.forEach( ( n ) => {
				const li = document.createElement( 'li' );
				li.textContent = n;
				l.append( li );
			} );
			fit();
			button();
		}, wrong );
	}
	const soon = () => {
		keep();
		button();
		clearTimeout( timer );
		timer = setTimeout( draw, 350 );
	};
	function mode( to ) {
		how = to;
		$$( '[data-mail-how]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', b.dataset.mailHow === how ) );
		$$( '[data-mail-pane]' ).forEach( ( p ) => {
			p.hidden = p.dataset.mailPane !== how;
		} );
		$$( '[data-mail-htmlonly]' ).forEach( ( b ) => {
			b.hidden = how !== 'html';
		} );
	}
	const near = () => {
		$( '[data-mail-km]' ).hidden = ! $( '[data-mail=who]' ).value.startsWith( 'show-' );
	};
	// Something is there already: ask before writing over it.
	const over = ( html ) => {
		const t = $( '[data-mail=html]' );
		const put = () => {
			t.value = html;
			mode( 'html' );
			soon();
		};
		if ( ! t.value.trim() || t.value === html ) {
			put();
			return;
		}
		window.lamtdAsk( { title: __( 'Replace the HTML that’s there?', 'laminate-tour-dates-pro' ), yes: __( 'Replace it', 'laminate-tour-dates-pro' ), no: __( 'Keep it', 'laminate-tour-dates-pro' ) } ).then( ( yes ) => yes && put() );
	};

	box.addEventListener( 'input', ( e ) => {
		if ( e.target.dataset.mail ) {
			near();
			soon();
		}
	} );
	$( '[data-mail-file]' ).addEventListener( 'change', ( e ) => {
		const f = e.target.files[ 0 ];
		e.target.value = '';
		if ( ! f ) {
			return;
		}
		if ( f.size > 1000000 ) {
			tell( __( 'That file is too big for an email. Keep it under 1 MB.', 'laminate-tour-dates-pro' ), true );
			return;
		}
		f.text().then( over );
	} );
	box.addEventListener( 'click', ( e ) => {
		const b = e.target.closest( 'button' );
		if ( ! b ) {
			return;
		}
		const d = b.dataset;
		if ( d.mailHow ) {
			mode( d.mailHow );
			soon();
		} else if ( d.mailSize ) {
			wide = d.mailSize === 'wide';
			$( '.lamtdp-mail__box' ).classList.toggle( 'is-wide', wide );
			$$( '[data-mail-size]' ).forEach( ( x ) => x.setAttribute( 'aria-pressed', x === b ) );
			fit();
		} else if ( d.mailToken ) {
			const t = $( how === 'html' ? '[data-mail=html]' : '[data-mail=text]' );
			t.focus();
			t.setRangeText( `{${ d.mailToken }}`, t.selectionStart, t.selectionEnd, 'end' );
			soon();
		} else if ( d.mailDo === 'source' ) {
			post( 'source', { how: 'write' } ).then( ( r ) => over( r.html.trim() ), wrong );
		} else if ( d.mailDo === 'test' ) {
			busy = true;
			button();
			tell( __( 'Sending…', 'laminate-tour-dates-pro' ) );
			post( 'test' ).then( ( r ) => tell( r.say ), wrong ).finally( () => {
				busy = false;
				button();
			} );
		} else if ( d.mailDo === 'send' ) {
			const label = b.textContent;
			window.lamtdAsk( { title: label + '?', text: __( 'An email can’t be undone once it’s gone. Send yourself a test first if you haven’t yet.', 'laminate-tour-dates-pro' ), yes: __( 'Send it', 'laminate-tour-dates-pro' ), no: __( 'Not yet', 'laminate-tour-dates-pro' ) } ).then( ( yes ) => {
				if ( ! yes ) {
					return;
				}
				busy = true;
				button();
				tell( __( 'Sending…', 'laminate-tour-dates-pro' ) );
				post( 'send', { expect: count } ).then( ( r ) => {
					tell( r.say );
					if ( r.sent ) {
						const log = document.querySelector( '[data-mail-log]' ), line = document.createElement( 'p' ), what = document.createElement( 'b' );
						what.textContent = read().subject;
						line.className = 'lamtdp-log is-going';
						line.append( what, r.say );
						log.querySelector( '.lamtdp-empty-line' )?.remove();
						log.querySelector( 'h2' ).after( line );
						// It's gone, so the next one starts fresh.
						$$( '[data-mail=subject], [data-mail=text], [data-mail=html]' ).forEach( ( el ) => {
							el.value = '';
						} );
						soon();
					}
				}, wrong ).finally( () => {
					busy = false;
					button();
				} );
			} );
		}
	} );
	window.addEventListener( 'resize', fit );
	document.addEventListener( 'lamtd-tab', fit );

	let old = null;
	try {
		old = JSON.parse( window.localStorage.getItem( KEY ) );
	} catch ( e ) {
		old = null;
	}
	if ( old ) {
		$$( '[data-mail]' ).forEach( ( el ) => {
			const v = old[ el.dataset.mail ];
			if ( v === undefined || ( el.tagName === 'SELECT' && ! Array.from( el.options ).some( ( o ) => o.value === v ) ) ) {
				return;
			}
			if ( el.type === 'checkbox' ) {
				el.checked = !! v;
			} else {
				el.value = v;
			}
		} );
	}
	mode( old?.how === 'html' ? 'html' : 'write' );
	near();
	draw();
} )();
