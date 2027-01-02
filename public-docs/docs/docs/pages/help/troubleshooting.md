---
# docs-prior-knowledge: Has PressWOW Social Image installed and encountered an unexpected issue in WordPress Admin, Gutenberg, or social link previews.
# docs-task: Diagnose and resolve common setup, editor, custom font, batch regeneration, and preview issues.
# docs-goal: Apply the documented fix and confirm normal behavior in WordPress Admin or the browser.
# docs-scope: Symptom-based Cause / Fix / Confirm entries covering: PHP GD extension missing admin notice; Social Image panel missing in Gutenberg; Image Headline field missing in Gutenberg; social image not generating automatically or not updating after changes; custom font falling back to Inter or .ttf upload rejected; posts skipped or failing during batch regeneration; generated images not shown in Media Library (expected behavior); social platforms still displaying an outdated preview image.
# docs-out-of-scope: General WordPress server administration, full settings tables (link to Reference), or custom PHP development (link to Developer reference).
title: Troubleshooting
order: 10
seo:
  description: Troubleshoot PressWOW Social Image issues including missing PHP GD extension, Gutenberg sidebar visibility, custom fonts, batch regeneration skips, and social preview caching.
---

Use these entries to diagnose and resolve common issues with PressWOW Social Image in WordPress Admin, Gutenberg, and social link previews.

## PressWOW Social Image requires the PHP GD extension

**Cause:** WordPress Admin displays the error notice “PressWOW Social Image requires the PHP GD extension.” and omits **Settings** > **Social Image** because PHP on the server does not have the `gd` image extension enabled. PressWOW Social Image uses GD to render social images, so the plugin disables rendering and its settings screens until `gd` is available.

**Fix:**

1. Ask your site administrator or hosting provider to enable the PHP `gd` extension for the PHP version running WordPress.
2. If you manage the server yourself, install or enable the PHP `gd` module and restart the PHP service.
3. Reload WordPress Admin.

**Confirm:** The error notice disappears from WordPress Admin, and **Settings** > **Social Image** opens normally.

## The Social Image panel does not appear in Gutenberg

**Cause:** PressWOW Social Image loads the **Social Image** panel in the Gutenberg document settings sidebar only when both conditions are met: the post type is marked **Active** in plugin settings, and the post type supports featured images.

**Fix:**

1. In WordPress Admin, select **Settings** > **Social Image**, then open the **Settings** tab.
2. Under **Post Types**, select **Active** for the post type you are editing.
3. Select **Save Settings**.
4. If the panel still does not appear for a custom post type, verify that the theme or plugin registering that post type declares featured image (`thumbnail`) support.

For details about post type activation and modes, see [Settings and custom fonts](../reference/settings.md).

**Confirm:** Reload the post in Gutenberg and open the document settings sidebar. The **Social Image** panel appears.

## The Image Headline field does not appear in Gutenberg

**Cause:** The **Image Headline** field appears in the Gutenberg **Social Image** panel only when the post has a featured image and the active template for that post is assigned to the post type and includes an **Image Headline** text layer. When **Template** is set to **Use default**, the panel checks the post type’s **Default Template**; if no default template is assigned, the template is not assigned to the post type, or the template has no **Image Headline** layer, the field stays hidden.

**Fix:**

1. In Gutenberg, verify that the post has a featured image. Without a featured image, the **Social Image** panel shows a notice instead of template and headline fields.
2. In the **Social Image** panel, check the selected **Template**. If it is set to **Use default**, select **Settings** > **Social Image** > **Settings** and confirm that a published **Default Template** is assigned to the post type.
3. Open **Settings** > **Social Image** > **Templates** and select **Edit** on the template that applies to the post.
4. Under **Add Layer**, select **Image Headline**, then select the **+** (**Add Layer**) button.
5. Under **Assign to Post Types**, confirm that the post type is selected.
6. Select **Save Template**.

For step-by-step layer configuration, see [Create a social image template](../guides/create-a-social-image-template.md).

**Confirm:** Reload the post in Gutenberg and expand the **Social Image** panel. The **Image Headline** field appears under **Template**.

## Social images do not generate automatically or do not update

**Cause:** Automatic generation runs only when a post is published, **Generate Automatically** is selected for that post type, a published template applies to the post (either a **Default Template** or a post-specific **Template** override), and something used in the image (such as the featured image, post title, or headline) changed since the last generation. Drafts and scheduled posts do not generate automatically, and changing a template or **JPEG quality** does not rebuild already-published posts until you regenerate them.

**Fix:**

1. In WordPress Admin, select **Settings** > **Social Image** > **Settings**.
2. Under **Post Types**, verify that **Active** and **Generate Automatically** are selected for the post type and that a **Default Template** is assigned.
3. Select **Save Settings**.
4. Open the post in Gutenberg and confirm that the post is published rather than a draft or scheduled post.
5. After editing a template or changing **JPEG quality**, open the Gutenberg **Social Image** panel and select **Regenerate** to rebuild one post, or select **Settings** > **Social Image** > **Regenerate** to rebuild published posts in batches.
6. If you intentionally leave **Generate Automatically** off for a post type and want to create a post’s image manually, open the Gutenberg **Social Image** panel and select **Generate**.

For single-post and batch workflows, see [Customize and generate post social images](../guides/customize-and-generate-post-images.md) and [Regenerate existing social images](../guides/regenerate-existing-social-images.md).

**Confirm:** In the Gutenberg **Social Image** panel, verify that **Preview** shows the updated social image.

