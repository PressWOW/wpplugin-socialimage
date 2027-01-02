---
# docs-prior-knowledge: WordPress developer or agent integrating with or extending PressWOW Social Image.
# docs-task: Locate programmatic APIs, PHP hooks, constants, public identifiers, and storage internals for PressWOW Social Image.
# docs-goal: Navigate directly to WordPress Abilities API and REST API or PHP hooks, constants, and storage.
# docs-scope: Short routing overview and cards linking to the two Developer reference child pages.
# docs-out-of-scope: Endpoint tables, hook signatures, or storage mechanics on the index page.
title: Developer reference
order: 50
seo:
  description: Developer reference for PressWOW Social Image covering the WordPress Abilities API, pwsocimg/v1 REST API, PHP hooks, constants, template JSON schema, and storage internals.
---

Use this developer reference to integrate with PressWOW Social Image programmatically or extend it in PHP.

::::cards
:::card {"title": "WordPress Abilities API and REST API", "href": "./abilities-and-rest-api.md"}
Call both registered WordPress abilities and the 11 `pwsocimg/v1` REST API routes to list templates, inspect post images, and run single-post or batch regeneration. Check required capabilities, JSON schemas, error codes, and runnable examples.
:::
:::card {"title": "PHP hooks, constants, and storage", "href": "./hooks-constants-and-storage.md"}
Extend image generation, admin actions, and feed output with PHP actions, filters, and helper functions. Look up `wp-config.php` constants, public post meta keys, the `_pwsocimg_config` template JSON schema, and GD rendering and storage behavior.
:::
::::

