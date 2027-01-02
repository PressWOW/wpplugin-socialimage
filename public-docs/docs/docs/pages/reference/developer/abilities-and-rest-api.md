---
# docs-prior-knowledge: WordPress developer or agent familiar with the WordPress 7.2 Abilities API and authenticated REST API requests.
# docs-task: Call PressWOW Social Image abilities or pwsocimg/v1 REST API endpoints programmatically.
# docs-goal: Use exact ability slugs, JSON schemas, capability requirements, REST routes, parameters, response structures, error codes, and runnable curl examples.
# docs-scope: WordPress Abilities API category (presswow-socialimage) and both registered abilities (presswow-socialimage/list-templates, presswow-socialimage/regenerate-image) with full input/output schemas, annotations, capability/permission checks, and WP_Error codes; all 11 pwsocimg/v1 REST routes with HTTP methods, permissions, request args, responses, error codes, and curl examples using $WP_USER:$WP_APP_PASSWORD; note that no WP-CLI commands are shipped.
# docs-out-of-scope: PHP hooks, constants, template JSON schema details, and storage internals (link to PHP hooks, constants, and storage).
title: WordPress Abilities API and REST API
order: 10
seo:
  description: Complete WordPress Abilities API schemas and pwsocimg/v1 REST API endpoints for PressWOW Social Image, including permissions, payloads, error codes, and curl examples.
---

PressWOW Social Image exposes two programmatic interfaces for WordPress developers and agents: the WordPress 7.2 Abilities API and the `pwsocimg/v1` REST API. Every endpoint and ability requires an authenticated WordPress user with the listed capability. For the `_pwsocimg_config` template JSON schema, PHP hooks, constants, and storage details, read [PHP hooks, constants, and storage](./hooks-constants-and-storage.md).

## WordPress Abilities API

PressWOW Social Image registers one ability category on `wp_abilities_api_categories_init` and two public abilities on `wp_abilities_api_init`. Both abilities set `public` and `show_in_rest` to `true`, so WordPress exposes them to PHP callers and over the core `/wp-json/wp-abilities/v1/abilities` REST endpoints.

The following table lists the registered ability category metadata.

| Field | Value |
| --- | --- |
| Slug | `presswow-socialimage` |
| Label | `PressWOW Social Image` |
| Description | `List social image templates and regenerate generated social images for posts.` |

### `presswow-socialimage/list-templates`

Returns configured social image templates, optionally filtered by post type slug.

The following table summarizes the registration metadata for `presswow-socialimage/list-templates`.

| Property | Value |
| --- | --- |
| Label | `List Social Image Templates` |
| Description | `Returns configured social image templates, optionally filtered by post type.` |
| Category | `presswow-socialimage` |
| Required capabilities | `edit_posts` |
| Permission callback | Default capability check (`edit_posts`) |
| `meta.public` | `true` |
| `meta.show_in_rest` | `true` |
| `meta.annotations` | `readonly: true`, `destructive: false`, `idempotent: true` |

The ability validates input against the following JSON schema (`additionalProperties` is `false`, and an omitted input defaults to `{}`).

```json
{
  "type": "object",
  "default": {},
  "additionalProperties": false,
  "properties": {
    "post_type": {
      "type": "string",
      "default": "",
      "description": "Optional post type slug filter."
    }
  }
}
```

When `post_type` is empty or omitted, the ability returns up to `100` templates in `publish` and `draft` statuses ordered by title ascending and then ID ascending. When `post_type` is non-empty, WordPress sanitizes the value with `sanitize_key()` and returns matching templates (including both `publish` and `draft` templates) whose `post_types` list contains that slug.

The ability returns an object matching the following output JSON schema.

```json
{
  "type": "object",
  "additionalProperties": false,
  "properties": {
    "templates": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "properties": {
          "id": { "type": "integer" },
          "title": { "type": "string" },
          "status": { "type": "string" },
          "post_types": {
            "type": "array",
            "items": { "type": "string" }
          },
          "layer_count": { "type": "integer" }
        }
      }
    }
  }
}
```

The callback does not return custom `WP_Error` codes; standard WordPress Abilities API schema validation and permission errors still apply.

### `presswow-socialimage/regenerate-image`

