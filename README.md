# PressWOW Bulk Edit

Adds spreadsheet-style inline bulk editing with auto-save for WordPress posts, pages, custom post types, and media.

PressWOW Bulk Edit adds a table view under **Tools** > **Bulk Editor** where you can filter records, choose visible columns, preview post content inline, and save edits to standard fields, taxonomies, media metadata, and registered post meta without leaving the screen. The plugin stores no options, custom database tables, or scheduled jobs; every change writes directly to standard WordPress data.

- [Documentation](https://plugins.presswow.com/docs/bulkedit/)
- [Guides](https://plugins.presswow.com/docs/bulkedit/guides/)
- [Reference](https://plugins.presswow.com/docs/bulkedit/reference/)
- [Source](https://github.com/PressWOW/wpplugin-bulkedit)

## Requirements

PressWOW Bulk Edit requires the following environment and supports two optional integrations:

- WordPress 7.2 or later
- PHP 8.5 or later
- PressWOW Multi-Language (optional) for language filtering in the editor
- `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` constants in `wp-config.php` (optional) for automated updates from PressWOW Console

## Features

PressWOW Bulk Edit includes the following capabilities:

- Spreadsheet view under **Tools** > **Bulk Editor** for posts, pages, custom post types, and media.
- Direct launch from classic list tables using the **Bulk Edit** view link or the **Bulk Edit (PressWOW)** bulk action, and from WordPress 7.2 DataViews using **Open in Bulk Edit**.
- Filters for post type, status, publish date, parent page, and taxonomy terms.
- Column visibility controls under **Field Selection** to show or hide built-in and custom fields.
- Inline auto-save for titles, excerpts, dates, statuses, authors, slugs, taxonomies, and registered post meta, with advisory character counters and **Quick View** inline content preview.
- Media metadata editing for **Alt Text**, **Caption**, **Title**, **Description**, **Date**, and **Slug**.
- Optional language filtering when PressWOW Multi-Language is active.
- Programmatic extensibility through PHP hooks (`pwbulk_register_fields` and `pwbulk_after_field_input`), the WordPress Abilities API (`presswow-bulkedit/list-fields` and `presswow-bulkedit/update-field`), and the `pwbulk/v1` REST API.

## Documentation

Full user and developer documentation is published on the PressWOW documentation site:

- [Guides](https://plugins.presswow.com/docs/bulkedit/guides/): walkthroughs for bulk editing posts and pages, updating media metadata, and filtering by language.
- [Reference](https://plugins.presswow.com/docs/bulkedit/reference/): complete specifications for editor controls, filters, built-in columns, custom field types, and auto-save behavior.
- [Developer reference](https://plugins.presswow.com/docs/bulkedit/reference/developer/): PHP hooks, custom field registration, constants, WordPress Abilities API schemas, and REST API endpoints.
- [Troubleshooting](https://plugins.presswow.com/docs/bulkedit/help/troubleshooting/): causes and fixes for common filtering, permission, and save issues.

## License

PressWOW Bulk Edit is licensed under the [MIT License](LICENSE.md). You can also read the license text on the [PressWOW Bulk Edit license page](https://plugins.presswow.com/docs/bulkedit/help/license/).
