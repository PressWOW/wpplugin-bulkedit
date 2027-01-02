---
# docs-prior-knowledge: WordPress plugin development with PHP hooks and post meta.
# docs-task: Register custom post meta fields in Bulk Editor, render controls after field inputs, integrate with DataViews or PressWOW AI, and configure plugin or update constants.
# docs-goal: Implement a working integration without referencing internal plugin classes.
# docs-scope: Availability check (PWBULK_VERSION after plugins_loaded); pwbulk_register_fields filter with complete key table, validation, multi_select operations, character_recommendations schema, PressWOW AI keys, and runnable examples; pwbulk_after_field_input action and jQuery synthetic event bridge; WordPress 7.2 DataViews entity action and script module; public PHP constants and optional PressWOW Console update constants; storage and public identifiers.
# docs-out-of-scope: REST endpoints and Abilities API schemas (link to Abilities API and REST API) or internal service classes.
title: Custom fields, hooks, and constants
order: 10
seo:
  description: Register custom post meta fields with pwbulk_register_fields, use pwbulk_after_field_input, integrate with DataViews, and configure PressWOW Bulk Edit constants.
---

Use the PHP hooks, DataViews entity action, and constants in PressWOW Bulk Edit to expose custom post meta columns, add inline field controls, and configure optional updates. For programmatic field discovery and updates over HTTP or the WordPress Abilities API, read about [Abilities API and REST API](./abilities-and-rest-api.md).

## Check plugin availability

Treat PressWOW Bulk Edit as an optional dependency by checking whether `PWBULK_VERSION` is defined after `plugins_loaded`. Running the check on `init` or on `plugins_loaded` at a priority higher than `10` guarantees that PressWOW Bulk Edit has loaded before your integration registers its hooks.

The following code registers your field filter only when PressWOW Bulk Edit is active. Replace `myplugin_register_bulk_fields` with your callback function name.

```php title="availability-check.php"
add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! defined( 'PWBULK_VERSION' ) ) {
			return;
		}

		add_filter( 'pwbulk_register_fields', 'myplugin_register_bulk_fields', 10, 2 );
	},
	20
);
```

## Register custom fields with `pwbulk_register_fields`

PressWOW Bulk Edit calls the `pwbulk_register_fields` filter when building the column list for a post type. Your callback receives the array of field definitions and the current post-type slug, and it must return an array of field definitions.

```php
apply_filters( 'pwbulk_register_fields', array $fields, string $post_type ): array
```

Register only stored post meta keys (`'field_type' => 'meta'`) that hold scalar values or flat arrays of strings. Nested objects and repeater structures are not supported.

The following table lists every supported key in a field definition array.

| Key | Type | Required | Description |
| --- | --- | --- | --- |
| `name` | `string` | Yes | Display label for the column header and **Field Selection** checkbox. |
| `key` | `string` | Yes | Stored post meta key for custom fields. |
| `type` | `string` | Yes | Input control and sanitization type: `text`, `textarea`, `number`, `date`, `time`, `datetime`, `checkbox`, `select`, `multi_select`, `url`, or `email`. |
| `field_type` | `string` | Yes | Storage type. Use `'meta'` for custom fields. Built-in values are `post_field`, `taxonomy`, and `display`. |
| `default` | `bool` | Yes | Whether the column starts visible before a user customizes **Field Selection**. |
| `post_types` | `string[]` | No | Allowlist of post-type slugs where the field appears. Takes precedence over `exclude_post_types`. |
| `exclude_post_types` | `string[]` | No | Denylist of post-type slugs where the field is hidden. Ignored when `post_types` is set as an array. |
| `options` | `array<int\|string, string>` | For `select` and `multi_select` | Map of stored values to display labels. When non-empty, updates reject keys outside this map with `invalid_option`. |
| `operations` | `string[]` | No | Allowlist of `multi_select` update operations: `set`, `add`, and `remove`. Defaults to `array( 'set' )`. |
| `empty_label` | `string` | No | Trigger label shown for an empty `multi_select` cell. Defaults to `—`. |
| `validate` | `callable` | No | Custom validation callback run before sanitization. |
| `character_recommendations` | `array` | No | Advisory character-count indicator configuration for `text`, `textarea`, `url`, and `email` fields. Never blocks saves. |
| `ai` | `bool` | No | Opt-in flag read by PressWOW AI to enable field generation. |
| `ai_prompt` | `string` | No | Inline prompt read by PressWOW AI when generating field values. |
| `ai_prompt_file` | `string` | No | Slash-prefixed PressWOW AI prompt file path relative to `WP_CONTENT_DIR` inside `wp-content/plugins` or `wp-content/themes` (`.md` extension optional). |
| `ai_skills` | `string[]` | No | List of registered PressWOW AI skill slugs to inject when generating field values. |

