# E2E Test Agent Guidance

Agent guidance for the E2E tests in `tests/e2etests/`: Jest + Puppeteer tests that drive the real tine UI in a real browser against a live tine instance configured via `.env`.

Where to find what:

- `README.md` - human-readable docs: setup, configuration, all helpers, debugging
- `.agents/skills/e2etests/SKILL.md` - deep dive for writing/refactoring/debugging tests (patterns, selector scoping, shared-browser debugging, checklist)
- `src/monitor/monitor.md` - the special "monitor" e2e test (verifies external bookmark target pages; not part of the regular suite: own jest config, excluded from `npm test`)

## Running Tests

Requires a running tine instance (`TEST_URL` in `.env`); some tests also need demodata. Node >= 22.12 (puppeteer 25) - in agent shells where nvm is not loaded, prepend the nvm node bin dir to `PATH` (`ls ~/.nvm/versions/node`).

`cd tests/e2etests && npm test [<file or directory>]` - more examples, demodata and Jest config: `README.md` "Running Tests".

- The browser is launched by `lib.getBrowser()` (the `jest-puppeteer` config is legacy, not wired up).
- Uncaught page errors fail the test (`TEST_THROW_ON_PAGE_ERROR=true` in `.env`); on failure `setupTests.js` screenshots all open pages into `screenshots/Error/`.

## Core Rules: Real UI Only

E2E tests verify what a user sees and does.

- **Open real dialogs** the way a user does (toolbar button, context menu, double click), e.g. `getEditDialog('Termin hinzufügen')`. Never build components, windows or grids in the page (`new Ext.Window(...)`, `createApp(...)`) to test a widget in isolation.
- **Interact like a user**: click, type, press keys, drag (e.g. resize a window via its resize handle). Never call component methods to change UI state (`setValue`, `setWidth`, `onTriggerClick`, `select`, ...) and never manipulate component internals (e.g. Vue `setupState`, `__vueParentComponent`).
- **Assert on the rendered result** (DOM, computed styles, field values shown to the user). Reading state for assertions is fine, changing it is not.
- **Test data via API is allowed** as setup/teardown (e.g. create records with `Tine.<App>.save<Model>()` in `beforeAll`, delete them in `afterAll`). Always restore changed data.
- **Don't rely on the current state of the test user** (preferences, saved window sizes, data left by other runs). Dialogs open as browser popups by default (preference `windowtype` = `autodetect`), so use `getEditDialog()`. If a test needs Ext windows, it switches its own client only: `Tine.WindowFactory = new Ext.ux.WindowFactory({windowType: 'Ext'})`.
- **The test files run in parallel** (`TEST_WORKER` jest workers, see `ci/gitlab-ci/test_js_jobs.yml`) **with the same user and tine instance.** Don't change what other test files see while they run: no user preferences (e.g. `windowtype`), no config other tests depend on, no deleting of records the test didn't create (e.g. all mails of the inbox). Use unique names for test data (e.g. with a random suffix) and find records by them, not by their position in a list (other tests add records meanwhile).
- If a feature can't be reached through the real UI (e.g. missing test data like a contact image), create that data via API or upload it via the UI instead of faking it in the DOM.
- Unit-level behaviour (pure logic, edge cases) belongs into Jest unit tests (`tests/js/jest`), not into E2E tests.

## Core Rules: Test Code

- **No hardcoded delays:** no `setTimeout` / sleeps, wait for a condition (`waitForElement`, `waitForAppReady`, `waitForSelector` / `waitForFunction` with the `TEST_TIMEOUT_*` env vars).
- **Form helpers:** fill fields with `formFillInputField` / `formFillComboField`, never `page.type()` / `page.fill()`.
- **Comments:** plain English sentences that explain *why*; reviewers read the test without the context of the session that wrote it.
- **Debug output:** `console.log()` inside `page.evaluate()` / `waitForFunction()` does not reach the terminal - return the value or `throw new Error()` (details: `README.md` "Console output").

## Test File Basics

- **Single entry point:** `import lib from '../../lib/browser.js'` - the helpers for tests are re-exported there, lib-internal ones (`internal` in `browser.helpers.js`) are not (JSDoc in `browser.js` / `browser.helpers.js`, full list in `README.md`).
- **New helpers:** into `helpers` of `browser.helpers.js` if tests call it (plus a row in the tables of `README.md` "Core Library"), into `internal` if only the lib calls it. Helpers call each other via `helpers.<name>` / `internal.<name>`, never `this.<name>` (`this` is `lib`, which has no internal helpers - the call fails only when that path runs).
- **Language:** the UI runs in German (`--lang=de-DE`), so button/label texts in tests are German.
- **Navigation:** `getBrowser(app, module)` in `beforeAll`, `await lib.closeBrowser()` in `afterAll`. Avoid manual menu clicks. `global.page` is the main page; popup windows are the page objects returned by `getEditDialog()` / `getNewWindow()`.
- **Selectors:** scope generic selectors in page context to the app: `.t-app-<appname> ...`, also for `getEditDialog(text, page, {selector})` - hidden main screens of previously opened apps stay in the DOM. Details: `.agents/skills/e2etests/SKILL.md`.
- **Debugging:** `TEST_MODE=debug` shows the browser; `TEST_BROWSER_URL` connects to a running Chrome (setup incl. access from a container: `README.md` "Debug in a Running Browser"). Shared-browser workflow and `cdp-inspect.js`: `.agents/skills/e2etests/SKILL.md`.

## Writing and Refactoring Tests

Patterns (waiting, forms, dialogs, assertions), the anti-pattern table and the refactoring checklist: `.agents/skills/e2etests/SKILL.md`.

Reference examples: refactored `src/test/Timetracker/timesheet.test.js` and `src/testScreenshots/Timetracker/timetracker.test.js`; legacy (before state) `src/testScreenshots/Inventory/inventory.test.js`.
