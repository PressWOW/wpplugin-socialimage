---
# docs-prior-knowledge: WordPress PHP developer extending plugins, configuring wp-config.php, or auditing storage and rendering internals.
# docs-task: Hook into social image generation, template admin actions, or feeds; configure optional PressWOW Console constants; inspect public identifiers, template JSON config schema, and storage/rendering behavior.
# docs-goal: Apply exact PHP hook signatures, constants, post meta keys, template JSON schema, and understand server, GD, caching, and uninstall behavior.
# docs-scope: All actions and filters (pwsocimg_image_generated, pwsocimg_excluded_post_types, pwsocimg_show_clone_action, pwsocimg_feed_image_data, pwsocimg_should_output_feed_tags, pwsocimg_should_output_feed_enclosure, pwmlang_should_translate_attachment) and global PHP helpers (pwsocimg_is_internal_attachment, pwsocimg_should_translate_attachment) with signatures and runnable examples; third-party social/oEmbed filters hooked by the plugin; wp-config.php constants (optional PW_CONSOLE_USER, PW_CONSOLE_LICENSE) and plugin constants (PWSOCIMG_*); public identifiers (pwsocimg_template CPT, REST post meta keys _pwsocimg_template_id, _pwsocimg_headline, _pwsocimg_generated_id); template _pwsocimg_config JSON schema; server and storage internals (non-autoloaded pwsocimg_settings option, uploads/pwsocimg/ files, GD image decoding and rendering, _pwsocimg_hash change detection, coalesced shutdown auto-generation, Media Library isolation guard, font SFNT header validation and realpath containment, and Multisite-aware uninstall cleanup).
# docs-out-of-scope: REST and Abilities API route/schema tables (link to WordPress Abilities API and REST API).
title: PHP hooks, constants, and storage
order: 20
seo:
  description: Reference for PressWOW Social Image PHP actions, filters, global helpers, wp-config.php constants, public identifiers, template JSON schema, and server and storage internals.
---

PressWOW Social Image provides PHP actions, filters, global helper functions, configuration constants, public post meta keys, and a template JSON schema for theme and plugin integrations. For programmatic HTTP and agent integrations, see [WordPress Abilities API and REST API](./abilities-and-rest-api.md).

## PHP actions

PressWOW Social Image fires one public action when it generates a social image.

### `pwsocimg_image_generated`

Fires after PressWOW Social Image writes a generated JPEG, registers it as a WordPress attachment, updates `_pwsocimg_generated_id` and `_pwsocimg_hash`, and deletes any previous generated attachment for the post.

```php
do_action( 'pwsocimg_image_generated', int $post_id, int $template_id, int $attachment_id );
```

The action passes three integer parameters to callbacks:

| Parameter | Type | Description |
| --- | --- | --- |
| `$post_id` | `int` | ID of the post whose social image was generated. |
| `$template_id` | `int` | ID of the `pwsocimg_template` post used to render the image. |
| `$attachment_id` | `int` | ID of the generated JPEG attachment. Treat this ID as replaceable because the next regeneration deletes it. |

The following example purges a custom CDN URL cache whenever a post receives a generated social image:

```php
add_action(
	'pwsocimg_image_generated',
	static function ( int $post_id, int $template_id, int $attachment_id ): void {
		$image_url = wp_get_attachment_url( $attachment_id );
		if ( is_string( $image_url ) && '' !== $image_url ) {
			do_action( 'my_site_purge_cdn_url', $image_url, $post_id, $template_id );
		}
	},
	10,
	3
);
```

## PHP filters

Use these filters to customize supported post types, admin row actions, and RSS 2.0 or Atom feed output.

### `pwsocimg_excluded_post_types`

Filters the list of public post type slugs excluded from **Settings** > **Social Image**, the template editor post type picker, and batch regeneration.

```php
apply_filters( 'pwsocimg_excluded_post_types', array $excluded );
```

The filter accepts and returns an array of post type slugs:

