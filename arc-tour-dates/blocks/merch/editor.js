( function ( wp ) {
	var el  = wp.element.createElement;
	var __  = wp.i18n.__;
	var be  = wp.blockEditor;
	var c   = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType(
		'arc/merch',
		{
			edit: function ( props ) {
				var a = props.attributes;
				return el(
					'div',
					be.useBlockProps(),
					el(
						be.InspectorControls,
						null,
						el(
							c.PanelBody,
							{ title: __( 'Merch', 'arc-tour-dates' ) },
							el(
								c.TextControl,
								{
									label: __( 'Heading', 'arc-tour-dates' ),
									value: a.title,
									onChange: function ( v ) {
										props.setAttributes( { title: v } ); },
								}
							),
							el(
								c.RangeControl,
								{
									label: __( 'How many (0 = all)', 'arc-tour-dates' ),
									value: a.limit,
									min: 0,
									max: 24,
									onChange: function ( v ) {
										props.setAttributes( { limit: v } ); },
								}
							)
						)
					),
					el( SSR, { block: 'arc/merch', attributes: a } )
				);
			},
			save: function () {
				return null;
			},
		}
	);
} )( window.wp );
