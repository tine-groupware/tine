# E2E Monitor

Checks that the external pages linked by tine Bookmarks still load (EBHH feature request, RT #265430).
It logs in, opens the Bookmarks app and, for every target in `MONITOR_BOOKMARKS_JSON`, double-clicks
the bookmark and verifies the opened page. It is not part of the regular e2e suite (`npm test`).

| File | Purpose |
|------|---------|
| `src/monitor/monitor.test.js` | The test (one jest test per target) |
| `jest.config.monitor.mjs` / `jest.reporter.monitor.mjs` | Own jest config; the reporter writes `src/monitor/result.json` |
| `src/monitor/server.mjs` | Trigger server of the monitor container (tine-dev, k8s) |
| `src/monitor/result-file.mjs` | Path and access check of `result.json` (reporter and server) |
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
inside it as `\u0027` and **don't** escape `'` instead.

Optional: `MONITOR_TESTS_NAME` (`E2E Monitoring Tests`), `MONITOR_SERVER_PORT` (`3000`),
`MONITOR_SERVER_RUN_TIMEOUT` (`150000` ms), `MONITOR_TIMEOUT_POPUP_OPEN` (`30000` ms),
`MONITOR_TIMEOUT_NETWORK_TIMEOUT` (`30000` ms), `MONITOR_TIMEOUT_NETWORK_IDLE` (`3000` ms),
`MONITOR_RESULT_FILE` (`src/monitor/result.json`, relative paths are resolved against `tests/e2etests`),
`TEST_URL` / `TEST_USERNAME` / `TEST_PASSWORD` (default: values from `.env`).

## Result and trigger server

`src/monitor/result.json` (or `MONITOR_RESULT_FILE`), written after every run:
`{"name": ..., "status": "OK" | "NOT OK", "failedTests": "...", "testErrors": "...", "timestamp": "<ISO 8601 UTC>"}`

The file is created if missing and re-created if it is not readable and writable. If that fails (e.g. the
directory is read-only for the container user), the reporter throws an error with path, uid and reason (jest
exits with `1`). Then set `MONITOR_RESULT_FILE` to a writable path, e.g.
`/tmp/tine-e2e-monitor-external-websites/result.json`.

`server.mjs` (one run at a time, `409` while busy, run stopped after `MONITOR_SERVER_RUN_TIMEOUT`):
- `GET /health` -> `{"status": "ok", "busy": <bool>}`
- `POST /run` -> `{"ok", "exitCode", "durationMs", "payload": <result.json or null>, "error": <string or null>,
  "output": <jest output tail>}`. `result.json` is emptied before each run, so a run without a result can't
  report a stale one; `error` then says why there is no payload. If `result.json` is not writable, the tests
  are not started: `500` with `error`.

Timeout: SIGTERM to all processes of the run, including the browser (puppeteer starts it in a process group
of its own; found via `ps`), SIGKILL 10 s later; `error` says the run was stopped. The same happens to a
running run when the server gets SIGTERM / SIGINT (Ctrl+C). The HTTP timeout of the caller must be larger
than `MONITOR_SERVER_RUN_TIMEOUT` + 15 s.

`Tinebase.monitoringCheckExternal` reports `error` as `EXTERNAL MONITORING CRIT: monitor error`. Its HTTP
timeout is the tine config `externalMonitoring` -> `requestTimeout` (default `180` s).
