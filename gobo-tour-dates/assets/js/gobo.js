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

		function matches( row ) {
			var d = row.dataset;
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
			var filtered = !! ( state.chip || state.loc || picks );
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
				apply();
			} );
		} );

		if ( count ) {
			apply();
		}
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

	/* ---------- Photo lightbox ---------- */
	function initPhotos( ul ) {
		var links = $$( ul, 'a' );
		links.forEach( function ( a, i ) {
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var idx = i, last = document.activeElement;
				var m = document.createElement( 'div' );
				m.className = 'gobotd gobotd-modal gobotd-lb';
				m.setAttribute( 'role', 'dialog' );
				m.setAttribute( 'aria-modal', 'true' );
				m.innerHTML = '<figure><img alt=""><figcaption></figcaption></figure><button type="button" class="gobotd-x" data-a="prev">‹</button><button type="button" class="gobotd-x" data-a="next">›</button><button type="button" class="gobotd-x" data-a="close">×</button>';
				var img = m.querySelector( 'img' ), cap = m.querySelector( 'figcaption' );
				m.querySelector( '[data-a="prev"]' ).setAttribute( 'aria-label', t( 'prev' ) );
				m.querySelector( '[data-a="next"]' ).setAttribute( 'aria-label', t( 'next' ) );
				m.querySelector( '[data-a="close"]' ).setAttribute( 'aria-label', t( 'close' ) );
				var show = function ( n ) {
					idx = ( n + links.length ) % links.length;
					img.src = links[ idx ].href;
					var th = links[ idx ].querySelector( 'img' );
					img.alt = th ? th.alt : '';
					cap.textContent = links[ idx ].getAttribute( 'data-credit' ) || '';
				};
				var close = function () {
					m.remove();
					document.removeEventListener( 'keydown', key );
					if ( last ) {
						last.focus();
					}
				};
				var key = function ( ev ) {
					if ( ev.key === 'Escape' ) {
						close();
					} else if ( ev.key === 'ArrowLeft' ) {
						show( idx - 1 );
					} else if ( ev.key === 'ArrowRight' ) {
						show( idx + 1 );
					}
				};
				m.addEventListener( 'click', function ( ev ) {
					var act = ev.target.getAttribute && ev.target.getAttribute( 'data-a' );
					if ( act === 'prev' ) {
						show( idx - 1 );
					} else if ( act === 'next' ) {
						show( idx + 1 );
					} else if ( act === 'close' || ev.target === m ) {
						close();
					}
				} );
				document.addEventListener( 'keydown', key );
				show( idx );
				document.body.appendChild( m );
				m.querySelector( '[data-a="close"]' ).focus();
			} );
		} );
	}

	// Phones: swipe a date left to open its tickets. The buttons stay, so this is only a shortcut.
	function initSwipe( row ) {
		var link = row.querySelector( '.gobotd-acts a.gobotd-btn[target="_blank"]' );
		if ( ! link || row.dataset.gobotdSwipe ) {
			return;
		}
		row.dataset.gobotdSwipe = '1';
		var act = document.createElement( 'span' );
		act.className = 'gobotd-swipe-act';
		act.setAttribute( 'aria-hidden', 'true' );
		act.textContent = link.textContent.trim();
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
				window.open( link.href, '_blank', 'noopener' );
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
				if ( ! active ) {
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
	function boot() {
		$$( document, '[data-gobotd-photos]' ).forEach( initPhotos );
		$$( document, '[data-gobotd-list]' ).forEach( initList );
		$$( document, '.gobotd-chips' ).forEach( initChips );
		$$( document, '.gobotd-list' ).forEach( initSwipeList );
		$$( document, '.gobotd-list' ).forEach( initFade );
		$$( document, '[data-gobotd-code]' ).forEach( initCode );
		$$( document, '[data-gobotd-countdown]' ).forEach( initCountdown );
		$$( document, '[data-gobotd-going]' ).forEach( initGoing );
		$$( document, '[data-gobotd-nudge]' ).forEach( initNudge );
		$$( document, '[data-gobotd-share]' ).forEach( initShare );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