| Parameter / return | Type | Default | Description |
| --- | --- | --- | --- |
| `$excluded` | `array<int, string>` | `array( 'attachment' )` | Public post type slugs to omit from Social Image settings and batch regeneration. |
| Return value | `array<int, string>` | `array( 'attachment' )` | Updated list of excluded post type slugs. Non-string entries are ignored. |

The following example excludes a `landing_page` custom post type from Social Image settings and batch regeneration:

```php
add_filter(
	'pwsocimg_excluded_post_types',
	static function ( array $excluded ): array {
		$excluded[] = 'landing_page';
		return $excluded;
	}
);
```

### `pwsocimg_show_clone_action`

Filters whether the **Templates** list table under **Settings** > **Social Image** displays the **Clone** row action.

```php
apply_filters( 'pwsocimg_show_clone_action', bool $show );
```

The filter accepts and returns a boolean value:

| Parameter / return | Type | Default | Description |
| --- | --- | --- | --- |
| `$show` | `bool` | `true` | Whether to render the **Clone** link in template row actions. |
| Return value | `bool` | `true` | Cast to `bool`. Return `false` to hide the **Clone** action. |

The following example hides the **Clone** row action in WordPress Admin:

```php
add_filter( 'pwsocimg_show_clone_action', '__return_false' );
```

### `pwsocimg_feed_image_data`

Filters the resolved feed image metadata for a post before PressWOW Social Image normalizes it and emits RSS 2.0 or Atom tags.

```php
apply_filters( 'pwsocimg_feed_image_data', ?array $image_data, int $post_id, \WP_Post $post, string $feed_type );
```

The filter passes four parameters and accepts a metadata array or `null`:

| Parameter / return | Type | Description |
| --- | --- | --- |
| `$image_data` | `array<string, mixed>\|null` | Resolved image array (generated social image first, then featured image fallback), or `null` when no image is available. |
| `$post_id` | `int` | ID of the current feed post. |
| `$post` | `\WP_Post` | Current feed post object. |
| `$feed_type` | `string` | Feed format: `'rss2'` or `'atom'`. |
| Return value | `array<string, mixed>\|null` | Image metadata array or `null` to suppress all image tags for this entry. |

Valid returned arrays must include a non-empty `url` and a `mime_type` starting with `image/`. The plugin normalizes the following keys:

- `attachment_id` (`int`): Attachment ID, clamped to `0` or greater.
- `url` (`string`): Public image URL.
- `secure_url` (`string`): HTTPS image URL; defaults to `set_url_scheme( $url, 'https' )` when omitted.
- `mime_type` (`string`): Image media type such as `image/jpeg`.
- `width` (`int`): Image width in pixels, clamped to `0` or greater.
- `height` (`int`): Image height in pixels, clamped to `0` or greater.
- `file_size` (`int`): File size in bytes, clamped to `0` or greater.
- `source` (`string`): Origin marker (`'generated'` or `'featured'`).

The following example suppresses feed images when the feed falls back to the featured image instead of a generated social image:

```php
add_filter(
	'pwsocimg_feed_image_data',
	static function ( ?array $image_data, int $post_id, \WP_Post $post, string $feed_type ): ?array {
		if ( ! is_array( $image_data ) || 'generated' !== ( $image_data['source'] ?? '' ) ) {
			return null;
		}
		return $image_data;
	},
	10,
	4
);
```

### `pwsocimg_should_output_feed_tags`

Filters whether PressWOW Social Image outputs `<media:content>`, `<media:thumbnail>`, and enclosure tags for a feed item.

```php
apply_filters( 'pwsocimg_should_output_feed_tags', bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type );
```

The filter passes five parameters and returns a boolean:

| Parameter / return | Type | Default | Description |
| --- | --- | --- | --- |
| `$output` | `bool` | `true` | Whether to emit feed image tags for this item. |
| `$image_data` | `array<string, mixed>` | None | Normalized feed image array. |
| `$post_id` | `int` | None | ID of the current feed post. |
| `$post` | `\WP_Post` | None | Current feed post object. |
| `$feed_type` | `string` | None | Feed format: `'rss2'` or `'atom'`. |
| Return value | `bool` | `true` | Cast to `bool`. Return `false` to skip all image tags for this entry. |

