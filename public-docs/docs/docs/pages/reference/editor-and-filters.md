---
# docs-prior-knowledge: Familiar with WordPress Admin screens and user roles.
# docs-task: Look up every way to open Bulk Editor, every filter control, column visibility behavior, row actions, pagination, post-type support, and required capabilities.
# docs-goal: Understand the exact behavior, defaults, and limits of every Bulk Editor screen control.
# docs-scope: Entry points (Tools > Bulk Editor, classic list view link and Bulk Edit (PressWOW), WordPress 7.2 DataViews Open in Bulk Edit), fixed-selection mode (post_ids), 4-column table (Setting, Default, Values and behavior, Effect) of all filter controls, dynamic filter refresh on Post Type change, Field Selection and Update Columns behavior, pagination and sorting (100/page, date DESC or post__in, no search box or column sort), row actions including Quick View, supported vs excluded post types, PressWOW plugin integrations (Multi-Language, AI, custom meta columns), capability/permission matrix, and no plugin settings screen.
# docs-out-of-scope: Individual field input types and auto-save mechanics (link to Fields, column types, and auto-save), or PHP, REST, and Abilities contracts (link to Developer reference).
title: Editor screen, entry points, and filters
order: 10
seo:
  description: Reference for PressWOW Bulk Edit entry points, filter controls, Field Selection, pagination, row actions, supported post types, and permissions.
---

PressWOW Bulk Edit adds a spreadsheet view in WordPress Admin for filtering, inspecting, and editing posts, pages, custom post types, and media items inline. For every built-in column, custom meta input type, and auto-save rule, see [Fields, column types, and auto-save](./fields-and-auto-save.md). For PHP hooks, REST endpoints, and WordPress Abilities API contracts, see [Developer reference](./developer/index.md).

## Entry points

You can open Bulk Editor in three ways across WordPress Admin:

- **Tools** > **Bulk Editor** (`/wp-admin/tools.php?page=pwbulk-editor`): Available to any user with the `edit_posts` capability. Opens in normal filter mode with **Post Type** set to **Posts**.
- **Classic list tables**: Available on **Posts**, **Pages**, every supported custom post type, and **Media** > **Library** in list view. PressWOW Bulk Edit adds two controls to each list table.
  - **Bulk Edit** view link at the top of the table: Opens Bulk Editor in normal filter mode for that post type.
  - **Bulk Edit (PressWOW)** in the **Bulk actions** dropdown: Select one or more rows, select **Bulk Edit (PressWOW)**, and select **Apply** to open those records in fixed-selection mode. On **Posts**, **Pages**, and custom post types, if you select **Apply** with no rows selected, WordPress redirects back to the list table and does not open Bulk Editor. Select at least one row, or use the **Bulk Edit** view link at the top of the table to open all records with filters. On **Media** > **Library** in list view, if you select **Apply** with no rows selected, Bulk Editor opens in normal filter mode.
- **WordPress 7.2 DataViews**: Users with the `edit_posts` capability see the **Open in Bulk Edit** entity action on every supported post type. The action works for both single items and bulk selections, opens the chosen records in fixed-selection mode, and skips any item with the `trash` status.

## Fixed-selection mode

When you launch Bulk Editor from **Bulk Edit (PressWOW)** or **Open in Bulk Edit**, WordPress passes a comma-separated `post_ids` parameter in the URL and opens the screen in *fixed-selection mode*.

In fixed-selection mode, Bulk Editor applies the following behavior:

- Bulk Editor hides the filter bar so your table stays locked to the chosen records.
- Records appear in the exact selection order (`post__in`) rather than newest first.
- **Field Selection**, row actions, and pagination remain active and preserve the `post_ids` list across column updates and page changes.
- Author scoping still applies if your role lacks the post type’s `edit_others_posts` capability.

To leave fixed-selection mode and restore the filter bar, open **Tools** > **Bulk Editor** directly.

## Filter controls

In normal filter mode, the filter bar appears above **Field Selection** and controls which records load into the table.

![Bulk Editor screen switched to Pages, displaying the filter bar with Post Type, All statuses, All dates, All parents, and Apply Filters above the expanded Field Selection panel and Update Columns button.](./bulk-editor-filters-and-columns.png)

When you change **Post Type**, Bulk Editor calls `GET /wp-json/pwbulk/v1/filters` to refresh **Filter by date**, **Filter by parent**, and any taxonomy dropdowns for the newly chosen post type. Your current **Filter by status** and **Filter by language** selections stay intact, and the visible table rows do not change until you select **Apply Filters**. While the filter bar refreshes, it dims briefly and returns keyboard focus to **Post Type** when finished.

