# PressWOW Social Image Testing

## Plugin Verification Setup

- `wp-env` ports: dev `8938` (`.wp-env.json`), test `8939` (`.wp-env.test.json`).
- Run plugin PHPUnit gates via `composer test` (unit + integration) and `qa/phpunittests` (unit suite), plus `composer qa`, `npm run lint`, `npm run test:js`, `npm run test:e2e`, and `composer release:gate` / `npm run release:gate`.
- Focused unit verification for generated kernel and Console update client checks:

```bash
composer test:unit -- --filter '(Console_Update_Client|Plugin_Structure)'
```

- Serialize Docker-backed suites from this plugin directory with `~/projects/presswow/plugins/scripts/with-wp-env-lock` (set `PWMLANG_PLUGIN_PATH=../multilanguage` for isolated PressWOW Multi-Language provider runs via `composer test:multilingual:polylang` and `composer test:multilingual:presswow-multilanguage`).
- `npm run lint` lints `src/js/`, `assets/js/regenerate-page.js`, JavaScript tests, Jest/Playwright configs (ESLint with `--max-warnings=0`), the two compiled application stylesheets, `assets/css/settings-page.css`, and `assets/css/template-admin.css`. `npm run audit:prod` and `npm run audit:dev` omit peer-only packages (the plugin has no production Node dependencies because WordPress provides runtime editor packages). `jest.config.js` ignores `<rootDir>/.wp-env-home/`.
- PHPStan (`phpstan.neon.dist`) enables `treatPhpDocTypesAsCertain: false` and analyses `presswow-socialimage.php`, `uninstall.php`, and `src`. PHPCS (`phpcs.xml.dist`) enforces `WordPress.WP.I18n` with text domain `'presswow-socialimage'` across `presswow-socialimage.php`, `uninstall.php`, and `src`.

## Test Environment and Product Coverage

- `.wp-env.test.json` maps the plugin, `tests/e2e/mu-plugins/` (exposing capability-gated `pwsocialimage-test/v1` helper routes for plugin switching and Polylang fixtures), and `tests/e2e/theme/` (activated for predictable frontend metadata and feed XML rendering), and installs `polylang/polylang.php`.
- The matrix harness (`bin/run-multilingual-provider-matrix.sh` and `bin/run-multilingual-wp-env-adapter.sh`) uses `.wp-env.test.json` and the committed `tests/.presswow-multilanguage-consumer` marker; CI pins `PressWOW/wpplugin-multilanguage-internal` via `PWMLANG_TEST_REF` and `PW_GITHUB_TOKEN`.
- PHPUnit coverage (`presswow-socialimage.php`, `uninstall.php`, and `src/`, excluding `vendor`, `tests`, `qa`, `bin`) exercises template storage, REST `/wp/v2/media` isolation and compound `OR` `meta_query` wrapping, REST `args` schema validation, batch empty-page termination, unconditional REST exception redaction even under `WP_DEBUG`, `manage_options` and per-template delete nonce gates, screen/asset/post-type activation gates, `.ttf` SFNT magic-header and capability upload checks, `Font_Resolver` `realpath()` containment, CSS `@font-face` escaping, legacy ACF migration, pre-4.1.0 `active_post_types` derivation, manual-only vs automatic generation triggers, meta-hook suppression and coalescing, CSPRNG filenames and atomic attachment replacement, `Hash_Service` `jpeg_quality`/`template_id`/lazy term checks, cache invalidation across `Font_Resolver`/`Editor_Integration_Service`/`Image_Data_Resolver`, non-autoloaded `Options\Settings_Repository`, per-post meta `auth_callback`, `AbilitiesIntegrationTest`, RSS2/Atom feed tags, custom font resolution, AVIF decoding, enforced JPEG output, HTML entity decoding and GD zero-dimension/UTF-8 truncation safety, `Plugin::init()` idempotency, request-audience lazy loading (`RenderingAndGenerationIntegrationTest`), `HardeningRegressionIntegrationTest`, `Hardening_Unit_Test`, `uninstall.php` single-site/Multisite cleanup, and `MultilingualAttachmentCompatibilityIntegrationTest`.
- Jest (`tests/js/`) and Playwright (`tests/e2e/`) cover template editor drag/resize behavior, unified Post Types table interactions and row alignment, sidebar panel gating for deactivated post types, manual-only Gutenberg generation, batch regeneration, and frontend meta tag output.
- Package smoke verification requires `presswow-socialimage.php`, bundled Inter TTF files, compiled assets under `build/`, and `LICENSE.md`, while excluding `src/js/`, `tests/`, `qa/`, `bin/`, and local `wp-env` or generated upload artifacts.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | Polylang only | PressWOW Multi-Language only |
| --- | --- | --- | --- |
| Provider exclusivity assertion | Shared | Required | Required |
| Generated image stays single during creation and provider re-evaluation | Shared | Required | Required |
| Uploaded font stays single during creation and provider re-evaluation | Shared | Required | Required |
| Failed font insertion restores provider callbacks immediately | Shared | Required | Required |
| Nested ordinary image remains provider-managed during font insertion | Shared | Required | Required |
| Successful font followed by ordinary image suppresses only the font | Shared | Required | Required |
| Ordinary user media remains provider-managed | Shared | Required | Required |
| Integrated one-record attachment mode | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |

Every shared row executes in `tests/multilingual/Attachment_Provider_Behavior_Test.php` under both isolated providers; Polylang has no integrated one-record attachment mode.