## Custom font falls back to Inter or TTF upload is rejected

**Cause:** PressWOW Social Image renders text with TrueType (`.ttf`) font files registered under **Custom Fonts**. WordPress allows `.ttf` uploads only for Administrators and rejects files that do not have a valid TrueType header. During image generation, PressWOW Social Image skips non-`.ttf` formats (such as WOFF or WOFF2) and external URLs, falling back to the bundled Inter font. Fonts installed in the WordPress Font Library are not loaded automatically.

**Fix:**

1. Sign in to WordPress Admin with an Administrator account and prepare a valid TrueType font file with a `.ttf` extension rather than a WOFF, WOFF2, or remote stylesheet URL.
2. Select **Settings** > **Social Image** > **Settings** and scroll to **Custom Fonts**.
3. Select **Add Font Family**, then enter a **Family name**.
4. Select the matching **Weight** and **Style**, then select **Select** to upload the `.ttf` file to your site (or enter a local URL inside your site’s uploads, theme, or plugins directory).
5. Select **Save Settings**.
6. Select **Settings** > **Social Image** > **Templates** and open your template, then assign the custom font to the text layer and save the template.
7. Regenerate affected posts.

For full font registration steps and matching rules, see [Add custom fonts](../guides/add-custom-fonts.md) and [Settings and custom fonts](../reference/settings.md).

**Confirm:** Open the template in **Settings** > **Social Image** > **Templates** to verify the custom font appears on the canvas, then select **Regenerate** on a post in Gutenberg and verify that **Preview** renders the custom font instead of Inter.

## Posts are skipped or fail during batch regeneration

**Cause:** During batch regeneration under **Settings** > **Social Image** > **Regenerate**, PressWOW Social Image logs each published post as **Generated**, **Skipped**, or **Error** with a reason in **Details**:

- **No template assigned** (**Skipped**): The post has no post-specific template override and its post type has no published **Default Template**.
- **No featured image** (**Skipped**): The assigned template includes a **Featured Image** layer, and the post does not have a featured image set.
- **Generation failed** (**Error**): PressWOW Social Image could not load the template, create or write to the WordPress `uploads` directory, save the generated attachment, or finish rendering because of a PHP error (such as an invalid font file or a memory limit). Missing, corrupted, or unsupported featured or overlay images do not trigger this error; those layers are skipped and the post still reports **Generated** with that layer blank.

**Fix:**

1. In the **Regenerate** results table, review the **Details** column for each skipped or failed post and select **Edit** to open affected posts.
2. For **No template assigned**, open **Settings** > **Social Image** > **Settings** and assign a published **Default Template** for that post type, or open the post’s **Social Image** panel and select a **Template** override.
3. For **No featured image**, set a featured image on the post. To use a template without a **Featured Image** layer on posts that lack a featured image, set that template as the post type’s **Default Template** under **Settings** > **Social Image** > **Settings** (or assign it in PressWOW Bulk Edit), because Gutenberg hides the **Template** selector whenever a post has no featured image.
4. For **Generation failed**, confirm that the assigned template is published under **Settings** > **Social Image** > **Templates** and that any custom `.ttf` font files used by the template are valid. Ask your site administrator or hosting provider to verify that the WordPress `uploads` directory is writable and that PHP has enough memory to render images.
5. Return to **Settings** > **Social Image** > **Regenerate**, select the post type, and select **Regenerate** again.

If a post reports **Generated** but its featured image or overlay image is missing from the result, verify that the source image is a valid JPEG or PNG file, or ask your hosting provider to confirm that PHP GD supports WebP or AVIF.

For more about batch statuses, see [Regenerate existing social images](../guides/regenerate-existing-social-images.md) and [Gutenberg sidebar, regeneration, and integrations](../reference/editor-and-regeneration.md).

**Confirm:** In the **Regenerate** results table, previously skipped or failed posts now report the **Generated** status.

## Generated social images do not appear in the Media Library

**Cause:** This behavior is intentional. PressWOW Social Image hides generated social images from the WordPress Media Library grid, list view, and media picker so generated copies do not clutter your uploaded media.

**Fix:**

1. Open the post in Gutenberg.
2. In the document settings sidebar, expand the **Social Image** panel.
3. Under **Preview**, select the preview image to open the full-size `1200x630` JPEG in a new browser tab, where you can inspect or save it.

For details about Media Library isolation, see [Gutenberg sidebar, regeneration, and integrations](../reference/editor-and-regeneration.md).

**Confirm:** The generated social image opens at full size in the new browser tab, and the Media Library remains free of generated copies.

## Social platforms still display an older preview image

**Cause:** Regenerating a social image creates a new file URL and updates the post’s `og:image` and `twitter:image` meta tags, but page caching plugins, CDNs, and social platforms cache earlier HTML or link previews for hours or days.

**Fix:**

1. Open the post in Gutenberg and verify that **Preview** in the **Social Image** panel shows the updated image. If it still shows the older image, select the **Regenerate** button first.
2. Clear your WordPress page cache and any CDN cache for the post URL.
3. Open the published post in a private browser window and check the page source to verify that the `og:image` meta tag points to the current image URL.
4. Refresh the cached preview for that URL in the social platform’s link-preview debugger (such as the Facebook Sharing Debugger or LinkedIn Post Inspector) before sharing the link again.

For details about frontend meta tags, see [Frontend meta tags, embeds, and feeds](../reference/frontend-output-and-feeds.md).

**Confirm:** The social platform’s preview debugger displays the updated social image for the post URL.
