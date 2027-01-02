---
# docs-prior-knowledge: Familiar with Open Graph meta tags, Twitter Cards, WordPress embeds, and RSS or Atom feeds.
# docs-task: Verify the exact HTML meta tags, oEmbed fields, and RSS2 or Atom XML elements that PressWOW Social Image outputs on the frontend.
# docs-goal: Know every emitted tag, when output appears or stays omitted, how alt text and SEO plugin overrides work, and how feed fallback and password protection behave.
# docs-scope: Complete reference table of Open Graph and Twitter Card meta tags on singular views (generated image only, alt text from featured image), SEO plugin image overrides (Yoast SEO, Rank Math, SEOPress) and PressWOW SEO compatibility, WordPress oEmbed and embed card thumbnail overrides, RSS2 and Atom Media RSS (xmlns:media, media:content, media:thumbnail) and enclosure output (generated image with featured-image fallback, native enclosure precedence, password-protected post suppression), and links to feed filters in Developer reference.
# docs-out-of-scope: PHP filter code examples and internal resolver caching (link to Developer reference).
title: Frontend meta tags, embeds, and feeds
order: 40
seo:
  description: Complete reference for Open Graph and Twitter Card meta tags, SEO plugin image overrides, WordPress oEmbed thumbnails, and RSS2 and Atom feed elements emitted by PressWOW Social Image.
---

PressWOW Social Image outputs Open Graph and Twitter Card `<meta>` tags on singular views, supplies generated social images to supported SEO plugins and WordPress embeds, and adds Media RSS and enclosure elements to RSS2 and Atom feeds.

## Open Graph and Twitter Card meta tags

PressWOW Social Image prints `<meta>` tags inside `<head>` only on singular views (individual posts, pages, and custom post types) that have a generated social image. Archive pages, search results, and singular posts without a generated social image produce no `<meta>` tags from the plugin. Unlike feeds, `<meta>` tag output does not fall back to the featured image.

To generate or regenerate a post’s social image, see [Gutenberg sidebar, regeneration, and integrations](./editor-and-regeneration.md).

On singular views with a generated social image, PressWOW Social Image emits these `<meta>` tags:

| Meta tag | Value | When emitted |
| --- | --- | --- |
| `meta[name="image"][property="og:image"]` | Full URL of the generated social image. | Always emitted when a generated social image exists. |
| `meta[property="og:image:secure_url"]` | HTTPS URL of the generated social image (scheme normalized to `https`). | Always emitted when a generated social image exists. |
| `meta[property="og:image:alt"]` | Alt text from the post’s featured image, with HTML tags removed and outer whitespace trimmed. Empty (`""`) if the post has no featured image or no alt text. | Always emitted when a generated social image exists. |
| `meta[property="og:image:width"]` | Pixel width of the generated social image (`1200`). | Emitted when the image width is greater than `0`. |
| `meta[property="og:image:height"]` | Pixel height of the generated social image (`630`). | Emitted when the image height is greater than `0`. |
| `meta[property="og:image:type"]` | Image media type (`image/jpeg` for generated images). | Always emitted when a generated social image exists. |
| `meta[name="twitter:card"]` | Value of the **Twitter card** setting (`summary_large_image` by default, or `summary`). | Always emitted when a generated social image exists. |
| `meta[name="twitter:image"]` | Full URL of the generated social image. | Always emitted when a generated social image exists. |
| `meta[name="twitter:image:alt"]` | Alt text from the post’s featured image, with HTML tags removed and outer whitespace trimmed. Empty (`""`) if the post has no featured image or no alt text. | Always emitted when a generated social image exists. |

You can change the `twitter:card` value under **Settings** > **Social Image** > **Settings**. For option details, see [Settings and custom fonts](./settings.md).

Because PressWOW Social Image hides generated social images from the Media Library, it reads `og:image:alt` and `twitter:image:alt` from the post’s featured image. Set descriptive alt text on the featured image to populate both tags.

This HTML snippet shows the `<meta>` tags emitted on a singular post at `example.com` with the default **Twitter card** setting.

```html
<meta name="image" property="og:image" content="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" />
<meta property="og:image:secure_url" content="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" />
<meta property="og:image:alt" content="Quarterly product update banner" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:type" content="image/jpeg" />
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:image" content="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" />
<meta name="twitter:image:alt" content="Quarterly product update banner" />
```

## SEO plugin compatibility

When a supported third-party SEO plugin is active, PressWOW Social Image overrides that plugin’s social image URLs on singular views whenever a generated social image exists. If a post has no generated social image, the SEO plugin keeps its own image selection.

Supported SEO plugins interact with PressWOW Social Image in these ways:

