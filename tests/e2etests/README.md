# E2E Tests

## Intro

E2E tests (also called full-stack or broad-stack tests) verify workflows from the end-user's perspective: they drive the real tine application in a real browser and reproduce the use cases a user would actually perform, covering full-stack scenarios across the whole stack (UI, server, database). They are complex, error-prone, and require significant maintenance - therefore they should only be run at the end of the test cycle, against a realistic test environment.

## About Puppeteer

- Node.js library for browser automation
- Controls Chrome/Chromium via the DevTools Protocol (CDP)
- Manual browser actions can be imitated with Puppeteer:
  - Taking screenshots
  - Testing single-page applications
  - Server-side rendering
  - Forms, UI tests, entering input, ...
- Timeline tracing for performance optimization

## Tech Stack

| Package | Version | Purpose |
|---------|---------|---------|
| `jest` | ^29.7.0 | Test runner |
| `puppeteer` | ^25.11.0 | Browser automation (Chrome/Chromium via DevTools Protocol) |
| `jest-puppeteer` | ^11.0.0 | Legacy - the browser is launched manually in `getBrowser()`, see below |
| `expect-puppeteer` | ^11.0.0 | Custom Jest matchers for Puppeteer |
| `dotenv` | ^16.6.1 | Environment variables from `.env` |
| `jest-junit` | ^17.0.0 | JUnit XML report (used in CI) |

## Prerequisites & Installation

### Prerequisites

- Node.js >= 22.12 (minimum version required by Puppeteer 25)
- npm (bundled with Node)
- Chrome/Chromium - installed automatically by Puppeteer during `npm install`. On macOS Google Chrome must be installed at `/Applications/Google Chrome.app` instead (hard-coded in `launchBrowser()`; Chromium or `~/Applications` is not found).

### Install Node.js

