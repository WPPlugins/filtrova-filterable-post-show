/**
 * Filtrova — front-end behavior.
 *
 * The first page is rendered by PHP and works without this script. The
 * script reveals the filter bar and pagination, then fetches later pages
 * from the plugin's REST endpoint, which returns markup escaped by PHP.
 *
 * Public API (for add-ons and themes):
 *   window.FPShow.instances          Array of instances.
 *   window.FPShow.init( container )  Initialize grids added later.
 *   element.fpshow.refresh()         Reload page 1 with the current filters.
 *   element.fpshow.setTerms( terms ) Check terms ({ taxonomy: [ ids ] }) in
 *                                    the dropdowns and pills, without loading.
 * Pagination: any button with data-page inside .fpshow__pagination loads that
 * page; with data-append the page is added below the current results.
 * Events (bubble from the .fpshow element):
 *   fpshow:init         detail: { instance }
 *   fpshow:beforefetch  detail: { instance, params } (URLSearchParams; add your own)
 *   fpshow:updated      detail: { instance, data, append }
 *   fpshow:filterui     detail: { instance, chips } (append your own chip <li>s)
 *   fpshow:clear        detail: { instance } ("Clear all": reset your own controls)
 */
( function () {
	'use strict';

	var settings = window.fpshowSettings || {};
	var i18n = settings.i18n || {};
	var maxTerms = settings.maxTerms || 20;
	var instances = [];
	var forEach = Array.prototype.forEach;

	function parseConfig( raw ) {
		try {
			var parsed = JSON.parse( raw || '{}' );
			return parsed && typeof parsed === 'object' ? parsed : {};
		} catch ( e ) {
			return {};
		}
	}

	function fragment( html ) {
		var template = document.createElement( 'template' );
		template.innerHTML = typeof html === 'string' ? html : '';
		return template.content;
	}

	function replaceContent( node, html ) {
		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}
		node.appendChild( fragment( html ) );
	}

	// Keep an open dropdown panel inside the grid and the window, so a
	// dropdown near the right edge of a phone screen is not cut off.
	function fitPanel( details ) {
		var panel = details.querySelector( '.fpshow__filter-panel' );
		var root = details.closest( '.fpshow' );
		if ( ! panel || ! root ) {
			return;
		}
		panel.style.transform = '';
		var box = panel.getBoundingClientRect();
		var bounds = root.getBoundingClientRect();
		var left = Math.max( bounds.left, 0 );
		var right = Math.min( bounds.right, document.documentElement.clientWidth );
		var shift = 0;
		if ( box.right > right ) {
			shift = right - box.right;
		}
		if ( box.left + shift < left ) {
			shift = left - box.left;
		}
		if ( shift ) {
			panel.style.transform = 'translateX(' + Math.round( shift ) + 'px)';
		}
	}

	function Grid( root ) {
		this.root = root;
		this.config = parseConfig( root.getAttribute( 'data-fpshow' ) );
		this.form = root.querySelector( '.fpshow__bar' );
		this.search = root.querySelector( '.fpshow__search-input' );
		this.sort = root.querySelector( '.fpshow__sort-select' );
		this.count = root.querySelector( '.fpshow__count' );
		this.summary = this.count ? this.count.textContent : '';
		this.message = root.querySelector( '.fpshow__message' );
		this.results = root.querySelector( '.fpshow__results' );
		this.pagination = root.querySelector( '.fpshow__pagination' );
		this.active = root.querySelector( '.fpshow__active' );
		this.chips = root.querySelector( '.fpshow__chips' );
		this.pageInfo = root.querySelector( '.fpshow__page-info' );
		this.pills = Array.prototype.slice.call( root.querySelectorAll( '.fpshow__pills' ) );
		this.filters = Array.prototype.slice.call( root.querySelectorAll( '.fpshow__filter' ) );
		this.state = { terms: {}, search: '', sort: '', page: 1 };
		this.controller = null;
		this.timer = 0;
		this.requestId = 0;

		root.fpshow = this;

		// Without the endpoint the static first page simply stays as it is.
		if ( ! settings.restUrl || ! this.results ) {
			return;
		}

		this.bind();
		if ( this.form ) {
			this.form.hidden = false;
		}
		if ( this.pagination ) {
			this.pagination.hidden = false;
		}
		root.classList.add( 'is-ready' );

		instances.push( this );
		this.emit( 'fpshow:init', { instance: this } );
	}

	Grid.prototype.emit = function ( name, detail ) {
		var event;
		if ( typeof window.CustomEvent === 'function' ) {
			event = new window.CustomEvent( name, { bubbles: true, detail: detail } );
		} else {
			event = document.createEvent( 'CustomEvent' );
			event.initCustomEvent( name, true, false, detail );
		}
		this.root.dispatchEvent( event );
	};

	Grid.prototype.bind = function () {
		var self = this;

		if ( this.form ) {
			this.form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				self.applySearch();
			} );

			this.form.addEventListener( 'change', function ( event ) {
				var target = event.target;
				if ( target.matches( 'input[type="checkbox"][data-taxonomy]' ) ) {
					var taxonomy = target.getAttribute( 'data-taxonomy' );
					var selected = self.state.terms[ taxonomy ] || [];
					if ( target.checked && selected.length >= maxTerms ) {
						target.checked = false;
						if ( self.message ) {
							self.message.textContent = i18n.termLimit || '';
						}
						return;
					}
					self.readTerms();
					self.updateFilterUi();
					self.refresh();
				} else if ( target === self.sort ) {
					self.state.sort = self.sort.value;
					self.refresh();
				}
			} );
		}

		if ( this.search ) {
			this.search.addEventListener( 'input', function () {
				window.clearTimeout( self.timer );
				self.timer = window.setTimeout( function () {
					self.applySearch();
				}, 350 );
			} );
		}

		if ( this.chips ) {
			this.chips.addEventListener( 'click', function ( event ) {
				var chip = event.target.closest( '.fpshow__chip' );
				if ( ! chip ) {
					return;
				}
				var box = self.findCheckbox( chip.getAttribute( 'data-taxonomy' ), chip.getAttribute( 'data-term' ) );
				if ( box ) {
					box.checked = false;
				}
				self.readTerms();
				self.updateFilterUi();
				self.refresh();
				// The chip is gone; keep focus inside the filter area.
				var next = self.chips.querySelector( '.fpshow__chip' );
				( next || self.search || self.results ).focus();
			} );
		}

		// Category pills: one pressed at a time; "All" has an empty data-term.
		this.pills.forEach( function ( group ) {
			group.addEventListener( 'click', function ( event ) {
				var pill = event.target.closest( '.fpshow__pill' );
				if ( ! pill || pill.getAttribute( 'aria-pressed' ) === 'true' ) {
					return;
				}
				forEach.call( group.querySelectorAll( '.fpshow__pill' ), function ( other ) {
					other.setAttribute( 'aria-pressed', other === pill ? 'true' : 'false' );
				} );
				self.readTerms();
				self.updateFilterUi();
				self.refresh();
			} );
		} );

		var clear = this.root.querySelector( '.fpshow__clear' );
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				self.clear();
			} );
		}

		if ( this.pagination ) {
			this.pagination.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-page]' );
				if ( ! button ) {
					return;
				}
				var page = parseInt( button.getAttribute( 'data-page' ), 10 );
				if ( page > 0 && ! button.disabled ) {
					self.state.page = page;
					self.load( { append: button.hasAttribute( 'data-append' ), focus: true } );
				}
			} );
		}

		// Filter dropdowns: one open at a time, closed by Escape or an outside click.
		this.filters.forEach( function ( details ) {
			details.addEventListener( 'toggle', function () {
				if ( details.open ) {
					self.filters.forEach( function ( other ) {
						if ( other !== details ) {
							other.open = false;
						}
					} );
					fitPanel( details );
				}
			} );
			details.addEventListener( 'keydown', function ( event ) {
				if ( event.key === 'Escape' && details.open ) {
					details.open = false;
					details.querySelector( 'summary' ).focus();
				}
			} );
		} );

		if ( this.filters.length ) {
			document.addEventListener( 'click', function ( event ) {
				self.filters.forEach( function ( details ) {
					if ( details.open && ! details.contains( event.target ) ) {
						details.open = false;
					}
				} );
			} );
		}
	};

	Grid.prototype.applySearch = function () {
		window.clearTimeout( this.timer );
		var value = this.search ? this.search.value.trim() : '';
		if ( value === this.state.search ) {
			return;
		}
		this.state.search = value;
		this.refresh();
	};

	Grid.prototype.findCheckbox = function ( taxonomy, term ) {
		var match = null;
		forEach.call( this.root.querySelectorAll( 'input[type="checkbox"][data-taxonomy]' ), function ( box ) {
			if ( box.getAttribute( 'data-taxonomy' ) === taxonomy && box.value === term ) {
				match = box;
			}
		} );
		return match;
	};

	Grid.prototype.readTerms = function () {
		var terms = Object.create( null );
		forEach.call( this.root.querySelectorAll( 'input[type="checkbox"][data-taxonomy]:checked' ), function ( box ) {
			var taxonomy = box.getAttribute( 'data-taxonomy' );
			var selected = terms[ taxonomy ] = terms[ taxonomy ] || [];
			if ( selected.indexOf( box.value ) !== -1 ) {
				return;
			}
			if ( selected.length >= maxTerms ) {
				box.checked = false;
				return;
			}
			selected.push( box.value );
		} );
		this.pills.forEach( function ( group ) {
			var pressed = group.querySelector( '.fpshow__pill[aria-pressed="true"]' );
			var term = pressed ? pressed.getAttribute( 'data-term' ) : '';
			if ( term ) {
				terms[ group.getAttribute( 'data-taxonomy' ) ] = [ term ];
			}
		} );
		this.state.terms = terms;
	};

	/**
	 * Check the given terms in the dropdowns and pills, then update the
	 * chips. Does not load results: call refresh() afterwards.
	 *
	 * @param {Object} terms Term IDs keyed by taxonomy.
	 */
	Grid.prototype.setTerms = function ( terms ) {
		var wanted = terms && typeof terms === 'object' ? terms : {};
		function has( taxonomy, id ) {
			return Array.isArray( wanted[ taxonomy ] ) && wanted[ taxonomy ].map( String ).indexOf( String( id ) ) !== -1;
		}
		forEach.call( this.root.querySelectorAll( 'input[type="checkbox"][data-taxonomy]' ), function ( box ) {
			box.checked = has( box.getAttribute( 'data-taxonomy' ), box.value );
		} );
		this.pills.forEach( function ( group ) {
			var taxonomy = group.getAttribute( 'data-taxonomy' );
			var all = group.querySelector( '.fpshow__pill[data-term=""]' );
			var match = null;
			forEach.call( group.querySelectorAll( '.fpshow__pill' ), function ( pill ) {
				var term = pill.getAttribute( 'data-term' );
				if ( term && ! match && has( taxonomy, term ) ) {
					match = pill;
				}
			} );
			forEach.call( group.querySelectorAll( '.fpshow__pill' ), function ( pill ) {
				pill.setAttribute( 'aria-pressed', pill === ( match || all ) ? 'true' : 'false' );
			} );
		} );
		this.readTerms();
		this.updateFilterUi();
	};

	/**
	 * Update the per-dropdown counters and the active filter chips. Labels are
	 * copied with textContent, never as HTML.
	 */
	Grid.prototype.updateFilterUi = function () {
		var self = this;

		this.filters.forEach( function ( details ) {
			var checked = details.querySelectorAll( 'input[type="checkbox"]:checked' ).length;
			var badge = details.querySelector( '.fpshow__filter-count' );
			if ( badge ) {
				badge.textContent = checked ? String( checked ) : '';
				badge.hidden = ! checked;
			}
		} );

		if ( ! this.chips || ! this.active ) {
			return;
		}

		while ( this.chips.firstChild ) {
			this.chips.removeChild( this.chips.firstChild );
		}

		forEach.call( this.root.querySelectorAll( 'input[type="checkbox"][data-taxonomy]:checked' ), function ( box ) {
			var labelNode = box.parentNode.querySelector( '.fpshow__option-label' );
			var label = labelNode ? labelNode.textContent : box.value;
			var item = document.createElement( 'li' );
			var chip = document.createElement( 'button' );
			var icon = document.createElement( 'span' );

			chip.type = 'button';
			chip.className = 'fpshow__chip';
			chip.setAttribute( 'data-taxonomy', box.getAttribute( 'data-taxonomy' ) );
			chip.setAttribute( 'data-term', box.value );
			chip.setAttribute( 'aria-label', ( i18n.removeFilter || '%s' ).replace( '%s', label ) );
			chip.appendChild( document.createTextNode( label ) );
			icon.setAttribute( 'aria-hidden', 'true' );
			icon.className = 'fpshow__chip-icon';
			icon.textContent = '×';
			chip.appendChild( icon );
			item.appendChild( chip );
			self.chips.appendChild( item );
		} );

		// Add-ons append chips for their own filters here.
		this.emit( 'fpshow:filterui', { instance: this, chips: this.chips } );

		this.active.hidden = this.chips.children.length === 0;
	};

	Grid.prototype.clear = function () {
		forEach.call( this.root.querySelectorAll( 'input[type="checkbox"][data-taxonomy]:checked' ), function ( box ) {
			box.checked = false;
		} );
		this.pills.forEach( function ( group ) {
			forEach.call( group.querySelectorAll( '.fpshow__pill' ), function ( pill ) {
				pill.setAttribute( 'aria-pressed', pill.getAttribute( 'data-term' ) ? 'false' : 'true' );
			} );
		} );
		if ( this.search ) {
			this.search.value = '';
		}
		this.state.terms = {};
		this.state.search = '';
		this.emit( 'fpshow:clear', { instance: this } );
		this.updateFilterUi();
		this.refresh();
		( this.search || this.results ).focus();
	};

	/** Reload page 1 with the current filters. */
	Grid.prototype.refresh = function () {
		this.state.page = 1;
		this.load( {} );
	};

	Grid.prototype.buildUrl = function () {
		var self = this;
		var url = new window.URL( settings.restUrl, window.location.href );
		var params = url.searchParams;

		params.set( 'config', JSON.stringify( this.config ) );
		params.set( 'page', String( this.state.page ) );
		if ( this.state.search ) {
			params.set( 'search', this.state.search );
		}
		if ( this.state.sort ) {
			params.set( 'sort', this.state.sort );
		}
		Object.keys( this.state.terms ).forEach( function ( taxonomy ) {
			self.state.terms[ taxonomy ].forEach( function ( id ) {
				params.append( 'terms[' + taxonomy + '][]', id );
			} );
		} );

		this.emit( 'fpshow:beforefetch', { instance: this, params: params } );
		return url.toString();
	};

	Grid.prototype.setBusy = function ( busy ) {
		this.root.classList.toggle( 'is-loading', busy );
		this.results.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		if ( busy && this.count && i18n.loading ) {
			this.count.textContent = i18n.loading;
		}
	};

	Grid.prototype.load = function ( options ) {
		var self = this;
		var opts = options || {};
		var id = ++this.requestId;

		if ( this.controller ) {
			this.controller.abort();
		}
		this.controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;

		if ( this.message ) {
			this.message.textContent = '';
		}
		this.setBusy( true );

		window.fetch( this.buildUrl(), {
			headers: { Accept: 'application/json' },
			signal: this.controller ? this.controller.signal : undefined,
		} )
			.then( function ( response ) {
				return response.json().then( function ( json ) {
					if ( ! response.ok ) {
						throw new Error( ( json && json.message ) || String( response.status ) );
					}
					return json;
				} );
			} )
			.then( function ( data ) {
				if ( id !== self.requestId ) {
					return;
				}
				self.setBusy( false );
				self.render( data, opts );
			} )
			.catch( function ( error ) {
				if ( id !== self.requestId || ( error && error.name === 'AbortError' ) ) {
					return;
				}
				self.setBusy( false );
				if ( self.count ) {
					self.count.textContent = self.summary;
				}
				if ( self.message ) {
					self.message.textContent = i18n.error || '';
				}
			} );
	};

	Grid.prototype.render = function ( data, opts ) {
		var page = parseInt( data.page, 10 ) || this.state.page;
		var append = !! opts.append && page === this.state.page;
		var firstNew = null;
		this.state.page = page;

		if ( append ) {
			var grid = this.results.querySelector( '.fpshow__grid' );
			var incoming = fragment( data.html ).querySelector( '.fpshow__grid' );
			if ( grid && incoming ) {
				firstNew = incoming.firstElementChild;
				while ( incoming.firstChild ) {
					grid.appendChild( incoming.firstChild );
				}
			}
		} else {
			replaceContent( this.results, data.html );
		}

		if ( this.pagination ) {
			replaceContent( this.pagination, data.pagination );
		}
		if ( this.count ) {
			this.summary = data.summary || '';
			this.count.textContent = this.summary;
		}
		if ( this.pageInfo ) {
			var pages = parseInt( data.pages, 10 ) || 0;
			this.pageInfo.hidden = pages < 2;
			this.pageInfo.textContent = data.pageInfo || ( i18n.pageOf || '%1$s / %2$s' )
				.replace( '%1$s', String( page ) )
				.replace( '%2$s', String( pages ) );
		}

		if ( opts.focus ) {
			// The clicked page button was replaced, so move focus to the new content.
			var link = firstNew ? firstNew.querySelector( '.fpshow-card__title a' ) : null;
			if ( link ) {
				link.focus();
			} else if ( ! append ) {
				this.results.focus( { preventScroll: true } );
				// "Scroll to top on change": bring the grid back into view.
				if ( this.config.scroll_top !== false && this.root.getBoundingClientRect().top < 0 ) {
					this.root.scrollIntoView( { block: 'start' } );
				}
			}
		}

		this.emit( 'fpshow:updated', { instance: this, data: data, append: append } );
	};

	function init( container ) {
		var scope = container || document;
		forEach.call( scope.querySelectorAll( '.fpshow[data-fpshow]' ), function ( root ) {
			if ( ! root.fpshow && ! root.classList.contains( 'is-preview' ) ) {
				new Grid( root ); // eslint-disable-line no-new
			}
		} );
	}

	window.FPShow = {
		instances: instances,
		init: init,
		Grid: Grid,
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
} )();