Generates a fresh 1200x630 JPEG social image attachment for a single post and replaces any prior generated attachment.

The following table summarizes the registration metadata for `presswow-socialimage/regenerate-image`.

| Property | Value |
| --- | --- |
| Label | `Regenerate Post Social Image` |
| Description | `Generates a fresh social image attachment for a post.` |
| Category | `presswow-socialimage` |
| Required capabilities | `edit_posts` |
| Permission callback | Checks `current_user_can( 'edit_post', absint( $input['post_id'] ) )` when the caller provides `post_id`; falls back to `current_user_can( 'edit_posts' )` when `post_id` is absent |
| `meta.public` | `true` |
| `meta.show_in_rest` | `true` |
| `meta.annotations` | `readonly: false`, `destructive: false`, `idempotent: true` |

The ability validates input against the following JSON schema (`post_id` is mandatory, and `additionalProperties` is `false`).

```json
{
  "type": "object",
  "required": ["post_id"],
  "additionalProperties": false,
  "properties": {
    "post_id": {
      "type": "integer",
      "minimum": 1,
      "description": "Target post ID."
    },
    "template_id": {
      "type": "integer",
      "minimum": 0,
      "description": "Optional template override."
    },
    "headline": {
      "type": "string",
      "description": "Optional headline override."
    }
  }
}
```

When you pass `template_id`, PressWOW Social Image saves it to `_pwsocimg_template_id` post meta; passing `0` clears the per-post override so the post uses its post-type default template. When you pass `headline`, the plugin sanitizes the value with `sanitize_text_field()` and saves it to `_pwsocimg_headline` post meta before rendering.

The ability returns an object matching the following output JSON schema.

```json
{
  "type": "object",
  "additionalProperties": false,
  "properties": {
    "success": { "type": "boolean" },
    "post_id": { "type": "integer" },
    "template_id": { "type": "integer" },
    "attachment_id": { "type": "integer" },
    "image_url": { "type": "string" }
  }
}
```

If generation cannot run or fails, `presswow-socialimage/regenerate-image` returns one of the following `WP_Error` codes.

| Error code | HTTP status | Trigger condition |
| --- | --- | --- |
| `not_found` | `404` | No post exists for `post_id`. |
| `post_type_inactive` | `400` | Social images are disabled for the post’s post type in plugin settings. |
| `no_thumbnail` | `400` | The post has no featured image. |
| `no_template` | `400` | The post has no usable per-post override or post-type default template. |
| `generation_failed` | `500` | PHP GD image library rendering, JPEG file write, or attachment insertion fails, or generation for that post is already running. |

### Running abilities from PHP and REST

The following PHP snippet lists templates assigned to `post` and regenerates the social image for post `42`. Replace `42` and `12` with your post ID and template ID.

```php
$list_ability = wp_get_ability( 'presswow-socialimage/list-templates' );
if ( $list_ability ) {
	$templates = $list_ability->execute( array( 'post_type' => 'post' ) );
}

$regen_ability = wp_get_ability( 'presswow-socialimage/regenerate-image' );
if ( $regen_ability ) {
	$result = $regen_ability->execute(
		array(
			'post_id'     => 42,
			'template_id' => 12,
			'headline'    => 'Quarterly release highlights',
		)
	);

	if ( is_wp_error( $result ) ) {
		error_log( $result->get_error_code() . ': ' . $result->get_error_message() );
	}
}
```

Because both abilities set `show_in_rest` to `true`, you can invoke them through the WordPress Abilities REST API using WordPress Application Passwords. Export `WP_USER` and `WP_APP_PASSWORD` in your shell and replace `https://example.com` with your site URL.

The following command calls the read-only `presswow-socialimage/list-templates` ability using `GET`.

```bash
curl -sS \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  "https://example.com/wp-json/wp-abilities/v1/abilities/presswow-socialimage/list-templates/run?input%5Bpost_type%5D=post"
```

The following command calls `presswow-socialimage/regenerate-image` using `POST`. Replace `42` and `12` with your post ID and template ID.

```bash
curl -sS -X POST \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"input":{"post_id":42,"template_id":12,"headline":"Quarterly release highlights"}}' \
  "https://example.com/wp-json/wp-abilities/v1/abilities/presswow-socialimage/regenerate-image/run"
```

