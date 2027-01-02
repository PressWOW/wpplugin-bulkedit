# Testing

Install dependencies with `pnpm install --frozen-lockfile` using pnpm 12.30.1. Run `pnpm run release:gate` for build, lint and Jest. Run `./bin/check --full --no-cache` to verify all three tiers after a tooling change. For focused Docker runs, use the workspace's `scripts/with-wp-env-lock` wrapper and run one suite at a time. The plugin's development and test wp-env ports are 8978 and 8979 respectively.

## Suites

- `composer test:unit` runs `qa/phpunittests` without WordPress. `Plugin_Structure_Test` checks the release exclusion and smoke-tests boot constants, kernel hooks and the absence of lifecycle callbacks. `MultiLanguage_Language_Source_Test` isolates language selection and query scopes with provider stubs. The workspace root tests the shared kernel and Console updater.
- `composer test:integration` runs `tests/phpunit` in WordPress. It covers field registration, query limits, editor state, permissions, validation, persistence, REST, Abilities and DataViews.
- `pnpm run test:js` runs Jest against both editor and entity action scripts. Jest uses the real `jquery` devDependency to verify both the jQuery synthetic-event compatibility bridge and native `input`/`change`/`blur` dispatches (such as `presswow-ai`) save only once. The editor also runs without jQuery.
- `pnpm run test:e2e` runs Playwright against `.wp-env.test.json`. The test-only mu-plugin in `tests/e2e/mu-plugins` registers fixture fields and `POST /pwbulk-test/v1/reset`. This route requires `manage_options` and permanently deletes posts, pages, attachments, tags, non-default categories and non-administrator users. Use it only in the disposable test environment.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | PressWOW Multi-Language only |
| --- | --- | --- |
| Provider exclusivity assertion | Shared | Required |
| Selected-language filtering and dropdown | Shared | Required |
| Authorized all-language results | Shared | Required |
| Denied all-language scope returns no records | Shared | Required |
| Translated-parent expansion | Shared | Required |
| Ungrouped record stays single | Shared | Required |
| Integrated mode keeps one record in the selected language | Provider-specific (PressWOW Multi-Language) | Required |
| Off mode keeps an ordinary WordPress record | Provider-specific (PressWOW Multi-Language) | Required |

`tests/.presswow-multilanguage-consumer` opts into the workspace matrix. `composer test:multilingual` runs the generated matrix runner and wp-env adapter for `presswow-multilanguage`. Set `PWMLANG_PLUGIN_PATH` to override the local provider checkout. `tests/bootstrap-multilingual.php` loads both plugins and activates PressWOW Multi-Language for `tests/multilingual/MultiLanguageBehaviorIntegrationTest.php`.

## Tooling and packaging

The direct `prettier` alias pins `wp-prettier` so ESLint uses WordPress formatting under pnpm.

Use `pnpm install` to update the lockfile after dependency changes. Keep shared overrides in `pnpm-workspace.yaml`. Run `pnpm run audit:prod` for production dependencies and `pnpm run audit:dev` for the full tree. Both YAML files ship in the public repository and stay out of release ZIPs.

PHPStan uses `plugin-constants.stub` and `presswow-multilanguage.stub` in `qa/phpstan-stubs/`. WordPress stubs supply the Entity Actions API. JS and CSS ship as static files, so `pnpm run build` is a no-op. The only extra release exclusion in `bin/build-config.php` is `phpunit-multilanguage.xml.dist`.
