---
# docs-prior-knowledge: Administrator familiar with Settings > Social Image.
# docs-task: Look up every setting, default value, allowed range, and effect on the Settings tab, including post type modes and Custom Fonts rules.
# docs-goal: Understand every option under General, Post Types, and Custom Fonts, including how Active, Generate Automatically, Default Template, and custom font matching interact.
# docs-scope: Complete 4-column settings tables for General (JPEG quality, Twitter card), Post Types (Active, Generate Automatically, Default Template, and the 3-mode behavior matrix: deactivated, active manual-only, active auto-generate), and Custom Fonts (Family name, Weight, Style, File, administrator .ttf upload rules, bundled Inter variants, weight/style matching, and non-integration with WordPress Font Library).
# docs-out-of-scope: Step-by-step custom font guide (link to Add custom fonts), option storage key or path containment internals (link to Developer reference).
# docs-screenshot: ../guides/settings-general-and-post-types.png - Settings > Social Image > Settings tab cropped to General and Post Types table.
# docs-screenshot: ../guides/settings-custom-fonts.png - Settings > Social Image > Settings tab cropped to Custom Fonts section.
title: Settings and custom fonts
order: 20
seo:
  description: Complete settings reference for PressWOW Social Image JPEG quality, Twitter card type, post type activation and auto-generation modes, default templates, and custom .ttf fonts.
---

Open **Settings** > **Social Image** and select the **Settings** tab to configure image compression, Twitter card metadata, post type behavior, and custom fonts. Only WordPress Administrators can open this screen and save changes.

![The Settings tab under Settings > Social Image showing the General section with JPEG quality set to 90 percent and Twitter card set to Summary with Large Image, followed by the Post Types table with Posts set to Active and Generate Automatically and Pages set to Active only, both using Article Banner as Default Template.](../guides/settings-general-and-post-types.png)

## General settings

The **General** section controls the JPEG compression quality of generated social images and the Twitter card type added to singular post pages.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **JPEG quality** | `90` (`90%`) | Integer from `10` to `100`. The number field steps by `5` in WordPress Admin, and PressWOW Social Image clamps values outside `10` to `100` on save. | Sets JPEG compression quality for newly generated 1200x630 social images. Higher values preserve more detail and produce larger files. Existing images keep their previous quality until you regenerate them. |
| **Twitter card** | **Summary with Large Image** (`summary_large_image`) | **Summary with Large Image** (`summary_large_image`) or **Summary** (`summary`). Invalid values fall back to **Summary with Large Image** on save. | Sets the `content` value of the `<meta name="twitter:card">` tag on singular posts that have a generated social image. |

## Post Types settings

The **Post Types** table lists every public WordPress post type on your site except media attachments and any post types excluded by a developer filter. For details about filtering excluded post types and option storage, see [Hooks, constants, and storage](./developer/hooks-constants-and-storage.md).

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Post Type** | Site post types | Read-only display label for each eligible public post type (such as **Posts** and **Pages**). | Identifies the post type controlled by the settings in that row. |
| **Active** | Selected for **Posts**; cleared for other post types | Checkbox for each post type. Clearing **Active** immediately disables and clears **Generate Automatically** in the same row. Saving with every **Active** checkbox cleared turns off social images across all post types. | Enables or disables PressWOW Social Image for that post type across Gutenberg, manual generation, batch regeneration, and PressWOW Bulk Edit. |
| **Generate Automatically** | Selected for **Posts**; cleared for other post types | Checkbox for each post type. Enabled only while **Active** is selected in the same row. Saving always restricts automatic generation to active post types. | Generates or updates the social image automatically when a published post is saved or when its featured image, template, or image headline changes, provided a template is available and the inputs change. |
| **Default Template** | **No default template** | Dropdown listing **No default template** and every published template in alphabetical order. | Selects the template used for automatic generation, manual generation, and batch regeneration when a post uses **Use default** instead of a post-specific template override. |

**Note:** **Default Template** lists all published templates so you can assign a site-wide default from one place. To make a template selectable in the Gutenberg **Template** dropdown and show the **Image Headline** field for a post type, also select that post type under **Assign to Post Types** in the [Template editor](./template-editor.md).

### Post type modes

Combining **Active** and **Generate Automatically** puts each post type into one of three operating modes. For details about the Gutenberg sidebar and batch regeneration screens, see [Editor and regeneration](./editor-and-regeneration.md).

