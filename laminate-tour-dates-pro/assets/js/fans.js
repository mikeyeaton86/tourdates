/**
 * Laminate Pro fan uploads: "I was there" and the photo / memory form on show pages.
 *
 * @package LaminateTourDatesPro
 */
( function () {
	'use strict';
	// Fill in like the rest of the page (Laminate Lite plays these in as they come into view).
	( window.lamtdPlayInMore = window.lamtdPlayInMore || [] ).push( [ '.lamtdp-memory, .lamtdp-up', { step: 70 } ] );

	var C = window.LAMTDP_FANS || { rest: '', i18n: {} };
	function t( k ) {
		return C.i18n[ k ] || k;
	}
	function store( k, v ) {
		try {
			if ( v === undefined ) {
				return window.localStorage.getItem( k );
			}
			if ( v === null ) {
				window.localStorage.removeItem( k );
			} else {
				window.localStorage.setItem( k, v );
			}
		} catch ( e ) {}
		return null;
	}

	function initThere( btn ) {
		var id = btn.getAttribute( 'data-lamtdp-there' ), key = 'lamtdp_there_' + id;
		var n = btn.querySelector( '[data-lamtdp-there-n]' ), label = btn.querySelector( '[data-lamtdp-there-label]' ), orig = label.textContent;
		function set( on ) {
			btn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			label.textContent = on ? t( 'there' ) : orig;
		}
		set( store( key ) === '1' );
		btn.addEventListener( 'click', function () {
			var undo = btn.getAttribute( 'aria-pressed' ) === 'true';
			btn.disabled = true;
			fetch( C.rest + 'there/' + id, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { undo: undo } ) } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( j ) {
					if ( j && typeof j.count !== 'undefined' ) {
						n.textContent = Number( j.count ).toLocaleString();
						set( j.there );
						store( key, j.there ? '1' : null );
						if ( j.there ) {
							btn.classList.remove( 'is-pop' );
							void btn.offsetWidth;
							btn.classList.add( 'is-pop' );
						}
					}
				} )
				.catch( function () {} )
				.then( function () {
					btn.disabled = false;
				} );
		} );
	}

	function initForm( sec ) {
		var form = sec.querySelector( '[data-lamtdp-form]' ), add = sec.querySelector( '[data-lamtdp-add]' );
		if ( ! form || ! add ) {
			return;
		}
		var id = sec.getAttribute( 'data-lamtdp-fans' );
		var input = form.querySelector( '[data-lamtdp-files]' ), thumbs = form.querySelector( '[data-lamtdp-thumbs]' );
		var drop = form.querySelector( '[data-lamtdp-drop]' ), msg = form.querySelector( '[data-lamtdp-msg]' );
		var max = Number( form.getAttribute( 'data-max' ) ) || 6, mb = Number( form.getAttribute( 'data-mb' ) ) || 10;
		var files = [];

		function say( text, bad ) {
			msg.textContent = text || '';
			msg.classList.toggle( 'is-bad', !! bad );
		}
		function open( on ) {
			form.hidden = ! on;
			add.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			add.hidden = on;
			if ( on ) {
				form.classList.remove( 'is-in' );
				void form.offsetWidth;
				form.classList.add( 'is-in' );
				form.elements.name.focus( { preventScroll: true } );
				form.classList.remove( 'is-sent' );
				say( '' );
			}
		}
		function draw() {
			thumbs.innerHTML = '';
			files.forEach( function ( f, i ) {
				var li = document.createElement( 'li' ), img = document.createElement( 'img' ), x = document.createElement( 'button' );
				img.alt = '';
				img.src = URL.createObjectURL( f );
				img.onload = function () {
					URL.revokeObjectURL( img.src );
				};
				x.type = 'button';
				x.textContent = '×';
				x.setAttribute( 'aria-label', t( 'remove' ) );
				x.addEventListener( 'click', function () {
					files.splice( i, 1 );
					draw();
				} );
				li.appendChild( img );
				li.appendChild( x );
				thumbs.appendChild( li );
			} );
			drop.classList.toggle( 'has-files', files.length > 0 );
		}
		function take( list ) {
			var big = false, many = false;
			Array.prototype.forEach.call( list, function ( f ) {
				if ( ! /^image\/(jpeg|png|webp)$/.test( f.type ) ) {
					return;
				}
				if ( f.size > mb * 1048576 ) {
					big = true;
					return;
				}
				if ( files.length >= max ) {
					many = true;
					return;
				}
				files.push( f );
			} );
			draw();
			say( many ? t( 'tooMany' ) : big ? t( 'tooBig' ) : '', many || big );
		}

		add.addEventListener( 'click', function () {
			open( true );
		} );
		form.querySelector( '[data-lamtdp-cancel]' ).addEventListener( 'click', function () {
			open( false );
			add.focus();
		} );
		input.addEventListener( 'change', function () {
			take( input.files );
			input.value = '';
		} );
		[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
			drop.addEventListener( ev, function ( e ) {
				e.preventDefault();
				drop.classList.add( 'is-over' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( ev ) {
			drop.addEventListener( ev, function () {
				drop.classList.remove( 'is-over' );
			} );
		} );
		drop.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			if ( e.dataTransfer ) {
				take( e.dataTransfer.files );
			}
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var name = form.elements.name.value.trim(), text = form.elements.text.value.trim();
			if ( ! name ) {
				say( t( 'needName' ), true );
				form.elements.name.focus();
				return;
			}
			if ( ! files.length && ! text ) {
				say( t( 'needSome' ), true );
				return;
			}
			if ( ! form.elements.consent.checked ) {
				say( t( 'needOk' ), true );
				form.elements.consent.focus();
				return;
			}
			var fd = new FormData();
			fd.append( 'name', name );
			fd.append( 'text', text );
			fd.append( 'ig', form.elements.ig ? form.elements.ig.value : '' );
			fd.append( 'consent', '1' );
			fd.append( 'website', form.elements.website.value );
			files.forEach( function ( f ) {
				fd.append( 'photos[]', f, f.name );
			} );
			var btn = form.querySelector( '[type="submit"]' );
			btn.disabled = true;
			say( t( 'sending' ) );
			fetch( C.rest + 'memory/' + id, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) {
					return r.json().then( function ( j ) {
						return { ok: r.ok, j: j };
					} );
				} )
				.then( function ( res ) {
					if ( ! res.ok ) {
						say( ( res.j && res.j.message ) || t( 'failed' ), true );
						return;
					}
					files = [];
					draw();
					form.reset();
					form.classList.add( 'is-sent' );
					say( t( 'thanks' ) );
				} )
				.catch( function () {
					say( t( 'failed' ), true );
				} )
				.then( function () {
					btn.disabled = false;
				} );
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-lamtdp-there]' ).forEach( function ( b ) {
			if ( ! b.lamtdp ) {
				b.lamtdp = true;
				initThere( b );
			}
		} );
		document.querySelectorAll( '[data-lamtdp-fans]' ).forEach( function ( s ) {
			if ( ! s.lamtdp ) {
				s.lamtdp = true;
				initForm( s );
			}
		} );
	}
	window.lamtdpFansBoot = boot;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