## REST API (`pwsocimg/v1`)

All plugin REST routes use the `/wp-json/pwsocimg/v1` base path. Authenticate external requests with WordPress Application Passwords (`-u "$WP_USER:$WP_APP_PASSWORD"`), or use cookie authentication with an `X-WP-Nonce` header inside WordPress Admin.

The following table lists all 11 routes registered under `/wp-json/pwsocimg/v1`.

| Method | Route | Required capability | Purpose |
| --- | --- | --- | --- |
| `GET` | `/templates` | `manage_options` | List up to `100` published and draft templates. |
| `POST` | `/templates` | `manage_options` | Create and publish a new template. |
| `GET` | `/templates/{id}` | `manage_options` | Fetch one template by ID. |
| `PUT`, `PATCH` | `/templates/{id}` | `manage_options` | Update a template’s title, configuration, or assigned post types. |
| `DELETE` | `/templates/{id}` | `manage_options` | Permanently delete a template. |
| `GET` | `/templates/post-type/{post_type}` | `edit_posts` | List published templates assigned to one post type. |
| `GET` | `/fonts` | `manage_options` | List bundled and uploaded custom font families and variants. |
| `GET` | `/post-types` | `manage_options` | List public post types available for social images. |
| `POST` | `/regenerate/{post_id}` | `edit_post` for `{post_id}` | Regenerate the social image for one post. |
| `GET` | `/image-info/{post_id}` | `edit_post` for `{post_id}` | Fetch the generated social image metadata for one post. |
| `POST` | `/regenerate` | `manage_options` | Batch-regenerate published posts (`5` posts per request). |

### Template object format

Template endpoints return template objects with the following JSON structure. For the complete `_pwsocimg_config` schema used inside `config`, read [PHP hooks, constants, and storage](./hooks-constants-and-storage.md).

```json
{
  "id": 12,
  "title": "Default Blog Card",
  "status": "publish",
  "config": {
    "backgroundColor": "#000000",
    "layers": []
  },
  "post_types": ["post"],
  "created": "2026-03-10 09:15:00",
  "modified": "2026-03-10 09:20:00"
}
```

### Templates, fonts, and post types

Use these endpoints to manage social image templates and inspect available fonts and post types.

#### `GET /templates`

Lists up to `100` templates in `publish` and `draft` statuses, ordered by `title` ascending and then `ID` ascending. Requires `manage_options` and accepts no parameters. Returns HTTP `200` with a JSON array of template objects.

#### `POST /templates`

Creates a new template with `publish` status. Requires `manage_options`.

The endpoint accepts the following JSON body parameters.

- `title` (`string`, default `""`, sanitized with `sanitize_text_field()`): Required non-empty template name.
- `config` (`object`, default `{}`): Template configuration merged with `{ "backgroundColor": "#000000", "layers": [] }`.
- `post_types` (`array` of `string`, default `[]`): Post type slugs that the plugin sanitizes with `sanitize_key()`, deduplicates, and filters for non-empty strings.

Returns HTTP `201` with the created template object. Returns `missing_title` (`400`) or `create_failed` (`500`) on failure.

The following command creates a template assigned to `post`. Replace `https://example.com` with your site URL.

```bash
curl -sS -X POST \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"title":"Release Card","config":{"backgroundColor":"#101828","layers":[]},"post_types":["post"]}' \
  "https://example.com/wp-json/pwsocimg/v1/templates"
```

#### `GET /templates/{id}`

Returns a single template by post ID. Requires `manage_options` and path parameter `id` (`integer`, required, `minimum: 1`). Returns HTTP `200` with a single template object, or `not_found` (`404`) when the template does not exist.

#### `PUT` and `PATCH /templates/{id}`

Updates one or more fields on an existing template. Requires `manage_options` and path parameter `id` (`integer`, required, `minimum: 1`). The endpoint updates only fields present in the request body with non-null values.

The endpoint accepts the following optional JSON body parameters.

- `title` (`string`, sanitized with `sanitize_text_field()`): New template title.
- `config` (`object`): Replacement template configuration object.
- `post_types` (`array` of `string`, sanitized with `sanitize_key()` and deduplicated): Replacement list of assigned post type slugs.

