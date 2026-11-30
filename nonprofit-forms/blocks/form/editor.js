( function ( blocks, element, components, blockEditor, data, i18n, serverSideRender ) {
	var el = element.createElement;
	var __ = i18n.__;

	// WCAG relative luminance and contrast ratio for #rgb / #rrggbb / rgb() colours.
	function toRgb( c ) {
		if ( ! c ) {
			return null;
		}
		var m = /^#([0-9a-f]{3})$/i.exec( c );
		if ( m ) {
			return m[ 1 ].split( '' ).map( function ( h ) { return parseInt( h + h, 16 ); } );
		}
		m = /^#([0-9a-f]{6})/i.exec( c );
		if ( m ) {
			return [ 0, 2, 4 ].map( function ( i ) { return parseInt( m[ 1 ].substr( i, 2 ), 16 ); } );
		}
		m = /^rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/i.exec( c );
		return m ? [ +m[ 1 ], +m[ 2 ], +m[ 3 ] ] : null;
	}
	function lum( rgb ) {
		var v = rgb.map( function ( x ) {
			x /= 255;
			return x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * v[ 0 ] + 0.7152 * v[ 1 ] + 0.0722 * v[ 2 ];
	}
	function ratio( a, b ) {
		var x = toRgb( a ), y = toRgb( b );
		if ( ! x || ! y ) {
			return null;
		}
		var l1 = lum( x ), l2 = lum( y );
		return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
	}
	function low( a, b, min ) {
		var r = ratio( a, b );
		return null !== r && r < min;
	}

	blocks.registerBlockType( 'nonprofit-forms/form', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var set = props.setAttributes;
			var forms = data.useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'postType', 'npfrm_form', { per_page: 100, status: 'publish' } );
			}, [] );
			var options = [ { label: __( 'Choose a form', 'nonprofit-forms' ), value: 0 } ];
			( forms || [] ).forEach( function ( f ) {
				options.push( { label: f.title.rendered || '#' + f.id, value: f.id } );
			} );

			function color( key, label ) {
				return {
					value: attrs[ key ],
					label: label,
					onChange: function ( v ) {
						var o = {};
						o[ key ] = v;
						set( o );
					},
				};
			}

			var warnings = [];
			var fieldBg = attrs.fieldBackground || '#ffffff';
			if ( low( attrs.fieldText || '#1e1e1e', fieldBg, 4.5 ) ) {
				warnings.push( __( 'Field text is hard to read on the field background. Aim for a contrast ratio of at least 4.5:1.', 'nonprofit-forms' ) );
			}
			if ( attrs.fieldBorder && low( attrs.fieldBorder, fieldBg, 3 ) ) {
				warnings.push( __( 'The field border is faint. Aim for at least 3:1 so people can see where to type.', 'nonprofit-forms' ) );
			}
			if ( 'fill' === attrs.buttonStyle && attrs.buttonBackground && low( attrs.buttonText || '#ffffff', attrs.buttonBackground, 4.5 ) ) {
				warnings.push( __( 'Button text is hard to read on the button colour. Aim for at least 4.5:1.', 'nonprofit-forms' ) );
			}

			var inspector = el(
				blockEditor.InspectorControls,
				null,
				el(
					components.PanelBody,
					{ title: __( 'Form', 'nonprofit-forms' ), initialOpen: true },
					el( components.SelectControl, {
						label: __( 'Nonprofit Form', 'nonprofit-forms' ),
						value: attrs.formId,
						options: options,
						onChange: function ( v ) {
							set( { formId: parseInt( v, 10 ) || 0 } );
						},
					} )
				),
				el( blockEditor.PanelColorSettings, {
					title: __( 'Form colours', 'nonprofit-forms' ),
					initialOpen: false,
					colorSettings: [
						color( 'labelColor', __( 'Labels', 'nonprofit-forms' ) ),
						color( 'fieldBackground', __( 'Field background', 'nonprofit-forms' ) ),
						color( 'fieldText', __( 'Field text', 'nonprofit-forms' ) ),
						color( 'fieldBorder', __( 'Field border', 'nonprofit-forms' ) ),
					],
				} ),
				el(
					components.PanelBody,
					{ title: __( 'Fields', 'nonprofit-forms' ), initialOpen: false },
					el( components.RangeControl, {
						label: __( 'Corner roundness (px)', 'nonprofit-forms' ),
						value: attrs.fieldRadius,
						min: 0,
						max: 32,
						onChange: function ( v ) {
							set( { fieldRadius: v === undefined ? 4 : v } );
						},
					} )
				),
				el(
					blockEditor.PanelColorSettings,
					{
						title: __( 'Submit button', 'nonprofit-forms' ),
						initialOpen: false,
						colorSettings: [
							color( 'buttonBackground', __( 'Button colour', 'nonprofit-forms' ) ),
							color( 'buttonText', __( 'Button text', 'nonprofit-forms' ) ),
						],
					},
					el( components.ButtonGroup, { 'aria-label': __( 'Button style', 'nonprofit-forms' ) },
						[ [ 'fill', __( 'Filled', 'nonprofit-forms' ) ], [ 'outline', __( 'Outline', 'nonprofit-forms' ) ] ].map( function ( o ) {
							return el( components.Button, {
								key: o[ 0 ],
								variant: attrs.buttonStyle === o[ 0 ] ? 'primary' : 'secondary',
								'aria-pressed': attrs.buttonStyle === o[ 0 ],
								onClick: function () {
									set( { buttonStyle: o[ 0 ] } );
								},
							}, o[ 1 ] );
						} )
					)
				),
				warnings.length
					? el( components.PanelBody, { title: __( 'Contrast check', 'nonprofit-forms' ), initialOpen: true },
						warnings.map( function ( w, i ) {
							return el( components.Notice, { key: i, status: 'warning', isDismissible: false }, w );
						} ) )
					: null
			);

			var preview = attrs.formId
				? el( components.Disabled, null, el( serverSideRender, { block: 'nonprofit-forms/form', attributes: attrs } ) )
				: el( components.Placeholder, { icon: 'feedback', label: __( 'Nonprofit Form', 'nonprofit-forms' ) },
					el( components.SelectControl, {
						label: __( 'Choose a form', 'nonprofit-forms' ),
						value: attrs.formId,
						options: options,
						onChange: function ( v ) {
							set( { formId: parseInt( v, 10 ) || 0 } );
						},
					} ) );

			return el( 'div', blockEditor.useBlockProps(), inspector, preview );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.data, window.wp.i18n, window.wp.serverSideRender );
