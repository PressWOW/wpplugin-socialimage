---
# docs-prior-knowledge: Administrator who knows how to edit a template under Settings > Social Image.
# docs-task: Upload TrueType (.ttf) font files, register weight and style variants under Settings > Social Image > Settings, and apply the custom font to a text layer.
# docs-goal: Have a custom font family available in the Template Editor and rendered in generated social images.
# docs-scope: Administrator capability requirement, adding a font family and weight/style variants using Select (Media Library upload or file selection), saving settings, picking the custom font in the Template Editor, and confirming the font appears in the canvas preview and generated image.
# docs-out-of-scope: Complete weight/style fallback matching tables and path containment internals (link to Reference > Settings and custom fonts and Developer reference), or WordPress Font Library management.
# docs-screenshot: settings-custom-fonts.png - Settings > Social Image > Settings tab, 1280px desktop, en_US light WP Admin, cropped to Custom Fonts showing "Editorial Sans" with 400 Normal and 700 Normal .ttf variants, Select buttons, Add Variant, and Add Font Family.
title: Add custom fonts
order: 30
seo:
  description: Upload .ttf font files, register weight and style variants, and apply custom fonts to text layers in PressWOW Social Image.
---

Register custom TrueType font files in PressWOW Social Image so your brand typography appears alongside the bundled Inter font in the Template Editor and in generated 1200x630 social images.

## Prerequisites

Before you start, complete these prerequisites:

- Sign in with an Administrator account. Only administrators can open **Settings** > **Social Image** and upload `.ttf` font files.
- Have one or more TrueType (`.ttf`) font files ready to upload, or `.ttf` files already hosted on your site in your uploads, active theme, parent theme, or plugins directory. PressWOW Social Image does not support WOFF or WOFF2 files and does not read fonts from the WordPress Font Library.
- Create at least one template with a text layer under **Settings** > **Social Image**. To build a template first, see [Create a social image template](./create-a-social-image-template.md).

## Register a custom font family

Each font family groups one or more weight and style variants under a single name that appears in the Template Editor.

1. In WordPress Admin, select **Settings** > **Social Image**, then select the **Settings** tab and scroll to **Custom Fonts**.
2. Under **Custom Fonts**, select **Add Font Family**. WordPress inserts a new font family card with an empty **Family name** field and one default variant row set to **400** and **Normal**.
3. In **Family name**, enter the name you want to see in the Template Editor (for example, `Editorial Sans`).
4. In the first variant row, select the **Weight** (**300**, **400**, **500**, **600**, **700**, or **900**) and **Style** (**Normal** or **Italic**) that match your font file.
5. If your `.ttf` file is already hosted on your site in your uploads, active theme, parent theme, or plugins directory, enter its URL directly in **File**. Otherwise, in the **File** column for that row, select **Select**. In the **Select font file** Media Library dialog, upload or select your `.ttf` file, then select **Use this file**. The file URL fills the **File** field.
6. Optional: To add another weight or an italic variant under the same family, inside the font family card, select **Add Variant**, select **Weight** and **Style** (for example, **700** and **Normal** for bold headlines), and attach the matching `.ttf` file.
7. Confirm that each font family has a **Family name** and at least one variant with a **File** URL, because PressWOW Social Image discards incomplete entries on save. Then select **Save Settings**. WordPress saves the font family and its variants.

To remove a variant or an entire family later, select **Remove** on that row or family card, then select **Save Settings**.

![Custom Fonts section on the Settings > Social Image > Settings tab showing the Editorial Sans font family with 400 Normal and 700 Normal variants pointing to local .ttf files, Select and Remove controls on each row, Add Variant, Add Font Family, and Save Settings](./settings-custom-fonts.png)

For full custom font rules and how PressWOW Social Image matches weights and styles when an exact variant is missing, read about [Settings and custom fonts](../reference/settings.md). For upload validation and file path restrictions, read about [PHP hooks, constants, and storage](../reference/developer/hooks-constants-and-storage.md).

## Apply the custom font in a template

Saved custom font families appear in the Template Editor’s **Font Family** dropdown with a **(custom)** label.

1. In WordPress Admin, select **Settings** > **Social Image**. WordPress opens the **Templates** tab.
2. Select the template you want to update to open the **Edit Template** screen.
3. On the canvas or in the **Layers** list, select a text layer (such as **Image Headline** or **Title**).
4. In the property panel under **Layers**, open **Font Family** and select your custom family, such as **Editorial Sans (custom)**. The canvas preview updates with the custom font.
5. Confirm that **Font Weight** and **Font Style** match the variants you registered for that family.
6. In the upper-right corner of the editor, select **Save Template**. WordPress saves the template and displays a **Template saved.** notice.

## Confirm the custom font in a generated image

Regenerating a post’s social image confirms that your `.ttf` file produces the same typeface shown on the canvas.

1. In WordPress Admin, open Gutenberg for a published post that uses the updated template and has a featured image.
2. In the document settings sidebar, open the **Social Image** panel.
3. Next to **Preview**, select **Regenerate**. If the post has no generated image and automatic generation is off for that post type, select **Generate** instead.
4. Under **Preview**, check the updated image to confirm that the text layer renders in your custom font.
5. Optional: Select the preview image to inspect the full-size 1200x630 image in a new browser tab.

If the generated image renders in the bundled Inter font instead of your custom font, confirm that the **File** URL points to a valid `.ttf` file hosted on your own site rather than an external host or a WOFF/WOFF2 file.

To apply the updated template to all previously published posts, see [Regenerate existing social images](./regenerate-existing-social-images.md).
