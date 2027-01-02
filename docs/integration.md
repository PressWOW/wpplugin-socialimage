# PressWOW Social Image Integration

## Overview

PressWOW Social Image exposes generated-image events, feed controls, authenticated REST endpoints, REST-visible post metadata, WordPress Abilities, and optional PressWOW Bulk Edit, AI, and Multi-Language integrations. External integrations should use these public surfaces rather than internal classes or direct `pwsocimg_settings` option reads.

## Constants and Updates

- `PWSOCIMG_VERSION`: active plugin version.
- `PWSOCIMG_FILE`: main plugin file path.
- `PWSOCIMG_PATH`: absolute plugin directory path.
- `PWSOCIMG_URL`: plugin directory URL.
- `PWSOCIMG_BASENAME`: WordPress plugin basename.
- Update URI: `https://console.presswow.com/plugins/presswow-socialimage`. The generated updater reads `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` at request time, fetches only exact HTTPS PressWOW Console routes, streams downloads with zero redirects, and verifies SHA-256 digests.

## Actions and Filters

### `pwsocimg_image_generated`

Fires after a generated JPEG is written and registered as an attachment:

```php
do_action( 'pwsocimg_image_generated', $post_id, $template_id, $attachment_id );
```

All three parameters are integers. Treat the attachment ID as replaceable because subsequent regeneration deletes the prior generated attachment.

### `pwmlang_should_translate_attachment`

Returns `false` for internal attachments marked with `_pwsocimg_generated=1` (written via `meta_input` during insert so `add_attachment` consumers observe it immediately) or uploaded custom fonts with canonical MIME type `font/sfnt`. Incoming decisions on ordinary media and earlier `false` decisions are preserved unchanged.

### `pwsocimg_excluded_post_types`

Filters public post type slugs excluded from Settings > Social Image and batch regeneration. Defaults to `array( 'attachment' )`.

### `pwsocimg_show_clone_action`

Filters whether the template admin list renders the Clone row action (`bool`, default `true`).

### `pwsocimg_feed_image_data`

Filters resolved feed image data before normalization (`?array $image_data, int $post_id, \WP_Post $post, string $feed_type`), where `$feed_type` is `rss2` or `atom`. Returning `null` suppresses image output. Valid arrays include `attachment_id`, `url`, `secure_url`, `mime_type`, `width`, `height`, `file_size`, and `source` with an image MIME type and non-empty URL.

### `pwsocimg_should_output_feed_tags`

Filters whether Media RSS tags (`media:content`, `media:thumbnail`, namespace declarations) are emitted (`bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type`). Return `false` to suppress all feed image tags for that entry.

### `pwsocimg_should_output_feed_enclosure`

Filters whether the RSS2 `enclosure` element or Atom enclosure link is emitted (`bool $output, array $image_data, int $post_id, \WP_Post $post, string $feed_type`). The plugin skips enclosure output when native `enclosure` post metadata exists or file size is unavailable.

### Third-Party Social Filters

`Meta_Tags` hooks `wpseo_opengraph_image`, `wpseo_twitter_image`, `rank_math/opengraph/facebook/image`, `rank_math/opengraph/twitter/image`, and `seopress_social_og_thumb` at priority `999`, plus `oembed_response_data` (priority `10`) and `embed_thumbnail_id`, returning the generated image URL/ID when present.

## REST API (`pwsocimg/v1`)