Returns HTTP `200` with the updated template object, or `update_failed` (`500`) when the plugin cannot update the template.

#### `DELETE /templates/{id}`

Permanently deletes a template, bypassing Trash. Requires `manage_options` and path parameter `id` (`integer`, required, `minimum: 1`). Returns HTTP `200` with `{ "deleted": true }`, or `delete_failed` (`500`) on failure.

#### `GET /templates/post-type/{post_type}`

Lists published templates (`publish` status only) assigned to a given post type. Requires `edit_posts` and path parameter `post_type` (`string`, required, matches `[a-z0-9_-]+`, sanitized with `sanitize_key()`). Returns HTTP `200` with a JSON array of published template objects, or `[]` when no published templates match.

#### `GET /fonts`

Lists all font families available to the template editor and renderer: the bundled `Inter` family (`source: "bundled"`, four variants covering weights `400` and `700` in `normal` and `italic`) followed by uploaded custom fonts (`source: "custom"`). Requires `manage_options` and accepts no parameters.

The endpoint returns HTTP `200` with a JSON array of font objects matching the following structure.

```json
[
  {
    "family": "Inter",
    "source": "bundled",
    "variants": [
      {
        "weight": "400",
        "style": "normal",
        "url": "https://example.com/wp-content/plugins/presswow-socialimage/assets/fonts/Inter-Regular.ttf"
      }
    ]
  }
]
```

#### `GET /post-types`

Lists public post types available in Social Image settings and batch regeneration, excluding slugs removed by the `pwsocimg_excluded_post_types` filter (`attachment` by default). Requires `manage_options` and accepts no parameters.

The endpoint returns HTTP `200` with a JSON array of objects containing `name` (`string`) and `label` (`string`).

```json
[
  { "name": "post", "label": "Posts" },
  { "name": "page", "label": "Pages" }
]
```

### Per-post regeneration and image info

Use these endpoints to regenerate or inspect the generated social image for a single post.

#### `POST /regenerate/{post_id}`

Regenerates the social image attachment for a single post. Requires `edit_post` for `{post_id}` and path parameter `post_id` (`integer`, required, `minimum: 1`).

The endpoint accepts the following optional JSON body parameters.

- `template_id` (`integer`, `minimum: 0`, sanitized with `absint()`): Template ID override saved to `_pwsocimg_template_id` before generation; `0` reverts to the post-type default template.
- `headline` (`string`, sanitized with `sanitize_text_field()`): Custom headline saved to `_pwsocimg_headline` before generation.

The endpoint returns HTTP `200` with the following JSON structure.

```json
{
  "success": true,
  "attachment_id": 184,
  "image_url": "https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg"
}
```

On failure, the endpoint returns `not_found` (`404`), `post_type_inactive` (`400`), `no_thumbnail` (`400`), `no_template` (`400`), `generation_failed` (`500`), or `regenerate_failed` (`500`).

The following command regenerates the social image for post `42` with a custom headline. Replace `https://example.com`, `42`, and `12` with your site URL, post ID, and template ID.

```bash
curl -sS -X POST \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"template_id":12,"headline":"Quarterly release highlights"}' \
  "https://example.com/wp-json/pwsocimg/v1/regenerate/42"
```

#### `GET /image-info/{post_id}`

Returns the current generated social image attachment ID and URL for a single post. Requires `edit_post` for `{post_id}` and path parameter `post_id` (`integer`, required, `minimum: 1`).

The endpoint returns HTTP `200` with the following JSON structure.

```json
{
  "post_id": 42,
  "attachment_id": 184,
  "image_url": "https://example.com/wp-content/uploads/pwsocimg/social-image-42-a1b2c3d4e5f60718.jpg",
  "has_image": true
}
```

When the post has no generated social image or the referenced attachment no longer resolves to a URL, `attachment_id` is `0` (or the stored ID if deleted), `image_url` is `""`, and `has_image` is `false`.

### Batch regeneration

Use the batch regeneration endpoint to rebuild social images across published posts without timing out a single PHP request.

#### `POST /regenerate`

Regenerates social images in fixed batches of `5` published posts per request, ordered by `ID` ascending. Requires `manage_options`. Call the endpoint repeatedly with `offset` set to the previous response’s `processed` value until `done` is `true`.

The endpoint accepts the following JSON body parameters.

