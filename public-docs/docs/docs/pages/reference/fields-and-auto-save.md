---
# docs-prior-knowledge: Knows how to open Bulk Editor and toggle columns.
# docs-task: Look up every built-in column, every supported custom meta input type, character count recommendations, keyboard/popover behavior, conflict/error handling, undo behavior, and how inline auto-save works.
# docs-goal: Know exact defaults, valid values, validation/sanitization rules, save triggers, and storage behavior for every field type in Bulk Editor.
# docs-scope: 4-column tables (Setting | Default | Values and behavior | Effect) for built-in standard post type columns (Title, Excerpt, Date, Status, Author, Slug, Categories, Tags, custom taxonomies), built-in Media columns (Thumbnail, Alt Text, Caption, Title, Description, Date, Slug), and custom meta input types (text, textarea, number, date, time, datetime, checkbox, select, multi_select with set/add/remove operations, url, email); character count recommendations (built-in ranges for Title 50-60 and Excerpt 120-160, color thresholds, advisory only); keyboard and popover interactions (Enter key on single-line vs multi-line, Tab/blur, Escape / click-outside / horizontal scroll > 4px / window resize closing popovers); inline auto-save triggers, whitespace normalization, literal backslash preservation, request cancellation on superseded edits, error handling (3s red flash, WordPress value unchanged), undo behavior (no built-in undo button; browser undo works only before blur; edits persist immediately); PressWOW AI synthetic-event auto-save compatibility; data storage note (standard WordPress posts, terms, post meta; no plugin options or custom tables).
# docs-out-of-scope: PHP filter code for registering custom fields (link to ./developer/custom-fields-and-hooks.md) or REST/Abilities payloads (link to ./developer/abilities-and-rest-api.md).
title: Fields, column types, and auto-save
order: 20
seo:
  description: Reference for every built-in column, Media field, custom meta input type, character count indicator, and inline auto-save rule in PressWOW Bulk Edit.
---

PressWOW Bulk Edit displays editable columns based on the selected post type and any custom post meta fields registered for that post type. You can edit any cell inline and save without leaving the table. For screen controls, filters, column visibility, and user capabilities, see [Editor screen, entry points, and filters](./editor-and-filters.md).

## Built-in columns for posts, pages, and custom post types

Standard post types (posts, pages, and supported custom post types) share one set of built-in post columns plus any taxonomies registered for that post type with a visible admin interface. The **ID** column stays visible on the left side of the table; you cannot toggle it in **Field Selection**.

The following table lists every built-in column for standard post types, its initial visibility in **Field Selection**, its input behavior, and what saving it changes.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Title** (`post_title`) | Visible | Single-line text input with a live character counter targeting `50-60` characters. Replaces line breaks and repeated spaces with a single space and trims outer spaces on save. | Updates the record's post title. |
| **Excerpt** (`post_excerpt`) | Visible | Multi-line text area that grows to fit content, with a live character counter targeting `120-160` characters. Preserves line breaks. | Updates the record's excerpt. |
| **Date** (`post_date`) | Visible | Browser date-and-time picker (`YYYY-MM-DD HH:MM`). Requires a valid date and time; empty or invalid values fail validation. Seconds default to `:00` when omitted. | Updates both the local publish date and the GMT date. |
| **Status** (`post_status`) | Hidden | Dropdown with **Published** (`publish`), **Draft** (`draft`), **Pending** (`pending`), and **Private** (`private`). If you do not have the post type's `publish_posts` capability, you see only non-publishing statuses (**Draft** and **Pending**). Regardless of your role, if a record's existing status is outside your selectable options (such as **Scheduled**, **Trash**, or a publishing status you cannot assign), that current status stays visible in that row's dropdown. | Changes the record's post status. |
| **Author** (`post_author`) | Hidden | Dropdown listing up to 200 users with the `edit_posts` capability, sorted alphabetically by display name. If a record's existing author is outside that first 200, that author stays in the list as the selected option. Saving requires the post type's `edit_others_posts` capability. | Reassigns the record's author. |
| **Slug** (`post_name`) | Hidden | Single-line text input. Collapses line breaks and repeated spaces and trims outer spaces before WordPress sanitizes the slug. | Updates the record's URL slug. |
| **Categories** (`category`) | Visible (when supported) | Hierarchical checkbox popover showing up to 500 terms sorted alphabetically within each level with child indentation. Displays selected names separated by commas, or `—` when none are selected. Saving requires the taxonomy's `assign_terms` capability. | Replaces the record's assigned categories. |
| **Tags** (`post_tag`) | Visible (when supported) | Single-line text input with placeholder **Comma-separated terms**. Splits input on commas, trims whitespace around each term, ignores blank entries, and creates missing tags automatically. Saving requires the taxonomy's `assign_terms` capability. | Replaces the record's assigned tags. |
| **Custom taxonomies** | Hidden | Shown for every taxonomy attached to the post type with `show_ui` enabled. Hierarchical taxonomies use a checkbox popover (up to 500 terms); flat taxonomies use a comma-separated single-line text input. Saving requires the taxonomy's `assign_terms` capability. | Replaces the record's assigned terms for that taxonomy. |

