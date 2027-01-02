---
# docs-prior-knowledge: Familiar with Settings > Social Image in WordPress Admin.
# docs-task: Look up every template list action, canvas interaction, layer type, text placeholder, shape property, image fit mode, and rendering limit in the Template Editor.
# docs-goal: Know every exact UI control, default value, allowed range, and visual effect when creating or auditing templates.
# docs-scope: Templates list columns and row actions (Edit, Clone, Delete), 1200x630 canvas and drag/resize/stacking rules, Layers panel, Background Color, Assign to Post Types, and complete 4-column tables for all 4 layer types (Featured Image, Image, Text with all 6 placeholder types and wrapping/truncation/shadow/underline rules, Shape with Rectangle/Circle/Line), plus supported source image formats and limits.
# docs-out-of-scope: Step-by-step tutorial (link to Create a social image template), global settings (link to Settings and custom fonts), or raw JSON config schema (link to Developer reference).
# docs-screenshot: ../guides/template-editor-canvas.png - Edit Template screen overview showing canvas, Add Layer, Layers, Background Color, and Assign to Post Types.
# docs-screenshot: template-editor-text-properties.png - Tight crop of the Edit Template property panel with an Image Headline text layer selected, showing X/Y/W/H, Font Family, Font Size, Font Weight, Font Style, Text Decoration, Color, Text Align, Vertical Align, Line Height, Text Shadow, and Shadow Color.
title: Template editor and layers
order: 10
seo:
  description: Complete reference for the PressWOW Social Image Template Editor, 1200x630 canvas, layer stacking, Featured Image, Image, Text placeholders, and Shape options.
---

The Template Editor under **Settings** > **Social Image** lets you build reusable `1200` × `630` px layouts from featured images, static images, dynamic text fields, and geometric shapes. For a guided walkthrough of building a template, see [Create a social image template](../guides/create-a-social-image-template.md).

## Templates list screen

Open **Settings** > **Social Image** > **Templates** to manage your templates. When no templates exist, the screen displays a prompt to create your first template. Once you add templates, the table lists up to 100 templates sorted alphabetically by title.

Each button, column, and row action on the **Templates** screen behaves as listed in this table.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Add New** | Enabled | Button next to the **Templates** heading. | Creates a template named `Untitled Template` with 0 layers and a `#000000` background, then opens it in **Edit Template**. |
| **Template Name** | `Untitled Template` on creation | Primary column showing each template’s title as a link and its row actions when you hold the pointer over the row. | Opens the template in **Edit Template** when selected. |
| **Post Types** | `—` | Comma-separated list of assigned post type labels, or `—` when none are assigned. | Shows which post types can use the template. |
| **Layers** | `0` | Integer count of all layers in the template, including hidden layers. | Summarizes how many layers the template contains. |
| **Edit** | Shown on every row | Row action under **Template Name**. | Opens the template in **Edit Template**. |
| **Clone** | Shown on every row | Row action under **Template Name**. A developer filter can hide this action; see [Hooks, constants, and storage](./developer/hooks-constants-and-storage.md). | Creates a copy named `Copy of <original title>` with the same layers, background color, and assigned post types, then opens the copy in **Edit Template**. |
| **Delete** | Shown on every row | Row action under **Template Name**. Opens a browser confirmation prompt (`Delete this template?`). | Permanently deletes the template on confirmation and returns to **Templates** with a `Template deleted.` notice. |

## Canvas and template controls

Selecting **Add New**, **Edit**, or **Clone** opens the **Edit Template** screen. The left side displays the `1200` × `630` px output canvas scaled to `600` × `315` px for editing. The right sidebar contains **Add Layer**, **Layers**, the active layer’s property panel, **Background Color**, and **Assign to Post Types**.

