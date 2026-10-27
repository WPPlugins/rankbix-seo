/* Rank Bix SEO - Local Business, HTML Sitemap and Cookie settings blocks. They render on the server; the
   editor shows a live preview and the options in the block sidebar. */
( function () {
	'use strict';
	if ( ! window.wp || ! wp.blocks || ! wp.blockEditor || ! wp.components || ! wp.serverSideRender ) return;

	var el                = wp.element.createElement;
	var Fragment          = wp.element.Fragment;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody         = wp.components.PanelBody;
	var ToggleControl     = wp.components.ToggleControl;
	var RangeControl      = wp.components.RangeControl;
	var SelectControl     = wp.components.SelectControl;
	var TextControl       = wp.components.TextControl;
	var ServerSideRender  = wp.serverSideRender;
	var __                = wp.i18n.__;
	var cfg               = window.rankbixSeoInfoBlocks || { blocks: [] };

	function icon( paths ) {
		return el( 'svg', {
			xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24',
			fill: 'none', stroke: 'currentColor',
			strokeWidth: '2', strokeLinecap: 'round', strokeLinejoin: 'round'
		}, paths.map( function ( d, i ) { return el( 'path', { key: i, d: d } ); } ) );
	}

	// A toggle bound to one boolean attribute.
	function toggle( props, key, label ) {
		return el( ToggleControl, {
			key: key, label: label, checked: !! props.attributes[ key ], __nextHasNoMarginBottom: true,
			onChange: function ( v ) { var o = {}; o[ key ] = v; props.setAttributes( o ); }
		} );
	}

	// Live preview, or a short note when the block has nothing to show yet.
	function preview( name, props, emptyNote ) {
		return el( 'div', useBlockProps(),
			el( ServerSideRender, {
				block: name,
				attributes: props.attributes,
				EmptyResponsePlaceholder: function () {
					return el( 'div', { className: 'rbx-site-block' }, emptyNote );
				}
			} )
		);
	}

	if ( cfg.blocks.indexOf( 'local-business' ) !== -1 ) {
		wp.blocks.registerBlockType( 'rankbix-seo/local-business', {
			apiVersion:  2,
			title:       __( 'Local Business', 'rankbix-seo' ),
			description: __( 'Your business name, address, phone, opening hours and a directions link, from Rank Bix > Settings > Local Business.', 'rankbix-seo' ),
			icon:        icon( [ 'M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z', 'M12 12.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6z' ] ),
			category:    'widgets',
			keywords:    [ 'address', 'contact', 'opening hours', 'phone', 'map', 'local seo' ],
			supports:    { html: false },
			edit: function ( props ) {
				return el( Fragment, null,
					el( InspectorControls, null,
						el( PanelBody, { title: __( 'Show', 'rankbix-seo' ) },
							toggle( props, 'showName', __( 'Business name', 'rankbix-seo' ) ),
							toggle( props, 'showAddress', __( 'Address', 'rankbix-seo' ) ),
							toggle( props, 'showPhone', __( 'Phone (tap to call)', 'rankbix-seo' ) ),
							toggle( props, 'showHours', __( 'Opening hours', 'rankbix-seo' ) ),
							toggle( props, 'showMap', __( 'Get directions link', 'rankbix-seo' ) )
						),
						el( PanelBody, { title: __( 'Your details', 'rankbix-seo' ), initialOpen: false },
							el( 'p', null, __( 'The block shows the details from Local Business settings, and adds LocalBusiness schema to the page.', 'rankbix-seo' ) ),
							el( 'a', { href: cfg.localUrl, target: '_blank', rel: 'noopener' }, __( 'Edit Local Business settings', 'rankbix-seo' ) )
						)
					),
					preview( 'rankbix-seo/local-business', props, el( Fragment, null,
						el( 'div', { className: 'rbx-site-block-title' }, __( 'Local Business', 'rankbix-seo' ) ),
						el( 'div', { className: 'rbx-site-block-note' },
							__( 'Add your business name and details first: ', 'rankbix-seo' ),
							el( 'a', { href: cfg.localUrl, target: '_blank', rel: 'noopener' }, __( 'Local Business settings', 'rankbix-seo' ) )
						)
					) )
				);
			},
			save: function () { return null; }
		} );
	}

	if ( cfg.blocks.indexOf( 'html-sitemap' ) !== -1 ) {
		wp.blocks.registerBlockType( 'rankbix-seo/html-sitemap', {
			apiVersion:  2,
			title:       __( 'HTML Sitemap', 'rankbix-seo' ),
			description: __( 'A list of your pages, posts, categories and tags for visitors, like [rankbix_seo_sitemap].', 'rankbix-seo' ),
			icon:        icon( [ 'M12 3v6', 'M5 15v-3h14v3', 'M12 9v3', 'M3 15h4v4H3z', 'M10 15h4v4h-4z', 'M17 15h4v4h-4z', 'M9 3h6v6H9z' ] ),
			category:    'widgets',
			keywords:    [ 'sitemap', 'site map', 'all pages', 'archive', 'seo' ],
			supports:    { html: false, multiple: false },
			edit: function ( props ) {
				var a = props.attributes;
				return el( Fragment, null,
					el( InspectorControls, null,
						el( PanelBody, { title: __( 'Show', 'rankbix-seo' ) },
							toggle( props, 'showPages', __( 'Pages', 'rankbix-seo' ) ),
							toggle( props, 'showPosts', __( 'Posts', 'rankbix-seo' ) ),
							toggle( props, 'showCategories', __( 'Categories', 'rankbix-seo' ) ),
							toggle( props, 'showTags', __( 'Tags', 'rankbix-seo' ) )
						),
						el( PanelBody, { title: __( 'Layout', 'rankbix-seo' ) },
							el( RangeControl, { label: __( 'Columns', 'rankbix-seo' ), min: 1, max: 4, value: a.columns, __nextHasNoMarginBottom: true,
								onChange: function ( v ) { props.setAttributes( { columns: v || 2 } ); } } ),
							el( SelectControl, { label: __( 'Order', 'rankbix-seo' ), value: a.orderby, __nextHasNoMarginBottom: true,
								options: [ { label: __( 'By title', 'rankbix-seo' ), value: 'title' }, { label: __( 'Newest first', 'rankbix-seo' ), value: 'date' } ],
								onChange: function ( v ) { props.setAttributes( { orderby: v } ); } } )
						)
					),
					preview( 'rankbix-seo/html-sitemap', props, __( 'Nothing to list yet.', 'rankbix-seo' ) )
				);
			},
			save: function () { return null; }
		} );
	}

	if ( cfg.blocks.indexOf( 'cookie-settings' ) !== -1 ) {
		wp.blocks.registerBlockType( 'rankbix-seo/cookie-settings', {
			apiVersion:  2,
			title:       __( 'Cookie Settings Link', 'rankbix-seo' ),
			description: __( 'A link or button that reopens the cookie banner, so visitors can change or withdraw consent. Ideal for the footer.', 'rankbix-seo' ),
			icon:        icon( [ 'M21 12a9 9 0 1 1-9-9 3 3 0 0 0 3 3 3 3 0 0 0 3 3 3 3 0 0 0 3 3z', 'M8.5 10.5h.01', 'M12 15h.01', 'M15.5 13.5h.01' ] ),
			category:    'widgets',
			keywords:    [ 'cookie', 'consent', 'privacy', 'gdpr', 'footer' ],
			supports:    { html: false, align: [ 'left', 'center', 'right' ] },
			edit: function ( props ) {
				var a = props.attributes;
				return el( Fragment, null,
					el( InspectorControls, null,
						el( PanelBody, { title: __( 'Link', 'rankbix-seo' ) },
							el( TextControl, { label: __( 'Label', 'rankbix-seo' ), value: a.label, placeholder: cfg.cookieLabel, __nextHasNoMarginBottom: true,
								onChange: function ( v ) { props.setAttributes( { label: v } ); } } ),
							el( SelectControl, { label: __( 'Style', 'rankbix-seo' ), value: a.style, __nextHasNoMarginBottom: true,
								options: [ { label: __( 'Text link', 'rankbix-seo' ), value: 'link' }, { label: __( 'Button (your theme\'s button style)', 'rankbix-seo' ), value: 'button' } ],
								onChange: function ( v ) { props.setAttributes( { style: v } ); } } )
						)
					),
					preview( 'rankbix-seo/cookie-settings', props, __( 'Cookie settings link', 'rankbix-seo' ) )
				);
			},
			save: function () { return null; }
		} );
	}
} )();
