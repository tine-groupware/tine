---
name: e2etests
description: >-
  Deep dive for writing, refactoring and debugging tine E2E tests (Jest + Puppeteer,
  tests/e2etests/): waiting, form, dialog and assertion patterns, app-scoped selectors,
  shared-browser debugging workflow, refactoring checklist. Use when creating or modifying
  e2e test files, or when an e2e test is failing or flaky. Always-on basics:
  tests/e2etests/AGENTS.md.
license: AGPL-3.0
---

# E2E Test Skill

Always-on basics (running tests, core rules, test file basics): `tests/e2etests/AGENTS.md`.
Human docs (setup, configuration, all helpers): `tests/e2etests/README.md`.
This skill only adds depth for writing, refactoring and debugging tests.

## Patterns

Signatures of all helpers: `tests/e2etests/README.md` "Core Library".

- **Waiting:** wait for a condition with the `TEST_TIMEOUT_*` env vars. Check the lib before writing your own `waitForFunction` (e.g. `waitForElement`, `waitForAppReady`, `answerMessageBox`). `waitForElement` with `{hidden: true}` waits until gone, with `{visible: true}` until shown. Start timeouts high, then reduce.
- **Forms:** `formFillInputField` for text inputs and textareas, `formFillComboField` for combo boxes (types, picks the dropdown item and waits until the field shows the expected value).
- **Dialogs:** `getEditDialog` (with a scoped `selector`) for popup windows; `answerMessageBox` for message boxes (waits until the modal and its backdrop are gone). Pass `title`, so a different box (e.g. an error) isn't answered by mistake; `pageCloses: true` when the answer closes the popup.
- **Grid reloads:** saving a record in a dialog re-sorts the main grid at once and reloads it shortly after
  (`GridPanel.onUpdateRecord`); refresh and quick filter reload it too. A click on a row during the reload
  gets lost (no popup, empty selection). Start waiting for the grid store's `load` before the action that
  triggers it (see `refreshGridAndWaitForReady`). A check for a visible row isn't enough: it can pass on the
  rows from before the reload. To open or select the row of a record of the test, filter the grid to it with
  `setQuickFilter` first: it waits for the load of its search, and the record may not be on the first page.
- **Assertions:** prefer `waitForSelector` + `page.evaluate` text extraction (trim, collapse whitespace) over `toMatchElement`.
- **Simplify:** prefer minimal, readable waiting logic over over-engineered helpers.

## Scope Selectors to the App

Main screens of apps opened before stay in the DOM (hidden). A generic selector on `global.page` can match a
hidden button / field of another app, then the test hangs or clicks the wrong element, depending on which apps
ran before.

- **In page context, scope every non app specific selector** with the app class `.t-app-<appname>` (lowercase app
  name), e.g. `const APP = '.t-app-crewscheduling'` and `${APP} .x-btn-text`. This applies to all helpers taking a
  selector: `clickOnElement`, `clickOnElementWithLabel`, `waitForElement`, `waitForSelector`, own
  `querySelectorAll` in `evaluate` / `waitForFunction`, and `getEditDialog` (its default selector is
  `.x-btn-text`, so pass it: ``getEditDialog('Filter', global.page, {selector: `${APP} .x-btn-text`})``).
- **Check that the app has the class:** `Tine.widgets.MainScreen` sets it automatically. Apps with an own main
  screen (e.g. extending `Ext.Panel`) may lack it, then add `cls: 't-app-<appname>'` to the main screen in the same
  MR instead of working around it in the test (e.g. with `offsetParent !== null` filters).
- **No scoping needed:**
  - selectors in a popup (`getEditDialog` result), it only contains the dialog
  - modal message boxes (`.modal.vue-message-box`, `answerMessageBox`), they are not app specific
- **Can't be scoped:** elements Ext renders into `<body>` (menus `.x-menu`, drag proxies `.x-dd-drag-proxy`,
  combo lists, tooltips). Only consider visible ones, and keep in mind that `waitForElement(..., {hidden: true})`
  waits until *all* matches are hidden (for drag proxies / menus this means "no drag / menu open anywhere", which
  is usually what you want). Explain this in a comment, reviewers will ask.

## Debugging Tests in a Shared Browser

Tests can run in an already running Chrome so the user can watch and the agent can inspect the test while it runs.
The user starts that Chrome instance (the agent does not launch it); setup is described in
`tests/e2etests/README.md` ("Debug in a Running Browser"): a separate Chrome instance with its own
`--user-data-dir` and `--remote-debugging-port=9222`. The agent inspects it via the DevTools protocol
(`scripts/cdp-inspect.js`), no browser extension is needed.

