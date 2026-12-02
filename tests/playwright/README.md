# Playwright end-to-end tests

The suite uses the WordPress Playwright fixtures and the base configuration from `@wordpress/scripts`, following the same organization as Mediapapa Pro. It runs real browser actions and HTTP requests without mocking the plugin's AJAX or REST endpoints.

## Run locally

Requirements: Node.js 20+, Composer, Docker and PHP 8.0+ for Composer. The dedicated WordPress container uses PHP 8.2.

```sh
composer install
npm ci
npx playwright install chromium
npm run build
npm run test:e2e
```

Playwright prepares `.wp-env.e2e.json` automatically at `http://localhost:8890`, using a database and containers separate from the PHP test environment. Its global setup waits for the complete `wp-env` startup and account preparation before authenticating through the WordPress test utilities with wp-env's default `admin` / `password` account. An already running environment is updated in place.

Starting this environment reapplies that test account's default password using WP-CLI. This also allows local switches from newer WordPress releases back to 6.4, which cannot read the newer password-hash format. The PHP test environment is unaffected.

```sh
# Run one spec or one test.
npm run test:e2e -- tests/playwright/specs/settings.spec.js
npm run test:e2e -- --grep "visibility"

# Open Chromium or the Playwright UI.
npm run test:e2e-debug
npm run test:e2e-ui

# Stop the dedicated environment.
npm run env:stop-e2e
```

To test the minimum supported WordPress version:

```sh
WP_ENV_CORE=WordPress/WordPress#6.4 npm run env:start-e2e
WP_ENV_CORE=WordPress/WordPress#6.4 npm run test:e2e
```

Run `npm run env:start-e2e` without the override to return to the current WordPress release. Rebuild with `npm run build` after changing JavaScript or CSS.

## Coverage and isolation

- Create, update, delete and persist a custom size through Settings > Media.
- Persist checkbox visibility changes, including changes with no dimension or crop edits.
- Reject duplicate and native size names; export PHP; save through the standard WordPress form.
- Regenerate a selected size while preserving unselected metadata.
- Regenerate media through individual and bulk library actions.
- Deny editor access to the media settings.
- Execute ability creation, partial update and deletion, and check the results in the UI. This test is explicitly skipped when the Abilities API is unavailable, including WordPress 6.4.

Workers run sequentially because image sizes are a site-wide option. Each test snapshots and restores that option and deletes only the media and users it created. `fixtures/image.png` is a generated 640 × 480 RGB gradient; it has no external image dependency.

Failure screenshots and traces are saved to `artifacts/test-results`. Authenticated browser state is stored separately in `artifacts/storage-states`. Both are ignored by Git; CI uploads only failure results, not the authentication state.

The GitHub Actions workflow runs Chromium against WordPress 6.4 and the current release. No retries are configured, so intermittent failures remain visible.
