---
# docs-prior-knowledge: Familiarity with the WordPress 7.2 Abilities API or WordPress REST API authentication.
# docs-task: Discover bulk-editable fields and update post fields, taxonomy terms, or post meta programmatically via the WordPress Abilities API or REST API.
# docs-goal: Make valid, properly authorized Abilities or REST requests and handle every returned error code.
# docs-scope: WordPress Abilities API category (presswow-bulkedit), presswow-bulkedit/list-fields and presswow-bulkedit/update-field (schemas, capabilities, permissions, REST exposure, annotations, examples); REST API namespace pwbulk/v1 (POST /update, GET /quick-view/{id}, GET /filters), authentication, payloads, responses, and complete WP_Error codes table.
# docs-out-of-scope: Registering custom fields via PHP filters (link to Custom fields, hooks, and constants).
title: Abilities API and REST API
order: 20
seo:
  description: WordPress Abilities API and pwbulk/v1 REST API reference for PressWOW Bulk Edit, including schemas, authentication, permissions, and error codes.
---

PressWOW Bulk Edit exposes programmatic access to bulk-editable fields and post updates through the WordPress 7.2 Abilities API and the `pwbulk/v1` REST API namespace. Both interfaces enforce WordPress user capabilities, validate registered fields, and reject unsupported post types.

To register custom post meta fields so they appear in both APIs, read about [Custom fields, hooks, and constants](./custom-fields-and-hooks.md).

## WordPress Abilities API

PressWOW Bulk Edit registers the `presswow-bulkedit` ability category (label: `PressWOW Bulk Edit`) on `wp_abilities_api_categories_init` and two abilities on `wp_abilities_api_init`. Both abilities set `meta.public` to `true` and `meta.show_in_rest` to `true`, so PHP code, agents, and WordPress Core Abilities REST endpoints can discover and invoke them.

### `presswow-bulkedit/list-fields`

Returns the available bulk-editable fields for a WordPress post type.

The following table lists the registration metadata and annotations for `presswow-bulkedit/list-fields`.

| Property | Value |
| --- | --- |
| Label | `List Bulk-Editable Fields` |
| Category | `presswow-bulkedit` |
| Required capabilities | `edit_posts` |
| Public and REST exposure | `meta.public = true`, `meta.show_in_rest = true` |
| Annotations | `readonly: true`, `destructive: false`, `idempotent: true` |

#### Input schema

The input schema accepts an object with `additionalProperties: false` and defaults to an empty object (`{}`). The following table describes the input parameter.

| Parameter | Type | Required | Default | Description |
| --- | --- | --- | --- | --- |
| `post_type` | `string` | No | `post` | Target post type slug. Empty values fall back to `post`. Unsupported or excluded post types return `invalid_post_type`. |

#### Output schema

The output schema returns an object with `additionalProperties: false`. The following table describes the output properties.

| Property | Type | Description |
| --- | --- | --- |
| `post_type` | `string` | Normalized target post type slug. |
| `fields` | `array` | List of field definition objects registered for `post_type`. Each object includes `name` (`string`), `key` (`string`), `type` (`string`), `field_type` (`string`), and `default` (`boolean`), plus any optional metadata such as `options`, `operations`, or `character_recommendations`. The ability strips any callable `validate` key before returning. |

#### Example

The following PHP snippet retrieves all bulk-editable fields for the `page` post type. Replace `page` with any supported post type slug.

```php
$ability = wp_get_ability( 'presswow-bulkedit/list-fields' );

if ( $ability ) {
	$result = $ability->execute(
		array(
			'post_type' => 'page',
		)
	);

	if ( ! is_wp_error( $result ) ) {
		// $result['post_type'] is 'page'.
		// $result['fields'] contains the registered field definitions without callable validators.
	}
}
```

### `presswow-bulkedit/update-field`

Updates a single post field, taxonomy term set, or registered post meta value for one post.

The following table lists the registration metadata and annotations for `presswow-bulkedit/update-field`.

