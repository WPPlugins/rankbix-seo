/* Rank Bix SEO - Breadcrumbs and Table of Contents blocks. Both render on the server from the
   existing shortcodes, so the editor only shows a short placeholder. */
( function () {
	'use strict';
	if ( ! window.wp || ! wp.blocks || ! wp.blockEditor ) return;

	var el            = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var __            = wp.i18n.__;
	var enabled       = window.rankbixSeoBlocks || [];

	function icon( paths ) {
		return el( 'svg', {
			xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24',
			fill: 'none', stroke: 'currentColor',
			strokeWidth: '2', strokeLinecap: 'round', strokeLinejoin: 'round'
		}, paths.map( function ( d, i ) { return el( 'path', { key: i, d: d } ); } ) );
	}

	function placeholder( title, text, sample ) {
		return function () {
			return el( 'div', useBlockProps( { className: 'rbx-site-block' } ),
				el( 'div', { className: 'rbx-site-block-title' }, title ),
				sample ? el( 'div', { className: 'rbx-site-block-sample' }, sample ) : null,
				el( 'div', { className: 'rbx-site-block-note' }, text )
			);
		};
	}

	if ( enabled.indexOf( 'breadcrumbs' ) !== -1 ) {
		wp.blocks.registerBlockType( 'rankbix-seo/breadcrumbs', {
			apiVersion:  2,
			title:       __( 'Breadcrumbs', 'rankbix-seo' ),
			description: __( 'Shows the path to the current page, with BreadcrumbList schema. Uses your Rank Bix breadcrumb settings.', 'rankbix-seo' ),
			icon:        icon( [ 'M3 12h4', 'M10 12h4', 'M17 12h4', 'M8 9l2 3-2 3', 'M15 9l2 3-2 3' ] ),
			category:    'theme',
			keywords:    [ 'breadcrumbs', 'navigation', 'seo', 'path' ],
			supports:    { html: false, multiple: false },
			edit: placeholder(
				__( 'Breadcrumbs', 'rankbix-seo' ),
				__( 'The real path for each page is shown on your site. Change the separator and home label in Rank Bix > Settings > Breadcrumbs.', 'rankbix-seo' ),
				__( 'Home  ›  Category  ›  This page', 'rankbix-seo' )
			),
			save: function () { return null; }
		} );
	}

	if ( enabled.indexOf( 'toc' ) !== -1 ) {
		wp.blocks.registerBlockType( 'rankbix-seo/toc', {
			apiVersion:  2,
			title:       __( 'Table of Contents', 'rankbix-seo' ),
			description: __( 'Lists the headings in this post with jump links. Uses the Table of Contents settings in the Rank Bix box below the editor.', 'rankbix-seo' ),
			icon:        icon( [ 'M8 6h13', 'M8 12h13', 'M8 18h13', 'M3 6h.01', 'M3 12h.01', 'M3 18h.01' ] ),
			category:    'widgets',
			keywords:    [ 'toc', 'table of contents', 'headings', 'seo' ],
			supports:    { html: false, multiple: false },
			edit: placeholder(
				__( 'Table of Contents', 'rankbix-seo' ),
				__( 'Built from this post\'s headings when the page loads. Title, columns and collapse options are in the Rank Bix box below the editor.', 'rankbix-seo' )
			),
			save: function () { return null; }
		} );
	}
} )();