Via [nvm](https://github.com/nvm-sh/nvm):

```bash
nvm install lts && nvm use lts
```

or via `n`:

```bash
sudo npm i -g n
sudo n lts
```

Verify with `node --version` (must be v22.12.0 or newer) and `npm --version`.

### Install E2E dependencies

```bash
cd tests/e2etests
npm install
```

### Ubuntu (headless system dependencies)

When running headless on a bare Ubuntu system (not in Docker), Chrome needs system libraries:

```bash
sudo apt install gconf-service libasound2 libatk1.0-0 libatk-bridge2.0-0 libc6 libcairo2 libcups2 libdbus-1-3 libexpat1 libfontconfig1 libgcc1 libgconf-2-4 libgdk-pixbuf2.0-0 libglib2.0-0 libgtk-3-0 libnspr4 libpango-1.0-0 libpangocairo-1.0-0 libstdc++6 libx11-6 libx11-xcb1 libxcb1 libxcomposite1 libxcursor1 libxdamage1 libxext6 libxfixes3 libxi6 libxrandr2 libxrender1 libxss1 libxtst6 ca-certificates fonts-liberation libappindicator1 libnss3 lsb-release xdg-utils wget
```

See [Puppeteer troubleshooting](https://github.com/GoogleChrome/puppeteer/blob/master/docs/troubleshooting.md#chrome-headless-doesnt-launch-on-unix).

### Upgrade / Downgrade Puppeteer

```bash
cd tests/e2etests
rm -rf node_modules package-lock.json
rm -rf ~/.cache/puppeteer
PUPPETEER_SKIP_DOWNLOAD=true npm install
npx puppeteer browsers install chrome
npx puppeteer browsers install chrome-headless-shell
```

When using the monitor container of the [tine-dev](https://github.com/tine-groupware/tine-dev)
Docker setup (`monitor` in pullup.json), the Chrome version is baked into the
`tine-dev-monitor:local` image from `package-lock.json`. Rebuild it after upgrading or
downgrading puppeteer (from the tine-dev repo root):

```bash
cd $TINE_DOCKER_PATH
./console docker:buildmonitor
```

### List npm packages and versions

```bash
npm list --depth=0
```

## Configuration

E2E tests run against a live tine instance (e.g. the tine-dev Docker stack) and are configured via `tests/e2etests/.env` or plain environment variables. The `.env` file contains the full list with comments.

| Variable | Description |
|----------|-------------|
| `TEST_URL` | Base URL of the tine instance |
| `TEST_USERNAME` / `TEST_PASSWORD` | Login credentials of the test user |
| `TEST_BRANDING_TITLE` | Expected page title of the instance (verified after loading the page) |
| `TEST_USER` | Display name of the test user (used by some tests, e.g. for the personal address book) |
| `SETUP_USERNAME` / `SETUP_PASSWORD` | Login credentials for the setup tests (`getSetup()`) |
| `HTACCESS_USERNAME` / `HTACCESS_PASSWORD` | HTTP basic auth for the setup page |
| `TEST_MODE` | `headless` is default behavior, `debug` lets you watch the browser do the magic |
| `TEST_BROWSER_URL` | Connect to a running Chrome instead of launching one, see [Debug in a Running Browser](#debug-in-a-running-browser). `TEST_MODE` is ignored|
| `TEST_BROWSER` | `chrome` (default) or `firefox`: the browser the tests launch, see [Firefox](#firefox) |
| `TEST_FIREFOX_EXECUTABLE_PATH` | Firefox binary for `TEST_BROWSER=firefox` (default: `/usr/bin/firefox-esr` if it exists, otherwise the Firefox puppeteer installed) |
| `TEST_BROWSER_LANGUAGE` | `de` (default) or `en`. In debug mode the UI language is switched to German if needed |
| `TEST_WORKER` | Number of parallel Jest workers (required, `.env`: `1`) |
| `TEST_DIR` | Test directory for Jest's `testMatch` (required, `.env`: `src`) |
| `TEST_IGNORE` | Test files not to run, e.g. those of modules a customer branch doesn't have: regular expressions on the path (Jest's `testPathIgnorePatterns`), separated by spaces, e.g. `src/test/Sales/offerRecipient\.test\.js`. In the CI: a variable of `ci/ci-config.yml` |
| `TEST_RESOLUTION` | Viewport size as JSON, e.g. `{"width": 1920, "height": 1020}` (ignored with `TEST_BROWSER_URL`) |
| `TEST_ALL_SCREENSHOT` | `true`: `makeScreenshot()` captures both light and dark mode |
| `TEST_SCREENSHOT_RESOLUTIONS` | JSON, size name => viewport, e.g. `{"desktop": {"width": 1280, "height": 720}, "mobile": {"width": 393, "height": 852}}`: `makeScreenshot()` takes each screenshot in all these sizes, into `screenshots/<size>/...` (the CI job `js-e2e-tests-source-save-screenshots`). Not with an open menu / list / tooltip or a `clip` / `clipTo`: they would not fit the other sizes - one screenshot in the current size, into the folder of the first size and copied into the folders of the other sizes (the manual has no fallback for a missing size) |
| `TEST_BYPASS_INPUT_EXTJS_VALIDATION` | `true`: `formFillInputField()` sets the DOM value directly instead of typing (bypasses ExtJS validation) |
| `LOGLEVEL` | 0-8, filters the proxied browser console output (default `6` = informational) |
| `TEST_THROW_ON_PAGE_ERROR` | `true`: a test fails if an uncaught page error occurs during it, see [Page Error Handling](#page-error-handling) |
| `TEST_PAGE_ERROR_STACKTRACE` | `true`: print the in-page stack trace for each recorded page error |

### Timeouts

All waits use configurable timeouts in milliseconds. Set a value to `0` to disable a timeout. Adjust these values to the expected load times of your application and the performance of your testing environment.

| Variable | Default | Purpose |
|----------|---------|---------|
| `TEST_TIMEOUT_DEFAULT` | 10000 | Default timeout for all expect-puppeteer actions |
| `TEST_TIMEOUT_BROWSER` | 10000 | Waiting for the browser to launch and navigate to the initial URL |
| `TEST_TIMEOUT_CONTENT_READY` | 20000 | Waiting for the page to load and become interactive (DOM ready, resources, initial JS) |
| `TEST_TIMEOUT_POPUP_OPEN` | 5000 | Waiting for a popup to open |
| `TEST_TIMEOUT_POPUP_CLOSE` | 5000 | Waiting for a popup to close |
| `TEST_TIMEOUT_DOWNLOAD` | 60000 | Waiting for a file to be fully downloaded |
| `TEST_TIMEOUT_ACTIONABLE` | 10000 | Waiting for an element to become actionable (e.g. a button clickable) |
| `TEST_TIMEOUT_MODAL_DIALOG` | 2000 | Waiting for a modal dialog to appear or disappear |
| `TEST_TIMEOUT_MASK` | 20000 | Waiting for a loading indicator to disappear |
| `TEST_TIMEOUT_FORM_VALUE_CHANGED` | 1000 | Waiting for a form value to change after filling (tiny autocomplete delay possible) |
| `TEST_TIMEOUT_NETWORK_TIMEOUT` | 5000 | Waiting for a network request to complete |
| `TEST_TIMEOUT_NETWORK_IDLE` | 500 | Time to pass without any further network traffic (counts as "network idle") |
| `TEST_TIMEOUT_GRID_UPDATED` | 10000 | Waiting for a grid/table/list to update after reload |

### Throttling

To simulate a slow environment, network and CPU throttling can be applied to the main page and popups separately:

| Variable | Example | Purpose |
|----------|---------|---------|
| `TEST_NETWORK_CONDITIONS_MAIN` / `TEST_NETWORK_CONDITIONS_POPUP` | `'{"offline": false, "downloadThroughput": 10485760, "uploadThroughput": 10485760, "latency": 20}'` | Network conditions (CDP `Network.emulateNetworkConditions`) |
| `TEST_CPU_THROTTLING_RATE_MAIN` / `TEST_CPU_THROTTLING_RATE_POPUP` | `4` | CPU slowdown factor (4 = 4x slower) |

## Running Tests

Some tests require the tine demodata to be installed:

```bash
cd $TINE_DOCKER_PATH   # path to your tine-dev checkout
./console tine:demodata
```

When all requirements are met:

```bash
cd tests/e2etests
npm test                                    # all tests
npm test src/test/Calendar/calendar.test.js # single file
npm test src/test/Setup/setup.test.js       # setup tests
npm test src/test/Admin/                    # all files within a directory
```

Jest configuration: `tests/e2etests/jest.config.mjs` (per-test timeout 60s, workers via `TEST_WORKER`).

In CI (GitLab), the e2e tests run in the `puppeteer` helper image (`ci/helperimages/puppeteer`) and report JUnit XML; screenshots of failed tests are collected as artifacts. See `ci/gitlab-ci/test_js_jobs.yml`.

The CI job `js-e2e-tests-source` runs in shards: parallel jobs, each with its own tine, that run a part of the test
files (`npm test -- --shard=<index>/<count>`). `testSequencer.cjs` distributes the test files by their duration in
`durations.json`, so that the shards end at about the same time (new test files: estimated by their size). Every
shard keeps the durations of its run as artifact `tests/e2etests/e2e-results.json`. When a test file got much longer
or shorter, or after new test files, update `durations.json` from the artifacts of all shards of one pipeline:

```bash
node scripts/updateDurations.cjs e2e-results-1.json e2e-results-2.json
```

## Debugging

### Watch the browser

`TEST_MODE=debug` launches a visible Chrome window instead of a headless one, so you can watch the test run.

### Firefox

`TEST_BROWSER=firefox` launches Firefox instead of Chrome (headless, or visible with `TEST_MODE=debug`). Puppeteer
drives it via WebDriver BiDi. The e2e image of tine-dev / the CI has Debian's `firefox-esr` (puppeteer's own Firefox
download has no linux/arm64 build); elsewhere install Firefox and set `TEST_FIREFOX_EXECUTABLE_PATH`, or let puppeteer
download it (`npx puppeteer browsers install firefox`).

```bash
TEST_BROWSER=firefox npm test src/test/Addressbook/contactFormattedName.test.js
```

Differences to Chrome the library takes care of:
- `expect-puppeteer` only knows the class names of the Chrome (CDP) implementation - the Firefox classes get these
  names (`aliasBidiClassesForExpectPuppeteer()`).
- Firefox reports no end for some requests of static files (e.g. images from its cache), so `page.waitForNetworkIdle()`
  never resolves there - use `waitForAppReady()` / the library's `waitForNetworkIdle()`, which ignore static files in
  Firefox.
- Failed connections (e.g. the websocket of the broadcasthub) are no page errors (Firefox reports them as such).
- Firefox reports a new window while it is still `about:blank` - `getNewWindow()` waits for its loaded document. It
  also reports it before the click that opened it returns: start `getNewWindow()` before the click (or use
  `getEditDialog()`), one started after the click misses the window.

Not available in Firefox: `TEST_BROWSER_URL` (Chrome only), network / CPU throttling (`TEST_NETWORK_CONDITIONS_*`,
`TEST_CPU_THROTTLING_RATE_*` are skipped) and `download()` (Chrome DevTools protocol).

### Debug in a Running Browser

Instead of launching its own browser, Jest can connect to an already running browser instance (must be Chrome or its family, e.g. Brave). This way you can watch and inspect the test while it runs. The browser stays open and shows the last state of the last test.

1. Start the browser with remote debugging (commands below).
2. Optional: open a tab showing `TEST_URL` and keep it open - the test runs in that tab, and the next run reuses it.
3. Set `TEST_BROWSER_URL=http://127.0.0.1:9222` in `.env` (or inline) and run the tests as usual. `TEST_MODE` is ignored then, the run counts as `TEST_MODE=debug`.

#### Start the browser

Since Chrome 136 remote debugging is not possible with the default user data dir, so start a separate instance with its own data dir (a complete separate profile). `--ignore-certificate-errors` accepts the self-signed certificates of tine-dev.

Chrome macOS:
```bash
"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
  --user-data-dir="$HOME/Library/Application Support/Google/Chrome-e2etests" \
  --remote-debugging-port=9222 --ignore-certificate-errors --window-size=1920,1080
```

Chrome Linux:
```bash
google-chrome \
  --user-data-dir="$HOME/.config/google-chrome-e2etests" \
  --remote-debugging-port=9222 --ignore-certificate-errors --window-size=1920,1080
```

For Chromium just replace:
```
# macOS
"/Applications/Chromium.app/Contents/MacOS/Chromium"
--user-data-dir="$HOME/Library/Application Support/Chromium/Chromium-e2etests"

# Linux
chromium
--user-data-dir="$HOME/.config/chromium-e2etests"
```

For Brave just replace:
```
# macOS
"/Applications/Brave Browser.app/Contents/MacOS/Brave Browser"
--user-data-dir="$HOME/Library/Application Support/BraveSoftware/Brave-e2etests"

# Linux:
brave-browser
--user-data-dir="$HOME/.config/BraveSoftware/Brave-e2etests"
```

#### What Jest does differently

- reuse an open tab showing `TEST_URL` (or open a new one) instead of a fresh browser
- clear cookies and storage of `TEST_URL` before logging in
- use the real window size instead of `TEST_RESOLUTION`
- only disconnect on `browser.close()`, the browser keeps running

#### Inspect

All pages, including popup windows (edit dialogs), can be inspected from the command line:

```bash
node scripts/cdp-inspect.js list
node scripts/cdp-inspect.js screenshot all        # -> screenshots/cdp/<index>.png
node scripts/cdp-inspect.js eval 0 'Tine.Tinebase.registry.get("currentAccount")'
```

#### From a container (tine-dev)

When the tests run in a container (the `e2etests` container of tine-dev), `127.0.0.1` is the container itself:

- Start Chrome with `--remote-debugging-address=0.0.0.0` in addition to the options above. By default it only listens on `127.0.0.1` of the host, which the containers can't reach.
- Use `TEST_BROWSER_URL=http://172.24.200.1:9222` in the container. This is the service `chrome-proxy` of tine-dev (`compose/e2etest.yml`) with a fixed IP, it forwards to port 9222 of the host.

Chrome rejects debugging requests with a host name like `host.docker.internal` ("Host header is specified and is not an IP address or localhost"), and the IP of the host differs per platform - that's why the proxy is needed.

Note: with `--remote-debugging-address=0.0.0.0` everyone who can reach port 9222 of your machine controls that Chrome instance (and the sessions of its profile). Close it when you are done, or restrict the port with a firewall.

### Console output

The browser console of every page is proxied to the terminal, filtered by `LOGLEVEL` (0 = emergency ... 8 = trace, default 6 = informational). Failed HTTP requests and server errors (status >= 500) are printed as well, with the method of json api requests and how long they ran (e.g. `net::ERR_ABORTED Addressbook.searchContacts (30.1s)`): the page only gets "Unable to connect to the server." for them.

`console.log()` / `.warn()` / `.error()` in the test code appears in the terminal output. **Note:** it does not work inside `waitForFunction()` / `page.evaluate()` - use `throw new Error()` or return the result and log it externally.

### Failure screenshots

When a test fails, `setupTests.js` takes a screenshot of every open page (main page and popups; empty tabs like `about:blank` or the new tab page are skipped) into `screenshots/Error/`. In CI these are collected as artifacts. A page that doesn't answer within 10 s (e.g. blocked by a native dialog) is skipped with a warning, so a blocked page doesn't add a hook timeout to every following test.

## Page Error Handling

Uncaught JavaScript errors in the application (Puppeteer `pageerror` events) are captured and can fail the test that triggered them, instead of letting the suite run on and produce confusing cascading timeouts.

- `src/lib/pageErrors.js` - module-level store for page errors. Records each error, exposes a one-shot abort signal (`onAbort()`) and a formatted listing (`format()`).
- `proxyConsole(page)` attaches the `pageerror` listener (idempotent per page) and records every error.
- Native dialogs (`alert()`, `confirm()`, `prompt()`) count as page errors and are dismissed: an open one blocks every puppeteer call on its page until the protocol timeout (180 s). tine opens one e.g. when a request fails without a response ("Connection lost, please check your network!"). `beforeunload` dialogs are accepted. A test that handles dialogs itself (`page.on('dialog', ...)`) keeps them.
- `setupTests.js` measures the page-error count before/after each test and takes screenshots of all open pages on failure.

Behavior is controlled by two env vars (see [Configuration](#configuration)):

- `TEST_THROW_ON_PAGE_ERROR=true` - a test fails if a page error occurs during it; in-progress waits are aborted early via `raceWithPageError()` / `assertNotAborted()`.
- `TEST_PAGE_ERROR_STACKTRACE=true` - prints the (Puppeteer-reconstructed) in-page stack trace for each error.

If any page errors were recorded, `afterAll` prints a `PAGE ERROR SUMMARY` block for the file.

## Descriptive Timeout Errors

All wait/click helpers wrap their underlying `waitForSelector` / `waitForFunction` and, on timeout, throw a descriptive error naming the helper, the selector/label, and the waited duration. The original Puppeteer error is attached as `error.cause` (Jest prints it under the main error). Example:

```
Error: clickOnElementWithLabel: timed out after 10000ms looking for
       ".t-app-timetracker div.x-grid3-col-description" with exact text "test description 12345"
    Cause: TimeoutError: Waiting failed: 10000ms exceeded
```

## Monitor (E2E Monitoring Tests)

`src/monitor/` contains a special test that is not part of the regular e2e
suite (it is excluded in `jest.config.mjs`): it opens the Bookmarks defined in
`MONITOR_BOOKMARKS_JSON` (`.env.monitor`) and verifies that the external
target pages still load. It runs standalone with its own jest config
(`jest.config.monitor.mjs`):

```bash
npm run test:monitor
```

See [src/monitor/monitor.md](src/monitor/monitor.md) for details.

## Directory Structure

```
tests/e2etests/
├── src/
│   ├── lib/
│   │   ├── browser.js           # Main entry: getBrowser, getEditDialog, formFill*, etc.
│   │   ├── browser.helpers.js   # Waiting logic, throttling, login, form fillers, screenshots
│   │   └── pageErrors.js        # Store for uncaught page errors
│   ├── test/             # Functional tests by app module
│   │   └── {App}/{name}.test.js
│   └── testScreenshots/  # Screenshot-based tests by app module
│       └── {App}/{name}.test.js
├── screenshots/          # Captured screenshots (gitignored)
├── scripts/
│   ├── cdp-inspect.js    # Inspect a running Chrome via the DevTools protocol
│   └── updateDurations.cjs  # Update durations.json from the results of a CI run
├── .env                  # Configuration
├── durations.json        # Duration of the test files (CI shards, see "Running Tests")
├── jest.config.mjs       # Jest configuration
├── testSequencer.cjs     # Order of the test files and their shards
├── jest-puppeteer.config.cjs  # Legacy (see Tech Stack)
└── setupTests.js         # Global test setup (page errors, failure screenshots)
```

Each app has its own test file(s), mirroring the app structure. Screenshot tests save their results into `screenshots/<app folder>/` (e.g. `screenshots/Kalender/1_kalender_monatsuebersicht.png`, with `_light`/`_dark` suffixes when `TEST_ALL_SCREENSHOT=true`). With `TEST_SCREENSHOT_RESOLUTIONS` one folder per size: `screenshots/<size>/Kalender/...`.

## Core Library

`src/lib/browser.js` is the single entry point: the helpers of `browser.helpers.js` (object `helpers`) are re-exported, so one import is enough. Helpers used only by the lib itself (browser launch, login, env parsing, ...) are in the object `internal` and not part of `lib`:

```javascript
import lib from '../../lib/browser.js';
```

Adding a helper to `browser.helpers.js`:

- **`helpers`** if tests call it - add a row to the tables below (they are the list of the public helpers).
- **`internal`** if only the lib calls it (`browser.js`, other helpers) - tests can't reach it, so it can be changed without touching tests.
- Helpers call each other via `helpers.<name>` / `internal.<name>`, never `this.<name>`: `this` is `lib` when a test calls a helper, and `lib` doesn't contain the internal ones - such a call fails only when that code path runs.

### Main functions

| Function | Purpose |
|----------|---------|
| `getBrowser(app, module)` | Launch the browser, log in, and optionally open the given app (its title in the app menu, e.g. `'Zeiterfassung'`) and module (exact text in the west panel of that app, e.g. `'Stundenzettel'`; waits until it is selected and loaded). Assigns `global.browser` and `global.page` (the main page). |
| `getSetup()` | Launch the browser and log in to the setup page (setup tests). |
| `closeBrowser()` | Close all pages and the browser (use in `afterAll`). With `TEST_BROWSER_URL` the browser is only disconnected, not closed. |
| `getEditDialog(text, page, {selector, clickCount, timeout})` | Click a button with the given text and wait for the popup window to open and be ready. Provide a specific `selector` (recommended, to avoid matching other apps). |
| `getNewWindow(timeout)` | Wait for a new window to open and return its page object. |
| `getCurrentUser(page)` | Get the logged-in user account info (`Tine.Tinebase.registry.get('currentAccount')`). |
| `download(page, selector, option)` | Click to start a download and return the path of the downloaded file. |
| `uploadFile(page, file, selector)` | Upload a file into a file input like a user choosing it in the file dialog. `file` is a path relative to `tests/e2etests`. |
| `getElement(type, page, text)` | **Deprecated** - XPath lookup of elements by tag name and text content. Use a scoped CSS selector with `expectPuppeteer(page).toClick(selector, {text})` / `toMatchElement` instead. |
| `clickSplitButton(page, text)` | Click the arrow part of an ExtJS split button to open its menu. |
| `reloadRegistry(page)` | Reload the Tine registry and wait until the app settles. |
| `checkDisplayOfElement(page, selector, visible)` | Check that an element is displayed (or hidden), reject otherwise. |

### Waiting and interaction helpers

| Helper | Purpose |
|--------|---------|
| `clickOnElement(page, selector, options)` | Wait for a visible element (first match) and click it. |
| `clickOnElementWithLabel(page, selector, label, options)` | Wait for a visible element whose exact (whitespace-normalized) text equals `label` and click it (elements hidden by offsets, e.g. the grids of other modules, are skipped); retries if the element is re-rendered between lookup and click. |
| `clickOnElementWaitPageClosed(page, selector, label, options)` | Like `clickOnElementWithLabel`, then waits until the page/popup closes. |
| `waitForElement(page, selector, options)` | Wait for an element to `exist`, be `visible`, or be `hidden`. |
| `waitForActionableButton(page, text, timeout, labelSelector)` | Wait until a button with the given text is enabled and laid out. |
| `waitForPageHeader(page, timeout)` | Wait until the main app (dock + bar) is present. |
| `waitForAppReady(page, timeout)` | Wait until all loading masks are gone and the network is idle. |
| `waitForNetworkIdle(page, {timeout, idleTime})` | Wait until the page had no request for `idleTime` ms. Requests that a new document of the page (e.g. a reload) cut off don't count - Chrome reports no end for some of them, so `page.waitForNetworkIdle()` would never resolve. In Firefox only non-static requests count. |
| `refreshGridAndWaitForReady(page, appSelector, timeout)` | Click the grid refresh button and wait until the grid is ready again (`formRefreshGrid` is an alias). |
| `setQuickFilter(page, appSelector, value, timeout)` | Search the grid of the shown module with its quick filter and wait until it is loaded and no other load of it runs (`''` clears it). Filter it before looking for the row of a record of the test (many records of other tests, rows of a load before). |
| `ensureFilterToolbarVisible(page, appSelector, {visible, timeout})` | Ensure the app's filter toolbar is shown or hidden. |
| `isElementUnblocked(page, selector)` | True if the element is on top at its center (not covered by a modal/mask). |
| `closeModalDialogs(page, timeoutOverall, timeoutDialogClosed)` | Close any open modal dialogs (used to unblock the app menu). |
| `openAppMenu(page, attempts)` | Robustly open the application menu, retrying while a modal blocks it. |
| `answerMessageBox(page, button, {title, timeout, closeTimeout, pageCloses})` | Wait for a message box (optionally with a specific title), click `yes`/`no`/`ok`/`cancel`, and wait until the box and its backdrop are gone. With `pageCloses: true` wait until the page is closed instead (e.g. "Seite verlassen?" of a popup with unsaved changes). Returns the normalized `{title, message}`. |
| `formFillField(page, {selector, value, inputValue, itemValue, expectedValue, typingDelay, freezeReformat})` | Implementation of the two helpers below: combo mode when `itemValue` is given, plain input otherwise. Prefer the two wrappers in tests. |
| `formFillInputField(page, {selector, value, expectedValue, typingDelay})` | Type into an `<input>`/`<textarea>` with a human-like delay and wait until the field shows the expected value. |
| `formFillComboField(page, {selector, inputValue, itemValue, expectedValue, typingDelay})` | Type into a combo field, click the matching dropdown item, and wait until the field shows the expected value. |
| `assertFormInputValue(page, selector, expectedValue, {timeout})` | Wait until an `<input>`/`<textarea>` shows exactly the expected string (trimmed), fail with the actual value otherwise. |
| `makeScreenshot(page, {path, ...})` | Take a screenshot; with `TEST_ALL_SCREENSHOT=true` both light and dark mode are captured, with `TEST_SCREENSHOT_RESOLUTIONS` in several sizes. A part of the page: `clipTo` (selector or list of selectors, the box around their visible elements, `clipPadding` px around it, default 8) instead of a `clip` with fixed coordinates, which fit one size of the page only. |

Notes:

- The `formFill*` helpers handle ExtJS quirks: they focus and select the field, type with a delay, unfocus to trigger validation, and auto-detect `DurationSpinner` fields (their reformatting is frozen while typing). With `TEST_BYPASS_INPUT_EXTJS_VALIDATION=true`, `formFillInputField()` sets the DOM value directly instead of typing.
- `getBrowser()` navigates with `waitUntil: 'domcontentloaded'`, waits for the page header, closes blocking modal dialogs, and opens the app menu with retries.
- `getNewWindow()` attaches the console/page-error proxy as early as possible and guards against unhandled rejections.

### Page errors and diagnostics

| Helper | Purpose |
|--------|---------|
| `assertNotAborted(context)` | Throw at once if an uncaught page error was recorded, so a loop or long step fails fast instead of running into timeouts. |
| `proxyConsole(page)` | Forward the console messages and page errors of a page to the test output (idempotent; `getBrowser()` / `getNewWindow()` do it already). |
| `describeRequestsInFlight(page)` | The requests of the page without a response yet, for error messages (e.g. why a dialog doesn't get ready). |

### Environment access

| Helper | Purpose |
|--------|---------|
| `lib.getEnvInt('NAME')` | Parsed integer (default `0`) |
| `lib.getEnvStr('NAME')` / `lib.getEnv('NAME')` | String (default `''`) |
| `lib.getEnvBool('NAME')` | Boolean (default `false`) |
| `lib.getEnvJson('NAME')` | Parsed JSON (default `{}`) |

## Test Structure

A typical test file. It creates the data it needs via the API (unique names) and deletes it again, so it doesn't depend on demodata (full version: `src/test/Timetracker/timesheet.test.js`):

```javascript
import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

const RANDOM = Math.round(Math.random() * 10000000);
const TIMEACCOUNT = {number: `e2e-${RANDOM}`, title: `e2e time account ${RANDOM}`};
let timeaccountId = null;

beforeAll(async () => {
    // Runs once before all tests: open the browser, log in, open the app/module, create the test data.
    await lib.getBrowser('Zeiterfassung', 'Stundenzettel');
    timeaccountId = await global.page.evaluate(async (timeaccount) => (await Tine.Timetracker.saveTimeaccount(timeaccount)).id, TIMEACCOUNT);
});

describe('Create and delete time sheet', () => {
    let popupWindow = null;

    test('Open dialog', async () => {
        popupWindow = await lib.getEditDialog('Stundenzettel hinzufügen', global.page,
            {selector: '.t-app-timetracker .x-btn-text'});
    });

    test('Fill form', async () => {
        await lib.formFillComboField(popupWindow, {selector: 'input[name="timeaccount_id"]', inputValue: TIMEACCOUNT.number, itemValue: `${TIMEACCOUNT.number} - ${TIMEACCOUNT.title}`});
        await lib.formFillInputField(popupWindow, {selector: '[name="description"]', value: `test ${RANDOM}`});
    });

    test('Confirm', async () => {
        await lib.clickOnElementWaitPageClosed(popupWindow, 'button', 'Ok');
    });
});

afterAll(async () => {
    // Runs after the last test: delete the test data (the time sheets first - the server refuses to delete a time
    // account with time sheets without a confirmation), then close the browser.
    await global.page?.evaluate(async (id) => {
        const timesheets = await Tine.Timetracker.searchTimesheets([{field: 'timeaccount_id', operator: 'equals', value: id}], {});
        await Tine.Timetracker.deleteTimesheets(timesheets.results.map((timesheet) => timesheet.id));
        await Tine.Timetracker.deleteTimeaccounts([id]);
    }, timeaccountId);
    await lib.closeBrowser();
});
```

### Lifecycle hooks

```javascript
// Global setup: runs once before all tests
beforeAll(async () => {
    await lib.getBrowser('Admin');
});

// Per-test setup
beforeEach(async () => { ... });

// Per-test teardown (runs after each test or on error)
afterEach(async () => { ... });

// Global teardown: runs after the last test
afterAll(async () => {
    await lib.closeBrowser();
});
```

`getBrowser()` / `getSetup()` assign the globals `global.browser` and `global.page` (the main page). Pass `global.page` explicitly to helpers that need a page context; popup windows are the page objects returned by `getEditDialog()` / `getNewWindow()`.

## Writing Tests

### Finding CSS Selectors

- Keep the browser dev console open
- Use the selector tool to find CSS classes
- Verify uniqueness - some buttons across modules share the same class
- If not unique, make the selector more specific
- Start with `waitForSelector()` and `waitForFunction()` with high timeouts, then reduce
- Debug output: see [Console output](#console-output)
- Be creative with combo fields - expandable elements may appear multiple times on a page
- Watch element visibility - a selector may find an element that is not yet visible or clickable

### Key Operations

**Clicking elements:**

```javascript
await lib.clickOnElement(page, '.selector');                      // simple click
await lib.clickOnElementWithLabel(page, '.x-btn-text', 'Label');  // click by exact button text
await expectPuppeteer(page).toClick('span', {text: 'Label'});     // expect-puppeteer: textContent must contain "Label"
```

**Typing into input / textarea / combo fields:**

```javascript
await lib.formFillInputField(page, {selector: 'input[name=description]', value: 'value', expectedValue: 'autocompleted value', typingDelay: 100});
await lib.formFillComboField(page, {selector: 'input[name=timeaccount_id]', inputValue: 'test', itemValue: '1 - Test Timeaccount 1'});
```

**Reading element values:**

```javascript
let value = await page.evaluate(() => document.querySelector('input[name=container_id]').value);
```

**Waiting for elements:**

```javascript
await lib.waitForElement(page, '.selector', {visible: true});
await lib.waitForElement(page, '.modal.vue-message-box', {hidden: true});
await lib.waitForAppReady(page);
await page.waitForFunction(() => document.querySelector('.element')?.textContent === 'updated value', {timeout: 20000});
```

**Dialogs and message boxes:**

```javascript
// Popup window (edit dialog)
const popupWindow = await lib.getEditDialog('Kontakt hinzufügen', global.page, {selector: '.t-app-addressbook .x-btn-text'});

// Message box (Ext.MessageBox, rendered as vue modal)
const {title, message} = await lib.answerMessageBox(global.page, 'yes', {title: 'Bestätigung'});
```

### Best Practices

- Think like an end user - test real-world workflows
- Cover happy paths / golden paths - typical user scenarios
- Focus on risk analysis - test important parts of the software
- Set up test environments efficiently - document them!
- E2E tests are the last line of defense - run them against realistic environments

## Documentation

- [Puppeteer API](https://pptr.dev/api)
- [expect-puppeteer](https://www.npmjs.com/package/expect-puppeteer)
- [Jest Configuration](https://jestjs.io/docs/configuration)
- Agent guidance for AI coding tools: [`AGENTS.md`](./AGENTS.md)
