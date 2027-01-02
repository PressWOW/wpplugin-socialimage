---
# docs-prior-knowledge: Has at least one published social image template assigned to an active post type.
# docs-task: Choose a per-post template override, set a custom image headline, and preview or regenerate a post's social image in Gutenberg (or edit headlines and templates in bulk).
# docs-goal: Customize a post's social image from the Gutenberg Social Image panel, understand automatic versus manual-only generation, and verify the generated preview.
# docs-scope: Opening the Social Image panel in Gutenberg, selecting a template override, setting Image Headline (and optional PressWOW AI button), triggering Generate or Regenerate, inspecting the full-size preview, and optional PressWOW Bulk Edit columns.
# docs-out-of-scope: Creating templates (link to Create a social image template), full Settings tab tables (link to Reference), internal meta keys or REST endpoints (link to Developer reference).
# docs-screenshot: gutenberg-sidebar-panel.png - Gutenberg Document sidebar cropped to the expanded Social Image panel on published sample post "Quarterly product update" showing Template selector, Image Headline field, live Preview thumbnail, and Regenerate button.
# docs-screenshot: generated-social-image-output.png - Actual 1200x630 generated social image for sample post "Quarterly product update", saved as PNG.
title: Customize and generate post social images
order: 20
seo:
  description: Override templates, set custom image headlines, preview generated 1200x630 images, and trigger manual or automatic generation in Gutenberg with PressWOW Social Image.
---

Choose a template override, enter a custom image headline, and generate or preview a post’s 1200x630 social image from the Gutenberg **Social Image** sidebar panel.

## Prerequisites

Before you start, confirm that your site and post meet these requirements:

- The post type supports featured images and is marked **Active** under **Settings** > **Social Image** > **Settings**.
- At least one published template is assigned to the post type. To create and assign a template, see [Create a social image template](./create-a-social-image-template.md).
- The post has a featured image set in Gutenberg. Without a featured image, the **Social Image** panel hides its controls and shows a notice asking you to set one. PressWOW Social Image does not configure a site-wide default image, so your theme or SEO plugin handles fallback social tags if no post image exists. If **Generate Automatically** is active and the post type has a default template, publishing the post can still generate an image without a featured image; for details, see [Gutenberg sidebar, regeneration, and integrations](../reference/editor-and-regeneration.md).

## Customize and generate a post’s social image

Use the **Social Image** panel in Gutenberg to override the default template and generate the image for a single post.

> **Note:** The **Image Headline** field appears only when the selected template (or the post type’s default template when **Use default** is selected) contains an **Image Headline** layer.

1. Open the post in Gutenberg.
2. Open the document settings sidebar (**Post** or **Page** tab).
3. Scroll to the **Social Image** panel and expand it. If the panel shows a notice asking for a featured image, open the **Featured image** panel and set a featured image first; the **Social Image** controls appear once you assign a featured image.
4. Under **Template**, leave **Use default** selected to apply the post type’s default template, or select another published template assigned to this post type.
5. Optional: If the active template includes an **Image Headline** text layer, enter a shorter or custom headline in **Image Headline**. To render the post title on the image, leave the field blank. When PressWOW AI is active on your site, select the PressWOW AI button next to **Image Headline** to generate a concise headline from the post content.
6. Generate or update the image based on your post type’s **Generate Automatically** setting.
   - If **Generate Automatically** is enabled under **Settings** > **Social Image** > **Settings**, select **Publish** or **Save** (or **Update**) to generate or refresh the image whenever the post’s template, headline, featured image, or rendered metadata changes. To rebuild the image immediately, next to **Preview**, select the **Regenerate** icon button.
   - If **Generate Automatically** is off (manual-only mode), under **Preview**, select **Generate** to create the first image. After the first image exists, if you change the template, headline, or featured image, next to **Preview**, select the **Regenerate** icon button.

![Expanded Social Image panel in the Gutenberg document settings sidebar showing Template set to Article Banner, Image Headline containing Q2 Product Update: Faster Team Workflows, the Regenerate icon button next to Preview, and the generated preview thumbnail](./gutenberg-sidebar-panel.png)

## Verify the generated image

Check the generated image before sharing the post.

1. In the Gutenberg **Social Image** panel under **Preview**, confirm that the thumbnail shows your chosen template and headline.
2. Select the preview thumbnail. The full-size 1200x630 generated image opens in a new browser tab.
3. Inspect the text contrast, line wrapping, and featured image crop. If the headline wraps awkwardly or runs long, return to Gutenberg, edit **Image Headline** or select a different **Template**, and select **Regenerate** (or, if **Generate Automatically** is enabled, save the published post).

![Full-size 1200x630 social image with a teal-to-blue horizon featured image, a dark bottom overlay with a light-blue accent bar, the white headline Q2 Product Update: Faster Team Workflows, and the date January 2, 2027](./generated-social-image-output.png)

## Edit headlines and templates in bulk with PressWOW Bulk Edit

When PressWOW Bulk Edit is active, PressWOW Social Image adds two optional columns for active post types so you can update many posts from one table:

- **Social Image Headline**: Edit each post’s custom image headline, or, when PressWOW AI is active, select the PressWOW AI button.
- **Social Image Template**: Select **Use default** or any published template available for that post type.

PressWOW Bulk Edit hides both columns until you enable them. When **Generate Automatically** is enabled for that post type, saving a changed headline or template on a published post triggers automatic image generation. When **Generate Automatically** is off, or after you update a shared template, see [Regenerate existing social images](./regenerate-existing-social-images.md) to rebuild images across existing posts.

For complete details, read about [Gutenberg sidebar, regeneration, and integrations](../reference/editor-and-regeneration.md).
