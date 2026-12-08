( function ( $ ) {
	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.arctd-color' ).wpColorPicker();
		}
		var $type = $( '[data-arctd-type]' );
		function toggle() {
			var fest = $type.val() === 'festival';
			$( '.arctd-fest' ).toggle( fest );
			$( '.arctd-show' ).toggle( ! fest );
		}
		if ( $type.length ) {
			$type.on( 'change', toggle );
			toggle();
		}
	} );
} )( jQuery );
