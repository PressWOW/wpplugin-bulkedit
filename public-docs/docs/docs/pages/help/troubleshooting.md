---
# docs-prior-knowledge: Uses PressWOW Bulk Edit in WordPress Admin.
# docs-task: Diagnose and resolve an issue encountered while opening, filtering, or saving in Bulk Editor.
# docs-goal: Identify the cause, apply the fix, and confirm the issue is resolved.
# docs-scope: Plain-language symptom headings with Cause, Fix, and Confirm covering red save flash, missing posts or media (author scope, inherit status, language scope, pagination), missing post types (FSE exclusions or show_ui), hidden filters in fixed-selection mode, missing language filter, restricted status options, dropdown term/author limits, and trashed items in DataViews.
# docs-out-of-scope: Generic WordPress server debugging or plugin development reference.
title: Troubleshooting
order: 10
seo:
  description: Diagnose and fix common issues in PressWOW Bulk Edit, including failed saves, missing posts or media, hidden filters, and capability limits.
---

Use this page to diagnose and resolve common issues when opening, filtering, or saving records in **Tools** > **Bulk Editor**.

## A cell flashes red and does not save

**Cause:** PressWOW Bulk Edit flashes a cell red for three seconds when the inline save request to `/wp-json/pwbulk/v1/update` fails. Common causes include an expired WordPress session, missing permissions for that post or field (such as changing **Author** without permission to edit other users’ posts, assigning taxonomy terms without term-assignment permission, or publishing without publish permission), an invalid date format or custom field validation error, a post deleted in another tab, or a security rule blocking the WordPress REST API. A red character counter under **Title** or **Excerpt** is advisory only and does not block saves.

**Fix:** Follow these steps to identify and clear the save error:

1. Reload **Tools** > **Bulk Editor** to refresh your WordPress session, then repeat the edit.
2. Check that the value matches the field format, such as a complete date and time in the **Date** column or an allowed choice in a custom select field.
3. Ask a site administrator to verify that your role can edit that record, publish items of that post type, change the author, or assign terms in that taxonomy.
4. If the cell still flashes red, open your browser developer tools **Network** tab, repeat the edit, and inspect the failed `update` request to read the HTTP status code and error message returned by WordPress.

**Confirm:** Edit the cell again and click outside the field (or press **Enter** in a single-line field). The cell flashes green, and reloading **Tools** > **Bulk Editor** shows the updated value.

## Posts, pages, or media items are missing from Bulk Editor

**Cause:** Bulk Editor hides records that do not match your user capabilities, active filters, or the current page slice:

- **Author scoping:** If your WordPress role does not have the `edit_others_posts` capability for the selected post type, Bulk Editor lists only records you authored.
- **Media status filter:** WordPress stores media items with the `inherit` status. When you select **Media** in **Post Type**, choosing any specific status (such as **Published** or **Draft**) instead of **All statuses** returns zero rows.
- **Language filter or denied scope:** When PressWOW Multi-Language is active, Bulk Editor defaults to **Current language**. Records in other languages do not appear until you switch the language filter. If PressWOW Multi-Language denies your account access to the selected language scope, Bulk Editor shows an empty table.
- **Pagination:** Bulk Editor displays up to 100 records per page, ordered from newest to oldest.

**Fix:** Check your active filters, pagination, and account permissions:

1. If you are editing **Media**, set the status dropdown to **All statuses** and select **Apply Filters**. For more about media workflows, see [Edit media alt text and captions](../guides/edit-media-metadata.md).
2. Reset the date, parent, and taxonomy dropdowns to their **All** options and select **Apply Filters**.
3. If PressWOW Multi-Language is active, choose the language you want or **All languages** in the language dropdown and select **Apply Filters**. If the table remains empty, ask a site administrator to check your language permissions in PressWOW Multi-Language.
4. Check the pagination bar at the top or bottom of the table (`Showing 1–100 of ... posts`) and select **Next** or a page number to view older records.
5. If only your own posts appear, ask a site administrator to assign a role that can edit other users’ posts for that post type.

**Confirm:** The missing records appear in the table, and the total count in the pagination bar matches the expected number of items.

## A post type does not appear in Bulk Editor

**Cause:** Bulk Editor lists only post types registered with `show_ui` set to `true`, and it excludes six WordPress Site Editor post types: `wp_block`, `wp_navigation`, `wp_template`, `wp_template_part`, `wp_font_family`, and `wp_font_face`. If a URL passes an unsupported post type in `pwbulk_type`, Bulk Editor falls back to **Posts**.

**Fix:** Check whether Bulk Editor excludes the post type or its registration hides it from WordPress Admin:

1. If you want to edit patterns, navigation menus, templates, template parts, or fonts, open **Appearance** > **Editor** instead of Bulk Editor.
2. If a custom post type from a theme or plugin is missing, ask a developer to confirm that its `register_post_type()` registration sets `show_ui` to `true`. For more about supported post types, see [Editor screen, entry points, and filters](../reference/editor-and-filters.md).

**Confirm:** Reload **Tools** > **Bulk Editor** and open the **Post Type** dropdown. The custom post type appears in the dropdown, and its admin list table displays the **Bulk Edit** view link.

## Filter controls disappeared after opening selected items

