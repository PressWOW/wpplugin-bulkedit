---
# docs-prior-knowledge: Familiar with WordPress Admin posts, pages, and media. New to PressWOW Bulk Edit.
# docs-task: Understand what PressWOW Bulk Edit does, how its main workflow operates, and where to go next.
# docs-goal: Know how to navigate to the right guide, reference page, or troubleshooting section.
# docs-scope: Plain product overview, 3-step workflow summary (open records, filter and pick columns, edit inline with auto-save), and cards routing to Guides, Reference, and Help.
# docs-out-of-scope: Detailed UI walkthroughs, option tables, developer API specs, or any link to draft Getting started.
title: PressWOW Bulk Edit
seo:
  description: Spreadsheet-style inline bulk editing with auto-save for WordPress posts, pages, custom post types, and media.
---

PressWOW Bulk Edit adds a spreadsheet view to WordPress Admin so you can edit posts, pages, custom post types, and media in one table. You update post fields, taxonomy terms, media metadata, and registered post meta inline, and WordPress saves each change automatically as you move through the table.

## Bulk editing workflow

A typical editing session follows three steps:

1. Open records from **Tools** > **Bulk Editor**, from a classic list table using the **Bulk Edit** view link or **Bulk Edit (PressWOW)** under **Bulk actions**, or from WordPress DataViews using **Open in Bulk Edit**.
2. Filter the table by post type, status, date, language, parent, or taxonomy, then choose visible columns in **Field Selection** and select **Update Columns**.
3. Edit cells inline. Text inputs save when you leave the field, and dropdowns, dates, and checkboxes save immediately when changed.

## Documentation sections

::::cards
:::card {"title": "Guides", "href": "./guides/index.md"}
Follow task guides for editing posts and pages, updating media alt text and captions, and filtering records by language.
:::
:::card {"title": "Reference", "href": "./reference/index.md"}
Look up Bulk Editor screen controls, filter behavior, built-in and custom column types, auto-save rules, PHP hooks, the WordPress Abilities API, and the REST API.
:::
:::card {"title": "Help", "href": "./help/index.md"}
Resolve common filtering, saving, and permission issues, and review the MIT License terms.
:::
::::