The following example disables feed image tags for Atom feeds and keeps RSS 2.0 output enabled:

```php
add_filter(
	'pwsocimg_should_output_feed_tags',
	static function ( bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type ): bool {
		return 'atom' === $feed_type ? false : $output;
	},
	10,
	5
);
```

### `pwsocimg_should_output_feed_enclosure`

Filters whether PressWOW Social Image outputs an RSS 2.0 `<enclosure>` element or an Atom `<link rel="enclosure">` element for a feed item. The plugin skips enclosure output automatically when `file_size` is `0` or when the post already has a non-empty native `enclosure` custom field.

```php
apply_filters( 'pwsocimg_should_output_feed_enclosure', bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type );
```

The filter passes five parameters and returns a boolean:

| Parameter / return | Type | Default | Description |
| --- | --- | --- | --- |
| `$output` | `bool` | `true` | Whether to emit an enclosure element for this item. |
| `$image_data` | `array<string, mixed>` | None | Normalized feed image array. |
| `$post_id` | `int` | None | ID of the current feed post. |
| `$post` | `\WP_Post` | None | Current feed post object. |
| `$feed_type` | `string` | None | Feed format: `'rss2'` or `'atom'`. |
| Return value | `bool` | `true` | Cast to `bool`. Return `false` to omit the enclosure and keep Media RSS tags. |

The following example disables image enclosures on `podcast` posts so podcast audio enclosures remain untouched:

```php
add_filter(
	'pwsocimg_should_output_feed_enclosure',
	static function ( bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type ): bool {
		return 'podcast' === $post->post_type ? false : $output;
	},
	10,
	5
);
```

## PressWOW plugin integrations and global helpers

PressWOW Social Image integrates with PressWOW Multi-Language, PressWOW Bulk Edit, and PressWOW AI when those plugins are active.

### PressWOW Multi-Language filter and helpers

PressWOW Social Image registers a callback on the `pwmlang_should_translate_attachment` filter (priority `10`, three arguments) so PressWOW Multi-Language skips creating translated attachment records for generated social images and uploaded custom `.ttf` font files.

The plugin exposes two global PHP helper functions in `presswow-socialimage.php`:

- `pwsocimg_is_internal_attachment( int $attachment_id, array $post_data ): bool` returns `true` when `$post_data['post_type']` is `'attachment'` and either the attachment has post meta `_pwsocimg_generated` equal to `'1'` or `$post_data['post_mime_type']` is `'font/sfnt'`.
- `pwsocimg_should_translate_attachment( mixed $translate, mixed $attachment_id, mixed $post_data ): bool` preserves any earlier `false` decision, returns `true` if `$attachment_id` is non-numeric or `$post_data` is not an array, and otherwise returns `! pwsocimg_is_internal_attachment( (int) $attachment_id, $post_data )`.

Because generated attachments receive `_pwsocimg_generated = '1'` through `meta_input` inside `wp_insert_attachment()`, `add_attachment` listeners and `pwmlang_should_translate_attachment` callbacks observe the internal marker immediately.

The following example uses `pwsocimg_is_internal_attachment()` inside a custom media processing hook to skip plugin-managed files:

```php
add_action(
	'add_attachment',
	static function ( int $attachment_id ): void {
		$post_data = get_post( $attachment_id, ARRAY_A );
		if ( ! is_array( $post_data ) || pwsocimg_is_internal_attachment( $attachment_id, $post_data ) ) {
			return;
		}
		// Process ordinary Media Library uploads only.
	}
);
```

### PressWOW Bulk Edit and PressWOW AI

When PressWOW Bulk Edit is active, PressWOW Social Image hooks `pwbulk_register_fields` (priority `10`, two arguments) for every active post type to register two metadata columns:

- `_pwsocimg_headline` (`type: 'text'`, `ai: true`, `ai_template_path: '/plugins/presswow-socialimage/prompt-templates/field-image-headline'`)
- `_pwsocimg_template_id` (`type: 'select'`, with `'0'` mapped to **Use default** plus published templates assigned to that post type, validated against allowed templates on save)

