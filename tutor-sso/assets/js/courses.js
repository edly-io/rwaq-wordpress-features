/* global jQuery, tutorSsoCourses */
/**
 * Courses catalog: page-number pagination + AJAX search, sort and sidebar filters.
 *
 * Each `.rwaq-courses` block is self-contained; per-instance config lives in
 * data-* attributes, shared config (ajaxurl / nonce / i18n) in tutorSsoCourses.
 *
 * Filters: one sidebar group per data-filter (organizations, categories), each a
 * set of multi-select checkboxes matching the programs catalog. Groups are read
 * generically from the DOM, so adding a group in PHP needs no change here. The
 * organization group adds an in-group search box that narrows its (fixed-height,
 * scrolling) list client-side; the category group caps its list with a
 * "show more" link. Any change re-queries page 1 via AJAX immediately; active
 * selections render as removable chips and "clear all" resets them. Catalog
 * search and sort apply instantly too. The pagination bar is rendered in PHP
 * (courses_render_pagination()) and replaced from each AJAX response.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.tutorSsoCourses || {};
	var i18n = cfg.i18n || {};
	var icons = cfg.icons || {};

	// Remove ("×") icon used on active-filter chips. Sourced from courses_icon()
	// in PHP (see courses_enqueue_assets) and localized onto tutorSsoCourses.
	var CHIP_X_SVG = icons.removeChip || '';

	$( '.rwaq-courses' ).each( function () {
		initCatalog( $( this ) );
	} );

	function initCatalog( $root ) {
		var $grid = $root.find( '.rwaq-courses__grid' ).first();
		var $overlay = $root.find( '.rwaq-courses__overlay' ).first();
		var $status = $root.find( '.rwaq-courses__status' ).first();
		var $pagination = $root.find( '.rwaq-courses__pagination-wrap' ).first();
		var $search = $root.find( '.rwaq-courses__search-input' ).first();
		var $resultCount = $root.find( '[data-result-count]' ).first();
		var $chips = $root.find( '.rwaq-courses__chips' ).first();

		// Sort (custom dropdown backed by a hidden native <select>).
		var $sort = $root.find( '.rwaq-courses__sort-select' ).first();
		var $sortWrap = $root.find( '.rwaq-courses__sort' ).first();
		var $sortTrigger = $root.find( '.rwaq-courses__sort-trigger' ).first();
		var $sortValue = $root.find( '.rwaq-courses__sort-value' ).first();
		var $sortMenu = $root.find( '.rwaq-courses__sort-menu' ).first();

		// The filter groups the sidebar rendered, in DOM order — each group's
		// data-filter is the request param its values are sent as.
		var groupKeys = $root
			.find( '.rwaq-courses__filter-group' )
			.map( function () {
				return String( $( this ).data( 'filter' ) || '' );
			} )
			.get()
			.filter( function ( key ) {
				return '' !== key;
			} );

		var state = {
			page: parseInt( $root.data( 'page' ), 10 ) || 1, // Page shown in the grid.
			perPage: parseInt( $root.data( 'per-page' ), 10 ) || 8,
			search: '',
			ordering: serverSort( $sort, String( $root.data( 'default-sort' ) || '' ) ),
			filters: emptyFilters(),
			loading: false
		};

		// ── Filter helpers ───────────────────────────────────────────────────────
		function emptyFilters() {
			var f = {};
			groupKeys.forEach( function ( key ) {
				f[ key ] = [];
			} );
			return f;
		}

		function groupInputs( group ) {
			return $root.find(
				'.rwaq-courses__filter-group[data-filter="' + group + '"] .rwaq-courses__filter-input'
			);
		}

		function readFilters() {
			var f = emptyFilters();
			$root.find( '.rwaq-courses__filter-group' ).each( function () {
				var group = String( $( this ).data( 'filter' ) || '' );
				$( this ).find( '.rwaq-courses__filter-input:checked' ).each( function () {
					if ( f[ group ] ) {
						f[ group ].push( $( this ).val() );
					}
				} );
			} );
			return f;
		}

		function labelFor( group, value ) {
			var label = value;
			groupInputs( group ).each( function () {
				if ( String( $( this ).val() ) === String( value ) ) {
					var text = $( this ).siblings( '.rwaq-courses__filter-label' ).text();
					if ( text ) {
						label = $.trim( text );
					}
				}
			} );
			return label;
		}

		function renderChips() {
			$chips.empty();

			groupKeys.forEach( function ( group ) {
				( state.filters[ group ] || [] ).forEach( function ( value ) {
					var label = labelFor( group, value );
					var $chip = $( '<button type="button" class="rwaq-courses__chip"></button>' )
						.attr( 'data-group', group )
						.attr( 'data-value', value )
						.attr( 'aria-label', ( i18n.removeFilter || 'Remove' ) + ': ' + label );
					$( '<span></span>' ).text( label ).appendTo( $chip );
					$( '<span class="rwaq-courses__chip-x" aria-hidden="true"></span>' ).html( CHIP_X_SVG ).appendTo( $chip );
					$chips.append( $chip );
				} );
			} );

			if ( $chips.children().length ) {
				$( '<button type="button" class="rwaq-courses__clear rwaq-courses__chips-clear"></button>' )
					.text( i18n.clearAll || '' )
					.appendTo( $chips );
			}
		}

		// Update the filtered "found N" line. The header badge stays at the
		// unfiltered catalog total (rendered server-side).
		function updateCounts( count ) {
			if ( typeof count === 'undefined' || count === null ) {
				return;
			}
			if ( $resultCount.length && i18n.countLabel ) {
				$resultCount.text( i18n.countLabel.replace( '%s', count ) );
			}
		}

		function applyFilters() {
			state.filters = readFilters();
			renderChips();
			load( 1 );
		}

		// ── Fetch one page and replace the grid and the pagination bar with it.
		//    Search / sort / filter changes load page 1; the page buttons load
		//    their own page and scroll back up to the results. ──
		function load( page, scrollUp ) {
			if ( state.loading ) {
				return;
			}

			state.loading = true;
			$grid.attr( 'aria-busy', 'true' );
			$overlay.prop( 'hidden', false );
			$status.text( '' );

			var nextPage = Math.max( 1, parseInt( page, 10 ) || 1 );

			var data = {
				action: 'tutor_sso_load_courses',
				nonce: cfg.nonce,
				page: nextPage,
				per_page: state.perPage,
				search: state.search,
				ordering: state.ordering
			};

			// One param per filter group (org=…&category=…); jQuery drops the
			// empty arrays, so unselected groups are simply not sent.
			groupKeys.forEach( function ( group ) {
				data[ group ] = state.filters[ group ] || [];
			} );

			$.ajax( {
				url: cfg.ajaxurl,
				type: 'GET',
				dataType: 'json',
				data: data
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						$status.text( errorText( response ) );
						return;
					}

					var data = response.data || {};

					$grid.html( data.html || '' );
					$pagination.html( data.pagination || '' );

					state.page = data.page || nextPage;
					updateCounts( data.count );

					$status.text( data.html ? '' : ( i18n.noResults || '' ) );

					if ( scrollUp ) {
						scrollToResults();
					}
				} )
				.fail( function ( jqXHR ) {
					$status.text( errorText( jqXHR.responseJSON ) );
				} )
				.always( function () {
					state.loading = false;
					$grid.attr( 'aria-busy', 'false' );
					$overlay.prop( 'hidden', true );
				} );
		}

		// Bring the top of the results back into view after changing page.
		function scrollToResults() {
			var $main = $root.find( '.rwaq-courses__main' ).first();
			var top = $main.length ? $main.offset().top - 24 : 0;

			if ( window.scrollY > top ) {
				window.scrollTo( { top: Math.max( 0, top ), behavior: 'smooth' } );
			}
		}

		// ── Pagination ──────────────────────────────────────────────────────────
		$pagination.on( 'click', 'button.rwaq-courses__page', function () {
			var page = parseInt( $( this ).data( 'page' ), 10 );

			if ( $( this ).prop( 'disabled' ) || ! page || page === state.page ) {
				return;
			}

			load( page, true );
		} );

		// ── Search (debounced) ───────────────────────────────────────────────────
		var searchTimer = null;
		$search.on( 'input', function () {
			var value = $.trim( $( this ).val() );
			window.clearTimeout( searchTimer );
			searchTimer = window.setTimeout( function () {
				if ( value === state.search ) {
					return;
				}
				state.search = value;
				load( 1 );
			}, 350 );
		} );

		// ── Sort (custom dropdown backed by the hidden native <select>) ───────────
		function renderSortUI() {
			var current = $sort.val();
			if ( $sortValue.length ) {
				$sortValue.text( $sort.find( 'option:selected' ).text() );
			}
			$sortMenu.find( '.rwaq-courses__sort-option' ).each( function () {
				$( this ).toggleClass( 'is-selected', String( $( this ).data( 'value' ) ) === String( current ) );
			} );
		}

		function closeSort() {
			$sortWrap.removeClass( 'is-open' );
			$sortTrigger.attr( 'aria-expanded', 'false' );
		}

		if ( $sortMenu.length && $sortTrigger.length ) {
			$sort.find( 'option' ).each( function () {
				$( '<div class="rwaq-courses__sort-option" role="option"></div>' )
					.attr( 'data-value', $( this ).val() )
					.text( $( this ).text() )
					.appendTo( $sortMenu );
			} );

			$sortTrigger.on( 'click', function ( e ) {
				e.stopPropagation();
				var open = $sortWrap.toggleClass( 'is-open' ).hasClass( 'is-open' );
				$sortTrigger.attr( 'aria-expanded', open ? 'true' : 'false' );
			} );

			$sortMenu.on( 'click', '.rwaq-courses__sort-option', function () {
				var value = String( $( this ).data( 'value' ) );
				if ( $sort.val() !== value ) {
					$sort.val( value ).trigger( 'change' );
				}
				closeSort();
			} );

			$( document ).on( 'click', function ( e ) {
				if ( ! $( e.target ).closest( $sortWrap ).length ) {
					closeSort();
				}
			} );
		}

		// The native select stays the single source of truth for the chosen sort.
		$sort.on( 'change', function () {
			state.ordering = $( this ).val();
			renderSortUI();
			load( 1 );
		} );

		renderSortUI();

		// ── Collapsible filter groups ────────────────────────────────────────────
		function toggleGroup( $title ) {
			var collapsed = $title
				.closest( '.rwaq-courses__filter-group' )
				.toggleClass( 'is-collapsed' )
				.hasClass( 'is-collapsed' );
			$title.attr( 'aria-expanded', collapsed ? 'false' : 'true' );
		}

		$root.on( 'click', '.rwaq-courses__filter-title', function () {
			toggleGroup( $( this ) );
		} );

		$root.on( 'keydown', '.rwaq-courses__filter-title', function ( e ) {
			if ( e.key === 'Enter' || e.key === ' ' || e.which === 13 || e.which === 32 ) {
				e.preventDefault();
				toggleGroup( $( this ) );
			}
		} );

		// ── Filters (checkboxes) ─────────────────────────────────────────────────
		$root.on( 'change', '.rwaq-courses__filter-input', function () {
			applyFilters();
		} );

		// ── Remove a single filter via its chip ──────────────────────────────────
		$chips.on( 'click', '.rwaq-courses__chip', function () {
			var group = $( this ).data( 'group' );
			var value = String( $( this ).data( 'value' ) );
			groupInputs( group ).each( function () {
				if ( String( $( this ).val() ) === value ) {
					$( this ).prop( 'checked', false );
				}
			} );
			applyFilters();
		} );

		// ── Clear all filters (sidebar head and the chips row) ───────────────────
		$root.on( 'click', '.rwaq-courses__clear', function () {
			$root.find( '.rwaq-courses__filter-input' ).prop( 'checked', false );
			applyFilters();
		} );

		// ── In-group search: narrow a group's option list by label. The whole
		//    list is rendered (it scrolls past a fixed height), so filtering is
		//    just a class toggle plus the group's "nothing matched" message.
		$root.on( 'input', '.rwaq-courses__filter-search-input', function () {
			var $group = $( this ).closest( '.rwaq-courses__filter-group' );
			var $empty = $group.find( '.rwaq-courses__filter-empty' );
			var query = $.trim( $( this ).val() ).toLowerCase();
			var matches = 0;

			$group.find( '.rwaq-courses__filter-option' ).each( function () {
				var label = String( $( this ).attr( 'data-label' ) || '' ).toLowerCase();
				var match = '' === query || label.indexOf( query ) !== -1;
				$( this ).toggleClass( 'is-filtered-out', ! match );
				if ( match ) {
					matches++;
				}
			} );

			$empty.prop( 'hidden', matches > 0 );
		} );

		// ── Back / forward navigation ───────────────────────────────────────────
		// Coming back to this page, the browser restores the ticked filters and
		// the chosen sort, but the grid is the server's unfiltered first page and
		// the state above starts empty. Re-read the controls and reload whenever
		// they no longer match what the grid shows. Run at start-up and again on
		// pageshow, since browsers restore form fields at different moments; from
		// the back/forward cache everything still matches, so nothing reloads.
		function syncFromControls() {
			var filters = readFilters();
			var ordering = $sort.length ? String( $sort.val() ) : state.ordering;
			var search = $search.length ? $.trim( $search.val() ) : state.search;

			if ( JSON.stringify( filters ) === JSON.stringify( state.filters ) && ordering === state.ordering && search === state.search ) {
				return;
			}

			state.filters = filters;
			state.ordering = ordering;
			state.search = search;
			renderChips();
			renderSortUI();
			load( 1 );
		}

		syncFromControls();
		$( window ).on( 'pageshow', syncFromControls );
	}

	// The sort the server rendered the grid with: the option marked selected in
	// the markup, not the browser-restored value.
	function serverSort( $sort, fallback ) {
		var $option = $sort.find( 'option' ).filter( function () {
			return this.defaultSelected;
		} ).first();

		if ( ! $option.length ) {
			$option = $sort.find( 'option' ).first();
		}

		return $option.length ? String( $option.val() ) : fallback;
	}

	function errorText( data ) {
		if ( data && data.data && data.data.message ) {
			return data.data.message;
		}
		return i18n.error || 'Something went wrong. Please try again.';
	}
} )( jQuery );