### Validate values before sanitization

Provide a `validate` callable when a field requires business rules beyond standard sanitization or the `options` allowlist. PressWOW Bulk Edit invokes the callback with the raw submitted value before sanitizing or saving it.

```php
fn( mixed $value, int $post_id, array $field_def ): true|\WP_Error
```

Return a `WP_Error` instance to cancel the update and return that error to the editor, REST API, or Abilities API caller. Include `array( 'status' => 400 )` (or another HTTP status code) in the error data when you want a specific REST status. Return `true` when the value is valid.

### Configure `multi_select` operations

A `multi_select` field stores a flat, deduplicated array of non-empty strings in post meta. Every update request includes an `operation` parameter that defaults to `set`, which replaces the stored array with the submitted values.

Use the `operations` key to restrict which operations a field accepts:

- If `operations` is omitted, malformed, or empty after invalid entries are removed, the allowlist defaults to `array( 'set' )`.
- If `operations` contains one or more valid entries (`set`, `add`, `remove`), that list replaces the default. For example, setting `'operations' => array( 'add', 'remove' )` allows adding or removing items and rejects an omitted `operation` with `invalid_multi_select_operation`.
- When a field allows more than one operation, Bulk Editor displays an **Operation** selector inside the cell popover.

### Configure `character_recommendations`

The `character_recommendations` array adds an advisory `current/optimal` counter below `text`, `textarea`, `url`, and `email` inputs. Counter colors never prevent a field from saving.

The configuration accepts two keys:

- `optimal`: A non-empty string label (such as `'50-60'`) or an array with a `'label'` string key (`array( 'label' => '50-60' )`). If you omit `optimal`, Bulk Editor derives the label from the first range in the `green` bucket.
- `buckets`: An associative array keyed by `'red'`, `'yellow'`, and `'green'`. Each bucket contains a list of rule arrays. Bulk Editor evaluates buckets in key order and applies the first matching color.

The following table lists the supported rule operators for each bucket entry.

| Operator | Required keys | Normalized inclusive range | Notes |
| --- | --- | --- | --- |
| `lt` | `value` (or `max`) | `0` to `value - 1` | Requires `value > 0`. |
| `lte` | `value` (or `max`) | `0` to `value` | Matches zero through `value`. |
| `gt` | `value` (or `min`) | `value + 1` to unbounded | Matches values strictly above `value`. |
| `gte` | `value` (or `min`) | `value` to unbounded | Matches `value` and higher. |
| `eq` | `value` | `value` to `value` | Matches an exact character count. |
| `between` | `min` and `max` | `min` to `max` | Includes both endpoints. |

You can omit `operator` and use shorthand keys instead: `min` and `max` infer `between`, `min` alone infers `gte`, `max` alone infers `lte`, and `value` alone infers `eq`.

### Example: Register a validated `select` field

The following code registers a custom `select` meta field for a `project` post type with an `options` allowlist and a `validate` callback. Replace `myplugin_project_stage`, `project`, and `my-plugin` with your meta key, post type, and text domain.

