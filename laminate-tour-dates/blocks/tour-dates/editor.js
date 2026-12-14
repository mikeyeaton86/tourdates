( function ( wp ) {
	var el  = wp.element.createElement;
	var __  = wp.i18n.__;
	var be  = wp.blockEditor;
	var c   = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType(
		'laminate/tour-dates',
		{
			edit: function ( props ) {
				var a   = props.attributes;
				var set = function ( k ) {
					return function ( v ) {
						var o  = {};
						o[ k ] = v;
						props.setAttributes( o );
					};
				};
				return el(
					'div',
					be.useBlockProps(),
					el(
						be.InspectorControls,
						null,
						el(
							c.PanelBody,
							{ title: __( 'Tour dates', 'laminate-tour-dates' ) },
							el(
								c.SelectControl,
								{
									label: __( 'Show', 'laminate-tour-dates' ),
									value: a.when,
									options: [
									{ label: __( 'Upcoming shows', 'laminate-tour-dates' ), value: 'upcoming' },
									{ label: __( 'Past shows', 'laminate-tour-dates' ), value: 'past' },
									],
									onChange: set( 'when' ),
								}
							),
							el(
								c.TextControl,
								{
									label: __( 'Only this tour (slug)', 'laminate-tour-dates' ),
									help: __( 'Leave empty for everything. Use "festivals" for festival appearances.', 'laminate-tour-dates' ),
									value: a.tour,
									onChange: set( 'tour' ),
								}
							),
							el(
								c.RangeControl,
								{
									label: __( 'How many (0 = all)', 'laminate-tour-dates' ),
									value: a.limit,
									min: 0,
									max: 50,
									onChange: set( 'limit' ),
								}
							),
							el(
								c.ToggleControl,
								{
									label: __( 'Tour buttons', 'laminate-tour-dates' ),
									checked: a.chips,
									onChange: set( 'chips' ),
								}
							),
							el(
								c.ToggleControl,
								{
									label: __( 'Filters', 'laminate-tour-dates' ),
									checked: a.filters,
									onChange: set( 'filters' ),
								}
							),
							( window.lamtdStyles || [] ).length > 1 && el(
								c.SelectControl,
								{
									label: __( 'Style', 'laminate-tour-dates' ),
									help: __( 'Give this list one of your saved styles, for example to compare two looks.', 'laminate-tour-dates' ),
									value: a.look,
									options: window.lamtdStyles,
									onChange: set( 'look' ),
								}
							)
						)
					),
					el( c.Disabled, null, el( SSR, { block: 'laminate/tour-dates', attributes: a } ) )
				);
			},
			save: function () {
				return null;
			},
		}
	);
} )( window.wp );
