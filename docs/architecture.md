# Architecture

## Plugin Shape and Composition

`presswow-bulkedit.php` defines `PWBULK_VERSION`, `PWBULK_FILE`, `PWBULK_PATH`, `PWBULK_URL`, and `PWBULK_BASENAME`, retains `pwbulk_*` compatibility wrappers, and delegates requirement checks, Composer autoloading, boot (`plugins_loaded`), Console update registration (`init`), and lifecycle hooks to generated `src/Generated/Plugin_Kernel.php` and `src/Generated/Console_Update_Client.php`. Update registration runs before Composer so a failed WordPress check or missing `vendor/autoload.php` still registers updates without a fatal error. Regenerate the kernel from the workspace root with `scripts/sync-plugin-kernel` and verify with `scripts/audit-plugin-kernel`.

`src/Plugin.php` enforces idempotent `init()` execution (`private bool $initialized = false;`), omits `load_plugin_textdomain()` because no `.mo` files ship (relying on WordPress JIT translation loading), and wires request-specific service graphs via manual dependency injection with no frontend graph:

- `is_admin()`: instantiates data services (`Field_Registry`, `Post_Updater`), `Language_Source`, `Editor_Query`, `Editor_Table_Renderer`, `Editor_Page`, and `Post_List_Integration`.
- `rest_api_init` (priority 5): instantiates `Update_Controller` and registers `GET pwbulk/v1/filters` via `Editor_Page::register_filters_route()` so REST requests neither register admin menu hooks nor construct `Editor_Page` / `Language_Source` until `/pwbulk/v1/filters` is called.
- `wp_abilities_api_categories_init` calls static `Abilities_Registrar::register_categories()` directly; `wp_abilities_api_init` lazily instantiates `Abilities_Registrar`.
- `init` registers the `presswow-bulkedit/entity-actions` script module only when `is_admin()`; `script_module_data_*` and `wp_entity_actions_api_init` lazily instantiate `Entity_Actions`.

## Console Update Flow

The plugin header sets `Update URI: https://console.presswow.com/plugins/presswow-bulkedit`. `Console_Update_Client` reads `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` only when dispatching requests (`update_plugins_console.presswow.com` and `plugins_api`) and leaves non-false filter values untouched. `upgrader_pre_download` accepts only HTTPS package URLs on `console.presswow.com` matching the cached `new_version` and single `sha256` parameter, streams to a temp file with redirects disabled, verifies SHA-256, deletes failed downloads, and returns sanitized `WP_Error` codes without credentials or server paths.

## Field Registry and Built-in Sets

