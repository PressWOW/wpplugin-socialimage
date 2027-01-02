---
# docs-prior-knowledge: Familiar with Gutenberg Document settings and Settings > Social Image.
# docs-task: Look up every control, conditional state, automatic trigger rule, batch regeneration behavior, and optional plugin integration for per-post and bulk social image workflows.
# docs-goal: Know when the Gutenberg Social Image panel and Image Headline field appear, when generation runs automatically or manually, how Regenerate batches behave, and how PressWOW and SEO integrations work.
# docs-scope: Complete 4-column tables for Gutenberg Social Image sidebar controls and conditional notices, automatic versus manual generation rules and thumbnail requirements (including templates without a Featured Image layer), Media Library hiding of generated images, Regenerate tab controls, batch statuses, and skip reasons, and optional integrations with PressWOW Bulk Edit, PressWOW AI, PressWOW Multi-Language, and SEO plugins (Yoast SEO, Rank Math, SEOPress, PressWOW SEO).
# docs-out-of-scope: Frontend meta tag and feed XML output details (link to Frontend meta tags, embeds, and feeds), or REST/Abilities schemas and hook signatures (link to Developer reference).
# docs-screenshot: ../guides/gutenberg-sidebar-panel.png - Gutenberg Document sidebar cropped to expanded Social Image panel showing Template, Image Headline, Preview, and Regenerate button.
# docs-screenshot: ../guides/regenerate-progress-and-log.png - Settings > Social Image > Regenerate tab showing completed progress bar and status table.
title: Gutenberg sidebar, regeneration, and integrations
order: 30
seo:
  description: Reference for the PressWOW Social Image Gutenberg sidebar panel, automatic and batch regeneration rules, Media Library isolation, and integrations with PressWOW Bulk Edit, AI, Multi-Language, and SEO plugins.
---

PressWOW Social Image manages per-post overrides in the Gutenberg **Social Image** sidebar panel, regenerates images automatically on publish or in batches under **Settings** > **Social Image** > **Regenerate**, hides generated files from the WordPress Media Library, and integrates with PressWOW and third-party SEO plugins. For guided walkthroughs, see [Customize and generate post images](../guides/customize-and-generate-post-images.md) and [Regenerate existing social images](../guides/regenerate-existing-social-images.md).

## Gutenberg Social Image sidebar panel

The **Social Image** panel appears in the Gutenberg Document settings sidebar when both of these conditions are met:

- The post type is marked **Active** under **Settings** > **Social Image** > **Settings**.
- The post type supports featured images in WordPress.

![Expanded Social Image panel in the Gutenberg Document settings sidebar with Template set to Article Banner, Image Headline filled in with Q2 Product Update: Faster Team Workflows, the Regenerate icon button next to Preview, and the generated 1200x630 preview image](../guides/gutenberg-sidebar-panel.png)

When the post has a featured image and at least one published template is assigned to its post type, the **Social Image** panel displays these controls:

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Template** | **Use default** | Select menu listing **Use default** followed by every published template assigned to the current post type, sorted alphabetically by title. | Stores a per-post template override when you save the post or run **Generate** or **Regenerate**. Leaving **Use default** applies the post type’s **Default Template**. |
| **Image Headline** | Empty | Single-line text input with the help text `This text appears on the social image.` Shown only when the resolved template contains a **Text** layer with the **Image Headline** placeholder. | Supplies custom headline text for **Image Headline** layers. When left empty, those layers fall back to the post title. |
| **AI generation button** | Hidden unless PressWOW AI is active | Action button rendered next to **Image Headline** when PressWOW AI is active and **Image Headline** is visible. | Generates a social headline of up to 80 characters from the post content and inserts it into **Image Headline**. |
| **Preview** | Empty until an image exists | Thumbnail of the post’s generated 1200 × 630 px JPEG social image. | Selecting the preview opens the full-size generated image in a new browser tab so you can inspect or download it. |
| **Regenerate** | Shown when an image exists or **Generate Automatically** is enabled | Circular arrow icon button next to **Preview**. Disabled while generation runs. | Saves the current **Template** and **Image Headline** values, generates a fresh social image immediately (including on drafts), and refreshes **Preview**. |
| **Generate** | Shown only when **Generate Automatically** is disabled and no image exists | Secondary button shown under the manual-mode notice. Disabled while generation runs. | Saves the current **Template** and **Image Headline** values, generates the post’s first social image immediately, and replaces the button with **Preview** and **Regenerate**. |

### Conditional sidebar states

Depending on the post’s featured image, assigned templates, and post type mode, the **Social Image** panel shows one of these conditional notices:

