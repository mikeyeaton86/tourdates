/* Laminate Tour Dates — front end. No dependencies. */
( function () {
	'use strict';
	var cfg = window.LAMTD || { rest: '/wp-json/laminate/v1/', nonce: '', i18n: {} };
	var t = function ( k ) {
		return ( cfg.i18n && cfg.i18n[ k ] ) || k;
	};
	var $$ = function ( root, sel ) {
		return Array.prototype.slice.call( root.querySelectorAll( sel ) );
	};

	function post( path, body ) {
		return fetch( cfg.rest + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( body || {} ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw j;
				}
				return j;
			} );
		} );
	}

	/* ---------- Tour list: chips, location, filters ---------- */
	function initList( list ) {
		var rows = $$( list, '.lamtd-row' );
		var state = { chip: '', loc: '', fx: {} };
		var count = list.querySelector( '[data-lamtd-count]' );
		var none = list.querySelector( '[data-lamtd-none]' );
		var drawer = list.querySelector( '[data-lamtd-drawer]' );
		var openBtn = list.querySelector( '[data-lamtd-open]' );
		var fxCount = list.querySelector( '[data-lamtd-fxcount]' );

		// Long tours: rows out of view pause their looping animations, so hundreds of dates stay smooth.
		if ( rows.length > 40 && window.IntersectionObserver ) {
			var offIO = new window.IntersectionObserver( function ( es ) {
				es.forEach( function ( e ) {
					e.target.classList.toggle( 'lamtd-row--off', ! e.isIntersecting );
				} );
			}, { rootMargin: '300px 0px' } );
			rows.forEach( function ( r ) {
				offIO.observe( r );
			} );
		}

		// Add-ons can add their own filters: list.lamtdTests is a map of name => { test( row ), on() , clear() }.
		list.lamtdTests = list.lamtdTests || {};
		function matches( row ) {
			var d = row.dataset;
			for ( var x in list.lamtdTests ) {
				if ( list.lamtdTests[ x ].on() && ! list.lamtdTests[ x ].test( row ) ) {
					return false;
				}
			}
			if ( state.chip && d.tour !== state.chip ) {
				return false;
			}
			if ( state.loc ) {
				var kind = state.loc.charAt( 0 ), val = state.loc.slice( 2 );
				if ( kind === 'r' && d.region !== val ) {
					return false;
				}
				if ( kind === 'c' && d.country !== val ) {
					return false;
				}
			}
			for ( var g in state.fx ) {
				var picks = state.fx[ g ];
				if ( ! picks.length ) {
					continue;
				}
				if ( g === 'access' ) {
					var have = ( d.access || '' ).split( ' ' );
					for ( var i = 0; i < picks.length; i++ ) {
						if ( have.indexOf( picks[ i ] ) === -1 ) {
							return false;
						}
					}
				} else if ( g === 'price' ) {
					if ( d.price === '' ) {
						return false;
					}
					var max = Math.max.apply( null, picks.map( Number ) );
					if ( Number( d.price ) > max ) {
						return false;
					}
				} else if ( picks.indexOf( d[ g ] ) === -1 ) {
					return false;
				}
			}
			return true;
		}

		function apply() {
			var n = 0;
			rows.forEach( function ( r ) {
				var ok = matches( r );
				r.hidden = ! ok;
				if ( ok ) {
					n++;
				}
			} );
			var picks = 0;
			for ( var g in state.fx ) {
				picks += state.fx[ g ].length;
			}
			var extra = 0;
			for ( var x in list.lamtdTests ) {
				if ( list.lamtdTests[ x ].on() ) {
					extra++;
				}
			}
			var filtered = !! ( state.chip || state.loc || picks || extra );
			if ( count ) {
				count.textContent = n === 1 ? t( 'result' ) : t( 'results' ).replace( '%d', n );
			}
			if ( none ) {
				none.hidden = n !== 0;
			}
			if ( fxCount ) {
				fxCount.hidden = ! picks;
				fxCount.textContent = picks;
			}
			$$( list, '[data-lamtd-clear]' ).forEach( function ( b ) {
				if ( b.closest( '.lamtd-bar' ) ) {
					b.hidden = ! filtered;
				}
			} );
			var show = list.querySelector( '[data-lamtd-showbtn]' );
			if ( show ) {
				show.textContent = ( n === 1 ? t( 'result' ) : t( 'results' ).replace( '%d', n ) );
			}
		}

		$$( list, '[data-lamtd-chip]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state.chip = b.getAttribute( 'data-lamtd-chip' );
				$$( list, '[data-lamtd-chip]' ).forEach( function ( o ) {
					var on = o === b;
					o.classList.toggle( 'is-on', on );
					o.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				} );
				apply();
			} );
		} );
		// Arriving from a show page's breadcrumb (?tour=slug) opens that tour.
		try {
			var wantTour = new URLSearchParams( window.location.search ).get( 'tour' );
			var wantBtn = wantTour && list.querySelector( '[data-lamtd-chip="' + wantTour.replace( /[^a-z0-9_-]/gi, '' ) + '"]' );
			if ( wantBtn ) {
				wantBtn.click();
			}
		} catch ( err ) {}

		var dd = list.querySelector( '[data-lamtd-dd]' );
		if ( dd ) {
			var ddBtn = dd.querySelector( '[data-lamtd-ddbtn]' ), menu = dd.querySelector( '[data-lamtd-ddmenu]' ), val = dd.querySelector( '[data-lamtd-ddval]' );
			var close = function () {
				menu.hidden = true;
				ddBtn.setAttribute( 'aria-expanded', 'false' );
			};
			ddBtn.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				menu.hidden = ! menu.hidden;
				ddBtn.setAttribute( 'aria-expanded', menu.hidden ? 'false' : 'true' );
			} );
			document.addEventListener( 'click', function ( e ) {
				if ( ! dd.contains( e.target ) ) {
					close();
				}
			} );
			dd.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					close();
					ddBtn.focus();
				}
			} );
			$$( dd, '[data-lamtd-loc]' ).forEach( function ( o ) {
				o.addEventListener( 'click', function () {
					state.loc = o.getAttribute( 'data-lamtd-loc' );
					$$( dd, '[data-lamtd-loc]' ).forEach( function ( x ) {
						x.classList.toggle( 'is-on', x === o );
					} );
					val.textContent = state.loc ? o.firstChild.textContent.trim() : t( 'all' );
					close();
					apply();
				} );
			} );
		}

		if ( drawer && openBtn ) {
			var lastFocus = null;
			var openD = function () {
				lastFocus = document.activeElement;
				drawer.hidden = false;
				openBtn.setAttribute( 'aria-expanded', 'true' );
				var first = drawer.querySelector( 'input, button' );
				if ( first ) {
					first.focus();
				}
			};
			var closeD = function () {
				drawer.hidden = true;
				openBtn.setAttribute( 'aria-expanded', 'false' );
				if ( lastFocus ) {
					lastFocus.focus();
				}
			};
			openBtn.addEventListener( 'click', openD );
			$$( drawer, '[data-lamtd-close]' ).forEach( function ( b ) {
				b.addEventListener( 'click', closeD );
			} );
			drawer.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					closeD();
				}
			} );
			$$( drawer, '[data-lamtd-group]' ).forEach( function ( fs ) {
				var g = fs.getAttribute( 'data-lamtd-group' );
				$$( fs, 'input' ).forEach( function ( inp ) {
					inp.addEventListener( 'change', function () {
						state.fx[ g ] = $$( fs, 'input:checked' ).map( function ( x ) {
							return x.value;
						} );
						apply();
					} );
				} );
			} );
		}

		$$( list, '[data-lamtd-clear]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state = { chip: '', loc: '', fx: {} };
				$$( list, '[data-lamtd-chip]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
					o.setAttribute( 'aria-pressed', i === 0 ? 'true' : 'false' );
				} );
				$$( list, '[data-lamtd-loc]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
				} );
				var v = list.querySelector( '[data-lamtd-ddval]' );
				if ( v ) {
					v.textContent = t( 'all' );
				}
				$$( list, '.lamtd-fx input' ).forEach( function ( i ) {
					i.checked = false;
				} );
				for ( var x in list.lamtdTests ) {
					list.lamtdTests[ x ].clear();
				}
				apply();
			} );
		} );

		list.lamtdApply = apply;
		if ( count ) {
			apply();
		}
		list.dispatchEvent( new CustomEvent( 'lamtd:list', { bubbles: true } ) );
	}

	/* ---------- Passcode ---------- */
	function initCode( form ) {
		var err = form.querySelector( '[data-lamtd-err]' );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = form.querySelector( 'button' );
			btn.disabled = true;
			post( 'unlock', { code: form.code.value } )
				.then( function () {
					window.location.reload();
				} )
				.catch( function ( j ) {
					err.hidden = false;
					err.textContent = ( j && j.message ) || t( 'wrongCode' );
					btn.disabled = false;
				} );
		} );
	}

	/* ---------- Countdown ---------- */
	function initCountdown( box ) {
		var end = Number( box.getAttribute( 'data-lamtd-countdown' ) );
		var out = box.querySelector( '[data-lamtd-cd]' );
		var pad = function ( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		};
		var tick = function () {
			var s = Math.max( 0, Math.floor( ( end - Date.now() ) / 1000 ) );
			if ( ! s ) {
				out.textContent = t( 'onsale' );
				clearInterval( timer );
				return;
			}
			var d = Math.floor( s / 86400 ), h = Math.floor( ( s % 86400 ) / 3600 ), m = Math.floor( ( s % 3600 ) / 60 ), x = s % 60;
			out.textContent = ( d ? d + t( 'days' ) + ' ' : '' ) + pad( h ) + t( 'hours' ) + ' ' + pad( m ) + t( 'mins' ) + ' ' + pad( x ) + t( 'secs' );
		};
		var timer = setInterval( tick, 1000 );
		tick();
	}

	/* ---------- I'm going ---------- */
	function initGoing( btn ) {
		var id = btn.getAttribute( 'data-lamtd-going' );
		var key = 'lamtd_going_' + id;
		var n = btn.querySelector( '[data-lamtd-going-n]' );
		var label = btn.querySelector( '[data-lamtd-going-label]' );
		var orig = label.textContent;
		var set = function ( on ) {
			btn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			label.textContent = on ? t( 'going' ) : orig;
		};
		var mine = false;
		try {
			mine = window.localStorage.getItem( key ) === '1';
		} catch ( e ) {}
		set( mine );
		btn.addEventListener( 'click', function () {
			var undo = btn.getAttribute( 'aria-pressed' ) === 'true';
			btn.disabled = true;
			post( 'going/' + id, { undo: undo } )
				.then( function ( j ) {
					n.textContent = Number( j.count ).toLocaleString();
					if ( btn.classList.contains( 'lamtd-show__going' ) ) {
						n.hidden = ! j.count;
					}
					set( j.going );
					try {
						if ( j.going ) {
							window.localStorage.setItem( key, '1' );
							window.localStorage.setItem( 'lamtd_nudge', '1' );
						} else {
							window.localStorage.removeItem( key );
						}
					} catch ( e ) {}
					if ( j.going ) {
						goingToast( btn );
					}
				} )
				.catch( function () {} )
				.then( function () {
					btn.disabled = false;
				} );
		} );
	}

	/* ---------- After "I'm going": offer the share card ---------- */
	function goingToast( btn ) {
		var old = document.querySelector( '.lamtd-toast' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		var card = {};
		try {
			var base = btn.closest( '[data-lamtd-card-base]' );
			card = Object.assign( {}, base ? JSON.parse( base.getAttribute( 'data-lamtd-card-base' ) ) : {}, JSON.parse( btn.getAttribute( 'data-card' ) || '{}' ) );
		} catch ( e ) {}
		var root = btn.closest( '.lamtd' );
		var box = document.createElement( 'div' );
		box.className = 'lamtd lamtd-toast ' + ( root ? root.className.replace( /\blamtd(-list|-single)?\b/g, '' ) : '' );
		box.setAttribute( 'role', 'status' );
		box.innerHTML = '<span class="lamtd-toast__ic" aria-hidden="true"></span><p></p><div class="lamtd-toast__btns"><button type="button" class="lamtd-btn" data-a="share"></button><button type="button" class="lamtd-link" data-a="no"></button></div>';
		box.querySelector( 'p' ).textContent = t( 'goingNow' );
		var share = box.querySelector( '[data-a="share"]' ), no = box.querySelector( '[data-a="no"]' );
		share.textContent = t( 'shareCard' );
		no.textContent = t( 'notNow' );
		var timer;
		var close = function () {
			clearTimeout( timer );
			box.classList.add( 'is-out' );
			setTimeout( function () {
				if ( box.parentNode ) {
					box.parentNode.removeChild( box );
				}
			}, 250 );
		};
		if ( card.venue ) {
			share.setAttribute( 'data-card', JSON.stringify( card ) );
			share.setAttribute( 'data-title', btn.getAttribute( 'data-title' ) || card.venue );
			share.setAttribute( 'data-url', btn.getAttribute( 'data-url' ) || location.href );
			initShare( share );
			share.addEventListener( 'click', close );
		} else {
			share.addEventListener( 'click', function () {
				if ( navigator.share ) {
					navigator.share( { title: document.title, url: btn.getAttribute( 'data-url' ) || location.href } ).catch( function () {} );
				}
				close();
			} );
		}
		no.addEventListener( 'click', close );
		document.body.appendChild( box );
		timer = setTimeout( close, 12000 );
		box.addEventListener( 'pointerenter', function () {
			clearTimeout( timer );
		} );
	}

	/* ---------- Prompt above the list ---------- */
	function initNudge( el ) {
		var seen = false;
		try {
			seen = window.localStorage.getItem( 'lamtd_nudge' ) === '1';
		} catch ( e ) {}
		if ( seen ) {
			return;
		}
		el.hidden = false;
		var list = el.closest( '.lamtd-list' );
		var first = list && list.querySelector( '.lamtd-row:not([hidden]) .lamtd-going' );
		var done = function () {
			el.hidden = true;
			if ( first ) {
				first.classList.remove( 'is-nudge' );
			}
		};
		if ( first ) {
			first.classList.add( 'is-nudge' );
		}
		el.querySelector( '[data-lamtd-nudge-x]' ).addEventListener( 'click', function () {
			done();
			try {
				window.localStorage.setItem( 'lamtd_nudge', '1' );
			} catch ( e ) {}
		} );
		if ( list ) {
			list.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.lamtd-going' ) ) {
					done();
				}
			} );
		}
	}

	/* ---------- Share card ---------- */
	function rr( ctx, x, y, w, h, r ) {
		ctx.beginPath();
		ctx.moveTo( x + r, y );
		ctx.arcTo( x + w, y, x + w, y + h, r );
		ctx.arcTo( x + w, y + h, x, y + h, r );
		ctx.arcTo( x, y + h, x, y, r );
		ctx.arcTo( x, y, x + w, y, r );
		ctx.closePath();
	}
	function wrap( ctx, text, x, y, maxW, lh, maxLines ) {
		var words = String( text ).split( ' ' ), line = '', lines = [];
		words.forEach( function ( w ) {
			var test = line ? line + ' ' + w : w;
			if ( ctx.measureText( test ).width > maxW && line ) {
				lines.push( line );
				line = w;
			} else {
				line = test;
			}
		} );
		lines.push( line );
		lines = lines.slice( 0, maxLines );
		lines.forEach( function ( l, i ) {
			ctx.fillText( l, x, y + i * lh );
		} );
		return y + lines.length * lh;
	}
	function drawMark( ctx, x, y, s ) {
		var k = s / 100, g;
		ctx.save();
		ctx.translate( x, y );
		ctx.scale( k, k );
		rr( ctx, 0, 0, 100, 100, 26 );
		ctx.save();
		ctx.clip();
		g = ctx.createLinearGradient( 0, 0, 100, 100 );
		g.addColorStop( 0, '#FF6B6B' );
		g.addColorStop( 0.35, '#FFC93C' );
		g.addColorStop( 0.65, '#7AE582' );
		g.addColorStop( 1, '#4CC9F0' );
		ctx.fillStyle = g;
		ctx.fillRect( 0, 0, 100, 100 );
		[ [ 15, 10, '255,94,126', 0.9 ], [ 95, 95, '123,140,255', 0.85 ] ].forEach( function ( r ) {
			var rg = ctx.createRadialGradient( r[0], r[1], 0, r[0], r[1], 70 );
			rg.addColorStop( 0, 'rgba(' + r[2] + ',' + r[3] + ')' );
			rg.addColorStop( 1, 'rgba(' + r[2] + ',0)' );
			ctx.fillStyle = rg;
			ctx.fillRect( 0, 0, 100, 100 );
		} );
		ctx.restore();
		ctx.fillStyle = '#fff';
		ctx.fill( new Path2D( 'M37.35 13.2H62.65A11.5 11.5 0 0 1 74.15 24.7V75.3A11.5 11.5 0 0 1 62.65 86.8H37.35A11.5 11.5 0 0 1 25.85 75.3V24.7A11.5 11.5 0 0 1 37.35 13.2ZM44.6 21.25H55.4A2.65 2.65 0 0 1 55.4 26.54H44.6A2.65 2.65 0 0 1 44.6 21.25ZM37.35 36.2H45.4V67.25H62.65V75.3H37.35Z' ), 'evenodd' );
		ctx.restore();
	}
	function drawCard( d, font, photo ) {
		var W = 1080, H = 1920, P = 90;
		var c = document.createElement( 'canvas' );
		c.width = W;
		c.height = H;
		var ctx = c.getContext( '2d' );
		ctx.fillStyle = d.bg;
		ctx.fillRect( 0, 0, W, H );
		var grad = ctx.createLinearGradient( 0, 0, W, 0 );
		var stops = d.grad && d.grad.length ? d.grad : [ '#FF6B6B', '#FFC93C', '#4CC9F0', '#7B3FD6' ];
		stops.forEach( function ( col, i ) {
			grad.addColorStop( i / ( stops.length - 1 ), col );
		} );
		ctx.fillStyle = grad;
		ctx.fillRect( 0, 0, W, 14 );
		var top = 150;
		if ( photo ) {
			var ph = 760;
			ctx.save();
			rr( ctx, P, top, W - 2 * P, ph, 40 );
			ctx.clip();
			var r = Math.max( ( W - 2 * P ) / photo.width, ph / photo.height );
			var pw = photo.width * r, phh = photo.height * r;
			ctx.drawImage( photo, P + ( W - 2 * P - pw ) / 2, top + ( ph - phh ) / 2, pw, phh );
			ctx.restore();
			top += ph + 90;
		} else {
			ctx.fillStyle = d.surface;
			rr( ctx, P, top, W - 2 * P, 520, 40 );
			ctx.fill();
			ctx.fillStyle = grad;
			ctx.globalAlpha = 0.9;
			ctx.beginPath();
			ctx.arc( W / 2, top + 420, 260, Math.PI, 0 );
			ctx.lineWidth = 46;
			ctx.strokeStyle = grad;
			ctx.lineCap = 'round';
			ctx.stroke();
			ctx.globalAlpha = 1;
			top += 520 + 90;
		}
		ctx.textBaseline = 'alphabetic';
		if ( d.kicker ) {
			ctx.fillStyle = d.dot;
			ctx.beginPath();
			ctx.arc( P + 14, top - 14, 14, 0, Math.PI * 2 );
			ctx.fill();
			ctx.fillStyle = d.muted;
			ctx.font = '700 40px ' + font;
			ctx.fillText( String( d.kicker ).toUpperCase(), P + 46, top );
			top += 40;
		}
		ctx.fillStyle = d.text;
		ctx.font = '800 150px ' + font;
		top = wrap( ctx, d.head, P, top + 140, W - 2 * P, 150, 2 );
		ctx.font = '700 64px ' + font;
		top = wrap( ctx, d.venue, P, top + 40, W - 2 * P, 74, 2 );
		ctx.fillStyle = d.muted;
		ctx.font = '500 46px ' + font;
		ctx.fillText( d.place, P, top + 20 );
		ctx.fillStyle = d.accent;
		var ds = 46;
		do {
			ctx.font = '700 ' + ds + 'px ' + font;
			ds -= 2;
		} while ( ds > 24 && ctx.measureText( d.date ).width > W - 2 * P );
		ctx.fillText( d.date, P, top + 90 );
		ctx.fillStyle = d.text;
		ctx.font = '700 44px ' + font;
		ctx.fillText( d.artist, P, H - 150 );
		ctx.fillStyle = d.muted;
		ctx.font = '500 34px ' + font;
		ctx.fillText( d.site, P, H - 100 );
		if ( d.mark ) {
			ctx.font = '700 32px ' + font;
			var tw = ctx.measureText( 'Laminate' ).width, bw = 60 + 14 + tw + 28, bx = W - P - bw, by = H - 150;
			ctx.fillStyle = 'rgba(255,255,255,.12)';
			rr( ctx, bx, by, bw, 76, 38 );
			ctx.fill();
			drawMark( ctx, bx + 10, by + 10, 56 );
			ctx.fillStyle = d.text;
			ctx.fillText( 'Laminate', bx + 10 + 56 + 14, by + 50 );
		}
		return c;
	}
	function initShare( btn ) {
		var d;
		try {
			d = JSON.parse( btn.getAttribute( 'data-card' ) || '{}' );
		} catch ( e ) {
			d = {};
		}
		var L = d.labels || {};
		btn.addEventListener( 'click', function () {
			var root = btn.closest( '.lamtd' ) || document.body;
			var font = getComputedStyle( root ).getPropertyValue( '--lamtd-font-head' ).trim();
			if ( ! font || font === 'inherit' ) {
				font = getComputedStyle( root ).fontFamily || 'sans-serif';
			}
			var go = function ( photo ) {
				var canvas = drawCard( d, font, photo );
				openModal( canvas );
			};
			var ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
			ready.then( function () {
				if ( d.photo ) {
					var img = new Image();
					img.onload = function () {
						go( img );
					};
					img.onerror = function () {
						go( null );
					};
					img.src = d.photo;
				} else {
					go( null );
				}
			} );
		} );

		function openModal( canvas ) {
			var url = canvas.toDataURL( 'image/png' );
			var m = document.createElement( 'div' );
			m.className = 'lamtd lamtd-modal';
			m.setAttribute( 'role', 'dialog' );
			m.setAttribute( 'aria-modal', 'true' );
			m.setAttribute( 'aria-label', L.title || 'Share card' );
			m.innerHTML = '<div class="lamtd-modal__box"><img class="lamtd-modal__img" alt=""><div class="lamtd-modal__side"><p class="lamtd-modal__t"></p><p class="lamtd-modal__n"></p><div class="lamtd-modal__btns"><button type="button" class="lamtd-btn" data-a="share"></button><a class="lamtd-btn lamtd-btn--line" data-a="download"></a><button type="button" class="lamtd-btn lamtd-btn--line" data-a="copy"></button><button type="button" class="lamtd-btn lamtd-btn--line" data-a="close"></button></div></div></div>';
			m.querySelector( 'img' ).src = url;
			m.querySelector( 'img' ).alt = ( d.head || '' ) + ' · ' + ( d.venue || '' );
			m.querySelector( '.lamtd-modal__t' ).textContent = L.title || 'Your share card';
			m.querySelector( '.lamtd-modal__n' ).textContent = L.note || '';
			var bShare = m.querySelector( '[data-a="share"]' ), bDl = m.querySelector( '[data-a="download"]' ), bCopy = m.querySelector( '[data-a="copy"]' ), bClose = m.querySelector( '[data-a="close"]' );
			bShare.textContent = L.share || 'Share';
			bDl.textContent = L.download || 'Download';
			bCopy.textContent = L.copy || 'Copy link';
			bClose.textContent = L.close || 'Close';
			bDl.href = url;
			bDl.download = d.file || 'share-card.png';
			var last = document.activeElement;
			var close = function () {
				m.remove();
				document.removeEventListener( 'keydown', onKey );
				if ( last ) {
					last.focus();
				}
			};
			var onKey = function ( e ) {
				if ( e.key === 'Escape' ) {
					close();
				}
			};
			document.addEventListener( 'keydown', onKey );
			bClose.addEventListener( 'click', close );
			m.addEventListener( 'click', function ( e ) {
				if ( e.target === m ) {
					close();
				}
			} );
			bCopy.addEventListener( 'click', function () {
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( btn.getAttribute( 'data-url' ) ).then( function () {
						bCopy.textContent = L.copied || 'Copied';
					} );
				}
			} );
			var canFile = false;
			canvas.toBlob( function ( blob ) {
				if ( ! blob || ! navigator.canShare ) {
					return;
				}
				var file = new File( [ blob ], d.file || 'share-card.png', { type: 'image/png' } );
				canFile = navigator.canShare( { files: [ file ] } );
				bShare.onclick = function () {
					var data = canFile ? { files: [ file ], url: btn.getAttribute( 'data-url' ) } : { title: btn.getAttribute( 'data-title' ), url: btn.getAttribute( 'data-url' ) };
					navigator.share( data ).catch( function () {} );
				};
			} );
			if ( ! navigator.share ) {
				bShare.hidden = true;
			} else {
				bShare.onclick = function () {
					navigator.share( { title: btn.getAttribute( 'data-title' ), url: btn.getAttribute( 'data-url' ) } ).catch( function () {} );
				};
			}
			document.body.appendChild( m );
			( bShare.hidden ? bDl : bShare ).focus();
		}
	}

	/* ---------- Photo lightbox ----------
	 * Opens by growing out of the tapped photo, swipes between photos (following the finger),
	 * and closes by shrinking back into its photo, or by flicking the photo up or down.
	 */
	function initPhotos( ul ) {
		var links = $$( ul, 'a[data-credit]' ), box = ul.parentNode, head = box && box.querySelector( '.lamtd-gallery__nav' );
		// From the band / From fans tabs.
		$$( box, '.lamtd-gallery__tabs button' ).forEach( function ( b, i, all ) {
			b.addEventListener( 'click', function () {
				var tag = b.getAttribute( 'data-tag' );
				all.forEach( function ( o ) {
					o.setAttribute( 'aria-pressed', o === b ? 'true' : 'false' );
				} );
				$$( ul, ':scope > li' ).forEach( function ( li ) {
					li.classList.toggle( 'is-out', !! tag && li.getAttribute( 'data-tag' ) !== tag );
				} );
				if ( tag ) {
					ul.classList.add( 'is-all' );
				}
				var more = box.querySelector( '[data-lamtd-photos-all]' );
				if ( more ) {
					more.hidden = ul.classList.contains( 'is-all' );
				}
			} );
		} );
		var all = box && box.querySelector( '[data-lamtd-photos-all]' );
		if ( all ) {
			all.addEventListener( 'click', function () {
				ul.classList.add( 'is-all' );
				all.hidden = true;
			} );
		}
		// Swipeable strip: the arrow buttons scroll it by most of a screen.
		if ( head ) {
			$$( head, 'button' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () {
					ul.scrollBy( { left: +b.getAttribute( 'data-dir' ) * ul.clientWidth * 0.8, behavior: 'smooth' } );
				} );
			} );
		}
		links.forEach( function ( a, i ) {
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var vis = links.filter( function ( l ) {
					var li = l.closest( 'li' );
					return ! li.classList.contains( 'is-out' ) && ( ! li.classList.contains( 'is-more' ) || ul.classList.contains( 'is-all' ) || ! ul.closest( '.lamtd--gallery-flow' ) );
				} );
				openLightbox( vis, Math.max( 0, vis.indexOf( a ) ) );
			} );
		} );
	}
	/* ---------- A video on a show page ----------
	 * Nothing is asked of YouTube or Vimeo until a fan taps play. A video file plays silently
	 * in its tile while it's on screen.
	 */
	function initVideo( btn ) {
		var kind = btn.getAttribute( 'data-lamtd-video' ), src = btn.getAttribute( 'data-src' ), loop = btn.querySelector( 'video' );
		var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( loop && ! still && 'IntersectionObserver' in window && ! ( navigator.connection && navigator.connection.saveData ) ) {
			new IntersectionObserver( function ( es ) {
				loop.muted = true;
				if ( es[ 0 ].isIntersecting ) {
					var p = loop.play();
					if ( p && p.catch ) {
						p.catch( function () {} );
					}
				} else {
					loop.pause();
				}
			}, { threshold: 0.4 } ).observe( loop );
		}
		btn.addEventListener( 'click', function () {
			var d = document.createElement( 'dialog' ), x = document.createElement( 'button' ), v = document.createElement( 'file' === kind ? 'video' : 'iframe' );
			d.className = 'lamtd-vid';
			d.setAttribute( 'aria-label', btn.textContent.trim() );
			x.type = 'button';
			x.className = 'lamtd-vid__x';
			x.setAttribute( 'aria-label', t( 'close' ) );
			x.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>';
			if ( 'file' === kind ) {
				v.controls = v.autoplay = v.playsInline = true;
			} else {
				v.allow = 'autoplay; fullscreen; picture-in-picture';
				v.allowFullscreen = true;
				v.referrerPolicy = 'strict-origin-when-cross-origin';
				v.title = btn.textContent.trim();
			}
			v.src = src;
			// The button first: it takes the focus, so Escape works while a video service has the frame.
			d.append( x, v );
			document.body.appendChild( d );
			d.addEventListener( 'close', function () {
				d.remove();
				btn.focus( { preventScroll: true } );
			} );
			d.addEventListener( 'click', function ( e ) {
				if ( e.target === d || x.contains( e.target ) ) {
					d.close();
				}
			} );
			d.showModal();
		} );
	}

	/* ---------- Showcase: the band's photos from a past show as a cinematic slideshow ----------
	 * One photo fills the stage; the next one sweeps, glides or dissolves in (style setting sc_fx)
	 * while the current one drifts away. Story-style bars time each photo; it pauses on hover,
	 * keyboard focus, off screen, in a background tab and while the lightbox is open.
	 */
	function initShowcase( sec ) {
		var stage = sec.querySelector( '.lamtd-sc__stage' ), ul = sec.querySelector( '.lamtd-photos' );
		if ( ! stage || ! ul ) {
			return;
		}
		var bars = sec.querySelector( '.lamtd-sc__bars' ), strip = sec.querySelector( '.lamtd-sc__strip' );
		var count = sec.querySelector( '.lamtd-sc__count b' ), total = sec.querySelector( '.lamtd-sc__count span' );
		var pauseBtn = sec.querySelector( '.lamtd-sc__pause' ), root = sec.closest( '.lamtd' ) || sec;
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var auto = 'off' !== sec.getAttribute( 'data-auto' ) && ! reduce;
		var fx = ( root.className.match( /lamtd--sc-(wipe|slide|fade)/ ) || [ 0, 'wipe' ] )[ 1 ];
		var EASE = 'cubic-bezier(.77,0,.18,1)';
		var all = $$( ul, ':scope > li' ), slides = [], idx = 0, anims = [], why = {};
		var pad = function ( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		};
		all.forEach( function ( li, i ) {
			var img = li.querySelector( 'img' );
			if ( img ) {
				li.style.setProperty( '--bg', 'url("' + ( img.currentSrc || img.src ).replace( /"/g, '%22' ) + '")' );
				img.addEventListener( 'load', function () {
					li.style.setProperty( '--bg', 'url("' + ( img.currentSrc || img.src ).replace( /"/g, '%22' ) + '")' );
				} );
			}
			// Photos zoom towards the point the artist chose, or else to a different side each time.
			if ( ! li.hasAttribute( 'data-focus' ) ) {
				li.style.setProperty( '--kx', [ 30, 70, 50, 25, 75 ][ i % 5 ] + '%' );
			}
		} );
		sec.classList.add( 'is-ready' );
		if ( ! auto ) {
			sec.classList.add( 'is-manual' );
		}
		if ( strip ) {
			strip.removeAttribute( 'aria-hidden' );
		}
		function paused() {
			return Object.keys( why ).some( function ( k ) {
				return why[ k ];
			} );
		}
		function hold( k, on ) {
			why[ k ] = !! on;
			sec.classList.toggle( 'is-paused', paused() );
		}
		function build() {
			slides = all.filter( function ( li ) {
				return ! li.classList.contains( 'is-out' );
			} );
			sec.classList.toggle( 'is-single', slides.length < 2 );
			if ( total ) {
				total.textContent = pad( slides.length );
			}
			if ( bars ) {
				bars.innerHTML = slides.map( function () {
					return '<i><b></b></i>';
				} ).join( '' );
				$$( bars, 'b' ).forEach( function ( b ) {
					b.addEventListener( 'animationend', function () {
						if ( b.parentNode.classList.contains( 'is-now' ) && auto ) {
							go( idx + 1, 1 );
						}
					} );
				} );
			}
			if ( strip ) {
				strip.innerHTML = '';
				slides.forEach( function ( li, i ) {
					var src = li.querySelector( 'img' ), b = document.createElement( 'button' ), im = document.createElement( 'img' );
					b.type = 'button';
					b.className = 'lamtd-sc__thumb';
					b.setAttribute( 'aria-label', t( 'photoN' ).replace( '%1$s', i + 1 ).replace( '%2$s', slides.length ) );
					if ( src ) {
						im.alt = '';
						im.loading = 'lazy';
						im.decoding = 'async';
						if ( src.getAttribute( 'srcset' ) ) {
							im.setAttribute( 'srcset', src.getAttribute( 'srcset' ) );
							im.sizes = '120px';
						}
						im.src = src.getAttribute( 'src' );
						im.style.objectPosition = li.style.getPropertyValue( '--fx' ) + ' ' + li.style.getPropertyValue( '--fy' );
						b.appendChild( im );
					}
					b.addEventListener( 'click', function () {
						go( i, i < idx ? -1 : 1 );
					} );
					strip.appendChild( b );
				} );
			}
		}
		function mark() {
			all.forEach( function ( li ) {
				li.classList.toggle( 'is-on', li === slides[ idx ] );
				li.setAttribute( 'aria-hidden', li === slides[ idx ] ? 'false' : 'true' );
				var a = li.querySelector( 'a' );
				if ( a ) {
					a.tabIndex = li === slides[ idx ] ? 0 : -1;
				}
			} );
			if ( bars ) {
				$$( bars, 'i' ).forEach( function ( i, n ) {
					i.classList.remove( 'is-now' );
					i.classList.toggle( 'is-done', n < idx );
				} );
				var now = bars.children[ idx ];
				if ( now ) {
					void now.offsetWidth; // restart the bar's timer
					now.classList.add( 'is-now' );
				}
			}
			if ( count ) {
				count.textContent = pad( idx + 1 );
				count.classList.remove( 'is-tick' );
				void count.offsetWidth;
				count.classList.add( 'is-tick' );
			}
			if ( strip ) {
				$$( strip, 'button' ).forEach( function ( b, n ) {
					b.classList.toggle( 'is-on', n === idx );
					if ( n === idx ) {
						b.setAttribute( 'aria-current', 'true' );
						var br = b.getBoundingClientRect(), sr = strip.getBoundingClientRect();
						var l = strip.scrollLeft + br.left - sr.left - ( sr.width - br.width ) / 2;
						strip.scrollTo( { left: Math.max( 0, l ), behavior: reduce ? 'auto' : 'smooth' } );
					} else {
						b.removeAttribute( 'aria-current' );
					}
				} );
			}
		}
		function settle() {
			anims.forEach( function ( a ) {
				a.finish();
			} );
			anims = [];
		}
		function go( to, dir ) {
			var n = slides.length;
			if ( n < 2 ) {
				return;
			}
			to = ( ( to % n ) + n ) % n;
			if ( to === idx ) {
				return;
			}
			settle();
			var from = slides[ idx ], next = slides[ to ], w = dir > 0 ? 1 : -1;
			idx = to;
			mark();
			if ( reduce || ! next.animate ) {
				return;
			}
			from.classList.add( 'is-was' );
			var opts = { duration: 'fade' === fx ? 900 : 1150, easing: EASE };
			var a = next.querySelector( 'a' );
			if ( 'wipe' === fx ) {
				anims.push( next.animate( [ { clipPath: w > 0 ? 'inset(0 0 0 100%)' : 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0 0 0)' } ], opts ) );
				if ( a ) {
					anims.push( a.animate( [ { transform: 'translateX(' + ( 9 * w ) + '%) scale(1.06)' }, { transform: 'none' } ], opts ) );
				}
				anims.push( from.animate( [ { transform: 'none', filter: 'brightness(1)' }, { transform: 'translateX(' + ( -14 * w ) + '%)', filter: 'brightness(.45)' } ], opts ) );
			} else if ( 'slide' === fx ) {
				anims.push( next.animate( [ { transform: 'translateX(' + ( 100 * w ) + '%)' }, { transform: 'none' } ], opts ) );
				anims.push( from.animate( [ { transform: 'none', filter: 'brightness(1)' }, { transform: 'translateX(' + ( -100 * w ) + '%)', filter: 'brightness(.6)' } ], opts ) );
			} else {
				anims.push( next.animate( [ { opacity: 0 }, { opacity: 1 } ], opts ) );
				if ( a ) {
					anims.push( a.animate( [ { transform: 'scale(1.04)' }, { transform: 'none' } ], opts ) );
				}
			}
			anims[ 0 ].onfinish = function () {
				from.classList.remove( 'is-was' );
			};
			anims[ 0 ].oncancel = anims[ 0 ].onfinish;
			// finish() must also clear the slide that just left.
			var fin = anims[ 0 ].finish.bind( anims[ 0 ] );
			anims[ 0 ].finish = function () {
				fin();
				from.classList.remove( 'is-was' );
			};
		}
		build();
		mark();
		$$( sec, '[data-sc]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var d = +b.getAttribute( 'data-sc' );
				go( idx + d, d );
			} );
		} );
		stage.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowRight' === e.key || 'ArrowLeft' === e.key ) {
				e.preventDefault();
				var d = 'ArrowRight' === e.key ? 1 : -1;
				go( idx + d, d );
			}
		} );
		// Band / Fans tabs: rebuild from the photos still showing.
		$$( sec, '.lamtd-gallery__tabs button' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				settle();
				idx = 0;
				build();
				mark();
			} );
		} );
		// Swipe.
		var sx = null, sy = 0, moved = false;
		stage.addEventListener( 'pointerdown', function ( e ) {
			if ( e.target.closest( 'button' ) || ( 'mouse' === e.pointerType && 0 !== e.button ) ) {
				return;
			}
			sx = e.clientX;
			sy = e.clientY;
			moved = false;
		} );
		stage.addEventListener( 'pointermove', function ( e ) {
			if ( null !== sx && Math.abs( e.clientX - sx ) > 8 ) {
				moved = true;
			}
		} );
		var up = function ( e ) {
			if ( null === sx ) {
				return;
			}
			var dx = e.clientX - sx, dy = e.clientY - sy;
			sx = null;
			if ( Math.abs( dx ) > 40 && Math.abs( dx ) > Math.abs( dy ) ) {
				go( idx + ( dx < 0 ? 1 : -1 ), dx < 0 ? 1 : -1 );
			}
		};
		stage.addEventListener( 'pointerup', up );
		stage.addEventListener( 'pointercancel', function () {
			sx = null;
		} );
		stage.addEventListener( 'click', function ( e ) {
			if ( moved ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				moved = false;
			}
		}, true );
		$$( stage, 'img' ).forEach( function ( im ) {
			im.draggable = false;
		} );
		// Pausing.
		if ( pauseBtn ) {
			if ( ! auto ) {
				pauseBtn.hidden = true;
			}
			pauseBtn.addEventListener( 'click', function () {
				var stop = ! why.user;
				hold( 'user', stop );
				sec.classList.toggle( 'is-stopped', stop );
				pauseBtn.setAttribute( 'aria-label', t( stop ? 'play' : 'pause' ) );
			} );
		}
		if ( window.matchMedia && window.matchMedia( '(hover: hover)' ).matches ) {
			stage.addEventListener( 'mouseenter', function () {
				hold( 'hover', true );
			} );
			stage.addEventListener( 'mouseleave', function () {
				hold( 'hover', false );
			} );
		}
		sec.addEventListener( 'focusin', function ( e ) {
			var el = e.target;
			hold( 'focus', el.matches && el.matches( ':focus-visible' ) );
		} );
		sec.addEventListener( 'focusout', function () {
			hold( 'focus', false );
		} );
		if ( 'IntersectionObserver' in window ) {
			new IntersectionObserver( function ( en ) {
				hold( 'away', ! en[ 0 ].isIntersecting );
			}, { threshold: 0.35 } ).observe( stage );
		}
		document.addEventListener( 'visibilitychange', function () {
			hold( 'tab', document.hidden );
		} );
		if ( 'MutationObserver' in window ) {
			new MutationObserver( function () {
				hold( 'lb', !! document.querySelector( '.lamtd-lb' ) );
			} ).observe( document.body, { childList: true } );
		}
	}
	function openLightbox( links, start ) {
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var EASE = 'cubic-bezier(.2,.8,.2,1)', n = links.length, idx = start, last = document.activeElement, busy = false;
		var m = document.createElement( 'div' );
		m.className = 'lamtd lamtd-lb';
		var lookEl = links[ 0 ] && links[ 0 ].closest( '[class*="lamtd--ig-"]' ), look = lookEl && lookEl.className.match( /lamtd--ig-[a-z]+/ );
		m.className += ' ' + ( look ? look[ 0 ] : 'lamtd--ig-brand' );
		m.setAttribute( 'role', 'dialog' );
		m.setAttribute( 'aria-modal', 'true' );
		m.innerHTML = '<div class="lamtd-lb__bg"></div><div class="lamtd-lb__track"></div>' +
			'<div class="lamtd-lb__top"><span class="lamtd-lb__count" aria-live="polite"></span><button type="button" class="lamtd-lb__btn" data-a="close"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div>' +
			'<button type="button" class="lamtd-lb__btn lamtd-lb__nav" data-a="prev"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M10 3L5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
			'<button type="button" class="lamtd-lb__btn lamtd-lb__nav" data-a="next"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
			'<div class="lamtd-lb__foot"><p class="lamtd-lb__cap"></p><div class="lamtd-lb__strip"></div></div>';
		var bg = m.querySelector( '.lamtd-lb__bg' ), track = m.querySelector( '.lamtd-lb__track' ), strip = m.querySelector( '.lamtd-lb__strip' );
		var count = m.querySelector( '.lamtd-lb__count' ), cap = m.querySelector( '.lamtd-lb__cap' );
		m.querySelector( '[data-a="prev"]' ).setAttribute( 'aria-label', t( 'prev' ) );
		m.querySelector( '[data-a="next"]' ).setAttribute( 'aria-label', t( 'next' ) );
		m.querySelector( '[data-a="close"]' ).setAttribute( 'aria-label', t( 'close' ) );
		if ( n < 2 ) {
			m.classList.add( 'is-single' );
		}
		var slides = links.map( function ( a, i ) {
			var f = document.createElement( 'figure' ), img = document.createElement( 'img' ), th = a.querySelector( 'img' );
			f.className = 'lamtd-lb__slide';
			img.alt = th ? th.alt : '';
			img.draggable = false;
			f.appendChild( img );
			track.appendChild( f );
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'lamtd-lb__thumb';
			b.setAttribute( 'aria-label', ( i + 1 ) + ' / ' + n );
			if ( th ) {
				b.style.backgroundImage = 'url("' + ( th.currentSrc || th.src ).replace( /"/g, '%22' ) + '")';
			}
			b.addEventListener( 'click', function () {
				go( i );
			} );
			strip.appendChild( b );
			return img;
		} );
		// Load a photo and its neighbours; the thumbnail stands in until the full size arrives.
		function load( i ) {
			if ( i < 0 || i >= n || slides[ i ].dataset.loaded ) {
				return;
			}
			var th = links[ i ].querySelector( 'img' ), img = slides[ i ];
			img.dataset.loaded = '1';
			if ( th ) {
				img.src = th.currentSrc || th.src;
			}
			var full = new Image();
			full.onload = function () {
				img.src = full.src;
			};
			full.src = links[ i ].href;
		}
		function place( dx, animate ) {
			track.style.transition = animate && ! reduce ? 'transform .55s ' + EASE : 'none';
			track.style.transform = 'translate3d(calc(' + ( -idx * 100 ) + '% + ' + ( dx || 0 ) + 'px),0,0)';
		}
		function label() {
			count.textContent = ( idx + 1 ) + ' / ' + n;
			cap.textContent = links[ idx ].getAttribute( 'data-credit' ) || '';
			var ig = links[ idx ].getAttribute( 'data-ig' );
			if ( ig ) {
				cap.textContent = cap.textContent.replace( ' · @' + ig, '' ).replace( '@' + ig, '' );
				var pill = links[ idx ].parentNode.querySelector( '.lamtd-igpill' ), il;
				if ( pill ) {
					il = pill.cloneNode( true );
				} else {
					il = document.createElement( 'a' );
					il.href = 'https://www.instagram.com/' + encodeURIComponent( ig ) + '/';
					il.target = '_blank';
					il.rel = 'noopener';
					il.className = 'lamtd-ig lamtd-igpill';
					il.textContent = '@' + ig;
				}
				il.classList.add( 'lamtd-lb__ig' );
				cap.appendChild( il );
			}
			$$( strip, '.lamtd-lb__thumb' ).forEach( function ( b, i ) {
				b.classList.toggle( 'is-on', i === idx );
				if ( i === idx ) {
					b.setAttribute( 'aria-current', 'true' );
					if ( strip.scrollWidth > strip.clientWidth ) {
						strip.scrollTo( { left: b.offsetLeft - ( strip.clientWidth - b.offsetWidth ) / 2, behavior: reduce ? 'auto' : 'smooth' } );
					}
				} else {
					b.removeAttribute( 'aria-current' );
				}
			} );
			load( idx );
			load( idx + 1 );
			load( idx - 1 );
		}
		function go( i ) {
			if ( busy || i < 0 || i >= n ) {
				place( 0, true );
				return;
			}
			idx = i;
			place( 0, true );
			label();
		}
		// The photo grows out of (and back into) its thumbnail.
		function rectOf( el ) {
			var r = el.getBoundingClientRect();
			return { x: r.left, y: r.top, w: r.width, h: r.height };
		}
		function target( i ) {
			var img = slides[ i ], th = links[ i ].querySelector( 'img' );
			var iw = img.naturalWidth || ( th && th.naturalWidth ) || 4, ih = img.naturalHeight || ( th && th.naturalHeight ) || 3;
			var box = rectOf( img.parentNode ), cs = getComputedStyle( img.parentNode );
			var pl = parseFloat( cs.paddingLeft ) || 0, pr = parseFloat( cs.paddingRight ) || 0, pt = parseFloat( cs.paddingTop ) || 0, pb = parseFloat( cs.paddingBottom ) || 0;
			box = { x: box.x + pl, y: box.y + pt, w: box.w - pl - pr, h: box.h - pt - pb };
			var k = Math.min( box.w / iw, box.h / ih, 1 / 0 );
			return { x: box.x + ( box.w - iw * k ) / 2, y: box.y + ( box.h - ih * k ) / 2, w: iw * k, h: ih * k };
		}
		function fly( from, to, src, ms, radius ) {
			var c = document.createElement( 'img' );
			c.className = 'lamtd-lb__fly';
			c.src = src;
			c.alt = '';
			m.appendChild( c );
			var kf = [ { left: from.x + 'px', top: from.y + 'px', width: from.w + 'px', height: from.h + 'px', borderRadius: radius[ 0 ] },
				{ left: to.x + 'px', top: to.y + 'px', width: to.w + 'px', height: to.h + 'px', borderRadius: radius[ 1 ] } ];
			var anim = c.animate ? c.animate( kf, { duration: ms, easing: EASE, fill: 'forwards' } ) : null;
			return new Promise( function ( done ) {
				if ( ! anim ) {
					done( c );
					return;
				}
				anim.onfinish = function () {
					done( c );
				};
			} );
		}
		function visible( el ) {
			var r = el.getBoundingClientRect();
			return r.width && r.bottom > 0 && r.top < window.innerHeight && r.right > 0 && r.left < window.innerWidth;
		}
		function fade( el, a, b, ms ) {
			if ( el.animate ) {
				el.animate( [ { opacity: a }, { opacity: b } ], { duration: ms, easing: 'ease', fill: 'forwards' } );
			} else {
				el.style.opacity = b;
			}
		}
		function open() {
			document.body.appendChild( m );
			document.documentElement.classList.add( 'lamtd-lb-open' );
			place( 0, false );
			label();
			m.querySelector( '[data-a="close"]' ).focus( { preventScroll: true } );
			var th = links[ idx ].querySelector( 'img' );
			if ( reduce || ! th || ! visible( th ) ) {
				m.classList.add( 'is-in' );
				return;
			}
			busy = true;
			m.classList.add( 'is-flying' );
			fade( bg, 0, 1, 450 );
			var from = rectOf( th );
			th.style.visibility = 'hidden';
			fly( from, target( idx ), th.currentSrc || th.src, 520, [ '12px', '14px' ] ).then( function ( c ) {
				th.style.visibility = '';
				m.classList.remove( 'is-flying' );
				m.classList.add( 'is-in' );
				busy = false;
				requestAnimationFrame( function () {
					c.parentNode.removeChild( c );
				} );
			} );
		}
		function close( fromRect ) {
			if ( busy ) {
				return;
			}
			busy = true;
			document.removeEventListener( 'keydown', key );
			var th = links[ idx ].querySelector( 'img' ), img = slides[ idx ];
			var finish = function () {
				document.documentElement.classList.remove( 'lamtd-lb-open' );
				if ( m.parentNode ) {
					m.parentNode.removeChild( m );
				}
				if ( th ) {
					th.style.visibility = '';
				}
				if ( last && last.focus ) {
					last.focus( { preventScroll: true } );
				}
			};
			if ( reduce || ! th || ! th.offsetParent ) {
				finish();
				return;
			}
			if ( ! visible( th ) ) {
				th.scrollIntoView( { block: 'center' } );
			}
			var from = fromRect || rectOf( img );
			m.classList.remove( 'is-in' );
			m.classList.add( 'is-flying' );
			img.style.visibility = 'hidden';
			th.style.visibility = 'hidden';
			fade( bg, getComputedStyle( bg ).opacity, 0, 380 );
			fly( from, rectOf( th ), img.currentSrc || img.src, 420, [ '14px', '12px' ] ).then( finish );
		}
		var key = function ( ev ) {
			if ( ev.key === 'Escape' ) {
				close();
			} else if ( ev.key === 'ArrowLeft' ) {
				go( idx - 1 );
			} else if ( ev.key === 'ArrowRight' ) {
				go( idx + 1 );
			} else if ( ev.key === 'Tab' ) {
				// Keep focus inside the lightbox.
				var f = $$( m, 'button' ).filter( function ( b ) {
					return b.offsetParent !== null;
				} ), first = f[ 0 ], end = f[ f.length - 1 ];
				if ( ev.shiftKey && document.activeElement === first ) {
					ev.preventDefault();
					end.focus();
				} else if ( ! ev.shiftKey && document.activeElement === end ) {
					ev.preventDefault();
					first.focus();
				}
			}
		};
		m.addEventListener( 'click', function ( ev ) {
			var b = ev.target.closest && ev.target.closest( '[data-a]' ), act = b && b.getAttribute( 'data-a' );
			if ( act === 'prev' ) {
				go( idx - 1 );
			} else if ( act === 'next' ) {
				go( idx + 1 );
			} else if ( act === 'close' ) {
				close();
			} else if ( ! moved && ( ev.target === bg || ev.target.classList.contains( 'lamtd-lb__slide' ) ) ) {
				close();
			}
		} );
		// Drag: sideways to change photo, up or down to dismiss.
		var sx = 0, sy = 0, axis = '', moved = false, down = false, t0 = 0, W = 1;
		track.addEventListener( 'pointerdown', function ( ev ) {
			if ( busy || ( ev.pointerType === 'mouse' && ev.button !== 0 ) ) {
				return;
			}
			down = true;
			moved = false;
			axis = '';
			sx = ev.clientX;
			sy = ev.clientY;
			t0 = performance.now();
			W = track.clientWidth || 1;
		} );
		window.addEventListener( 'pointermove', drag );
		window.addEventListener( 'pointerup', release );
		window.addEventListener( 'pointercancel', release );
		function drag( ev ) {
			if ( ! down ) {
				return;
			}
			var dx = ev.clientX - sx, dy = ev.clientY - sy;
			if ( ! axis && Math.abs( dx ) + Math.abs( dy ) > 8 ) {
				axis = Math.abs( dx ) > Math.abs( dy ) ? 'x' : 'y';
				moved = true;
				try {
					track.setPointerCapture( ev.pointerId );
				} catch ( err ) {}
			}
			if ( axis === 'x' ) {
				// Resist at the ends.
				var edge = ( idx === 0 && dx > 0 ) || ( idx === n - 1 && dx < 0 );
				place( edge ? dx * 0.3 : dx, false );
			} else if ( axis === 'y' ) {
				var k = Math.min( 1, Math.abs( dy ) / ( window.innerHeight * 0.6 ) );
				slides[ idx ].parentNode.style.transform = 'translate3d(' + dx * 0.4 + 'px,' + dy + 'px,0) scale(' + ( 1 - k * 0.25 ) + ')';
				bg.style.opacity = 1 - k * 0.85;
				m.classList.add( 'is-dragging' );
			}
		}
		function release( ev ) {
			if ( ! down ) {
				return;
			}
			down = false;
			var dx = ev.clientX - sx, dy = ev.clientY - sy, v = ( axis === 'x' ? dx : dy ) / Math.max( 1, performance.now() - t0 );
			if ( axis === 'x' ) {
				if ( dx < -W * 0.18 || v < -0.5 ) {
					go( idx + 1 );
				} else if ( dx > W * 0.18 || v > 0.5 ) {
					go( idx - 1 );
				} else {
					place( 0, true );
				}
			} else if ( axis === 'y' ) {
				m.classList.remove( 'is-dragging' );
				var img = slides[ idx ];
				if ( Math.abs( dy ) > 110 || Math.abs( v ) > 0.6 ) {
					var r = rectOf( img );
					img.parentNode.style.transform = '';
					close( r );
				} else {
					img.parentNode.style.transition = reduce ? 'none' : 'transform .45s ' + EASE;
					img.parentNode.style.transform = '';
					bg.style.transition = 'opacity .35s ease';
					bg.style.opacity = '';
					setTimeout( function () {
						img.parentNode.style.transition = '';
						bg.style.transition = '';
					}, 460 );
				}
			}
			setTimeout( function () {
				moved = false;
			}, 0 );
		}
		var cleanup = new MutationObserver( function () {
			if ( ! m.isConnected ) {
				window.removeEventListener( 'pointermove', drag );
				window.removeEventListener( 'pointerup', release );
				window.removeEventListener( 'pointercancel', release );
				cleanup.disconnect();
			}
		} );
		cleanup.observe( document.body, { childList: true } );
		document.addEventListener( 'keydown', key );
		open();
	}

	// Phones: swipe a date left to open its tickets. The buttons stay, so this is only a shortcut.
	function initSwipe( row ) {
		var link = row.querySelector( '.lamtd-acts a.lamtd-btn[target="_blank"], .lamtd-acts [data-lamtd-tix-open]' );
		if ( ! link || row.dataset.lamtdSwipe ) {
			return;
		}
		row.dataset.lamtdSwipe = '1';
		var act = document.createElement( 'span' );
		act.className = 'lamtd-swipe-act';
		act.setAttribute( 'aria-hidden', 'true' );
		act.textContent = ( link.firstChild && link.firstChild.nodeType === 3 ? link.firstChild.textContent : link.textContent ).trim();
		row.appendChild( act );
		var x0 = 0, y0 = 0, dx = 0, mode = '', w = 0, limit = 0;
		function set( d, anim ) {
			row.classList.toggle( 'is-anim', !! anim );
			row.style.setProperty( '--lamtd-sx', d + 'px' );
			row.classList.toggle( 'is-swiping', d !== 0 );
			row.classList.toggle( 'is-armed', -d >= limit );
		}
		row.addEventListener( 'touchstart', function ( e ) {
			if ( e.touches.length !== 1 ) {
				return;
			}
			x0 = e.touches[ 0 ].clientX;
			y0 = e.touches[ 0 ].clientY;
			dx = 0;
			mode = '';
			w = row.offsetWidth;
			limit = Math.min( 140, w * 0.35 );
		}, { passive: true } );
		row.addEventListener( 'touchmove', function ( e ) {
			var mx = e.touches[ 0 ].clientX - x0, my = e.touches[ 0 ].clientY - y0;
			if ( ! mode ) {
				if ( Math.abs( mx ) < 8 && Math.abs( my ) < 8 ) {
					return;
				}
				mode = Math.abs( mx ) > Math.abs( my ) * 1.2 && mx < 0 ? 'x' : 'y';
			}
			if ( mode !== 'x' ) {
				return;
			}
			e.preventDefault();
			dx = Math.max( -w * 0.6, Math.min( 0, mx ) );
			set( dx, false );
		}, { passive: false } );
		function end() {
			if ( mode !== 'x' ) {
				return;
			}
			var go = -dx >= limit;
			mode = '';
			set( 0, true );
			if ( go ) {
				if ( link.hasAttribute( 'data-lamtd-tix-open' ) ) {
					link.click();
				} else {
					window.open( link.href, '_blank', 'noopener' );
				}
			}
		}
		row.addEventListener( 'touchend', end );
		row.addEventListener( 'touchcancel', function () {
			dx = 0;
			end();
		} );
	}

	function initSwipeList( list ) {
		if ( ! window.matchMedia || ! window.matchMedia( '(pointer: coarse)' ).matches ) {
			return;
		}
		var rows = Array.prototype.slice.call( list.querySelectorAll( '.lamtd-row' ) );
		rows.forEach( initSwipe );
		// Once per visit, the first swipeable date peeks left so fans learn the gesture.
		var first = rows.filter( function ( r ) {
			return r.dataset.lamtdSwipe && r.offsetParent && ! r.classList.contains( 'is-arriving' );
		} )[ 0 ];
		var seen = false;
		try {
			seen = sessionStorage.getItem( 'lamtd_swipe_hint' ) === '1';
			sessionStorage.setItem( 'lamtd_swipe_hint', '1' );
		} catch ( e ) {}
		if ( ! first || seen || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}
		setTimeout( function () {
			first.classList.add( 'is-anim', 'is-swiping' );
			first.style.setProperty( '--lamtd-sx', '-84px' );
			setTimeout( function () {
				first.style.setProperty( '--lamtd-sx', '0px' );
				setTimeout( function () {
					first.classList.remove( 'is-anim', 'is-swiping' );
				}, 450 );
			}, 1000 );
		}, list.querySelector( '.is-arriving' ) ? 4500 : 1000 ); // One thing at a time: a new date lands first.
	}

	// Tour buttons that scroll sideways get a fade and an arrow at the edge, so fans know there are more.
	function initChips( chips ) {
		if ( chips.parentNode.classList.contains( 'lamtd-chipwrap' ) ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'lamtd-chipwrap';
		chips.parentNode.insertBefore( box, chips );
		box.appendChild( chips );
		var more = document.createElement( 'button' );
		more.type = 'button';
		more.className = 'lamtd-chipmore';
		more.setAttribute( 'aria-label', ( window.LAMTD && LAMTD.i18n && LAMTD.i18n.moreTours ) || 'More tours' );
		more.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		box.appendChild( more );
		function check() {
			var over = chips.scrollWidth > chips.clientWidth + 2;
			box.classList.toggle( 'has-more', over && chips.scrollLeft + chips.clientWidth < chips.scrollWidth - 4 );
			box.classList.toggle( 'has-less', over && chips.scrollLeft > 4 );
		}
		more.addEventListener( 'click', function () {
			chips.scrollBy( { left: chips.clientWidth * 0.7, behavior: 'smooth' } );
		} );
		chips.addEventListener( 'scroll', check, { passive: true } );
		window.addEventListener( 'resize', check );
		window.addEventListener( 'load', check );
		check();
		setTimeout( check, 400 );
	}

	// Dates fade back as they scroll off the top of the screen, and rise in from the bottom.
	function initFade( list ) {
		if ( list.lamtdFade || ! window.matchMedia || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}
		// Phones and tablets: narrow screens, or any touch-first device (iPads included, in any orientation).
		var mq = window.matchMedia( '(max-width: 1100px), (hover: none) and (pointer: coarse)' ), ticking = false;
		list.lamtdFade = function () {
			req();
		};
		function on() {
			var cl = list.closest( '.lamtd' ) ? list.closest( '.lamtd' ).classList : list.classList;
			return cl.contains( 'lamtd--fade-always' ) || ( cl.contains( 'lamtd--fade-mobile' ) && mq.matches );
		}
		function clamp( x ) {
			return x < 0 ? 0 : x > 1 ? 1 : x;
		}
		// Inside a frame that grows to fit its content (some app and iPad viewers do this), the page
		// never scrolls itself, so watch how much of each row the visitor can actually see instead.
		function framed() {
			var se = document.scrollingElement || document.documentElement;
			return window.self !== window.top && se.scrollHeight <= window.innerHeight + 2;
		}
		var steps = [];
		for ( var k = 0; k <= 20; k++ ) {
			steps.push( k / 20 );
		}
		var io = window.IntersectionObserver ? new window.IntersectionObserver( function ( entries ) {
			if ( ! framed() || ! on() ) {
				return;
			}
			entries.forEach( function ( en ) {
				// Each row is handled here only while the page is framed and the fade is on.
				if ( en.target.classList.contains( 'lamtd-nofade' ) ) {
					en.target.classList.remove( 'is-fading' );
					return;
				}
				var r = en.target, st = r.style, hidden = 1 - en.intersectionRatio,
					top = en.intersectionRect.top > en.boundingClientRect.top + 1,
					out = top ? hidden : 0, inn = top ? 0 : hidden;
				r.classList.add( 'is-fading' );
				st.setProperty( '--lamtd-fo', ( 1 - Math.max( out * 0.85, inn * 0.8 ) ).toFixed( 3 ) );
				st.setProperty( '--lamtd-fs', ( 1 - out * 0.07 ).toFixed( 4 ) );
				st.setProperty( '--lamtd-fy', ( inn * 28 - out * 10 ).toFixed( 1 ) + 'px' );
			} );
		}, { threshold: steps } ) : null;
		function watch() {
			if ( io ) {
				list.querySelectorAll( '.lamtd-row' ).forEach( function ( r ) {
					io.observe( r );
				} );
			}
		}
		function run() {
			ticking = false;
			watch();
			if ( framed() && on() ) {
				return;
			}
			var rows = list.querySelectorAll( '.lamtd-row' ), vh = window.innerHeight, active = on();
			for ( var i = 0; i < rows.length; i++ ) {
				var r = rows[ i ], st = r.style;
				// Add-ons mark a row that must hold still (an open map under it, say) with lamtd-nofade.
				if ( ! active || r.classList.contains( 'lamtd-nofade' ) ) {
					r.classList.remove( 'is-fading' );
					continue;
				}
				var b = r.getBoundingClientRect();
				if ( b.bottom < -50 || b.top > vh + 50 ) {
					continue;
				}
				var c = ( b.top + b.height / 2 ) / vh,
					out = clamp( ( 0.28 - c ) / 0.33 ), // leaving at the top
					inn = clamp( ( c - 0.9 ) / 0.2 ), // entering at the bottom
					o = 1 - Math.max( out * 0.85, inn * 0.8 );
				r.classList.add( 'is-fading' );
				st.setProperty( '--lamtd-fo', o.toFixed( 3 ) );
				st.setProperty( '--lamtd-fs', ( 1 - out * 0.07 ).toFixed( 4 ) );
				st.setProperty( '--lamtd-fy', ( inn * 28 - out * 10 ).toFixed( 1 ) + 'px' );
			}
		}
		function req() {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( run );
			}
		}
		window.addEventListener( 'scroll', req, { passive: true } );
		window.addEventListener( 'resize', req );
		new window.MutationObserver( req ).observe( list, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'hidden' ] } );
		run();
	}
	// "% left" badges fill from left to right when they come into view, and again on hover;
	// the number counts down as the tickets go.
	function initFill( el ) {
		if ( el.lamtdFill ) {
			return;
		}
		el.lamtdFill = true;
		if ( el.closest( '.lamtd--leftanim-off' ) ) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reduce || ! window.IntersectionObserver || ! window.requestAnimationFrame ) {
			return;
		}
		var left = parseInt( el.getAttribute( 'data-lamtd-fill' ), 10 ), txt = el.querySelector( 'span' ), MS = 1400, busy = false;
		var tpl = txt ? txt.textContent.replace( /[\d\u2007]+/, String( left ) ) : '', at = isNaN( left ) ? -1 : tpl.indexOf( String( left ) ); // Own words have no number to count.
		var from = left < 10 ? 99 : Math.pow( 10, String( left ).length ) - 1, pad = String( from ).length;
		function ease( t ) {
			return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
		}
		function show( n ) {
			if ( at > -1 ) {
				// Figure spaces keep the badge the same width while the digits count down.
				n = String( n );
				while ( n.length < pad && n !== String( left ) ) {
					n = '\u2007' + n;
				}
				txt.textContent = tpl.slice( 0, at ) + n + tpl.slice( at + String( left ).length );
			}
		}
		function play() {
			if ( busy ) {
				return;
			}
			busy = true;
			el.classList.remove( 'is-filling', 'is-filled', 'lamtd-fill--wait' );
			void el.offsetWidth;
			el.classList.add( 'is-filling' );
			var t0 = performance.now();
			( function step( now ) {
				var k = Math.min( 1, ( now - t0 ) / MS );
				show( Math.round( from + ( left - from ) * ease( k ) ) );
				if ( k < 1 ) {
					requestAnimationFrame( step );
					return;
				}
				el.classList.add( 'is-filled' );
				setTimeout( function () {
					busy = false;
				}, 500 );
			}( t0 ) );
		}
		el.classList.remove( 'is-filling', 'is-filled' );
		el.classList.add( 'lamtd-fill--wait' );
		show( from );
		var io = new window.IntersectionObserver( function ( es ) {
			if ( es[ 0 ].isIntersecting ) {
				io.disconnect();
				setTimeout( play, 120 );
			}
		}, { threshold: 0.9 } );
		io.observe( el );
		el.addEventListener( 'pointerenter', function ( e ) {
			if ( e.pointerType === 'mouse' && el.classList.contains( 'is-filled' ) ) {
				play();
			}
		} );
	}

	// Add to calendar on a list row: a small menu (Apple / Outlook file, or Google) under its
	// button. On a phone it rises as a sheet from the bottom of the screen. Delegated, so rows
	// the list redraws keep working.
	var calOpen = null;
	function calMenu( cal ) {
		return cal.lamtdMenu || ( cal.lamtdMenu = cal.querySelector( '.lamtd-cal__menu' ) );
	}
	function calSheet() {
		return window.matchMedia( '(max-width: 600px)' ).matches;
	}
	// Put the lifted menu by its button: under it, or above it when there's no room below.
	// Placed on the page rather than the screen, so it scrolls along with the row.
	function placeCal() {
		var btn = calOpen.querySelector( '.lamtd-cal__btn' ), menu = calMenu( calOpen );
		var b = btn.getBoundingClientRect(), o = menu.parentNode.getBoundingClientRect();
		var w = menu.offsetWidth, h = menu.offsetHeight, gap = 8;
		var up = b.bottom + gap + h > window.innerHeight - gap && b.top - gap - h > gap;
		var x = 'rtl' === getComputedStyle( btn ).direction ? b.right - w : b.left;
		x = Math.max( gap, Math.min( x, document.documentElement.clientWidth - w - gap ) );
		menu.classList.toggle( 'is-up', up );
		menu.style.left = ( x - o.left ) + 'px';
		menu.style.top = ( ( up ? b.top - gap - h : b.bottom + gap ) - o.top ) + 'px';
	}
	function closeCal( refocus ) {
		if ( ! calOpen ) {
			return;
		}
		var cal = calOpen, menu = calMenu( cal );
		calOpen = null;
		cal.classList.remove( 'is-open' );
		cal.querySelector( '.lamtd-cal__btn' ).setAttribute( 'aria-expanded', 'false' );
		menu.hidden = true;
		menu.classList.remove( 'is-sheet', 'is-up' );
		menu.style.left = menu.style.top = '';
		if ( menu.parentNode !== cal ) {
			cal.appendChild( menu );
		}
		var layer = document.querySelector( '.lamtd-cal-layer' );
		if ( layer ) {
			layer.remove();
		}
		if ( refocus ) {
			cal.querySelector( '.lamtd-cal__btn' ).focus();
		}
	}
	function openCal( cal ) {
		closeCal();
		var menu = calMenu( cal ), list = cal.closest( '.lamtd' ) || document.body;
		calOpen = cal;
		cal.classList.add( 'is-open' );
		cal.querySelector( '.lamtd-cal__btn' ).setAttribute( 'aria-expanded', 'true' );
		// Lifted out of the list onto the page (keeping the list's colours and fonts), so nothing
		// can clip or cover it: rows you can swipe hide whatever hangs outside them.
		var layer = document.createElement( 'div' ), sheet = calSheet();
		layer.className = ( list.className || '' ) + ' lamtd-cal-layer';
		if ( list !== document.body && list.getAttribute( 'style' ) ) {
			layer.setAttribute( 'style', list.getAttribute( 'style' ) );
		}
		if ( sheet ) {
			var shade = document.createElement( 'div' );
			shade.className = 'lamtd-cal-shade';
			layer.appendChild( shade );
		}
		layer.appendChild( menu );
		document.body.appendChild( layer );
		menu.classList.toggle( 'is-sheet', sheet );
		menu.hidden = false;
		if ( ! sheet ) {
			placeCal();
		}
		menu.querySelector( 'a' ).focus( { preventScroll: true } );
	}
	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest ? e.target : e.target.parentNode;
		var btn = t.closest( '.lamtd-cal__btn' );
		if ( btn ) {
			e.preventDefault();
			e.stopPropagation();
			var cal = btn.closest( '[data-lamtd-cal]' );
			if ( calOpen === cal ) {
				closeCal();
			} else {
				openCal( cal );
			}
		} else if ( calOpen && t.closest( '.lamtd-cal__menu' ) ) {
			e.stopPropagation();
			setTimeout( closeCal, 150 );
		} else if ( calOpen ) {
			if ( t.closest( '.lamtd-cal-shade' ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
			closeCal();
		}
	}, true );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! calOpen ) {
			return;
		}
		if ( 'Escape' === e.key ) {
			closeCal( true );
		} else if ( 'Tab' === e.key ) {
			// The menu sits at the end of the page, so tabbing out of it goes back to its button.
			var links = calMenu( calOpen ).querySelectorAll( 'a' );
			if ( document.activeElement === links[ e.shiftKey ? 0 : links.length - 1 ] ) {
				e.preventDefault();
				closeCal( true );
			}
		}
	} );
	// Turning a tablet, or resizing the window, moves the button.
	window.addEventListener( 'resize', function () {
		if ( ! calOpen ) {
			return;
		}
		var sheet = calMenu( calOpen ).classList.contains( 'is-sheet' );
		if ( sheet !== calSheet() || ! calOpen.isConnected ) {
			closeCal();
		} else if ( ! sheet ) {
			placeCal();
		}
	} );

	/* ---------- Play in: pages fill in piece by piece, as the set list does ---------- */
	var rvIO = null;
	function rvOff( el ) {
		var host = el.closest && el.closest( '.lamtd' );
		return host && host.classList.contains( 'lamtd--playin-off' );
	}
	function rvDone( e ) {
		var t = e.target;
		// Tidy up only when the last part (the slide) has finished, or the piece jumps its last few pixels.
		if ( t.classList && t.classList.contains( 'is-rv-in' ) && 'transform' === e.propertyName ) {
			t.classList.remove( 'lamtd-rv', 'is-rv-in' );
			t.style.removeProperty( '--rv' );
		}
	}
	/**
	 * Fade units up as they come into view, a short beat apart.
	 * units: elements to watch. opts.inner: animate each unit's children instead of the unit
	 * (for rows that already move, such as list rows with the scroll fade). opts.step: ms between units.
	 */
	function playIn( units, opts ) {
		opts = opts || {};
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reduce || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}
		if ( ! rvIO ) {
			rvIO = new IntersectionObserver( function ( entries ) {
				var hit = entries.filter( function ( en ) {
					return en.isIntersecting;
				} ).sort( function ( a, b ) {
					return ( a.boundingClientRect.top - b.boundingClientRect.top ) || ( a.boundingClientRect.left - b.boundingClientRect.left );
				} );
				hit.forEach( function ( en, i ) {
					var u = en.target, o = u.lamtdRv || {}, base = ( o.base || 0 ) + Math.min( i, 14 ) * ( o.step || 55 );
					rvIO.unobserve( u );
					( o.inner ? $$( u, ':scope > *' ) : [ u ] ).forEach( function ( t, j ) {
						t.style.setProperty( '--rv', ( base + j * 45 ) + 'ms' );
						t.classList.add( 'is-rv-in' );
					} );
					$$( u, '[data-lamtd-count]' ).forEach( countUp );
					if ( u.matches( '[data-lamtd-count]' ) ) {
						countUp( u );
					}
				} );
			}, { rootMargin: '0px 0px -6% 0px' } );
		}
		Array.prototype.forEach.call( units, function ( u ) {
			if ( ! u || u.lamtdRv || rvOff( u ) ) {
				return;
			}
			u.lamtdRv = opts;
			( opts.inner ? $$( u, ':scope > *' ) : [ u ] ).forEach( function ( t ) {
				t.classList.add( 'lamtd-rv' );
			} );
			var host = u.closest( '.lamtd' ) || document.body;
			if ( ! host.lamtdRvDone ) {
				host.lamtdRvDone = true;
				host.addEventListener( 'transitionend', rvDone );
			}
			rvIO.observe( u );
		} );
	}
	window.lamtdPlayIn = playIn;
	function countUp( el ) {
		if ( el.lamtdCounted ) {
			return;
		}
		el.lamtdCounted = true;
		var m = ( el.textContent || '' ).match( /^(\D*)(\d+)(.*)$/ );
		if ( ! m ) {
			return;
		}
		var to = parseInt( m[ 2 ], 10 ), t0 = performance.now(), dur = Math.min( 1100, 300 + to * 30 );
		( function tick( t ) {
			var k = Math.min( 1, Math.max( 0, ( t - t0 ) / dur ) ), e = 1 - Math.pow( 1 - k, 3 );
			el.textContent = m[ 1 ] + Math.round( to * e ) + m[ 3 ];
			if ( k < 1 ) {
				requestAnimationFrame( tick );
			}
		} )( t0 );
	}
	function initPlayIn() {
		// A page saved mid-animation (a cache or a snapshot) must never stay hidden.
		$$( document, '.lamtd-rv, .is-rv-in' ).forEach( function ( el ) {
			el.classList.remove( 'lamtd-rv', 'is-rv-in' );
			el.style.removeProperty( '--rv' );
		} );
		$$( document, '.lamtd-single' ).forEach( function ( page ) {
			if ( page.classList.contains( 'lamtd-show' ) ) {
				playIn( $$( page, '.lamtd-show__title > *, .lamtd-show__bar, .lamtd-show .lamtd-countdown' ), { step: 80 } );
				playIn( $$( page, '.lamtd-run .lamtd-gallery__head, .lamtd-run__list li, .lamtd-run__soon' ), { step: 60 } );
				playIn( $$( page, '.lamtd-show__h, .lamtd-med > li:not(.is-extra), .lamtd-venue-box__row, .lamtd-facts' ), { step: 60 } );
				return;
			}
			playIn( $$( page, ':scope > .lamtd-kicker, :scope > .lamtd-place, :scope > .lamtd-times, :scope > .lamtd-days' ), { step: 90 } );
			playIn( $$( page, '.lamtd-setlist .lamtd-gallery__head, .lamtd-sl li, .lamtd-sl__enc > .lamtd-lbl' ), { step: 38 } );
			playIn( $$( page, '.lamtd-run .lamtd-gallery__head, .lamtd-run__list li, .lamtd-run__soon' ), { step: 60 } );
			playIn( $$( page, '.lamtd-gallery__head, .lamtd-gallery__tabs, .lamtd-gallery:not(.lamtd-sc) .lamtd-photos > li, .lamtd-sc__stage, .lamtd-sc__strip' ), { step: 60 } );
			playIn( $$( page, ':scope > *' ).filter( function ( el ) {
				return ! el.matches( '.lamtd-kicker, .lamtd-place, .lamtd-times, .lamtd-days, .lamtd-setlist, .lamtd-run, script, style' ) && ! el.querySelector( '.lamtd-photos, .lamtd-sl' ) && el.offsetHeight > 0;
			} ), { step: 80 } );
		} );
		$$( document, '.lamtd-list' ).forEach( function ( list ) {
			playIn( $$( list, '.lamtd-chips, .lamtd-tools, .lamtd-banner, .lamtd-tour-h' ), { step: 70 } );
			playIn( $$( list, '.lamtd-row' ), { inner: true, step: 50 } );
		} );
		$$( document, '.lamtd-merch' ).forEach( function ( m ) {
			playIn( $$( m, '.lamtd-merch__title, .lamtd-merch__item' ), { step: 60 } );
		} );
		// Add-ons list their own pieces: window.lamtdPlayInMore.push( [ selector, { step: 60 } ] ).
		( window.lamtdPlayInMore || [] ).forEach( function ( r ) {
			playIn( $$( document, r[ 0 ] ), r[ 1 ] );
		} );
	}

	/* ---------- New dates drop into the list, and notices write themselves on ---------- */
	var ARRIVED = 'lamtd_arrived', arriveAt = 0;
	function arrivedKey( row ) {
		return row.getAttribute( 'data-id' ) + ':' + row.getAttribute( 'data-arrive' );
	}
	function arrivedList() {
		try {
			return JSON.parse( window.localStorage.getItem( ARRIVED ) || '[]' ) || [];
		} catch ( e ) {
			return [];
		}
	}
	function arrivedSave( row ) {
		var all = arrivedList(), k = arrivedKey( row );
		if ( all.indexOf( k ) < 0 ) {
			all.push( k );
			try {
				window.localStorage.setItem( ARRIVED, JSON.stringify( all.slice( -300 ) ) );
			} catch ( e ) {}
		}
	}
	function canMove() {
		return !! ( window.IntersectionObserver && Element.prototype.animate ) && ! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}
	// The icon pops, the words write on a letter at a time, then the rest of the line follows.
	function writeNotice( row, delay ) {
		var nt = row.querySelector( '.lamtd-nt' ), t = nt && nt.querySelector( '.lamtd-nt__t' ), ic = nt && nt.querySelector( '.lamtd-nt__ic' );
		row.classList.remove( 'is-nt-wait' );
		if ( ! t || t.lamtdBusy ) {
			return;
		}
		t.lamtdBusy = true;
		var words = t.textContent, chars = Array.from( words ), step = Math.min( 26, 900 / Math.max( 1, chars.length ) ), end = delay + 160 + chars.length * step;
		t.textContent = '';
		chars.forEach( function ( c, i ) {
			var s = document.createElement( 'span' );
			s.textContent = c;
			t.appendChild( s );
			s.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: 140, delay: delay + 160 + i * step, fill: 'backwards' } );
		} );
		nt.querySelector( '.lamtd-nt__in' ).animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: 120, delay: delay, fill: 'backwards' } );
		if ( ic ) {
			ic.animate( [ { transform: 'scale(0) rotate(-90deg)' }, { transform: 'scale(1.25) rotate(8deg)', offset: 0.65 }, { transform: 'none' } ], { duration: 480, delay: delay, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' } );
		}
		$$( nt, '.lamtd-nt__was, .lamtd-nt__note' ).forEach( function ( x ) {
			x.animate( [ { opacity: 0, transform: 'translateX(-6px)' }, { opacity: 1, transform: 'none' } ], { duration: 380, delay: end, easing: 'ease-out', fill: 'backwards' } );
		} );
		setTimeout( function () {
			t.textContent = words;
			t.lamtdBusy = false;
		}, end + 220 );
	}
	// The dates part, the new one drops into the gap with a glow, and its notice writes on.
	function arrive( row ) {
		var h, cs, wait = row.classList.contains( 'is-nt-wait' );
		row.classList.remove( 'is-arriving' );
		h = row.offsetHeight;
		if ( ! h ) {
			row.classList.remove( 'is-nt-wait' );
			return;
		}
		cs = window.getComputedStyle( row );
		row.classList.add( 'is-landing' );
		row.animate( [
			{ height: 0, minHeight: 0, paddingTop: 0, paddingBottom: 0 },
			{ height: h + 'px', minHeight: 0, paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom }
		], { duration: 620, easing: 'cubic-bezier(.3,.7,.1,1)' } );
		$$( row, ':scope > *:not(.lamtd-swipe-act)' ).forEach( function ( el ) {
			el.animate( [
				{ opacity: 0, transform: 'translateY(-54px) scale(.97)' },
				{ opacity: 1, transform: 'translateY(5px)', offset: 0.7 },
				{ opacity: 1, transform: 'none' }
			], { duration: 720, delay: 120, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' } );
		} );
		var glow = document.createElement( 'span' );
		glow.className = 'lamtd-row__glow';
		glow.setAttribute( 'aria-hidden', 'true' );
		row.appendChild( glow );
		glow.animate( [ { opacity: 0 }, { opacity: 1, offset: 0.2 }, { opacity: 1, offset: 0.62 }, { opacity: 0 } ], { duration: 2600, delay: 420, easing: 'ease-in-out', fill: 'both' } );
		setTimeout( function () {
			glow.remove();
			row.classList.remove( 'is-landing' );
		}, 3060 );
		if ( wait ) {
			writeNotice( row, 760 );
		}
	}
	function initArrive( list ) {
		var host = list.closest( '.lamtd' ) || list, rows = $$( list, '.lamtd-row' );
		// A page saved mid-animation (a cache or a snapshot) must never keep a date hidden.
		rows.forEach( function ( r ) {
			r.classList.remove( 'is-arriving', 'is-landing', 'is-nt-wait' );
		} );
		$$( list, '.lamtd-row__glow' ).forEach( function ( g ) {
			g.remove();
		} );
		if ( ! canMove() ) {
			return;
		}
		var always = host.classList.contains( 'lamtd--arrive-always' ), once = host.classList.contains( 'lamtd--arrive-once' ), seen = once ? arrivedList() : [];
		var fresh = always || once ? rows.filter( function ( r ) {
			return r.getAttribute( 'data-arrive' ) && ! r.classList.contains( 'is-past' ) && seen.indexOf( arrivedKey( r ) ) < 0;
		} ) : [];
		// When most of the tour is new there is no list to drop into.
		if ( fresh.length > 1 && fresh.length > rows.length / 2 ) {
			fresh = [];
		}
		var write = host.classList.contains( 'lamtd--ntwrite-on' ) ? rows.filter( function ( r ) {
			return r.querySelector( '.lamtd-nt' );
		} ) : [];
		if ( ! fresh.length && ! write.length ) {
			return;
		}
		var near, any;
		function go( row, now ) {
			var t = Date.now(), at;
			if ( ! row.lamtdArrive ) {
				return;
			}
			var kind = row.lamtdArrive;
			row.lamtdArrive = '';
			near.unobserve( row );
			any.unobserve( row );
			if ( 'write' === kind ) {
				writeNotice( row, 250 );
				return;
			}
			arrivedSave( row );
			if ( now ) {
				row.classList.remove( 'is-arriving', 'is-nt-wait' );
				return;
			}
			// Two new dates together arrive one after the other.
			at = Math.max( t + 250, arriveAt );
			arriveAt = at + 480;
			setTimeout( arrive, at - t, row );
		}
		near = new window.IntersectionObserver( function ( entries ) {
			entries.forEach( function ( en ) {
				if ( en.isIntersecting ) {
					go( en.target );
				}
			} );
		}, { rootMargin: '0px 0px -22% 0px' } );
		// The last dates on a page can't scroll that far up, so being in view for a moment is enough.
		any = new window.IntersectionObserver( function ( entries ) {
			entries.forEach( function ( en ) {
				var row = en.target;
				clearTimeout( row.lamtdArriveT );
				if ( en.isIntersecting ) {
					row.lamtdArriveT = setTimeout( go, 900, row );
				}
			} );
		} );
		write.forEach( function ( r ) {
			r.classList.add( 'is-nt-wait' );
			r.lamtdArrive = 'write';
		} );
		fresh.forEach( function ( r ) {
			r.classList.add( 'is-arriving' );
			r.lamtdArrive = 'drop';
			r.lamtdRv = {}; // It has its own entrance, so "pages play in" leaves it alone.
		} );
		rows.forEach( function ( r ) {
			if ( r.lamtdArrive ) {
				near.observe( r );
				any.observe( r );
			}
		} );
		// Tabbing to a date that hasn't arrived shows it straight away.
		list.addEventListener( 'focusin', function ( e ) {
			var row = e.target.closest( '.lamtd-row' );
			if ( row && row.classList.contains( 'is-arriving' ) ) {
				go( row, true );
			}
		} );
	}

	// Plays a list's new dates again, for previews: window.lamtdArrive( list ).
	window.lamtdArrive = initArrive;

	/* ---------- Venue names: whole words only ---------- */
	// Names wrap between words. When one word is too long for its line, the name gets smaller until it fits.
	function initNames( list ) {
		var links = $$( list, '.lamtd-row .lamtd-venue > a' );
		if ( ! links.length || ! window.ResizeObserver ) {
			return;
		}
		// True when a word is broken over two lines, or runs past the end of its line.
		function broken( a, edge ) {
			var node = a.firstChild, range = document.createRange(), re = /\S+/g, m, boxes;
			if ( ! node || node.nodeType !== 3 ) {
				return false;
			}
			while ( ( m = re.exec( node.data ) ) ) {
				range.setStart( node, m.index );
				range.setEnd( node, m.index + m[ 0 ].length );
				boxes = range.getClientRects();
				if ( boxes.length && ( boxes[ boxes.length - 1 ].top - boxes[ 0 ].top > 2 || boxes[ 0 ].right > edge + 1 ) ) {
					return true;
				}
			}
			return false;
		}
		function fit( a ) {
			var edge, size, min;
			a.style.fontSize = '';
			edge = a.parentNode.getBoundingClientRect().right;
			if ( ! broken( a, edge ) ) {
				return;
			}
			size = parseFloat( window.getComputedStyle( a ).fontSize );
			min = Math.min( size, 13 );
			while ( size > min && broken( a, edge ) ) {
				size = Math.max( min, size - 1 );
				a.style.fontSize = size + 'px';
			}
		}
		// Also runs when a hidden date appears. Only a new width matters: fitting changes the height.
		var seen = new WeakMap(), ro = new ResizeObserver( function ( entries ) {
			entries.forEach( function ( e ) {
				var w = Math.round( e.contentRect.width );
				if ( w && seen.get( e.target ) !== w ) {
					seen.set( e.target, w );
					fit( e.target.querySelector( 'a' ) );
				}
			} );
		} );
		links.forEach( function ( a ) {
			ro.observe( a.parentNode );
		} );
		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( function () {
				links.forEach( function ( a ) {
					if ( a.offsetParent ) {
						fit( a );
					}
				} );
			} );
		}
	}

	function boot() {
		$$( document, '[data-lamtd-photos]' ).forEach( initPhotos );
		$$( document, '[data-lamtd-video]' ).forEach( initVideo );
		$$( document, '[data-lamtd-showcase]' ).forEach( initShowcase );
		$$( document, '[data-lamtd-list]' ).forEach( initList );
		$$( document, '.lamtd-chips' ).forEach( initChips );
		$$( document, '.lamtd-list' ).forEach( initArrive );
		$$( document, '.lamtd-list' ).forEach( initSwipeList );
		$$( document, '.lamtd-list' ).forEach( initFade );
		$$( document, '.lamtd-list' ).forEach( initNames );
		$$( document, '[data-lamtd-code]' ).forEach( initCode );
		$$( document, '[data-lamtd-countdown]' ).forEach( initCountdown );
		$$( document, '[data-lamtd-going]' ).forEach( initGoing );
		$$( document, '[data-lamtd-nudge]' ).forEach( initNudge );
		$$( document, '[data-lamtd-share]' ).forEach( initShare );
		$$( document, '[data-lamtd-fill]' ).forEach( initFill );
		initPlayIn();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();

/*
 * Ticket outlets: the Tickets button grows into a menu of outlets (desktop), a centred
 * pop-up, or a slide-up sheet (phones). One outlet never gets here: it is a plain link.
 */
( function () {
	'use strict';
	var open = null;

	function reduce() {
		return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	function phone() {
		return window.matchMedia && window.matchMedia( '(max-width: 600px)' ).matches;
	}

	function rootOf( el ) {
		var r = el.closest( '.lamtd' );
		while ( r && r.parentElement && r.parentElement.closest( '.lamtd' ) ) {
			r = r.parentElement.closest( '.lamtd' );
		}
		return r;
	}

	function place( o ) {
		var b = o.btn.getBoundingClientRect(), p = o.panel, vw = window.innerWidth, vh = window.innerHeight;
		var w = Math.min( Math.max( 340, b.width ), vw - 24, 400 );
		p.style.width = w + 'px';
		var h = p.offsetHeight;
		var left = Math.max( 12, Math.min( b.right - w, vw - w - 12 ) );
		var up = b.top + h > vh - 12 && b.bottom - h > 12;
		var top = up ? b.bottom - h : Math.max( 12, Math.min( b.top, vh - h - 12 ) );
		p.style.left = left + 'px';
		p.style.top = top + 'px';
		o.up = up;
		return { b: b, left: left, top: top, w: w, h: h };
	}

	function startClip( o, g ) {
		var r = getComputedStyle( o.btn ).borderTopLeftRadius || '999px';
		var t = g.b.top - g.top, l = g.b.left - g.left, rt = g.left + g.w - g.b.right, bt = g.top + g.h - g.b.bottom;
		return 'inset(' + Math.max( 0, t ) + 'px ' + Math.max( 0, rt ) + 'px ' + Math.max( 0, bt ) + 'px ' + Math.max( 0, l ) + 'px round ' + r + ')';
	}

	function close( now ) {
		var o = open;
		if ( ! o ) {
			return;
		}
		open = null;
		window.removeEventListener( 'scroll', o.onScroll, true );
		window.removeEventListener( 'resize', o.onScroll );
		document.removeEventListener( 'keydown', o.onKey );
		o.btn.setAttribute( 'aria-expanded', 'false' );
		var done = function () {
			o.wrap.classList.remove( 'is-open' );
			o.pop.remove();
			document.documentElement.classList.remove( 'lamtd-tix-lock' );
		};
		o.pop.classList.remove( 'is-in' );
		o.pop.classList.add( 'is-out' );
		if ( now || reduce() || o.anim === 'off' ) {
			done();
			return;
		}
		if ( o.mode === 'reveal' && o.panel.animate ) {
			var g = place( o );
			o.panel.animate( [ { clipPath: 'inset(0 round 18px)', opacity: 1 }, { clipPath: startClip( o, g ), opacity: 0.4 } ], { duration: 320, easing: 'cubic-bezier(.4,0,.6,1)', fill: 'forwards' } );
			setTimeout( function () {
				o.wrap.classList.remove( 'is-open' );
			}, 200 );
			setTimeout( done, 320 );
			return;
		}
		setTimeout( done, 340 );
	}

	function show( wrap ) {
		var btn = wrap.querySelector( '[data-lamtd-tix-open]' );
		var src = wrap.querySelector( '.lamtd-tix__panel' );
		var mode = phone() ? wrap.getAttribute( 'data-phone' ) : wrap.getAttribute( 'data-look' );
		if ( mode === 'off' ) {
			window.open( wrap.getAttribute( 'data-first' ), '_blank', 'noopener' );
			return;
		}
		if ( mode !== 'sheet' && mode !== 'popup' ) {
			mode = 'reveal';
		}
		var root = rootOf( wrap );
		var pop = document.createElement( 'div' );
		var keep = root ? root.className.split( /\s+/ ).filter( function ( c ) {
			return /^lamtd--|^lamtd-s-/.test( c );
		} ) : [];
		pop.className = 'lamtd lamtd-tixpop lamtd-tixpop--' + mode + ' ' + keep.join( ' ' );
		if ( root && root.getAttribute( 'style' ) ) {
			pop.setAttribute( 'style', root.getAttribute( 'style' ) );
		}
		pop.innerHTML = '<div class="lamtd-tixpop__bg"></div>';
		var panel = src.cloneNode( true );
		panel.hidden = false;
		panel.classList.add( 'lamtd-tix__panel--' + mode );
		panel.setAttribute( 'aria-modal', 'true' );
		if ( mode === 'sheet' ) {
			panel.insertAdjacentHTML( 'afterbegin', '<span class="lamtd-tix__grab" aria-hidden="true"></span>' );
		}
		pop.appendChild( panel );
		document.body.appendChild( pop );
		var o = { wrap: wrap, btn: btn, pop: pop, panel: panel, mode: mode, anim: wrap.getAttribute( 'data-anim' ) };
		open = o;
		btn.setAttribute( 'aria-expanded', 'true' );
		var still = reduce() || o.anim === 'off';
		if ( mode === 'reveal' ) {
			var g = place( o );
			panel.classList.toggle( 'is-up', o.up );
			wrap.classList.add( 'is-open' );
			if ( ! still && panel.animate ) {
				panel.animate( [ { clipPath: startClip( o, g ), opacity: 0.6 }, { clipPath: 'inset(0 round 18px)', opacity: 1 } ], { duration: 560, easing: 'cubic-bezier(.16,1,.3,1)' } );
			}
			o.onScroll = function () {
				var b = btn.getBoundingClientRect();
				if ( b.bottom < 0 || b.top > window.innerHeight ) {
					close( true );
					return;
				}
				place( o );
			};
			window.addEventListener( 'scroll', o.onScroll, true );
			window.addEventListener( 'resize', o.onScroll );
		} else {
			document.documentElement.classList.add( 'lamtd-tix-lock' );
			if ( mode === 'sheet' ) {
				drag( o );
			}
		}
		if ( still ) {
			pop.classList.add( 'is-still' );
		}
		// Next frame: play the slide/scale-in and the staggered outlet rows.
		requestAnimationFrame( function () {
			requestAnimationFrame( function () {
				pop.classList.add( 'is-in' );
			} );
		} );
		o.onKey = function ( e ) {
			if ( e.key === 'Escape' ) {
				close();
				btn.focus();
			} else if ( e.key === 'Tab' ) {
				var f = panel.querySelectorAll( 'a, button' ), a = f[ 0 ], z = f[ f.length - 1 ];
				if ( e.shiftKey && document.activeElement === a ) {
					e.preventDefault();
					z.focus();
				} else if ( ! e.shiftKey && document.activeElement === z ) {
					e.preventDefault();
					a.focus();
				}
			}
		};
		document.addEventListener( 'keydown', o.onKey );
		pop.querySelector( '.lamtd-tixpop__bg' ).addEventListener( 'click', function () {
			close();
		} );
		panel.querySelector( '.lamtd-tix__x' ).addEventListener( 'click', function () {
			close();
			btn.focus();
		} );
		panel.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'a.lamtd-tix__o' ) ) {
				setTimeout( close, 250 );
			}
		} );
		var first = panel.querySelector( 'a.lamtd-tix__o' );
		if ( first ) {
			setTimeout( function () {
				first.focus( { preventScroll: true } );
			}, still ? 0 : 200 );
		}
	}

	// Phones: drag the sheet down to close it.
	function drag( o ) {
		var y0 = 0, dy = 0, on = false, p = o.panel;
		p.addEventListener( 'touchstart', function ( e ) {
			if ( p.scrollTop > 0 ) {
				return;
			}
			on = true;
			y0 = e.touches[ 0 ].clientY;
			dy = 0;
			p.style.transition = 'none';
		}, { passive: true } );
		p.addEventListener( 'touchmove', function ( e ) {
			if ( ! on ) {
				return;
			}
			dy = Math.max( 0, e.touches[ 0 ].clientY - y0 );
			p.style.transform = 'translateY(' + dy + 'px)';
		}, { passive: true } );
		p.addEventListener( 'touchend', function () {
			if ( ! on ) {
				return;
			}
			on = false;
			p.style.transition = '';
			p.style.transform = '';
			if ( dy > 90 ) {
				close();
			}
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-lamtd-tix-open]' );
		if ( ! b || b.closest( '.lamtd-tixpop' ) ) {
			return;
		}
		e.preventDefault();
		var wrap = b.closest( '[data-lamtd-tix]' );
		if ( open && open.wrap === wrap ) {
			close();
			return;
		}
		close( true );
		show( wrap );
	} );
}() );