```php title="register-select-field.php"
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
				'launched' => __( 'Launched', 'my-plugin' ),
			),
			'validate'   => static function ( mixed $value, int $post_id, array $field_def ): true|\WP_Error {
				if ( 'launched' === $value && 'publish' !== get_post_status( $post_id ) ) {
					return new \WP_Error(
						'unpublished_launch',
						__( 'Publish the project before setting the stage to Launched.', 'my-plugin' ),
						array( 'status' => 400 )
					);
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

### Example: Register a `multi_select` field with `add` and `remove`

The following code registers a `multi_select` meta field that allows editors to add or remove distribution channels without replacing unrelated entries. Replace `myplugin_channels` and `my-plugin` with your meta key and text domain.

```php title="register-multi-select-field.php"
add_filter(
	'pwbulk_register_fields',
	static function ( array $fields, string $post_type ): array {
		$fields[] = array(
			'name'        => __( 'Channels', 'my-plugin' ),
			'key'         => 'myplugin_channels',
			'type'        => 'multi_select',
			'field_type'  => 'meta',
			'default'     => false,
			'post_types'  => array( 'post', 'page' ),
			'empty_label' => __( 'No channels', 'my-plugin' ),
			'operations'  => array( 'add', 'remove' ),
			'options'     => array(
				'newsletter' => __( 'Newsletter', 'my-plugin' ),
				'partner'    => __( 'Partner feed', 'my-plugin' ),
				'archive'    => __( 'Archive', 'my-plugin' ),
			),
		);

		return $fields;
	},
	10,
	2
);
```

### Example: Register a text field with character recommendations and PressWOW AI metadata

The following code registers a short summary meta field with a `120-160` character recommendation and PressWOW AI prompt metadata. Replace `myplugin_summary`, `/plugins/my-plugin/prompts/summary.md`, `brand-guidelines`, and `my-plugin` with your own values.

```php title="register-text-field-recommendations.php"
add_filter(
	'pwbulk_register_fields',
	static function ( array $fields, string $post_type ): array {
		$fields[] = array(
			'name'                      => __( 'Summary', 'my-plugin' ),
			'key'                       => 'myplugin_summary',
			'type'                      => 'textarea',
			'field_type'                => 'meta',
			'default'                   => false,
			'exclude_post_types'        => array( 'attachment' ),
			'character_recommendations' => array(
				'optimal' => '120-160',
				'buckets' => array(
					'red'    => array(
						array( 'operator' => 'eq', 'value' => 0 ),
						array( 'operator' => 'gt', 'value' => 160 ),
					),
					'yellow' => array(
						array( 'operator' => 'between', 'min' => 1, 'max' => 119 ),
					),
					'green'  => array(
						array( 'operator' => 'between', 'min' => 120, 'max' => 160 ),
					),
				),
			),
			'ai'                        => true,
			'ai_prompt_file'            => '/plugins/my-plugin/prompts/summary.md',
			'ai_skills'                 => array( 'brand-guidelines' ),
		);

		return $fields;
	},
	10,
	2
);
```

## Render controls after inputs with `pwbulk_after_field_input`

Use the `pwbulk_after_field_input` action to output custom buttons, indicators, or helper controls directly after supported cell inputs.

```php
do_action( 'pwbulk_after_field_input', \WP_Post $post, array $field );
```

The action fires for the following field combinations:

- `post_field` types: `text` and `textarea`.
- `meta` types: `text`, `textarea`, `number`, `date`, `time`, `datetime`, `url`, `email`, and `multi_select`.

The action does not fire for `checkbox`, `select`, `taxonomy`, `display`, or `post_field` `datetime` (`post_date`) cells.

Follow three integration rules when using this hook:

1. **Escape all output.** PressWOW Bulk Edit outputs hook markup directly inside the table cell without post-filtering. Escape every attribute and text node in your callback.
2. **Scope companion assets.** Enqueue your scripts and styles on `admin_enqueue_scripts` only when `$hook_suffix === 'tools_page_pwbulk-editor'`.
3. **Trigger auto-save after programmatic updates.** When your script updates a `.pwbulk-field` input value, dispatch a native `input` event followed by `blur` (for `textarea`, `text`, `url`, `email`, and `number` inputs) or `change` (for `select`, `date`, `time`, `datetime-local`, and `checkbox` inputs). You must dispatch native `input` and `change` events with `{ bubbles: true }` so delegated listeners on `document` receive them, update character counters, and trigger auto-save. For example, use `new Event( 'input', { bubbles: true } )` or `new Event( 'change', { bubbles: true } )`. If your script uses jQuery to trigger synthetic `change` or `blur` events on `.pwbulk-field`, PressWOW Bulk Edit includes a compatibility listener on `document` that handles synthetic jQuery events without duplicating native saves.

The following code adds a helper button after `myplugin_summary` cells and enqueues a companion script only on the Bulk Editor screen. Replace `myplugin_summary`, `myplugin-bulk-helper`, and the script URL with your own values.

```php title="after-field-input.php"
add_action(
	'pwbulk_after_field_input',
	static function ( \WP_Post $post, array $field ): void {
		if ( 'meta' !== ( $field['field_type'] ?? '' ) || 'myplugin_summary' !== ( $field['key'] ?? '' ) ) {
			return;
		}

		printf(
			'<button type="button" class="button-link myplugin-fill-summary" data-post-id="%d">%s</button>',
			absint( $post->ID ),
			esc_html__( 'Generate summary', 'my-plugin' )
		);
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook_suffix ): void {
		if ( 'tools_page_pwbulk-editor' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'myplugin-bulk-helper',
			plugins_url( 'assets/bulk-helper.js', __FILE__ ),
			array(),
			'1.0.0',
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
);
```

## WordPress 7.2 DataViews entity action

PressWOW Bulk Edit registers a WordPress 7.2 DataViews entity action so editors can open one or more selected items directly in fixed-selection mode.

The following table lists the public DataViews registration identifiers and behavior.

| Property | Value |
| --- | --- |
| Registration hook | `wp_entity_actions_api_init` |
| Action ID | `presswow-bulkedit/open-in-bulk-edit` |
| Origin | `presswow-bulkedit` |
| Entity kind | `postType` |
| Bulk support | `supportsBulk: true` |
| Required capability | `edit_posts` |
| Script module ID | `presswow-bulkedit/entity-actions` (registered on `init` for admin requests only) |
| Script module data filter | `script_module_data_presswow-bulkedit/entity-actions` (provides `editorUrl`) |

PressWOW Bulk Edit registers the action for every post type with `show_ui => true` except six excluded block-editor post types: `wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, and `wp_font_face`.

At runtime, the action skips records with status `trash` or an invalid numeric ID. For eligible records, it navigates to `tools.php?page=pwbulk-editor&pwbulk_type=<post_type>&post_ids=<ids>`. You can customize the base editor URL by filtering `script_module_data_presswow-bulkedit/entity-actions` and modifying the `editorUrl` key.

## Public PHP constants

PressWOW Bulk Edit defines five public constants in its main plugin file.

| Constant | Type | Value |
| --- | --- | --- |
| `PWBULK_VERSION` | `string` | Installed plugin version string; also used for availability checks. |
| `PWBULK_FILE` | `string` | Absolute path to the main plugin file. |
| `PWBULK_PATH` | `string` | Absolute path to the plugin directory with a trailing slash. |
| `PWBULK_URL` | `string` | URL to the plugin directory with a trailing slash. |
| `PWBULK_BASENAME` | `string` | WordPress plugin basename (`presswow-bulkedit/presswow-bulkedit.php`). |

### Optional PressWOW Console update constants

PressWOW Bulk Edit declares `Update URI: https://console.presswow.com/plugins/presswow-bulkedit`. Defining `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` is optional and required only for automated updates from `https://console.presswow.com`.

Add both constants to `wp-config.php` when you want WordPress to check for and install updates from PressWOW Console. Replace `example-user` and `example-license-key` with your PressWOW Console credentials.

```php title="wp-config.php"
define( 'PW_CONSOLE_USER', 'example-user' );
define( 'PW_CONSOLE_LICENSE', 'example-license-key' );
```

## Storage and public identifiers

PressWOW Bulk Edit writes every edit directly to standard WordPress posts, taxonomy term relationships, and post meta. It registers no custom post types, no custom taxonomies, no WordPress options, no custom database tables, and no scheduled jobs.

The following table summarizes the public screen and API identifiers exposed by PressWOW Bulk Edit.

| Identifier | Value | Purpose |
| --- | --- | --- |
| Admin screen hook suffix | `tools_page_pwbulk-editor` | Hook suffix for scoping admin scripts and styles to **Tools** > **Bulk Editor**. |
| Admin page slug | `pwbulk-editor` | Query parameter value for `tools.php?page=pwbulk-editor`. |
| Abilities API category | `presswow-bulkedit` | Category for registered WordPress Abilities API entries. |
| REST API namespace | `pwbulk/v1` | Namespace for Bulk Editor REST endpoints. |

For complete input schemas, output schemas, authentication requirements, and error codes, read about [Abilities API and REST API](./abilities-and-rest-api.md).
