/**
 * Filtrova block — editor UI.
 *
 * Plain JavaScript against the wp.* globals, so no build step is required.
 * The block is dynamic: the front end is rendered in PHP, and the editor
 * shows a server-side preview.
 *
 * Add-ons can extend the settings with two JavaScript filters (`wp.hooks`):
 * `fpshow.editor.options` adds options to a choice setting, shown once the
 * server accepts the value (see the `fpshow_choices` PHP filter), and
 * `fpshow.editor.slot` adds controls in the places marked by `slot()`.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var interpolate = wp.element.createInterpolateElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var useSelect = wp.data.useSelect;
	var decode = wp.htmlEntities.decodeEntities;
	var ServerSideRender = wp.serverSideRender;

	var data = window.fpshowEditor || {};
	var postTypes = Array.isArray( data.postTypes ) ? data.postTypes : [];
	var imageSizes = Array.isArray( data.imageSizes ) ? data.imageSizes : [];
	var maxPerPage = data.maxPerPage || 48;
	var maxColumns = data.maxColumns || 4;
	var maxGap = data.maxGap || 80;
	var maxRadius = data.maxRadius || 40;
	var maxInclude = data.maxInclude || 50;
	var choices = data.choices || {};
	var LAYOUTS = [
		{ value: 'grid', label: __( 'Grid', 'filtrova-filterable-post-show' ), cells: 6 },
		{ value: 'list', label: __( 'List', 'filtrova-filterable-post-show' ), cells: 3 },
	];

	var CARD_STYLES = [
		{ value: 'classic', label: __( 'Classic', 'filtrova-filterable-post-show' ), radius: 18 },
		{ value: 'minimal', label: __( 'Minimal', 'filtrova-filterable-post-show' ), radius: 14 },
	];

	var RATIOS = [
		{ value: '16-10', label: '16:10', size: [ 16, 10 ] },
		{ value: '4-3', label: '4:3', size: [ 14, 10.5 ] },
		{ value: '1-1', label: '1:1', size: [ 12, 12 ] },
		{ value: '3-4', label: '3:4', size: [ 10, 13.3 ] },
	];

	var ORDERS = [
		{ value: 'date:DESC', label: __( 'Newest', 'filtrova-filterable-post-show' ) },
		{ value: 'date:ASC', label: __( 'Oldest', 'filtrova-filterable-post-show' ) },
		{ value: 'title:ASC', label: __( 'Title: A to Z', 'filtrova-filterable-post-show' ) },
		{ value: 'title:DESC', label: __( 'Title: Z to A', 'filtrova-filterable-post-show' ) },
		{ value: 'modified:DESC', label: __( 'Last modified', 'filtrova-filterable-post-show' ) },
		{ value: 'menu_order:ASC', label: __( 'Menu order', 'filtrova-filterable-post-show' ) },
	];

	function findType( name ) {
		for ( var i = 0; i < postTypes.length; i++ ) {
			if ( postTypes[ i ].value === name ) {
				return postTypes[ i ];
			}
		}
		return null;
	}

	// WooCommerce first when several shops are active.
	var productTypes = postTypes
		.filter( function ( type ) {
			return type.isProduct;
		} )
		.sort( function ( x, y ) {
			return ( y.value === 'product' ) - ( x.value === 'product' );
		} );
	var contentTypes = postTypes.filter( function ( type ) {
		return ! type.isProduct;
	} );

	/** Whether the server accepts this value (add-ons can add values). */
	function allowed( key, value ) {
		return Array.isArray( choices[ key ] ) && choices[ key ].indexOf( value ) !== -1;
	}

	/** The filter taxonomy: the saved one, or the post type's first. */
	function mainTaxonomy( name, taxonomies ) {
		for ( var i = 0; i < taxonomies.length; i++ ) {
			if ( taxonomies[ i ].value === name ) {
				return taxonomies[ i ];
			}
		}
		return taxonomies.length ? taxonomies[ 0 ] : null;
	}

	/**
	 * The options of a choice setting. Add-ons can add options with the
	 * `fpshow.editor.options` filter; an added option is shown only when the
	 * server accepts its value.
	 *
	 * @param {string} key     Choice setting key, such as `layout`.
	 * @param {Array}  options Built-in options.
	 * @return {Array} The options to show.
	 */
	function choiceOptions( key, options ) {
		var list = wp.hooks.applyFilters( 'fpshow.editor.options', options.slice(), key );
		if ( ! Array.isArray( list ) ) {
			return options;
		}
		return list.filter( function ( option ) {
			return !! option && ( options.indexOf( option ) !== -1 || allowed( key, option.value ) );
		} );
	}

	/** A row of buttons. With `choiceKey`, add-ons can add options. */
	function Segmented( props ) {
		var options = props.choiceKey ? choiceOptions( props.choiceKey, props.options ) : props.options;
		var buttons = options.map( function ( option ) {
			return el(
				components.Button,
				{
					key: option.value,
					isPressed: props.value === option.value,
					onClick: function () {
						props.onChange( option.value );
					},
				},
				option.label
			);
		} );

		return el(
			'div',
			{ className: 'fpshow-control' },
			props.label ? el( 'span', { className: 'fpshow-control__label' }, props.label ) : null,
			el( 'div', { className: options.length > 3 ? 'fpshow-seg fpshow-seg--wrap' : 'fpshow-seg', role: 'group', 'aria-label': props.label || props.groupLabel }, buttons ),
			props.help ? el( 'p', { className: 'fpshow-control__help' }, props.help ) : null
		);
	}

	/** Like Segmented, as tiles with a small drawing. */
	function Tiles( props ) {
		var options = props.choiceKey ? choiceOptions( props.choiceKey, props.options ) : props.options;
		var tiles = options.map( function ( option ) {
			return el(
				components.Button,
				{
					key: option.value,
					className: 'fpshow-tile',
					isPressed: props.value === option.value,
					onClick: function () {
						props.onChange( option.value );
					},
				},
				props.drawing( option ),
				el( 'span', {}, option.label )
			);
		} );

		return el(
			'div',
			{ className: 'fpshow-control' },
			props.label ? el( 'span', { className: 'fpshow-control__label' }, props.label ) : null,
			el( 'div', { className: 'fpshow-tiles' + ( props.columns ? ' fpshow-tiles--' + props.columns : '' ), role: 'group', 'aria-label': props.label }, tiles ),
			props.help ? el( 'p', { className: 'fpshow-control__help' }, props.help ) : null
		);
	}

	function layoutDrawing( option ) {
		var cells = [];
		for ( var i = 0; i < option.cells; i++ ) {
			cells.push( el( 'i', { key: i } ) );
		}
		return el( 'span', { className: 'fpshow-mini fpshow-mini--' + option.value, 'aria-hidden': 'true' }, cells );
	}

	function ratioDrawing( option ) {
		return el( 'span', {
			className: 'fpshow-ratio',
			'aria-hidden': 'true',
			style: { width: option.size[ 0 ] + 'px', height: option.size[ 1 ] + 'px' },
		} );
	}

	function styleDrawing( option ) {
		return el(
			'span',
			{ className: 'fpshow-card-mini fpshow-card-mini--' + option.value, 'aria-hidden': 'true' },
			el( 'i' ),
			el( 'b' ),
			el( 'u' )
		);
	}

	/**
	 * Setup screen for a newly inserted block: content source and starting
	 * layout. "Start blank" keeps the defaults.
	 */
	function Setup( props ) {
		var attributes = props.attributes;
		var current = findType( attributes.postType );
		var sourceState = useState( current && current.isProduct ? 'products' : 'posts' );
		var layoutState = useState( allowed( 'layout', attributes.layout ) ? attributes.layout : 'grid' );
		var source = sourceState[ 0 ];
		var layout = layoutState[ 0 ];

		var sources = [
			{
				value: 'posts',
				title: __( 'Posts', 'filtrova-filterable-post-show' ),
				text: __( 'Blog posts, pages or any custom post type', 'filtrova-filterable-post-show' ),
			},
		];
		if ( productTypes.length ) {
			sources.push( {
				value: 'products',
				title: __( 'Products', 'filtrova-filterable-post-show' ),
				text: __( 'Shop products with price, sale badge and cart button', 'filtrova-filterable-post-show' ),
			} );
		}

		var layoutLabel = '';
		choiceOptions( 'layout', LAYOUTS ).forEach( function ( item ) {
			if ( item.value === layout ) {
				layoutLabel = item.label;
			}
		} );

		function create() {
			var next = { setup: false, layout: layout };
			if ( source === 'products' && ! ( current && current.isProduct ) ) {
				next.postType = productTypes[ 0 ].value;
				next.filterTaxonomy = '';
				next.includeTerms = [];
				next.columns = 4;
				next.perPage = 8;
				next.showExcerpt = false;
			} else if ( source === 'posts' && ( ! current || current.isProduct ) ) {
				next.postType = 'post';
				next.filterTaxonomy = '';
				next.includeTerms = [];
			}
			props.setAttributes( next );
		}

		return el(
			components.Placeholder,
			{
				className: 'fpshow-setup',
				icon: 'filter',
				label: __( 'Set up Filtrova', 'filtrova-filterable-post-show' ),
				instructions: __( 'Pick what to show and a starting layout. Everything stays editable later in the block sidebar.', 'filtrova-filterable-post-show' ),
			},
			el(
				'div',
				{ className: 'fpshow-setup__step' },
				el( 'p', { className: 'fpshow-setup__title' }, __( '1 · Content source', 'filtrova-filterable-post-show' ) ),
				el(
					'div',
					{ className: 'fpshow-setup__sources', role: 'group', 'aria-label': __( 'Content source', 'filtrova-filterable-post-show' ) },
					sources.map( function ( item ) {
						return el(
							components.Button,
							{
								key: item.value,
								className: 'fpshow-source',
								isPressed: source === item.value,
								onClick: function () {
									sourceState[ 1 ]( item.value );
								},
							},
							el( 'strong', {}, item.title ),
							el( 'span', {}, item.text )
						);
					} )
				)
			),
			el(
				'div',
				{ className: 'fpshow-setup__step' },
				el( 'p', { className: 'fpshow-setup__title' }, __( '2 · Starting layout', 'filtrova-filterable-post-show' ) ),
				el( Tiles, {
					choiceKey: 'layout',
					value: layout,
					options: LAYOUTS,
					drawing: layoutDrawing,
					onChange: layoutState[ 1 ],
				} )
			),
			el(
				'div',
				{ className: 'fpshow-setup__footer' },
				el(
					'p',
					{ className: 'fpshow-setup__hint' },
					interpolate( __( '<code>/fpshow</code> adds this block from anywhere.', 'filtrova-filterable-post-show' ), { code: el( 'code' ) } )
				),
				el(
					'div',
					{ className: 'fpshow-setup__actions' },
					el(
						components.Button,
						{
							variant: 'secondary',
							onClick: function () {
								props.setAttributes( { setup: false } );
							},
						},
						__( 'Start blank', 'filtrova-filterable-post-show' )
					),
					el(
						components.Button,
						{ variant: 'primary', onClick: create },
						/* translators: %s: layout name, such as "Grid". */
						sprintf( __( 'Create %s', 'filtrova-filterable-post-show' ), layoutLabel )
					)
				)
			)
		);
	}

	/** Search a taxonomy and store selections by ID, including terms outside the search results. */
	function IncludeTerms( props ) {
		var input = useState( '' );
		var search = useState( '' );
		var taxonomy = props.taxonomy.value;
		var selected = props.selected;

		useEffect( function () {
			var timer = window.setTimeout( function () {
				search[ 1 ]( input[ 0 ].trim() );
			}, 250 );
			return function () {
				window.clearTimeout( timer );
			};
		}, [ input[ 0 ] ] );

		var records = useSelect(
			function ( select ) {
				var core = select( 'core' );
				var query = { per_page: 20, hide_empty: false, _fields: 'id,name' };
				if ( search[ 0 ] ) {
					query.search = search[ 0 ];
				}
				if ( selected.length ) {
					query.exclude = selected;
				}
				return {
					options: selected.length < maxInclude ? core.getEntityRecords( 'taxonomy', taxonomy, query ) : null,
					selected: selected.length ? core.getEntityRecords( 'taxonomy', taxonomy, { include: selected, per_page: maxInclude, hide_empty: false, _fields: 'id,name' } ) : null,
				};
			},
			[ taxonomy, search[ 0 ], selected ]
		);

		/* translators: 1: term name, 2: term ID. */
		var optionLabel = __( '%1$s (ID %2$d)', 'filtrova-filterable-post-show' );
		var options = ( records.options || [] ).map( function ( term ) {
			return { value: String( term.id ), label: sprintf( optionLabel, decode( term.name ), term.id ) };
		} );
		var labels = {};
		( records.selected || [] ).forEach( function ( term ) {
			labels[ term.id ] = decode( term.name );
		} );
		/* translators: %d: maximum number of included terms. */
		var hint = __( 'Choose up to %d terms. Leave empty to include all terms.', 'filtrova-filterable-post-show' );
		/* translators: %d: maximum number of included terms. */
		var limit = __( 'You have selected the maximum of %d terms.', 'filtrova-filterable-post-show' );
		/* translators: %s: taxonomy name, such as Categories. */
		var label = __( 'Include %s', 'filtrova-filterable-post-show' );

		return el(
			'div',
			{ className: 'fpshow-control' },
			selected.length < maxInclude ? el( components.ComboboxControl, {
				label: sprintf( label, props.taxonomy.label ),
				help: sprintf( hint, maxInclude ),
				value: null,
				options: options,
				isLoading: records.options == null || input[ 0 ].trim() !== search[ 0 ],
				allowReset: false,
				onFilterValueChange: input[ 1 ],
				onChange: function ( value ) {
					var id = Number( value );
					if ( id && selected.indexOf( id ) === -1 ) {
						props.onChange( selected.concat( id ) );
					}
				},
			} ) : el( 'p', { className: 'fpshow-control__help', role: 'status' }, sprintf( limit, maxInclude ) ),
			selected.length ? el(
				'ul',
				{ className: 'fpshow-included-terms', 'aria-label': sprintf( label, props.taxonomy.label ) },
				selected.map( function ( id ) {
					var name = labels[ id ] ? labels[ id ] + ' (#' + id + ')' : '#' + id;
					/* translators: %s: term name and ID. */
					var remove = __( 'Remove %s', 'filtrova-filterable-post-show' );
					return el( 'li', { key: id }, name, el( components.Button, {
						icon: 'no-alt',
						label: sprintf( remove, name ),
						onClick: function () {
							props.onChange( selected.filter( function ( termId ) { return termId !== id; } ) );
						},
					} ) );
				} )
			) : null
		);
	}

	function Edit( props ) {
		var a = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = blockEditor.useBlockProps();
		var deviceState = useState( 'desktop' );
		var device = deviceState[ 0 ];

		var type = findType( a.postType );
		var isProduct = !! ( type && type.isProduct );
		var taxonomies = type ? type.taxonomies : [];
		var mainTax = mainTaxonomy( a.filterTaxonomy, taxonomies );

		if ( a.setup ) {
			return el( 'div', blockProps, el( Setup, { attributes: a, setAttributes: setAttributes } ) );
		}

		function set( key ) {
			return function ( value ) {
				var next = {};
				next[ key ] = value;
				setAttributes( next );
			};
		}

		function toggle( key, label, help ) {
			return el( components.ToggleControl, {
				label: label,
				help: help,
				checked: !! a[ key ],
				onChange: set( key ),
				__nextHasNoMarginBottom: true,
			} );
		}

		var slotProps = {
			attributes: a,
			setAttributes: setAttributes,
			type: type,
			isProduct: isProduct,
			taxonomies: taxonomies,
			mainTaxonomy: mainTax,
			device: device,
		};

		/**
		 * A place where add-ons can add controls, through the
		 * `fpshow.editor.slot` filter. Empty without an add-on.
		 *
		 * @param {string} name Place name: layout, filters, card, pagination,
		 *                      responsive or styles.
		 * @return {*} Controls, or null.
		 */
		function slot( name ) {
			return wp.hooks.applyFilters( 'fpshow.editor.slot', null, name, slotProps );
		}

		// Content.
		var sourceOptions = isProduct ? productTypes : contentTypes;
		var typeOptions = sourceOptions.map( function ( item ) {
			return { value: item.value, label: item.label };
		} );
		if ( ! type ) {
			typeOptions.unshift( { value: a.postType, label: __( '(unavailable)', 'filtrova-filterable-post-show' ) } );
		}

		function switchSource( value ) {
			var list = value === 'products' ? productTypes : contentTypes;
			var next = list.some( function ( item ) {
				return item.value === 'post';
			} ) ? 'post' : ( list[ 0 ] ? list[ 0 ].value : a.postType );
			setAttributes( { postType: next, filterTaxonomy: '', includeTerms: [] } );
		}

		var orderValue = a.orderBy + ':' + a.order;
		var orderOptions = ORDERS.slice();
		if ( ! orderOptions.some( function ( item ) {
			return item.value === orderValue;
		} ) ) {
			orderOptions.push( { value: orderValue, label: a.orderBy + ' (' + a.order + ')' } );
		}

		var contentPanel = el(
			components.PanelBody,
			{ title: __( 'Content', 'filtrova-filterable-post-show' ), initialOpen: true },
			productTypes.length && contentTypes.length
				? el( Segmented, {
					label: __( 'Source', 'filtrova-filterable-post-show' ),
					value: isProduct ? 'products' : 'posts',
					options: [
						{ value: 'posts', label: __( 'Posts', 'filtrova-filterable-post-show' ) },
						{ value: 'products', label: __( 'Products', 'filtrova-filterable-post-show' ) },
					],
					onChange: switchSource,
				} )
				: null,
			typeOptions.length > 1
				? el( components.SelectControl, {
					label: isProduct ? __( 'Product type', 'filtrova-filterable-post-show' ) : __( 'Post type', 'filtrova-filterable-post-show' ),
					value: a.postType,
					options: typeOptions,
					onChange: function ( value ) {
						setAttributes( { postType: value, filterTaxonomy: '', includeTerms: [] } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			taxonomies.length > 1
				? el( components.SelectControl, {
					label: __( 'Category taxonomy', 'filtrova-filterable-post-show' ),
					help: __( 'Used by the category filter and the card labels.', 'filtrova-filterable-post-show' ),
					value: mainTax ? mainTax.value : '',
					options: taxonomies.map( function ( tax ) {
						return { value: tax.value, label: tax.label };
					} ),
					onChange: function ( value ) {
						setAttributes( { filterTaxonomy: value, includeTerms: [] } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			mainTax && mainTax.rest
				? el( IncludeTerms, {
					key: mainTax.value,
					taxonomy: mainTax,
					selected: ( a.includeTerms || [] ).slice( 0, maxInclude ),
					onChange: set( 'includeTerms' ),
				} )
				: null,
			el( components.RangeControl, {
				label: __( 'Per page', 'filtrova-filterable-post-show' ),
				value: a.perPage,
				min: 1,
				max: maxPerPage,
				onChange: function ( value ) {
					setAttributes( { perPage: value || 9 } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( components.SelectControl, {
				label: __( 'Order by', 'filtrova-filterable-post-show' ),
				value: orderValue,
				options: orderOptions,
				onChange: function ( value ) {
					var parts = value.split( ':' );
					setAttributes( { orderBy: parts[ 0 ], order: parts[ 1 ] } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			a.postType === 'post' ? toggle( 'stickyFirst', __( 'Sticky posts first', 'filtrova-filterable-post-show' ) ) : null,
			toggle( 'excludeCurrent', isProduct ? __( 'Exclude current product', 'filtrova-filterable-post-show' ) : __( 'Exclude current post', 'filtrova-filterable-post-show' ) )
		);

		// Layout: columns and gap per device. Tablet and phone columns of 0
		// mean automatic, the same rule as Config::device_values() in PHP.
		var autoColumns = {
			tablet: a.columns > 2 ? a.columns - 1 : a.columns,
			mobile: isProduct && a.columns > 1 ? 2 : 1,
		};
		var columns = {
			desktop: a.columns,
			tablet: a.columnsTablet || autoColumns.tablet,
			mobile: a.columnsMobile || autoColumns.mobile,
		};
		var gaps = { desktop: a.gap, tablet: a.gapTablet, mobile: a.gapMobile };
		var columnKey = { desktop: 'columns', tablet: 'columnsTablet', mobile: 'columnsMobile' }[ device ];
		var gapKey = { desktop: 'gap', tablet: 'gapTablet', mobile: 'gapMobile' }[ device ];
		var deviceNames = {
			desktop: __( 'Desktop', 'filtrova-filterable-post-show' ),
			tablet: __( 'Tablet', 'filtrova-filterable-post-show' ),
			mobile: __( 'Mobile', 'filtrova-filterable-post-show' ),
		};
		var isList = a.layout === 'list';
		/* translators: %d: number of columns. */
		var automaticColumns = __( 'Automatic: %d', 'filtrova-filterable-post-show' );
		/* translators: 1: device name, 2: gap in pixels. */
		var deviceGap = __( '%1$s %2$dpx', 'filtrova-filterable-post-show' );
		/* translators: 1: device name, 2: number of columns, 3: gap in pixels. */
		var deviceColumns = __( '%1$s %2$d · %3$dpx', 'filtrova-filterable-post-show' );

		var layoutPanel = el(
			components.PanelBody,
			{ title: __( 'Layout', 'filtrova-filterable-post-show' ), initialOpen: false },
			el( Tiles, {
				label: __( 'Layout', 'filtrova-filterable-post-show' ),
				choiceKey: 'layout',
				value: a.layout,
				options: LAYOUTS,
				drawing: layoutDrawing,
				onChange: set( 'layout' ),
			} ),
			slot( 'layout' ),
			el( Segmented, {
				groupLabel: __( 'Device', 'filtrova-filterable-post-show' ),
				value: device,
				options: [ 'desktop', 'tablet', 'mobile' ].map( function ( key ) {
					return { value: key, label: deviceNames[ key ] };
				} ),
				onChange: deviceState[ 1 ],
			} ),
			isList
				? null
				: el( components.RangeControl, {
					/* translators: %s: device name, such as "Tablet". */
					label: sprintf( __( 'Columns (%s)', 'filtrova-filterable-post-show' ), deviceNames[ device ] ),
					value: columns[ device ],
					min: 1,
					max: maxColumns,
					allowReset: device !== 'desktop',
					help: device !== 'desktop' && ! a[ columnKey ]
						? sprintf( automaticColumns, columns[ device ] )
						: undefined,
					onChange: function ( value ) {
						var next = {};
						next[ columnKey ] = value ? value : ( device === 'desktop' ? 3 : 0 );
						setAttributes( next );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
			el( components.RangeControl, {
				/* translators: %s: device name, such as "Tablet". */
				label: sprintf( __( 'Gap in pixels (%s)', 'filtrova-filterable-post-show' ), deviceNames[ device ] ),
				value: gaps[ device ],
				min: 0,
				max: maxGap,
				step: 2,
				onChange: function ( value ) {
					var next = {};
					next[ gapKey ] = value === undefined ? 16 : value;
					setAttributes( next );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el(
				'p',
				{ className: 'fpshow-device-summary' },
				[ 'desktop', 'tablet', 'mobile' ].map( function ( key ) {
					return el(
						'span',
						{ key: key },
						isList
							? sprintf( deviceGap, deviceNames[ key ], gaps[ key ] )
							: sprintf( deviceColumns, deviceNames[ key ], columns[ key ], gaps[ key ] )
					);
				} )
			),
			isList ? null : toggle( 'equalHeights', __( 'Equal card heights', 'filtrova-filterable-post-show' ) )
		);

		// Filter bar.
		var filterValue = a.showFilters ? a.filterStyle : 'off';
		var filtersPanel = el(
			components.PanelBody,
			{ title: __( 'Filter bar', 'filtrova-filterable-post-show' ), initialOpen: false },
			toggle( 'showSearch', __( 'Search box', 'filtrova-filterable-post-show' ) ),
			a.showSearch
				? el( components.RangeControl, {
					label: __( 'Search box width (%)', 'filtrova-filterable-post-show' ),
					help: __( 'Below 100%, the box can be aligned left, center or right.', 'filtrova-filterable-post-show' ),
					value: a.searchWidth,
					min: 20,
					max: 100,
					step: 5,
					onChange: function ( value ) {
						setAttributes( { searchWidth: value === undefined ? 100 : value } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			a.showSearch && a.searchWidth < 100
				? el( Segmented, {
					label: __( 'Search box alignment', 'filtrova-filterable-post-show' ),
					value: a.searchAlign,
					options: [
						{ value: 'left', label: __( 'Left', 'filtrova-filterable-post-show' ) },
						{ value: 'center', label: __( 'Center', 'filtrova-filterable-post-show' ) },
						{ value: 'right', label: __( 'Right', 'filtrova-filterable-post-show' ) },
					],
					onChange: set( 'searchAlign' ),
				} )
				: null,
			taxonomies.length
				? el( Segmented, {
					label: __( 'Category filter', 'filtrova-filterable-post-show' ),
					choiceKey: 'filter_style',
					value: filterValue,
					options: [
						{ value: 'pills', label: __( 'Pills', 'filtrova-filterable-post-show' ) },
						{ value: 'dropdown', label: __( 'Dropdown', 'filtrova-filterable-post-show' ) },
						{ value: 'off', label: __( 'Off', 'filtrova-filterable-post-show' ) },
					],
					onChange: function ( value ) {
						if ( value === 'off' ) {
							setAttributes( { showFilters: false } );
						} else {
							setAttributes( { showFilters: true, filterStyle: value } );
						}
					},
				} )
				: el( 'p', { className: 'fpshow-control__help' }, __( 'This content type has no public taxonomies to filter by.', 'filtrova-filterable-post-show' ) ),
			slot( 'filters' ),
			toggle( 'showSort', __( 'Sort dropdown', 'filtrova-filterable-post-show' ) ),
			toggle( 'showCount', __( 'Result count', 'filtrova-filterable-post-show' ) ),
			a.showFilters && a.filterStyle === 'pills' && taxonomies.length
				? el( Segmented, {
					label: __( 'Pills on mobile', 'filtrova-filterable-post-show' ),
					choiceKey: 'pills_mobile',
					value: a.pillsMobile,
					options: [
						{ value: 'swipe', label: __( 'Swipe', 'filtrova-filterable-post-show' ) },
						{ value: 'wrap', label: __( 'Wrap', 'filtrova-filterable-post-show' ) },
					],
					help: __( 'Swipe keeps pills on one line so posts stay above the fold.', 'filtrova-filterable-post-show' ),
					onChange: set( 'pillsMobile' ),
				} )
				: null
		);

		// Card content: show or hide each element.
		var taxLabel = mainTax ? mainTax.label : __( 'Categories', 'filtrova-filterable-post-show' );
		var elements = [
			[ 'showImage', __( 'Featured image', 'filtrova-filterable-post-show' ), '' ],
			[ 'showTerms', taxLabel, isProduct ? __( 'First only', 'filtrova-filterable-post-show' ) : __( 'Max 2', 'filtrova-filterable-post-show' ) ],
			[ 'showTitle', __( 'Title', 'filtrova-filterable-post-show' ), '' ],
			isProduct
				? [ 'showPrice', __( 'Price and sale badge', 'filtrova-filterable-post-show' ), '' ]
				: [ 'showDate', __( 'Date', 'filtrova-filterable-post-show' ), '' ],
			[ 'showExcerpt', __( 'Excerpt', 'filtrova-filterable-post-show' ), __( 'Hidden on mobile', 'filtrova-filterable-post-show' ) ],
			[ 'showButton', isProduct ? __( 'Cart button', 'filtrova-filterable-post-show' ) : __( 'Read more link', 'filtrova-filterable-post-show' ), '' ],
		];
		var ratio = a.imageRatio || ( isProduct ? '4-3' : '16-10' );
		/* translators: %s: card element, such as Title. */
		var hideElement = __( 'Hide %s', 'filtrova-filterable-post-show' );
		/* translators: %s: card element, such as Title. */
		var showElement = __( 'Show %s', 'filtrova-filterable-post-show' );

		var cardPanel = el(
			components.PanelBody,
			{ title: __( 'Card content', 'filtrova-filterable-post-show' ), initialOpen: false },
			el( 'span', { className: 'fpshow-control__label' }, __( 'Elements', 'filtrova-filterable-post-show' ) ),
			el(
				'ul',
				{ className: 'fpshow-elements' },
				elements.map( function ( item ) {
					var on = !! a[ item[ 0 ] ];
					return el(
						'li',
						{ key: item[ 0 ], className: on ? '' : 'is-off' },
						el( 'span', { className: 'fpshow-elements__label' }, item[ 1 ] ),
						item[ 2 ] ? el( 'span', { className: 'fpshow-elements__note' }, item[ 2 ] ) : null,
						el( components.Button, {
							icon: on ? 'visibility' : 'hidden',
							label: sprintf( on ? hideElement : showElement, item[ 1 ] ),
							className: 'fpshow-eye',
							size: 'small',
							onClick: function () {
								var next = {};
								next[ item[ 0 ] ] = ! on;
								setAttributes( next );
							},
						} )
					);
				} )
			),
			slot( 'card' ),
			a.showImage
				? el( Tiles, {
					label: __( 'Image ratio', 'filtrova-filterable-post-show' ),
					value: ratio,
					options: RATIOS,
					columns: 4,
					drawing: ratioDrawing,
					onChange: set( 'imageRatio' ),
				} )
				: null,
			a.showImage && imageSizes.length
				? el( components.SelectControl, {
					label: __( 'Image size', 'filtrova-filterable-post-show' ),
					value: a.imageSize,
					options: imageSizes,
					onChange: set( 'imageSize' ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			a.showExcerpt
				? el( components.RangeControl, {
					label: __( 'Excerpt length (words)', 'filtrova-filterable-post-show' ),
					value: a.excerptWords,
					min: 5,
					max: 100,
					onChange: function ( value ) {
						setAttributes( { excerptWords: value || 20 } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			a.showButton && ! isProduct
				? el( components.TextControl, {
					label: __( 'Read more text', 'filtrova-filterable-post-show' ),
					help: __( 'Leave empty for "Read article" on posts and "Read more" on other types.', 'filtrova-filterable-post-show' ),
					value: a.buttonText,
					maxLength: 60,
					onChange: set( 'buttonText' ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: null,
			a.showButton && isProduct
				? el( 'p', { className: 'fpshow-control__help' }, __( 'Product buttons use the shop\'s own text, such as "Add to cart" or "Select options".', 'filtrova-filterable-post-show' ) )
				: null
		);

		// Pagination.
		var paginationPanel = el(
			components.PanelBody,
			{ title: __( 'Pagination', 'filtrova-filterable-post-show' ), initialOpen: false },
			el( Segmented, {
				groupLabel: __( 'Pagination', 'filtrova-filterable-post-show' ),
				choiceKey: 'pagination',
				value: a.pagination,
				options: [
					{ value: 'numbers', label: __( 'Numbers', 'filtrova-filterable-post-show' ) },
					{ value: 'none', label: __( 'None', 'filtrova-filterable-post-show' ) },
				],
				help: a.pagination === 'numbers' ? __( 'On mobile, numbered pagination collapses to “‹ Page 1 of 45 ›”.', 'filtrova-filterable-post-show' ) : undefined,
				onChange: set( 'pagination' ),
			} ),
			a.pagination === 'numbers' ? toggle( 'scrollTop', __( 'Scroll to top on change', 'filtrova-filterable-post-show' ) ) : null,
			slot( 'pagination' )
		);

		var responsivePanel = el(
			components.PanelBody,
			{ title: __( 'Responsive', 'filtrova-filterable-post-show' ), initialOpen: false },
			el(
				'p',
				{ className: 'fpshow-control__help' },
				__( 'Tablet: screens up to 1024px wide. Mobile: up to 767px. Set the columns and gaps per device under Layout.', 'filtrova-filterable-post-show' )
			),
			slot( 'responsive' )
		);

		var moreStyling = slot( 'styles' );

		// Styles tab.
		function color( key, label ) {
			return {
				label: label,
				value: a[ key ] || undefined,
				onChange: function ( value ) {
					var next = {};
					next[ key ] = value || '';
					setAttributes( next );
				},
			};
		}
		var colorSettings = [
			color( 'accentColor', __( 'Accent', 'filtrova-filterable-post-show' ) ),
			color( 'cardBackground', __( 'Card background', 'filtrova-filterable-post-show' ) ),
			color( 'cardBorder', __( 'Card border', 'filtrova-filterable-post-show' ) ),
			color( 'imageBackground', __( 'Image background', 'filtrova-filterable-post-show' ) ),
			color( 'titleColor', isProduct ? __( 'Title and price', 'filtrova-filterable-post-show' ) : __( 'Title', 'filtrova-filterable-post-show' ) ),
		];
		if ( isProduct ) {
			colorSettings.push( color( 'saleColor', __( 'Sale badge and price', 'filtrova-filterable-post-show' ) ) );
		}

		var styles = el(
			blockEditor.InspectorControls,
			{ group: 'styles' },
			el(
				components.PanelBody,
				{ title: __( 'Card style', 'filtrova-filterable-post-show' ), initialOpen: true },
				el( Tiles, {
					choiceKey: 'card_style',
					value: a.cardStyle,
					options: CARD_STYLES,
					columns: 2,
					drawing: styleDrawing,
					onChange: function ( value ) {
						var radius = a.radius;
						choiceOptions( 'card_style', CARD_STYLES ).forEach( function ( item ) {
							if ( item.value === value ) {
								radius = item.radius;
							}
						} );
						setAttributes( { cardStyle: value, radius: radius } );
					},
				} )
			),
			el(
				blockEditor.PanelColorSettings,
				{
					title: __( 'Color', 'filtrova-filterable-post-show' ),
					initialOpen: true,
					colorSettings: colorSettings,
					__experimentalIsRenderedInSidebar: true,
				},
				el( 'p', { className: 'fpshow-control__help' }, __( 'Swatches come from your theme palette (theme.json), so the block matches the site.', 'filtrova-filterable-post-show' ) )
			),
			el(
				components.PanelBody,
				{ title: __( 'Shape', 'filtrova-filterable-post-show' ), initialOpen: true },
				el( components.RangeControl, {
					label: __( 'Corner radius (px)', 'filtrova-filterable-post-show' ),
					help: __( 'Applies to cards, images, pills and buttons.', 'filtrova-filterable-post-show' ),
					value: a.radius,
					min: 0,
					max: maxRadius,
					onChange: function ( value ) {
						setAttributes( { radius: value === undefined ? 18 : value } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			),
			moreStyling ? el(
				components.PanelBody,
				{ title: __( 'More styling', 'filtrova-filterable-post-show' ), initialOpen: true },
				moreStyling
			) : null
		);

		return el(
			Fragment,
			{},
			el( blockEditor.InspectorControls, {}, contentPanel, layoutPanel, filtersPanel, cardPanel, paginationPanel, responsivePanel ),
			styles,
			el(
				'div',
				blockProps,
				el( ServerSideRender, {
					block: 'filtrova-filterable-post-show/grid',
					attributes: a,
					httpMethod: 'POST',
					skipBlockSupportAttributes: true,
				} )
			)
		);
	}

	// Two entries in the inserter. Each opens the setup screen.
	var variations = [
		{
			name: 'posts',
			title: __( 'Filtrova Posts', 'filtrova-filterable-post-show' ),
			description: __( 'A filterable grid of posts with search, category pills, sorting and pagination.', 'filtrova-filterable-post-show' ),
			icon: 'grid-view',
			isDefault: true,
			scope: [ 'inserter' ],
			attributes: { postType: 'post', setup: true },
			isActive: function ( attributes ) {
				return attributes.postType === 'post';
			},
		},
	];
	if ( productTypes.length ) {
		variations.push( {
			name: 'products',
			title: __( 'Filtrova Products', 'filtrova-filterable-post-show' ),
			description: __( 'A filterable product grid with prices, sale badges and cart buttons.', 'filtrova-filterable-post-show' ),
			icon: 'cart',
			scope: [ 'inserter' ],
			attributes: { postType: productTypes[ 0 ].value, columns: 4, perPage: 8, showExcerpt: false, setup: true },
			isActive: function ( attributes ) {
				var type = findType( attributes.postType );
				return !! ( type && type.isProduct );
			},
		} );
	}

	wp.blocks.registerBlockType( 'filtrova-filterable-post-show/grid', {
		edit: Edit,
		save: function () {
			return null;
		},
		variations: variations,
	} );
} )( window.wp );
