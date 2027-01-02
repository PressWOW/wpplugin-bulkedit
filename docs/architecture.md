# Architecture

## Boot and service composition

`presswow-bulkedit.php` defines the [public constants](integration.md) and calls the generated `Plugin_Kernel::register_hooks()` and `Plugin_Kernel::register_lifecycle_hooks( null, null )`. The kernel checks requirements and loads Composer on `plugins_loaded`. It registers the Console updater independently on `init`, so updates remain available if boot fails. Regenerate the kernel from the workspace root with `scripts/sync-plugin-kernel`.

The entry file defines no global wrappers or activation and deactivation callbacks. Bulk Edit owns no options, tables or scheduled jobs. Edits remain in WordPress posts, terms and metadata.

In `src/Plugin.php`, `Plugin::init()` runs once. Typed accessors use `??=` to create and reuse services on demand.

- Admin requests register `Editor_Page` and `Post_List_Integration` hooks. The page receives the field registry, an `Editor_Query` with a language source, and an `Editor_Table_Renderer`.
- At priority 5 on `rest_api_init`, the plugin registers `Update_Controller` routes and the filters callback. Only the filters callback needs the editor page.
- The Abilities API category hook calls `Abilities_Registrar::register_categories()` directly. The abilities hook constructs the registrar with the same registry and updater as REST.
- The admin `init` hook registers the DataViews script module. The module data filter and Entity Actions API hook reuse `entity_actions()`.

## Console updates

`Console_Update_Client` handles `update_plugins_console.presswow.com`, `plugins_api` and `upgrader_pre_download`. It reads credentials when sending requests. Downloads require an HTTPS package on `console.presswow.com` matching the cached version and SHA-256 digest. The client disables redirects, verifies the temporary file and deletes failed downloads.

## Fields and queries

`Field_Registry` centralizes post-type exclusions and merges built-ins, visible taxonomies and `pwbulk_register_fields` contributions. A field's `post_types` allowlist takes precedence over `exclude_post_types`.

- Standard columns include title, excerpt, date, status, author, slug and taxonomies with `show_ui`. Title, excerpt, date, categories and tags start visible.
- Attachments start with thumbnail, alt text and caption. Users can also show title, description, date and slug.

The editor requires `edit_posts` and shows 100 records per page. Users without the post type's `edit_others_posts` capability see only their own records. Fixed selections use `post_ids`, preserve `post__in` order and hide filters.

`Editor_Query` defaults to `inherit` for attachments and published, draft, pending, scheduled, private and trashed records otherwise. Month options exclude auto-drafts and zero dates. Parent options load in batches of 100. The renderer limits taxonomy choices to 500 terms, guards against hierarchy cycles and adds any missing current authors to the initial 200 users.

Switching post types refreshes month, taxonomy and parent controls through `GET /pwbulk/v1/filters`. Rows stay visible until Apply Filters. Status and language carry over. Together, `fields[]` and `known_fields[]` distinguish hidden columns from new columns that should use their defaults.

## Language filtering

`Plugin::create_language_source()` returns a provider-independent `Language_Source`. It selects `MultiLanguage_Language_Source` when all PressWOW Multi-Language helpers are available. Otherwise `Neutral_Language_Source` passes queries through unchanged.

`pwbulk_lang` accepts a configured language code or `all`. Empty or unknown codes use the current context. Denied scopes return no records. Linked mode expands a selected parent to its translations in `post_parent__in`. Integrated mode keeps one record in the requested language context. Off mode uses ordinary WordPress records.

## Saving fields

`Update_Controller` and `Abilities_Registrar` check permissions and share `Post_Updater::get_update_field_schema()` and `Post_Updater::update_registered_field()`. The updater resolves the post, checks its type and looks up the registered field by key and storage type. Custom validation runs before sanitization.

- Post fields use a fixed allowlist. Status and author changes enforce post-type capabilities. Date edits require a valid date and update the GMT value.
- Taxonomies require `assign_terms` and save through `wp_set_object_terms()`.
- Select and multi-select meta enforce configured option keys. For `multi_select`, `operations` defaults to `['set']`. Fields must explicitly allow `add` or `remove`.

The updater applies `wp_slash()` to the post payload before `wp_update_post()` and to the meta key and value before `update_post_meta()` to preserve literal backslashes.

## Admin UI and assets

The column picker uses native `<details class="pwbulk-field-toggle">`. Hierarchical taxonomies and multi-select meta share a `.pwbulk-dropdown` with a Popover API panel (`popover="auto"`). PHP normalizes character rules into inclusive `[min, max]` ranges grouped by color in `data-character-recommendations`. A null maximum means no upper limit. WordPress generates pagination with `paginate_links()`.

Only `tools_page_pwbulk-editor` loads `assets/css/bulk-editor.css` (with `wp-theme`) and deferred `assets/js/bulk-editor.js`. The vanilla JavaScript uses `pwbulkSettings` and `fetch()` for saves, filters and Quick View. It cancels superseded requests and limits Quick View formatting to server-sanitized `<strong>` and `<br>` markup. The script has no dependencies. Native bubbling `input`, `change`, and `blur` events from integrations such as PressWOW AI (`presswow-ai`) trigger character-counter updates and single auto-saves; when `window.jQuery` exists, a small bridge also handles synthetic jQuery `change` and `blur` events from external plugins without duplicating native saves.
