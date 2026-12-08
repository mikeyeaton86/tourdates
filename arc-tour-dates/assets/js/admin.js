( function ( $ ) {
	var RADIUS = { pill: '999px', rounded: '12px', square: '0px' },
		SIZE = { s: '38px', m: '44px', l: '52px' },
		CORNER = { round: '20px', soft: '10px', sharp: '0px' },
		TRACK = { tight: '-.035em', normal: '0', wide: '.04em' };

	function fmt( url ) {
		if ( /\.woff2(\?|$)/i.test( url ) ) { return 'woff2'; }
		if ( /\.woff(\?|$)/i.test( url ) ) { return 'woff'; }
		if ( /\.otf(\?|$)/i.test( url ) ) { return 'opentype'; }
		return 'truetype';
	}

	// Settings screen: colour pickers, font uploads, and a preview that follows every change.
	function initSettings() {
		var $form = $( '[data-arctd-settings]' ), $pv = $( '[data-arctd-preview]' ), timer;
		if ( $.fn.wpColorPicker ) {
			$( '.arctd-color' ).wpColorPicker( {
				change: function () { schedule(); },
				clear: function () { schedule(); }
			} );
		}
		if ( ! $form.length || ! $pv.length ) {
			return;
		}
		var palettes = ( window.arctdAdmin && window.arctdAdmin.palettes ) || {};
		function val( sel ) { return $form.find( sel ).val() || ''; }
		function update() {
			var preset = $form.find( 'input[name$="[preset]"]:checked' ).val(),
				pal = $.extend( {}, palettes[ preset ] || {} ), css = '', faces = '';
			$form.find( '.arctd-color' ).each( function () {
				var $i = $( this ), k = $i.data( 'key' ), v = $i.val();
				if ( /^#[0-9a-f]{3,6}$/i.test( v ) ) { pal[ k ] = v; }
			} );
			$.each( pal, function ( k, v ) { css += '--arctd-' + k.replace( /_/g, '-' ) + ':' + v + ';'; } );
			css += '--arctd-grad:linear-gradient(120deg,' + pal.grad1 + ',' + pal.grad2 + ' 35%,' + pal.grad3 + ' 70%,' + pal.grad4 + ');';
			var st = {};
			$form.find( '[data-style]' ).each( function () { st[ $( this ).data( 'style' ) ] = $( this ).val(); } );
			css += '--arctd-btn-radius:' + RADIUS[ st.btn_shape ] + ';--arctd-btn-h:' + SIZE[ st.btn_size ] + ';';
			css += '--arctd-btn-minw:' + ( st.btn_width === 'equal' ? '150px' : '0px' ) + ';';
			css += '--arctd-btn-case:' + ( st.btn_case === 'upper' ? 'uppercase' : 'none' ) + ';--arctd-btn-weight:' + st.btn_weight + ';';
			css += '--arctd-radius:' + CORNER[ st.radius ] + ';--arctd-head-case:' + ( st.head_case === 'upper' ? 'uppercase' : 'none' ) + ';';
			css += '--arctd-head-weight:' + st.head_weight + ';--arctd-tracking:' + TRACK[ st.tracking ] + ';';
			css += '--arctd-size-venue:' + ( parseInt( st.size_venue, 10 ) || 22 ) + 'px;--arctd-size-date:' + ( parseInt( st.size_date, 10 ) || 34 ) + 'px;--arctd-size-body:' + ( parseInt( st.size_body, 10 ) || 15 ) + 'px;';
			$form.find( '[data-font]' ).each( function () {
				var k = $( this ).data( 'font' ), name = $( this ).val().replace( /[^A-Za-z0-9 \-]/g, '' ),
					url = val( '[data-fontfile="' + k + '"]' );
				if ( name ) {
					css += '--arctd-font-' + k + ":'" + name + "',sans-serif;";
					if ( /^https?:\/\/[^'"()\s]+\.(woff2?|ttf|otf)(\?[^'"()\s]*)?$/i.test( url ) ) {
						faces += "@font-face{font-family:'" + name + "';src:url('" + url + "') format('" + fmt( url ) + "');font-weight:100 900;font-display:swap;}";
					}
				}
			} );
			$pv.attr( 'style', css );
			$pv.attr( 'class', 'arctd arctd-preview arctd--line-' + st.btn_line + ' arctd--hover-' + st.btn_hover + ' arctd--badge-' + st.badge_fill );
			$( 'style[data-arctd-preview-fonts]' ).text( faces );
			$pv.find( '[data-arctd-outbadge]' ).toggleClass( 'arctd-stamp', $form.find( '[data-soldout]:checked' ).val() === 'stamp' );
			// The picker's "Default" button follows the chosen preset.
			$form.find( '.arctd-color' ).each( function () {
				var p = palettes[ preset ];
				if ( p && p[ $( this ).data( 'key' ) ] ) {
					$( this ).attr( 'data-default-color', p[ $( this ).data( 'key' ) ] );
					if ( $( this ).data( 'wpWpColorPicker' ) ) {
						$( this ).wpColorPicker( 'defaultColor', p[ $( this ).data( 'key' ) ] );
					}
				}
			} );
		}
		function schedule() {
			clearTimeout( timer );
			timer = setTimeout( update, 30 );
		}
		$form.on( 'input change', 'input, select', schedule );
		$form.on( 'click', '[data-arctd-reset]', function () {
			$form.find( '.arctd-color' ).each( function () {
				if ( $( this ).data( 'wpWpColorPicker' ) ) {
					$( this ).wpColorPicker( 'color', '' );
				}
				$( this ).val( '' ).closest( '.wp-picker-container' ).find( '.wp-color-result' ).css( 'background-color', '' );
			} );
			schedule();
		} );
		$form.on( 'click', '[data-arctd-fontupload]', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var $b = $( this ), k = $b.data( 'arctdFontupload' );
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
		update();
	}

	$( function () {
		initSettings();
		var $type = $( '[data-arctd-type]' );
		function toggle() {
			var fest = $type.val() === 'festival';
			$( '.arctd-fest' ).toggle( fest );
			$( '.arctd-show' ).toggle( ! fest );
		}
		var $g = $( '[data-arctd-gallery]' ), $thumbs = $( '[data-arctd-thumbs]' );
		function syncIds() {
			$g.val( $thumbs.children().map( function () { return $( this ).data( 'id' ); } ).get().join( ',' ) );
		}
		$thumbs.on( 'click', '.arctd-thumb-x', function () {
			$( this ).parent().remove();
			syncIds();
		} );
		$( '[data-arctd-addphotos]' ).on( 'click', function () {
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
					$li.append( $( '<img>' ).attr( { src: src, alt: '' } ) ).append( $( '<button type="button" class="arctd-thumb-x">×</button>' ).attr( 'aria-label', 'Remove photo' ) );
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
	} );
} )( jQuery );
