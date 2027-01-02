---
# docs-prior-knowledge: Uses PressWOW Multi-Language on a multilingual WordPress site and knows the basic Bulk Editor workflow from Edit posts and pages in bulk.
# docs-task: Filter posts, pages, or custom post types by language in Bulk Editor and understand how parent filtering interacts with linked, integrated, and off modes.
# docs-goal: Edit records in a single language or across all active languages without accidentally modifying the wrong translation.
# docs-scope: PressWOW Multi-Language prerequisite; using Current language, All languages, or a specific language; parent page filtering in linked mode, integrated mode, and off mode; denied language scope behavior.
# docs-out-of-scope: Configuring PressWOW Multi-Language itself or internal PHP interfaces.
title: Filter records by language
order: 30
seo:
  description: Filter posts, pages, and custom post types by language in PressWOW Bulk Edit when PressWOW Multi-Language is active.
---

Filter posts, pages, and custom post types by language in **Tools** > **Bulk Editor** so you can edit one language or all active languages without modifying the wrong translation.

## Prerequisites

Before you filter records by language, verify these requirements:

- PressWOW Multi-Language is active on your site with at least one active language configured. When PressWOW Multi-Language is inactive or has no active languages, Bulk Editor omits the language dropdown.
- You know how to open Bulk Editor, choose columns, and save inline edits. For the full editing workflow, read about [Edit posts and pages in bulk](./edit-posts-and-pages.md).

:::note
Bulk Editor hides the entire filter bar, including the language dropdown, when it opens in fixed-selection mode from **Bulk Edit (PressWOW)** or **Open in Bulk Edit**. Open **Tools** > **Bulk Editor** directly to filter by language.
:::

## Filter the table by language

Follow these steps to narrow the Bulk Editor table to one language or expand it to every active language:

1. In WordPress Admin, open **Tools** > **Bulk Editor**.
2. In the **Post Type** dropdown, select the post type you want to edit, such as **Posts** or **Pages**. Bulk Editor refreshes the date, parent, and taxonomy dropdowns for that post type and keeps your selected status and language.
3. In the language dropdown (set to **Current language** by default), select **Current language**, **All languages**, or a specific language.
   - **Current language**: Shows records for the active WordPress Admin language context in PressWOW Multi-Language.
   - **All languages**: Shows records across every active language configured on your site.
   - Specific language (such as **English** or **Deutsch**): Shows records in that language only.
4. Optional: Set a status, date, parent, or taxonomy filter alongside your language choice.
5. Select **Apply Filters**.

The table reloads with only the records matching your chosen language scope and other filters. Confirm that the visible rows belong to the intended language before you edit cells inline, because Bulk Editor saves each change automatically.

Your selected language stays active in the dropdown when you move to another page of results, switch **Post Type**, or change visible columns in **Field Selection** and select **Update Columns**. If a saved or bookmarked Bulk Editor URL contains an inactive or unrecognized language code, Bulk Editor resets the dropdown to **Current language**.

For details on every filter control and fixed-selection mode, see [Editor screen, entry points, and filters](../reference/editor-and-filters.md).

## Filter child pages by parent across language modes

For hierarchical post types such as **Pages**, Bulk Editor displays the **All parents** dropdown beside the language dropdown. Select **Top level only** to show only pages without a parent inside your selected language scope, or select a specific parent page to show its child pages.

How language filtering and parent page filtering behave depends on the PressWOW Multi-Language content mode assigned to that post type:

| Content mode | Language filter behavior | Parent page filter behavior |
| --- | --- | --- |
| Linked mode | A specific language returns only records assigned to that language. **All languages** returns records from every active language. Ungrouped records appear under their assigned language. | Selecting a specific parent page in **All parents** automatically includes all linked translations of that parent page. For example, if you select an English parent page and filter by German, Bulk Editor returns the German child pages of the linked German parent page without requiring you to locate the German parent in the dropdown. |
| Integrated mode | A specific language queries the table inside that explicit language context and keeps each shared record as one row. | Selecting a parent page matches that single shared parent record within the requested language context. |
| Off mode | Records behave as ordinary WordPress posts or pages and remain visible when you apply a language filter. | Selecting a parent page matches that parent record directly. |

## When a language scope returns no records

PressWOW Multi-Language enforces language permissions whenever Bulk Editor requests a specific language or **All languages**. If your account lacks permission for the requested scope, Bulk Editor returns zero records instead of falling back to unfiltered records or displaying records from another language.

To recover from an empty table caused by language permissions:

1. In the language dropdown, select **Current language** or a specific language your account can edit.
2. Select **Apply Filters**.
3. Confirm that the expected records appear in the table.

If you need permission for **All languages** or another language, ask a site administrator to review your role permissions. If records are still missing or the language dropdown does not appear, see [Troubleshooting](../help/troubleshooting.md).
