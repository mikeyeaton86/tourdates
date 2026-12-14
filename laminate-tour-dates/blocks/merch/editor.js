( function ( wp ) {
	var el  = wp.element.createElement;
	var __  = wp.i18n.__;
	var be  = wp.blockEditor;
	var c   = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType(
		'laminate/merch',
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
							{ title: __( 'Merch', 'laminate-tour-dates' ) },
							el(
								c.TextControl,
								{
									label: __( 'Heading', 'laminate-tour-dates' ),
									value: a.title,
									onChange: function ( v ) {
										props.setAttributes( { title: v } ); },
								}
							),
							el(
								c.RangeControl,
								{
									label: __( 'How many (0 = all)', 'laminate-tour-dates' ),
									value: a.limit,
									min: 0,
									max: 24,
									onChange: function ( v ) {
										props.setAttributes( { limit: v } ); },
								}
							)
						)
					),
					el( SSR, { block: 'laminate/merch', attributes: a } )
				);
			},
			save: function () {
				return null;
			},
		}
	);
} )( window.wp );
