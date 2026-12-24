( function () {
	'use strict';
	if ( ! window.wp || ! wp.blocks || ! wp.blockEditor ) return;

	var el            = wp.element.createElement;
	var RichText      = wp.blockEditor.RichText;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PlainText     = wp.blockEditor.PlainText;
	var __            = wp.i18n.__;

	var howtoIcon = el( 'svg', {
		xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24',
		fill: 'none', stroke: 'currentColor',
		strokeWidth: '2', strokeLinecap: 'round', strokeLinejoin: 'round'
	},
		el( 'line', { x1: '8',  y1: '6',  x2: '21', y2: '6'  } ),
		el( 'line', { x1: '8',  y1: '12', x2: '21', y2: '12' } ),
		el( 'line', { x1: '8',  y1: '18', x2: '21', y2: '18' } ),
		el( 'path', { d: 'M3 6h.01M3 12h.01M3 18h.01' } )
	);

	wp.blocks.registerBlockType( 'rankbix-seo/howto', {
		apiVersion: 2,
		title:       __( 'HowTo Schema', 'rankbix-seo' ),
		description: __( 'Add step-by-step instructions that generate HowTo schema for Google rich results.', 'rankbix-seo' ),
		icon:        howtoIcon,
		category:    'formatting',
		keywords:    [ 'howto', 'how to', 'schema', 'seo', 'steps', 'tutorial' ],
		supports:    { html: false, align: false },
		attributes: {
			title: {
				type:    'string',
				default: ''
			},
			steps: {
				type:    'array',
				default: [ { name: '', description: '' } ]
			},
			totaltime: {
				type:    'string',
				default: ''
			}
		},

		edit: function ( props ) {
			var attrs      = props.attributes;
			var steps      = attrs.steps;
			var blockProps = useBlockProps( { className: 'rbx-howto-editor' } );

			function updateStep( index, field, value ) {
				props.setAttributes( {
					steps: steps.map( function ( s, i ) {
						if ( i !== index ) return s;
						var n = { name: s.name, description: s.description };
						n[ field ] = value;
						return n;
					} )
				} );
			}

			function addStep() {
				props.setAttributes( { steps: steps.concat( [ { name: '', description: '' } ] ) } );
			}

			function removeStep( index ) {
				props.setAttributes( { steps: steps.filter( function ( _, i ) { return i !== index; } ) } );
			}

			return el( 'div', blockProps,
				el( 'div', { className: 'rbx-block-header' },
					el( 'span', { className: 'rbx-block-badge rbx-block-badge--howto' },
						__( 'HowTo Schema', 'rankbix-seo' )
					),
					el( 'span', { className: 'rbx-block-hint' },
						__( 'Generates HowTo rich result', 'rankbix-seo' )
					)
				),

				el( 'div', { className: 'rbx-howto-title-row' },
					el( 'label', { className: 'rbx-howto-label' }, __( 'How-To Title', 'rankbix-seo' ) ),
					el( PlainText, {
						className:   'rbx-howto-title-input',
						placeholder: __( 'e.g. How to bake sourdough bread', 'rankbix-seo' ),
						value:       attrs.title,
						onChange:    function ( v ) { props.setAttributes( { title: v } ); }
					} )
				),

				el( 'div', { className: 'rbx-howto-time-row' },
					el( 'label', { className: 'rbx-howto-label' }, __( 'Total Time (ISO 8601)', 'rankbix-seo' ) ),
					el( PlainText, {
						className:   'rbx-howto-time-input',
						placeholder: 'PT30M',
						value:       attrs.totaltime,
						onChange:    function ( v ) { props.setAttributes( { totaltime: v } ); }
					} )
				),

				steps.map( function ( step, index ) {
					return el( 'div', { key: index, className: 'rbx-howto-step-row' },
						el( 'div', { className: 'rbx-howto-step-meta' },
							el( 'span', { className: 'rbx-howto-step-num' }, 'Step ' + ( index + 1 ) ),
							steps.length > 1
								? el( 'button', {
									type: 'button',
									className: 'rbx-faq-remove',
									onClick: function () { removeStep( index ); },
									'aria-label': __( 'Remove step', 'rankbix-seo' )
								}, '×' )
								: null
						),
						el( PlainText, {
							className:   'rbx-howto-step-name',
							placeholder: __( 'Step name (short)', 'rankbix-seo' ),
							value:       step.name,
							onChange:    function ( v ) { updateStep( index, 'name', v ); }
						} ),
						el( RichText, {
							tagName:     'div',
							className:   'rbx-howto-step-desc',
							placeholder: __( 'Step description…', 'rankbix-seo' ),
							value:       step.description,
							onChange:    function ( v ) { updateStep( index, 'description', v ); },
							multiline:   'p'
						} )
					);
				} ),

				el( 'button', {
					type: 'button', className: 'rbx-block-add-btn', onClick: addStep
				}, '+ ' + __( 'Add Step', 'rankbix-seo' ) )
			);
		},

		save: function () { return null; }
	} );
} )();
