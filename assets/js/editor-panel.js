( function ( wp, config ) {
	if ( ! wp || ! wp.plugins || ! config ) {
		return;
	}

	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var ExternalLink = wp.components.ExternalLink;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var createElement = wp.element.createElement;
	var __ = wp.i18n.__;

	function ContentGatePanel() {
		var postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );
		var meta = useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		if ( ! config.postTypes || config.postTypes.indexOf( postType ) === -1 ) {
			return null;
		}

		function set( key, value ) {
			var patch = {};
			patch[ key ] = value;
			editPost( { meta: patch } );
		}

		return createElement(
			PluginDocumentSettingPanel,
			{
				name: 'wnrcg-content-gate',
				title: __( 'Download gate', 'wp-no-registration-content-gate' ),
				className: 'wnrcg-editor-panel',
			},
			createElement( ToggleControl, {
				label: __( 'Gate download links on this page', 'wp-no-registration-content-gate' ),
				help: __( 'PDF, DOC and other download links show the form first. Turn off to leave this page’s links ungated.', 'wp-no-registration-content-gate' ),
				checked: meta[ config.linkMetaKey ] !== '1',
				onChange: function ( value ) {
					set( config.linkMetaKey, value ? '0' : '1' );
				},
			} ),
			createElement( ToggleControl, {
				label: __( 'Gate the whole page', 'wp-no-registration-content-gate' ),
				help: __( 'Hide the page content until the form is completed. Off by default. For part of a page, use the “Gated content” block instead.', 'wp-no-registration-content-gate' ),
				checked: meta[ config.metaKey ] === '1',
				onChange: function ( value ) {
					set( config.metaKey, value ? '1' : '0' );
				},
			} ),
			createElement( SelectControl, {
				label: __( 'Show the form as', 'wp-no-registration-content-gate' ),
				value: meta[ config.displayMetaKey ] || '',
				options: [
					{ label: __( 'Site default', 'wp-no-registration-content-gate' ), value: '' },
					{ label: __( 'Pop-up (modal)', 'wp-no-registration-content-gate' ), value: 'modal' },
					{ label: __( 'Separate page', 'wp-no-registration-content-gate' ), value: 'page' },
				],
				onChange: function ( value ) {
					set( config.displayMetaKey, value );
				},
			} ),
			config.settingsUrl
				? createElement(
						'p',
						{ className: 'wnrcg-editor-panel__link' },
						createElement( ExternalLink, { href: config.settingsUrl }, __( 'Gate settings', 'wp-no-registration-content-gate' ) )
				  )
				: null
		);
	}

	registerPlugin( 'wnrcg-content-gate-panel', {
		render: ContentGatePanel,
		icon: 'lock',
	} );
} )( window.wp, window.wnrcgEditor );
