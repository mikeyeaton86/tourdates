/* Arc Tour Dates — front end. No dependencies. */
( function () {
	'use strict';
	var cfg = window.ARCTD || { rest: '/wp-json/arc/v1/', nonce: '', i18n: {} };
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
		var rows = $$( list, '.arctd-row' );
		var state = { chip: '', loc: '', fx: {} };
		var count = list.querySelector( '[data-arctd-count]' );
		var none = list.querySelector( '[data-arctd-none]' );
		var drawer = list.querySelector( '[data-arctd-drawer]' );
		var openBtn = list.querySelector( '[data-arctd-open]' );
		var fxCount = list.querySelector( '[data-arctd-fxcount]' );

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
			$$( list, '[data-arctd-clear]' ).forEach( function ( b ) {
				if ( b.closest( '.arctd-bar' ) ) {
					b.hidden = ! filtered;
				}
			} );
			var show = list.querySelector( '[data-arctd-showbtn]' );
			if ( show ) {
				show.textContent = ( n === 1 ? t( 'result' ) : t( 'results' ).replace( '%d', n ) );
			}
		}

		$$( list, '[data-arctd-chip]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state.chip = b.getAttribute( 'data-arctd-chip' );
				$$( list, '[data-arctd-chip]' ).forEach( function ( o ) {
					var on = o === b;
					o.classList.toggle( 'is-on', on );
					o.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				} );
				apply();
			} );
		} );

		var dd = list.querySelector( '[data-arctd-dd]' );
		if ( dd ) {
			var ddBtn = dd.querySelector( '[data-arctd-ddbtn]' ), menu = dd.querySelector( '[data-arctd-ddmenu]' ), val = dd.querySelector( '[data-arctd-ddval]' );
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
			$$( dd, '[data-arctd-loc]' ).forEach( function ( o ) {
				o.addEventListener( 'click', function () {
					state.loc = o.getAttribute( 'data-arctd-loc' );
					$$( dd, '[data-arctd-loc]' ).forEach( function ( x ) {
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
			$$( drawer, '[data-arctd-close]' ).forEach( function ( b ) {
				b.addEventListener( 'click', closeD );
			} );
			drawer.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					closeD();
				}
			} );
			$$( drawer, '[data-arctd-group]' ).forEach( function ( fs ) {
				var g = fs.getAttribute( 'data-arctd-group' );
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

		$$( list, '[data-arctd-clear]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				state = { chip: '', loc: '', fx: {} };
				$$( list, '[data-arctd-chip]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
					o.setAttribute( 'aria-pressed', i === 0 ? 'true' : 'false' );
				} );
				$$( list, '[data-arctd-loc]' ).forEach( function ( o, i ) {
					o.classList.toggle( 'is-on', i === 0 );
				} );
				var v = list.querySelector( '[data-arctd-ddval]' );
				if ( v ) {
					v.textContent = t( 'all' );
				}
				$$( list, '.arctd-fx input' ).forEach( function ( i ) {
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
		var err = form.querySelector( '[data-arctd-err]' );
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
		var end = Number( box.getAttribute( 'data-arctd-countdown' ) );
		var out = box.querySelector( '[data-arctd-cd]' );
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
		var id = btn.getAttribute( 'data-arctd-going' );
		var key = 'arctd_going_' + id;
		var n = btn.querySelector( '[data-arctd-going-n]' );
		var label = btn.querySelector( '[data-arctd-going-label]' );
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
						} else {
							window.localStorage.removeItem( key );
						}
					} catch ( e ) {}
				} )
				.catch( function () {} )
				.then( function () {
					btn.disabled = false;
				} );
		} );
	}

	/* ---------- Share ---------- */
	function initShare( btn ) {
		btn.addEventListener( 'click', function () {
			var data = { title: btn.getAttribute( 'data-title' ), url: btn.getAttribute( 'data-url' ) };
			if ( navigator.share ) {
				navigator.share( data ).catch( function () {} );
			} else if ( navigator.clipboard ) {
				navigator.clipboard.writeText( data.url );
				btn.textContent = '✓';
			}
		} );
	}

	function boot() {
		$$( document, '[data-arctd-list]' ).forEach( initList );
		$$( document, '[data-arctd-code]' ).forEach( initCode );
		$$( document, '[data-arctd-countdown]' ).forEach( initCountdown );
		$$( document, '[data-arctd-going]' ).forEach( initGoing );
		$$( document, '[data-arctd-share]' ).forEach( initShare );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
