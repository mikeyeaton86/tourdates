/**
 * Gobo Pro: an "A/B test" picker in the Gobo tour dates block's settings.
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