![Edit Template screen showing the Article Banner title input, Save Template button, 600x315 canvas preview with five layers, Add Layer dropdown set to Featured Image, Layers list, Background Color set to #0f172a, and Assign to Post Types selected for Posts and Pages](../guides/template-editor-canvas.png)

Use these template-level controls and canvas interactions on the **Edit Template** screen.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **← Back to Templates** | Link | Returns to **Settings** > **Social Image** > **Templates**. | Leaves the editor without saving pending changes. |
| **Add title** | `Untitled Template` (when created with **Add New**) | Single-line text input. | Sets the template name shown in **Templates** and in Gutenberg template pickers. |
| **Save Template** | Enabled when title is non-empty | Primary button; disabled when the title is empty or while saving (label changes to **Saving…**). | Saves the title, background color, layers, and assigned post types, then shows a `Template saved.` notice. |
| **Canvas** | `1200` × `630` px (`600` × `315` px preview) | Select a visible layer to inspect it, or select empty canvas space to deselect. Drag a selected layer to move it inside the `1200` × `630` px bounds. Drag the bottom-right handle to resize it (minimum `50` px wide by `20` px high, clamped to the canvas; static **Image** layers preserve their aspect ratio while dragging). | Updates the layer’s **X**, **Y**, **W**, and **H** coordinates in real time. |
| **Add Layer** | **Featured Image** selected | Grouped dropdown (**Featured Image**, **Text**, **Shape**, **Image**) with a `+` button. Selecting **Add Image** opens the WordPress Media Library image picker before inserting the layer. | Appends the chosen layer to the top of the layer stack and selects it. |
| **Background Color** | `#000000` | Color swatch picker (without transparency) and hex text input. | Sets the solid background fill rendered behind all layers. |
| **Assign to Post Types** | None selected | Checkboxes for every public post type except media attachments and any post types excluded by a developer filter (see [Hooks, constants, and storage](./developer/hooks-constants-and-storage.md)). | Controls which post types can select this template as a per-post override in Gutenberg. |

## Layers panel

The **Layers** panel lists every layer in visual stacking order from front to back. The topmost row renders on top of every row beneath it on both the editor canvas and the generated JPEG.

Each row in **Layers** provides these controls for stacking order, visibility, and removal.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Stacking order** (drag handle) | New layers appear at the top | Drag any row by its grip icon and drop it onto another row. | Reorders which layers appear in front of or behind other layers. |
| **Hide** / **Show** (eye button) | Visible (**Hide** action) | Toggles visibility for that layer without deleting it. | Hidden layers stay in **Layers** and remain editable, but do not appear on the canvas or in generated images. |
| **Layer type badge** | Set by layer type | Read-only badge: `F` (Featured Image), `T` (Text), `S` (Shape), or `I` (Image). | Identifies the layer type next to its name. |
| **Layer row** | Unselected | Select a row, or when a row has focus, press `Enter` or `Space`. | Selects the layer on the canvas and opens its property panel under **Layers**. |
| **Delete Layer** (`×` button) | None | Opens a **Delete Layer** confirmation modal (`Are you sure you want to delete this layer?`) with **Cancel** and **Delete**. | Removes the layer from the template on confirmation. Select **Save Template** to keep the change. |

## Shared position and size controls

Selecting any layer opens its property panel under **Layers**. Every layer type shares four geometry fields measured in output canvas pixels, with `(0, 0)` at the top-left corner of the `1200` × `630` px canvas.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **X** | Varies by layer type | Integer horizontal offset in pixels from the left edge of the canvas. Clearing the field falls back to `0`. | Moves the layer left or right on the canvas. |
| **Y** | Varies by layer type | Integer vertical offset in pixels from the top edge of the canvas. Clearing the field falls back to `0`. | Moves the layer up or down on the canvas. |
| **W** | Varies by layer type | Integer layer width in pixels (accepts `0`, such as for a vertical **Line**). Clearing the field falls back to `50`. | Sets the horizontal size of the layer box (or horizontal delta for a **Line** shape). |
| **H** | Varies by layer type | Integer layer height in pixels (accepts `0`, such as for a horizontal **Line**). Clearing the field falls back to `20`. | Sets the vertical size of the layer box (or vertical delta for a **Line** shape). |

Each layer type starts with its own default geometry when inserted through **Add Layer**:

- **Featured Image:** `X: 0`, `Y: 0`, `W: 1200`, `H: 630`.
- **Image:** `X: 0`, `Y: 0`; **W** and **H** scale down to fit inside `1200` × `630` px while keeping the selected image’s aspect ratio (smaller images keep their original dimensions).
- **Text** (all six placeholders): `X: 50`, `Y: 400`, `W: 500`, `H: 80`.
- **Shape** (**Rectangle**, **Circle**, and **Line**): `X: 0`, `Y: 450`, `W: 1200`, `H: 180`.

## Featured Image layer

A **Featured Image** layer renders the post’s WordPress Featured Image inside its **W** × **H** bounding box. During automatic generation on publish, if a post has no featured image, this layer renders nothing and leaves the template’s **Background Color** and remaining layers visible; during manual generation in Gutenberg or batch regeneration, PressWOW Social Image skips posts without a featured image (see [Gutenberg sidebar, regeneration, and integrations](./editor-and-regeneration.md) for full generation rules).

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Image Size** | **Custom** | **Custom** or any registered WordPress image size with non-zero dimensions (listed as `<slug> (<width> × <height>)`). | Selecting a registered preset recalculates **W** and **H** to match that image size’s aspect ratio fitted inside `1200` × `630` px. Switching back to **Custom** keeps the current dimensions. This preset only resizes the layer box; image generation still uses the full-size original featured image file. |
| **Image Fit** | **Cover (crop to fill)** | **Cover (crop to fill)** scales to fill **W** × **H** and center-crops overflow; **Contain (fit inside)** scales to fit completely inside **W** × **H** centered without cropping; **Stretch** scales width and height independently to fill **W** × **H**. | Controls whether the featured image crops, letterboxes, or stretches inside the layer box when generating the JPEG. |

## Image layer

An **Image** layer places a static image from the WordPress Media Library (such as a logo, badge, or watermark) on every image generated from the template. Selecting **Add Image** under **Add Layer** opens the Media Library filtered to images, names the layer after the attachment title (or `Image` if untitled), and auto-fits **W** and **H** inside `1200` × `630` px while keeping the image’s aspect ratio.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Change Image** | Image chosen on insert | Secondary button that opens the WordPress Media Library image picker. | Replaces the layer’s image while keeping its existing **X**, **Y**, **W**, and **H** values. |

Dragging the resize handle on the canvas keeps the layer’s current aspect ratio. To change that ratio, enter custom **W** and **H** values. During JPEG generation, an **Image** layer stretches to fill its exact **W** × **H** box.

## Text layer

A **Text** layer renders dynamic post metadata on the canvas using bundled or custom TrueType (TTF) fonts. Selecting a **Text** layer opens its typography and alignment settings in the property panel.

![Property panel for a selected Image Headline text layer showing X 64, Y 428, W 1072, H 118, Font Family set to Inter (bundled), Font Size 44, Font Weight Bold, Font Style Normal, Text Decoration None, Color #ffffff, Left and Top alignment, Line Height 1.2, Text Shadow enabled, and Shadow Color #0f172a](./template-editor-text-properties.png)

### Dynamic text placeholders

Under **Add Layer** > **Text**, select one of six placeholder types. PressWOW Social Image decodes HTML entities (such as `&amp;` or typographic quotes) in every resolved placeholder before rendering.

| Placeholder | Canvas preview text | Rendered value |
| --- | --- | --- |
| **Title** | `Sample Post Title` | The post’s title. |
| **Date** | `February 17, 2026` | The post’s publication date formatted with the site’s WordPress date format. |
| **Author** | `Jane Doe` | The post author’s public display name. |
| **Categories** | `Technology, Design` | All assigned category names separated by `, ` (comma and space), or empty when the post has no categories. |
| **Tags** | `WordPress, Plugin` | All assigned tag names separated by `, ` (comma and space), or empty when the post has no tags. |
| **Image Headline** | `Image Headline` | The post’s custom **Image Headline** value if non-empty after trimming whitespace; otherwise falls back to the post’s title. |

### Text properties

These 11 controls configure typography, alignment, and drop shadows for a selected **Text** layer.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Font Family** | **Inter (bundled)** | **Inter (bundled)** plus any custom TTF font families added under **Settings** > **Social Image** > **Settings** (labeled `<Family> (custom)`). For upload steps, see [Settings and custom fonts](./settings.md). | Sets the typeface rendered on the canvas and in generated images. |
| **Font Size** | `32` | Slider and number input, `12` to `120` px, step `1`. | Sets the text size in output canvas pixels (shown at 50% scale in the editor). |
| **Font Weight** | **Bold** (on insert) | **Light**, **Normal**, **Bold**, or **Black**. If unset in saved template data, PressWOW Social Image uses **Normal**. | Selects the closest matching weight variant. **Inter (bundled)** maps **Light** and **Normal** to Regular (`400`) and **Bold** and **Black** to Bold (`700`); custom fonts pick the closest uploaded weight for the active style. |
| **Font Style** | **Normal** | **Normal** or **Italic**. | Switches between upright and italic font variants. |
| **Text Decoration** | **None** | **None** or **Underline**. | Draws an underline beneath each rendered line in the layer’s **Color**; underline thickness scales with **Font Size** (minimum `1` px). |
| **Color** | `#ffffff` | Color swatch picker and hex text input. | Sets the text color and underline color. |
| **Text Align** | **Left** | Button group: **Left**, **Center**, or **Right**. | Aligns each wrapped line horizontally within the layer’s **W** width. |
| **Vertical Align** | **Top** | Button group: **Top**, **Middle**, or **Bottom**. | Positions the wrapped text block vertically inside the layer’s **H** height. |
| **Line Height** | `1.3` | Slider and number input, `0.8` to `3`, step `0.1`. | Multiplies **Font Size** to set vertical baseline spacing (`Font Size × Line Height`). |
| **Text Shadow** | `Off` | Toggle switch (`On` or `Off`). | When enabled, draws a 1 px shadow in all eight directions around each character behind the main text. |
| **Shadow Color** | `#6a6d71` | Color swatch picker and hex text input; appears only when **Text Shadow** is on. | Sets the color of the 1 px text shadow. |

### Word wrapping and overflow truncation

Text wraps at spaces to fit within the layer’s **W** width. PressWOW Social Image calculates the maximum number of lines that fit inside **H** from **Font Size** and **Line Height** (at least 1 line always renders when text is non-empty). When wrapped text exceeds the available height, PressWOW Social Image keeps the lines that fit and appends `...` to the last line, trimming characters from that line in UTF-8 character units until the text and `...` fit within **W**.

## Shape layer

A **Shape** layer draws a rectangle, ellipse, or straight line on the canvas. Common uses include semi-transparent overlay bands behind headlines, accent bars, and borders.

| Setting | Default | Values and behavior | Effect |
| --- | --- | --- | --- |
| **Shape Type** | Chosen subtype on insert (**Rectangle**, **Circle**, or **Line**) | **Rectangle** fills **W** × **H**; **Circle** draws an ellipse inscribed in **W** × **H** (use equal **W** and **H** for a true circle); **Line** draws a straight segment from `(X, Y)` to `(X + W, Y + H)`. | Changes the rendered geometry of the shape layer. |
| **Fill Color** | `#000000` | Color swatch picker and hex text input. | Sets the interior fill color for **Rectangle** and **Circle**. Ignored by **Line** unless **Stroke Color** is omitted. |
| **Stroke Color** | `#ffffff` | Color swatch picker and hex text input. | Sets the border color for **Rectangle** and **Circle** (when **Stroke Width** is greater than `0`) and the line color for **Line**. |
| **Stroke Width** | `0` | Slider and number input, `0` to `20` px, step `1`. | Sets border thickness for **Rectangle** and **Circle** (`0` draws no border). **Line** shapes always render at least `1` px thick (defaulting to `2` px if omitted in saved data). |
| **Opacity** | `0.7` (on insert) | Slider and number input, `0` to `1`, step `0.05`. If unset in saved template data, PressWOW Social Image uses `1`. | Controls transparency from `0` (invisible) to `1` (fully opaque) for both fill and stroke. |

## Supported image formats and limits

PressWOW Social Image enforces these output dimensions, source file formats, and editor limits across all templates.

| Item | Limit or supported value | Behavior |
| --- | --- | --- |
| Output format and size | `1200` × `630` px JPEG | Fixed output dimensions for every generated social image. Under **Settings** > **Social Image** > **Settings**, configure JPEG compression quality; see [Settings and custom fonts](./settings.md). |
| Source image formats | JPEG, PNG, GIF, plus WebP and AVIF when supported by the server’s PHP GD library | Applies to **Featured Image** and **Image** layers. PressWOW Social Image skips missing files or unsupported formats during generation. |
| Templates list | Up to 100 templates | **Settings** > **Social Image** > **Templates** displays up to 100 templates sorted alphabetically by title. |
| Drag-resize minimum | `50` px wide × `20` px high | Enforced when dragging a layer’s resize handle on the canvas, clamped to the `1200` × `630` px canvas bounds. |

For the stored template configuration schema, custom post type details, and template-related filters, see [Hooks, constants, and storage](./developer/hooks-constants-and-storage.md).