The following table lists every control in the filter bar, its default value, its valid values and behavior, and its effect on the table.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Post Type** (`pwbulk_type`) | **Posts** (`post`) | Lists every post type registered with `show_ui` enabled except the six excluded Site Editor post types. Invalid or unsupported values fall back to **Posts**. Changing this dropdown refreshes date, parent, and taxonomy dropdowns dynamically without reloading table rows. | Sets the post type queried when you select **Apply Filters**. |
| **Filter by status** (`post_status`) | **All statuses** | Offers **All statuses**, **Published** (`publish`), **Draft** (`draft`), **Pending** (`pending`), **Scheduled** (`future`), **Private** (`private`), and **Trash** (`trash`). Invalid values fall back to **All statuses**. With **All statuses** selected, **Media** queries `inherit` attachments and all other post types query the six listed statuses, excluding `auto-draft`. | Limits the table to records with the selected status. On **Media**, selecting any specific status returns zero rows because WordPress stores attachments with the `inherit` status. |
| **Filter by date** (`m`) | **All dates** | Lists `Month Year` options (`YYYYMM`) present for the selected post type, ordered newest first, excluding `auto-draft` records and zero dates (`0000-00-00 00:00:00`). Refreshes when you change **Post Type**. | Limits the table to records published in the chosen month and year. |
| **Filter by language** (`pwbulk_lang`) | **Current language** | Appears only when PressWOW Multi-Language is active with at least one active language. Offers **Current language**, **All languages** (`all`), and each active language. Invalid language codes fall back to **Current language**. Denied language scopes return zero records. | Scopes the table to the active admin language, all active languages, or one selected language. |
| **Filter by parent** (`pwbulk_parent`) | **All parents** | Appears only for hierarchical post types (such as **Pages**). Offers **All parents**, **Top level only** (`top`, matching `post_parent = 0`), and every parent that has at least one non-`auto-draft`, non-`trash` child of that post type. Bulk Editor orders parent options by `menu_order` ascending then `title` ascending, loads them in batches of 100, and does not scope them by author. Untitled parents appear as `(no title) #<ID>`. In PressWOW Multi-Language linked mode, selecting a parent expands to all translations of that parent. Refreshes when you change **Post Type**. | Limits the table to top-level records or direct children of the chosen parent (and its linked translations when active). |
| **Taxonomy filters** (`taxonomy`, `term`) | **All &lt;Taxonomy Name&gt;** | Renders one dropdown for each `show_ui` taxonomy attached to the post type that has at least one term. Each dropdown shows up to 500 terms sorted hierarchically (alphabetically within each level) with indentation for child terms and each term’s count as `(N)`. Only one taxonomy filter can be active at a time: selecting a term in one dropdown resets all other taxonomy dropdowns. Refreshes when you change **Post Type**. | Limits the table to records assigned to the selected taxonomy term. |
| **Apply Filters** | Submit button | Submits the filter form as a `GET` request while preserving your current column selections (`fields[]` and `known_fields[]`). | Reloads the table from page 1 using the selected filters. |

:::note
On **Media**, keep **Filter by status** set to **All statuses**. WordPress stores media attachments with the `inherit` status, so selecting **Published** or any other specific status returns zero rows.
:::

## Column visibility in Field Selection

**Field Selection** is a native collapsible panel (`<details>`) directly above the table. It starts open by default so you can see all available columns for the current post type immediately.

- **Available checkboxes**: Lists every field registered for the current post type, including built-in fields, attached `show_ui` taxonomies, and custom post meta fields. The **ID** column stays fixed on the left side of the table and does not appear in **Field Selection**.
- **Update Columns**: Reloads the table with your selected columns while preserving all active filters and any `post_ids` list in fixed-selection mode.
- **Clearing every checkbox**: If you clear every checkbox and select **Update Columns**, Bulk Editor restores the post type’s default visible columns.
- **Switching post types**: Bulk Editor passes both your visible columns (`fields[]`) and all columns that existed on the previous post type (`known_fields[]`). Columns you explicitly hid stay hidden on the new post type if they exist there, columns you enabled stay visible if they exist there, and columns new to the target post type (such as **Thumbnail** and **Alt Text** when switching from **Posts** to **Media**) use their default visibility.

For the default visibility and input behavior of every column, see [Fields, column types, and auto-save](./fields-and-auto-save.md).

## Sorting, search, and pagination

Bulk Editor uses fixed record ordering and server-side pagination to keep large tables responsive.

- **Sorting**: Normal filter mode sorts records by publish date descending (`date DESC`, newest first). Fixed-selection mode preserves the exact `post__in` order of the selected IDs. Bulk Editor does not offer column-header sorting.
- **Search**: Bulk Editor does not include a free-text search box. To bulk edit records matching a keyword search, search and select them in the classic list table or WordPress 7.2 DataViews, then open them with **Bulk Edit (PressWOW)** or **Open in Bulk Edit**.
- **Pagination**: Bulk Editor shows 100 records per page and renders pagination bars both above and below the table.
  - When all matching records fit on one page, the bar displays `<N> posts`.
  - When records span multiple pages, the bar displays `Showing <start>–<end> of <total> posts` with `« Prev`, page number links, and `Next »`.
  - When no records match, Bulk Editor displays `No posts found matching your filters.`
  - Every pagination link preserves your active filters, `post_ids` selection, and column visibility parameters (`fields[]` and `known_fields[]`).

