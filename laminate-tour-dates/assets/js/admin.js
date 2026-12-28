( function ( $ ) {
	var RADIUS = { pill: '999px', rounded: '12px', square: '0px' },
		SIZE = { s: '38px', m: '44px', l: '52px' },
		CORNER = { round: '20px', soft: '10px', sharp: '0px' },
		TRACK = { tight: '-.035em', normal: '0', wide: '.04em' };

	function cssStr( v ) {
		return String( v ).replace( /['"\\(){};<>\u0000-\u001f]/g, '' );
	}
	function fmt( url ) {
		if ( /\.woff2(\?|$)/i.test( url ) ) { return 'woff2'; }
		if ( /\.woff(\?|$)/i.test( url ) ) { return 'woff'; }
		if ( /\.otf(\?|$)/i.test( url ) ) { return 'opentype'; }
		return 'truetype';
	}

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

	// Settings screen: colour pickers, font uploads, and a preview that follows every change.
	function initSettings() {
		var $form = $( '[data-lamtd-settings]' ), $pv = $( '[data-lamtd-preview]' ), timer;
		if ( $.fn.wpColorPicker ) {
			$( '.lamtd-color' ).wpColorPicker( {
				change: function () { schedule(); },
				clear: function () { schedule(); }
			} );
		}
		if ( ! $form.length || ! $pv.length ) {
			return;
		}
		var palettes = ( window.lamtdAdmin && window.lamtdAdmin.palettes ) || {};
		function val( sel ) { return $form.find( sel ).val() || ''; }
		// Every colour button shows the colour in use: the artist's own, or the preset's when the field is empty.
		var words = ( window.lamtdAdmin && window.lamtdAdmin.colorLabels ) || {};
		function paintColors( preset ) {
			$form.find( '.lamtd-color' ).each( function () {
				var $i = $( this ), own = $.trim( $i.val() ), base = preset[ $i.data( 'key' ) ] || '',
					$b = $i.closest( '.wp-picker-container' ).find( '.wp-color-result' );
				$i.attr( 'placeholder', base );
				$b.toggleClass( 'is-preset', ! own ).css( 'background-color', own || base );
				$b.find( '.wp-color-result-text' ).text( own ? own.toUpperCase() : words.preset );
			} );
		}
		$form.find( '.lamtd-colorrow' ).each( function () {
			var name = $( this ).children( 'label' ).text(), $b = $( this ).find( '.wp-color-result' ), $t = $b.find( '.wp-color-result-text' );
			if ( $b.length ) {
				$t.attr( 'id', $( this ).find( '.lamtd-color' ).attr( 'id' ) + '-now' );
				// Pressing the name opens the picker too.
				$( this ).children( 'label' ).attr( { id: $t.attr( 'id' ) + '-name', 'for': $t.attr( 'id' ) + '-button' } );
				$b.attr( 'id', $t.attr( 'id' ) + '-button' ).attr( 'aria-labelledby', $t.attr( 'id' ) + '-name ' + $t.attr( 'id' ) );
				// A colour that follows the preset opens on the preset's colour, not on black.
				$b.on( 'click', function () {
					var $i = $( this ).closest( '.wp-picker-container' ).find( '.lamtd-color' );
					if ( $b.hasClass( 'wp-picker-open' ) && ! $i.val() && $i.attr( 'placeholder' ) ) {
						$i.wpColorPicker( 'color', $i.attr( 'placeholder' ) );
						$i.val( '' );
						schedule();
					}
				} );
				$( this ).find( '.wp-picker-clear' ).val( words.follow ).attr( 'aria-label', words.follow + ': ' + name );
			}
		} );
		var fontList = [], FP = window.LaminateFontPicker;
		if ( FP && window.lamtdAdmin && window.lamtdAdmin.fontsUrl && window.fetch ) {
			fetch( window.lamtdAdmin.fontsUrl ).then( function ( r ) {
				return r.json();
			} ).then( function ( list ) {
				fontList = list;
				$form.find( '[data-font]' ).each( function () {
					FP.attach( this, list, { labels: window.lamtdAdmin.fontLabels } );
				} );
				schedule();
			} ).catch( function () {} );
		}
		function update() {
			var preset = $form.find( 'input[name$="[preset]"]:checked' ).val(),
				pal = $.extend( {}, palettes[ preset ] || {} ), css = '', faces = '';
			$form.find( '.lamtd-color' ).each( function () {
				var $i = $( this ), k = $i.data( 'key' ), v = $i.val();
				if ( /^#[0-9a-f]{3,6}$/i.test( v ) ) { pal[ k ] = v; }
			} );
			$.each( pal, function ( k, v ) { css += '--lamtd-' + k.replace( /_/g, '-' ) + ':' + v + ';'; } );
			var st = {};
			$form.find( '[data-style]' ).each( function () { st[ $( this ).data( 'style' ) ] = $( this ).val(); } );
			var n = Math.max( 2, Math.min( 4, parseInt( st.grad_count, 10 ) || 4 ) ), stops = [], grad;
			for ( var g = 1; g <= n; g++ ) {
				stops.push( pal[ 'grad' + ( n === 2 && g === 2 ? 4 : g ) ] + ' ' + Math.round( ( g - 1 ) / ( n - 1 ) * 100 ) + '%' );
			}
			grad = 'linear-gradient(' + ( parseInt( st.grad_angle, 10 ) || 0 ) + 'deg,' + stops.join( ',' ) + ')';
			css += '--lamtd-grad:' + grad + ';';
			$( '[data-lamtd-gradbar]' ).css( 'background', grad.replace( /\(\d+deg/, '(90deg' ) );
			$( '[data-lamtd-gangle]' ).text( ( parseInt( st.grad_angle, 10 ) || 0 ) + '°' );
			css += '--lamtd-btn-radius:' + RADIUS[ st.btn_shape ] + ';--lamtd-btn-h:' + SIZE[ st.btn_size ] + ';';
			css += '--lamtd-btn-minw:' + ( st.btn_width === 'equal' ? '150px' : '0px' ) + ';';
			css += '--lamtd-btn-case:' + ( st.btn_case === 'upper' ? 'uppercase' : 'none' ) + ';--lamtd-btn-weight:' + st.btn_weight + ';';
			css += '--lamtd-radius:' + CORNER[ st.radius ] + ';--lamtd-head-case:' + ( st.head_case === 'upper' ? 'uppercase' : 'none' ) + ';';
			css += '--lamtd-head-weight:' + st.head_weight + ';--lamtd-tracking:' + TRACK[ st.tracking ] + ';';
			css += '--lamtd-size-venue:' + ( parseInt( st.size_venue, 10 ) || 22 ) + 'px;--lamtd-size-date:' + ( parseInt( st.size_date, 10 ) || 34 ) + 'px;--lamtd-size-body:' + ( parseInt( st.size_body, 10 ) || 15 ) + 'px;--lamtd-size-notice:' + ( parseInt( st.size_notice, 10 ) || 14 ) + 'px;--lamtd-lines:' + ( parseInt( st.lines_pct, 10 ) || 30 ) + '%;';
			$form.find( '[data-font]' ).each( function () {
				var k = $( this ).data( 'font' ), name = $( this ).val().replace( /[^A-Za-z0-9 \-]/g, '' ),
					url = val( '[data-fontfile="' + k + '"]' );
				if ( name && FP && fontList.length && ! url && ( $form.find( '[data-fontsrc]:checked' ).val() || '' ) !== '0' ) {
					FP.load( name, fontList );
				}
				if ( name ) {
					css += '--lamtd-font-' + k + ":'" + name + "',sans-serif;";
					if ( /^https?:\/\/[^'"()\s]+\.(woff2?|ttf|otf)(\?[^'"()\s]*)?$/i.test( url ) ) {
						faces += "@font-face{font-family:'" + cssStr( name ) + "';src:url('" + cssStr( url ) + "') format('" + fmt( url ) + "');font-weight:100 900;font-display:swap;}";
					}
				}
			} );
			// The size follows the slider straight away; the server's column width catches up.
			css += dates.vars + '--lamtd-size-dtext:' + ( parseInt( st.size_dtext, 10 ) || 17 ) + 'px;';
			$pv.attr( 'style', css );
			$pv.attr( 'class', 'lamtd lamtd-preview lamtd--line-' + st.btn_line + ' lamtd--hover-' + st.btn_hover + ' lamtd--badge-' + st.badge_fill + ' lamtd--fill-' + st.btn_fill + ' lamtd--leftline-' + ( st.left_line || 'rainbow' ) + ' lamtd--leftanim-' + ( st.left_anim || 'view' ) + ' lamtd--nt-' + ( st.notice_look || 'line' ) );
			var $faces = $( 'style[data-lamtd-preview-fonts]' );
			if ( ! $faces.length ) {
				$faces = $( '<style data-lamtd-preview-fonts></style>' ).appendTo( 'head' );
			}
			$faces.text( faces );
			$pv.find( '.lamtd-day.is-play' ).each( function () {
				var lab = $( this ).find( '[data-lamtd-playlabel]' ), dt = $( this ).find( '[data-lamtd-playdate]' ), txt = $.trim( val( '[data-playlabel]' ) );
				lab.text( txt || $form.find( '[data-playlabel]' ).attr( 'placeholder' ) );
				lab.detach();
				dt.detach();
				if ( val( '[data-playpos]' ) === 'before' ) {
					$( this ).empty().append( lab, ' ', dt );
				} else {
					$( this ).empty().append( dt, ' ', lab );
				}
			} );
			$pv.find( '[data-lamtd-outbadge]' ).toggleClass( 'lamtd-stamp', $form.find( '[data-soldout]:checked' ).val() === 'stamp' );
			paintColors( palettes[ preset ] || {} );
		}
		// Dates are written by the server, so the preview matches the site's language exactly.
		var dates = { vars: '', key: '' }, $dates = $form.find( '[data-lamtd-dates]' );
		function dateStyle() {
			var st = {};
			$dates.find( '[data-style]' ).each( function () { st[ $( this ).data( 'style' ) ] = $( this ).val(); } );
			return st;
		}
		function dateRows( st ) {
			var written = st.date_layout === 'line' || st.date_layout === 'col' || ( st.date_layout === 'auto' && st.date_fmt !== 'std' );
			$dates.find( '[data-lamtd-datecustom]' ).prop( 'hidden', st.date_fmt !== 'custom' );
			$dates.find( '[data-daterow="date_sep"]' ).toggle( st.date_fmt.indexOf( '_num' ) > 0 );
			$dates.find( '[data-daterow="size_dtext"]' ).toggle( written );
			$dates.find( '[data-daterow="size_date"]' ).toggle( ! written );
		}
		function updateDates() {
			var st = dateStyle(), key = JSON.stringify( st );
			dateRows( st );
			if ( key === dates.key || ! window.ajaxurl ) {
				return;
			}
			dates.key = key;
			$.post( window.ajaxurl, { action: 'lamtd_date_preview', nonce: $dates.data( 'nonce' ), style: st } ).done( function ( r ) {
				if ( ! r || ! r.success || key !== dates.key ) {
					return;
				}
				dates.vars = r.data.vars;
				$pv.find( '[data-lamtd-pvrow]' ).removeClass( 'lamtd-row--dline lamtd-row--dcol' ).addClass( r.data.row );
				$pv.find( '[data-lamtd-pvdate]' ).each( function ( i ) {
					$( this ).attr( 'class', r.data.rows[ i ][ 0 ] ).html( r.data.rows[ i ][ 1 ] );
				} );
				$pv.find( '[data-lamtd-playdate]' ).html( r.data.play );
				update();
			} );
		}
		$dates.on( 'input', '.lamtd-range', function () {
			$( this ).siblings( 'output' ).text( this.value + 'px' );
		} );
		var dateTimer;
		$dates.on( 'input change', 'input, select', function () {
			clearTimeout( dateTimer );
			dateTimer = setTimeout( updateDates, 150 );
		} );
		function schedule() {
			clearTimeout( timer );
			timer = setTimeout( update, 30 );
		}
		$( '[data-lamtd-pvtoggle]' ).on( 'click', function () {
			var $b = $( this ), small = $b.closest( '.lamtd-split__preview' ).toggleClass( 'is-small' ).hasClass( 'is-small' );
			$b.attr( 'aria-expanded', String( ! small ) ).text( $b.data( small ? 'show' : 'hide' ) );
		} );
		$form.on( 'input change', 'input, select', schedule );
		$form.on( 'click', '[data-lamtd-reset]', function () {
			$form.find( '.lamtd-color' ).each( function () {
				if ( $( this ).data( 'wpWpColorPicker' ) ) {
					$( this ).wpColorPicker( 'color', '' );
				}
				$( this ).val( '' ).closest( '.wp-picker-container' ).find( '.wp-color-result' ).css( 'background-color', '' );
			} );
			schedule();
		} );
		$form.on( 'click', '[data-lamtd-fontupload]', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var $b = $( this ), k = $b.data( 'lamtdFontupload' );
			var frame = wp.media( { title: $b.data( 'title' ), button: { text: $b.data( 'button' ) }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON(), $name = $form.find( '[data-font="' + k + '"]' );
				$form.find( '[data-fontfile="' + k + '"]' ).val( a.url );
				if ( ! $name.val() && a.title ) {
					$name.val( String( a.title ).replace( /[-_]+/g, ' ' ).replace( /[^A-Za-z0-9 ]/g, '' ).trim() );
				}
				schedule();
			} );
			frame.open();
		} );
		updateDates();
		update();
	}

	$( function () {
		initSettings();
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
		// Show or hide anything: the preview hides what is switched off.
		var $els = $( '[data-lamtd-el]' );
		function elsCss() {
			var sel = [];
			$els.each( function () {
				if ( ! this.checked ) {
					String( $( this ).data( 'sel' ) ).split( ',' ).forEach( function ( one ) {
						sel.push( '.lamtd ' + one.trim() );
					} );
				}
			} );
			var $st = $( '#lamtd-els-live' );
			if ( ! $st.length ) {
				$st = $( '<style id="lamtd-els-live"></style>' ).appendTo( 'head' );
			}
			$st.text( sel.length ? sel.join( ',' ) + '{display:none!important}' : '' );
		}
		$els.on( 'change', elsCss );
		elsCss();
		// Show page sections: drag, or use the arrow buttons.
		initRunning();
		initNotice();
		initNear();
		var $secs = $( '[data-lamtd-sections]' );
		if ( $secs.sortable ) {
			$secs.sortable( { axis: 'y', tolerance: 'pointer' } );
		}
		$secs.on( 'click', '[data-move]', function () {
			var $li = $( this ).closest( 'li' );
			if ( '-1' === String( $( this ).data( 'move' ) ) ) {
				$li.prev().before( $li );
			} else {
				$li.next().after( $li );
			}
			$( this ).trigger( 'focus' );
		} );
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
		$( document ).on( 'click', '[data-lamtd-cardphoto-pick]', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var $b = $( this ), $w = $b.closest( '[data-lamtd-cardphoto]' );
			var frame = wp.media( { title: $b.data( 'title' ), button: { text: $b.data( 'button' ) }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON(), sz = a.sizes || {};
				$w.find( 'input' ).val( a.id );
				$w.find( 'img' ).attr( 'src', ( sz.medium || sz.full || a ).url ).prop( 'hidden', false );
				$w.find( '[data-lamtd-cardphoto-clear]' ).prop( 'hidden', false );
			} );
			frame.open();
		} );
		$( document ).on( 'click', '[data-lamtd-cardphoto-clear]', function () {
			var $w = $( this ).closest( '[data-lamtd-cardphoto]' );
			$w.find( 'input' ).val( '0' );
			$w.find( 'img' ).attr( 'src', '' ).prop( 'hidden', true );
			$( this ).prop( 'hidden', true );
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
		// Saved styles: confirm before applying or deleting.
		$( document ).on( 'click', '[data-confirm]', function ( e ) {
			if ( ! window.confirm( $( this ).data( 'confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
} )( jQuery );

// Ticket outlets: add and remove rows (show edit screen and Settings), and pick a logo.
( function () {
	if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
		window.jQuery( function ( $ ) {
			$( 'input.lamtd-ocolor' ).wpColorPicker();
		} );
	}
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
			row.querySelectorAll( '.wp-picker-container' ).forEach( function ( c ) {
				var input = c.querySelector( 'input.lamtd-ocolor' );
				if ( input ) {
					input.className = 'lamtd-ocolor';
					c.replaceWith( input );
				}
			} );
			list.appendChild( row );
			renumber( list );
			if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
				window.jQuery( row ).find( 'input.lamtd-ocolor' ).wpColorPicker();
			}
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
		var pick = e.target.closest( '[data-lamtd-logo-pick]' );
		if ( pick && window.wp && window.wp.media ) {
			var frame = window.wp.media( { title: pick.getAttribute( 'data-title' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				pick.parentElement.querySelector( '[data-lamtd-logo]' ).value = a.url;
			} );
			frame.open();
		}
	} );
}() );
