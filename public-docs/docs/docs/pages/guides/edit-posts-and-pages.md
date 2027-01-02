---
# docs-prior-knowledge: Knows how to manage posts and pages in WordPress Admin.
# docs-task: Open posts or pages in Bulk Editor, filter the list, choose columns, edit fields inline, preview post content, and confirm changes saved.
# docs-goal: Complete an end-to-end bulk editing session on posts or pages and verify saved results.
# docs-scope: Opening from Tools > Bulk Editor, classic list tables, or WordPress 7.2 DataViews; filtering and Apply Filters; Field Selection and Update Columns; editing fields inline with auto-save feedback and character counters; Quick View; confirming saved changes.
# docs-out-of-scope: Exhaustive field tables (link to Reference), complete filter and permission reference (link to Reference), media-specific workflows (link to Edit media alt text and captions), or registering custom fields (link to Developer reference).
title: Edit posts and pages in bulk
order: 10
seo:
  description: Open posts or pages in PressWOW Bulk Edit, filter records, choose columns, edit fields inline with auto-save, and preview content with Quick View.
---

Use **Tools** > **Bulk Editor** in WordPress Admin to filter posts, pages, or custom post types, choose which fields appear as columns, and edit values inline with automatic saving.

## Prerequisites

Before you start, check these requirements:

- PressWOW Bulk Edit is active on your site.
- Your WordPress account has permission to edit posts (`edit_posts`). Accounts without permission to edit other users' posts see only their own records.

To edit image alt text, captions, and other Media Library metadata, see [Edit media alt text and captions](./edit-media-metadata.md). On multilingual sites using PressWOW Multi-Language, see [Filter records by language](./filter-by-language.md).

## Open posts or pages in Bulk Editor

Choose one of three ways to open records in Bulk Editor:

- **Tools menu:** In WordPress Admin, go to **Tools** > **Bulk Editor**. Bulk Editor opens **Posts** by default with the filter bar visible.
- **Classic list table:** Go to **Posts** > **All Posts**, **Pages** > **All Pages**, or any supported custom post type screen. Select the **Bulk Edit** link at the top of the table to open all records of that post type with filters enabled. To edit only specific rows, select their checkboxes, in the **Bulk actions** dropdown select **Bulk Edit (PressWOW)**, and select **Apply**.
- **WordPress 7.2 DataViews:** On a DataViews post or page list, select one or more non-trashed records and, from the actions menu, select **Open in Bulk Edit**.

![Posts list table in WordPress Admin with two posts selected, showing the Bulk Edit view link at the top of the table and Bulk Edit (PressWOW) selected in the Bulk actions dropdown](./bulk-editor-posts-list-launch.png)

:::note
When you open specific records through **Bulk Edit (PressWOW)** or **Open in Bulk Edit**, Bulk Editor opens in *fixed-selection mode*, hides the filter bar, and keeps rows in the order you selected. Open **Tools** > **Bulk Editor** directly whenever you need filters.
:::

## Filter records

If you opened Bulk Editor with the filter bar visible, narrow the table before editing:

1. In the post type dropdown (**Posts** by default), select **Posts**, **Pages**, or another supported post type. Bulk Editor refreshes the date, parent, and taxonomy dropdowns for that post type while keeping your current status, language, and table rows until you apply the filters.
2. Optional: Select an option in the status dropdown (**All statuses** by default) or the date dropdown (**All dates** by default), or, on hierarchical post types such as **Pages**, in the parent dropdown (**All parents** by default).
3. Optional: Select a term from a taxonomy dropdown such as **All Categories** or **All Tags**. Selecting a term in one taxonomy clears any other taxonomy dropdown so only one taxonomy filter applies at a time.
4. Select **Apply Filters**.

The table reloads with matching records, up to 100 per page. If no records match, Bulk Editor displays a message instead of the table. For details on every filter option, pagination, and permissions, read about [Editor screen, entry points, and filters](../reference/editor-and-filters.md).

