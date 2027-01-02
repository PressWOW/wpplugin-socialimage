# PressWOW Social Image

Generates 1200x630 social sharing images from reusable visual templates, featured images, and post metadata.

With PressWOW Social Image, you build image templates under **Settings** > **Social Image**, assign default templates to post types, and customize or regenerate social images in Gutenberg. When a post has a generated image, the plugin outputs Open Graph and Twitter Card meta tags, updates WordPress embed thumbnails, and adds image tags to RSS2 and Atom feeds.

- [Documentation](https://plugins.presswow.com/docs/socialimage/)
- [Guides](https://plugins.presswow.com/docs/socialimage/guides/)
- [Reference](https://plugins.presswow.com/docs/socialimage/reference/)
- [Source](https://github.com/PressWOW/wpplugin-socialimage)

## Requirements

PressWOW Social Image requires the following environment and supports optional PressWOW integrations:

- WordPress 7.2 or later
- PHP 8.5 or later with the PHP `gd` extension
- PressWOW Bulk Edit (optional) for editing **Social Image Headline** and **Social Image Template** fields in bulk
- PressWOW AI (optional) for generating **Image Headline** text in Gutenberg and PressWOW Bulk Edit
- PressWOW Multi-Language (optional) for keeping generated images and uploaded fonts out of translation records
- `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` constants in `wp-config.php` (optional) for automated updates from PressWOW Console

## Features

PressWOW Social Image includes the following capabilities:

- Visual 1200x630 template editor under **Settings** > **Social Image** with **Featured Image**, **Image**, **Text**, and **Shape** layers.
- Bundled Inter font files plus custom TrueType (`.ttf`) font uploads with weight and style variants.
- Activation for each post type, automatic or manual generation modes, and default template assignments.
- Gutenberg **Social Image** panel with template overrides for each post, custom **Image Headline** text, live preview, and on-demand regeneration.
- Batch regeneration under **Settings** > **Social Image** > **Regenerate** for rebuilding existing social images across active post types.
- Open Graph and Twitter Card meta tags on singular views, image overrides for Yoast SEO, Rank Math, and SEOPress, WordPress oEmbed and embed card thumbnails, and Media RSS and enclosure tags in RSS2 and Atom feeds.
- Optional integrations with PressWOW Bulk Edit, PressWOW AI, and PressWOW Multi-Language.
- Developer APIs and hooks, including the WordPress Abilities API (`presswow-socialimage/list-templates` and `presswow-socialimage/regenerate-image`), the `pwsocimg/v1` REST API, and PHP hooks.

## Documentation

Read the full user and developer documentation on the PressWOW documentation site:

- [Guides](https://plugins.presswow.com/docs/socialimage/guides/): walkthroughs for creating templates, customizing post social images, uploading custom fonts, and regenerating existing images.
- [Reference](https://plugins.presswow.com/docs/socialimage/reference/): complete specifications for template layers, plugin settings, editor controls, integrations, and frontend outputs.
- [Developer reference](https://plugins.presswow.com/docs/socialimage/reference/developer/): WordPress Abilities API schemas, REST API endpoints, PHP hooks, constants, and storage details.
- [Troubleshooting](https://plugins.presswow.com/docs/socialimage/help/troubleshooting/): causes and fixes for common GD, Gutenberg, font, regeneration, and social preview issues.

## License

PressWOW Social Image is licensed under the [MIT License](LICENSE.md). Bundled Inter font files are licensed under the SIL Open Font License 1.1. You can also read the full license text and third-party notices on the [PressWOW Social Image license page](https://plugins.presswow.com/docs/socialimage/help/license/).