| Property | Value |
| --- | --- |
| Label | `Update Bulk-Editable Field` |
| Category | `presswow-bulkedit` |
| Required capabilities | `edit_posts` |
| Permission check | Checks `edit_post` for the provided `post_id`; falls back to `edit_posts` when the caller omits `post_id`. |
| Public and REST exposure | `meta.public = true`, `meta.show_in_rest = true` |
| Annotations | `readonly: false`, `destructive: false`, `idempotent: true` |

#### Input schema

The input schema accepts an object with `additionalProperties: false`. The following table describes each input parameter.

| Parameter | Type | Required | Default | Description |
| --- | --- | --- | --- | --- |
| `post_id` | `integer` | Yes | None | Target post ID (`minimum: 1`). |
| `field_key` | `string` | Yes | None | Built-in post field key, taxonomy slug, or registered post meta key (`minLength: 1`). |
| `field_type` | `string` | Yes | None | Storage type: `post_field`, `taxonomy`, or `meta`. |
| `value` | scalar or `array` | Yes | None | New value (`string`, `integer`, `number`, `boolean`, `null`, or a flat array of those scalar types). |
| `operation` | `string` | No | `set` | Update mode for `multi_select` meta fields: `set`, `add`, or `remove`. Ignored for other field types. |

#### Output schema

The output schema returns an object with `additionalProperties: false`. The following table describes the output properties.

| Property | Type | Description |
| --- | --- | --- |
| `post_id` | `integer` | Updated post ID. |
| `field_key` | `string` | Updated field key, taxonomy slug, or meta key. |
| `field_type` | `string` | Storage type (`post_field`, `taxonomy`, or `meta`). |
| `updated` | `boolean` | Always `true` when the update succeeds. |

#### Example

The following PHP snippet updates the title of post `42` through the WordPress Abilities API. Replace `42` and the title string with your target post ID and value.

```php
$ability = wp_get_ability( 'presswow-bulkedit/update-field' );

if ( $ability ) {
	$result = $ability->execute(
		array(
			'post_id'    => 42,
			'field_key'  => 'post_title',
			'field_type' => 'post_field',
			'value'      => 'Quarterly product update',
		)
	);

	if ( ! is_wp_error( $result ) ) {
		// $result is [ 'post_id' => 42, 'field_key' => 'post_title', 'field_type' => 'post_field', 'updated' => true ].
	}
}
```

## REST API (`pwbulk/v1`)

PressWOW Bulk Edit registers three routes under the `pwbulk/v1` REST namespace on `rest_api_init`.

### Authentication

Every `pwbulk/v1` route requires an authenticated WordPress user with the required capability. You can authenticate with either of the following methods.

- **Cookie authentication:** For WordPress Admin and browser scripts, send the logged-in WordPress session cookies along with an `X-WP-Nonce` request header generated for the `wp_rest` action.
- **Application Passwords:** For external scripts and agents, send an `Authorization: Basic` header over HTTPS with a WordPress username and an Application Password. You do not need a nonce header.

### `POST /wp-json/pwbulk/v1/update`

Updates a single registered post field, taxonomy term set, or post meta value for a post.

#### Permissions

Requires `edit_post` for the requested `post_id`. If the current user cannot edit the post, or if `post_id` does not exist, the permission check returns HTTP `403` with error code `forbidden`.

#### Request body parameters

Send a JSON body or form-encoded body with the parameters in the following table.

| Parameter | Type | Required | Default | Description |
| --- | --- | --- | --- | --- |
| `post_id` | `integer` | Yes | None | Target post ID (`minimum: 1`). |
| `field_key` | `string` | Yes | None | Built-in post field key, taxonomy slug, or registered post meta key (`minLength: 1`). |
| `field_type` | `string` | Yes | None | Storage type: `post_field`, `taxonomy`, or `meta`. |
| `value` | scalar or `array` | Yes | None | New field value (`string`, `integer`, `number`, `boolean`, `null`, or a flat array of scalars). |
| `operation` | `string` | No | `set` | Operation for `multi_select` meta fields: `set`, `add`, or `remove`. |

#### Validation and capability rules

Both `POST /wp-json/pwbulk/v1/update` and `presswow-bulkedit/update-field` apply the following validation and capability checks before saving.