- `post_types` (`array` of `string`, required): One or more registered, active post type slugs. The endpoint sanitizes slugs with `sanitize_key()` and deduplicates them.
- `offset` (`integer`, optional, `minimum: 0`, default `0`, sanitized with `absint()`): Zero-based offset into the published posts query.

The endpoint returns HTTP `200` with the following response fields.

- `processed` (`integer`): `offset` plus the number of posts handled in the current batch.
- `total` (`integer`): Total count of published posts across the validated active `post_types`.
- `done` (`boolean`): `true` when the batch returns fewer than `5` posts or `processed` reaches `total`.
- `results` (`array` of objects): One entry for each post in the batch with `id` (`integer`), `title` (`string`), `edit_url` (`string` or `null`), `view_url` (`string` or `false`), `status` (`"generated"`, `"skipped"`, or `"error"`), and `reason` (`""` for generated posts, or `"No template assigned"`, `"No featured image"`, or `"Generation failed"`).

On invalid post type input, the endpoint returns `missing_post_types` (`400`), `invalid_post_types` (`400`), or `inactive_post_types` (`400`). During batch regeneration, the controller marks a post without a featured image as `skipped` only when its resolved template includes a `featured_image` layer.

The following command runs the first batch for `post` and `page`. Replace `https://example.com` with your site URL.

```bash
curl -sS -X POST \
  -u "$WP_USER:$WP_APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"post_types":["post","page"],"offset":0}' \
  "https://example.com/wp-json/pwsocimg/v1/regenerate"
```

### Error handling and exception redaction

Failed REST requests return standard WordPress `WP_Error` JSON responses containing `code`, `message`, and `data.status`.

When an unexpected PHP `Throwable` occurs during `POST /regenerate/{post_id}`, the controller redacts exception internals from the HTTP response. Clients receive HTTP `500` with code `regenerate_failed` and the generic message `An unexpected error occurred while processing the request.`. The controller writes the underlying exception message, file path, and line number to the PHP error log only when `WP_DEBUG` is defined and `true`.

The following table lists every custom `WP_Error` code returned by the `pwsocimg/v1` REST API and the `presswow-socialimage/regenerate-image` ability.

| Error code | HTTP status | Returned by | Trigger condition |
| --- | --- | --- | --- |
| `missing_title` | `400` | `POST /templates` | `title` is empty after sanitization. |
| `create_failed` | `500` | `POST /templates` | WordPress failed to insert the template post. |
| `not_found` | `404` | `GET /templates/{id}`, `POST /regenerate/{post_id}`, `regenerate-image` ability | Requested template or post does not exist. |
| `update_failed` | `500` | `PUT` / `PATCH /templates/{id}` | Template ID does not exist or is not a `pwsocimg_template` post. |
| `delete_failed` | `500` | `DELETE /templates/{id}` | Template ID does not exist, is not a `pwsocimg_template` post, or deletion failed. |
| `post_type_inactive` | `400` | `POST /regenerate/{post_id}`, `regenerate-image` ability | Social images are disabled for the post’s post type. |
| `no_thumbnail` | `400` | `POST /regenerate/{post_id}`, `regenerate-image` ability | The post has no featured image. |
| `no_template` | `400` | `POST /regenerate/{post_id}`, `regenerate-image` ability | The post has no usable per-post override or post-type default template. |
| `generation_failed` | `500` | `POST /regenerate/{post_id}`, `regenerate-image` ability | GD rendering, JPEG file write, or attachment insertion failed, or generation is already running for that post. |
| `regenerate_failed` | `500` | `POST /regenerate/{post_id}` | An unexpected PHP exception occurred (details redacted from clients; logged only when `WP_DEBUG` is `true`). |
| `missing_post_types` | `400` | `POST /regenerate` | The request omitted `post_types` or passed an empty array. |
| `invalid_post_types` | `400` | `POST /regenerate` | None of the supplied `post_types` slugs match a registered WordPress post type. |
| `inactive_post_types` | `400` | `POST /regenerate` | Social images are disabled for all supplied registered post types. |

## WP-CLI

PressWOW Social Image does not register WP-CLI commands. Use the WordPress Abilities API or the `pwsocimg/v1` REST API for scripted and automated workflows.