| State | Visible message | Controls shown |
| --- | --- | --- |
| Post has no featured image | `The default social image will be used. To generate a post-specific image, set a featured image.` | Message only; **Template**, **Image Headline**, **Preview**, **Generate**, and **Regenerate** are hidden. |
| Featured image is set, but no published templates are assigned to the post type | `No templates assigned to this post type. Configure templates in Settings > Social Image.` | Message only; all generation controls are hidden. |
| No generated image yet, and **Generate Automatically** is enabled | `Social image will be generated on publish.` | **Template**, optional **Image Headline**, **Preview** heading with the **Regenerate** icon button, and the pending-publish notice. |
| No generated image yet, and **Generate Automatically** is disabled | `Automatic generation is disabled for this post type. Click Generate to create a social image.` | **Template**, optional **Image Headline**, **Preview** heading without the **Regenerate** icon button, the manual-mode notice, and the **Generate** button. |

## Template resolution and generation triggers

PressWOW Social Image resolves which template applies to a post in a fixed order:

1. **Per-post template override:** Uses the template selected in **Template** (in Gutenberg or PressWOW Bulk Edit) if that template is published and assigned to the post’s post type.
2. **Post-type default template:** Falls back to the **Default Template** configured under **Settings** > **Social Image** > **Settings** if that template is published.
3. **No template:** Generates no social image if neither resolves to a valid published template.

For post-type activation and default template options, see [Settings and custom fonts](./settings.md).

### Automatic generation rules

Automatic generation runs only for published posts belonging to a post type with **Generate Automatically** enabled under **Settings** > **Social Image** > **Settings**. Drafts, pending posts, revisions, and autosaves do not trigger automatic generation.

When you publish or update a published post, or change its featured image, **Template**, or **Image Headline**, PressWOW Social Image checks whether any rendering input changed since the last generation. Multiple changes saved together trigger only one generation. PressWOW Social Image generates a new social image automatically when any of these inputs change:

- The resolved template selection, background color, or layer configuration
- The **JPEG quality** setting
- The post’s featured image selection or modified file
- Any static **Image** overlay file used by the resolved template
- The post title, publish date, or author display name
- The post’s **Image Headline** value
- The post’s categories or tags, when the resolved template contains a visible **Categories** or **Tags** text layer

Editing a template or changing **JPEG quality** does not automatically regenerate existing published posts in the background. Existing posts update the next time you save them or when you run batch regeneration under **Settings** > **Social Image** > **Regenerate**.

### Featured image requirement by generation mode

Whether a post must have a featured image depends on how generation is triggered:

| Generation mode | Featured image required | Behavior when no featured image is set |
| --- | --- | --- |
| **Automatic on publish or update** | No | Generates the social image without a featured image. Skips any **Featured Image** layer in the template and renders other layers normally. |
| **Gutenberg manual (Generate or Regenerate)** | Yes | Hides the sidebar controls and displays the missing-featured-image notice. Manual regeneration cannot run without a featured image. |
| **Batch Regenerate** | Only if the resolved template includes a **Featured Image** layer | Skips the post with `No featured image` when the resolved template contains a **Featured Image** layer. Generates the image normally when the template has no **Featured Image** layer. |

## Media Library isolation

PressWOW Social Image saves generated 1200 × 630 px JPEG files as managed attachments and automatically hides them from the WordPress **Media** > **Library** grid view, the **Media** > **Library** list view, Gutenberg and WordPress Admin media pickers, and standard media queries.

When PressWOW Social Image regenerates a post’s social image, it removes the previous generated file automatically. To inspect or download a post’s current generated image, open the post in Gutenberg, go to the **Social Image** panel, and under **Preview**, select the thumbnail.

## Batch regeneration

Open **Settings** > **Social Image** > **Regenerate** to regenerate social images across existing published posts after updating templates, changing **JPEG quality**, or switching a post type’s **Default Template**. Batch regeneration processes only published posts and forces regeneration even when a post’s inputs have not changed.

![Settings > Social Image > Regenerate tab showing the green Regeneration complete! banner, checked Posts (3) and Pages (1) checkboxes, full progress bar at 4 / 4 posts processed, and results log table with Generated and Skipped rows](../guides/regenerate-progress-and-log.png)

