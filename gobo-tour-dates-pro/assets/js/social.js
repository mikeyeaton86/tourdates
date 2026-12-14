/**
 * Social wall: hashtag copy, the rail of fan posts, and the full-screen story viewer
 * (swipe or tap through, hold to pause, swipe down to close, reels play muted with tap for sound).
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Gobo Lite plays these in as they come into view).
	( window.gobotdPlayInMore = window.gobotdPlayInMore || [] ).push( [ '.gobotdp-sw__head, .gobotdp-wl__hero > *, .gobotdp-wl__live, .gobotdp-sw__rail .gobotdp-sw__tile, .gobotdp-wl__item:not(.is-later)', { step: 45 } ] );

	var CFG = window.GOBOTDP_SOCIAL || { i18n: {} };
	var T = CFG.i18n || {};
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var PHOTO_MS = 5200;
	var muted = true;

	function el( tag, cls, html ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( html ) {
			e.innerHTML = html;
		}
		return e;
	}

	function toast( msg, near ) {
		var t = el( 'div', 'gobotdp-sw__toast' );
		t.textContent = msg;
		t.setAttribute( 'role', 'status' );
		( near || document.body ).appendChild( t );
		requestAnimationFrame( function () {
			t.classList.add( 'is-in' );
		} );
		setTimeout( function () {
			t.classList.remove( 'is-in' );
			setTimeout( function () {
				t.remove();
			}, 400 );
		}, 2200 );
	}

	function copy( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text ).catch( function () {} );
		}
		var a = el( 'textarea' );
		a.value = text;
		a.style.position = 'fixed';
		a.style.opacity = '0';
		document.body.appendChild( a );
		a.select();
		try {
			document.execCommand( 'copy' );
		} catch ( e ) {}
		a.remove();
		return Promise.resolve();
	}

	var NET = { instagram: 'Instagram', tiktok: 'TikTok' };
	var GLYPH = {
		instagram: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.2" cy="6.8" r="1.2" fill="currentColor"/></svg>',
		tiktok: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4v10.5a3.5 3.5 0 1 1-3-3.46M14 4c.6 2.6 2.4 4.2 5 4.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
		fan: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-2.5h6L17 8h3v11H4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
	};
	var ICON = {
		close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
		sound: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
		mute: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/><path d="M16 9.5l5 5M21 9.5l-5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
		play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/></svg>',
		left: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		right: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
	};

	/* ------------------------------------------------------------ Viewer */

	function Viewer( wall, slides, start, fromEl ) {
		var self = this;
		var n = slides.length;
		var cur = start;
		var timer = 0;
		var t0 = 0;
		var elapsed = 0;
		var paused = false;
		var holdT = 0;
		var drag = null;
		var lastFocus = document.activeElement;
		// The viewer lives on <body> but keeps the list's look (fonts, colours).
		var root = el( 'div', 'gobotd gobotdp-story' );
		var cs = window.getComputedStyle( wall );
		[ 'text', 'accent', 'bg', 'surface', 'muted', 'line', 'grad', 'grad1', 'font-head', 'font-body', 'font-btn', 'btn-radius', 'head-weight', 'tracking' ].forEach( function ( k ) {
			var v = cs.getPropertyValue( '--gobotd-' + k );
			if ( v ) {
				root.style.setProperty( '--gobotd-' + k, v.trim() );
			}
		} );
		root.setAttribute( 'role', 'dialog' );
		root.setAttribute( 'aria-modal', 'true' );
		root.setAttribute( 'aria-label', wall.querySelector( '.gobotdp-sw__title' ) ? wall.querySelector( '.gobotdp-sw__title' ).textContent : '' );
		root.innerHTML = '<div class="gobotdp-story__shade"></div><div class="gobotdp-story__stage"><div class="gobotdp-story__track"></div></div>' +
			'<button type="button" class="gobotdp-story__btn gobotdp-story__x" aria-label="' + ( T.close || 'Close' ) + '">' + ICON.close + '</button>' +
			'<button type="button" class="gobotdp-story__btn gobotdp-story__nav is-prev" aria-label="' + ( T.prev || 'Previous' ) + '">' + ICON.left + '</button>' +
			'<button type="button" class="gobotdp-story__btn gobotdp-story__nav is-next" aria-label="' + ( T.next || 'Next' ) + '">' + ICON.right + '</button>';
		var stage = root.querySelector( '.gobotdp-story__stage' );
		var track = root.querySelector( '.gobotdp-story__track' );
		var cards = slides.map( function ( s, i ) {
			var c = el( 'figure', 'gobotdp-story__card is-' + s.type + ' is-' + s.net );
			c.setAttribute( 'aria-hidden', 'true' );
			c.dataset.i = i;
			var bars = '<div class="gobotdp-story__bars">' + slides.map( function ( x, j ) {
				return '<i class="' + ( j < i ? 'is-done' : '' ) + '"><b></b></i>';
			} ).join( '' ) + '</div>';
			if ( n > 24 ) {
				bars = '<div class="gobotdp-story__bars is-one"><i><b></b></i></div><span class="gobotdp-story__count">' + ( i + 1 ) + ' / ' + n + '</span>';
			}
			var media = '<div class="gobotdp-story__media"></div>';
			var by = s.by || ( 'fan' === s.net ? T.fan || '' : NET[ s.net ] || '' );
			var foot = '<figcaption class="gobotdp-story__foot"><span class="gobotdp-story__who"><i class="gobotdp-story__net is-' + s.net + '">' + ( GLYPH[ s.net ] || '' ) + '</i>' + ( by ? '<b></b>' : '' ) + '</span>' + ( s.text ? '<p></p>' : '' ) + '</figcaption>';
			c.innerHTML = bars + media + foot;
			if ( by ) {
				c.querySelector( '.gobotdp-story__who b' ).textContent = by;
			}
			if ( s.text ) {
				c.querySelector( '.gobotdp-story__foot p' ).textContent = s.text;
			}
			track.appendChild( c );
			return c;
		} );
		document.body.appendChild( root );
		document.documentElement.classList.add( 'gobotdp-story-open' );

		function fill( i ) {
			var s = slides[ i ];
			var box = cards[ i ].querySelector( '.gobotdp-story__media' );
			if ( box.dataset.on ) {
				return;
			}
			box.dataset.on = '1';
			if ( 'photo' === s.type ) {
				var im = el( 'img' );
				im.alt = '';
				im.decoding = 'async';
				im.src = s.src;
				box.appendChild( im );
			} else if ( 'video' === s.type ) {
				var v = el( 'video' );
				v.src = s.src;
				v.muted = true;
				v.playsInline = true;
				v.setAttribute( 'playsinline', '' );
				v.preload = 'auto';
				if ( s.poster ) {
					v.poster = s.poster;
				}
				box.appendChild( v );
				var snd = el( 'button', 'gobotdp-story__sound' );
				snd.type = 'button';
				box.appendChild( snd );
				setSound( snd );
				v.addEventListener( 'ended', function () {
					if ( i === cur ) {
						go( 1 );
					}
				} );
			} else {
				if ( s.poster ) {
					var p = el( 'img', 'gobotdp-story__poster' );
					p.alt = '';
					p.src = s.poster;
					box.appendChild( p );
				}
				var go2 = el( 'a', 'gobotdp-story__open' );
				go2.href = s.link || '#';
				go2.target = '_blank';
				go2.rel = 'noopener';
				go2.innerHTML = ICON.play + '<span></span>';
				go2.querySelector( 'span' ).textContent = ( T.open || 'Watch on %s' ).replace( '%s', NET[ s.net ] || '' );
				if ( 'embed' === s.type ) {
					go2.addEventListener( 'click', function ( e ) {
						e.preventDefault();
						var f = el( 'iframe', 'gobotdp-story__embed' );
						f.src = s.embed;
						f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
						f.setAttribute( 'allowfullscreen', '' );
						f.title = ( NET[ s.net ] || '' ) + ' ' + ( s.by || '' );
						box.appendChild( f );
						box.classList.add( 'is-playing' );
						hold( true );
					} );
				}
				box.appendChild( go2 );
			}
		}

		function setSound( b ) {
			b.innerHTML = ( muted ? ICON.mute : ICON.sound ) + '<span>' + ( muted ? T.sound || 'Tap for sound' : T.mute || 'Mute' ) + '</span>';
			b.classList.toggle( 'is-on', ! muted );
		}

		function video( i ) {
			return cards[ i ] ? cards[ i ].querySelector( 'video' ) : null;
		}

		function layout( dx, animate ) {
			// One card's width apart, so the posts either side peek in on wide screens.
			var cw = cards[ cur ].offsetWidth;
			var phone = cw >= stage.clientWidth - 2;
			var w = phone ? cw : cw + 28;
			cards.forEach( function ( c, i ) {
				var d = i - cur + ( dx || 0 ) / Math.max( 1, w );
				var ad = Math.abs( d );
				if ( ad > 2.2 ) {
					c.style.visibility = 'hidden';
					return;
				}
				c.style.visibility = '';
				var x = d * w;
				var sc = phone ? 1 : 1 - Math.min( 1, ad ) * 0.14;
				c.style.transition = animate && ! reduce ? 'transform .5s cubic-bezier(.2,.8,.2,1), opacity .5s' : 'none';
				c.style.transform = 'translate3d(' + x.toFixed( 1 ) + 'px,0,0) scale(' + sc.toFixed( 3 ) + ')';
				c.style.opacity = String( phone ? 1 : Math.max( 0, 1 - ad * 0.62 ) );
				c.style.zIndex = String( 10 - Math.round( ad * 3 ) );
				c.classList.toggle( 'is-cur', i === cur );
			} );
		}

		function bar() {
			var c = cards[ cur ];
			var b = c && c.querySelector( n > 24 ? '.gobotdp-story__bars i b' : '.gobotdp-story__bars i:nth-child(' + ( cur + 1 ) + ') b' );
			return b;
		}

		function tick() {
			cancelAnimationFrame( timer );
			var s = slides[ cur ];
			var b = bar();
			var step = function ( now ) {
				if ( ! paused ) {
					var p = 0;
					var v = video( cur );
					if ( 'video' === s.type && v ) {
						p = v.duration ? v.currentTime / v.duration : 0;
					} else if ( 'photo' === s.type ) {
						elapsed += now - t0;
						p = elapsed / PHOTO_MS;
						if ( p >= 1 ) {
							go( 1 );
							return;
						}
					}
					if ( b ) {
						b.style.transform = 'scaleX(' + Math.min( 1, p ).toFixed( 4 ) + ')';
					}
				}
				t0 = now;
				timer = requestAnimationFrame( step );
			};
			t0 = performance.now();
			timer = requestAnimationFrame( step );
		}

		function show( i, animate ) {
			var old = video( cur );
			if ( old ) {
				old.pause();
			}
			cards[ cur ].setAttribute( 'aria-hidden', 'true' );
			cur = i;
			[ i - 1, i, i + 1 ].forEach( function ( j ) {
				if ( j >= 0 && j < n ) {
					fill( j );
				}
			} );
			cards.forEach( function ( c, j ) {
				var bs = c.querySelectorAll( '.gobotdp-story__bars i' );
				if ( n <= 24 ) {
					bs.forEach( function ( x, k ) {
						x.classList.toggle( 'is-done', k < i );
						x.querySelector( 'b' ).style.transform = k < i ? 'scaleX(1)' : 'scaleX(0)';
					} );
				}
				if ( j !== i ) {
					var v = c.querySelector( 'video' );
					if ( v ) {
						v.pause();
						v.currentTime = 0;
					}
				}
			} );
			cards[ i ].setAttribute( 'aria-hidden', 'false' );
			layout( 0, animate );
			elapsed = 0;
			paused = false;
			root.classList.remove( 'is-paused' );
			var v2 = video( i );
			if ( v2 ) {
				v2.muted = muted;
				var pr = v2.play();
				if ( pr && pr.catch ) {
					pr.catch( function () {
						v2.muted = true;
						muted = true;
						v2.play().catch( function () {} );
						var sb = cards[ i ].querySelector( '.gobotdp-story__sound' );
						if ( sb ) {
							setSound( sb );
						}
					} );
				}
			}
			root.querySelector( '.is-prev' ).disabled = 0 === i;
			root.querySelector( '.is-next' ).disabled = i === n - 1;
			tick();
		}

		function go( d ) {
			var i = cur + d;
			if ( i < 0 ) {
				layout( 0, true );
				return;
			}
			if ( i >= n ) {
				self.close();
				return;
			}
			show( i, true );
		}

		function hold( on ) {
			paused = on;
			root.classList.toggle( 'is-paused', on );
			var v = video( cur );
			if ( v ) {
				if ( on ) {
					v.pause();
				} else {
					v.play().catch( function () {} );
				}
			}
		}

		this.close = function () {
			cancelAnimationFrame( timer );
			document.removeEventListener( 'keydown', key, true );
			cards.forEach( function ( c ) {
				var v = c.querySelector( 'video' );
				if ( v ) {
					v.pause();
				}
			} );
			root.classList.remove( 'is-in' );
			root.classList.add( 'is-out' );
			var r = fromEl && fromEl.getBoundingClientRect();
			var c = cards[ cur ];
			if ( r && c && ! reduce && cur === start ) {
				var cr = c.getBoundingClientRect();
				c.style.transition = 'transform .38s cubic-bezier(.4,0,.2,1), opacity .38s';
				c.style.transformOrigin = '0 0';
				c.style.transform = 'translate3d(' + ( r.left - cr.left ) + 'px,' + ( r.top - cr.top ) + 'px,0) scale(' + ( r.width / cr.width ) + ',' + ( r.height / cr.height ) + ')';
			}
			setTimeout( function () {
				root.remove();
				document.documentElement.classList.remove( 'gobotdp-story-open' );
				if ( lastFocus && lastFocus.focus ) {
					lastFocus.focus( { preventScroll: true } );
				}
			}, reduce ? 0 : 380 );
		};

		function key( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				self.close();
			} else if ( 'ArrowRight' === e.key ) {
				e.preventDefault();
				go( 1 );
			} else if ( 'ArrowLeft' === e.key ) {
				e.preventDefault();
				go( -1 );
			} else if ( ' ' === e.key && ! /^(BUTTON|A)$/.test( ( document.activeElement || {} ).tagName || '' ) ) {
				e.preventDefault();
				hold( ! paused );
			} else if ( 'Tab' === e.key ) {
				var f = Array.prototype.filter.call( root.querySelectorAll( 'button:not([disabled]), a[href], iframe' ), function ( x ) {
					return x.offsetParent && ! x.closest( '[aria-hidden="true"]' );
				} );
				if ( f.length ) {
					var a = f.indexOf( document.activeElement );
					if ( e.shiftKey && a <= 0 ) {
						e.preventDefault();
						f[ f.length - 1 ].focus();
					} else if ( ! e.shiftKey && a === f.length - 1 ) {
						e.preventDefault();
						f[ 0 ].focus();
					}
				}
			}
		}
		document.addEventListener( 'keydown', key, true );

		root.querySelector( '.gobotdp-story__x' ).addEventListener( 'click', self.close );
		root.querySelector( '.gobotdp-story__shade' ).addEventListener( 'click', self.close );
		root.querySelector( '.is-prev' ).addEventListener( 'click', function () {
			go( -1 );
		} );
		root.querySelector( '.is-next' ).addEventListener( 'click', function () {
			go( 1 );
		} );

		// Drag: sideways moves between posts, down closes. A quick tap goes back (left third) or on.
		stage.addEventListener( 'pointerdown', function ( e ) {
			if ( e.target.closest( 'a, button, iframe' ) || ( e.pointerType === 'mouse' && e.button !== 0 ) ) {
				return;
			}
			drag = { x: e.clientX, y: e.clientY, t: performance.now(), axis: '', id: e.pointerId };
			holdT = setTimeout( function () {
				if ( drag && ! drag.axis ) {
					drag.held = true;
					hold( true );
				}
			}, 220 );
		} );
		stage.addEventListener( 'pointermove', function ( e ) {
			if ( ! drag || e.pointerId !== drag.id ) {
				return;
			}
			var dx = e.clientX - drag.x;
			var dy = e.clientY - drag.y;
			if ( ! drag.axis && Math.hypot( dx, dy ) > 8 ) {
				drag.axis = Math.abs( dx ) > Math.abs( dy ) ? 'x' : 'y';
				clearTimeout( holdT );
				try {
					stage.setPointerCapture( e.pointerId );
				} catch ( err ) {}
				hold( true );
			}
			if ( 'x' === drag.axis ) {
				var edge = ( cur === 0 && dx > 0 ) || ( cur === n - 1 && dx < 0 ) ? 0.35 : 1;
				layout( dx * edge, false );
			} else if ( 'y' === drag.axis && dy > 0 ) {
				var c = cards[ cur ];
				c.style.transition = 'none';
				c.style.transform = 'translate3d(0,' + dy.toFixed( 1 ) + 'px,0) scale(' + ( 1 - Math.min( 0.2, dy / 1400 ) ).toFixed( 3 ) + ')';
				root.style.setProperty( '--sv-fade', String( Math.max( 0.2, 1 - dy / 500 ) ) );
			}
		} );
		function end( e ) {
			if ( ! drag || ( e && e.pointerId !== drag.id ) ) {
				return;
			}
			clearTimeout( holdT );
			var d = drag;
			drag = null;
			var dx = e ? e.clientX - d.x : 0;
			var dy = e ? e.clientY - d.y : 0;
			var fast = performance.now() - d.t < 260;
			root.style.removeProperty( '--sv-fade' );
			if ( 'x' === d.axis ) {
				var w = stage.clientWidth;
				if ( Math.abs( dx ) > w * 0.18 || ( fast && Math.abs( dx ) > 30 ) ) {
					hold( false );
					go( dx < 0 ? 1 : -1 );
					return;
				}
				layout( 0, true );
				hold( false );
			} else if ( 'y' === d.axis ) {
				if ( dy > 110 || ( fast && dy > 40 ) ) {
					self.close();
					return;
				}
				layout( 0, true );
				hold( false );
			} else if ( d.held ) {
				hold( false );
			} else {
				var cr = cards[ cur ].getBoundingClientRect();
				if ( d.x < cr.left || d.x > cr.right ) {
					go( d.x < cr.left ? -1 : 1 );
				} else {
					go( d.x - cr.left < cr.width / 3 ? -1 : 1 );
				}
			}
		}
		stage.addEventListener( 'pointerup', end );
		stage.addEventListener( 'pointercancel', function () {
			if ( drag ) {
				drag = null;
				layout( 0, true );
				hold( false );
			}
		} );

		track.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.gobotdp-story__sound' );
			if ( ! b ) {
				return;
			}
			muted = ! muted;
			var v = video( cur );
			if ( v ) {
				v.muted = muted;
				if ( ! muted && v.paused ) {
					v.play().catch( function () {} );
				}
			}
			root.querySelectorAll( '.gobotdp-story__sound' ).forEach( setSound );
		} );

		window.addEventListener( 'resize', function () {
			if ( root.isConnected ) {
				layout( 0, false );
			}
		} );

		// Opening: the card grows out of the tile that was tapped.
		show( cur, false );
		var r0 = fromEl && fromEl.getBoundingClientRect();
		var c0 = cards[ cur ];
		if ( r0 && ! reduce ) {
			var cr0 = c0.getBoundingClientRect();
			var base = c0.style.transform;
			c0.style.transformOrigin = '0 0';
			c0.style.transition = 'none';
			c0.style.transform = 'translate3d(' + ( r0.left - cr0.left ) + 'px,' + ( r0.top - cr0.top ) + 'px,0) scale(' + ( r0.width / cr0.width ) + ',' + ( r0.height / cr0.height ) + ')';
			c0.getBoundingClientRect();
			requestAnimationFrame( function () {
				c0.style.transition = 'transform .5s cubic-bezier(.2,.8,.2,1)';
				c0.style.transform = base;
				setTimeout( function () {
					c0.style.transformOrigin = '';
				}, 520 );
			} );
		}
		requestAnimationFrame( function () {
			root.classList.add( 'is-in' );
		} );
		root.querySelector( '.gobotdp-story__x' ).focus( { preventScroll: true } );
	}

	/* ------------------------------------------------------------ Wall */

	// Delegated, so walls added later (or re-rendered) work without setup.
	function slidesOf( wall ) {
		try {
			return JSON.parse( wall.getAttribute( 'data-slides' ) || '[]' );
		} catch ( e ) {
			return [];
		}
	}

	function tagOf( wall ) {
		var b = wall.querySelector( '.gobotdp-sw__tag' );
		return b ? b.getAttribute( 'data-tag' ) : '';
	}

	document.addEventListener( 'click', function ( e ) {
		var wall = e.target.closest && e.target.closest( '[data-gobotdp-social]' );
		if ( ! wall ) {
			return;
		}
		var tile = e.target.closest( '.gobotdp-sw__tile' );
		if ( tile ) {
			new Viewer( wall, slidesOf( wall ), Number( tile.getAttribute( 'data-i' ) ) || 0, tile ); // eslint-disable-line no-new
			return;
		}
		var tagBtn = e.target.closest( '.gobotdp-sw__tag' );
		if ( tagBtn ) {
			copy( tagOf( wall ) ).then( function () {
				tagBtn.classList.add( 'is-copied' );
				setTimeout( function () {
					tagBtn.classList.remove( 'is-copied' );
				}, 1600 );
				toast( T.copied || 'Copied', wall );
			} );
			return;
		}
		if ( e.target.closest( '[data-copy]' ) ) {
			copy( tagOf( wall ) );
			toast( T.copied || 'Copied', wall );
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest && e.target.closest( '[data-gobotdp-social-add]' );
		if ( ! form ) {
			return;
		}
		e.preventDefault();
		var wall = form.closest( '[data-gobotdp-social]' );
		var msg = form.querySelector( '.gobotdp-sw__msg' );
		var btn = form.querySelector( 'button' );
		var input = form.querySelector( 'input[name=url]' );
		btn.disabled = true;
		msg.textContent = T.sending || '';
		fetch( CFG.rest + wall.getAttribute( 'data-show' ), {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { url: input.value, website: form.querySelector( '[name=website]' ).value } ),
		} )
			.then( function ( r ) {
				return r.json().then( function ( j ) {
					return { ok: r.ok, j: j };
				} );
			} )
			.then( function ( res ) {
				btn.disabled = false;
				if ( res.ok ) {
					input.value = '';
					msg.textContent = T.thanks || '';
					form.classList.add( 'is-sent' );
				} else {
					msg.textContent = ( res.j && res.j.message ) || T.failed || '';
				}
			} )
			.catch( function () {
				btn.disabled = false;
				msg.textContent = T.failed || '';
			} );
	} );

	/* ------------------------------------------------------------ Wall layout */

	function fmt( s, n ) {
		return String( s || '' ).replace( '%d', n ).replace( '%s', n );
	}
	function ago( iso ) {
		var d = Math.max( 0, ( Date.now() - new Date( iso ).getTime() ) / 1000 );
		if ( d < 60 ) {
			return T.now || 'just now';
		}
		if ( d < 3600 ) {
			return fmt( T.m || '%dm', Math.floor( d / 60 ) );
		}
		if ( d < 86400 ) {
			return fmt( T.h || '%dh', Math.floor( d / 3600 ) );
		}
		return fmt( T.d || '%dd', Math.floor( d / 86400 ) );
	}
	function short( n ) {
		return n >= 10000 ? Math.round( n / 1000 ) + 'k' : n >= 1000 ? ( Math.round( n / 100 ) / 10 ) + 'k' : String( n );
	}
	function hue( name ) {
		// The same colour PHP gives (crc32), close enough: any stable hash will do for new tiles.
		var h = 0;
		for ( var i = 0; i < name.length; i++ ) {
			h = ( h * 31 + name.charCodeAt( i ) ) | 0;
		}
		return Math.abs( h ) % 360;
	}
	function esc( t ) {
		var d = document.createElement( 'div' );
		d.textContent = t == null ? '' : String( t );
		return d.innerHTML;
	}
	function words( t, n ) {
		var w = String( t || '' ).split( /\s+/ ).filter( Boolean );
		return w.length > n ? w.slice( 0, n ).join( ' ' ) + '…' : w.join( ' ' );
	}
	var STAT = {
		like: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="currentColor"/></svg>',
		chat: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17.5V6.5A2.5 2.5 0 0 1 7.5 4h9A2.5 2.5 0 0 1 19 6.5v7a2.5 2.5 0 0 1-2.5 2.5H9z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>',
	};
	function tileFor( sl, i ) {
		var video = 'photo' !== sl.type, img = video ? sl.poster : sl.src, name = String( sl.by || '' ).replace( /^@/, '' );
		var media = 'video' === sl.type ? '<video src="' + esc( sl.src ) + '"' + ( img ? ' poster="' + esc( img ) + '"' : '' ) + ' muted loop playsinline preload="none" data-autoplay></video>' : img ? '<img src="' + esc( img ) + '" alt="" decoding="async">' : '';
		var li = el( 'li', 'gobotdp-wl__item is-fresh' );
		li.innerHTML = '<button type="button" class="gobotdp-sw__tile gobotdp-wl__tile is-' + esc( sl.net ) + ( video ? ' is-video' : '' ) + '" data-i="' + i + '" data-id="' + esc( sl.id || '' ) + '">' +
			'<span class="gobotdp-wl__media' + ( video ? ' is-tall' : '' ) + '">' + media + '<span class="gobotdp-sw__net">' + ( GLYPH[ sl.net ] || GLYPH.fan ) + '</span>' +
			( video ? '<span class="gobotdp-wl__play" aria-hidden="true">' + ICON.play + '</span>' : '' ) + '</span>' +
			'<span class="gobotdp-wl__foot"><span class="gobotdp-wl__who"><i class="gobotdp-wl__av" style="--h:' + hue( name ) + '">' + esc( name.charAt( 0 ).toUpperCase() ) + '</i><b>' + esc( sl.by || T.fan || '' ) + '</b>' + ( sl.at ? '<time datetime="' + esc( sl.at ) + '" data-ago>' + esc( ago( sl.at ) ) + '</time>' : '' ) + '</span>' +
			( sl.text ? '<span class="gobotdp-wl__cap">' + esc( words( sl.text, 18 ) ) + '</span>' : '' ) +
			( sl.likes || sl.chats ? '<span class="gobotdp-wl__stats">' + ( sl.likes ? '<span>' + STAT.like + short( sl.likes ) + '</span>' : '' ) + ( sl.chats ? '<span>' + STAT.chat + short( sl.chats ) + '</span>' : '' ) + '</span>' : '' ) +
			'</span></button>';
		return li;
	}

	// Reels play silently while they're on screen, like a feed does.
	var vio = null;
	function watchVideos( root ) {
		if ( reduce || ! ( 'IntersectionObserver' in window ) || ( navigator.connection && navigator.connection.saveData ) ) {
			return;
		}
		vio = vio || new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( en ) {
				var v = en.target;
				if ( en.isIntersecting && en.intersectionRatio > 0.55 ) {
					v.muted = true;
					var p = v.play();
					if ( p && p.catch ) {
						p.catch( function () {} );
					}
					v.closest( '.gobotdp-wl__media' ).classList.add( 'is-playing' );
				} else if ( ! v.paused ) {
					v.pause();
					v.closest( '.gobotdp-wl__media' ).classList.remove( 'is-playing' );
				}
			} );
		}, { threshold: [ 0, 0.6 ] } );
		root.querySelectorAll( 'video[data-autoplay]:not([data-watched])' ).forEach( function ( v ) {
			v.setAttribute( 'data-watched', '' );
			vio.observe( v );
		} );
	}

	function initWall( wall ) {
		if ( wall.gobotdpWall ) {
			return;
		}
		wall.gobotdpWall = true;
		var grid = wall.querySelector( '.gobotdp-wl__grid' );
		if ( ! grid ) {
			return;
		}
		watchVideos( wall );
		var more = wall.querySelector( '.gobotdp-wl__more' );
		if ( more ) {
			more.addEventListener( 'click', function () {
				var later = grid.querySelectorAll( '.is-later' );
				if ( ! later.length || more.classList.contains( 'is-busy' ) ) {
					return;
				}
				// The wall grows smoothly to its new height while the new cards rise in one by one.
				var h0 = grid.offsetHeight, slow = ! window.matchMedia || ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
				Array.prototype.slice.call( later, 0, 24 ).forEach( function ( li, k ) {
					li.style.setProperty( '--k', k );
					li.classList.remove( 'is-later' );
					li.classList.add( 'is-fresh' );
				} );
				watchVideos( wall );
				if ( slow ) {
					var h1 = grid.scrollHeight;
					more.classList.add( 'is-busy' );
					grid.style.height = h0 + 'px';
					grid.style.overflow = 'hidden';
					grid.offsetHeight; // eslint-disable-line no-unused-expressions
					grid.style.height = h1 + 'px';
					setTimeout( function () {
						grid.style.height = '';
						grid.style.overflow = '';
						more.classList.remove( 'is-busy' );
					}, 760 );
				}
				if ( later.length <= 24 ) {
					var wrap = more.parentNode;
					wrap.style.transition = 'opacity .4s';
					wrap.style.opacity = '0';
					setTimeout( function () {
						wrap.remove();
					}, slow ? 420 : 0 );
				}
			} );
		}
		// Times stay current ("4m" becomes "5m").
		setInterval( function () {
			wall.querySelectorAll( '[data-ago]' ).forEach( function ( t ) {
				t.textContent = ago( t.getAttribute( 'datetime' ) );
			} );
		}, 30000 );
		// New posts arrive while the page is open: a pill offers them, then they slide in at the top.
		var fresh = wall.querySelector( '.gobotdp-wl__fresh' ), waiting = [];
		function known() {
			var ids = {};
			slidesOf( wall ).forEach( function ( x ) {
				ids[ x.id ] = 1;
			} );
			return ids;
		}
		function check() {
			if ( document.hidden || ! CFG.rest ) {
				return;
			}
			fetch( CFG.rest + wall.getAttribute( 'data-show' ) + '?_=' + Date.now(), { cache: 'no-store' } ).then( function ( r ) {
				return r.ok ? r.json() : null;
			} ).then( function ( j ) {
				if ( ! j || ! j.slides ) {
					return;
				}
				var ids = known(), seen = {};
				waiting = j.slides.filter( function ( x ) {
					if ( ! x.id || ids[ x.id ] || ( x.group && seen[ x.group ] ) ) {
						return false;
					}
					if ( x.group ) {
						seen[ x.group ] = 1;
					}
					return true;
				} );
				if ( waiting.length && fresh ) {
					fresh.textContent = 1 === waiting.length ? ( T.fresh1 || '1 new post' ) : fmt( T.fresh || '%d new posts', waiting.length );
					fresh.hidden = false;
					requestAnimationFrame( function () {
						fresh.classList.add( 'is-in' );
					} );
				}
			} ).catch( function () {} );
		}
		if ( fresh ) {
			fresh.addEventListener( 'click', function () {
				var all = slidesOf( wall );
				waiting.slice().reverse().forEach( function ( sl, k ) {
					all.push( sl );
					var li = tileFor( sl, all.length - 1 );
					li.style.setProperty( '--k', waiting.length - 1 - k );
					grid.insertBefore( li, grid.firstChild );
				} );
				wall.setAttribute( 'data-slides', JSON.stringify( all ) );
				waiting = [];
				fresh.classList.remove( 'is-in' );
				setTimeout( function () {
					fresh.hidden = true;
				}, 300 );
				watchVideos( wall );
				grid.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'start' } );
			} );
		}
		setInterval( check, 30000 );
	}

	function boot() {
		document.querySelectorAll( '[data-gobotdp-social][data-wall]' ).forEach( initWall );
	}

	window.gobotdpSocialBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
