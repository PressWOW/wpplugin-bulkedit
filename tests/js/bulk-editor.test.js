const { flushPromises, loadPluginScript } = require( './script-loader' );

describe( 'bulk editor admin script', () => {
	let $;
	let ajaxRequests;

	function installAjaxMock() {
		ajaxRequests = [];
		$.ajax = jest.fn( ( options ) => {
			const request = {
				abort: jest.fn(),
				options,
			};

			ajaxRequests.push( request );

			return request;
		} );
	}

	function finishRequest( index = 0, response = {} ) {
		const request = ajaxRequests[ index ];

		request.options.success( response );
		if ( request.options.complete ) {
			request.options.complete();
		}
	}

	function failRequest( index = 0 ) {
		const request = ajaxRequests[ index ];

		request.options.error( {}, 'error' );
		if ( request.options.complete ) {
			request.options.complete();
		}
	}

	beforeEach( () => {
		jest.useFakeTimers();
		document.body.innerHTML = '';
		window.pwbulkSettings = {
			restUrl: '/wp-json/pwbulk/v1/',
			nonce: 'nonce-value',
			i18n: {
				quickViewLoading: 'Loading...',
				quickViewError: 'Could not load preview.',
				quickViewClose: 'Close preview',
			},
		};

		$ = require( 'jquery' );
		global.jQuery = $;
		global.$ = $;
		installAjaxMock();
	} );

	afterEach( () => {
		$( document ).off();
		jest.useRealTimers();
		delete window.pwbulkSettings;
		delete global.jQuery;
		delete global.$;
		document.body.innerHTML = '';
	} );

	it( 'saves changed fields, aborts stale requests, and applies success feedback', () => {
		document.body.innerHTML = `
			<table>
				<tr>
					<td>
						<input
							type="text"
							class="pwbulk-field"
							data-post-id="12"
							data-field-key="post_title"
							data-field-type="post_field"
							value="Before"
						/>
					</td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const input = document.querySelector( '.pwbulk-field' );
		const cell = input.closest( 'td' );

		input.value = 'First change';
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		input.value = 'Second change';
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( ajaxRequests ).toHaveLength( 2 );
		expect( ajaxRequests[ 0 ].abort ).toHaveBeenCalled();
		expect( ajaxRequests[ 1 ].options.url ).toBe(
			'/wp-json/pwbulk/v1/update'
		);
		expect( ajaxRequests[ 1 ].options.headers[ 'X-WP-Nonce' ] ).toBe(
			'nonce-value'
		);
		expect( JSON.parse( ajaxRequests[ 1 ].options.data ) ).toEqual( {
			post_id: 12,
			field_key: 'post_title',
			field_type: 'post_field',
			value: 'Second change',
		} );

		finishRequest( 1 );

		expect( $( input ).data( 'pwbulk-original' ) ).toBe( 'Second change' );
		expect( cell.classList.contains( 'pwbulk-field--success' ) ).toBe(
			true
		);

		jest.advanceTimersByTime( 1500 );

		expect( cell.classList.contains( 'pwbulk-field--success' ) ).toBe(
			false
		);
	} );

	it( 'normalizes single-line textareas and updates character recommendations before saving', () => {
		document.body.innerHTML = `
			<table>
				<tr>
					<td>
						<textarea
							class="pwbulk-field pwbulk-field--singleline"
							data-post-id="15"
							data-field-key="post_excerpt"
							data-field-type="post_field"
							data-character-recommendations='{"buckets":{"yellow":[{"operator":"between","min":1,"max":11}],"green":[{"operator":"between","min":12,"max":20}]}}'
						>Before</textarea>
						<div class="pwbulk-field__extras">
							<span class="pwbulk-character-recommendation">
								<span class="pwbulk-character-recommendation__current">6</span>/20
							</span>
						</div>
					</td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const textarea = document.querySelector( 'textarea' );
		const counter = document.querySelector(
			'.pwbulk-character-recommendation'
		);

		textarea.value = 'Good\n  short\r\n title';
		textarea.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( textarea.value ).toBe( 'Good short title' );
		expect( counter.textContent ).toContain( '16' );
		expect(
			counter.classList.contains(
				'pwbulk-character-recommendation--green'
			)
		).toBe( true );
		expect( JSON.parse( ajaxRequests[ 0 ].options.data ) ).toMatchObject( {
			post_id: 15,
			field_key: 'post_excerpt',
			value: 'Good short title',
		} );
	} );

	it( 'updates taxonomy labels and sends selected term ids', () => {
		document.body.innerHTML = `
			<table>
				<tr>
					<td>
						<div class="pwbulk-taxonomy-dropdown" data-post-id="21" data-field-key="category">
							<button type="button" class="pwbulk-taxonomy-dropdown__trigger">
								<span class="pwbulk-taxonomy-dropdown__label">News</span>
							</button>
							<div class="pwbulk-taxonomy-dropdown__panel">
								<label class="pwbulk-taxonomy-dropdown__item"><input type="checkbox" value="3" checked /> News</label>
								<label class="pwbulk-taxonomy-dropdown__item"><input type="checkbox" value="7" /> Updates</label>
							</div>
						</div>
					</td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const secondTerm = document.querySelectorAll(
			'.pwbulk-taxonomy-dropdown__item input'
		)[ 1 ];
		secondTerm.checked = true;
		secondTerm.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect(
			document.querySelector( '.pwbulk-taxonomy-dropdown__label' )
				.textContent
		).toBe( 'News, Updates' );
		expect( JSON.parse( ajaxRequests[ 0 ].options.data ) ).toEqual( {
			post_id: 21,
			field_key: 'category',
			field_type: 'taxonomy',
			value: [ 3, 7 ],
		} );

		finishRequest( 0 );

		expect(
			$( document.querySelector( '.pwbulk-taxonomy-dropdown' ) ).data(
				'pwbulk-original'
			)
		).toEqual( [ 3, 7 ] );
	} );

	it( 'applies multi-select add and remove operations to current state', async () => {
		document.body.innerHTML = `
			<table>
				<tr>
					<td>
						<div class="pwbulk-multi-select" data-post-id="33" data-field-key="_channels" data-empty-label="None">
							<button type="button" class="pwbulk-multi-select__trigger" title="">
								<span class="pwbulk-multi-select__label"></span>
							</button>
							<div class="pwbulk-multi-select__panel">
								<select class="pwbulk-multi-select__operation">
									<option value="set">Set</option>
									<option value="add">Add</option>
									<option value="remove">Remove</option>
								</select>
								<label class="pwbulk-multi-select__item"><input type="checkbox" value="newsletter" checked /> Newsletter</label>
								<label class="pwbulk-multi-select__item"><input type="checkbox" value="social" /> Social</label>
							</div>
						</div>
					</td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );
		await flushPromises();

		const dropdown = document.querySelector( '.pwbulk-multi-select' );
		const operation = document.querySelector(
			'.pwbulk-multi-select__operation'
		);
		const inputs = document.querySelectorAll(
			'.pwbulk-multi-select__item input'
		);

		$( dropdown ).data( 'pwbulk-current-values', [ 'newsletter' ] );

		operation.value = 'add';
		operation.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( inputs[ 0 ].disabled ).toBe( true );
		expect( inputs[ 0 ].checked ).toBe( false );

		inputs[ 1 ].checked = true;
		inputs[ 1 ].dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( JSON.parse( ajaxRequests[ 0 ].options.data ) ).toEqual( {
			post_id: 33,
			field_key: '_channels',
			field_type: 'meta',
			value: [ 'social' ],
			operation: 'add',
		} );

		finishRequest( 0 );

		expect( $( dropdown ).data( 'pwbulk-current-values' ) ).toEqual( [
			'newsletter',
			'social',
		] );
		expect(
			document.querySelector( '.pwbulk-multi-select__label' ).textContent
		).toBe( 'Newsletter, Social' );

		operation.value = 'remove';
		operation.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( inputs[ 0 ].disabled ).toBe( false );
		expect( inputs[ 1 ].disabled ).toBe( false );
	} );

	it( 'enhances taxonomy filter selects without leaving stale hidden fields', () => {
		document.body.innerHTML = `
			<form>
				<select class="pwbulk-filters__taxonomy-select" data-taxonomy="category">
					<option value="">All categories</option>
					<option value="news">News</option>
				</select>
				<select class="pwbulk-filters__taxonomy-select" data-taxonomy="post_tag" name="term">
					<option value="">All tags</option>
					<option value="featured">Featured</option>
				</select>
				<input type="hidden" name="taxonomy" value="post_tag" />
				<input type="hidden" name="term" value="featured" />
			</form>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const selects = document.querySelectorAll(
			'.pwbulk-filters__taxonomy-select'
		);
		selects[ 0 ].value = 'news';
		selects[ 0 ].dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( selects[ 0 ].getAttribute( 'name' ) ).toBe( 'term' );
		expect( selects[ 1 ].getAttribute( 'name' ) ).toBeNull();
		expect( selects[ 1 ].value ).toBe( '' );
		expect( document.querySelector( 'input[name="taxonomy"]' ).value ).toBe(
			'category'
		);
		expect(
			document.querySelectorAll( 'input[name="term"]' )
		).toHaveLength( 0 );
	} );

	it( 'renders quick view success and error states from REST responses', () => {
		document.body.innerHTML = `
			<table class="pwbulk-table" data-active-fields='["post_excerpt"]'>
				<tr data-post-id="44">
					<td>44</td>
					<td><a href="#" class="pwbulk-quick-view-trigger" data-post-id="44">Quick View</a></td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		document
			.querySelector( '.pwbulk-quick-view-trigger' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);

		expect(
			document.querySelector( '.pwbulk-quick-view__loading' ).textContent
		).toBe( 'Loading...' );
		expect( ajaxRequests[ 0 ].options.url ).toBe(
			'/wp-json/pwbulk/v1/quick-view/44'
		);

		finishRequest( 0, {
			title: '<Unsafe Title>',
			content: '<strong>Safe heading</strong><br>Body',
		} );

		expect(
			document.querySelector( '.pwbulk-quick-view__title' ).innerHTML
		).toContain( '&lt;Unsafe Title&gt;' );
		expect(
			document.querySelector( '.pwbulk-quick-view__content' ).innerHTML
		).toBe( '<strong>Safe heading</strong><br>Body' );

		document.querySelector( '.pwbulk-quick-view__close' ).click();
		expect( document.querySelector( '.pwbulk-quick-view-row' ) ).toBeNull();

		document
			.querySelector( '.pwbulk-quick-view-trigger' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);
		failRequest( 1 );

		expect(
			document.querySelector( '.pwbulk-quick-view__error' ).textContent
		).toBe( 'Could not load preview.' );
	} );

	it( 'refreshes only the filter row when the post type changes, carrying universal filters', () => {
		document.body.innerHTML = `
			<div class="pwbulk-filters">
				<form class="pwbulk-filters__form">
					<select name="pwbulk_type" id="pwbulk-post-type">
						<option value="post">Posts</option>
						<option value="page" selected>Pages</option>
					</select>
					<select name="post_status"><option value="draft" selected>Draft</option></select>
					<select name="pwbulk_lang"><option value="de" selected>Deutsch</option></select>
				</form>
			</div>
			<div class="pwbulk-field-toggle">
				<form class="pwbulk-field-toggle__form">
					<input type="hidden" name="pwbulk_type" value="post" />
				</form>
			</div>
			<table class="pwbulk-table"><tr data-post-id="7"><td>7</td></tr></table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const select = document.querySelector( '#pwbulk-post-type' );
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		// Requests the new type and carries status + language; the column
		// selection is empty here because the filter form has no hidden inputs.
		expect( ajaxRequests[ 0 ].options.url ).toBe(
			'/wp-json/pwbulk/v1/filters'
		);
		expect( ajaxRequests[ 0 ].options.data ).toEqual( {
			pwbulk_type: 'page',
			post_status: 'draft',
			pwbulk_lang: 'de',
			fields: [],
			known_fields: [],
		} );

		// The field-toggle form's post type is kept in sync immediately.
		expect(
			document.querySelector(
				'.pwbulk-field-toggle__form input[name="pwbulk_type"]'
			).value
		).toBe( 'page' );

		// Loading state is applied while the request is in flight.
		expect(
			document
				.querySelector( '.pwbulk-filters' )
				.classList.contains( 'pwbulk-filters--loading' )
		).toBe( true );

		finishRequest( 0, {
			html: '<form class="pwbulk-filters__form"><span class="swapped"></span></form>',
		} );

		// Only the filter row is swapped; the results table is untouched.
		expect(
			document.querySelector( '.pwbulk-filters .swapped' )
		).not.toBeNull();
		expect(
			document
				.querySelector( '.pwbulk-filters' )
				.classList.contains( 'pwbulk-filters--loading' )
		).toBe( false );
		expect(
			document.querySelector( '.pwbulk-table tr[data-post-id="7"]' )
		).not.toBeNull();
	} );

	it( 'carries the current column selection when the post type changes', () => {
		document.body.innerHTML = `
			<div class="pwbulk-filters">
				<form class="pwbulk-filters__form">
					<input type="hidden" name="fields[]" value="post_title" />
					<input type="hidden" name="fields[]" value="post_status" />
					<input type="hidden" name="known_fields[]" value="post_title" />
					<input type="hidden" name="known_fields[]" value="post_excerpt" />
					<input type="hidden" name="known_fields[]" value="post_status" />
					<select name="pwbulk_type" id="pwbulk-post-type">
						<option value="post" selected>Posts</option>
						<option value="page">Pages</option>
					</select>
					<select name="post_status"></select>
					<select name="pwbulk_lang"></select>
				</form>
			</div>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const select = document.querySelector( '#pwbulk-post-type' );
		select.value = 'page';
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( ajaxRequests[ 0 ].options.data ).toEqual( {
			pwbulk_type: 'page',
			post_status: '',
			pwbulk_lang: '',
			fields: [ 'post_title', 'post_status' ],
			known_fields: [ 'post_title', 'post_excerpt', 'post_status' ],
		} );
	} );

	it( 'syncs aria-expanded on field-toggle headers and dropdown triggers', () => {
		document.body.innerHTML = `
			<div class="pwbulk-field-toggle pwbulk-field-toggle--open">
				<button type="button" class="pwbulk-field-toggle__header" aria-expanded="true">
					Field Selection
				</button>
			</div>
			<div class="pwbulk-table-wrap">
				<table class="pwbulk-table">
					<tr>
						<td>
							<div class="pwbulk-taxonomy-dropdown" data-post-id="1" data-field-key="category">
								<button type="button" class="pwbulk-taxonomy-dropdown__trigger" aria-expanded="false">Cat</button>
								<div class="pwbulk-taxonomy-dropdown__panel"></div>
							</div>
						</td>
						<td>
							<div class="pwbulk-multi-select" data-post-id="1" data-field-key="_channels" data-empty-label="None">
								<button type="button" class="pwbulk-multi-select__trigger" aria-expanded="false">None</button>
								<div class="pwbulk-multi-select__panel"></div>
							</div>
						</td>
					</tr>
				</table>
			</div>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const toggleHeader = document.querySelector(
			'.pwbulk-field-toggle__header'
		);
		const catTrigger = document.querySelector(
			'.pwbulk-taxonomy-dropdown__trigger'
		);
		const multiTrigger = document.querySelector(
			'.pwbulk-multi-select__trigger'
		);

		toggleHeader.click();
		expect( toggleHeader.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		toggleHeader.click();
		expect( toggleHeader.getAttribute( 'aria-expanded' ) ).toBe( 'true' );

		catTrigger.click();
		expect( catTrigger.getAttribute( 'aria-expanded' ) ).toBe( 'true' );

		multiTrigger.click();
		expect( catTrigger.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( multiTrigger.getAttribute( 'aria-expanded' ) ).toBe( 'true' );

		document.body.click();
		expect( multiTrigger.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	it( 'fires only one save request on blur for .pwbulk-field--tags and .pwbulk-field--singleline', () => {
		document.body.innerHTML = `
			<table>
				<tr>
					<td>
						<textarea
							class="pwbulk-field pwbulk-field--singleline pwbulk-field--tags"
							data-post-id="55"
							data-field-key="post_tag"
							data-field-type="taxonomy"
						>alpha</textarea>
					</td>
					<td>
						<textarea
							class="pwbulk-field pwbulk-field--singleline"
							data-post-id="55"
							data-field-key="post_title"
							data-field-type="post_field"
						>Before</textarea>
					</td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const tagsField = document.querySelector( '.pwbulk-field--tags' );
		tagsField.value = 'alpha,\n  beta';
		tagsField.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( ajaxRequests ).toHaveLength( 1 );
		expect( tagsField.value ).toBe( 'alpha, beta' );
		expect( JSON.parse( ajaxRequests[ 0 ].options.data ) ).toMatchObject( {
			post_id: 55,
			field_key: 'post_tag',
			value: 'alpha, beta',
		} );

		const titleField = document.querySelector(
			'.pwbulk-field[data-field-key="post_title"]'
		);
		titleField.value = 'After\n  line';
		titleField.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( ajaxRequests ).toHaveLength( 2 );
		expect( titleField.value ).toBe( 'After line' );
		expect( JSON.parse( ajaxRequests[ 1 ].options.data ) ).toMatchObject( {
			post_id: 55,
			field_key: 'post_title',
			value: 'After line',
		} );
	} );

	it( 'aborts stale filter requests on rapid post-type switches and syncs known_fields[]', () => {
		document.body.innerHTML = `
			<div class="pwbulk-filters">
				<form class="pwbulk-filters__form">
					<input type="hidden" name="fields[]" value="post_title" />
					<input type="hidden" name="known_fields[]" value="post_title" />
					<input type="hidden" name="known_fields[]" value="post_excerpt" />
					<select name="pwbulk_type" id="pwbulk-post-type">
						<option value="post" selected>Posts</option>
						<option value="page">Pages</option>
						<option value="attachment">Media</option>
					</select>
					<select name="post_status"></select>
					<select name="pwbulk_lang"></select>
				</form>
			</div>
			<div class="pwbulk-field-toggle">
				<form class="pwbulk-field-toggle__form">
					<input type="hidden" name="pwbulk_type" value="post" />
				</form>
			</div>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const select = document.querySelector( '#pwbulk-post-type' );

		select.value = 'page';
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		select.value = 'attachment';
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( ajaxRequests ).toHaveLength( 2 );
		expect( ajaxRequests[ 0 ].abort ).toHaveBeenCalledTimes( 1 );

		const syncedKnown = Array.from(
			document.querySelectorAll(
				'.pwbulk-field-toggle__form input[name="known_fields[]"]'
			)
		).map( ( input ) => input.value );
		expect( syncedKnown ).toEqual( [ 'post_title', 'post_excerpt' ] );

		// Stale response and completion must not swap HTML or clear loading state.
		finishRequest( 0, {
			html: '<form class="pwbulk-filters__form"><span class="stale"></span></form>',
		} );

		expect( document.querySelector( '.pwbulk-filters .stale' ) ).toBeNull();
		expect(
			document
				.querySelector( '.pwbulk-filters' )
				.classList.contains( 'pwbulk-filters--loading' )
		).toBe( true );

		// Latest response swaps HTML and clears loading state.
		finishRequest( 1, {
			html: '<form class="pwbulk-filters__form"><span class="latest"></span></form>',
		} );

		expect(
			document.querySelector( '.pwbulk-filters .latest' )
		).not.toBeNull();
		expect(
			document
				.querySelector( '.pwbulk-filters' )
				.classList.contains( 'pwbulk-filters--loading' )
		).toBe( false );
	} );

	it( 'escapes Quick View i18n strings instead of interpolating HTML', () => {
		window.pwbulkSettings.i18n = {
			quickViewLoading: '<img src=x onerror=alert(1)> Loading',
			quickViewError: '<script>alert(2)</script> Error',
			quickViewClose: 'Close " onclick="alert(3)',
		};

		document.body.innerHTML = `
			<table class="pwbulk-table" data-active-fields='["post_excerpt"]'>
				<tr data-post-id="88">
					<td>88</td>
					<td><a href="#" class="pwbulk-quick-view-trigger" data-post-id="88">Quick View</a></td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		document
			.querySelector( '.pwbulk-quick-view-trigger' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);

		expect(
			document.querySelectorAll( '.pwbulk-quick-view img' )
		).toHaveLength( 0 );
		expect(
			document.querySelector( '.pwbulk-quick-view__loading' ).textContent
		).toBe( '<img src=x onerror=alert(1)> Loading' );

		finishRequest( 0, {
			title: 'Safe Title',
			content: '<strong>Allowed</strong><br>Text',
		} );

		const closeBtn = document.querySelector( '.pwbulk-quick-view__close' );
		expect( closeBtn.getAttribute( 'aria-label' ) ).toBe(
			'Close " onclick="alert(3)'
		);
		expect( closeBtn.getAttribute( 'onclick' ) ).toBeNull();

		closeBtn.click();
		document
			.querySelector( '.pwbulk-quick-view-trigger' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);
		failRequest( 1 );

		expect(
			document.querySelectorAll( '.pwbulk-quick-view script' )
		).toHaveLength( 0 );
		expect(
			document.querySelector( '.pwbulk-quick-view__error' ).textContent
		).toBe( '<script>alert(2)</script> Error' );
		expect(
			document
				.querySelector( '.pwbulk-quick-view__close' )
				.getAttribute( 'aria-label' )
		).toBe( 'Close " onclick="alert(3)' );
	} );
} );
