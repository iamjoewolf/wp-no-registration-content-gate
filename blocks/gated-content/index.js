( function ( wp ) {
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var useInnerBlocksProps = wp.blockEditor.useInnerBlocksProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var createElement = wp.element.createElement;
	var __ = wp.i18n.__;

	registerBlockType( 'wnrcg/gated-content', {
		edit: function Edit( props ) {
			var blockProps = useBlockProps( {
				className: 'wnrcg-gated-content-editor',
			} );
			var innerBlocksProps = useInnerBlocksProps( blockProps, {
				template: [
					[
						'core/paragraph',
						{
							placeholder: __(
								'Add gated content inside this section…',
								'wp-no-registration-content-gate'
							),
						},
					],
				],
			} );

			return createElement(
				wp.element.Fragment,
				null,
				createElement(
					InspectorControls,
					null,
					createElement(
						PanelBody,
						{ title: __( 'Gated section', 'wp-no-registration-content-gate' ), initialOpen: true },
						createElement( TextControl, {
							label: __( 'Admin label (optional)', 'wp-no-registration-content-gate' ),
							help: __(
								'Not shown on the front end. Helps identify sections in the editor.',
								'wp-no-registration-content-gate'
							),
							value: props.attributes.sectionTitle || '',
							onChange: function ( value ) {
								props.setAttributes( { sectionTitle: value } );
							},
						} ),
						createElement( SelectControl, {
							label: __( 'Show the form as', 'wp-no-registration-content-gate' ),
							value: props.attributes.display || '',
							options: [
								{ label: __( 'Page / site default', 'wp-no-registration-content-gate' ), value: '' },
								{ label: __( 'Pop-up (modal)', 'wp-no-registration-content-gate' ), value: 'modal' },
								{ label: __( 'Separate page', 'wp-no-registration-content-gate' ), value: 'page' },
							],
							onChange: function ( value ) {
								props.setAttributes( { display: value } );
							},
						} )
					)
				),
				createElement(
					'div',
					{ className: 'wnrcg-gated-content-editor__badge' },
					__( 'Gated — form required', 'wp-no-registration-content-gate' )
				),
				createElement( 'div', innerBlocksProps )
			);
		},
		save: function () {
			return wp.element.createElement( wp.blockEditor.InnerBlocks.Content, null );
		},
	} );
} )( window.wp );