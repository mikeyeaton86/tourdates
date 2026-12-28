/**
 * Laminate Tour Dates Pro: Songbook. Filter, search, sort and open songs; numbers
 * count up and the bars fill as the list comes into view.
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Laminate Lite plays these in as they come into view).
	( window.lamtdPlayInMore = window.lamtdPlayInMore || [] ).push( [ '.lamtdp-sb__head, .lamtdp-sb__chips, .lamtdp-sb__bar, .lamtdp-sbt', { step: 70 } ] );
	( window.lamtdPlayInMore = window.lamtdPlayInMore || [] ).push( [ '.lamtdp-sb__list > li', { step: 35 } ] );

	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function countUp( el ) {
		var to = parseInt( el.getAttribute( 'data-count' ), 10 ) || 0, t0 = 0;
		if ( reduce || to < 2 ) {
			return;
		}
		var step = function ( now ) {
			t0 = t0 || now;
			var t = Math.min( 1, ( now - t0 ) / 900 ), e = 1 - Math.pow( 1 - t, 3 );
			el.textContent = Math.round( to * e );
			if ( t < 1 ) {
				requestAnimationFrame( step );
			}
		};
		el.textContent = '0';
		requestAnimationFrame( step );
	}

	// A percentage counts up from 0 as its bar or ring fills. Only the number's text
	// node changes, so the % sign and any markup around it stay put.
	function countPct( el, delay ) {
		var tn = el && el.firstChild;
		if ( reduce || ! tn || 3 !== tn.nodeType ) {
			return;
		}
		var m = /^(\d+)(.*)$/.exec( tn.nodeValue );
		if ( ! m || +m[ 1 ] < 2 ) {
			return;
		}
		var to = +m[ 1 ], rest = m[ 2 ], t0 = 0;
		tn.nodeValue = '0' + rest;
		var step = function ( now ) {
			t0 = t0 || now;
			var t = Math.min( 1, Math.max( 0, ( now - t0 - ( delay || 0 ) ) / 1000 ) ), e = 1 - Math.pow( 1 - t, 3 );
			tn.nodeValue = Math.round( to * e ) + rest;
			if ( t < 1 ) {
				requestAnimationFrame( step );
			}
		};
		requestAnimationFrame( step );
	}

	function boot( root ) {
		if ( root.lamtdpSb ) {
			return;
		}
		root.lamtdpSb = true;
		var list = root.querySelector( '.lamtdp-sb__list' );
		if ( ! list ) {
			return;
		}
		var items = Array.prototype.slice.call( list.children ), filter = '', q = '';

		// Bars fill and stats count up the first time they are seen.
		var seen = function ( el ) {
			el.classList.add( 'is-seen' );
			countPct( el.querySelector( '.lamtdp-sb__pct > b' ), ( Math.max( 0, items.indexOf( el ) ) % 8 ) * 45 );
		};
		if ( 'IntersectionObserver' in window && ! reduce ) {
			var io = new IntersectionObserver( function ( es ) {
				es.forEach( function ( e ) {
					if ( e.isIntersecting ) {
						io.unobserve( e.target );
						if ( e.target.matches( '[data-count]' ) ) {
							countUp( e.target );
						} else {
							var i = items.indexOf( e.target );
							e.target.style.setProperty( '--d', ( Math.max( 0, i ) % 8 ) * 45 + 'ms' );
							seen( e.target );
						}
					}
				} );
			}, { rootMargin: '0px 0px -8% 0px' } );
			items.forEach( function ( li ) {
				io.observe( li );
			} );
			root.querySelectorAll( '[data-count]' ).forEach( function ( el ) {
				io.observe( el );
			} );
		} else {
			items.forEach( seen );
		}

		// Filter and search, with the rows that stay gliding into their new places.
		var apply = function () {
			var first = {};
			items.forEach( function ( li ) {
				if ( ! li.hidden ) {
					first[ li.getAttribute( 'data-key' ) ] = li.getBoundingClientRect().top;
				}
			} );
			var shown = 0;
			items.forEach( function ( li ) {
				var tag = li.getAttribute( 'data-tag' );
				var okF = ! filter || tag === filter || ( 'rare' === filter && ( 'once' === tag || 'new' === tag ) ) || ( 'staple' === filter && 'often' === tag );
				var okQ = ! q || li.getAttribute( 'data-name' ).indexOf( q ) > -1;
				li.hidden = ! ( okF && okQ );
				shown += li.hidden ? 0 : 1;
			} );
			root.classList.toggle( 'is-empty', ! shown );
			if ( reduce ) {
				return;
			}
			items.forEach( function ( li ) {
				if ( li.hidden ) {
					return;
				}
				var k = li.getAttribute( 'data-key' ), top = li.getBoundingClientRect().top;
				if ( k in first ) {
					var dy = first[ k ] - top;
					if ( Math.abs( dy ) > 1 ) {
						li.animate( [ { transform: 'translateY(' + dy + 'px)' }, { transform: 'none' } ], { duration: 420, easing: 'cubic-bezier(.2,.8,.2,1)' } );
					}
				} else {
					li.animate( [ { opacity: 0, transform: 'translateY(10px) scale(.98)' }, { opacity: 1, transform: 'none' } ], { duration: 360, easing: 'cubic-bezier(.2,.8,.2,1)' } );
				}
			} );
		};
		root.querySelectorAll( '[data-sb-filter]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				filter = b.getAttribute( 'data-sb-filter' );
				root.querySelectorAll( '[data-sb-filter]' ).forEach( function ( x ) {
					x.classList.toggle( 'is-on', x === b );
					x.setAttribute( 'aria-pressed', x === b ? 'true' : 'false' );
				} );
				apply();
			} );
		} );
		var search = root.querySelector( '[data-sb-search]' );
		if ( search ) {
			search.addEventListener( 'input', function () {
				q = search.value.trim().toLowerCase();
				apply();
			} );
		}
		var sort = root.querySelector( '[data-sb-sort]' );
		if ( sort ) {
			sort.addEventListener( 'change', function () {
				var by = sort.value, num = function ( li, a ) {
					return parseInt( li.getAttribute( a ), 10 );
				};
				var first = {};
				items.forEach( function ( li ) {
					first[ li.getAttribute( 'data-key' ) ] = li.getBoundingClientRect().top;
				} );
				items.sort( function ( a, b ) {
					if ( 'az' === by ) {
						return a.getAttribute( 'data-name' ) < b.getAttribute( 'data-name' ) ? -1 : 1;
					}
					if ( 'recent' === by ) {
						return num( b, 'data-last' ) - num( a, 'data-last' ) || num( b, 'data-plays' ) - num( a, 'data-plays' );
					}
					if ( 'rare' === by ) {
						var pa = num( a, 'data-plays' ) || 999, pb = num( b, 'data-plays' ) || 999;
						return pa - pb;
					}
					return num( b, 'data-plays' ) - num( a, 'data-plays' );
				} );
				items.forEach( function ( li ) {
					list.appendChild( li );
				} );
				if ( ! reduce ) {
					items.forEach( function ( li ) {
						var dy = first[ li.getAttribute( 'data-key' ) ] - li.getBoundingClientRect().top;
						if ( ! li.hidden && Math.abs( dy ) > 1 ) {
							li.animate( [ { transform: 'translateY(' + dy + 'px)' }, { transform: 'none' } ], { duration: 520, easing: 'cubic-bezier(.2,.8,.2,1)' } );
						}
					} );
				}
			} );
		}

		// Streaming links on one line: fade the edge that has more to swipe to.
		var rows = root.querySelectorAll( '.lamtdp-sb__listen.is-text ul, .lamtdp-sb__listen.is-chips ul' );
		var edges = function ( ul ) {
			ul.classList.toggle( 'is-more-l', ul.scrollLeft > 4 );
			ul.classList.toggle( 'is-more-r', ul.scrollWidth - ul.clientWidth - ul.scrollLeft > 4 );
		};
		rows.forEach( function ( ul ) {
			ul.addEventListener( 'scroll', function () {
				edges( ul );
			}, { passive: true } );
			edges( ul );
			if ( 'ResizeObserver' in window ) {
				new ResizeObserver( function () {
					edges( ul );
				} ).observe( ul );
			}
		} );
		// Logos follow the links' own text colour: light text gets the light logos.
		var ink = document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
		root.querySelectorAll( '.lamtdp-sb__listen.has-logos' ).forEach( function ( box ) {
			var a = box.querySelector( '.lamtdp-sb__svc' );
			if ( ! ink || ! a ) {
				return;
			}
			ink.fillStyle = getComputedStyle( a ).color;
			ink.fillRect( 0, 0, 1, 1 );
			var c = ink.getImageData( 0, 0, 1, 1 ).data;
			box.classList.toggle( 'is-lit', c[ 0 ] * 0.299 + c[ 1 ] * 0.587 + c[ 2 ] * 0.114 > 140 );
		} );
		// The Listen menu closes on a tap elsewhere, on Escape, and once a service is picked.
		var menus = root.querySelectorAll( 'details.lamtdp-sb__listen' );
		var shut = function ( e ) {
			menus.forEach( function ( m ) {
				if ( m.open && ( ! e || ! m.contains( e.target ) || e.target.closest( 'a' ) ) ) {
					m.open = false;
				}
			} );
		};
		if ( menus.length ) {
			document.addEventListener( 'click', shut );
			root.addEventListener( 'keydown', function ( e ) {
				var m = 'Escape' === e.key && e.target.closest( 'details.lamtdp-sb__listen[open]' );
				if ( m ) {
					m.open = false;
					m.querySelector( 'summary' ).focus();
				}
			} );
		}

		// Vote for a song at an upcoming show, right from the Songbook.
		var CFG = window.LAMTDP_SB || { i18n: {} };
		var T = CFG.i18n || {};
		var store = function () {
			try {
				return JSON.parse( localStorage.getItem( 'lamtdp_sbv' ) || '{}' ) || {};
			} catch ( err ) {
				return {};
			}
		};
		var mark = function ( b, pct ) {
			b.classList.add( 'is-voted' );
			b.setAttribute( 'aria-pressed', 'true' );
			b.disabled = true;
			b.querySelector( 'span' ).textContent = T.voted || 'You voted for it';
			b.querySelector( 'i' ).innerHTML = '<svg viewBox="0 0 16 16" width="13" height="13"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			if ( 'number' === typeof pct && pct > 0 ) {
				var where = b.parentNode.querySelector( '.lamtdp-sb__where' );
				var em = where && where.querySelector( 'em' );
				if ( where && ! em ) {
					em = document.createElement( 'em' );
					where.appendChild( em );
				}
				if ( em ) {
					em.textContent = ( T.share || '%d%% of fans voted for it here' ).replace( '%d', pct ).replace( '%%', '%' );
				}
			}
		};
		var mine = store();
		root.querySelectorAll( '[data-sb-vote]' ).forEach( function ( b ) {
			if ( mine[ b.dataset.show + ':' + b.dataset.song ] ) {
				mark( b );
			}
		} );
		root.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-sb-vote]' );
			if ( ! b || b.disabled ) {
				return;
			}
			e.stopPropagation();
			b.classList.add( 'is-busy' );
			var api = window.lamtdpPreviewRest || function ( path, body ) {
				return fetch( ( CFG.rest || '/wp-json/laminate-pro/v1/' ) + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( body ), credentials: 'same-origin' } ).then( function ( r ) {
					return r.json().then( function ( j ) {
						if ( ! r.ok ) {
							throw j;
						}
						return j;
					} );
				} );
			};
			api( 'setlist/one', { show: +b.dataset.show, song: b.dataset.song } ).then( function ( j ) {
				var all = store();
				all[ b.dataset.show + ':' + b.dataset.song ] = 1;
				try {
					localStorage.setItem( 'lamtdp_sbv', JSON.stringify( all ) );
				} catch ( err ) {}
				b.classList.remove( 'is-busy' );
				b.classList.add( 'is-pop' );
				mark( b, j && j.pct );
			} ).catch( function ( j ) {
				b.classList.remove( 'is-busy' );
				b.querySelector( 'span' ).textContent = ( j && j.message ) || T.failed || 'Try again';
			} );
		} );

		// Open a song: the panel unfolds and its rings fill; one song open at a time.
		var toggle = function ( li, open ) {
			var row = li.querySelector( '.lamtdp-sb__row' );
			items.forEach( function ( x ) {
				if ( x !== li && x.classList.contains( 'is-open' ) ) {
					x.classList.remove( 'is-open' );
					x.querySelector( '.lamtdp-sb__row' ).setAttribute( 'aria-expanded', 'false' );
				}
			} );
			li.classList.toggle( 'is-open', open );
			row.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) {
				li.querySelectorAll( '.lamtdp-sb__ring > b' ).forEach( function ( b ) {
					countPct( b, 250 );
				} );
			}
		};
		list.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-sb-vote]' ) ) {
				return;
			}
			var row = e.target.closest( '.lamtdp-sb__row' );
			if ( ! row ) {
				return;
			}
			var li = row.parentNode, open = ! li.classList.contains( 'is-open' );
			toggle( li, open );
			if ( open && ! reduce ) {
				setTimeout( function () {
					var r = li.getBoundingClientRect();
					if ( r.bottom > window.innerHeight ) {
						window.scrollBy( { top: Math.min( r.bottom - window.innerHeight + 24, r.top - 80 ), behavior: 'smooth' } );
					}
				}, 380 );
			}
		} );

		// A link from a set list (#song-key) opens that song and brings it into view,
		// clear of any sticky header.
		var place = function ( li ) {
			window.scrollTo( { top: li.getBoundingClientRect().top + window.pageYOffset - Math.min( 220, window.innerHeight * 0.24 ), behavior: 'instant' } );
		};
		var linked = function () {
			var m = /^#song-([a-z0-9]+)$/.exec( window.location.hash );
			var li = m && items.filter( function ( x ) {
				return x.getAttribute( 'data-key' ) === m[ 1 ];
			} )[ 0 ];
			if ( ! li ) {
				return null;
			}
			if ( li.hidden ) {
				q = '';
				if ( search ) {
					search.value = '';
				}
				var all = root.querySelector( '[data-sb-filter=""]' );
				if ( all ) {
					all.click();
				} else {
					filter = '';
					apply();
				}
			}
			if ( ! li.classList.contains( 'is-open' ) ) {
				toggle( li, true );
			}
			place( li );
			li.querySelector( '.lamtdp-sb__row' ).focus( { preventScroll: true, focusVisible: false } );
			return li;
		};
		window.addEventListener( 'hashchange', linked );
		var first = linked();
		if ( first && 'complete' !== document.readyState ) {
			// Fonts and pictures above the list can still move it; settle once, unless the fan has moved on.
			var moved = false, on = function () {
				moved = true;
			};
			[ 'wheel', 'touchstart', 'keydown', 'pointerdown' ].forEach( function ( t ) {
				window.addEventListener( t, on, { once: true, passive: true } );
			} );
			window.addEventListener( 'load', function () {
				if ( ! moved ) {
					place( first );
				}
			} );
		}
	}

	function start() {
		document.querySelectorAll( '[data-lamtdp-songbook]' ).forEach( boot );
	}
	window.lamtdpSongbookBoot = start;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