When PressWOW AI is active, both the Gutenberg sidebar panel and PressWOW Bulk Edit use the prompt template path `/plugins/presswow-socialimage/prompt-templates/field-image-headline` for generating social image headlines.

## Third-party social and oEmbed filters

On singular frontend requests that have a generated social image, PressWOW Social Image outputs Open Graph and Twitter Card `<meta>` tags on `wp_head` (priority `2`) and hooks third-party SEO and WordPress oEmbed filters so those integrations reference the generated image. When a post has no generated image, each callback returns the incoming value unchanged.

The following table lists every third-party and WordPress core filter hooked by the plugin:

| Filter | Priority | Behavior when a generated image exists |
| --- | --- | --- |
| `wpseo_opengraph_image` | `999` | Replaces Yoast SEO Open Graph image URL with the generated image URL. |
| `wpseo_twitter_image` | `999` | Replaces Yoast SEO Twitter image URL with the generated image URL. |
| `rank_math/opengraph/facebook/image` | `999` | Replaces Rank Math Facebook image URL with the generated image URL. |
| `rank_math/opengraph/twitter/image` | `999` | Replaces Rank Math Twitter image URL with the generated image URL. |
| `seopress_social_og_thumb` | `999` | Replaces SEOPress Open Graph thumbnail URL with the generated image URL. |
| `oembed_response_data` | `10` | Sets `thumbnail_url` (plus `thumbnail_width` and `thumbnail_height` when greater than `0`) on the oEmbed payload for the post. |
| `embed_thumbnail_id` | `10` | Returns the generated attachment ID for the current singular post. |

## Constants

Define optional update credentials in `wp-config.php`, or read the plugin constants in custom PHP code.

### `wp-config.php` update constants

PressWOW Social Image declares the Update URI `https://console.presswow.com/plugins/presswow-socialimage`. The two `wp-config.php` constants are optional. If you want automated updates from PressWOW Console (`https://console.presswow.com`), define both constants. Without them, the plugin functions normally without contacting PressWOW Console.

| Constant | Type | Required | Description |
| --- | --- | --- | --- |
| `PW_CONSOLE_USER` | `string` | Optional | PressWOW Console account identifier used for HTTP Basic authentication during update checks and package downloads. |
| `PW_CONSOLE_LICENSE` | `string` | Optional | PressWOW Console license key paired with `PW_CONSOLE_USER`. |

The following snippet defines both constants in `wp-config.php`. Replace the placeholder strings with your PressWOW Console credentials:

```php
define( 'PW_CONSOLE_USER', 'your-console-user' );
define( 'PW_CONSOLE_LICENSE', 'your-console-license-key' );
```

The update client reads both constants at request time without storing them in the database. Every update request uses HTTPS only (`https://console.presswow.com`), enforces zero HTTP redirects (`redirection => 0`), streams package downloads directly to a temporary file, and verifies the SHA-256 digest of the downloaded archive against the cached update offer before WordPress installs it.

### Plugin constants

PressWOW Social Image defines five read-only constants in `presswow-socialimage.php`:

| Constant | Type | Value |
| --- | --- | --- |
| `PWSOCIMG_VERSION` | `string` | Installed plugin version string. |
| `PWSOCIMG_FILE` | `string` | Absolute file system path to `presswow-socialimage.php`. |
| `PWSOCIMG_PATH` | `string` | Absolute file system path to the plugin directory with trailing slash. |
| `PWSOCIMG_URL` | `string` | Public URL to the plugin directory with trailing slash. |
| `PWSOCIMG_BASENAME` | `string` | WordPress plugin basename (`presswow-socialimage/presswow-socialimage.php`). |

## Public identifiers and metadata

Use these post type slugs and post meta keys when integrating with WordPress queries, Gutenberg, or the REST API.

### Template post type

Templates are stored as posts of the private custom post type `pwsocimg_template` (`public: false`, `show_ui: false`, `show_in_rest: false`, `supports: ['title']`). Each template post stores two meta keys:

| Meta key | Stored format | Description |
| --- | --- | --- |
| `_pwsocimg_config` | JSON string | Serialized canvas and layer definition matching the template JSON schema. |
| `_pwsocimg_post_types` | `array<int, string>` | Sanitized list of post type slugs assigned to the template. |

