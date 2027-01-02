---
# docs-prior-knowledge: WordPress PHP, REST API, or agent integration experience.
# docs-task: Locate the exact PHP hooks, custom field schema, constants, Abilities API, or REST API documentation.
# docs-goal: Open the right developer reference page.
# docs-scope: Short intro and cards routing to Custom fields, hooks, and constants and Abilities API and REST API.
# docs-out-of-scope: Full hook tables or API schemas.
title: Developer reference
order: 30
seo:
  description: Developer reference for PressWOW Bulk Edit PHP hooks, custom meta registration, constants, WordPress Abilities API, and REST API.
---

Use these pages to extend PressWOW Bulk Edit with PHP hooks and constants or integrate through the WordPress Abilities API and the `pwbulk/v1` REST API.

::::cards
:::card {"title": "Custom fields, hooks, and constants", "href": "./custom-fields-and-hooks.md"}
Register custom post meta columns with `pwbulk_register_fields` and add controls after cell inputs with `pwbulk_after_field_input`. You can also review the WordPress 7.2 DataViews entity action, public PHP constants, and optional PressWOW Console update constants.
:::

:::card {"title": "Abilities API and REST API", "href": "./abilities-and-rest-api.md"}
Discover bulk-editable fields and update posts, taxonomy terms, or post meta through the WordPress Abilities API (`presswow-bulkedit/*`) or the `pwbulk/v1` REST API. Check authentication methods, capability rules, input and output schemas, and `WP_Error` codes.
:::
::::
