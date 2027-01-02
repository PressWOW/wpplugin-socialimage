# PressWOW Social Image Testing

## Plugin Verification Setup

- `wp-env` ports: dev `8938` (`.wp-env.json`), test `8939` (`.wp-env.test.json`).
- Package manager: `pnpm@12.30.1` (`pnpm-workspace.yaml`, `pnpm-lock.yaml`, `pnpm install --frozen-lockfile`).
- Run plugin verification gates via `./bin/check` (3-tier runner with `--full`, `--no-cache`, `--tier <1|2|3>`, `--only <target>`), `composer qa`, `composer test:unit` (`qa/phpunittests`), `composer test:integration` (`tests/phpunit` via `bin/run-wp-env-phpunit.sh --testsuite`), `composer test:multilingual` (`tests/multilingual`), `pnpm run lint`, `pnpm run test:js`, `pnpm run test:e2e`, and `composer release:gate` / `pnpm run release:gate`.
- Focused unit verification for plugin boot smoke and offline hardening checks:

```bash
composer test:unit -- --filter '(Plugin_Boot_Smoke_Test|Hardening_Unit_Test)'
```

- Serialize Docker-backed suites from this plugin directory with `~/projects/presswow/plugins/scripts/with-wp-env-lock` (set `PWMLANG_PLUGIN_PATH=../multilanguage` for isolated PressWOW Multi-Language runs via `composer test:multilingual:presswow-multilanguage`).
- `pnpm run lint` runs ESLint (`--max-warnings=0`) over `src/js/`, `assets/js/` (`regenerate-page.js` and `settings-page.js`), `tests/js/`, `tests/e2e/`, `jest.config.js`, and `playwright.config.js`, and Stylelint over `src/js/sidebar-panel/styles/sidebar.css`, `src/js/template-editor/styles/editor.css`, and `assets/css/template-admin.css`. `pnpm run audit:prod` (`pnpm audit --prod --audit-level=low`) and `pnpm run audit:dev` (`pnpm audit --audit-level=low`) audit production and full dependency trees. `jest.config.js` wires `bin/jest-retry-setup.cjs` and ignores `<rootDir>/.wp-env-home/`.
- PHPStan (`phpstan.neon.dist`) enables `treatPhpDocTypesAsCertain: false` and analyses `presswow-socialimage.php`, `uninstall.php`, and `src`. PHPCS (`phpcs.xml.dist`) enforces `WordPress.WP.I18n` with text domain `'presswow-socialimage'` across `presswow-socialimage.php`, `uninstall.php`, and `src`.

## Test Environment and Product Coverage

- `.wp-env.test.json` maps the plugin, `tests/e2e/mu-plugins/` (`pwsocimg-test-reset.php`, exposing the capability-gated `POST /pwsocimg-test/v1/reset` single-request state reset endpoint), and `tests/e2e/theme/` (activated for predictable frontend metadata and feed XML rendering).
- The matrix harness (`bin/run-multilingual-provider-matrix.sh` and `bin/run-multilingual-wp-env-adapter.sh`) uses `.wp-env.test.json` and the committed `tests/.presswow-multilanguage-consumer` marker to run `tests/multilingual/` (`tests/bootstrap-multilingual.php`) against `presswow-multilanguage`.
- Tier 1 offline PHP unit tests (`qa/phpunittests/Unit/`) cover entrypoint/kernel delegation smoke (`Plugin_Boot_Smoke_Test.php`, while full generated-kernel/updater contracts live in root `scripts/tests/plugin-kernel-test.php`) and `Hardening_Unit_Test.php` (uninstall guards & multisite loop, SFNT magic-byte validation, pure GD shape/text rendering & UTF-8 truncation, and `REST_Controller_Trait` exception redaction with `WP_DEBUG` on and off).
- Tier 2 WordPress integration tests (`tests/phpunit/`) cover template storage & editor cache invalidation (`TemplateServiceIntegrationTest`), REST template/fonts/post-types CRUD, capability matrix & `pwsocimg_excluded_post_types` (`TemplateRestIntegrationTest`), preview/multi-batch (>5 posts) regeneration, REST `args` validation, `/wp/v2/media` isolation & readonly `_pwsocimg_generated_id` stripping (`RestRegenerationIntegrationTest`), real REST post-meta auth/sanitization & Bulk Edit hook (`SettingsAndEditorIntegrationTest`), non-autoloaded `Options\Settings_Repository` defaults/sanitization (`SettingsRepositoryIntegrationTest`), admin screen/asset/inline-JSON/nonce/clone/delete gates (`AdminSurfaceIntegrationTest`), `.ttf` upload capability/SFNT checks, `Font_Resolver` `realpath()` containment & sibling-prefix checks, CSS `@font-face` escaping, `Generated_Media_Guard` compound `OR` wrapping & `uninstall.php` cleanup (`SecurityAndLifecycleIntegrationTest`), full GD layer compositing/z-order/hidden-layer exclusion, AVIF decoding, forced JPEG delivery, coalesced auto-generation, `Hash_Service` lazy taxonomy queries (`RenderingAndGenerationIntegrationTest`), wired `wp_head`/SEO/oEmbed/embed/RSS2/Atom/password/filter output (`FrontendImageOutputIntegrationTest`), `AbilitiesIntegrationTest`, and `MultilingualAttachmentCompatibilityIntegrationTest`.
- Tier 1 Jest (`tests/js/`) and Tier 3 Playwright (`tests/e2e/`) cover canvas drag/resize math, settings post-type controls, Gutenberg sidebar PressWOW AI `promptFile` wiring, nonce-backed template create/clone/delete, persistent settings/custom fonts/empty active post types, template editor layer workflows & reload hydration, Gutenberg auto-save/re-save/manual-only/deactivated sidebar journeys, Media Library generated-attachment isolation, batch regeneration, and frontend meta tags, live HTTP JPEG delivery, and RSS2 feed output. Every E2E spec runs with automatic `POST /pwsocimg-test/v1/reset` resets and automatic `pageerror`, `requestfailed`, and `>= 400` asset/REST response health guards (`tests/e2e/helpers.js`).
- Package smoke verification requires `presswow-socialimage.php`, bundled Inter TTF files, compiled assets under `build/`, and `LICENSE.md`, while excluding `src/js/`, `tests/`, `qa/`, `bin/`, `phpunit-*.xml.dist`, and local `wp-env` or generated upload artifacts.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | PressWOW Multi-Language only |
| --- | --- | --- |
| Provider exclusivity assertion | Shared | Required |
| Generated image stays single during creation and provider re-evaluation | Shared | Required |
| Uploaded font stays single during creation and provider re-evaluation | Shared | Required |
| Ordinary user media remains provider-managed | Shared | Required |
| Integrated one-record attachment mode | Provider-specific (PressWOW Multi-Language) | Required |

Every row executes in `tests/multilingual/Attachment_Provider_Behavior_Test.php` against an isolated `presswow-multilanguage` environment via `tests/bootstrap-multilingual.php`.
