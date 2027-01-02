---
# docs-prior-knowledge: Has active post types, assigned templates, and published posts.
# docs-task: Rebuild social images for existing published posts after editing a template, changing JPEG quality, switching default templates, or adding custom fonts.
# docs-goal: Run batch regeneration under Settings > Social Image > Regenerate, monitor progress, and review Generated, Skipped, and Error entries.
# docs-scope: Opening the Regenerate tab, selecting active post types with published posts, starting Regenerate, reading the progress bar and status table (with Edit and View links), and resolving skipped posts (No template assigned, No featured image).
# docs-out-of-scope: Single-post regeneration in Gutenberg (link to Customize and generate post social images), REST batch endpoint parameters (link to Developer reference), or server storage internals.
# docs-screenshot: regenerate-progress-and-log.png - Settings > Social Image > Regenerate tab, 1280px desktop, en_US light WP Admin, after completing batch regeneration across Posts and Pages, showing checkboxes with counts, 4/4 progress bar, status log with Generated and Skipped rows and Edit/View links, and Regeneration complete! notice.
title: Regenerate existing social images
order: 40
seo:
  description: Batch-regenerate social images for existing published posts in PressWOW Social Image and interpret progress, generated, skipped, and error statuses.
---

Rebuild social images for existing published posts in batches when you edit a shared template, change **JPEG quality**, switch a post type’s **Default Template**, or add custom fonts. To rebuild the image for a single post in Gutenberg instead, see [Customize and generate post social images](./customize-and-generate-post-images.md).

## Prerequisites

Before you start, confirm that your site meets these requirements:

- Your WordPress Admin account has the Administrator role so you can open **Settings** > **Social Image**.
- At least one post type is marked **Active** under **Settings** > **Social Image** > **Settings** and has at least one published post.
- Each post type you plan to regenerate has a published **Default Template** assigned, or individual posts use a post-specific **Template** override. To create and assign a template, see [Create a social image template](./create-a-social-image-template.md).

## Run batch regeneration

Batch regeneration processes only published posts in batches of 5 and leaves drafts, pending posts, private posts, and scheduled posts unchanged.

1. In WordPress Admin, select **Settings** > **Social Image**, then select the **Regenerate** tab. The **Regenerate Social Images** screen lists every active post type that has at least one published post, with its published post count in parentheses. If no active post type has published posts, the screen shows “No published posts found for supported post types.” instead.
2. Under **Regenerate Social Images**, select the checkbox for each post type you want to rebuild. The **Regenerate** button stays disabled until you select at least one post type.
3. Select **Regenerate**. WordPress disables the post type checkboxes and the **Regenerate** button while processing runs, displays a progress bar with the count of processed posts (“X / Y posts processed”), and adds each processed post to the results table.
4. Keep the browser tab open until all batches finish. When processing finishes, WordPress displays the **Regeneration complete!** notice and re-enables the checkboxes and the **Regenerate** button.

![Settings > Social Image screen on the Regenerate tab showing the Regeneration complete! notice, Posts (3) and Pages (1) selected, the progress bar at 4 / 4 posts processed, and the results table listing three Generated rows and one Skipped row with No featured image in Details alongside Edit and View links](./regenerate-progress-and-log.png)

## Read the regeneration results

Each row in the results table shows the post title with **Edit** and **View** links in **Post**, the outcome in **Status**, and any skip or error reason in **Details**. Selecting **Edit** opens the post in Gutenberg, and selecting **View** opens the live post in a new browser tab.

The following table explains each **Status** and **Details** value.

| Status | Details | Meaning |
| --- | --- | --- |
| **Generated** | None (dash) | PressWOW Social Image rebuilt the 1200x630 social image for the post. |
| **Skipped** | “No template assigned” | The post has no usable post-specific **Template** override and its post type has no published **Default Template**. |
| **Skipped** | “No featured image” | The post has no featured image set, and its assigned template includes a **Featured Image** layer. |
| **Error** | “Generation failed” | PressWOW Social Image could not load the template, render a custom font, or save the generated image file and WordPress attachment (for example, due to an unwritable uploads directory, an invalid font file, or PHP memory limits). |

> **Note:** If the assigned template does not include a **Featured Image** layer, PressWOW Social Image still generates the image for posts without a featured image.

## Confirm updated images and resolve skipped posts

1. In the results table, next to a **Generated** post title, select **Edit** to open the post in Gutenberg. Alternatively, select **View** to open the live post in a new browser tab.
2. In the Gutenberg document settings sidebar, expand the **Social Image** panel and inspect **Preview** to confirm that the updated 1200x630 image reflects your template, font, or **JPEG quality** changes. **Preview** appears only when the post has a featured image. If a post has no featured image and used a template without a **Featured Image** layer, select **View** in the results table instead.
3. If any rows show **Skipped** or **Error**, fix the cause listed in **Details**.
   - For “No template assigned”, open **Settings** > **Social Image** > **Settings** and assign a published **Default Template** for that post type, or open the post in Gutenberg and select a **Template** override.
   - For “No featured image”, next to the post, select **Edit**, set a featured image in Gutenberg, and save the post. Alternatively, assign a template without a **Featured Image** layer as the post type’s **Default Template** under **Settings** > **Social Image** > **Settings** (or with PressWOW Bulk Edit). Gutenberg hides the **Template** selector when a post has no featured image, so you cannot pick a per-post template in Gutenberg on that post.
   - For “Generation failed”, confirm that the assigned template is still published, verify that any custom font files under **Settings** > **Social Image** > **Settings** are valid TrueType (`.ttf`) files, and check that your WordPress uploads directory is writable. If the error continues, ask your hosting provider or site administrator to check folder permissions and PHP memory limits before you retry.
4. Go to **Settings** > **Social Image** > **Regenerate**.
5. Select the checkbox for each affected post type.
6. Select **Regenerate** and confirm that the previously skipped or failed rows show **Generated**.

For full recovery steps for failed images or cached social previews, see [Troubleshooting](../help/troubleshooting.md). For complete details about regeneration rules, Gutenberg sidebar controls, and plugin integrations, see [Gutenberg sidebar, regeneration, and integrations](../reference/editor-and-regeneration.md).