| SEO plugin | Behavior on singular views with a generated social image |
| --- | --- |
| Yoast SEO | Overrides the Open Graph image and Twitter image URLs from Yoast SEO with the generated social image URL. |
| Rank Math | Overrides the Facebook (Open Graph) image and Twitter image URLs from Rank Math with the generated social image URL. |
| SEOPress | Overrides the Open Graph thumbnail URL from SEOPress with the generated social image URL. |
| PressWOW SEO | Works alongside PressWOW SEO without overrides or duplicate image tags. The **SEO Meta** feature in PressWOW SEO emits page metadata (`og:title`, `og:description`, `og:url`, `og:type`, `og:site_name`, `og:logo`, `og:locale`, article timestamps, and Twitter text tags) and omits `og:image`, `twitter:card`, and `twitter:image` tags so PressWOW Social Image supplies them. |

For exact third-party filter names and hook priorities, see [PHP hooks, constants, and storage](./developer/hooks-constants-and-storage.md).

## WordPress oEmbed and embed cards

When another site requests oEmbed data for a post that has a generated social image, PressWOW Social Image updates the oEmbed thumbnail fields:

- Sets `thumbnail_url` to the generated social image URL.
- Sets `thumbnail_width` to the generated social image width (`1200`) when available.
- Sets `thumbnail_height` to the generated social image height (`630`) when available.

When WordPress renders an embedded post card on a singular embed view, PressWOW Social Image also replaces the embed card thumbnail with the generated social image. If a post has no generated social image, WordPress keeps its default oEmbed and embed card thumbnail behavior.

## RSS2 and Atom feeds

PressWOW Social Image extends WordPress RSS2 (`/feed/`) and Atom (`/feed/atom/`) feeds with Media RSS and enclosure elements. Both feed formats receive the Media RSS XML namespace declaration (`xmlns:media="http://search.yahoo.com/mrss/"`) on the feed root element.

### Image selection and fallback

Unlike `<meta>` tags and embeds, feed output uses a two-step image selection for each post:

1. If a generated social image exists, PressWOW Social Image uses it.
2. If no generated social image exists, PressWOW Social Image falls back to the post’s featured image.

If a post has neither a generated social image nor a featured image, PressWOW Social Image emits no media or enclosure elements for that item.

### Emitted feed elements

PressWOW Social Image adds these XML elements to RSS2 items and Atom entries:

| Element | Feed format | Attributes | When emitted |
| --- | --- | --- | --- |
| `<media:content>` | RSS2 and Atom | `url`, `type` (image media type), `medium="image"`, plus `width`, `height`, and `fileSize` (bytes) when each value is greater than `0`. | Emitted for every non-protected post that resolves to a generated or featured image. |
| `<media:thumbnail>` | RSS2 and Atom | `url`, plus `width` and `height` when each value is greater than `0`. | Emitted for every non-protected post that resolves to a generated or featured image. |
| `<enclosure>` | RSS2 | `url`, `length` (file size in bytes), `type` (image media type). | Emitted when file size is available and the post has no built-in WordPress `enclosure` custom field. |
| `<link rel="enclosure">` | Atom | `href`, `rel="enclosure"`, `length` (file size in bytes), `type` (image media type). | Emitted when file size is available and the post has no built-in WordPress `enclosure` custom field. |

### Enclosure omission and password protection

PressWOW Social Image suppresses enclosure or all feed image elements in three cases:

- **Existing enclosure:** If a post already has a value in the built-in WordPress `enclosure` custom field (such as a podcast audio file), PressWOW Social Image omits `<enclosure>` (RSS2) and `<link rel="enclosure">` (Atom). The `<media:content>` and `<media:thumbnail>` elements still appear.
- **Unavailable file size:** If PressWOW Social Image cannot read the image file size in bytes, it omits `<enclosure>` (RSS2) and `<link rel="enclosure">` (Atom). The `<media:content>` and `<media:thumbnail>` elements still appear.
- **Password-protected posts:** PressWOW Social Image omits all feed image elements (`<media:content>`, `<media:thumbnail>`, and enclosures) for password-protected posts so public feeds do not expose protected image URLs.

For an RSS2 `<item>` on `example.com`, PressWOW Social Image outputs these elements:

```xml
<media:content url="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" type="image/jpeg" medium="image" width="1200" height="630" fileSize="84210" />
<media:thumbnail url="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" width="1200" height="630" />
<enclosure url="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" length="84210" type="image/jpeg" />
```

For the matching Atom `<entry>`, PressWOW Social Image outputs these elements:

```xml
<media:content url="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" type="image/jpeg" medium="image" width="1200" height="630" fileSize="84210" />
<media:thumbnail url="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" width="1200" height="630" />
<link href="https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg" rel="enclosure" length="84210" type="image/jpeg" />
```

You can customize feed image data, disable feed image tags, or disable enclosure elements for each post with PHP filters. For filter signatures and examples, see [PHP hooks, constants, and storage](./developer/hooks-constants-and-storage.md).