`Field_Registry` defines `EXCLUDED_POST_TYPES` (`wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, `wp_font_face`) shared by `Editor_Page`, `Post_List_Integration`, `Entity_Actions`, `Update_Controller`, and `Abilities_Registrar`. `Field_Registry` returns built-in fields merged with `show_ui` taxonomy fields and fields from `pwbulk_register_fields`, then filters by `post_types` (allowlist, takes precedence) or `exclude_post_types` (denylist):

- Standard post types default to `post_title` (text, default `true`, optimal `50-60`), `post_excerpt` (textarea, default `true`, optimal `120-160`), `post_date` (datetime, default `true`), `post_status` (select: `publish`, `draft`, `pending`, `private`, default `false`), `post_author` (select, default `false`), `post_name` (text, default `false`), and `show_ui` taxonomies (`category` and `post_tag` default `true`; `taxonomy_hierarchical` or `taxonomy_flat`).
- `attachment` uses a dedicated built-in set: `_thumbnail` (`field_type: display`, `type: thumbnail`, default `true`), `_wp_attachment_image_alt` (`field_type: meta`, `type: text`, default `true`), `post_excerpt` (Caption, default `true`), and `post_title`, `post_content` (Description), `post_date`, and `post_name` (default `false`).

`pwbulk_after_field_input` fires on `post_field` (`text`, `textarea`; not `datetime` or `select`) and `meta` (`text`, `textarea`, `number`, `date`, `time`, `datetime`, `url`, `email`, `multi_select`; not `checkbox`, `select`, `taxonomy`, or `display`).

## Admin Screen, Querying, and State Carry-Over

The editor lives at `tools.php?page=pwbulk-editor&pwbulk_type=<type>` (`edit_posts` capability, `$per_page = 100`), linked from post-list views, bulk actions (`pwbulk_edit`), and the `presswow-bulkedit/open-in-bulk-edit` DataViews entity action. Users lacking `$post_type_obj->cap->edit_others_posts` are restricted to `$args['author'] = get_current_user_id()`. Fixed-post mode (`post_ids=...`) hides filters and orders by `post__in`.

Filter, table, and query behavior:

- Status (`post_status`): empty value queries `inherit` for `attachment`, or `publish`, `draft`, `pending`, `future`, `private`, and `trash` for other post types; a chosen status queries that exact status.
- Months (`Editor_Query::get_available_months()`): excludes `auto-draft` and `0000-00-00 00:00:00` draft rows and orders distinct `(year, month)` pairs with `ORDER BY year DESC, month DESC`.
- Hierarchical parent (`pwbulk_parent`): accepts `''`, `'top'` (`post_parent = 0`), or a numeric ID. The parent dropdown (`Editor_Query::get_parent_options()`) queries distinct non-trashed/non-auto-draft parent IDs, loads matching parents in bounded paginated `WP_Query` batches (`100` per batch with `no_found_rows => true` and post meta/term caches disabled) ordered by `menu_order` and `title`, and is intentionally not author-scoped.
- Post-type switching calls internal admin helper `GET pwbulk/v1/filters` (`edit_posts`) to update taxonomy, month, and parent controls immediately while preserving the current table rows until Apply Filters runs. Month, taxonomy, term, and parent reset across types; status, language, `fields[]`, and `known_fields[]` carry over.
- Column resolution uses hidden `fields[]` and `known_fields[]` inputs preserved across filter, field-toggle, pagination, and post-type-switch AJAX state: checked fields stay on, deselected `known_fields[]` stay off, fields new to the switched post type (absent from `known_fields[]`) use their `default` flag, and hand-built URLs without `known_fields[]` intersect `fields[]` with available columns.
- `Editor_Table_Renderer` uses cached `get_the_terms()` inside post loops, shares bounded `get_terms()` queries (`TAXONOMY_TERMS_LIMIT = 500`) with `Editor_Page` taxonomy filter dropdowns, guards `sort_terms_hierarchically()` with a `$visited` cycle set, queries `get_users()` with `'fields' => array( 'ID', 'display_name' )` while prepending missing current authors above the 200 cap via `get_userdata()`, hides `publish`/`future`/`private` status options when the current user lacks `$post_type_obj->cap->publish_posts`, and memoizes character-recommendation configs/attributes per field key per `render()` call.

## Multilingual Filtering Boundary

`Plugin::create_language_source()` selects PressWOW Multi-Language first (when `MultiLanguage_Language_Source::is_available()` reports all required public helpers), Polylang second (`Polylang_Language_Source::is_available()`), and neutral fallback last, isolating provider APIs behind `Language_Source`. When configured languages exist, `pwbulk_lang` accepts `''` (current context), `'all'`, or a configured slug (invalid slugs fall back to current context).

PressWOW Multi-Language uses the `language` `WP_Query` argument inside `pwmlang_with_language()` or authorized `pwmlang_with_all_languages()`, returning an empty query if scope access is denied. In linked mode, a selected parent expands `post_parent__in` across `pwmlang_get_post_translations()`. Integrated mode has no translation map, so parent filtering stays on the single ID while localized fields evaluate in explicit language context; off-mode objects behave as ordinary posts. Polylang uses `lang` (`lang => ''` for all) and `pll_get_post_translations()`.

## Save Flow, Quick View, and Browser Assets

`POST pwbulk/v1/update` and the `presswow-bulkedit/update-field` ability check `edit_post` for the target post, enforce `Field_Registry::is_supported_post_type()`, and reject unregistered fields for `$post->post_type`. `Post_Updater` runs optional `validate` callbacks before sanitizing:

- `post_field`: restricted to `post_title`, `post_excerpt`, `post_content`, `post_date`, `post_status` (enforces `$post_type_obj->cap->publish_posts` for `publish`, `future`, and `private`), `post_author` (enforces `$post_type_obj->cap->edit_others_posts` and a target user with `$post_type_obj->cap->edit_posts`), and `post_name`. Non-scalar values on scalar fields and empty `post_date` strings are rejected (`invalid_value` / `invalid_date`); valid `post_date` values accept `YYYY-MM-DDTHH:MM` (appending `:00` when shorter than 19 chars), validate `Y-m-d H:i:s`, and write `edit_date => true` with `post_date_gmt`.
- `taxonomy`: enforces `$taxonomy_obj->cap->assign_terms`, validates scalar/array shapes by taxonomy type, and persists via `wp_set_object_terms()`.
- `meta`: rejects non-scalar values on scalar fields, enforces configured `options` allowlists on `select` and `multi_select`, and enforces configured `operations` allowlists (`set`, `add`, `remove`) on `multi_select`.

`GET pwbulk/v1/quick-view/{id}` (`edit_post`) replaces `<h1>`..`<h6>` headings with `<strong>...</strong><br>`, filters via `wp_kses()` allowing only `<strong>` and `<br>`, and collapses 3+ consecutive breaks to `<br><br>`. Multiple quick-view panels (max-width `850px`) may remain open; the panel header shows `title` only when `post_title` is inactive.

Single-line text fields and flat taxonomy tags (`.pwbulk-field--tags`) render as `<textarea class="pwbulk-field pwbulk-field--singleline" rows="1">`; pressing Enter blurs instead of inserting newlines, a single blur handler on `textarea.pwbulk-field` strips `[\r\n]+` and collapses multi-spaces before saving, and textareas auto-grow to `scrollHeight` (`overflow: hidden; resize: none`). `assets/js/bulk-editor.js` aborts stale `GET pwbulk/v1/filters` requests on rapid post-type switches, syncs `known_fields[]` into `.pwbulk-field-toggle__form`, and escapes Quick View UI/i18n strings with `.text()` and `.attr()`.

`pwbulk-editor` CSS (depending on `wp-theme` tokens while keeping semantic save-flash and character-count colors) and JS (`jquery`, localized `pwbulkSettings`, `defer`) enqueue only on `tools_page_pwbulk-editor`. ES script module `presswow-bulkedit/entity-actions` (`assets/js/entity-actions.js`) registers on `init` only for admin requests with `editorUrl` via `script_module_data_presswow-bulkedit/entity-actions`. All JS and CSS are static (`npm run build` is an intentional no-op).

## Storage, Lifecycle, and Coding Standards

Bulk Edit stores no persistent plugin options, custom database tables, or scheduled cron hooks, so no `uninstall.php` is needed; edited data remains in WordPress core posts, terms, and metadata. Both `pwbulk_activate()` and `pwbulk_deactivate()` are clean no-ops without `flush_rewrite_rules()`. `phpcs.xml.dist` enables `WordPress.WP.I18n` for text domain `'presswow-bulkedit'` and excludes `WordPress.Files.FileName` to retain PSR-4 filenames (`WordPress-Docs` is not enabled), and `phpstan.neon.dist` enables `treatPhpDocTypesAsCertain: false` at level 6.