Every control and status element on the **Regenerate** tab works as listed in this table:

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Post type checkboxes** | Unchecked | Lists every **Active** post type that has at least 1 published post, showing the post type label and published count in parentheses (for example, `Posts (3)`). Inactive post types and post types with 0 published posts are omitted. Disabled while a run is in progress. | Selects which published post types to include in the batch run. |
| **Empty-state notice** | Shown only when no active post type has published posts | Static text: `No published posts found for supported post types.` | Replaces the checkbox list when nothing is eligible for regeneration. |
| **Regenerate** | Disabled until you select at least one post type | Primary button. Processes 5 published posts per request in ascending post ID order until all selected posts finish. Disabled while a run is in progress. | Starts sequential batch regeneration for all published posts of the selected post types. |
| **Progress bar and counter** | Hidden until you select **Regenerate** | Visual progress bar with a status counter formatted as `<processed> / <total> posts processed`. If a request fails, displays `Error:` followed by the server or network error message. | Tracks batch progress in real time as each group of 5 posts finishes. |
| **Results log table** | Hidden until you select **Regenerate** | Table with **Post**, **Status**, and **Details** columns. Cleared at the start of each run and appended as batches finish. Each **Post** cell displays the post title with **Edit** and **View** links (**View** opens in a new tab). | Records the outcome for every processed post. |
| **Regeneration complete!** notice | Hidden until the run completes without a request error | Green admin banner shown only when all batches finish without a request error. If a request fails, the error appears in the progress area and the banner stays hidden while the checkboxes and **Regenerate** button re-enable. | Confirms that batch regeneration succeeded and re-enables the checkboxes and **Regenerate** button. |

### Batch statuses and details

Each row in the **Regenerate** results log displays one of these **Status** and **Details** combinations:

| Status | Details | Meaning |
| --- | --- | --- |
| **Generated** | `—` | PressWOW Social Image generated and saved a new 1200 × 630 px JPEG social image for the post, replacing any previous generated image. |
| **Skipped** | `No template assigned` | The post has no valid published per-post template override and its post type has no valid published **Default Template**. |
| **Skipped** | `No featured image` | The post has no featured image, and its resolved template contains a **Featured Image** layer. |
| **Error** | `Generation failed` | The template could not be loaded, the JPEG could not be created or written to the uploads directory, saving the generated attachment failed, or a rendering error occurred. Missing, corrupted, or unsupported source images on a **Featured Image** or **Image** layer are skipped silently on that layer and still succeed as **Generated**. |

## Integrations with other plugins

PressWOW Social Image integrates automatically with companion PressWOW plugins and major WordPress SEO plugins when they are active.

### PressWOW Bulk Edit

For every post type marked **Active** under **Settings** > **Social Image** > **Settings** (excluding media attachments), PressWOW Social Image registers two inline-editable columns in PressWOW Bulk Edit:

| Column | Default visibility | Field type and options | Effect |
| --- | --- | --- | --- |
| **Social Image Headline** | Hidden (enable in **Field Selection**) | Text field. Includes an AI generation button when PressWOW AI is active. | Edits the post’s custom **Image Headline** directly in the bulk table. |
| **Social Image Template** | Hidden (enable in **Field Selection**) | Select menu listing **Use default** plus all published templates assigned to that post type. Rejects templates not assigned to the post type. | Edits the post’s template override directly in the bulk table. |

When **Generate Automatically** is enabled for the post type, saving changes to either column on a published post triggers automatic social image regeneration.

### PressWOW AI

When PressWOW AI is active, PressWOW Social Image adds an AI generation button in two places:

- Next to **Image Headline** in the Gutenberg **Social Image** sidebar panel (when the resolved template contains an **Image Headline** text layer).
- Inside the **Social Image Headline** column in PressWOW Bulk Edit.

Selecting the button generates a concise, shareable headline of up to 80 characters that matches the post topic, without quotes, hashtags, emojis, or explanations, and places the result into the headline field.

### PressWOW Multi-Language

When PressWOW Multi-Language is active, PressWOW Social Image excludes these internal attachments from duplication during translation:

- Generated social images
- Uploaded custom `.ttf` font files

Ordinary uploaded images and other media files remain translatable according to your PressWOW Multi-Language configuration.

### SEO plugins

On singular views that have a generated social image, PressWOW Social Image supplies the generated image URL to Yoast SEO, Rank Math, and SEOPress through their Open Graph and Twitter image hooks, and works alongside PressWOW SEO. For the complete list of emitted `<meta>` tags, SEO plugin override details, WordPress oEmbed thumbnails, and RSS2 or Atom feed output, see [Frontend meta tags, embeds, and feeds](./frontend-output-and-feeds.md).

## Programmatic regeneration and developer hooks

Developers and agents can list templates, trigger single-post or batch regeneration, and hook into generation events through the WordPress Abilities API, REST API, and PHP hooks. See [WordPress Abilities API and REST API](./developer/abilities-and-rest-api.md) and [PHP hooks, constants, and storage](./developer/hooks-constants-and-storage.md).