- **Supported post types:** Rejects post types where `show_ui` is `false` and the excluded Full Site Editing post types (`wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, and `wp_font_face`) with `invalid_post_type`.
- **Registered fields only:** Rejects any `(field_key, field_type)` pair that is not registered for the target post's post type. If the field defines a custom `validate` callback, that callback runs before sanitization and can return a custom `WP_Error`.
- **Post fields (`post_field`):** Accepts only `post_title`, `post_excerpt`, `post_content`, `post_date`, `post_status`, `post_author`, and `post_name`, and requires a scalar or `null` value.
  - `post_status`: Setting `publish`, `future`, or `private` requires the post type's `publish_posts` capability (`forbidden`). The value must match an allowed status option (`publish`, `draft`, `pending`, or `private`).
  - `post_author`: Requires the post type's `edit_others_posts` capability (`forbidden`). The target user ID must belong to an existing user with the post type's `edit_posts` capability (`invalid_author`).
  - `post_date`: Requires a non-empty date in `Y-m-d H:i:s` format or `Y-m-dTH:i` / `Y-m-d H:i` format. The handler replaces the `T` separator with a space and appends `:00` when seconds are missing. Invalid or empty dates return `invalid_date`. Valid updates write both `post_date` and `post_date_gmt`.
- **Taxonomies (`taxonomy`):** Requires the taxonomy's `assign_terms` capability (`forbidden`). Hierarchical taxonomies require a flat array of scalar term IDs, and the handler ignores non-positive IDs. Flat taxonomies require a scalar or `null` comma-separated string of term names.
- **Post meta (`meta`):** Validates payloads according to the field's input type.
  - `multi_select`: Requires a flat array of scalar or `null` values (`invalid_multi_select_value`). The `operation` must appear in the field's configured `operations` allowlist, which defaults to `['set']` (`invalid_multi_select_operation`). If `options` is non-empty, every value must match a key in `options` (`invalid_option`). `set` replaces the stored array, `add` appends unique values, and `remove` deletes matching values.
  - All other meta types: Require a scalar or `null` value (`invalid_value`). For `select` fields with a non-empty `options` map, the sanitized value must match a key in `options` (`invalid_option`).

#### Response

Returns HTTP `200` with the following JSON object on success.

```json
{
  "success": true,
  "post_id": 42,
  "field_key": "post_title"
}
```

#### Example

The following `curl` command updates the `post_title` of post `42` using an Application Password. Set the `WP_USER` and `WP_APP_PASSWORD` environment variables to your WordPress username and Application Password, and replace `example.com` and `42` with your site domain and post ID.

```bash
curl -X POST "https://example.com/wp-json/pwbulk/v1/update" \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{
    "post_id": 42,
    "field_key": "post_title",
    "field_type": "post_field",
    "value": "Quarterly product update"
  }'
```

### `GET /wp-json/pwbulk/v1/quick-view/{id}`

Returns the title and sanitized inline preview markup for a post.

#### Permissions

Requires `edit_post` for `{id}`. Returns HTTP `403` with error code `forbidden` if the caller lacks permission or if the post does not exist.

#### Path parameters

The following table describes the path parameter.

| Parameter | Type | Required | Description |
| --- | --- | --- | --- |
| `id` | `integer` | Yes | Target post ID (`minimum: 1`). |

#### Response

Returns HTTP `200` with a JSON object containing `title` and `content`. The endpoint converts headings (`<h1>` through `<h6>`) in `post_content` to `<strong>...</strong><br>`, strips all HTML except `<strong>` and `<br>`, and collapses sequences of three or more `<br>` tags to `<br><br>`.

```json
{
  "title": "Quarterly product update",
  "content": "<strong>Summary</strong><br>Release notes for the quarter."
}
```

#### Example

The following `curl` command fetches the quick view preview for post `42`. Set the `WP_USER` and `WP_APP_PASSWORD` environment variables to your WordPress username and Application Password, and replace `example.com` and `42` with your site domain and post ID.

```bash
curl "https://example.com/wp-json/pwbulk/v1/quick-view/42" \
  -u "$WP_USER:$WP_APP_PASSWORD"
```

### `GET /wp-json/pwbulk/v1/filters`

Returns refreshed filter bar HTML for the Bulk Editor screen in WordPress Admin.

:::note
This endpoint serves the WordPress Admin Bulk Editor UI when switching post types. External integrations should use `presswow-bulkedit/list-fields` to discover fields instead of parsing filter form HTML.
:::

#### Permissions

Requires `edit_posts`.

#### Query parameters

All query parameters are optional. The following table lists every accepted parameter.

| Parameter | Type | Description |
| --- | --- | --- |
| `pwbulk_type` | `string` | Target post type slug. Unsupported values fall back to `post`. |
| `post_status` | `string` | Selected post status (`publish`, `draft`, `pending`, `future`, `private`, `trash`, or empty for all statuses). |
| `pwbulk_lang` | `string` | Selected language code, `all`, or empty for the current language when PressWOW Multi-Language is active. |
| `fields[]` | `string[]` | Active column keys to preserve as hidden form inputs. |
| `known_fields[]` | `string[]` | Previously available column keys to preserve as hidden form inputs. |

#### Response

Returns HTTP `200` with a JSON object containing the rendered `<form>` markup in `html`.

```json
{
  "html": "<form method=\"get\" action=\"https://example.com/wp-admin/tools.php\" class=\"pwbulk-filters__form\">...</form>"
}
```

## Error codes

Both the WordPress Abilities API and the `pwbulk/v1` REST API return `WP_Error` objects on failure. Two error codes differ between the interfaces:

- Missing post: `post_not_found` in the Abilities API, `not_found` in the REST API.
- Unregistered field: `unknown_field` in the Abilities API, `invalid_field` in the REST API.

The following table lists every `WP_Error` code returned by PressWOW Bulk Edit, its HTTP status, and its trigger condition.

| Error code | HTTP status | Trigger condition |
| --- | --- | --- |
| `post_not_found` (Abilities) / `not_found` (REST) | `404` | The target `post_id` does not exist when the handler runs. On REST routes, the `edit_post` permission check runs first and returns `403` (`forbidden`) for non-existent post IDs. |
| `unknown_field` (Abilities) / `invalid_field` (REST) | `400` | The `(field_key, field_type)` pair is not registered for the target post's post type. |
| `invalid_post_type` | `400` | The post type does not exist, has `show_ui` disabled, or is an excluded Full Site Editing post type (`wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, `wp_font_face`). |
| `forbidden` | `403` | The caller lacks `edit_post` for the target post, lacks `publish_posts` when setting `post_status` to `publish`, `future`, or `private`, lacks `edit_others_posts` when changing `post_author`, or lacks `assign_terms` for the target taxonomy. |
| `invalid_field_type` | `400` | `field_type` is not `post_field`, `taxonomy`, or `meta`. |
| `invalid_post_field` | `400` | `field_key` is not one of the allowed post fields (`post_title`, `post_excerpt`, `post_content`, `post_date`, `post_status`, `post_author`, `post_name`). |
| `invalid_option` | `400` | A submitted `select` or `multi_select` value does not match any key in the field's non-empty `options` map. |
| `invalid_author` | `400` | The `post_author` ID does not match an existing user with the post type's `edit_posts` capability. |
| `invalid_value` | `400` | The payload type does not match the field: a non-scalar value for a scalar post field, flat taxonomy, or non-`multi_select` meta field, or a non-array value (or non-scalar element) for a hierarchical taxonomy. |
| `invalid_date` | `400` | The `post_date` value is empty or does not match a valid `Y-m-d H:i:s` (or `Y-m-d H:i` / `Y-m-dTH:i`) date and time. |
| `invalid_taxonomy` | `400` | The taxonomy slug in `field_key` is not a registered WordPress taxonomy. |
| `invalid_multi_select_value` | `400` | The value for a `multi_select` meta field is not an array or contains a non-scalar element. |
| `invalid_multi_select_operation` | `400` | The `operation` value is not in the `multi_select` field's allowed `operations` list (defaults to `['set']`). |

WordPress Core also returns `rest_invalid_param` (`400`) when a REST request omits a required parameter or violates argument schema constraints (such as `post_id` less than `1`, an empty `field_key`, or nested arrays in `value`). Custom `validate` callbacks registered through `pwbulk_register_fields` may return additional `WP_Error` codes.