To create, update, or delete templates programmatically, use the `pwsocimg/v1/templates` endpoints documented in [WordPress Abilities API and REST API](./abilities-and-rest-api.md).

### REST-visible post meta

PressWOW Social Image registers three single-value post meta keys across all post types (`register_post_meta( '', ... )`) for Gutenberg and REST API integration:

| Meta key | Type | Default | Access and behavior |
| --- | --- | --- | --- |
| `_pwsocimg_template_id` | `integer` | `0` | Template override for each post. `0` uses the default template configured for the post type. Requires `edit_post` capability. |
| `_pwsocimg_headline` | `string` | `''` | Custom headline rendered by `image_headline` text layers. Sanitized with `sanitize_text_field()`. Requires `edit_post` capability. |
| `_pwsocimg_generated_id` | `integer` | `0` | Attachment ID of the current generated social image. Exposed in REST as `readonly: true` with `__return_false` write authorization, and stripped from `POST`, `PUT`, and `PATCH` payloads sent to `WP_REST_Posts_Controller` so Gutenberg saves do not fail. |

### Internal post meta and options

Do not read or mutate the following internal keys directly from external code:

- `_pwsocimg_hash` (post meta): MD5 cache signature used to skip redundant regeneration.
- `_pwsocimg_generated` (attachment post meta): String `'1'` identifying plugin-generated social image attachments.
- `pwsocimg_settings` (WordPress option): Internal, non-autoloaded (`wp_default_autoload_value` returns `false`) settings array storing `jpeg_quality`, `twitter_card`, `active_post_types`, `enabled_post_types`, `default_templates`, and `custom_fonts`.

## Template configuration JSON schema

Each template renders onto a fixed `1200x630` canvas. The `_pwsocimg_config` JSON object contains two top-level keys:

| Field | Type | Default | Description |
| --- | --- | --- | --- |
| `backgroundColor` | `string` | `'#000000'` | Canvas background color as a 3-digit or 6-digit hex value (with or without leading `#`). |
| `layers` | `array<int, object>` | `[]` | Ordered list of layer objects composited from bottom (`layers[0]`) to top (`layers[n-1]`). Any layer without a truthy `visible` property is skipped. Templates created with **Add New** in WordPress Admin or `POST /pwsocimg/v1/templates` without `config.layers` start with `[]`. The template editor seeds a full-canvas `featured_image` layer only when it opens without a template ID or receives no saved `config` object. |

The following JSON object shows a valid `_pwsocimg_config` payload with a featured image background, a translucent overlay rectangle, and a headline layer:

```json
{
  "backgroundColor": "#000000",
  "layers": [
    {
      "id": "layer_1700000000000_bg001",
      "type": "featured_image",
      "name": "Featured Image",
      "visible": true,
      "x": 0,
      "y": 0,
      "width": 1200,
      "height": 630,
      "fit": "cover"
    },
    {
      "id": "layer_1700000000000_sh002",
      "type": "shape",
      "name": "Rectangle",
      "visible": true,
      "x": 0,
      "y": 420,
      "width": 1200,
      "height": 210,
      "shapeType": "rectangle",
      "fillColor": "#000000",
      "strokeColor": "#ffffff",
      "strokeWidth": 0,
      "opacity": 0.7
    },
    {
      "id": "layer_1700000000000_tx003",
      "type": "text",
      "name": "Image Headline",
      "visible": true,
      "x": 60,
      "y": 450,
      "width": 1080,
      "height": 140,
      "textType": "image_headline",
      "fontFamily": "Inter",
      "fontSize": 48,
      "fontWeight": "bold",
      "fontStyle": "normal",
      "textDecoration": "none",
      "color": "#ffffff",
      "textAlign": "left",
      "verticalAlign": "middle",
      "lineHeight": 1.25,
      "textShadow": true,
      "textShadowColor": "#000000"
    }
  ]
}
```

### Shared layer fields

Every layer object supports the following common fields:

