( function ( $ ) {
	// Show screen: running order lines (add, remove, drag, and a typical night to start from).
	function initRunning() {
		var $list = $( '[data-lamtd-run]' ), tpl = $( '[data-lamtd-run-tpl]' ).html(), next = $list.children().length;
		if ( ! $list.length || ! tpl ) {
			return;
		}
		function field( $row, key ) {
			return $row.find( '[name$="[' + key + ']"]' );
		}
		function add( row ) {
			var $row = $( $.trim( tpl.replace( /__i__/g, next++ ) ) );
			$.each( row || {}, function ( k, v ) { field( $row, k ).val( v ); } );
			$list.append( $row );
			return $row;
		}
		$( '[data-lamtd-run-add]' ).on( 'click', function () {
			field( add(), 'time' ).trigger( 'focus' );
		} );
		$list.on( 'click', '[data-lamtd-run-x]', function () {
			$( this ).closest( 'li' ).remove();
		} );
		$( '[data-lamtd-run-fill]' ).on( 'click', function () {
			var d = $( this ).data();
			// Keep what is already written; only empty lines make way.
			$list.children().filter( function () { return ! $.trim( field( $( this ), 'name' ).val() ); } ).remove();
			add( { time: $( '[name="lamtd[doors]"]' ).val() || '', name: d.doors, kind: 'info' } );
			var $sup = add( { time: $( '[name="lamtd[time]"]' ).val() || '', note: d.support } );
			add( { name: d.artist } );
			add( { name: d.curfew, kind: 'info' } );
			field( $sup, 'name' ).trigger( 'focus' );
		} );
		if ( $.fn.sortable ) {
			$list.sortable( { handle: '.lamtd-sections__grip', items: '> li', tolerance: 'pointer', forcePlaceholderSize: true } );
		}
	}

	// Show screen: the notice fields that matter for the chosen notice, and a live preview.
	function initNotice() {
		var $box = $( '[data-lamtd-nt]' ), $pv = $( '[data-lamtd-ntpv]' ), types = $box.data( 'types' );
		if ( ! $box.length || ! types ) {
			return;
		}
		function val( k ) { return $.trim( $( '[name="lamtd[' + k + ']"]' ).val() || '' ); }
		function paint() {
			var key = $( '[name="lamtd[status]"]' ).val() === 'cancelled' ? 'cancelled' : val( 'notice' ), t = types[ key ];
			var any = key && key !== 'cancelled', off = key === 'cancelled' || key === 'postponed';
			$( '[data-nt-for]' ).each( function () {
				var f = String( $( this ).data( 'ntFor' ) ).split( ' ' );
				$( this ).toggle( !! key && ( f.indexOf( key ) > -1 || ( any && f.indexOf( 'any' ) > -1 ) || ( ! off && f.indexOf( 'until' ) > -1 ) ) );
			} );
			var text = t ? ( any && val( 'notice_text' ) ) || t[ 0 ] : '';
			$pv.prop( 'hidden', ! text );
			if ( ! text ) {
				return;
			}
			var moved = [ 'rescheduled', 'venue', 'bigger' ].indexOf( key ) > -1, old = [];
			if ( moved && val( 'old_date' ) ) {
				old.push( new Date( val( 'old_date' ) + 'T12:00' ).toLocaleDateString( document.documentElement.lang || undefined, { day: 'numeric', month: 'short' } ) );
			}
			if ( moved && val( 'old_venue' ) ) {
				old.push( val( 'old_venue' ) );
			}
			$pv.find( '.lamtd-nt' ).attr( 'class', 'lamtd-nt lamtd-nt--' + ( key === 'custom' ? val( 'notice_tone' ) || 'new' : t[ 1 ] ) );
			$pv.find( '.lamtd-nt__ic' ).html( t[ 2 ] );
			$pv.find( '.lamtd-nt__t' ).text( text );
			$pv.find( '.lamtd-nt__was' ).toggle( !! old.length ).find( 'del' ).text( old.join( ', ' ) );
			$pv.find( '.lamtd-nt__note' ).text( val( 'notice_note' ) );
		}
		// "Just added" goes stale, so suggest two weeks. The artist can change or clear it.
		$( '[name="lamtd[notice]"]' ).on( 'change', function () {
			var $u = $( '[name="lamtd[notice_until]"]' ), d = new Date();
			if ( this.value === 'added' && ! $u.val() ) {
				d.setDate( d.getDate() + 14 );
				$u.val( d.getFullYear() + '-' + ( '0' + ( d.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + d.getDate() ).slice( -2 ) ).data( 'auto', $u.val() );
			} else if ( this.value !== 'added' && $u.data( 'auto' ) && $u.val() === $u.data( 'auto' ) ) {
				$u.val( '' );
			}
		} );
		$box.on( 'input change', 'input, select', paint );
		$( '[name="lamtd[status]"]' ).on( 'change', paint );
		paint();
	}

	// Show screen: the "Nearly sold out" badge, as a percentage or in the artist's own words.
	function initNear() {
		var $n = $( '[data-lamtd-near]' ), $st = $( '[name="lamtd[status]"]' );
		if ( ! $n.length ) {
			return;
		}
		function paint() {
			var own = $n.find( '[name="lamtd[near_mode]"]:checked' ).val() === 'text';
			var left = Math.max( 0, Math.min( 100, parseInt( $n.find( '[name="lamtd[left]"]' ).val(), 10 ) || 0 ) );
			var fill = $n.find( '[type=range]' ).val(), $b = $n.find( '.lamtd-badge' );
			$n.toggle( $st.val() === 'near' );
			$n.find( '[data-near]' ).each( function () {
				$( this ).toggle( ( $( this ).data( 'near' ) === 'text' ) === own );
			} );
			$n.find( 'output' ).text( fill + '%' );
			$b.toggleClass( 'lamtd-fill', own || left > 0 ).css( '--lamtd-fill', ( own ? fill : 100 - left ) + '%' );
			$b.children().text( own ? $.trim( $n.find( '[name="lamtd[near_text]"]' ).val() ) || $n.data( 'plain' ) : ( left ? String( $n.data( 'pct' ) ).replace( '0', left ) : $n.data( 'plain' ) ) );
		}
		$n.on( 'input change', 'input', paint );
		$st.on( 'change', paint );
		paint();
	}

	$( function () {
		var $type = $( '[data-lamtd-type]' );
		function toggle() {
			var fest = $type.val() === 'festival';
			$( '.lamtd-fest' ).toggle( fest );
			$( '.lamtd-show' ).toggle( ! fest );
		}
		$( document ).on( 'click', '[data-lamtd-addday]', function () {
			var $last = $( this ).prevAll( 'input[type=date]' ).first();
			$last.clone().val( '' ).insertAfter( $last ).trigger( 'focus' );
		} );
		var $g = $( '[data-lamtd-gallery]' ), $thumbs = $( '[data-lamtd-thumbs]' );
		function syncIds() {
			$g.val( $thumbs.children().map( function () { return $( this ).data( 'id' ); } ).get().join( ',' ) );
		}
		// Photos for before the show: the same row, without the crop tool.
		var $m = $( '[data-lamtd-media]' ), $shots = $( '[data-lamtd-medialist]' );
		function syncMedia() {
			$m.val( $shots.children().map( function () { return $( this ).data( 'id' ); } ).get().join( ',' ) );
		}
		if ( $shots.sortable ) {
			$shots.sortable( { tolerance: 'pointer', update: syncMedia } );
		}
		$shots.on( 'click', '.lamtd-thumb-x', function () {
			$( this ).parent().remove();
			syncMedia();
		} );
		$( '[data-lamtd-addmedia]' ).on( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var $b = $( this ), frame = wp.media( { title: $b.data( 'title' ), library: { type: 'image' }, multiple: 'add' } );
			frame.on( 'select', function () {
				frame.state().get( 'selection' ).each( function ( a ) {
					var d = a.toJSON();
					if ( ! $shots.children( '[data-id="' + d.id + '"]' ).length ) {
						$( '<li>' ).attr( 'data-id', d.id ).append( $( '<img>' ).attr( { src: d.sizes && d.sizes.thumbnail ? d.sizes.thumbnail.url : d.url, alt: '' } ), $( '<button type="button" class="lamtd-thumb-x">×</button>' ).attr( 'aria-label', $b.data( 'remove' ) ) ).appendTo( $shots );
					}
				} );
				syncMedia();
			} );
			frame.open();
		} );
		initRunning();
		initNotice();
		initNear();
		if ( $thumbs.sortable ) {
			$thumbs.sortable( { tolerance: 'pointer', update: syncIds } );
		}
		// Crop: pick the point of a photo that stays in view, with live previews of both shapes.
		var $crop = $( '[data-lamtd-crop]' ), $cropLi = null;
		function cropAt() {
			var v = $cropLi.find( 'input' ).val() || $cropLi.find( '.lamtd-thumb-crop' ).attr( 'data-auto' );
			return v.split( ',' ).map( Number );
		}
		function cropDraw() {
			var p = cropAt();
			$crop.find( '[data-crop-dot]' ).css( { left: p[ 0 ] + '%', top: p[ 1 ] + '%' } );
			$crop.find( '[data-crop-view]' ).css( { objectPosition: p[ 0 ] + '% ' + p[ 1 ] + '%' } );
		}
		function cropSet( x, y ) {
			var c = function ( n ) {
				return Math.max( 0, Math.min( 100, Math.round( n ) ) );
			};
			$cropLi.find( 'input' ).val( c( x ) + ',' + c( y ) );
			cropDraw();
		}
		function cropClose() {
			$crop.prop( 'hidden', true );
			$thumbs.children().removeClass( 'is-crop' );
			$cropLi = null;
		}
		$thumbs.on( 'click', '.lamtd-thumb-crop', function () {
			$cropLi = $( this ).parent();
			$cropLi.addClass( 'is-crop' ).siblings().removeClass( 'is-crop' );
			$crop.find( 'img' ).attr( 'src', $( this ).attr( 'data-src' ) );
			$crop.prop( 'hidden', false );
			cropDraw();
			$crop.find( '[data-crop-dot]' ).trigger( 'focus' );
		} );
		$crop.find( '.lamtd-crop__photo' ).on( 'pointerdown pointermove', function ( e ) {
			var o = e.originalEvent, r = this.getBoundingClientRect();
			if ( ! $cropLi || ( 'pointermove' === e.type && ! ( o.buttons & 1 ) ) || ( 'pointerdown' === e.type && o.button ) ) {
				return;
			}
			e.preventDefault();
			if ( 'pointerdown' === e.type && this.setPointerCapture ) {
				this.setPointerCapture( o.pointerId );
			}
			cropSet( ( o.clientX - r.left ) / r.width * 100, ( o.clientY - r.top ) / r.height * 100 );
		} );
		$crop.find( '[data-crop-dot]' ).on( 'keydown', function ( e ) {
			var d = { ArrowLeft: [ -2, 0 ], ArrowRight: [ 2, 0 ], ArrowUp: [ 0, -2 ], ArrowDown: [ 0, 2 ] }[ e.key ], p;
			if ( d && $cropLi ) {
				e.preventDefault();
				p = cropAt();
				cropSet( p[ 0 ] + d[ 0 ], p[ 1 ] + d[ 1 ] );
			}
		} );
		$crop.on( 'click', '[data-crop-auto]', function () {
			$cropLi.find( 'input' ).val( '' );
			cropDraw();
		} );
		$crop.on( 'click', '[data-crop-done]', function () {
			var $b = $cropLi.find( '.lamtd-thumb-crop' );
			cropClose();
			$b.trigger( 'focus' );
		} );
		$thumbs.on( 'click', '.lamtd-thumb-x', function () {
			if ( $cropLi && $cropLi[ 0 ] === this.parentNode ) {
				cropClose();
			}
			$( this ).parent().remove();
			syncIds();
		} );
		$( '[data-lamtd-addphotos]' ).on( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var $b = $( this );
			var frame = wp.media( { title: $b.data( 'title' ), button: { text: $b.data( 'button' ) }, library: { type: 'image' }, multiple: 'add' } );
			frame.on( 'select', function () {
				frame.state().get( 'selection' ).each( function ( a ) {
					var d = a.toJSON(), src = d.sizes && d.sizes.thumbnail ? d.sizes.thumbnail.url : d.url;
					if ( $thumbs.children( '[data-id="' + d.id + '"]' ).length ) {
						return;
					}
					var $li = $( '<li>' ).attr( 'data-id', d.id ).data( 'id', d.id );
					$li.append( $( '<img>' ).attr( { src: src, alt: '' } ) ).append( $( '<button type="button" class="lamtd-thumb-x">×</button>' ).attr( 'aria-label', 'Remove photo' ) );
					if ( d.nonces && d.nonces.update ) { // Only photos this person may edit.
						$li.append( $( '<button type="button" class="lamtd-thumb-crop"></button>' ).text( $b.data( 'crop' ) ).attr( {
							'data-src': d.sizes && d.sizes.large ? d.sizes.large.url : d.url,
							'data-auto': '50,' + ( d.width && d.height && d.width / d.height < 1.25 ? 18 : 35 ),
						} ), $( '<input type="hidden">' ).attr( 'name', 'lamtd_focus[' + d.id + ']' ).val( d.lamtdFocus || '' ) );
					}
					$thumbs.append( $li );
				} );
				syncIds();
			} );
			frame.open();
		} );
		if ( $type.length ) {
			$type.on( 'change', toggle );
			toggle();
		}
		// Ask before anything that can't be undone.
		$( document ).on( 'click', '[data-confirm]', function ( e ) {
			if ( ! window.confirm( $( this ).data( 'confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
} )( jQuery );

// Ticket outlets: add and remove rows on the show edit screen.
( function () {
	function renumber( list ) {
		Array.prototype.forEach.call( list.children, function ( li, i ) {
			li.querySelectorAll( '[name]' ).forEach( function ( f ) {
				f.name = f.name.replace( /\[(\d+)\](?=\[[a-z]+\]$)/, '[' + i + ']' );
			} );
		} );
	}
	document.addEventListener( 'click', function ( e ) {
		var add = e.target.closest( '[data-lamtd-outlets-add]' );
		if ( add ) {
			var list = add.parentElement.querySelector( '[data-lamtd-outlets-rows]' );
			var last = list.lastElementChild;
			var row = last.cloneNode( true );
			row.querySelectorAll( 'input, select' ).forEach( function ( f ) {
				if ( f.type === 'checkbox' ) {
					f.checked = false;
				} else if ( f.type === 'hidden' ) {
					f.remove();
				} else {
					f.value = '';
				}
			} );
			list.appendChild( row );
			renumber( list );
			var first = row.querySelector( 'select, input' );
			if ( first ) {
				first.focus();
			}
			return;
		}
		var del = e.target.closest( '[data-lamtd-outlets-del]' );
		if ( del ) {
			var li = del.closest( 'li' ), ul = li.parentElement;
			if ( ul.children.length > 1 ) {
				li.remove();
			} else {
				li.querySelectorAll( 'input, select' ).forEach( function ( f ) {
					if ( f.type === 'checkbox' ) {
						f.checked = false;
					} else if ( f.type !== 'hidden' ) {
						f.value = '';
					}
				} );
			}
			renumber( ul );
			return;
		}
	} );
}() );