![Bulk Editor screen on Posts displaying the filter bar, Field Selection checkboxes, and the spreadsheet table with Title, Excerpt, Date, Categories, and Tags columns plus character counters](./bulk-editor-overview.png)

## Choose visible columns

**Field Selection** appears open before the table so you can show only the columns you plan to edit. For posts, Bulk Editor selects **Title**, **Excerpt**, **Date**, **Categories**, and **Tags** by default. Optional built-in columns include **Status**, **Author**, and **Slug**, plus any custom taxonomies or registered custom fields.

1. In the **Field Selection** panel, select the checkboxes for the columns you want to display and clear the columns you want to hide.
2. Select **Update Columns**.

The table reloads with your selected columns while keeping your active filters or fixed selection. If you clear every checkbox and select **Update Columns**, Bulk Editor restores the default columns. Select the **Field Selection** header to collapse the panel and free vertical screen space.

## Edit fields inline

Bulk Editor has no Save button. Every edit writes directly to WordPress when you leave or change a field.

:::warning
Inline changes save immediately to WordPress and Bulk Editor has no built-in undo button. Browser undo (`Ctrl+Z` or `Cmd+Z`) works inside a text cell only before you leave that cell.
:::

Follow the editing behavior for each column type:

- For single-line text fields (**Title**, **Slug**, **Tags**), select the cell, enter your updated text, and press `Enter`, press `Tab`, or select outside the cell. Bulk Editor collapses line breaks into spaces on single-line fields. For **Tags** and other non-hierarchical taxonomies, enter comma-separated term names.
- For multi-line text fields (**Excerpt**), select the cell, enter your text (press `Enter` for line breaks), and press `Tab` or select outside the cell to save.
- For fields with character counters (**Title** at `50-60` and **Excerpt** at `120-160`), check the live counter under the field as you type. The counter turns green inside the range, yellow below it, and red at zero or above the maximum. Counters are advisory and never prevent saving.
- For dropdowns and dates (**Status**, **Author**, **Date**), select a new option or date value. Bulk Editor saves immediately on change. Available status options depend on your publishing permissions.
- For hierarchical taxonomies (**Categories**), select the cell button to open the checkbox popover, where child categories appear indented under their parent. Select or clear checkboxes to save immediately and update the button label. Press `Escape` or select outside the popover to close it.

![Open Categories checkbox popover on the first post row in Bulk Editor displaying parent categories and indented child categories](./bulk-editor-categories-popover.png)

When WordPress saves a change, the cell flashes green briefly. If a save fails, the cell flashes red and the stored value in WordPress remains unchanged. For every supported column type, validation rule, and auto-save detail, read about [Fields, column types, and auto-save](../reference/fields-and-auto-save.md). To add custom post meta columns, see [Custom fields, hooks, and constants](../reference/developer/custom-fields-and-hooks.md).

## Preview post content

Use **Quick View** when you need to read a post's body before writing an excerpt, title, or tags without leaving the table:

1. Point to or focus any row in the table to reveal the row actions under the **ID** column: **Edit**, **Trash**, **View**, and **Quick View**.
2. Select **Quick View**. A read-only panel opens directly under that row displaying the post content with formatted headings. If you hid the **Title** column, the panel also shows the post title at the top.
3. In the top-right corner of the panel, select the close (`×`) button, or select **Quick View** again, to close the preview.

![First post row in Bulk Editor showing the Edit, Trash, View, and Quick View row actions with the Quick View preview panel expanded beneath the row](./bulk-editor-quick-view.png)

## Confirm your changes saved

Verify that WordPress stored your edits before closing the tab:

1. Check that each edited cell flashed green after you left or changed the control. If a cell flashed red, see [Troubleshooting](../help/troubleshooting.md).
2. Reload the Bulk Editor page in your browser and confirm that your updated values appear in the table.
3. Optional: Under the **ID** column of an edited row, select **Edit** to inspect the record in the WordPress editor (opens in a new tab) or **View** to check the live post on your site (opens in a new tab).
