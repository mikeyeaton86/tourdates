/**
 * Laminate Pro: map, alerts and A/B test settings in the Laminate tour dates block's settings.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var withPicker = wp.compose.createHigherOrderComponent( function ( Edit ) {
		return function ( props ) {
			if ( props.name !== 'laminate/tour-dates' ) {
				return el( Edit, props );
			}
			var tests = window.lamtdpTests || [];
			return el(
				wp.element.Fragment,
				null,
				el( Edit, props ),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Map and alerts (Pro)', 'laminate-tour-dates-pro' ), initialOpen: false },
						el( c.ToggleControl, {
							label: __( 'Show the tour map', 'laminate-tour-dates-pro' ),
							checked: props.attributes.showMap !== false,
							onChange: function ( v ) {
								props.setAttributes( { showMap: v } );
							},
						} ),
						props.attributes.showMap !== false && ( window.lamtdpAreas || [] ).length > 1 && el( c.SelectControl, {
							label: __( 'Map area', 'laminate-tour-dates-pro' ),
							help: __( 'The world as a 3D globe, or one continent or country on its own.', 'laminate-tour-dates-pro' ),
							value: props.attributes.mapArea || '',
							options: window.lamtdpAreas,
							onChange: function ( v ) {
								props.setAttributes( { mapArea: v } );
							},
						} ),
						el( c.ToggleControl, {
							label: __( 'Show the tour alerts sign-up', 'laminate-tour-dates-pro' ),
							checked: props.attributes.showAlerts !== false,
							onChange: function ( v ) {
								props.setAttributes( { showAlerts: v } );
							},
						} )
					),
					el(
						c.PanelBody,
						{ title: __( 'A/B test (Pro)', 'laminate-tour-dates-pro' ), initialOpen: !! props.attributes.abTest },
						tests.length > 1
							? el( c.SelectControl, {
								label: __( 'Test', 'laminate-tour-dates-pro' ),
								help: __( 'Visitors are split between the test\'s styles. Results are under Laminate > Look > A/B tests.', 'laminate-tour-dates-pro' ),
								value: props.attributes.abTest || '',
								options: tests,
								onChange: function ( v ) {
									props.setAttributes( { abTest: v } );
								},
							} )
							: el( 'p', null, __( 'Create a test under Laminate > Look > A/B tests first.', 'laminate-tour-dates-pro' ) )
					)
				)
			);
		};
	}, 'lamtdpWithPicker' );
	wp.hooks.addFilter( 'editor.BlockEdit', 'lamtdp/ab-picker', withPicker );
} )( window.wp );