**Cause:** Opening Bulk Editor through the **Bulk Edit (PressWOW)** bulk action on a classic list table or through **Open in Bulk Edit** in WordPress DataViews passes a `post_ids` list in the URL. That opens *fixed-selection mode*, which hides the filter bar so the table stays locked to your selected records in their original order. **Field Selection** remains visible so you can still add or remove columns.

**Fix:** Exit fixed-selection mode to restore the filter bar:

1. In the WordPress Admin menu, select **Tools** > **Bulk Editor** to open the standard filtered view.
2. If you prefer to launch from a list table (such as **Posts** > **All Posts** or **Media** > **Library** in list view), select the **Bulk Edit** view link at the top of the list table instead of selecting rows and running **Bulk Edit (PressWOW)**.

**Confirm:** The URL no longer contains `post_ids`, and the filter bar with **Post Type**, status, date, and **Apply Filters** appears before **Field Selection**.

## The language filter does not appear

**Cause:** Bulk Editor shows the language dropdown only when PressWOW Multi-Language is active, the site has at least one active language, and Bulk Editor is not in fixed-selection mode.

**Fix:** Check your PressWOW Multi-Language configuration and editor mode:

1. Open **Plugins** in WordPress Admin and verify that **PressWOW Multi-Language** is active.
2. Open your PressWOW Multi-Language settings and confirm that the site has at least one active language.
3. If the address bar contains `post_ids`, open **Tools** > **Bulk Editor** directly to exit fixed-selection mode.

**Confirm:** Reload **Tools** > **Bulk Editor**. The language dropdown appears in the filter bar with **Current language**, **All languages**, and each active language. For more about language filtering, see [Filter records by language](../guides/filter-by-language.md).

## Published, Scheduled, or Private options are missing in the Status column

**Cause:** Bulk Editor limits the **Status** column based on your publishing capability and WordPress scheduling rules:

- If your role lacks the `publish_posts` capability for the selected post type (for example, a Contributor role), Bulk Editor removes **Published**, **Scheduled**, and **Private** from the **Status** dropdown and blocks publishing changes. You can switch between **Draft** and **Pending** (if a record already has another status, Bulk Editor keeps that current status visible in that row’s dropdown).
- For users who can publish, the **Status** dropdown lists **Published**, **Draft**, **Pending**, and **Private**. **Scheduled** appears only for records that already have a future publish date.

**Fix:** Adjust your role or schedule the post through its publish date:

1. If **Published** and **Private** are missing, ask a site administrator to grant your role the `publish_posts` capability for that post type (such as the Author or Editor role).
2. If you can publish and want to schedule a post, enter a future date and time in the **Date** column and set **Status** to **Published**, or select **Edit** in the **ID** column to schedule it in the WordPress editor.

**Confirm:** Reload **Tools** > **Bulk Editor**, open **Field Selection**, select the **Status** checkbox, and select **Update Columns**. The **Status** dropdown lists **Published**, **Draft**, **Pending**, and **Private**, and changing a row’s status flashes the cell green.

## Some categories, tags, or authors do not appear in dropdown menus

**Cause:** Bulk Editor caps dropdown query sizes to keep large tables responsive:

- **Taxonomy dropdowns:** Filter dropdowns for taxonomies and popover checklists for hierarchical taxonomies (such as **Categories**) load at most 500 terms, sorted alphabetically by name.
- **Author dropdown:** The **Author** column loads at most 200 users who have the `edit_posts` capability, sorted alphabetically by display name. Bulk Editor excludes users without `edit_posts` (such as Subscribers). If a post’s existing author falls outside the first 200 users, Bulk Editor still displays that author in that row so you do not lose the current assignment.

**Fix:** Use direct text input or the standard WordPress editor for items beyond the dropdown cap:

1. If a tag or other non-hierarchical term is missing from the filter dropdown and you want to assign it to a row, enter the term name directly in the comma-separated cell (such as the **Tags** column).
2. If a hierarchical term (such as a category beyond the first 500 terms alphabetically) or an author beyond the first 200 eligible users is missing from a cell dropdown, select **Edit** in that row’s **ID** column to open the standard WordPress editor in a new tab and assign the term or author there.
3. If a missing user should appear as an author, open **Users** in WordPress Admin and verify that the account has a role with the `edit_posts` capability (Contributor or higher).

**Confirm:** Save the term or author in the standard WordPress editor, then reload **Tools** > **Bulk Editor**. The assigned term or author appears in the row. For more about column types and limits, see [Fields, column types, and auto-save](../reference/fields-and-auto-save.md).

## Open in Bulk Edit does not appear for trashed items in DataViews

**Cause:** The WordPress DataViews entity action **Open in Bulk Edit** checks each item’s status and excludes items with the `trash` status. It also requires the `edit_posts` capability.

**Fix:** Restore the items first or open trashed records from Bulk Editor:

1. In DataViews, restore the trashed items, then open the item or bulk actions menu and select **Open in Bulk Edit**.
2. To review or edit trashed items without restoring them first, open **Tools** > **Bulk Editor**, choose the post type, set the status filter to **Trash**, and select **Apply Filters**.

**Confirm:** Restored items show **Open in Bulk Edit** in the DataViews actions menu, or trashed items load in **Tools** > **Bulk Editor** when filtered by **Trash**.
