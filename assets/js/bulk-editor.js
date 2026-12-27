/**
 * PressWOW Bulk Edit - Auto-save JavaScript.
 *
 * Handles inline field editing with AJAX saves via the WP REST API.
 * Visual feedback: green flash on success, red flash on error.
 *
 * @param {(...args: unknown[]) => unknown} $ jQuery.
 */

/* global jQuery */

( function ( $ ) {
	'use strict';

	const settings = window.pwbulkSettings || {};
	const inFlight = {};
	let filtersXhr = null;

	/**
	 * Fire an in-flight-tracked AJAX save with cell feedback.
	 *
	 * @param {string}                          requestKey Unique key for abort tracking (postId_fieldKey).
	 * @param {Object}                          payload    Request body (will be JSON-stringified).
	 * @param {jQuery}                          $cell      The <td> that receives success/error classes.
	 * @param {(...args: unknown[]) => unknown} onSuccess  Called on successful save.
	 */
	function saveRequest( requestKey, payload, $cell, onSuccess ) {
		if ( inFlight[ requestKey ] ) {
			inFlight[ requestKey ].abort();
		}

		$cell.removeClass( 'pwbulk-field--success pwbulk-field--error' );

		inFlight[ requestKey ] = $.ajax( {
			url: settings.restUrl + 'update',
			method: 'POST',
			headers: {
				'X-WP-Nonce': settings.nonce,
			},
			data: JSON.stringify( payload ),
			contentType: 'application/json',
			success() {
				onSuccess();
				$cell.addClass( 'pwbulk-field--success' );
				setTimeout( function () {
					$cell.removeClass( 'pwbulk-field--success' );
				}, 1500 );
			},
			error( xhr, status ) {
				if ( 'abort' === status ) {
					return;
				}
				$cell.addClass( 'pwbulk-field--error' );
				setTimeout( function () {
					$cell.removeClass( 'pwbulk-field--error' );
				}, 3000 );
			},
			complete() {
				delete inFlight[ requestKey ];
			},
		} );
	}

	/**
	 * Save a standard field (text, textarea, select, date, etc.).
	 *
	 * @param {HTMLElement} el The form element.
	 */
	function saveField( el ) {
		const $el = $( el );
		let value = $el.val();

		// Strip linebreaks from single-line textareas before saving.
		if ( $el.hasClass( 'pwbulk-field--singleline' ) ) {
			value = value
				.replace( /[\r\n]+/g, ' ' )
				.replace( /\s{2,}/g, ' ' )
				.trim();
			if ( value !== $el.val() ) {
				$el.val( value );
				autoResize( el );
				updateCharacterRecommendation( el );
			}
		}

		// For checkboxes, get checked state.
		if ( 'checkbox' === $el.attr( 'type' ) ) {
			value = $el.is( ':checked' ) ? '1' : '0';
		}

		// Skip if value hasn't changed.
		if ( $el.data( 'pwbulk-original' ) === value ) {
			return;
		}

		const postId = $el.data( 'post-id' );
		const fieldKey = $el.data( 'field-key' );
		const fieldType = $el.data( 'field-type' );
		const $cell = $el.closest( 'td' );

		saveRequest(
			postId + '_' + fieldKey,
			{
				post_id: postId,
				field_key: fieldKey,
				field_type: fieldType,
				value,
			},
			$cell,
			function () {
				$el.data( 'pwbulk-original', value );
			}
		);
	}

	/**
	 * Save a hierarchical taxonomy field (checkbox dropdown).
	 *
	 * @param {HTMLElement} checkbox The changed checkbox element.
	 */
	function saveTaxonomyField( checkbox ) {
		const $dropdown = $( checkbox ).closest( '.pwbulk-taxonomy-dropdown' );

		// Collect checked term IDs and names in a single pass.
		const termIds = [];
		const names = [];
		$dropdown.find( 'input:checked' ).each( function () {
			termIds.push( parseInt( $( this ).val(), 10 ) );
			names.push( $( this ).closest( 'label' ).text().trim() );
		} );

		// Update the trigger label.
		$dropdown
			.find( '.pwbulk-taxonomy-dropdown__label' )
			.text( names.length > 0 ? names.join( ', ' ) : '\u2014' );

		// Skip if value hasn't changed from original (undefined original means first interaction — allow save).
		const original = $dropdown.data( 'pwbulk-original' );
		if (
			original &&
			termIds.length === original.length &&
			termIds.every( function ( id, i ) {
				return id === original[ i ];
			} )
		) {
			return;
		}

		const postId = $dropdown.data( 'post-id' );
		const fieldKey = $dropdown.data( 'field-key' );
		const $cell = $dropdown.closest( 'td' );

		saveRequest(
			postId + '_' + fieldKey,
			{
				post_id: postId,
				field_key: fieldKey,
				field_type: 'taxonomy',
				value: termIds,
			},
			$cell,
			function () {
				$dropdown.data( 'pwbulk-original', termIds.slice() );
			}
		);
	}

	function arrayEquals( left, right ) {
		const a = Array.isArray( left ) ? left.slice() : [];
		const b = Array.isArray( right ) ? right.slice() : [];

		if ( a.length !== b.length ) {
			return false;
		}

		return a.every( function ( value, index ) {
			return value === b[ index ];
		} );
	}

	function uniqueStringArray( values ) {
		const result = [];
		const seen = {};

		( Array.isArray( values ) ? values : [] ).forEach( function ( value ) {
			const normalized = String( value || '' );

			if ( ! normalized.length || seen[ normalized ] ) {
				return;
			}

			seen[ normalized ] = true;
			result.push( normalized );
		} );

		return result;
	}

	function getMultiSelectCheckedValues( $dropdown ) {
		const values = [];

		$dropdown
			.find( '.pwbulk-multi-select__item input:checked' )
			.each( function () {
				values.push( String( $( this ).val() ) );
			} );

		return uniqueStringArray( values );
	}

	function getMultiSelectCurrentValues( $dropdown ) {
		const current = $dropdown.data( 'pwbulk-current-values' );
		return Array.isArray( current ) ? current.slice() : [];
	}

	function setMultiSelectCheckedValues( $dropdown, values ) {
		const selected = uniqueStringArray( values );

		$dropdown.find( '.pwbulk-multi-select__item input' ).each( function () {
			$( this ).prop(
				'checked',
				selected.indexOf( String( $( this ).val() ) ) !== -1
			);
		} );
	}

	function updateMultiSelectTrigger( $dropdown ) {
		const current = getMultiSelectCurrentValues( $dropdown );
		const labelMap = {};
		const emptyLabel = $dropdown.data( 'empty-label' ) || '\u2014';

		$dropdown.find( '.pwbulk-multi-select__item input' ).each( function () {
			labelMap[ String( $( this ).val() ) ] = $( this )
				.closest( 'label' )
				.text()
				.trim();
		} );

		const label = current.length
			? current
					.map( function ( value ) {
						return labelMap[ value ] || value;
					} )
					.join( ', ' )
			: emptyLabel;

		$dropdown.find( '.pwbulk-multi-select__label' ).text( label );
		$dropdown
			.find( '.pwbulk-multi-select__trigger' )
			.attr( 'title', label );
	}

	function updateMultiSelectAvailability( $dropdown ) {
		const operation = String(
			$dropdown.find( '.pwbulk-multi-select__operation' ).val() || 'set'
		);
		const current = getMultiSelectCurrentValues( $dropdown );

		$dropdown.find( '.pwbulk-multi-select__item input' ).each( function () {
			const $input = $( this );
			const value = String( $input.val() );
			let disabled = false;

			if ( 'add' === operation ) {
				disabled = current.indexOf( value ) !== -1;
			} else if ( 'remove' === operation ) {
				disabled = current.indexOf( value ) === -1;
			}

			if ( disabled ) {
				$input.prop( 'checked', false );
			}

			$input.prop( 'disabled', disabled );
		} );
	}

	function resetMultiSelectSelection( $dropdown ) {
		const operation = String(
			$dropdown.find( '.pwbulk-multi-select__operation' ).val() || 'set'
		);
		const current = getMultiSelectCurrentValues( $dropdown );

		if ( 'set' === operation ) {
			setMultiSelectCheckedValues( $dropdown, current );
			$dropdown.data( 'pwbulk-original', current.slice() );
		} else {
			setMultiSelectCheckedValues( $dropdown, [] );
			$dropdown.data( 'pwbulk-original', [] );
		}

		updateMultiSelectAvailability( $dropdown );
	}

	function saveMultiSelectField( checkbox ) {
		const $dropdown = $( checkbox ).closest( '.pwbulk-multi-select' );
		const selected = getMultiSelectCheckedValues( $dropdown );
		const original = Array.isArray( $dropdown.data( 'pwbulk-original' ) )
			? $dropdown.data( 'pwbulk-original' ).slice()
			: [];

		if ( arrayEquals( original, selected ) ) {
			return;
		}

		const operation = String(
			$dropdown.find( '.pwbulk-multi-select__operation' ).val() || 'set'
		);

		if ( 'set' !== operation && 0 === selected.length ) {
			return;
		}

		const postId = $dropdown.data( 'post-id' );
		const fieldKey = $dropdown.data( 'field-key' );
		const $cell = $dropdown.closest( 'td' );
		const current = getMultiSelectCurrentValues( $dropdown );

		saveRequest(
			postId + '_' + fieldKey,
			{
				post_id: postId,
				field_key: fieldKey,
				field_type: 'meta',
				value: selected,
				operation,
			},
			$cell,
			function () {
				let nextCurrent = current.slice();

				if ( 'set' === operation ) {
					nextCurrent = selected.slice();
				} else if ( 'add' === operation ) {
					nextCurrent = uniqueStringArray(
						nextCurrent.concat( selected )
					);
				} else {
					nextCurrent = nextCurrent.filter( function ( value ) {
						return selected.indexOf( value ) === -1;
					} );
				}

				$dropdown.data( 'pwbulk-current-values', nextCurrent );
				updateMultiSelectTrigger( $dropdown );
				resetMultiSelectSelection( $dropdown );
			}
		);
	}

	// -----------------------------------------------
	// Auto-Resize Textareas
	// -----------------------------------------------

	/**
	 * Auto-resize a textarea to fit its content.
	 *
	 * @param {HTMLTextAreaElement} el The textarea element.
	 */
	function autoResize( el ) {
		el.style.height = 'auto';
		el.style.height = el.scrollHeight + 'px';
	}

	function parseCharacterRecommendations( el ) {
		const $el = $( el );
		const cached = $el.data( 'pwbulk-character-recommendations' );
		let parsed;

		if ( cached ) {
			return cached;
		}

		const rawData = $el.attr( 'data-character-recommendations' );

		if ( ! rawData ) {
			return null;
		}

		try {
			parsed = JSON.parse( rawData );
		} catch {
			return null;
		}

		$el.data( 'pwbulk-character-recommendations', parsed );

		return parsed;
	}

	function matchesCharacterRecommendationRule( count, rule ) {
		if ( ! rule || ! rule.operator ) {
			return false;
		}

		switch ( rule.operator ) {
			case 'lt':
				return count < rule.value;
			case 'lte':
				return count <= rule.value;
			case 'gt':
				return count > rule.value;
			case 'gte':
				return count >= rule.value;
			case 'eq':
				return count === rule.value;
			case 'between':
				return count >= rule.min && count <= rule.max;
			default:
				return false;
		}
	}

	function getCharacterRecommendationBucket( recommendations, count ) {
		const buckets =
			recommendations && recommendations.buckets
				? recommendations.buckets
				: {};
		const bucketNames = Object.keys( buckets );
		let i;
		let j;
		let rules;

		for ( i = 0; i < bucketNames.length; i++ ) {
			rules = Array.isArray( buckets[ bucketNames[ i ] ] )
				? buckets[ bucketNames[ i ] ]
				: [];

			for ( j = 0; j < rules.length; j++ ) {
				if ( matchesCharacterRecommendationRule( count, rules[ j ] ) ) {
					return bucketNames[ i ];
				}
			}
		}

		return '';
	}

	function updateCharacterRecommendation( el ) {
		const $el = $( el );
		const recommendations = parseCharacterRecommendations( el );
		const $counter = $el
			.siblings( '.pwbulk-field__extras' )
			.find( '.pwbulk-character-recommendation' )
			.first();
		if ( ! recommendations || ! $counter.length ) {
			return;
		}

		const value = String( $el.val() || '' );
		const count = value.length;
		const bucket = getCharacterRecommendationBucket(
			recommendations,
			count
		);

		$counter
			.removeClass(
				'pwbulk-character-recommendation--red pwbulk-character-recommendation--yellow pwbulk-character-recommendation--green'
			)
			.find( '.pwbulk-character-recommendation__current' )
			.text( count );

		if ( bucket ) {
			$counter.addClass( 'pwbulk-character-recommendation--' + bucket );
		}
	}

	function initCharacterRecommendations() {
		$( '.pwbulk-field[data-character-recommendations]' ).each( function () {
			updateCharacterRecommendation( this );
		} );
	}

	/**
	 * Initialize auto-resize for all textareas on the page.
	 */
	function initAutoResize() {
		$( 'textarea.pwbulk-field' ).each( function () {
			autoResize( this );
		} );
	}

	// -----------------------------------------------
	// Event Bindings
	// -----------------------------------------------

	// Auto-save on blur for text inputs and textareas.
	$( document ).on(
		'blur',
		'.pwbulk-field[type="text"], .pwbulk-field[type="url"], .pwbulk-field[type="email"], .pwbulk-field[type="number"], textarea.pwbulk-field',
		function () {
			saveField( this );
		}
	);

	// Auto-save on change for selects, dates, checkboxes.
	$( document ).on(
		'change',
		'select.pwbulk-field, input[type="datetime-local"].pwbulk-field, input[type="date"].pwbulk-field, input[type="time"].pwbulk-field, input[type="checkbox"].pwbulk-field',
		function () {
			saveField( this );
		}
	);

	// Save hierarchical taxonomy on checkbox change.
	$( document ).on(
		'change',
		'.pwbulk-taxonomy-dropdown__item input[type="checkbox"]',
		function () {
			saveTaxonomyField( this );
		}
	);

	$( document ).on(
		'change',
		'.pwbulk-multi-select__item input[type="checkbox"]',
		function () {
			saveMultiSelectField( this );
		}
	);

	$( document ).on( 'change', '.pwbulk-multi-select__operation', function () {
		resetMultiSelectSelection(
			$( this ).closest( '.pwbulk-multi-select' )
		);
	} );

	// -----------------------------------------------
	// Field Toggle Panel
	// -----------------------------------------------

	$( document ).on( 'click', '.pwbulk-field-toggle__header', function () {
		const $header = $( this );
		const $toggle = $header.closest( '.pwbulk-field-toggle' );
		$toggle.toggleClass( 'pwbulk-field-toggle--open' );
		$header.attr(
			'aria-expanded',
			$toggle.hasClass( 'pwbulk-field-toggle--open' ) ? 'true' : 'false'
		);
	} );

	// -----------------------------------------------
	// Taxonomy & Multi-Select Dropdown Toggle
	// -----------------------------------------------

	let openWrapScrollLeft = null;

	function resetDropdownPanelStyles( $dropdowns ) {
		$dropdowns
			.find(
				'.pwbulk-taxonomy-dropdown__panel, .pwbulk-multi-select__panel'
			)
			.css( {
				position: '',
				top: '',
				bottom: '',
				left: '',
				minWidth: '',
				zIndex: '',
			} );
		$dropdowns
			.find(
				'.pwbulk-taxonomy-dropdown__trigger, .pwbulk-multi-select__trigger'
			)
			.attr( 'aria-expanded', 'false' );
	}

	function closeAllDropdowns( $except ) {
		let $open = $(
			'.pwbulk-taxonomy-dropdown--open, .pwbulk-multi-select--open'
		);
		if ( $except && $except.length ) {
			$open = $open.not( $except );
		}
		if ( ! $open.length ) {
			return;
		}
		$open.removeClass(
			'pwbulk-taxonomy-dropdown--open pwbulk-multi-select--open'
		);
		resetDropdownPanelStyles( $open );
		if ( ! $except || ! $except.length ) {
			openWrapScrollLeft = null;
		}
	}

	function positionDropdownPanel( $trigger, $panel ) {
		const triggerEl = $trigger.get( 0 );
		const panelEl = $panel.get( 0 );
		if ( ! triggerEl || ! panelEl ) {
			return;
		}

		const rect = triggerEl.getBoundingClientRect();
		if ( ! rect || rect.width <= 0 || rect.height <= 0 ) {
			return;
		}

		const panelWidth = Math.max(
			200,
			panelEl.offsetWidth || 0,
			Math.round( rect.width )
		);
		const clampedLeft = Math.max(
			8,
			Math.min(
				Math.round( rect.left ),
				window.innerWidth - panelWidth - 8
			)
		);
		const spaceBelow = window.innerHeight - rect.bottom;
		const cssProps = {
			position: 'fixed',
			left: clampedLeft + 'px',
			minWidth: Math.max( 200, Math.round( rect.width ) ) + 'px',
			zIndex: 10000,
		};

		if ( spaceBelow < 220 && rect.top > spaceBelow ) {
			cssProps.bottom =
				Math.round( window.innerHeight - rect.top + 2 ) + 'px';
			cssProps.top = 'auto';
		} else {
			cssProps.top = Math.round( rect.bottom + 2 ) + 'px';
			cssProps.bottom = 'auto';
		}

		$panel.css( cssProps );
	}

	function handleDropdownToggle(
		e,
		$trigger,
		dropdownSelector,
		openClass,
		panelSelector
	) {
		e.stopPropagation();
		const $dropdown = $trigger.closest( dropdownSelector );
		const $panel = $dropdown.find( panelSelector ).first();

		closeAllDropdowns( $dropdown );

		$dropdown.toggleClass( openClass );
		const isOpen = $dropdown.hasClass( openClass );
		$trigger.attr( 'aria-expanded', isOpen ? 'true' : 'false' );

		if ( isOpen ) {
			const $wrap = $dropdown.closest( '.pwbulk-table-wrap' );
			openWrapScrollLeft = $wrap.length ? $wrap.scrollLeft() : null;
			positionDropdownPanel( $trigger, $panel );
		} else {
			openWrapScrollLeft = null;
			resetDropdownPanelStyles( $dropdown );
		}
	}

	$( document ).on(
		'click',
		'.pwbulk-taxonomy-dropdown__trigger',
		function ( e ) {
			handleDropdownToggle(
				e,
				$( this ),
				'.pwbulk-taxonomy-dropdown',
				'pwbulk-taxonomy-dropdown--open',
				'.pwbulk-taxonomy-dropdown__panel'
			);
		}
	);

	$( document ).on( 'click', '.pwbulk-multi-select__trigger', function ( e ) {
		handleDropdownToggle(
			e,
			$( this ),
			'.pwbulk-multi-select',
			'pwbulk-multi-select--open',
			'.pwbulk-multi-select__panel'
		);
	} );

	// Prevent clicks inside the dropdown panel from closing it.
	$( document ).on(
		'click',
		'.pwbulk-taxonomy-dropdown__panel',
		function ( e ) {
			e.stopPropagation();
		}
	);

	$( document ).on( 'click', '.pwbulk-multi-select__panel', function ( e ) {
		e.stopPropagation();
	} );

	// Close taxonomy dropdowns when clicking outside.
	$( document ).on( 'click', function () {
		closeAllDropdowns();
	} );

	// -----------------------------------------------
	// Taxonomy Filter Form Enhancement
	// -----------------------------------------------

	// When a taxonomy filter select changes, update the hidden taxonomy field.
	$( document ).on(
		'change',
		'.pwbulk-filters__taxonomy-select',
		function () {
			const $select = $( this );
			const taxonomy = $select.data( 'taxonomy' );
			const value = $select.val();
			const $form = $select.closest( 'form' );

			// Remove existing taxonomy/term hidden fields.
			$form.find( 'input[name="taxonomy"], input[name="term"]' ).remove();

			if ( value ) {
				// Clear other taxonomy selects.
				$form
					.find( '.pwbulk-filters__taxonomy-select' )
					.not( $select )
					.each( function () {
						$( this ).val( '' );
						$( this ).removeAttr( 'name' );
					} );

				// Set this select as the active one.
				$select.attr( 'name', 'term' );

				// Add hidden taxonomy field.
				$form.append(
					$( '<input>', {
						type: 'hidden',
						name: 'taxonomy',
						value: taxonomy,
					} )
				);
			} else {
				$select.removeAttr( 'name' );
			}
		}
	);

	// -----------------------------------------------
	// Post Type Filter — refresh the filter row on change
	// -----------------------------------------------

	// Changing the post type refreshes only the filter row (its taxonomies,
	// parent dropdown, and month list) for the newly selected type. The results
	// table stays untouched until "Apply Filters" is pressed. Universal filters
	// (status, language) carry over; type-specific filters reset server-side.
	$( document ).on( 'change', '#pwbulk-post-type', function () {
		const $select = $( this );
		const $filters = $select.closest( '.pwbulk-filters' );
		const $form = $select.closest( 'form' );
		const postType = $select.val();
		const status = $form.find( 'select[name="post_status"]' ).val() || '';
		const language = $form.find( 'select[name="pwbulk_lang"]' ).val() || '';

		// Carry the current column selection across the switch. "fields" is the
		// active columns; "known_fields" is every column that existed for the
		// previous type, so the server can keep deselected columns off while
		// letting columns new to the new type use their own default.
		const fields = $form
			.find( 'input[name="fields[]"]' )
			.map( function () {
				return this.value;
			} )
			.get();
		const knownFields = $form
			.find( 'input[name="known_fields[]"]' )
			.map( function () {
				return this.value;
			} )
			.get();

		// Keep the field-toggle form's post type and known_fields[] in sync so a
		// later "Update Columns" submit targets the newly selected type.
		const $toggleForm = $( '.pwbulk-field-toggle__form' );
		$toggleForm.find( 'input[name="pwbulk_type"]' ).val( postType );
		$toggleForm.find( 'input[name="known_fields[]"]' ).remove();
		knownFields.forEach( function ( fieldKey ) {
			$toggleForm.append(
				$( '<input>', {
					type: 'hidden',
					name: 'known_fields[]',
					value: fieldKey,
				} )
			);
		} );

		if ( filtersXhr ) {
			filtersXhr.abort();
		}

		$filters.addClass( 'pwbulk-filters--loading' );

		const currentXhr = $.ajax( {
			url: settings.restUrl + 'filters',
			method: 'GET',
			headers: { 'X-WP-Nonce': settings.nonce },
			data: {
				pwbulk_type: postType,
				post_status: status,
				pwbulk_lang: language,
				fields,
				known_fields: knownFields,
			},
			success( response ) {
				if ( filtersXhr !== currentXhr ) {
					return;
				}

				if ( response && 'string' === typeof response.html ) {
					$filters.html( response.html );
					$filters.find( '#pwbulk-post-type' ).trigger( 'focus' );
				}
			},
			complete() {
				if ( filtersXhr === currentXhr ) {
					filtersXhr = null;
					$filters.removeClass( 'pwbulk-filters--loading' );
				}
			},
		} );

		filtersXhr = currentXhr;
	} );

	// -----------------------------------------------
	// Textarea Auto-Resize
	// -----------------------------------------------

	$( document ).on( 'input change', 'textarea.pwbulk-field', function () {
		autoResize( this );
	} );

	$( document ).on(
		'input change',
		'.pwbulk-field[data-character-recommendations]',
		function () {
			updateCharacterRecommendation( this );
		}
	);

	// -----------------------------------------------
	// Single-line Textarea Enforcement
	// -----------------------------------------------

	// Prevent Enter key from inserting newlines in single-line textareas.
	$( document ).on( 'keydown', '.pwbulk-field--singleline', function ( e ) {
		if ( 13 === e.which ) {
			e.preventDefault();
			$( this ).trigger( 'blur' );
		}
	} );

	// -----------------------------------------------
	// Quick View
	// -----------------------------------------------

	function createQuickViewCloseButton() {
		return $( '<button>', {
			type: 'button',
			class: 'pwbulk-quick-view__close',
		} )
			.attr( 'aria-label', String( settings.i18n?.quickViewClose || '' ) )
			.text( '\u00d7' );
	}

	$( document ).on( 'click', '.pwbulk-quick-view-trigger', function ( e ) {
		e.preventDefault();

		const $link = $( this );
		const postId = String( $link.data( 'post-id' ) || '' );
		const $row = $link.closest( 'tr' );

		// If already open for this row, close it.
		const $existing = $row
			.next( '.pwbulk-quick-view-row' )
			.filter( function () {
				return (
					String( $( this ).attr( 'data-post-id' ) || '' ) === postId
				);
			} );
		if ( $existing.length ) {
			$existing.remove();
			return;
		}

		const colCount = $row.find( 'td' ).length;
		const $table = $row.closest( '.pwbulk-table' );
		let activeFields = [];

		try {
			activeFields = JSON.parse(
				$table.attr( 'data-active-fields' ) || '[]'
			);
		} catch {
			activeFields = [];
		}

		const showTitle = activeFields.indexOf( 'post_title' ) === -1;

		// Insert placeholder row with safely escaped i18n text.
		const $viewBody = $( '<div>', { class: 'pwbulk-quick-view' } ).append(
			$( '<div>', { class: 'pwbulk-quick-view__loading' } ).text(
				String( settings.i18n?.quickViewLoading || '' )
			)
		);
		const $viewRow = $( '<tr>', { class: 'pwbulk-quick-view-row' } )
			.attr( 'data-post-id', postId )
			.append(
				$( '<td>' )
					.attr( 'colspan', String( colCount ) )
					.append( $viewBody )
			);
		$row.after( $viewRow );

		// Fetch content.
		$.ajax( {
			url:
				settings.restUrl + 'quick-view/' + encodeURIComponent( postId ),
			method: 'GET',
			headers: { 'X-WP-Nonce': settings.nonce },
			success( data ) {
				const $container = $viewRow
					.find( '.pwbulk-quick-view' )
					.empty();
				$container.append( createQuickViewCloseButton() );

				if ( showTitle && data && data.title ) {
					$container.append(
						$( '<p>', {
							class: 'pwbulk-quick-view__title',
						} ).append(
							$( '<strong>' ).text( String( data.title ) )
						)
					);
				}

				$container.append(
					$( '<div>', { class: 'pwbulk-quick-view__content' } ).html(
						data && 'string' === typeof data.content
							? data.content
							: ''
					)
				);
			},
			error() {
				$viewRow
					.find( '.pwbulk-quick-view' )
					.empty()
					.append(
						createQuickViewCloseButton(),
						$( '<p>', { class: 'pwbulk-quick-view__error' } ).text(
							String( settings.i18n?.quickViewError || '' )
						)
					);
			},
		} );
	} );

	// Close Quick View panel.
	$( document ).on( 'click', '.pwbulk-quick-view__close', function () {
		$( this ).closest( '.pwbulk-quick-view-row' ).remove();
	} );

	// -----------------------------------------------
	// Store Original Values on Page Load
	// -----------------------------------------------

	$( function () {
		// Store original values for standard fields.
		$( '.pwbulk-field' ).each( function () {
			const $el = $( this );
			let value = $el.val();

			if ( 'checkbox' === $el.attr( 'type' ) ) {
				value = $el.is( ':checked' ) ? '1' : '0';
			}

			$el.data( 'pwbulk-original', value );
		} );

		// Store original checked term IDs for hierarchical taxonomy dropdowns.
		$( '.pwbulk-taxonomy-dropdown' ).each( function () {
			const $dropdown = $( this );
			const termIds = [];

			$dropdown.find( 'input:checked' ).each( function () {
				termIds.push( parseInt( $( this ).val(), 10 ) );
			} );

			$dropdown.data( 'pwbulk-original', termIds );
		} );

		$( '.pwbulk-multi-select' ).each( function () {
			const $dropdown = $( this );
			const current = getMultiSelectCheckedValues( $dropdown );

			$dropdown.data( 'pwbulk-current-values', current );
			updateMultiSelectTrigger( $dropdown );
			resetMultiSelectSelection( $dropdown );
		} );

		// Auto-resize all textareas to fit their initial content.
		initAutoResize();
		initCharacterRecommendations();

		// Repositioned fixed dropdown panels stay flush until the container scrolls or viewport resizes.
		$( '.pwbulk-table-wrap' ).on( 'scroll', function () {
			if (
				null !== openWrapScrollLeft &&
				Math.abs( $( this ).scrollLeft() - openWrapScrollLeft ) <= 4
			) {
				return;
			}
			closeAllDropdowns();
		} );
		$( window ).on( 'resize.pwbulkDropdowns', function () {
			closeAllDropdowns();
		} );
	} );
} )( jQuery );
