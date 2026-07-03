( function () {
	'use strict';
	if ( ! window.wp || ! wp.blocks || ! wp.blockEditor ) return;

	var el          = wp.element.createElement;
	var RichText    = wp.blockEditor.RichText;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var __          = wp.i18n.__;

	var faqIcon = el( 'svg', {
		xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24',
		fill: 'none', stroke: 'currentColor',
		strokeWidth: '2', strokeLinecap: 'round', strokeLinejoin: 'round'
	},
		el( 'circle', { cx: '12', cy: '12', r: '10' } ),
		el( 'path',   { d: 'M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3' } ),
		el( 'circle', { cx: '12', cy: '17', r: '0.5', fill: 'currentColor' } )
	);

	wp.blocks.registerBlockType( 'rankbix-seo/faq', {
		apiVersion: 2,
		title:       __( 'FAQ Schema', 'rankbix-seo' ),
		description: __( 'Add FAQs that automatically generate FAQPage schema for Google rich results.', 'rankbix-seo' ),
		icon:        faqIcon,
		category:    'formatting',
		keywords:    [ 'faq', 'schema', 'seo', 'questions', 'answers' ],
		supports:    { html: false, align: false },
		attributes: {
			items: {
				type:    'array',
				default: [ { question: '', answer: '' } ]
			}
		},

		edit: function ( props ) {
			var items      = props.attributes.items;
			var blockProps = useBlockProps( { className: 'rbx-faq-editor' } );

			function update( index, field, value ) {
				props.setAttributes( {
					items: items.map( function ( it, i ) {
						if ( i !== index ) return it;
						var n = { question: it.question, answer: it.answer };
						n[ field ] = value;
						return n;
					} )
				} );
			}

			function add() {
				props.setAttributes( { items: items.concat( [ { question: '', answer: '' } ] ) } );
			}

			function remove( index ) {
				props.setAttributes( { items: items.filter( function ( _, i ) { return i !== index; } ) } );
			}

			return el( 'div', blockProps,
				el( 'div', { className: 'rbx-block-header' },
					el( 'span', { className: 'rbx-block-badge rbx-block-badge--faq' },
						__( 'FAQ Schema', 'rankbix-seo' )
					),
					el( 'span', { className: 'rbx-block-hint' },
						__( 'Generates FAQPage rich result', 'rankbix-seo' )
					)
				),
				items.map( function ( item, index ) {
					return el( 'div', { key: index, className: 'rbx-faq-row' },
						el( 'div', { className: 'rbx-faq-row-meta' },
							el( 'span', { className: 'rbx-faq-index' }, 'Q' + ( index + 1 ) ),
							items.length > 1
								? el( 'button', {
									type: 'button',
									className: 'rbx-faq-remove',
									onClick: function () { remove( index ); },
									'aria-label': __( 'Remove question', 'rankbix-seo' )
								}, '×' )
								: null
						),
						el( RichText, {
							tagName:        'div',
							className:      'rbx-faq-question',
							placeholder:    __( 'Question…', 'rankbix-seo' ),
							value:          item.question,
							onChange:       function ( v ) { update( index, 'question', v ); },
							allowedFormats: []
						} ),
						el( RichText, {
							tagName:     'div',
							className:   'rbx-faq-answer',
							placeholder: __( 'Answer…', 'rankbix-seo' ),
							value:       item.answer,
							onChange:    function ( v ) { update( index, 'answer', v ); },
							multiline:   'p'
						} )
					);
				} ),
				el( 'button', {
					type: 'button', className: 'rbx-block-add-btn', onClick: add
				}, '+ ' + __( 'Add Question', 'rankbix-seo' ) )
			);
		},

		save: function () { return null; }
	} );
} )();
