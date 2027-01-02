---
# docs-prior-knowledge: Familiar with WordPress Admin posts, featured images, and social link previews. New to PressWOW Social Image.
# docs-task: Understand what PressWOW Social Image does, how its main workflow operates, and where to go next.
# docs-goal: Know how templates, settings, and per-post generation fit together and navigate directly to Guides, Reference, or Help.
# docs-scope: Plain product overview, 3-step workflow summary (design template, configure post types and defaults, generate in Gutenberg or on publish), and cards routing to Guides, Reference, and Help.
# docs-out-of-scope: Detailed UI walkthroughs, settings tables, internal storage or GD details, developer APIs, or any link to draft Getting started.
title: PressWOW Social Image
seo:
  description: Generate 1200x630 social sharing images in WordPress from reusable visual templates, featured images, and post metadata.
---

PressWOW Social Image generates 1200x630 social sharing images in WordPress from reusable visual templates, featured images, and post metadata. The plugin outputs Open Graph and Twitter Card meta tags, updates WordPress embed thumbnails, and adds image tags to RSS2 and Atom feeds.

## Social image workflow

A typical workflow follows three steps:

1. Select **Settings** > **Social Image** to design a 1200x630 template with featured image, static image, text, and shape layers, then assign the template to one or more post types.
2. Select **Settings** > **Social Image** > **Settings** to activate post types, choose default templates, select automatic generation on publish or manual generation in Gutenberg, and optionally register custom TrueType (`.ttf`) fonts.
3. Publish posts, or use the Gutenberg **Social Image** panel to customize the template and **Image Headline** text for individual posts. When you change a template or update settings, select the **Regenerate** tab to rebuild existing published posts.

## Documentation sections

::::cards
:::card {"title": "Guides", "href": "./guides/index.md"}
Follow task guides to build templates, customize post previews in Gutenberg, upload custom fonts, and regenerate existing social images.
:::
:::card {"title": "Reference", "href": "./reference/index.md"}
Look up template layers, plugin settings, editor and regeneration controls, frontend output, and developer APIs.
:::
:::card {"title": "Help", "href": "./help/index.md"}
Troubleshoot common plugin issues and review the MIT License and bundled font notices.
:::
::::
