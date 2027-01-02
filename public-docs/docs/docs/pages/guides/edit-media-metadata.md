---
# docs-prior-knowledge: Knows how to upload and manage files in the WordPress Media Library.
# docs-task: Open Media items in Bulk Editor and update alt text, captions, titles, descriptions, dates, or slugs inline.
# docs-goal: Bulk-update image alt text and captions across multiple media items and verify the saved metadata in the Media Library.
# docs-scope: Opening Media from Media > Library list view, DataViews, or switching Post Type to Media; keeping All statuses selected for Media; toggling optional media columns; editing Alt Text and Caption inline with auto-save; confirming changes.
# docs-out-of-scope: Complete column reference table (link to Reference), general post filtering walkthrough (link to Edit posts and pages in bulk), or image file editing and resizing.
title: Edit media alt text and captions
order: 20
seo:
  description: Update alt text, captions, titles, descriptions, dates, and slugs for WordPress Media Library items inline with PressWOW Bulk Edit.
---

Update image alt text, captions, titles, descriptions, dates, and slugs across multiple WordPress Media Library items in **Tools** > **Bulk Editor** without opening each attachment screen. For general post and page filtering and editing workflows, read about [Edit posts and pages in bulk](./edit-posts-and-pages.md).

## Prerequisites

Before you edit media metadata in Bulk Editor, verify these requirements:

- Your site has uploaded files in **Media** > **Library**.
- Your WordPress account has permission to edit posts and the media items you want to update. If your role cannot edit other users' posts, Bulk Editor lists only media items you uploaded.

## Open Media items in Bulk Editor

You can open media items from **Media** > **Library**, from WordPress DataViews, or directly inside **Tools** > **Bulk Editor**.

### From Media > Library list view

Classic list-table view links and bulk actions appear in list view, not in grid view.

1. In WordPress Admin, open **Media** > **Library**. If grid view is active, switch to **List view**.
2. Choose one of the following options:
   - To load all editable media items, select the **Bulk Edit** link at the top of the table.
   - To load only specific files, select the checkboxes next to those items, select **Bulk Edit (PressWOW)** in the **Bulk actions** dropdown, and select **Apply**.

Selecting **Bulk Edit (PressWOW)** opens Bulk Editor in *fixed-selection mode*, which hides the filter bar and keeps the selected files in the order you chose.

### From WordPress DataViews

Use this method to open media items selected in a WordPress DataViews list.

1. Open a WordPress DataViews list for media items.
2. Select one or more non-trashed media items, then select **Open in Bulk Edit**.

Bulk Editor opens in fixed-selection mode with only your selected media items.

### From Tools > Bulk Editor

Use this method when you want to filter media items by upload month or custom media taxonomy.

1. In WordPress Admin, open **Tools** > **Bulk Editor**.
2. In the **Post Type** dropdown, select **Media**. Bulk Editor refreshes the date and taxonomy filter dropdowns for Media while keeping the current table rows until you apply your filters.
3. Leave the status dropdown set to **All statuses**.
4. Optional: Select an upload month in the date dropdown, or if your site registers media taxonomies, select a term in a custom media taxonomy dropdown.
5. Select **Apply Filters**.

The table reloads with your media items and switches **Field Selection** to the Media columns.

:::note
Keep the status dropdown set to **All statuses** when editing Media. WordPress stores uploaded media files with the `inherit` status, so selecting **Published**, **Draft**, or another post status returns no media items.
:::

![Tools > Bulk Editor set to Media with All statuses selected, Field Selection showing Thumbnail, Alt Text, and Caption selected alongside optional Title, Description, Date, and Slug checkboxes, and three media rows displaying thumbnails with editable alt text and caption fields.](./bulk-editor-media-view.png)

## Show or hide Media columns

By default, Bulk Editor displays the **ID**, **Thumbnail**, **Alt Text**, and **Caption** columns for Media. You can add optional **Title**, **Description**, **Date**, and **Slug** columns from **Field Selection**.

1. In the **Field Selection** panel, select the checkboxes for any additional columns you want to edit.
2. Clear the checkboxes for any columns you want to hide.
3. Select **Update Columns**.

The table reloads with your selected columns and keeps your active Media filters. If you clear every checkbox and select **Update Columns**, Bulk Editor restores the default Media columns (**Thumbnail**, **Alt Text**, and **Caption**).

For the complete list of Media columns, input types, and validation rules, read about [Fields, column types, and auto-save](../reference/fields-and-auto-save.md).

## Edit Alt Text, Caption, and other fields inline

Bulk Editor saves each field to WordPress when you finish editing the cell. **Thumbnail** is read-only and helps you identify each image while you write metadata.

:::warning
Inline edits save directly to WordPress with no built-in undo button. Browser undo (`Ctrl+Z` or `Cmd+Z`) works only while your cursor remains inside the edited cell before you leave it.
:::

1. In the **Alt Text** cell for a media item, enter concise descriptive text for the image.
2. Press `Enter`, press `Tab`, or select another cell to save. Single-line fields (**Alt Text**, **Title**, and **Slug**) collapse line breaks and extra spaces on save.
3. In the **Caption** cell, enter the caption text. Press `Enter` inside **Caption** or **Description** to insert a line break, then press `Tab` or select outside the cell to save.
4. Optional: If you enabled **Date**, choose a new date and time. Date cells save automatically when the value changes.
5. Watch the cell highlight to confirm that WordPress saved the value.

A brief green highlight confirms that WordPress saved your change. A red highlight indicates that the save failed and the stored value in WordPress remains unchanged; check your connection or permissions and try again.

## Verify your changes in Media > Library

Confirm that WordPress stored the updated metadata before you finish.

1. In WordPress Admin, open **Media** > **Library**, or in Bulk Editor, hold the pointer over a row's **ID** and select **Edit** to open that attachment in a new tab.
2. Select one of the media items you updated to open its attachment details.
3. Confirm that **Alternative Text**, **Caption**, and any optional fields you edited (**Title**, **Description**, **Date**, or **Slug**) display the new values.

If media items are missing from Bulk Editor or a cell fails to save, see [Troubleshooting](../help/troubleshooting.md).