| Method | Route | Permission | Contract |
| --- | --- | --- | --- |
| `GET` | `/templates` | `manage_options` | Returns array of template objects (`id`, `title`, `status`, `config`, `post_types`, `created`, `modified`). |
| `POST` | `/templates` | `manage_options` | Accepts `title`, `config`, `post_types`. Returns created template (`201`). Errors: `missing_title`, `create_failed`. |
| `GET` | `/templates/{id}` | `manage_options` | Returns single template. Error: `not_found`. |
| `PUT`, `PATCH` | `/templates/{id}` | `manage_options` | Updates `title`, `config`, and/or `post_types`. Error: `update_failed`. |
| `DELETE` | `/templates/{id}` | `manage_options` | Returns `{ deleted: true }`. Error: `delete_failed`. |
| `GET` | `/templates/post-type/{post_type}` | `edit_posts` | Returns published templates assigned to `{post_type}`. |
| `GET` | `/fonts` | `manage_options` | Returns font objects with `family`, `source`, and `variants` (`weight`, `style`, `url`). |
| `GET` | `/post-types` | `manage_options` | Returns `{ name, label }[]`. |
| `POST` | `/regenerate/{post_id}` | `edit_post` | Accepts `template_id` (`int >= 0`) and `headline` (`string`). Returns `success`, `attachment_id`, `image_url`. Errors: `not_found`, `post_type_inactive`, `no_thumbnail`, `no_template`, `regenerate_failed`, `generation_failed`. |
| `GET` | `/image-info/{post_id}` | `edit_post` | Accepts `post_id` (`int >= 1`). Returns `post_id`, `attachment_id`, `image_url`, `has_image`. |
| `POST` | `/regenerate` | `manage_options` | Accepts `post_types: string[]`, optional `offset: int >= 0`. Processes 5 posts per request across active post types (`done: true` on empty or final batch); returns `processed`, `total`, `done`, and `results` (`id`, `title`, `edit_url`, `view_url`, `status`, `reason`). Errors: `missing_post_types`, `invalid_post_types`, `inactive_post_types`. |

## WordPress Abilities API

Category `presswow-socialimage` (`wp_abilities_api_categories_init`) registers two `public`, `show_in_rest` abilities (`wp_abilities_api_init`):

| Ability | Required Capabilities | Permission Callback | Input Schema | Output Schema |
| --- | --- | --- | --- | --- |
| `presswow-socialimage/list-templates` | `edit_posts` | Default capability | `{ post_type?: string }` (`additionalProperties: false`) | `{ templates: [{ id, title, status, post_types, layer_count }] }` (`readonly`, `idempotent`) |
| `presswow-socialimage/regenerate-image` | `edit_posts` | `edit_post` for `post_id` (falls back to `edit_posts`) | `{ post_id (int >= 1), template_id?, headline? }` (`additionalProperties: false`) | `{ success, post_id, template_id, attachment_id, image_url }` (`idempotent`) |

## Post Metadata and Option Contracts

Registered REST post meta (empty post-type scope):

- `_pwsocimg_template_id` (`integer`, default `0`, `edit_post` auth): per-post template override (`0` uses the post-type default).
- `_pwsocimg_headline` (`string`, default `''`, `sanitize_text_field`, `edit_post` auth): headline used by `image_headline` text layers.
- `_pwsocimg_generated_id` (`integer`, default `0`, `readonly => true`, `__return_false` auth): current generated attachment ID; stripped from REST post writes so Gutenberg saves do not fail.

Internal post metadata `_pwsocimg_hash` (cache signature) and `_pwsocimg_generated` (attachment marker) must not be modified by external code. `pwsocimg_settings` is plugin-owned behind `Options\Settings_Repository`.

## Optional PressWOW Integrations

- PressWOW Bulk Edit: hooks `pwbulk_register_fields` on active post types to expose `_pwsocimg_headline` (`text`, `ai => true`, `ai_prompt_file`) and `_pwsocimg_template_id` (`select`, `0` = Use default; validated against templates assigned to the post type).
- PressWOW AI: headline generation in Bulk Edit (`ai_prompt_file`) and Gutenberg sidebar (`window.pwai.FieldButton` `promptFile` prop, optional `pwai-gutenberg` dependency gated on `wp_script_is( 'pwai-gutenberg', 'enqueued' )` and `pwai_is_available()`, native JSON booleans `window.pwsocimgSidebar.aiAvailable` and `window.pwsocimgSidebar.autoGenerate`) points to `/plugins/presswow-socialimage/prompt-templates/field-image-headline.md`.