## Built-in columns for Media

When you switch **Post Type** to **Media** (`attachment`), Bulk Editor replaces the standard column set with attachment-specific columns. If a site registers taxonomies for Media with `show_ui` enabled, those taxonomy columns also appear in **Field Selection**.

The following table lists every built-in Media column, its initial visibility, its input behavior, and what saving it changes.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Thumbnail** (`_thumbnail`) | Visible | Read-only preview rendered at the WordPress `thumbnail` size (up to 60px wide in the table), or a media-type icon for non-image files. Not editable. | Displays a visual preview for each attachment row. |
| **Alt Text** (`_wp_attachment_image_alt`) | Visible | Single-line text input stored in post meta. Collapses line breaks and repeated spaces and trims outer spaces on save. | Updates the attachment's alternative text used in image `alt` attributes. |
| **Caption** (`post_excerpt`) | Visible | Multi-line text area that grows to fit content. Preserves line breaks and shows no character counter. | Updates the attachment's caption. |
| **Title** (`post_title`) | Hidden | Single-line text input. Collapses line breaks and repeated spaces and trims outer spaces on save. Shows no character counter. | Updates the attachment's title. |
| **Description** (`post_content`) | Hidden | Multi-line text area that grows to fit content. Preserves line breaks. | Updates the attachment's description. |
| **Date** (`post_date`) | Hidden | Browser date-and-time picker. Requires a valid date and time. | Updates the attachment's local upload date and GMT date. |
| **Slug** (`post_name`) | Hidden | Single-line text input. Collapses line breaks and repeated spaces and trims outer spaces on save. | Updates the attachment's URL slug. |

## Custom meta input types

Plugins and themes can add custom post meta columns to Bulk Editor. To register custom fields in PHP, see [Custom fields, hooks, and constants](./developer/custom-fields-and-hooks.md). To read field definitions or update values programmatically, see [Abilities API and REST API](./developer/abilities-and-rest-api.md).

The following table lists every supported custom meta input type, its default value and save trigger, how it behaves in the table, and how WordPress stores the value.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| `text` | Empty; saves on blur or **Enter** | Single-line text input. Collapses line breaks and repeated spaces and trims outer spaces on save. Supports optional character count recommendations. | Stores a sanitized plain-text string in post meta. |
| `textarea` | Empty; saves on blur | Four-row text area that grows to fit content and preserves line breaks. Supports optional character count recommendations. | Stores a sanitized multi-line string in post meta. |
| `number` | `0` when non-numeric; saves on blur | Browser numeric input. Values with a decimal point save as floating-point numbers; whole numbers save as integers; non-numeric input saves as `0`. | Stores an integer or float in post meta. |
| `date` | Empty; saves on change | Browser date picker (`YYYY-MM-DD`). | Stores a sanitized date string in post meta. |
| `time` | Empty; saves on change | Browser time picker. | Stores a sanitized time string in post meta. |
| `datetime` | Empty; saves on change | Browser date-and-time picker. | Stores a sanitized date-time string in post meta. |
| `checkbox` | Unchecked (`false`); saves on change | Single checkbox control. | Stores a boolean (`true` when checked, `false` when cleared) in post meta. |
| `select` | First configured option; saves on change | Dropdown menu. When the field defines an options map, Bulk Editor accepts only configured keys and rejects unknown values. | Stores the selected option key as a string in post meta. |
| `multi_select` | Empty array (`—` or custom empty label); defaults to `set` operation; saves on checkbox change | Checkbox popover supporting `set`, `add`, and `remove` operations. When the field defines an options map, Bulk Editor accepts only configured keys. | Stores a deduplicated array of non-empty strings in post meta. |
| `url` | Empty; saves on blur | Browser URL input. Supports optional character count recommendations. | Stores a sanitized URL string in post meta. |
| `email` | Empty; saves on blur | Browser email input. Supports optional character count recommendations. | Stores a sanitized email address in post meta. |

### Multi-select operations

A `multi_select` column supports three operations:

- `set` (**Set exactly these values**): Replaces the record's stored values with the checked options. This is the default operation when a field does not declare an operation list.
- `add` (**Add these values**): Appends each checked option to the existing stored values without removing other values. Options already stored on the record are disabled so you cannot add duplicates.
- `remove` (**Remove these values**): Removes each checked option from the existing stored values and leaves other values intact. Options not stored on the record are disabled.