**Debug URL** (used in all steps below):
- On the host: `http://127.0.0.1:9222`.
- In a tine-dev container (the agent or the `e2etests` container): `http://172.24.200.1:9222` - the `chrome-proxy`
  service (README "From a container"). `127.0.0.1` would be the container itself. Never use `host.docker.internal`,
  Chrome rejects host names.

Workflow:

1. **Check the debug port:** `curl -s <debug URL>/json/version`. If it does not answer, ask the user to start the
   Chrome instance (command in the README). In a container an empty reply means Chrome is not running or was started
   without `--remote-debugging-address=0.0.0.0` - tell the user that option, don't assume Chrome is missing.
2. **Open the test tab first (optional):** make sure a tab shows `TEST_URL`, so the test runs in the tab the user
   is watching. The test reuses the first tab whose URL starts with `TEST_URL` (not a popup) and closes popups left
   from a former run; otherwise it opens a new tab. Either way `cdp-inspect.js list` shows all tabs and popups;
   find the test tab by its URL before inspecting.
3. **Run the test** with `TEST_BROWSER_URL=<debug URL>` (set in `.env` or inline). The test clears
   cookies/storage of `TEST_URL`, logs in and only disconnects at the end, so the final state stays visible.
4. **Inspect** all pages, including popup windows (edit dialogs), with `scripts/cdp-inspect.js` (`list`,
   `screenshot`, `eval`; uses `TEST_BROWSER_URL`, default `http://127.0.0.1:9222`). Commands:
   `tests/e2etests/README.md` "Debug in a Running Browser".

Pitfalls:

- **MFA:** a login stuck in a FIDO2/WebAuthn dialog means MFA is active for the test user; ask the user to disable it.
- Keep the test tab open after the run, so the next run can reuse it.
- **Claude in Chrome (optional):** its tools act on the Chrome the extension is connected to, usually the user's
  normal one. Use them only if the extension is installed in the debug profile and selected (`switch_browser`);
  check that a tab opened via the extension appears in `cdp-inspect.js list`, and open the test tab via the
  extension: a tab the test opens itself is outside the extension's tab group, so its tools can't see it.

## Investigating the UI

When you need to see what the frontend actually looks like (a selector does not match, a test fails for unknown
reasons, you write a test for an unfamiliar screen), take a screenshot from the test - works in any mode, headless
included:

```javascript
await lib.makeScreenshot(page, {path: 'screenshots/debug/<name>.png'});
```

The path is always defined in the call, relative to `tests/e2etests` (`*.png` is gitignored there). With
`TEST_ALL_SCREENSHOT=true` (default in `.env`) the file is saved as `<name>_light.png` / `<name>_dark.png`;
pass `onlySingleScreenshot: true` for a single file at the exact path.

- If you can view the screenshot yourself, inspect it.
- If you cannot view it, or it does not help, ask the user to look at it and tell you what they see.

## Code Comments

Reviewers read the test without the context of the session that wrote it:

- Write comments in plain English sentences, no shorthand or invented verbs.
- Explain *why* (app behaviour, timing, a non obvious selector), with an example where it helps.

## Refactoring Legacy Tests

| Anti-Pattern | Replacement |
|--------------|-------------|
| `await new Promise(r => setTimeout(r, 500))` | `waitForSelector` / `waitForFunction` (or a lib helper) |
| `page.type` / `page.fill` | `formFillInputField` / `formFillComboField` |
| `toMatchElement(selector, {text: 'exact'})` | `waitForSelector` + `evaluate` text extraction (normalized) |
| `waitForXPath('//div[contains(., "text")]')` | `waitForSelector` + helper-based text assertion |
| Manual popup waiting | `getEditDialog(text, page, {selector})` |

### Checklist

- [ ] Remove all `setTimeout` calls
- [ ] Replace `page.type`/`page.fill` with helper functions
- [ ] Replace `toMatchElement` with `waitForSelector` + text extraction
- [ ] Use `getEditDialog` for popup interactions
- [ ] All generic selectors on `global.page` are scoped with `.t-app-<appname>`, incl. `getEditDialog` (look for `global.page, '.x-` and `getEditDialog('...')` without `selector` option)
- [ ] Comments are understandable without the session context
- [ ] Validate the test runs successfully after changes
- [ ] Document any app-specific quirks or selectors
