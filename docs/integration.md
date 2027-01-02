# Integration

Integrations register editable post meta, render controls after supported inputs, and call authenticated REST routes or Abilities without touching internal classes or `Language_Source`. Always keep Bulk Edit optional by checking `defined( 'PWBULK_VERSION' )` after `plugins_loaded`.

## Public Constants and Updates

| Constant | Value / Purpose |
| --- | --- |
| `PWBULK_VERSION` | Active plugin version and availability check |
| `PWBULK_FILE` | Entry file path |
| `PWBULK_PATH` | Plugin directory path |
| `PWBULK_URL` | Plugin directory URL |
| `PWBULK_BASENAME` | Plugin basename |

The plugin header declares `Update URI: https://console.presswow.com/plugins/presswow-bulkedit`. Consuming sites define `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` in `wp-config.php`. Requests authenticate over HTTPS against `console.presswow.com` (`update_plugins_console.presswow.com`, `plugins_api`, and `upgrader_pre_download`) with redirect blocking and SHA-256 verification against the cached update offer.

## Field Registration Filter

`pwbulk_register_fields` passes the current list and post-type slug to each callback.

```php
apply_filters( 'pwbulk_register_fields', array $fields, string $post_type ): array
```

Register only stored post meta keys (`field_type => 'meta'`) holding scalars or string arrays (no nested objects or repeaters).

| Key | Type | Required | Meaning |
| --- | --- | --- | --- |
| `name` | `string` | Yes | Column and toggle label |
| `key` | `string` | Yes | Stored post meta key |
| `type` | `string` | Yes | Input/sanitization type (`text`, `textarea`, `number`, `date`, `time`, `datetime`, `checkbox`, `select`, `multi_select`, `url`, `email`) |
| `field_type` | `string` | Yes | `'meta'` for external fields (`post_field`, `taxonomy`, `display` are built-in) |
| `default` | `bool` | Yes | Initial column visibility |
| `post_types` | `string[]` | No | Post-type allowlist (takes precedence over `exclude_post_types`) |
| `exclude_post_types` | `string[]` | No | Post-type denylist |
| `options` | `array<int\|string,string>` | For `select`, `multi_select` | Stored value => display label map |
| `operations` | `string[]` | No | `multi_select` allowlist of `set`, `add`, `remove`. Defaults to `['set']` |
| `empty_label` | `string` | No | Empty `multi_select` label |
| `validate` | `callable` | No | `fn( mixed $value, int $post_id, array $field_def ): true\|\WP_Error` run before sanitization |
| `character_recommendations` | `array` | No | Advisory length indicator for text-like fields (never blocks saves) |
| `ai` | `bool` | No | Opt-in flag read by PressWOW AI |
| `ai_prompt` | `string` | No | Inline prompt read by PressWOW AI |
| `ai_prompt_file` | `string` | No | Slash-prefixed PressWOW AI prompt file path relative to `WP_CONTENT_DIR` inside `wp-content/plugins` or `wp-content/themes` (`.md` optional) |
| `ai_skills` | `string[]` | No | Registered PressWOW AI skill slugs to inject during field generation |

For `select` and `multi_select`, a non-empty `options` map restricts values to its keys. Unknown values return `invalid_option`.

Send a flat array for `multi_select`. The request's `operation` defaults to `set` (replace the selection). The field's `operations` allowlist defaults to `['set']` if missing, malformed or empty after filtering. A valid list replaces that default. For example, `['add', 'remove']` permits adding or removing values and rejects an omitted operation with `invalid_multi_select_operation`.

### Register a select field

```php
add_filter(
	'pwbulk_register_fields',
	static function ( array $fields, string $post_type ): array {
		$fields[] = array(
			'name'       => __( 'Project Stage', 'my-plugin' ),
			'key'        => 'myplugin_project_stage',
			'type'       => 'select',
			'field_type' => 'meta',
			'default'    => false,
			'post_types' => array( 'project' ),
			'options'    => array(
				'briefing' => __( 'Briefing', 'my-plugin' ),
				'review'   => __( 'Review', 'my-plugin' ),
			),
			'validate'   => static function ( mixed $value, int $post_id, array $field_def ): true|\WP_Error {
				if ( ! in_array( $value, array( 'briefing', 'review' ), true ) ) {
					return new \WP_Error( 'invalid_stage', __( 'Choose a valid stage.', 'my-plugin' ), array( 'status' => 400 ) );
				}

				return true;
			},
		);

		return $fields;
	},
	10,
	2
);
```

### Character recommendations