| Field | Type | Default | Description |
| --- | --- | --- | --- |
| `id` | `string` | Editor-generated | Unique layer identifier used by the template editor UI. |
| `type` | `string` | Required | Layer renderer: `'featured_image'`, `'image'`, `'text'`, or `'shape'`. Unknown types are ignored. |
| `name` | `string` | Layer type label | Display label shown in the template editor layer list. |
| `visible` | `boolean` | `true` | Must be truthy for the layer to render. |
| `x` | `integer` | Layer-specific | Horizontal offset in pixels from the left edge of the canvas. |
| `y` | `integer` | Layer-specific | Vertical offset in pixels from the top edge of the canvas. |
| `width` | `integer` | Layer-specific | Layer width in pixels. Image, text, rectangle, and circle layers with `width <= 0` are skipped. |
| `height` | `integer` | Layer-specific | Layer height in pixels. Image, text, rectangle, and circle layers with `height <= 0` are skipped. |

### Featured image layer

A `featured_image` layer draws the post featured image (`_thumbnail_id`) inside the configured bounding box.

| Field | Type | Default | Allowed values and behavior |
| --- | --- | --- | --- |
| `x`, `y` | `integer` | `0`, `0` | Top-left position on the canvas. |
| `width`, `height` | `integer` | `1200`, `630` | Target bounding box in pixels. |
| `fit` | `string` | `'cover'` | `'cover'` (center-cropped to fill), `'contain'` (scaled inside box and centered), or `'stretch'` (scaled to exact box dimensions). Any other value behaves as `'cover'`. |
| `imageSize` | `string` | `''` (optional) | Registered WordPress image size slug used by the editor UI to size the layer box. The GD renderer always loads the full-size attachment file. |

### Image layer

An `image` layer draws a static Media Library attachment (such as a logo or frame) stretched to its bounding box.

| Field | Type | Default | Allowed values and behavior |
| --- | --- | --- | --- |
| `x`, `y` | `integer` | `0`, `0` | Top-left position on the canvas. |
| `width`, `height` | `integer` | `1200`, `630` (editor); source dimensions (renderer) | Target bounding box in pixels. The renderer stretches the source image to fit `width` by `height`. |
| `imageId` | `integer` | `0` | WordPress attachment ID of the overlay image. Non-positive IDs or missing files are skipped. |

### Text layer

A `text` layer resolves post metadata, decodes HTML entities (`ENT_QUOTES | ENT_HTML5`, UTF-8), wraps words to `width`, and truncates overflowing text with `...` using UTF-8 character counts.

| Field | Type | Default | Allowed values and behavior |
| --- | --- | --- | --- |
| `x`, `y` | `integer` | `50`, `400` (editor); `0`, `0` (renderer) | Top-left position of the box in pixels. |
| `width`, `height` | `integer` | `500`, `80` | Box dimensions in pixels. Non-positive values skip rendering. |
| `textType` | `string` | `'title'` (renderer) | `'title'`, `'date'`, `'author'`, `'categories'`, `'tags'`, or `'image_headline'`. `'image_headline'` falls back to the post title when `_pwsocimg_headline` is empty or whitespace. |
| `fontFamily` | `string` | `'Inter'` | Custom font family name or `'Inter'`. CSS font stacks and surrounding quotes are stripped to the first family name. |
| `fontSize` | `number` | `32` | Font size in points (`> 0`). |
| `fontWeight` | `string` | `'bold'` (editor); `'normal'` (renderer) | Editor options: `'light'`, `'normal'`, `'bold'`, `'black'`. The font resolver also maps `'thin'`, `'hairline'` (`100`), `'extralight'`, `'ultralight'` (`200`), `'regular'` (`400`), `'medium'` (`500`), `'semibold'`, `'demibold'` (`600`), `'extrabold'`, `'ultrabold'` (`800`), `'heavy'` (`900`), and numeric strings (`'100'` to `'900'`). |
| `fontStyle` | `string` | `'normal'` | `'normal'` or `'italic'`. |
| `textDecoration` | `string` | `'none'` | `'none'` or `'underline'`. Underline draws a line under each rendered line of text. |
| `color` | `string` | `'#ffffff'` | 3-digit or 6-digit hex text color. |
| `textAlign` | `string` | `'left'` | Horizontal alignment inside the box: `'left'`, `'center'`, or `'right'`. |
| `verticalAlign` | `string` | `'top'` | Vertical alignment inside the box: `'top'`, `'middle'`, or `'bottom'`. |
| `lineHeight` | `number` | `1.3` | Line-height multiplier (`> 0`). |
| `textShadow` | `boolean` | `false` | When `true`, draws an 8-direction 1-pixel shadow offset around each line before drawing the foreground text. |
| `textShadowColor` | `string` | `'#6a6d71'` | 3-digit or 6-digit hex color used when `textShadow` is `true`. |

