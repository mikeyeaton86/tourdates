/**
 * Gobo Pro: map, alerts and A/B test settings in the Gobo tour dates block's settings.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var withPicker = wp.compose.createHigherOrderComponent( function ( Edit ) {
		return function ( props ) {
			if ( props.name !== 'gobo/tour-dates' ) {
				return el( Edit, props );
			}
			var tests = window.gobotdpTests || [];
			return el(
				wp.element.Fragment,
				null,
				el( Edit, props ),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Map and alerts (Pro)', 'gobo-tour-dates-pro' ), initialOpen: false },
						el( c.ToggleControl, {
							label: __( 'Show the tour map', 'gobo-tour-dates-pro' ),
							checked: props.attributes.showMap !== false,
							onChange: function ( v ) {
								props.setAttributes( { showMap: v } );
							},
						} ),
						props.attributes.showMap !== false && ( window.gobotdpAreas || [] ).length > 1 && el( c.SelectControl, {
							label: __( 'Map area', 'gobo-tour-dates-pro' ),
							help: __( 'The world as a 3D globe, or one continent or country on its own.', 'gobo-tour-dates-pro' ),
							value: props.attributes.mapArea || '',
							options: window.gobotdpAreas,
							onChange: function ( v ) {
								props.setAttributes( { mapArea: v } );
							},
						} ),
						el( c.ToggleControl, {
							label: __( 'Show the tour alerts sign-up', 'gobo-tour-dates-pro' ),
							checked: props.attributes.showAlerts !== false,
							onChange: function ( v ) {
								props.setAttributes( { showAlerts: v } );
							},
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'A/B test (Pro)', 'gobo-tour-dates-pro' ), initialOpen: !! props.attributes.abTest },
						tests.length > 1
							? el( c.SelectControl, {
								label: __( 'Test', 'gobo-tour-dates-pro' ),
								help: __( 'Visitors are split between the test\'s styles. Results are under Gobo > A/B tests.', 'gobo-tour-dates-pro' ),
								value: props.attributes.abTest || '',
								options: tests,
								onChange: function ( v ) {
									props.setAttributes( { abTest: v } );
								},
							} )
							: el( 'p', null, __( 'Create a test under Gobo > A/B tests first.', 'gobo-tour-dates-pro' ) )
					)
				)
			);
		};
	}, 'gobotdpWithPicker' );
	wp.hooks.addFilter( 'editor.BlockEdit', 'gobotdp/ab-picker', withPicker );
} )( window.wp );