For text fields, `character_recommendations` accepts an `optimal` label (string or `['label' => string]`) and `buckets` keyed by `red`, `yellow` or `green`. Each bucket holds rules with operators `lt`, `lte`, `gt`, `gte`, `eq` or `between`. For example, `['operator' => 'between', 'min' => 50, 'max' => 60]` includes both endpoints. PHP converts these rules to ranges for the editor.

## Field Input Action

```php
do_action( 'pwbulk_after_field_input', \WP_Post $post, array $field );
```

Fires for `post_field` types `text` and `textarea`, and `meta` types `text`, `textarea`, `number`, `date`, `time`, `datetime`, `url`, `email`, and `multi_select` (not `checkbox`, `select`, `taxonomy`, or `display`). Callbacks must escape their own HTML and enqueue companion assets only on `tools_page_pwbulk-editor`.

## WordPress Abilities API

Both abilities use category `presswow-bulkedit` (`wp_abilities_api_categories_init` / `wp_abilities_api_init`). Both expose REST access through `meta.public = true` and `meta.show_in_rest = true`.

| Ability | Required Capabilities | Permission | Input Schema (`additionalProperties: false`) | Output Schema | Annotations |
| --- | --- | --- | --- | --- | --- |
| `presswow-bulkedit/list-fields` | `edit_posts` | `edit_posts` | `{ post_type?: string }` (default `post`) | `{ post_type: string, fields: array }` (strips `validate`) | `readonly`, `idempotent`, non-destructive |
| `presswow-bulkedit/update-field` | `edit_posts` | `edit_post` for `post_id` (falls back to `edit_posts`) | `{ post_id (int >= 1), field_key, field_type (post_field\|taxonomy\|meta), value, operation? (set\|add\|remove) }` | `{ post_id: int, field_key: string, field_type: string, updated: bool }` | non-readonly, non-destructive, `idempotent` |

Error codes include `invalid_post_type`, `post_not_found`, `unknown_field`, `forbidden`, `invalid_field_type`, `invalid_post_field`, `invalid_option`, `invalid_value`, `invalid_date`, `invalid_multi_select_value`, and `invalid_multi_select_operation`.

## WordPress 7.2 DataViews Entity Action

Bulk Edit registers the action on `wp_entity_actions_api_init` for users with `edit_posts` across all `show_ui` post types except `wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, and `wp_font_face`.

The `presswow-bulkedit/open-in-bulk-edit` action uses origin `presswow-bulkedit`, entity kind `postType` and `supportsBulk: true`.

The script module `presswow-bulkedit/entity-actions` (`assets/js/entity-actions.js`) registers only on admin requests, receives `{ editorUrl }` via `script_module_data_presswow-bulkedit/entity-actions`, and opens `tools.php?page=pwbulk-editor&pwbulk_type=<type>&post_ids=<ids>`, skipping `trash` posts.

## REST Routes

Namespace `pwbulk/v1`. Cookie auth requires an `X-WP-Nonce` for `wp_rest`. Application passwords use HTTP Basic Auth without a nonce.

- `POST /wp-json/pwbulk/v1/update` requires `edit_post` for `post_id`, rejects excluded FSE post types (`invalid_post_type`), and enforces post-type `publish_posts` / `edit_others_posts`, taxonomy `assign_terms`, configured `options` / `operations` allowlists, non-empty `post_date`, and scalar payload rules. Body accepts required `post_id` (int >= 1), `field_key` (non-empty string), `field_type` (`post_field`, `taxonomy`, or `meta`), `value`, and optional `operation` (`set`, `add`, or `remove` for `multi_select`, default `set`). Returns `{ success: true, post_id, field_key }`. Missing posts and unregistered fields use `not_found` and `invalid_field` respectively.
- `GET /wp-json/pwbulk/v1/quick-view/{id}` requires `edit_post` for `id`. Returns `{ title, content }` with `content` sanitized to `<strong>` and `<br>`.
- `GET /wp-json/pwbulk/v1/filters` requires `edit_posts` and serves the admin UI only.

## Optional language filtering

Bulk Edit accesses languages through its internal `Language_Source` interface. With PressWOW Multi-Language available, it lists active languages with `pwmlang_get_languages( true )` and expands linked parents with `pwmlang_get_post_translations()`. Explicit queries set the `WP_Query` argument `language` inside `pwmlang_with_language()` or `pwmlang_with_all_languages()`. Denied scopes return no records.

If any required helper is unavailable, `Neutral_Language_Source` leaves WordPress queries unchanged and the editor omits the language selector.
