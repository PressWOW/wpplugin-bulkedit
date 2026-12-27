# Testing

## Suites and Tooling Notes

Bulk Edit runs standard workspace PHP, Node, and browser gates. Use the `qa/phpunittests` unit suite, the `tests/phpunit` WordPress integration suite, `composer test`, Jest under `tests/js`, and Playwright under `tests/e2e`.

Plugin-specific tooling behavior:

- `composer.json` is versionless, so `validate:composer` passes `--no-check-publish --no-check-lock --no-check-version`.
- `npm run build` is an intentional no-op because JS and CSS assets are static. `npm run lint:js` enforces `--max-warnings=0`. `npm run test:js` retains `--passWithNoTests` for parity with shared scripts while running Jest tests against `assets/js/bulk-editor.js` and `assets/js/entity-actions.js`, and ignores `<rootDir>/.wp-env-home/`.
- `phpcs.xml.dist` enables `WordPress.WP.I18n` for text domain `'presswow-bulkedit'` and excludes `WordPress.Files.FileName` for PSR-4 filenames (`WordPress-Docs` is not enabled).
- `phpstan.neon.dist` runs level 6 with `treatPhpDocTypesAsCertain: false` and three stub files under `qa/phpstan-stubs/`: `plugin-constants.stub`, `presswow-multilanguage.stub`, and `polylang.stub` (WP 7.2 Entity Actions APIs come from `php-stubs/wordpress-stubs`).
- `qa/phpunittests` runs without WordPress and covers `Plugin_Structure_Test` (release-config exclusion, no-op deactivation without `flush_rewrite_rules()`, and subprocess bootstrap probes), `Console_Update_Client_Test`, `MultiLanguage_Language_Source_Test`, and `Polylang_Language_Source_Test`.
- `tests/phpunit` runs under `.wp-env.test.json` and covers field registration, capability/allowlist/input validation, zero-date month exclusions, cached `get_the_terms()`, shared bounded `get_terms()`, lightweight `get_users()` with missing-author prepending, `$visited` hierarchy cycle guards, `Plugin::init()` idempotency, lazy `/pwbulk/v1/filters` composition, admin-gated entity-action script modules, FSE post-type exclusions, REST permissions/schemas, bounded parent option batching (`FilterIntegrationTest`), zero-option ownership assertions, `AbilitiesAndEntityActionsIntegrationTest`, `PolylangBehaviorIntegrationTest`, and `MultiLanguageBehaviorIntegrationTest` (both inheriting `ProviderBehaviorTestCase`).
- `tests/e2e` loads `tests/e2e/mu-plugins/presswow-bulkedit-e2e.php` to register test-only fields via `pwbulk_register_fields` in the test environment.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | Polylang only | PressWOW Multi-Language only |
| --- | --- | --- | --- |
| Provider exclusivity assertion | Shared | Required | Required |
| Selected-language filtering | Shared | Required | Required |
| Authorized all-language results | Shared | Required | Required |
| Unauthorized all-language fail-closed behavior | Shared | Required | Required |
| Translated-parent expansion | Shared | Required | Required |
| Ungrouped single-record behavior | Shared | Required | Required |
| Explicit Polylang `lang` query semantics | Provider-specific (Polylang) | Required | Not applicable |
| Integrated-mode single record under explicit language context | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |
| Off-mode ordinary single-record behavior | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |

`tests/.presswow-multilanguage-consumer` opts Bulk Edit into the shared multilingual matrix runner (`bin/run-multilingual-provider-matrix.sh` and `bin/run-multilingual-wp-env-adapter.sh`). Set `PWMLANG_PLUGIN_PATH` locally when PressWOW Multi-Language is outside the sibling directory; CI uses `PWMLANG_TEST_REF` and `PW_GITHUB_TOKEN`.

## wp-env Ports and Locking

- Development environment (`.wp-env.json`): port `8978`.
- Test and matrix environment (`.wp-env.test.json`): port `8979`, mapping `tests/e2e/mu-plugins` into mu-plugins.

Run Docker-backed commands sequentially through `~/projects/presswow/plugins/scripts/with-wp-env-lock` from the plugin directory (`KEEP_WP_ENV=1` keeps containers running; append `-- --filter <Pattern>` for targeted PHPUnit runs).

## Packaging Exceptions

`bin/build-config.php` excludes `phpunit-multilanguage.xml.dist` and `phpunit-polylang.xml.dist` in addition to shared exclusions, and smoke tests require `presswow-bulkedit.php` and `LICENSE.md`.
