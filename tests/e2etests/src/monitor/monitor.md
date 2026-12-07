# E2E Monitor

Checks that the external pages linked by tine Bookmarks still load (EBHH feature request, RT #265430).
It logs in, opens the Bookmarks app and, for every target in `MONITOR_BOOKMARKS_JSON`, double-clicks
the bookmark and verifies the opened page. It is not part of the regular e2e suite (`npm test`).

| File | Purpose |
|------|---------|
| `src/monitor/monitor.test.js` | The test (one jest test per target) |
| `jest.config.monitor.mjs` / `jest.reporter.monitor.mjs` | Own jest config; the reporter writes `src/monitor/result.json` |
| `src/monitor/server.mjs` | Trigger server of the monitor container (tine-dev, k8s) |
| `src/monitor/sync-bookmarks.mjs` | CI only: creates the bookmarks before the test |
| `.env.monitor` | Monitor config, see below |

## Run

- **CI:** job `js-e2e-monitor-tests-source` (`ci/gitlab-ci/test_js_jobs.yml`, `allow_failure`) runs in tag
  pipelines, in MRs with the label `js-e2e-monitor-tests-source` or with `JS_E2E_MONITOR_TESTS_SOURCE=true`.
- **Local:** `npm run test:monitor`, or via the monitor container of tine-dev (README "E2E Monitor").
  The bookmarks must exist for the test user - **create them manually** in the Bookmarks app.

## Config (`.env.monitor`)

Precedence: env vars > `.env.monitor` > `.env` (so k8s can override everything).

`MONITOR_BOOKMARKS_JSON` (mandatory). Default: the bookmark "Metaways Impressum":

    {"targets": [
      {
        "name": "Metaways Impressum",
        "urlStartsWith": "https://www.tine-groupware.de/impressum"
      }
    ]}

Per target:
- `name` - exact bookmark name, visible to the test user.
- `urlStartsWith` - optional, the final URL (after redirects) must start with it. Plain prefix, no regex.
  The CI creates the bookmark with this URL.
- `timeout` - optional, max. load time in ms incl. redirects (`0` / omitted: no check).
- `targetPageSelector` - optional, DOM selector that must match on the loaded page.

Title and body of the page must not be empty. In the env file the JSON is single-quoted: write `'`
inside it as `'`.

Optional: `MONITOR_TESTS_NAME` (`E2E Monitoring Tests`), `MONITOR_SERVER_PORT` (`3000`),
`MONITOR_SERVER_RUN_TIMEOUT` (`180000` ms), `MONITOR_TIMEOUT_POPUP_OPEN` (`30000` ms),
`MONITOR_TIMEOUT_NETWORK_TIMEOUT` (`30000` ms), `MONITOR_TIMEOUT_NETWORK_IDLE` (`3000` ms),
`TEST_URL` / `TEST_USERNAME` / `TEST_PASSWORD` (default: values from `.env`).

## Result and trigger server

`src/monitor/result.json`, written after every run:
`{"name": ..., "status": "OK" | "NOT OK", "failedTests": "...", "timestamp": "<ISO 8601 UTC>"}`

`server.mjs` (one run at a time, `409` while busy, run killed after `MONITOR_SERVER_RUN_TIMEOUT`):
- `GET /health` -> `{"status": "ok", "busy": <bool>}`
- `POST /run` -> `{"ok", "exitCode", "durationMs", "payload": <result.json or null>, "output": <jest output tail>}`.
  A stale `result.json` is deleted before each run.