## Row actions and inline previews

The fixed **ID** column on the left of each row displays the numeric post ID and four row actions that appear when you hold the pointer over a row or move keyboard focus into it.

- **ID link**: Opens the full WordPress editor for the record in a new tab when you have permission to edit it; otherwise displays the ID as plain text.
- **Edit**: Opens the full WordPress editor in a new tab. Shown only when you can edit the record.
- **Trash**: Moves the record to Trash using WordPress’s standard delete action. Shown only when you can delete the record.
- **View**: Opens the record’s frontend permalink in a new tab when a permalink exists.
- **Quick View**: Toggles a read-only inline preview row directly under the record so you can inspect post content without leaving the table.

When you select **Quick View**, Bulk Editor runs the following steps:

1. Bulk Editor requests the record’s content and shows `Loading...` until the preview arrives (or `Could not load preview.` if the request fails).
2. Bulk Editor converts headings (`<h1>` through `<h6>`) to bold text followed by a line break, and keeps only `<strong>` and `<br>` tags while collapsing three or more consecutive `<br>` tags into two.
3. If the **Title** (`post_title`) column is hidden, Bulk Editor displays the record’s title in bold at the top of the preview.

To collapse the preview, select the **Close** button (`×`, labeled `Close preview`) or select **Quick View** on the row again.

## Supported and excluded post types

PressWOW Bulk Edit supports every WordPress post type registered with `show_ui` set to `true`, including **Posts**, **Pages**, **Media**, and custom post types registered by themes or plugins.

Bulk Editor excludes six WordPress Site Editor post types from the editor screen, classic list-table actions, DataViews actions, and API updates:

- `wp_block` (Synced patterns)
- `wp_navigation` (Navigation menus)
- `wp_template` (Site Editor templates)
- `wp_template_part` (Site Editor template parts)
- `wp_font_family` (Font Library families)
- `wp_font_face` (Font Library font faces)

## PressWOW plugin integrations and storage

PressWOW Bulk Edit works standalone with WordPress Core and integrates automatically with other active PressWOW plugins:

- **PressWOW Multi-Language**: Adds the **Filter by language** dropdown when at least one active language is configured, and expands **Filter by parent** selections in linked mode to all translations of the selected parent. For details, see [Filter records by language](../guides/filter-by-language.md).
- **PressWOW AI**: Adds inline AI generation controls next to supported text inputs and triggers Bulk Editor’s auto-save automatically when generated text is inserted.
- **Custom meta columns**: Other PressWOW plugins (such as PressWOW SEO) and third-party plugins can register custom post meta columns that appear in **Field Selection** alongside built-in columns. To register custom columns, see [Developer reference](./developer/index.md).

PressWOW Bulk Edit has no standalone plugin settings page, stores no WordPress options or saved per-user column preferences, creates no custom database tables, and schedules no background jobs. Filter and column selections stay in the URL query string so you can bookmark or share a filtered view.

## WordPress capabilities and permissions

PressWOW Bulk Edit enforces standard WordPress capabilities for accessing the screen, listing rows, viewing previews, and saving inline changes.

The following table lists each WordPress capability that PressWOW Bulk Edit checks and what it controls.

| Capability | Scope | Effect in Bulk Editor |
| --- | --- | --- |
| `edit_posts` | Admin screen, filter refresh, DataViews | Required to access **Tools** > **Bulk Editor**, refresh filter dropdowns when switching **Post Type**, and see the WordPress 7.2 DataViews **Open in Bulk Edit** action. Also determines which users appear in the **Author** dropdown (up to 200 users). |
| Post type `edit_others_posts` | Row listing and **Author** column | Required to see records authored by other users and to change a record’s **Author**. Users without it see only their own records in the table (including in fixed-selection mode) and cannot reassign **Author** (`403` error). **Filter by parent** options remain visible across authors. |
| `edit_post` (for each record) | Inline edits, **ID** / **Edit** links, and **Quick View** | Required to show clickable **ID** and **Edit** links, save any inline field change for that record, and load **Quick View** (`403` error if missing). |
| Post type `publish_posts` | **Status** column | Required to select or save **Published** (`publish`), **Scheduled** (`future`), or **Private** (`private`). Users without it see only non-publishing statuses (plus the record’s existing status if outside that list) and cannot save a publishing status (`403` error). |
| Taxonomy `assign_terms` | Taxonomy columns | Required for each taxonomy to save changes in hierarchical checkbox popovers or flat comma-separated term inputs (`403` error if missing). |
| `delete_post` (for each record) | **Trash** row action | Controls whether the **Trash** action appears in the row actions for that record. |