### Shape layer

A `shape` layer draws a filled or stroked rectangle, circle/ellipse, or line with alpha transparency.

| Field | Type | Default | Allowed values and behavior |
| --- | --- | --- | --- |
| `x`, `y` | `integer` | `0`, `450` (editor); `0`, `0` (renderer) | Origin in pixels. For `'line'`, `(x, y)` is the start point and `(x + width, y + height)` is the endpoint. |
| `width`, `height` | `integer` | `1200`, `180` (editor); `100`, `100` (renderer; `height` defaults to `0` for `'line'`) | Dimensions in pixels. For `'line'`, rendering skips only when both `width` and `height` are `0`. |
| `shapeType` | `string` | `'rectangle'` | `'rectangle'`, `'circle'` (ellipse fitted to `width` by `height`), or `'line'`. |
| `fillColor` | `string` | `'#000000'` | 3-digit or 6-digit hex fill color for `'rectangle'` and `'circle'`, and fallback stroke color for `'line'` when `strokeColor` is omitted. |
| `strokeColor` | `string` | `'#ffffff'` | 3-digit or 6-digit hex stroke color. |
| `strokeWidth` | `integer` | `0` (rectangle and circle); `2` (line) | Stroke thickness in pixels. The renderer draws a border on rectangles and circles only when `strokeWidth > 0`, and clamps line thickness to at least `1`. |
| `opacity` | `number` | `0.7` (editor); `1.0` (renderer) | Alpha opacity clamped to the range `0.0` to `1.0`. |

## Server, rendering, and storage internals

PressWOW Social Image manages generated image files, GD rendering, caching, and uninstall cleanup automatically without manual server configuration.

### Generated files and attachment metadata

PressWOW Social Image writes generated images as `1200x630` JPEGs inside `wp-content/uploads/pwsocimg/`. Each filename uses 8 random bytes from `random_bytes()` formatted as `social-image-{post_id}-{16hex}.jpg` and passed through `wp_unique_filename()`.

After `wp_insert_attachment()` registers the JPEG with `meta_input` containing `_pwsocimg_generated => '1'`, the plugin calls `wp_update_attachment_metadata()` directly with `width` (`1200`), `height` (`630`), relative `file` path, `filesize`, an empty `sizes` array, and an empty `image_meta` array. Because the plugin does not call `wp_generate_attachment_metadata()`, WordPress does not generate intermediate thumbnail subsizes for social images.

### GD image decoding and rendering

Rendering requires the PHP `gd` extension. If `gd` is not loaded, PressWOW Social Image skips registering its rendering and admin hooks, displays an error notice in WordPress Admin, and keeps only the PressWOW Console update checker active on `init`.

When loading featured images or overlay image layers, the renderer decodes source files by media type (or extension fallback) for JPEG, PNG, GIF, WebP (when `imagecreatefromwebp()` is available in GD), and AVIF (when `imagecreatefromavif()` is available in GD). The renderer encodes output with `imagejpeg()` using the configured `jpeg_quality` setting (`10` to `100`, default `90`).

### Change detection and auto-generation queue

Automatic generation runs only for published posts whose post type has **Generate Automatically** enabled, and skips autosaves, post revisions, and `pwsocimg_template` posts. Before rendering, the plugin computes an MD5 signature stored in `_pwsocimg_hash` from the following inputs:

