---
# docs-prior-knowledge: Knows what PressWOW Social Image does and wants exact specifications.
# docs-task: Find the reference page for template layers, plugin settings, Gutenberg and regeneration behavior, frontend tags and feeds, or developer APIs.
# docs-goal: Navigate directly to the right Reference page.
# docs-scope: Concise orientation sentence and cards routing to all five Reference sections.
# docs-out-of-scope: Detailed option tables, walkthroughs, or API schemas on the index page.
title: Reference
order: 30
seo:
  description: Complete specifications for PressWOW Social Image templates, layers, settings, Gutenberg sidebar, batch regeneration, frontend tags, feeds, and developer APIs.
---

Look up exact specifications for PressWOW Social Image.

::::cards
:::card {"title": "Template editor and layers", "href": "./template-editor.md"}
The Template Editor controls the 1200x630 canvas, layer stacking, and post type assignments. Tables list defaults, allowed values, and limits for **Featured Image**, **Image**, **Text**, and **Shape** layers, including all text placeholders.
:::
:::card {"title": "Settings and custom fonts", "href": "./settings.md"}
Options on the **Settings** tab control **JPEG quality**, **Twitter card**, post type activation modes, **Default Template**, and custom TrueType font variants.
:::
:::card {"title": "Gutenberg sidebar, regeneration, and integrations", "href": "./editor-and-regeneration.md"}
See when the Gutenberg **Social Image** panel appears, how automatic and manual generation run, and what each **Regenerate** batch status means. The page also covers Media Library hiding and integrations with PressWOW and third-party SEO plugins.
:::
:::card {"title": "Frontend meta tags, embeds, and feeds", "href": "./frontend-output-and-feeds.md"}
On singular views, PressWOW Social Image outputs Open Graph and Twitter Card meta tags and overrides image URLs from supported SEO plugins. It also updates WordPress oEmbed thumbnails and adds Media RSS and enclosure elements to RSS2 and Atom feeds.
:::
:::card {"title": "Developer reference", "href": "./developer/index.md"}
Integrate through the WordPress Abilities API or the `pwsocimg/v1` REST API. You can also look up PHP hooks, `wp-config.php` constants, public meta keys, template JSON schema, and storage internals.
:::
::::