When a field allows only one operation, Bulk Editor hides the **Operation** selector and applies that operation automatically. When a field allows two or more operations, an **Operation** dropdown appears at the top of the popover. Switching the operation resets the checkboxes without sending a save request. After an **Add these values** or **Remove these values** save succeeds, the popover refreshes its disabled states and trigger label to match the updated values.

## Character count recommendations

Supported text inputs (`text`, `textarea`, `url`, and `email`) can display a live character counter under the field in `current/optimal` format, such as `54/50-60`. The counter updates as you type and announces changes politely to assistive technology.

:::note
Character count recommendations are advisory only. Bulk Editor never blocks a save when a value is outside the optimal range.
:::

Built-in character counters appear on **Title** and **Excerpt** for standard post types (Media **Title** and **Caption** do not show built-in counters). Custom meta fields can define their own target ranges through [Custom fields, hooks, and constants](./developer/custom-fields-and-hooks.md).

The following table lists the built-in character count ranges and color indicators.

| Field | Optimal label | Red range | Yellow range | Green range |
| --- | --- | --- | --- | --- |
| **Title** (`post_title`) | `50-60` | `0` or `61+` characters | `1-49` characters | `50-60` characters |
| **Excerpt** (`post_excerpt`) | `120-160` | `0` or `161+` characters | `1-119` characters | `120-160` characters |

## Inline auto-save behavior

PressWOW Bulk Edit saves each field independently in the background so you can move through rows without selecting a separate **Save** button.

- **Save triggers:** Text inputs, text areas, and custom `number`, `url`, and `email` inputs save when you leave the field (blur). Dropdowns (**Status**, **Author**, custom `select`), date and time pickers (**Date**, custom `date`, `time`, `datetime`), checkboxes, and popover checkboxes (**Categories**, hierarchical taxonomies, custom `multi_select`) save immediately when you change them.
- **Whitespace normalization:** Before saving single-line text inputs, Bulk Editor converts line breaks to spaces, collapses consecutive whitespace into one space, and trims leading and trailing spaces. Multi-line text areas preserve line breaks.
- **Unchanged values:** Bulk Editor compares the normalized value against the last saved value for that cell. If the value has not changed, Bulk Editor sends no request.
- **Superseded requests:** If you change the same field on the same record again while an earlier save request is still running, Bulk Editor cancels the earlier request and saves only the final value. Canceled requests do not trigger an error highlight.
- **Visual feedback:** A successful save highlights the table cell in light green for 1.5 seconds. A failed save (such as a custom validation error, an invalid date, missing permissions, or a network error) highlights the cell in light red for 3 seconds.

### Keyboard and popover interaction

The table supports keyboard navigation and automatic popover dismissal while you edit:

- **Enter key:** Pressing **Enter** inside a single-line text input (**Title**, **Slug**, **Alt Text**, **Tags**, flat taxonomies, and custom `text`) prevents a line break and moves focus out of the field to save immediately. Pressing **Enter** inside a multi-line text area (**Excerpt**, **Caption**, **Description**, and custom `textarea`) inserts a line break.
- **Tab navigation:** Pressing **Tab** moves focus to the next cell and triggers a blur save on text, numeric, URL, and email inputs.
- **Closing popovers:** Pressing **Escape**, clicking outside the panel, scrolling the table horizontally more than 4 pixels, or resizing the browser window closes an open taxonomy or `multi_select` popover.
- **Popover placement:** When fewer than 220 pixels remain under the trigger button and more room is available upward, the popover opens upward automatically.

### Conflict, error, and undo behavior

Bulk Editor has no built-in undo button or draft queue. Every accepted edit writes directly to WordPress. Browser undo (**Ctrl+Z** on Windows and Linux, **Cmd+Z** on macOS) works only while a text cell has focus.

When a save fails and the cell flashes red for 3 seconds, WordPress keeps the previous stored value. Reload the screen to restore the last saved value in the cell. Bulk Editor preserves literal backslashes in post fields and post meta on save.

### PressWOW plugin integrations

Other PressWOW plugins that register custom fields through `pwbulk_register_fields` (such as PressWOW SEO) appear as custom meta columns in **Field Selection**. When PressWOW AI is active on eligible fields, Bulk Editor automatically saves values written by PressWOW AI controls without sending duplicate requests.

## Data storage

PressWOW Bulk Edit stores no plugin options, creates no custom database tables, and registers no scheduled jobs. Every inline save writes directly to standard WordPress post fields, taxonomy term relationships, and post meta. If you deactivate or remove the plugin, all content edited through Bulk Editor remains intact in WordPress.
