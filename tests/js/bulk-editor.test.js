const { flushPromises, loadPluginScript } = require( './script-loader' );

describe( 'bulk editor vanilla admin script', () => {
	let fetchCalls;

	function installFetchMock() {
		fetchCalls = [];
		global.fetch = jest.fn( ( url, options = {} ) => {
			let resolveResponse;
			let rejectResponse;
			const promise = new Promise( ( resolve, reject ) => {
				resolveResponse = resolve;
				rejectResponse = reject;
			} );

			const call = {
				url,
				options,
				aborted: false,
				resolve( data = {}, ok = true, status = ok ? 200 : 400 ) {
					resolveResponse( {
						ok,
						status,
						json: async () => data,
					} );
				},
			};

			if ( options.signal ) {
				options.signal.addEventListener( 'abort', () => {
					call.aborted = true;
					const err = new Error( 'Aborted' );
					err.name = 'AbortError';
					rejectResponse( err );
				} );
			}

			fetchCalls.push( call );
			return promise;
		} );
	}

	beforeEach( () => {
		jest.useFakeTimers();
		document.body.innerHTML = '';
		delete window.jQuery;
		delete global.jQuery;
		delete global.$;
		window.pwbulkSettings = {
			restUrl: '/wp-json/pwbulk/v1/',
			nonce: 'nonce-value',
			i18n: {
				quickViewLoading: 'Loading...',
				quickViewError: 'Could not load preview.',
				quickViewClose: 'Close preview',
			},
		};
		installFetchMock();
	} );

	afterEach( () => {
		window.jQuery?.( document ).off( '.pwbulkCompat' );
		window.__pwbulkController?.abort();
		delete window.__pwbulkController;
		jest.useRealTimers();
		delete window.pwbulkSettings;
		delete global.fetch;
		delete window.jQuery;
		delete global.jQuery;
		delete global.$;
		document.body.innerHTML = '';
	} );

	it( 'saves changed fields via fetch without jQuery, handles errors with retry, and saves change-based controls', async () => {
		document.body.innerHTML = `
			<table><tr>
				<td><input type="text" class="pwbulk-field" data-post-id="12" data-field-key="post_title" data-field-type="post_field" value="Before" /></td>
				<td><input type="checkbox" class="pwbulk-field" data-post-id="12" data-field-key="_featured" data-field-type="meta" value="1" /></td>
				<td><select class="pwbulk-field" data-post-id="12" data-field-key="post_status" data-field-type="post_field"><option value="draft" selected>Draft</option><option value="publish">Pub</option></select></td>
			</tr></table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const input = document.querySelector( 'input[type="text"]' );
		const cell = input.closest( 'td' );

		input.value = 'First change';
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );
		input.value = 'Second change';
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( fetchCalls ).toHaveLength( 2 );
		expect( fetchCalls[ 0 ].aborted ).toBe( true );
		expect( fetchCalls[ 1 ].url ).toBe( '/wp-json/pwbulk/v1/update' );
		expect( fetchCalls[ 1 ].options.headers[ 'X-WP-Nonce' ] ).toBe(
			'nonce-value'
		);
		expect( JSON.parse( fetchCalls[ 1 ].options.body ) ).toEqual( {
			post_id: 12,
			field_key: 'post_title',
			field_type: 'post_field',
			value: 'Second change',
		} );

		// Failed save flashes error and keeps original value so re-blur retries.
		fetchCalls[ 1 ].resolve( {}, false, 400 );
		await flushPromises();
		expect( cell.classList.contains( 'pwbulk-field--error' ) ).toBe( true );
		jest.advanceTimersByTime( 3000 );
		expect( cell.classList.contains( 'pwbulk-field--error' ) ).toBe(
			false
		);

		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );
		expect( fetchCalls ).toHaveLength( 3 );
		fetchCalls[ 2 ].resolve( { success: true } );
		await flushPromises();
		expect( cell.classList.contains( 'pwbulk-field--success' ) ).toBe(
			true
		);
		jest.advanceTimersByTime( 1500 );
		expect( cell.classList.contains( 'pwbulk-field--success' ) ).toBe(
			false
		);

		// Unchanged blur after success does not re-send.
		input.dispatchEvent( new Event( 'blur', { bubbles: true } ) );
		expect( fetchCalls ).toHaveLength( 3 );

		// Change-based controls (checkbox & select) save immediately on change.
		const checkbox = document.querySelector( 'input[type="checkbox"]' );
		checkbox.checked = true;
		checkbox.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 3 ].options.body ) ).toMatchObject( {
			field_key: '_featured',
			value: '1',
		} );

		const select = document.querySelector( 'select.pwbulk-field' );
		select.value = 'publish';
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 4 ].options.body ) ).toMatchObject( {
			field_key: 'post_status',
			value: 'publish',
		} );
	} );

	it( 'normalizes single-line textareas, deduplicates tags blur, and updates character recommendations', async () => {
		document.body.innerHTML = `
			<table><tr>
				<td>
					<textarea
						class="pwbulk-field pwbulk-field--singleline"
						data-post-id="15"
						data-field-key="post_excerpt"
						data-field-type="post_field"
						data-character-recommendations='{"yellow":[[1,11]],"green":[[12,20]]}'
					>Before</textarea>
					<div class="pwbulk-field__extras">
						<span class="pwbulk-character-recommendation">
							<span class="pwbulk-character-recommendation__current">6</span>/20
						</span>
					</div>
				</td>
				<td>
					<textarea
						class="pwbulk-field pwbulk-field--singleline pwbulk-field--tags"
						data-post-id="15"
						data-field-key="post_tag"
						data-field-type="taxonomy"
					>alpha</textarea>
				</td>
			</tr></table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const excerpt = document.querySelector(
			'[data-field-key="post_excerpt"]'
		);
		const counter = document.querySelector(
			'.pwbulk-character-recommendation'
		);
		excerpt.value = 'Good\n  short\r\n title';
		excerpt.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( excerpt.value ).toBe( 'Good short title' );
		expect( counter.textContent ).toContain( '16' );
		expect(
			counter.classList.contains(
				'pwbulk-character-recommendation--green'
			)
		).toBe( true );
		expect( JSON.parse( fetchCalls[ 0 ].options.body ) ).toMatchObject( {
			post_id: 15,
			field_key: 'post_excerpt',
			value: 'Good short title',
		} );

		const tags = document.querySelector( '.pwbulk-field--tags' );
		tags.value = 'alpha,\n  beta';
		tags.dispatchEvent( new Event( 'blur', { bubbles: true } ) );

		expect( fetchCalls ).toHaveLength( 2 );
		expect( tags.value ).toBe( 'alpha, beta' );
		expect( JSON.parse( fetchCalls[ 1 ].options.body ) ).toMatchObject( {
			post_id: 15,
			field_key: 'post_tag',
			field_type: 'taxonomy',
			value: 'alpha, beta',
		} );
	} );

	it( 'handles unified popover taxonomy and multi-select dropdowns with positioning and add/remove ops', async () => {
		document.body.innerHTML = `
			<div class="pwbulk-table-wrap">
				<table><tr>
					<td>
						<div class="pwbulk-dropdown" data-post-id="21" data-field-key="category" data-field-type="taxonomy" data-empty-label="—">
							<button type="button" class="pwbulk-dropdown__trigger" popovertarget="pop-cat">
								<span class="pwbulk-dropdown__label">News</span>
							</button>
							<div id="pop-cat" class="pwbulk-dropdown__panel" popover="auto">
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="3" checked /> News</label>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="7" /> Updates</label>
							</div>
						</div>
					</td>
					<td>
						<div class="pwbulk-dropdown" data-post-id="33" data-field-key="_channels" data-field-type="meta" data-empty-label="None">
							<button type="button" class="pwbulk-dropdown__trigger" popovertarget="pop-ch">
								<span class="pwbulk-dropdown__label">Newsletter</span>
							</button>
							<div id="pop-ch" class="pwbulk-dropdown__panel" popover="auto">
								<select class="pwbulk-dropdown__operation">
									<option value="set">Set</option>
									<option value="add">Add</option>
									<option value="remove">Remove</option>
								</select>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="newsletter" checked /> Newsletter</label>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="social" /> Social</label>
							</div>
						</div>
					</td>
				</tr></table>
			</div>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		// Popover toggle positions and clears inline coords cleanly.
		const catTrigger = document.querySelector(
			'[popovertarget="pop-cat"]'
		);
		const catPanel = document.getElementById( 'pop-cat' );
		catTrigger.getBoundingClientRect = () => ( {
			left: 40,
			top: 100,
			bottom: 130,
			width: 180,
			height: 30,
		} );
		const openEvt = new Event( 'toggle' );
		Object.defineProperty( openEvt, 'newState', { value: 'open' } );
		catPanel.dispatchEvent( openEvt );
		expect( catPanel.style.top ).not.toBe( '' );
		expect( catPanel.style.minWidth ).not.toBe( '' );

		const closeEvt = new Event( 'toggle' );
		Object.defineProperty( closeEvt, 'newState', { value: 'closed' } );
		catPanel.dispatchEvent( closeEvt );
		expect( catPanel.style.top ).toBe( '' );
		expect( catPanel.style.minWidth ).toBe( '' );

		// Hierarchical taxonomy update.
		const updatesBox = catPanel.querySelector( 'input[value="7"]' );
		updatesBox.checked = true;
		updatesBox.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect(
			catTrigger.querySelector( '.pwbulk-dropdown__label' ).textContent
		).toBe( 'News, Updates' );
		expect( JSON.parse( fetchCalls[ 0 ].options.body ) ).toEqual( {
			post_id: 21,
			field_key: 'category',
			field_type: 'taxonomy',
			value: [ 3, 7 ],
		} );
		fetchCalls[ 0 ].resolve( { success: true } );
		await flushPromises();

		// Multi-select add & remove operations.
		const chPanel = document.getElementById( 'pop-ch' );
		const opSelect = chPanel.querySelector( '.pwbulk-dropdown__operation' );
		const [ newsletterBox, socialBox ] = chPanel.querySelectorAll(
			'input[type="checkbox"]'
		);

		opSelect.value = 'add';
		opSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( newsletterBox.disabled ).toBe( true );
		expect( socialBox.disabled ).toBe( false );

		socialBox.checked = true;
		socialBox.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 1 ].options.body ) ).toEqual( {
			post_id: 33,
			field_key: '_channels',
			field_type: 'meta',
			value: [ 'social' ],
			operation: 'add',
		} );
		fetchCalls[ 1 ].resolve( { success: true } );
		await flushPromises();

		expect(
			document.querySelector(
				'[popovertarget="pop-ch"] .pwbulk-dropdown__label'
			).textContent
		).toBe( 'Newsletter, Social' );

		opSelect.value = 'remove';
		opSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( newsletterBox.disabled ).toBe( false );
		expect( socialBox.disabled ).toBe( false );

		newsletterBox.checked = true;
		newsletterBox.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 2 ].options.body ) ).toEqual( {
			post_id: 33,
			field_key: '_channels',
			field_type: 'meta',
			value: [ 'newsletter' ],
			operation: 'remove',
		} );
		fetchCalls[ 2 ].resolve( { success: true } );
		await flushPromises();

		expect(
			document.querySelector(
				'[popovertarget="pop-ch"] .pwbulk-dropdown__label'
			).textContent
		).toBe( 'Social' );
	} );

	it( 'initializes non-set multi-select operations on first popover open and honors data-operation without a select', async () => {
		document.body.innerHTML = `
			<div class="pwbulk-table-wrap">
				<table><tr>
					<td>
						<div class="pwbulk-dropdown" data-post-id="34" data-field-key="_channels_ar" data-field-type="meta" data-empty-label="None" data-operation="add">
							<button type="button" class="pwbulk-dropdown__trigger" popovertarget="pop-ar">
								<span class="pwbulk-dropdown__label">Newsletter</span>
							</button>
							<div id="pop-ar" class="pwbulk-dropdown__panel" popover="auto">
								<select class="pwbulk-dropdown__operation">
									<option value="add" selected>Add</option>
									<option value="remove">Remove</option>
								</select>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="newsletter" checked /> Newsletter</label>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="social" /> Social</label>
							</div>
						</div>
					</td>
					<td>
						<div class="pwbulk-dropdown" data-post-id="35" data-field-key="_channels_add_only" data-field-type="meta" data-empty-label="None" data-operation="add">
							<button type="button" class="pwbulk-dropdown__trigger" popovertarget="pop-add-only">
								<span class="pwbulk-dropdown__label">Newsletter</span>
							</button>
							<div id="pop-add-only" class="pwbulk-dropdown__panel" popover="auto">
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="newsletter" checked /> Newsletter</label>
								<label class="pwbulk-dropdown__item"><input type="checkbox" value="social" /> Social</label>
							</div>
						</div>
					</td>
				</tr></table>
			</div>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const openPopover = ( panel ) => {
			const evt = new Event( 'toggle' );
			Object.defineProperty( evt, 'newState', { value: 'open' } );
			panel.dispatchEvent( evt );
		};

		// operations: ['add', 'remove'] — first popover open unchecks & disables already-assigned values.
		const arPanel = document.getElementById( 'pop-ar' );
		const [ arNewsletter, arSocial ] = arPanel.querySelectorAll(
			'input[type="checkbox"]'
		);
		openPopover( arPanel );
		expect( arNewsletter.checked ).toBe( false );
		expect( arNewsletter.disabled ).toBe( true );
		expect( arSocial.checked ).toBe( false );
		expect( arSocial.disabled ).toBe( false );

		arSocial.checked = true;
		arSocial.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 0 ].options.body ) ).toEqual( {
			post_id: 34,
			field_key: '_channels_ar',
			field_type: 'meta',
			value: [ 'social' ],
			operation: 'add',
		} );
		fetchCalls[ 0 ].resolve( { success: true } );
		await flushPromises();
		expect(
			document.querySelector(
				'[popovertarget="pop-ar"] .pwbulk-dropdown__label'
			).textContent
		).toBe( 'Newsletter, Social' );
		expect( arSocial.checked ).toBe( false );
		expect( arSocial.disabled ).toBe( true );

		// Single-op operations: ['add'] — data-operation="add" without <select>.
		const addOnlyPanel = document.getElementById( 'pop-add-only' );
		const [ onlyNewsletter, onlySocial ] = addOnlyPanel.querySelectorAll(
			'input[type="checkbox"]'
		);
		openPopover( addOnlyPanel );
		expect( onlyNewsletter.checked ).toBe( false );
		expect( onlyNewsletter.disabled ).toBe( true );
		expect( onlySocial.checked ).toBe( false );
		expect( onlySocial.disabled ).toBe( false );

		onlySocial.checked = true;
		onlySocial.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( JSON.parse( fetchCalls[ 1 ].options.body ) ).toEqual( {
			post_id: 35,
			field_key: '_channels_add_only',
			field_type: 'meta',
			value: [ 'social' ],
			operation: 'add',
		} );
		fetchCalls[ 1 ].resolve( { success: true } );
		await flushPromises();
		expect(
			document.querySelector(
				'[popovertarget="pop-add-only"] .pwbulk-dropdown__label'
			).textContent
		).toBe( 'Newsletter, Social' );
		expect( onlySocial.checked ).toBe( false );
		expect( onlySocial.disabled ).toBe( true );
	} );

	it( 'enhances taxonomy filter selects and refreshes filters on post-type switch while aborting stale requests', async () => {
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
					<select name="post_status"><option value="draft" selected>Draft</option></select>
					<select name="pwbulk_lang"><option value="de" selected>Deutsch</option></select>
					<select class="pwbulk-filters__taxonomy-select" data-taxonomy="category">
						<option value="">All</option>
						<option value="news">News</option>
					</select>
					<select class="pwbulk-filters__taxonomy-select" data-taxonomy="post_tag" name="term">
						<option value="">All</option>
						<option value="featured" selected>Featured</option>
					</select>
					<input type="hidden" name="taxonomy" value="post_tag" />
					<input type="hidden" name="term" value="featured" />
				</form>
			</div>
			<details class="pwbulk-field-toggle" open>
				<summary class="pwbulk-field-toggle__header">Field Selection</summary>
				<form class="pwbulk-field-toggle__form">
					<input type="hidden" name="pwbulk_type" value="post" />
				</form>
			</details>
			<table class="pwbulk-table"><tr data-post-id="7"><td>7</td></tr></table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		// Taxonomy select cleanup.
		const [ catSelect, tagSelect ] = document.querySelectorAll(
			'.pwbulk-filters__taxonomy-select'
		);
		catSelect.value = 'news';
		catSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( catSelect.getAttribute( 'name' ) ).toBe( 'term' );
		expect( tagSelect.getAttribute( 'name' ) ).toBeNull();
		expect( document.querySelector( 'input[name="taxonomy"]' ).value ).toBe(
			'category'
		);
		expect(
			document.querySelectorAll( 'input[name="term"]' )
		).toHaveLength( 0 );

		// Rapid post-type switches abort stale request and sync known_fields[].
		const typeSelect = document.querySelector( '#pwbulk-post-type' );
		typeSelect.value = 'page';
		typeSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		typeSelect.value = 'attachment';
		typeSelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		expect( fetchCalls ).toHaveLength( 2 );
		expect( fetchCalls[ 0 ].aborted ).toBe( true );
		expect( fetchCalls[ 1 ].url ).toContain(
			'/wp-json/pwbulk/v1/filters?'
		);
		expect( fetchCalls[ 1 ].url ).toContain( 'pwbulk_type=attachment' );
		expect( fetchCalls[ 1 ].url ).toContain( 'post_status=draft' );
		expect( fetchCalls[ 1 ].url ).toContain( 'pwbulk_lang=de' );
		expect( fetchCalls[ 1 ].url ).toContain( 'fields%5B%5D=post_title' );
		expect( fetchCalls[ 1 ].url ).toContain(
			'known_fields%5B%5D=post_excerpt'
		);
		expect(
			document.querySelector(
				'.pwbulk-field-toggle__form input[name="pwbulk_type"]'
			).value
		).toBe( 'attachment' );
		expect(
			Array.from(
				document.querySelectorAll(
					'.pwbulk-field-toggle__form input[name="known_fields[]"]'
				)
			).map( ( n ) => n.value )
		).toEqual( [ 'post_title', 'post_excerpt' ] );
		expect(
			document
				.querySelector( '.pwbulk-filters' )
				.classList.contains( 'pwbulk-filters--loading' )
		).toBe( true );

		fetchCalls[ 1 ].resolve( {
			html: '<form class="pwbulk-filters__form"><span class="latest"></span></form>',
		} );
		await flushPromises();

		expect(
			document.querySelector( '.pwbulk-filters .latest' )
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

	it( 'renders quick view with XSS-safe i18n strings, hidden-title support, and error fallback', async () => {
		window.pwbulkSettings.i18n = {
			quickViewLoading: '<img src=x onerror=alert(1)> Loading',
			quickViewError: '<script>alert(2)</script> Error',
			quickViewClose: 'Close " onclick="alert(3)',
		};

		document.body.innerHTML = `
			<table class="pwbulk-table" data-active-fields='["post_excerpt"]'>
				<tr data-post-id="44">
					<td>44</td>
					<td><a href="#" class="pwbulk-quick-view-trigger" data-post-id="44">Quick View</a></td>
				</tr>
			</table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const trigger = document.querySelector( '.pwbulk-quick-view-trigger' );
		trigger.dispatchEvent(
			new window.MouseEvent( 'click', { bubbles: true } )
		);

		expect(
			document.querySelectorAll( '.pwbulk-quick-view img' )
		).toHaveLength( 0 );
		expect(
			document.querySelector( '.pwbulk-quick-view__loading' ).textContent
		).toBe( '<img src=x onerror=alert(1)> Loading' );
		expect( fetchCalls[ 0 ].url ).toBe(
			'/wp-json/pwbulk/v1/quick-view/44'
		);

		fetchCalls[ 0 ].resolve( {
			title: '<Unsafe Title>',
			content: '<strong>Safe heading</strong><br>Body',
		} );
		await flushPromises();

		expect(
			document.querySelector( '.pwbulk-quick-view__title' ).innerHTML
		).toContain( '&lt;Unsafe Title&gt;' );
		expect(
			document.querySelector( '.pwbulk-quick-view__content' ).innerHTML
		).toBe( '<strong>Safe heading</strong><br>Body' );
		const closeBtn = document.querySelector( '.pwbulk-quick-view__close' );
		expect( closeBtn.getAttribute( 'aria-label' ) ).toBe(
			'Close " onclick="alert(3)'
		);
		expect( closeBtn.getAttribute( 'onclick' ) ).toBeNull();

		closeBtn.click();
		expect( document.querySelector( '.pwbulk-quick-view-row' ) ).toBeNull();

		trigger.dispatchEvent(
			new window.MouseEvent( 'click', { bubbles: true } )
		);
		fetchCalls[ 1 ].resolve( {}, false, 500 );
		await flushPromises();

		expect(
			document.querySelectorAll( '.pwbulk-quick-view script' )
		).toHaveLength( 0 );
		expect(
			document.querySelector( '.pwbulk-quick-view__error' ).textContent
		).toBe( '<script>alert(2)</script> Error' );
	} );

	it( 'supports presswow-ai jQuery triggers without double-saving native events when jQuery is loaded', async () => {
		const $ = require( 'jquery' );
		window.jQuery = $;

		document.body.innerHTML = `
			<table><tr>
				<td>
					<textarea
						class="pwbulk-field pwbulk-field--singleline"
						data-post-id="99"
						data-field-key="post_title"
						data-field-type="post_field"
						data-character-recommendations='{"green":[[10,60]]}'
					>Old Title</textarea>
					<div class="pwbulk-field__extras">
						<span class="pwbulk-character-recommendation">
							<span class="pwbulk-character-recommendation__current">9</span>/60
						</span>
					</div>
				</td>
				<td>
					<select class="pwbulk-field" data-post-id="99" data-field-key="post_status" data-field-type="post_field">
						<option value="draft" selected>Draft</option>
						<option value="publish">Published</option>
					</select>
				</td>
			</tr></table>
		`;

		loadPluginScript( 'assets/js/bulk-editor.js' );

		const textarea = document.querySelector( 'textarea.pwbulk-field' );
		const select = document.querySelector( 'select.pwbulk-field' );

		// Synthetic jQuery fill (presswow-ai pattern) saves once and updates char counter.
		$( textarea )
			.val( 'AI Generated Title' )
			.trigger( 'change' )
			.trigger( 'blur' );

		expect(
			document.querySelector(
				'.pwbulk-character-recommendation__current'
			).textContent
		).toBe( '18' );
		expect( fetchCalls ).toHaveLength( 1 );
		expect( JSON.parse( fetchCalls[ 0 ].options.body ) ).toEqual( {
			post_id: 99,
			field_key: 'post_title',
			field_type: 'post_field',
			value: 'AI Generated Title',
		} );
		fetchCalls[ 0 ].resolve( { success: true } );
		await flushPromises();
		expect(
			textarea
				.closest( 'td' )
				.classList.contains( 'pwbulk-field--success' )
		).toBe( true );

		// Synthetic jQuery change on select also saves once.
		$( select ).val( 'publish' ).trigger( 'change' );
		expect( fetchCalls ).toHaveLength( 2 );
		fetchCalls[ 1 ].resolve( { success: true } );
		await flushPromises();

		// Native browser blur/change must NOT double-save when window.jQuery is present.
		textarea.value = 'Native Edit Title';
		for ( const type of [ 'input', 'change', 'blur' ] ) {
			textarea.dispatchEvent( new Event( type, { bubbles: true } ) );
		}
		expect(
			document.querySelector(
				'.pwbulk-character-recommendation__current'
			).textContent
		).toBe( '17' );
		expect( fetchCalls ).toHaveLength( 3 );
		fetchCalls[ 2 ].resolve( { success: true } );
		await flushPromises();

		select.value = 'draft';
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( fetchCalls ).toHaveLength( 4 );
	} );
} );
