/* Gobo Tour Dates — front end. No dependencies. */
( function () {
	'use strict';
	var cfg = window.GOBOTD || { rest: '/wp-json/gobo/v1/', nonce: '', i18n: {} };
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
		var rows = $$( list, '.gobotd-row' );
		var state = { chip: '', loc: '', fx: {} };
		var count = list.querySelector( '[data-gobotd-count]' );
		var none = list.querySelector( '[data-gobotd-none]' );
		var drawer = list.querySelector( '[data-gobotd-drawer]' );
		var openBtn = list.querySelector( '[data-gobotd-open]' );
		var fxCount = list.querySelector( '[data-gobotd-fxcount]' );

		// Long tours: rows out of view pause their looping animations, so hundreds of dates stay smooth.
		if ( rows.length > 40 && window.IntersectionObserver ) {
			var offIO = new window.IntersectionObserver( function ( es ) {
				es.forEach( function ( e ) {
					e.target.classList.toggle( 'gobotd-row--off', ! e.isIntersecting );
				} );
			}, { rootMargin: '300px 0px' } );
			rows.forEach( function ( r ) {
				offIO.observe( r );
			} );
		}

		// Add-ons can add their own filters: list.gobotdTests is a map of name => { test( row ), on() , clear() }.
		list.gobotdTests = list.gobotdTests || {};
		function matches( row ) {
			var d = row.dataset;
			for ( var x in list.gobotdTests ) {
				if ( list.gobotdTests[ x ].on() && ! list.gobotdTests[ x ].test( row ) ) {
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
			for ( var x in list.gobotdTests ) {
				if ( list.gobotdTests[ x ].on() ) {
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
			$$( list, '[data-gobotd-clear]' ).forEach( function ( b ) {
				if ( b.closest( '.gobotd-bar' ) ) {
					b.hidden = ! filtered;
				}
			} );
			var show = list.querySelector( '[data-gobotd-showbtn]' );
			if ( show ) {
				show.textContent = ( n === 1 ? t( 'result' ) : t( 'results' ).replace( '%d', n ) );
			}
		}

		$$( list, '[data-gobotd-chip]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state.chip = b.getAttribute( 'data-gobotd-chip' );
				$$( list, '[data-gobotd-chip]' ).forEach( function ( o ) {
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
			var wantBtn = wantTour && list.querySelector( '[data-gobotd-chip="' + wantTour.replace( /[^a-z0-9_-]/gi, '' ) + '"]' );
			if ( wantBtn ) {
				wantBtn.click();
			}
		} catch ( err ) {}

		var dd = list.querySelector( '[data-gobotd-dd]' );
		if ( dd ) {
			var ddBtn = dd.querySelector( '[data-gobotd-ddbtn]' ), menu = dd.querySelector( '[data-gobotd-ddmenu]' ), val = dd.querySelector( '[data-gobotd-ddval]' );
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
			$$( dd, '[data-gobotd-loc]' ).forEach( function ( o ) {
				o.addEventListener( 'click', function () {
					state.loc = o.getAttribute( 'data-gobotd-loc' );
					$$( dd, '[data-gobotd-loc]' ).forEach( function ( x ) {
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
			$$( drawer, '[data-gobotd-close]' ).forEach( function ( b ) {
				b.addEventListener( 'click', closeD );
			} );
			drawer.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					closeD();
				}
			} );
			$$( drawer, '[data-gobotd-group]' ).forEach( function ( fs ) {
				var g = fs.getAttribute( 'data-gobotd-group' );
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

		$$( list, '[data-gobotd-clear]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state = { chip: '', loc: '', fx: {} };
				$$( list, '[data-gobotd-chip]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
					o.setAttribute( 'aria-pressed', i === 0 ? 'true' : 'false' );
				} );
				$$( list, '[data-gobotd-loc]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
				} );
				var v = list.querySelector( '[data-gobotd-ddval]' );
				if ( v ) {
					v.textContent = t( 'all' );
				}
				$$( list, '.gobotd-fx input' ).forEach( function ( i ) {
					i.checked = false;
				} );
				for ( var x in list.gobotdTests ) {
					list.gobotdTests[ x ].clear();
				}
				apply();
			} );
		} );

		list.gobotdApply = apply;
		if ( count ) {
			apply();
		}
		list.dispatchEvent( new CustomEvent( 'gobotd:list', { bubbles: true } ) );
	}

	/* ---------- Passcode ---------- */
	function initCode( form ) {
		var err = form.querySelector( '[data-gobotd-err]' );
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
		var end = Number( box.getAttribute( 'data-gobotd-countdown' ) );
		var out = box.querySelector( '[data-gobotd-cd]' );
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
		var id = btn.getAttribute( 'data-gobotd-going' );
		var key = 'gobotd_going_' + id;
		var n = btn.querySelector( '[data-gobotd-going-n]' );
		var label = btn.querySelector( '[data-gobotd-going-label]' );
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
					set( j.going );
					try {
						if ( j.going ) {
							window.localStorage.setItem( key, '1' );
							window.localStorage.setItem( 'gobotd_nudge', '1' );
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
		var old = document.querySelector( '.gobotd-toast' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		var card = {};
		try {
			var base = btn.closest( '[data-gobotd-card-base]' );
			card = Object.assign( {}, base ? JSON.parse( base.getAttribute( 'data-gobotd-card-base' ) ) : {}, JSON.parse( btn.getAttribute( 'data-card' ) || '{}' ) );
		} catch ( e ) {}
		var root = btn.closest( '.gobotd' );
		var box = document.createElement( 'div' );
		box.className = 'gobotd gobotd-toast ' + ( root ? root.className.replace( /\bgobotd(-list|-single)?\b/g, '' ) : '' );
		box.setAttribute( 'role', 'status' );
		box.innerHTML = '<span class="gobotd-toast__ic" aria-hidden="true"></span><p></p><div class="gobotd-toast__btns"><button type="button" class="gobotd-btn" data-a="share"></button><button type="button" class="gobotd-link" data-a="no"></button></div>';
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
			seen = window.localStorage.getItem( 'gobotd_nudge' ) === '1';
		} catch ( e ) {}
		if ( seen ) {
			return;
		}
		el.hidden = false;
		var list = el.closest( '.gobotd-list' );
		var first = list && list.querySelector( '.gobotd-row:not([hidden]) .gobotd-going' );
		var done = function () {
			el.hidden = true;
			if ( first ) {
				first.classList.remove( 'is-nudge' );
			}
		};
		if ( first ) {
			first.classList.add( 'is-nudge' );
		}
		el.querySelector( '[data-gobotd-nudge-x]' ).addEventListener( 'click', function () {
			done();
			try {
				window.localStorage.setItem( 'gobotd_nudge', '1' );
			} catch ( e ) {}
		} );
		if ( list ) {
			list.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.gobotd-going' ) ) {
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
		var g = ctx.createLinearGradient( x, y, x + s, y + s );
		g.addColorStop( 0, '#FF6B6B' );
		g.addColorStop( 0.35, '#FFC93C' );
		g.addColorStop( 0.65, '#7AE582' );
		g.addColorStop( 1, '#4CC9F0' );
		var k = s / 24;
		rr( ctx, x, y, s, s, 7 * k );
		ctx.fillStyle = g;
		ctx.fill();
		ctx.beginPath();
		ctx.arc( x + 12 * k, y + 12 * k, 8.5 * k, 0, Math.PI * 2 );
		ctx.fillStyle = '#0A1033';
		ctx.fill();
		ctx.fillStyle = '#fff';
		ctx.beginPath();
		ctx.arc( x + 12 * k, y + 12 * k, 2.2 * k, 0, Math.PI * 2 );
		ctx.fill();
		for ( var i = 0; i < 6; i++ ) {
			var t = ( i * 60 - 90 ) * Math.PI / 180;
			ctx.beginPath();
			ctx.arc( x + ( 12 + 5 * Math.cos( t ) ) * k, y + ( 12 + 5 * Math.sin( t ) ) * k, 1.5 * k, 0, Math.PI * 2 );
			ctx.fill();
		}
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
		ctx.font = '700 46px ' + font;
		ctx.fillText( d.date, P, top + 90 );
		ctx.fillStyle = d.text;
		ctx.font = '700 44px ' + font;
		ctx.fillText( d.artist, P, H - 150 );
		ctx.fillStyle = d.muted;
		ctx.font = '500 34px ' + font;
		ctx.fillText( d.site, P, H - 100 );
		if ( d.mark ) {
			ctx.font = '700 32px ' + font;
			var tw = ctx.measureText( 'Gobo' ).width, bw = 60 + 14 + tw + 28, bx = W - P - bw, by = H - 150;
			ctx.fillStyle = 'rgba(255,255,255,.12)';
			rr( ctx, bx, by, bw, 76, 38 );
			ctx.fill();
			drawMark( ctx, bx + 10, by + 10, 56 );
			ctx.fillStyle = d.text;
			ctx.fillText( 'Gobo', bx + 10 + 56 + 14, by + 50 );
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
			var root = btn.closest( '.gobotd' ) || document.body;
			var font = getComputedStyle( root ).getPropertyValue( '--gobotd-font-head' ).trim();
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
			m.className = 'gobotd gobotd-modal';
			m.setAttribute( 'role', 'dialog' );
			m.setAttribute( 'aria-modal', 'true' );
			m.setAttribute( 'aria-label', L.title || 'Share card' );
			m.innerHTML = '<div class="gobotd-modal__box"><img class="gobotd-modal__img" alt=""><div class="gobotd-modal__side"><p class="gobotd-modal__t"></p><p class="gobotd-modal__n"></p><div class="gobotd-modal__btns"><button type="button" class="gobotd-btn" data-a="share"></button><a class="gobotd-btn gobotd-btn--line" data-a="download"></a><button type="button" class="gobotd-btn gobotd-btn--line" data-a="copy"></button><button type="button" class="gobotd-btn gobotd-btn--line" data-a="close"></button></div></div></div>';
			m.querySelector( 'img' ).src = url;
			m.querySelector( 'img' ).alt = ( d.head || '' ) + ' · ' + ( d.venue || '' );
			m.querySelector( '.gobotd-modal__t' ).textContent = L.title || 'Your share card';
			m.querySelector( '.gobotd-modal__n' ).textContent = L.note || '';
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
		var links = $$( ul, 'a[data-credit]' ), box = ul.parentNode, head = box && box.querySelector( '.gobotd-gallery__nav' );
		// From the band / From fans tabs.
		$$( box, '.gobotd-gallery__tabs button' ).forEach( function ( b, i, all ) {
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
				var more = box.querySelector( '[data-gobotd-photos-all]' );
				if ( more ) {
					more.hidden = ul.classList.contains( 'is-all' );
				}
			} );
		} );
		var all = box && box.querySelector( '[data-gobotd-photos-all]' );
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
					return ! li.classList.contains( 'is-out' ) && ( ! li.classList.contains( 'is-more' ) || ul.classList.contains( 'is-all' ) || ! ul.closest( '.gobotd--gallery-flow' ) );
				} );
				openLightbox( vis, Math.max( 0, vis.indexOf( a ) ) );
			} );
		} );
	}
	/* ---------- Showcase: the band's photos from a past show as a cinematic slideshow ----------
	 * One photo fills the stage; the next one sweeps, glides or dissolves in (style setting sc_fx)
	 * while the current one drifts away. Story-style bars time each photo; it pauses on hover,
	 * keyboard focus, off screen, in a background tab and while the lightbox is open.
	 */
	function initShowcase( sec ) {
		var stage = sec.querySelector( '.gobotd-sc__stage' ), ul = sec.querySelector( '.gobotd-photos' );
		if ( ! stage || ! ul ) {
			return;
		}
		var bars = sec.querySelector( '.gobotd-sc__bars' ), strip = sec.querySelector( '.gobotd-sc__strip' );
		var count = sec.querySelector( '.gobotd-sc__count b' ), total = sec.querySelector( '.gobotd-sc__count span' );
		var pauseBtn = sec.querySelector( '.gobotd-sc__pause' ), root = sec.closest( '.gobotd' ) || sec;
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var auto = 'off' !== sec.getAttribute( 'data-auto' ) && ! reduce;
		var fx = ( root.className.match( /gobotd--sc-(wipe|slide|fade)/ ) || [ 0, 'wipe' ] )[ 1 ];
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
			// Each photo zooms towards a different corner.
			li.style.setProperty( '--kx', [ 30, 70, 50, 25, 75 ][ i % 5 ] + '%' );
			li.style.setProperty( '--ky', [ 40, 30, 60, 65, 45 ][ i % 5 ] + '%' );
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
					b.className = 'gobotd-sc__thumb';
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
		$$( sec, '.gobotd-gallery__tabs button' ).forEach( function ( b ) {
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
				hold( 'lb', !! document.querySelector( '.gobotd-lb' ) );
			} ).observe( document.body, { childList: true } );
		}
	}
	function openLightbox( links, start ) {
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var EASE = 'cubic-bezier(.2,.8,.2,1)', n = links.length, idx = start, last = document.activeElement, busy = false;
		var m = document.createElement( 'div' );
		m.className = 'gobotd gobotd-lb';
		var lookEl = links[ 0 ] && links[ 0 ].closest( '[class*="gobotd--ig-"]' ), look = lookEl && lookEl.className.match( /gobotd--ig-[a-z]+/ );
		m.className += ' ' + ( look ? look[ 0 ] : 'gobotd--ig-brand' );
		m.setAttribute( 'role', 'dialog' );
		m.setAttribute( 'aria-modal', 'true' );
		m.innerHTML = '<div class="gobotd-lb__bg"></div><div class="gobotd-lb__track"></div>' +
			'<div class="gobotd-lb__top"><span class="gobotd-lb__count" aria-live="polite"></span><button type="button" class="gobotd-lb__btn" data-a="close"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div>' +
			'<button type="button" class="gobotd-lb__btn gobotd-lb__nav" data-a="prev"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M10 3L5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
			'<button type="button" class="gobotd-lb__btn gobotd-lb__nav" data-a="next"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true"><path d="M6 3l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' +
			'<div class="gobotd-lb__foot"><p class="gobotd-lb__cap"></p><div class="gobotd-lb__strip"></div></div>';
		var bg = m.querySelector( '.gobotd-lb__bg' ), track = m.querySelector( '.gobotd-lb__track' ), strip = m.querySelector( '.gobotd-lb__strip' );
		var count = m.querySelector( '.gobotd-lb__count' ), cap = m.querySelector( '.gobotd-lb__cap' );
		m.querySelector( '[data-a="prev"]' ).setAttribute( 'aria-label', t( 'prev' ) );
		m.querySelector( '[data-a="next"]' ).setAttribute( 'aria-label', t( 'next' ) );
		m.querySelector( '[data-a="close"]' ).setAttribute( 'aria-label', t( 'close' ) );
		if ( n < 2 ) {
			m.classList.add( 'is-single' );
		}
		var slides = links.map( function ( a, i ) {
			var f = document.createElement( 'figure' ), img = document.createElement( 'img' ), th = a.querySelector( 'img' );
			f.className = 'gobotd-lb__slide';
			img.alt = th ? th.alt : '';
			img.draggable = false;
			f.appendChild( img );
			track.appendChild( f );
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'gobotd-lb__thumb';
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
				var pill = links[ idx ].parentNode.querySelector( '.gobotd-igpill' ), il;
				if ( pill ) {
					il = pill.cloneNode( true );
				} else {
					il = document.createElement( 'a' );
					il.href = 'https://www.instagram.com/' + encodeURIComponent( ig ) + '/';
					il.target = '_blank';
					il.rel = 'noopener';
					il.className = 'gobotd-ig gobotd-igpill';
					il.textContent = '@' + ig;
				}
				il.classList.add( 'gobotd-lb__ig' );
				cap.appendChild( il );
			}
			$$( strip, '.gobotd-lb__thumb' ).forEach( function ( b, i ) {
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
			c.className = 'gobotd-lb__fly';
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
			document.documentElement.classList.add( 'gobotd-lb-open' );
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
				document.documentElement.classList.remove( 'gobotd-lb-open' );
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
			if ( reduce || ! th ) {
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
			} else if ( ! moved && ( ev.target === bg || ev.target.classList.contains( 'gobotd-lb__slide' ) ) ) {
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
		var link = row.querySelector( '.gobotd-acts a.gobotd-btn[target="_blank"], .gobotd-acts [data-gobotd-tix-open]' );
		if ( ! link || row.dataset.gobotdSwipe ) {
			return;
		}
		row.dataset.gobotdSwipe = '1';
		var act = document.createElement( 'span' );
		act.className = 'gobotd-swipe-act';
		act.setAttribute( 'aria-hidden', 'true' );
		act.textContent = ( link.firstChild && link.firstChild.nodeType === 3 ? link.firstChild.textContent : link.textContent ).trim();
		row.appendChild( act );
		var x0 = 0, y0 = 0, dx = 0, mode = '', w = 0, limit = 0;
		function set( d, anim ) {
			row.classList.toggle( 'is-anim', !! anim );
			row.style.setProperty( '--gobotd-sx', d + 'px' );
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
				if ( link.hasAttribute( 'data-gobotd-tix-open' ) ) {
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
		var rows = Array.prototype.slice.call( list.querySelectorAll( '.gobotd-row' ) );
		rows.forEach( initSwipe );
		// Once per visit, the first swipeable date peeks left so fans learn the gesture.
		var first = rows.filter( function ( r ) {
			return r.dataset.gobotdSwipe && r.offsetParent;
		} )[ 0 ];
		var seen = false;
		try {
			seen = sessionStorage.getItem( 'gobotd_swipe_hint' ) === '1';
			sessionStorage.setItem( 'gobotd_swipe_hint', '1' );
		} catch ( e ) {}
		if ( ! first || seen || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}
		setTimeout( function () {
			first.classList.add( 'is-anim', 'is-swiping' );
			first.style.setProperty( '--gobotd-sx', '-84px' );
			setTimeout( function () {
				first.style.setProperty( '--gobotd-sx', '0px' );
				setTimeout( function () {
					first.classList.remove( 'is-anim', 'is-swiping' );
				}, 450 );
			}, 1000 );
		}, 1000 );
	}

	// Tour buttons that scroll sideways get a fade and an arrow at the edge, so fans know there are more.
	function initChips( chips ) {
		if ( chips.parentNode.classList.contains( 'gobotd-chipwrap' ) ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'gobotd-chipwrap';
		chips.parentNode.insertBefore( box, chips );
		box.appendChild( chips );
		var more = document.createElement( 'button' );
		more.type = 'button';
		more.className = 'gobotd-chipmore';
		more.setAttribute( 'aria-label', ( window.GOBOTD && GOBOTD.i18n && GOBOTD.i18n.moreTours ) || 'More tours' );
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
		if ( list.gobotdFade || ! window.matchMedia || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}
		// Phones and tablets: narrow screens, or any touch-first device (iPads included, in any orientation).
		var mq = window.matchMedia( '(max-width: 1100px), (hover: none) and (pointer: coarse)' ), ticking = false;
		list.gobotdFade = function () {
			req();
		};
		function on() {
			var cl = list.closest( '.gobotd' ) ? list.closest( '.gobotd' ).classList : list.classList;
			return cl.contains( 'gobotd--fade-always' ) || ( cl.contains( 'gobotd--fade-mobile' ) && mq.matches );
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
				if ( en.target.classList.contains( 'gobotd-nofade' ) ) {
					en.target.classList.remove( 'is-fading' );
					return;
				}
				var r = en.target, st = r.style, hidden = 1 - en.intersectionRatio,
					top = en.intersectionRect.top > en.boundingClientRect.top + 1,
					out = top ? hidden : 0, inn = top ? 0 : hidden;
				r.classList.add( 'is-fading' );
				st.setProperty( '--gobotd-fo', ( 1 - Math.max( out * 0.85, inn * 0.8 ) ).toFixed( 3 ) );
				st.setProperty( '--gobotd-fs', ( 1 - out * 0.07 ).toFixed( 4 ) );
				st.setProperty( '--gobotd-fy', ( inn * 28 - out * 10 ).toFixed( 1 ) + 'px' );
			} );
		}, { threshold: steps } ) : null;
		function watch() {
			if ( io ) {
				list.querySelectorAll( '.gobotd-row' ).forEach( function ( r ) {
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
			var rows = list.querySelectorAll( '.gobotd-row' ), vh = window.innerHeight, active = on();
			for ( var i = 0; i < rows.length; i++ ) {
				var r = rows[ i ], st = r.style;
				// Add-ons mark a row that must hold still (an open map under it, say) with gobotd-nofade.
				if ( ! active || r.classList.contains( 'gobotd-nofade' ) ) {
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
				st.setProperty( '--gobotd-fo', o.toFixed( 3 ) );
				st.setProperty( '--gobotd-fs', ( 1 - out * 0.07 ).toFixed( 4 ) );
				st.setProperty( '--gobotd-fy', ( inn * 28 - out * 10 ).toFixed( 1 ) + 'px' );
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
		if ( el.gobotdFill ) {
			return;
		}
		el.gobotdFill = true;
		if ( el.closest( '.gobotd--leftanim-off' ) ) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reduce || ! window.IntersectionObserver || ! window.requestAnimationFrame ) {
			return;
		}
		var left = parseInt( el.getAttribute( 'data-gobotd-fill' ), 10 ), txt = el.querySelector( 'span' ), MS = 1400, busy = false;
		var tpl = txt ? txt.textContent.replace( /[\d\u2007]+/, String( left ) ) : '', at = tpl.indexOf( String( left ) );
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
			el.classList.remove( 'is-filling', 'is-filled', 'gobotd-fill--wait' );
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
		el.classList.add( 'gobotd-fill--wait' );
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

	// Add to calendar on a list row: a small menu (Apple / Outlook file, or Google). On a
	// phone it rises as a sheet from the bottom of the screen. Delegated, so rows the list
	// redraws keep working.
	var calOpen = null;
	function calMenu( cal ) {
		return cal.gobotdMenu || ( cal.gobotdMenu = cal.querySelector( '.gobotd-cal__menu' ) );
	}
	function closeCal( refocus ) {
		if ( ! calOpen ) {
			return;
		}
		var cal = calOpen, menu = calMenu( cal );
		calOpen = null;
		cal.classList.remove( 'is-open' );
		cal.querySelector( '.gobotd-cal__btn' ).setAttribute( 'aria-expanded', 'false' );
		menu.hidden = true;
		menu.classList.remove( 'is-sheet' );
		if ( menu.parentNode !== cal ) {
			cal.appendChild( menu );
		}
		var layer = document.querySelector( '.gobotd-cal-layer' );
		if ( layer ) {
			layer.remove();
		}
		if ( refocus ) {
			cal.querySelector( '.gobotd-cal__btn' ).focus();
		}
	}
	function openCal( cal ) {
		closeCal();
		var menu = calMenu( cal ), list = cal.closest( '.gobotd' ) || document.body;
		calOpen = cal;
		cal.classList.add( 'is-open' );
		cal.querySelector( '.gobotd-cal__btn' ).setAttribute( 'aria-expanded', 'true' );
		if ( window.matchMedia( '(max-width: 600px)' ).matches ) {
			// Lifted out of the list onto the page (keeping the list's colours and fonts),
			// so nothing in the row can clip or cover it.
			var layer = document.createElement( 'div' ), shade = document.createElement( 'div' );
			layer.className = ( list.className || '' ) + ' gobotd-cal-layer';
			shade.className = 'gobotd-cal-shade';
			layer.append( shade, menu );
			document.body.appendChild( layer );
			menu.classList.add( 'is-sheet' );
		}
		menu.hidden = false;
		menu.querySelector( 'a' ).focus( { preventScroll: true } );
	}
	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest ? e.target : e.target.parentNode;
		var btn = t.closest( '.gobotd-cal__btn' );
		if ( btn ) {
			e.preventDefault();
			e.stopPropagation();
			var cal = btn.closest( '[data-gobotd-cal]' );
			if ( calOpen === cal ) {
				closeCal();
			} else {
				openCal( cal );
			}
		} else if ( calOpen && t.closest( '.gobotd-cal__menu' ) ) {
			e.stopPropagation();
			setTimeout( closeCal, 150 );
		} else if ( calOpen ) {
			if ( t.closest( '.gobotd-cal-shade' ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
			closeCal();
		}
	}, true );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && calOpen ) {
			closeCal( true );
		}
	} );

	/* ---------- Play in: pages fill in piece by piece, as the set list does ---------- */
	var rvIO = null;
	function rvOff( el ) {
		var host = el.closest && el.closest( '.gobotd' );
		return host && host.classList.contains( 'gobotd--playin-off' );
	}
	function rvDone( e ) {
		var t = e.target;
		// Tidy up only when the last part (the slide) has finished, or the piece jumps its last few pixels.
		if ( t.classList && t.classList.contains( 'is-rv-in' ) && 'transform' === e.propertyName ) {
			t.classList.remove( 'gobotd-rv', 'is-rv-in' );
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
					var u = en.target, o = u.gobotdRv || {}, base = ( o.base || 0 ) + Math.min( i, 14 ) * ( o.step || 55 );
					rvIO.unobserve( u );
					( o.inner ? $$( u, ':scope > *' ) : [ u ] ).forEach( function ( t, j ) {
						t.style.setProperty( '--rv', ( base + j * 45 ) + 'ms' );
						t.classList.add( 'is-rv-in' );
					} );
					$$( u, '[data-gobotd-count]' ).forEach( countUp );
					if ( u.matches( '[data-gobotd-count]' ) ) {
						countUp( u );
					}
				} );
			}, { rootMargin: '0px 0px -6% 0px' } );
		}
		Array.prototype.forEach.call( units, function ( u ) {
			if ( ! u || u.gobotdRv || rvOff( u ) ) {
				return;
			}
			u.gobotdRv = opts;
			( opts.inner ? $$( u, ':scope > *' ) : [ u ] ).forEach( function ( t ) {
				t.classList.add( 'gobotd-rv' );
			} );
			var host = u.closest( '.gobotd' ) || document.body;
			if ( ! host.gobotdRvDone ) {
				host.gobotdRvDone = true;
				host.addEventListener( 'transitionend', rvDone );
			}
			rvIO.observe( u );
		} );
	}
	window.gobotdPlayIn = playIn;
	function countUp( el ) {
		if ( el.gobotdCounted ) {
			return;
		}
		el.gobotdCounted = true;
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
		$$( document, '.gobotd-rv, .is-rv-in' ).forEach( function ( el ) {
			el.classList.remove( 'gobotd-rv', 'is-rv-in' );
			el.style.removeProperty( '--rv' );
		} );
		$$( document, '.gobotd-single' ).forEach( function ( page ) {
			playIn( $$( page, ':scope > .gobotd-kicker, :scope > .gobotd-place, :scope > .gobotd-times, :scope > .gobotd-days' ), { step: 90 } );
			playIn( $$( page, '.gobotd-setlist .gobotd-gallery__head, .gobotd-sl li, .gobotd-sl__enc > .gobotd-lbl' ), { step: 38 } );
			playIn( $$( page, '.gobotd-gallery__head, .gobotd-gallery__tabs, .gobotd-gallery:not(.gobotd-sc) .gobotd-photos > li, .gobotd-sc__stage, .gobotd-sc__strip' ), { step: 60 } );
			playIn( $$( page, ':scope > *' ).filter( function ( el ) {
				return ! el.matches( '.gobotd-kicker, .gobotd-place, .gobotd-times, .gobotd-days, .gobotd-setlist, script, style' ) && ! el.querySelector( '.gobotd-photos, .gobotd-sl' ) && el.offsetHeight > 0;
			} ), { step: 80 } );
		} );
		$$( document, '.gobotd-list' ).forEach( function ( list ) {
			playIn( $$( list, '.gobotd-chips, .gobotd-tools, .gobotd-banner, .gobotd-tour-h' ), { step: 70 } );
			playIn( $$( list, '.gobotd-row' ), { inner: true, step: 50 } );
		} );
		$$( document, '.gobotd-merch' ).forEach( function ( m ) {
			playIn( $$( m, '.gobotd-merch__title, .gobotd-merch__item' ), { step: 60 } );
		} );
		// Add-ons list their own pieces: window.gobotdPlayInMore.push( [ selector, { step: 60 } ] ).
		( window.gobotdPlayInMore || [] ).forEach( function ( r ) {
			playIn( $$( document, r[ 0 ] ), r[ 1 ] );
		} );
	}

	function boot() {
		$$( document, '[data-gobotd-photos]' ).forEach( initPhotos );
		$$( document, '[data-gobotd-showcase]' ).forEach( initShowcase );
		$$( document, '[data-gobotd-list]' ).forEach( initList );
		$$( document, '.gobotd-chips' ).forEach( initChips );
		$$( document, '.gobotd-list' ).forEach( initSwipeList );
		$$( document, '.gobotd-list' ).forEach( initFade );
		$$( document, '[data-gobotd-code]' ).forEach( initCode );
		$$( document, '[data-gobotd-countdown]' ).forEach( initCountdown );
		$$( document, '[data-gobotd-going]' ).forEach( initGoing );
		$$( document, '[data-gobotd-nudge]' ).forEach( initNudge );
		$$( document, '[data-gobotd-share]' ).forEach( initShare );
		$$( document, '[data-gobotd-fill]' ).forEach( initFill );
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
		var r = el.closest( '.gobotd' );
		while ( r && r.parentElement && r.parentElement.closest( '.gobotd' ) ) {
			r = r.parentElement.closest( '.gobotd' );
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
			document.documentElement.classList.remove( 'gobotd-tix-lock' );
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
		var btn = wrap.querySelector( '[data-gobotd-tix-open]' );
		var src = wrap.querySelector( '.gobotd-tix__panel' );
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
			return /^gobotd--|^gobotd-s-/.test( c );
		} ) : [];
		pop.className = 'gobotd gobotd-tixpop gobotd-tixpop--' + mode + ' ' + keep.join( ' ' );
		if ( root && root.getAttribute( 'style' ) ) {
			pop.setAttribute( 'style', root.getAttribute( 'style' ) );
		}
		pop.innerHTML = '<div class="gobotd-tixpop__bg"></div>';
		var panel = src.cloneNode( true );
		panel.hidden = false;
		panel.classList.add( 'gobotd-tix__panel--' + mode );
		panel.setAttribute( 'aria-modal', 'true' );
		if ( mode === 'sheet' ) {
			panel.insertAdjacentHTML( 'afterbegin', '<span class="gobotd-tix__grab" aria-hidden="true"></span>' );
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
			document.documentElement.classList.add( 'gobotd-tix-lock' );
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
		pop.querySelector( '.gobotd-tixpop__bg' ).addEventListener( 'click', function () {
			close();
		} );
		panel.querySelector( '.gobotd-tix__x' ).addEventListener( 'click', function () {
			close();
			btn.focus();
		} );
		panel.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'a.gobotd-tix__o' ) ) {
				setTimeout( close, 250 );
			}
		} );
		var first = panel.querySelector( 'a.gobotd-tix__o' );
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
		var b = e.target.closest( '[data-gobotd-tix-open]' );
		if ( ! b || b.closest( '.gobotd-tixpop' ) ) {
			return;
		}
		e.preventDefault();
		var wrap = b.closest( '[data-gobotd-tix]' );
		if ( open && open.wrap === wrap ) {
			close();
			return;
		}
		close( true );
		show( wrap );
	} );
}() );
