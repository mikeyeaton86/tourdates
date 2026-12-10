/**
 * Gobo Pro: "Near me" and "My shows" filters on the tour list.
 *
 * @package GoboTourDatesPro
 */
( function () {
	'use strict';
	var C = window.GOBOTDP_NEAR || { rest: '', unit: 'km', i18n: {} };
	var MI = 1.609344;
	var RADII = C.unit === 'mi' ? [ 25, 50, 100, 250, 500 ] : [ 25, 50, 100, 250, 500, 1000 ];
	function t( k ) {
		return C.i18n[ k ] || k;
	}
	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text !== undefined ) {
			e.textContent = text;
		}
		return e;
	}
	function km( a, b, c, d ) {
		var r = Math.PI / 180, x = Math.sin( ( c - a ) * r / 2 ), y = Math.sin( ( d - b ) * r / 2 );
		var h = x * x + Math.cos( a * r ) * Math.cos( c * r ) * y * y;
		return 12742 * Math.asin( Math.min( 1, Math.sqrt( h ) ) );
	}
	function fmt( k ) {
		var v = C.unit === 'mi' ? k / MI : k;
		v = v < 10 ? Math.round( v * 10 ) / 10 : Math.round( v / ( v > 200 ? 10 : 1 ) ) * ( v > 200 ? 10 : 1 );
		return v.toLocaleString() + ' ' + C.unit;
	}
	function load() {
		try {
			return JSON.parse( localStorage.getItem( 'gobotdp_near' ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}
	function save( v ) {
		try {
			localStorage.setItem( 'gobotdp_near', JSON.stringify( v ) );
		} catch ( e ) {}
	}

	function init( list ) {
		var rows = [].slice.call( list.querySelectorAll( '.gobotd-row' ) );
		var tests = list.gobotdTests || ( list.gobotdTests = {} );
		var apply = function () {
			if ( list.gobotdApply ) {
				list.gobotdApply();
			}
		};

		/* ---------- Near me ---------- */
		var nb = list.querySelector( '[data-gobotdp-near]' );
		if ( nb ) {
			var btn = nb.querySelector( 'button' ), menu = nb.querySelector( '.gobotdp-near__menu' ), label = nb.querySelector( '[data-label]' );
			var where = nb.querySelector( '[data-where]' ), radii = nb.querySelector( '[data-radii]' );
			var saved = load() || {};
			var near = { on: false, at: saved.at || null, r: saved.r || ( C.unit === 'mi' ? Math.round( +nb.getAttribute( 'data-km' ) / MI ) : +nb.getAttribute( 'data-km' ) ) || 100 };
			var dist = function ( row ) {
				var la = parseFloat( row.getAttribute( 'data-lat' ) ), ln = parseFloat( row.getAttribute( 'data-lng' ) );
				return isNaN( la ) || isNaN( ln ) || ! near.at ? Infinity : km( near.at.lat, near.at.lng, la, ln );
			};
			var limit = function () {
				return C.unit === 'mi' ? near.r * MI : near.r;
			};
			tests.near = {
				on: function () {
					return near.on && !! near.at;
				},
				test: function ( row ) {
					return dist( row ) <= limit();
				},
				clear: function () {
					near.on = false;
					paint();
				},
			};
			var tags = function () {
				rows.forEach( function ( row ) {
					var tag = row.querySelector( '.gobotdp-dist' );
					if ( ! tests.near.on() ) {
						if ( tag ) {
							tag.remove();
						}
						return;
					}
					var d = dist( row );
					if ( d === Infinity ) {
						return;
					}
					if ( ! tag ) {
						var meta = row.querySelector( '.gobotd-meta' );
						if ( ! meta ) {
							return;
						}
						tag = el( 'span', 'gobotdp-dist' );
						meta.insertBefore( tag, meta.firstChild );
					}
					tag.textContent = t( 'away' ).replace( '%s', fmt( d ) );
				} );
			};
			var close = function () {
				menu.hidden = true;
				btn.setAttribute( 'aria-expanded', 'false' );
			};
			var open = function () {
				draw();
				menu.hidden = false;
				// Keep the menu inside the list, wherever the button sits.
				var lr = list.getBoundingClientRect(), nr = nb.getBoundingClientRect();
				menu.style.maxWidth = ( lr.width - 16 ) + 'px';
				menu.style.left = '0px';
				var mr = menu.getBoundingClientRect(), x = 0;
				if ( mr.right > lr.right - 8 ) {
					x = lr.right - 8 - mr.right;
				}
				if ( nr.left + x < lr.left + 8 ) {
					x = lr.left + 8 - nr.left;
				}
				menu.style.left = x + 'px';
				btn.setAttribute( 'aria-expanded', 'true' );
			};
			var paint = function () {
				var on = tests.near.on();
				btn.classList.toggle( 'is-on', on );
				btn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				label.textContent = on ? t( 'within' ).replace( '%s', near.r.toLocaleString() + ' ' + C.unit ) : t( 'near' );
				tags();
			};
			var set = function ( at ) {
				near.at = at;
				near.on = true;
				save( { at: at, r: near.r } );
				paint();
				apply();
				draw();
			};
			var locate = function () {
				if ( ! navigator.geolocation ) {
					open();
					return;
				}
				label.textContent = t( 'finding' );
				btn.classList.add( 'is-busy' );
				navigator.geolocation.getCurrentPosition( function ( p ) {
					btn.classList.remove( 'is-busy' );
					set( { lat: p.coords.latitude, lng: p.coords.longitude, name: '' } );
				}, function () {
					btn.classList.remove( 'is-busy' );
					paint();
					open();
					var i = menu.querySelector( 'input' );
					if ( i ) {
						i.focus();
					}
				}, { timeout: 8000, maximumAge: 6e5 } );
			};
			var draw = function () {
				where.innerHTML = '';
				if ( near.at ) {
					where.appendChild( el( 'p', 'gobotdp-near__from', t( 'from' ).replace( '%s', near.at.name || t( 'here' ) ) ) );
				}
				var f = el( 'form', 'gobotdp-near__form' );
				var i = el( 'input', 'gobotd-input' );
				i.name = 'q';
				i.placeholder = t( 'ask' );
				i.setAttribute( 'aria-label', t( 'ask' ) );
				i.autocomplete = 'address-level2';
				var go = el( 'button', 'gobotd-btn', t( 'go' ) );
				go.type = 'submit';
				f.appendChild( i );
				f.appendChild( go );
				var msg = el( 'p', 'gobotdp-near__msg' );
				f.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					var q = i.value.trim();
					if ( q.length < 2 ) {
						return;
					}
					go.disabled = true;
					fetch( C.rest + 'place?q=' + encodeURIComponent( q ), { credentials: 'same-origin' } ).then( function ( r ) {
						return r.json().then( function ( j ) {
							if ( ! r.ok ) {
								throw new Error( j.message || t( 'nohit' ) );
							}
							set( { lat: j.lat, lng: j.lng, name: j.name } );
						} );
					} ).catch( function ( err ) {
						msg.textContent = err.message || t( 'nohit' );
					} ).then( function () {
						go.disabled = false;
					} );
				} );
				where.appendChild( f );
				where.appendChild( msg );
				if ( navigator.geolocation ) {
					var me = el( 'button', 'gobotd-opt gobotdp-near__me', t( 'useLoc' ) );
					me.type = 'button';
					me.addEventListener( 'click', locate );
					where.appendChild( me );
				}
				radii.innerHTML = '';
				RADII.forEach( function ( r ) {
					var b = el( 'button', 'gobotd-opt' + ( r === near.r ? ' is-on' : '' ) );
					b.type = 'button';
					b.appendChild( document.createTextNode( r.toLocaleString() + ' ' + C.unit ) );
					var n = 0;
					if ( near.at ) {
						rows.forEach( function ( row ) {
							if ( dist( row ) <= ( C.unit === 'mi' ? r * MI : r ) ) {
								n++;
							}
						} );
						b.appendChild( el( 'span', '', String( n ) ) );
					}
					b.addEventListener( 'click', function () {
						near.r = r;
						save( { at: near.at, r: r } );
						if ( near.at ) {
							near.on = true;
						}
						paint();
						apply();
						draw();
					} );
					radii.appendChild( b );
				} );
				if ( near.on ) {
					var off = el( 'button', 'gobotd-link gobotdp-near__off', t( 'off' ) );
					off.type = 'button';
					off.addEventListener( 'click', function () {
						near.on = false;
						paint();
						apply();
						close();
					} );
					radii.appendChild( off );
				}
			};
			btn.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				if ( ! menu.hidden ) {
					close();
				} else if ( ! near.on && near.at ) {
					near.on = true;
					paint();
					apply();
					open();
				} else if ( ! near.at ) {
					locate();
				} else {
					open();
				}
			} );
			document.addEventListener( 'click', function ( e ) {
				if ( ! nb.contains( e.target ) ) {
					close();
				}
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && ! menu.hidden ) {
					close();
					btn.focus();
				}
			} );
		}

		/* ---------- My shows ---------- */
		var mb = list.querySelector( '[data-gobotdp-mine]' );
		if ( mb ) {
			var mine = false, nBadge = mb.querySelector( '[data-n]' );
			var going = function ( row ) {
				return !! row.querySelector( '[data-gobotd-going][aria-pressed="true"]' );
			};
			var hint = null;
			var count = function () {
				var n = rows.filter( going ).length;
				nBadge.hidden = ! n;
				nBadge.textContent = n;
				var none = list.querySelector( '[data-gobotd-none]' );
				if ( none ) {
					if ( ! hint ) {
						hint = el( 'span', 'gobotdp-mine__hint', t( 'mineNo' ) + ' ' );
						none.insertBefore( hint, none.firstChild );
					}
					hint.hidden = ! ( mine && ! n );
				}
			};
			tests.mine = {
				on: function () {
					return mine;
				},
				test: going,
				clear: function () {
					mine = false;
					mb.classList.remove( 'is-on' );
					mb.setAttribute( 'aria-pressed', 'false' );
					count();
				},
			};
			mb.addEventListener( 'click', function () {
				mine = ! mine;
				mb.classList.toggle( 'is-on', mine );
				mb.setAttribute( 'aria-pressed', mine ? 'true' : 'false' );
				count();
				apply();
			} );
			list.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '[data-gobotd-going]' ) ) {
					setTimeout( function () {
						count();
						if ( mine ) {
							apply();
						}
					}, 60 );
				}
			} );
			setTimeout( count, 300 );
		}
		apply();
	}

	function boot() {
		document.querySelectorAll( '.gobotd-list' ).forEach( function ( list ) {
			if ( list.gobotdpNear || ! list.querySelector( '[data-gobotdp-near], [data-gobotdp-mine]' ) ) {
				return;
			}
			if ( ! list.gobotdApply ) {
				list.addEventListener( 'gobotd:list', function () {
					if ( ! list.gobotdpNear ) {
						list.gobotdpNear = true;
						init( list );
					}
				} );
				return;
			}
			list.gobotdpNear = true;
			init( list );
		} );
	}
	window.gobotdpNearBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			setTimeout( boot, 0 );
		} );
	} else {
		boot();
	}
}() );