| Capability | Deactivated (**Active** cleared) | Active, manual-only (**Active** selected, **Generate Automatically** cleared) | Active, automatic (**Active** selected, **Generate Automatically** selected) |
| --- | --- | --- | --- |
| **Gutenberg Social Image sidebar** | Hidden. | Shown for post types that support featured images. Displays a **Generate** button before an image exists, then shows the preview and **Regenerate** icon button. | Shown for post types that support featured images. Displays a note that the image generates on publish before an image exists, along with the **Regenerate** icon button. |
| **Automatic generation on publish or update** | Off. | Off. Saving or updating a published post does not generate an image automatically. | On. Saving a published post or changing its featured image, template, or image headline regenerates the image when inputs change. |
| **Manual Generate and Regenerate** | Unavailable. | Available in Gutenberg when the post has a featured image and a usable template. | Available in Gutenberg when the post has a featured image and a usable template. |
| **Batch Regenerate tab** | Post type does not appear on the **Regenerate** tab. | Post type appears on the **Regenerate** tab when it has published posts. | Post type appears on the **Regenerate** tab when it has published posts. |
| **PressWOW Bulk Edit columns** | Not registered. | Registers the **Social Image Headline** and **Social Image Template** columns as optional fields (hidden until enabled in **Field Selection**). | Registers the **Social Image Headline** and **Social Image Template** columns as optional fields (hidden until enabled in **Field Selection**). |

## Custom Fonts settings

The **Custom Fonts** section registers local TrueType (`.ttf`) font files so you can select them in the template editor. For a walkthrough of uploading and assigning a custom font, see [Add custom fonts](../guides/add-custom-fonts.md).

![The Custom Fonts section under Settings > Social Image > Settings showing a custom font family named Editorial Sans with two Normal variants for weights 400 and 700 pointing to local TTF URLs, Select and Remove buttons, Add Variant, Add Font Family, and Save Settings.](../guides/settings-custom-fonts.png)

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Family name** | Empty | Plain text label for the font family. PressWOW Social Image discards families with an empty name or no valid variant URLs on save. | Adds the font family name to the **Font Family** dropdown in the template editor and matches text layers using that family. |
| **Weight** | `400` | Dropdown with numeric weights `300`, `400`, `500`, `600`, `700`, and `900`. Invalid values fall back to `400` on save. | Tags the font variant file with its numeric weight for template rendering and weight matching. |
| **Style** | **Normal** | Dropdown with **Normal** or **Italic**. Invalid values fall back to **Normal** on save. | Tags the font variant file as upright (**Normal**) or **Italic** for template rendering and style matching. |
| **File** and **Select** | Empty | URL field accepting an `http` or `https` URL to a local `.ttf` file. Selecting **Select** opens the WordPress Media Library modal (**Select font file** / **Use this file**) to upload or choose a font file. PressWOW Social Image discards variant rows with an empty or invalid URL on save. | Points the template editor preview and server image generator to the `.ttf` file for that weight and style. |
| **Add Variant** | Action button | Inserts a new variant row inside the current font family with weight `400`, style **Normal**, and an empty **File** field. | Lets you register additional weights or italic files under the same font family. |
| **Remove** | Action link | Appears in the font family header (removes the entire family) and in each variant row's **Actions** column (removes that variant). | Removes the family or variant from the form; changes take effect when you select **Save Settings**. |
| **Add Font Family** | Action button | Inserts a new font family card containing one default variant row (`400`, **Normal**, empty **File** field). | Starts a new custom font family entry. |
| **Save Settings** | Submit button | Saves all changes across **General**, **Post Types**, and **Custom Fonts** together. | Stores the settings and updates available fonts in the template editor immediately. |

### Bundled Inter font

PressWOW Social Image bundles the Inter font family in four variants so templates work without uploading custom fonts:

- Regular (`400`, normal)
- Bold (`700`, normal)
- Italic (`400`, italic)
- Bold Italic (`700`, italic)

When a text layer uses bundled Inter, weights `700`, `800`, and `900` resolve to Inter Bold (`700`), and lighter weights resolve to Inter Regular (`400`). If you register a custom font family named `Inter`, your custom variants take precedence over the bundled Inter files.

### Font upload and file location rules

PressWOW Social Image applies three constraints to custom font files:

- Only WordPress Administrators can upload `.ttf` files through the Media Library. WordPress checks that the uploaded file has a valid TrueType or OpenType font header before accepting the upload.
- Every variant URL must resolve to a local `.ttf` file stored inside your WordPress uploads directory, active theme directory, parent theme directory, or plugins directory. PressWOW Social Image ignores external font URLs and other formats (such as `.woff2` or `.otf`) during image generation. For details about path security internals, see [Hooks, constants, and storage](./developer/hooks-constants-and-storage.md).
- PressWOW Social Image does not read fonts from the WordPress Font Library automatically. To use a font installed through the Site Editor Font Library, register its local `.ttf` file URL in **Custom Fonts**.

### Weight and style matching

When rendering a text layer, PressWOW Social Image selects a `.ttf` file in the following order:

1. Exact match in the requested custom font family (case-insensitive family name match, exact style, and exact numeric weight).
2. Closest numeric weight in the same style within that custom font family.
3. Closest numeric weight in the opposite style (`normal` or `italic`) within that custom font family.
4. Bundled Inter matching the requested style and weight bucket (`700` for weights `700` to `900`, `400` otherwise) if the layer requests `Inter` and no custom `Inter` file matches.
5. Bundled Inter Regular (`400`, normal) as the final fallback if the requested family or file is unavailable.