- Template ID and configured `jpeg_quality`.
- Featured image attachment ID and modified timestamp (when set).
- Raw `_pwsocimg_config` JSON and the attachment ID and modified timestamp of every `image` layer.
- Post title, post date, author display name, and `_pwsocimg_headline`.
- Assigned `category` and `post_tag` term names, queried lazily with `get_the_terms()` only when a visible `text` layer in the template uses `categories` or `tags`.

When `_pwsocimg_hash` already matches the computed signature, automatic generation skips re-rendering.

Adding, updating, or deleting `_pwsocimg_headline` or `_pwsocimg_template_id`, or adding or updating `_thumbnail_id`, does not trigger immediate rendering. Instead, the plugin queues the post ID in memory and processes each queued post once on the `shutdown` action. When `wp_after_insert_post` handles a post save or explicit regeneration runs, the plugin cancels any pending queued entry for that post ID and suppresses automatic generation during the explicit run so it generates the image at most once per request.

### Safe attachment replacement and Media Library isolation

During regeneration, PressWOW Social Image writes the new JPEG, inserts the new attachment, updates `_pwsocimg_generated_id` and `_pwsocimg_hash`, and only then deletes the previous attachment with `wp_delete_attachment( $previous_id, true )`. While the plugin deletes the previous attachment, a temporary `wp_delete_file` filter prevents unlinking if the resolved path matches the newly written file. If `wp_insert_attachment()` fails, the plugin deletes the orphaned JPEG file unless its path matches the previous attachment.

To keep generated JPEGs out of editorial media workflows, PressWOW Social Image appends a `_pwsocimg_generated NOT EXISTS` clause (wrapping any existing `meta_query` under `'relation' => 'AND'`) to three queries:

- The WordPress Admin Media Library list table (`pre_get_posts` on the `upload` screen).
- The Media Modal (`ajax_query_attachments_args`).
- The WordPress REST API media collection (`rest_attachment_query` for `/wp/v2/media`).

If a generated attachment is deleted externally and `wp_get_attachment_url()` returns `false`, the frontend resolver clears the stale `_pwsocimg_generated_id` and `_pwsocimg_hash` meta keys automatically.

### Custom font upload validation and path containment

Only administrators with `manage_options` can upload custom `.ttf` fonts:

- `upload_mimes` adds `ttf => 'font/sfnt'` only when the target user has `manage_options`.
- `wp_check_filetype_and_ext` re-verifies `manage_options` for `.ttf` filenames and reads the first 4 bytes of the uploaded file to confirm a valid SFNT/TrueType magic header (`\x00\x01\x00\x00`, `true`, or `OTTO`), normalizing valid uploads to `font/sfnt`.

At render time, the font resolver checks custom fonts stored in `pwsocimg_settings` before falling back to the bundled Inter `.ttf` files (`assets/fonts/Inter-Regular.ttf`, `Inter-Bold.ttf`, `Inter-Italic.ttf`, and `Inter-BoldItalic.ttf`). The font resolver maps custom font URLs to local paths and validates them with `realpath()` to confirm that each file exists, ends in `.ttf`, and stays contained inside the uploads directory, active child or parent theme directory, or WordPress plugins directory. Within a matching family, the resolver selects the closest numeric weight in the requested style before falling back across styles.

### Multisite-aware uninstall cleanup

When PressWOW Social Image is deleted through WordPress, `uninstall.php` runs across all sites in a Multisite network (`get_sites()` with `switch_to_blog()` and `restore_current_blog()`) or once on a single-site installation.

For each site, uninstall removes the following items:

- The `pwsocimg_settings` option.
- All `pwsocimg_template` posts (force-deleted in batches of 100).
- All attachments with `_pwsocimg_generated = '1'` (force-deleted with files in batches of 100).
- All seven plugin post meta keys: `_pwsocimg_generated_id`, `_pwsocimg_hash`, `_pwsocimg_template_id`, `_pwsocimg_headline`, `_pwsocimg_generated`, `_pwsocimg_config`, and `_pwsocimg_post_types`.
- The `wp-content/uploads/pwsocimg/` directory if no files remain inside it.

Uninstall preserves ordinary Media Library attachments and any custom `.ttf` font attachments uploaded by administrators.
