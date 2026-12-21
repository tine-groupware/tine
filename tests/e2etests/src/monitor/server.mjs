/**
 * Monitor trigger server.
 *
 * Runs as the main process of the "monitor" container (see tine-dev
 * compose/monitor.yml). The web container's CLI method
 * Tinebase.monitoringCheckExternal triggers the E2E monitoring tests via:
 *
 *   curl -s -X POST http://monitor:3000/run
 *
 * The response (JSON) is:
 *   {
 *     "ok": true,
 *     "exitCode": 0,
 *     "durationMs": 42000,
 *     "payload": { ...contents of result.json... },
 *     "error": null,
 *     "output": "...tail of the jest stdout/stderr..."
 *   }
 *
 * result.json: src/monitor/result.json or MONITOR_RESULT_FILE (see result-file.mjs).
 * "payload" is null when the run did not produce a result.json (crash before
 * the reporter ran, timeout kill, file not writable); "error" then says why.
 *
 * Endpoints:
 *   GET  /health -> 200 {status, busy}
 *   POST /run    -> runs `npm run test:monitor`, single run at a time
 *                   (409 while a run is in progress, 500 with "error" and
 *                   without a run if result.json is not writable)
 *
 * A run is stopped after MONITOR_SERVER_RUN_TIMEOUT (default 150 s):
 * SIGTERM to all its processes incl. the browser (found via ps), SIGKILL
 * 10 s later; "error" says so.
 * Note: the client's HTTP timeout must be larger than that (+ 15 s).
 */

import http from 'node:http';
import {execFileSync, spawn} from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {ensureResultFile, getResultFilePath, writeResultFile} from './result-file.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const E2E_DIR = path.resolve(__dirname, '../..');

import dotenv from 'dotenv';
// Precedence: real env vars (e.g. k8s) > .env.monitor > .env (dotenv never overrides existing vars)
dotenv.config({path: path.join(E2E_DIR, '.env.monitor')});
dotenv.config({path: path.join(E2E_DIR, '.env')});

const RESULT_JSON = getResultFilePath();

const PORT = Number(process.env.MONITOR_SERVER_PORT || 3000);
const RUN_TIMEOUT_MS = Number(process.env.MONITOR_SERVER_RUN_TIMEOUT || 150 * 1000);
const MAX_OUTPUT_CHARS = 20000;
// After the timeout: time between SIGTERM and SIGKILL, then time for the output pipes to close.
const KILL_GRACE_MS = 10000;
const CLOSE_WAIT_MS = 5000;

// {stop()} while a run is in progress.
let activeRun = null;

function log(...args) {
    console.log(new Date().toISOString(), ...args);
}

/**
 * Returns the process groups of a run: its own (npm, jest and its workers - the child is
 * detached) and those of its descendants, e.g. the browser, which puppeteer starts in a group
 * of its own. The browser does not end with jest: puppeteer's signal handlers don't work in
 * the jest test environment. Uses ps (Linux, macOS); without ps only the own group is found.
 *
 * @param {import('node:child_process').ChildProcess} child - The npm process of the run.
 * @returns {number[]} Process group ids.
 */
function getRunProcessGroups(child) {
    if (!child.pid) {
        return [];
    }
    const groups = new Set([child.pid]);
    let processes;
    try {
        processes = execFileSync('ps', ['-A', '-o', 'pid=,ppid=,pgid='], {encoding: 'utf8'})
            .trim().split('\n').map((line) => line.trim().split(/\s+/).map(Number));
    } catch (err) {
        log('WARNING: cannot list processes, the browser of the run may keep running:', err.message);
        return [...groups];
    }
    const pids = new Set([child.pid]);
    let found = true;
    while (found) {
        found = false;
        for (const [pid, ppid, pgid] of processes) {
            if (pids.has(ppid) && !pids.has(pid)) {
                pids.add(pid);
                groups.add(pgid);
                found = true;
            }
        }
    }
    // Never signal init (-1 would even mean all processes) or the server's own group.
    return [...groups].filter((pgid) => Number.isInteger(pgid) && pgid > 1 && pgid !== process.pid);
}

/**
 * @param {number[]} groups - Process group ids.
 * @param {string} signal - E.g. 'SIGTERM'.
 */
function signalProcessGroups(groups, signal) {
    for (const pgid of groups) {
        try {
            process.kill(-pgid, signal);
        } catch (err) {
            // ESRCH: the group is already gone.
            if (err.code !== 'ESRCH') {
                log(`failed to send ${signal} to process group ${pgid}:`, err.message);
            }
        }
    }
}

/**
 * Runs `npm run test:monitor` in the e2etests directory.
 * Resolves with {exitCode, output, durationMs, timedOut}; never rejects.
 */
function runMonitorTests() {
    return new Promise((resolve) => {
        const startedAt = Date.now();
        log('starting monitor tests in', E2E_DIR);

        const child = spawn('npm', ['run', 'test:monitor'], {
            cwd: E2E_DIR,
            env: process.env,
            stdio: ['ignore', 'pipe', 'pipe'],
            // Own process group, so the timeout stops jest and its workers too, not only npm.
            detached: true,
        });

        // Process groups of a run that is being stopped. Collected before the first signal:
        // once jest is gone, its browser can't be found anymore.
        let stopGroups = null;
        const stop = () => {
            if (stopGroups === null) {
                stopGroups = getRunProcessGroups(child);
                log('stopping the test processes, process groups:', stopGroups.join(', '));
            }
            signalProcessGroups(stopGroups, 'SIGTERM');
        };
        activeRun = {stop};

        let output = '';
        const append = (chunk) => {
            output += chunk.toString();
            // Keep only the tail so memory stays bounded for long runs.
            if (output.length > MAX_OUTPUT_CHARS * 2) {
                output = output.slice(-MAX_OUTPUT_CHARS);
            }
        };
        child.stdout.on('data', append);
        child.stderr.on('data', append);

        // The last step answers even if a process that was not found (no ps) still holds the
        // output pipes, so "close" would not come.
        let timedOut = false;
        const timers = [
            setTimeout(() => {
                timedOut = true;
                log(`run exceeded timeout of ${RUN_TIMEOUT_MS}ms`);
                stop();
            }, RUN_TIMEOUT_MS),
            setTimeout(() => {
                log('test processes still running, sending SIGKILL');
                signalProcessGroups(stopGroups, 'SIGKILL');
            }, RUN_TIMEOUT_MS + KILL_GRACE_MS),
            setTimeout(() => {
                log('output of the test processes still open after SIGKILL, finishing anyway');
                finish(-1);
            }, RUN_TIMEOUT_MS + KILL_GRACE_MS + CLOSE_WAIT_MS),
        ];

        let done = false;
        const finish = (exitCode) => {
            if (done) {
                return;
            }
            done = true;
            timers.forEach(clearTimeout);
            if (stopGroups !== null) {
                // Whatever is left of a stopped run, e.g. a browser that ignored SIGTERM.
                signalProcessGroups(stopGroups, 'SIGKILL');
            }
            activeRun = null;
            const durationMs = Date.now() - startedAt;
            log(`monitor tests finished with exit code ${exitCode} after ${durationMs}ms`);
            resolve({exitCode, output: output.slice(-MAX_OUTPUT_CHARS), durationMs, timedOut});
        };

        child.on('error', (err) => {
            log('failed to spawn test process:', err.message);
            finish(-1);
        });
        child.on('close', (code) => finish(code === null ? -1 : code));
    });
}

/**
 * Empties result.json (creates it if missing), so a run that ends without a
 * result cannot report the result of a previous run.
 *
 * @returns {string|null} Error message, or null if the file is ready.
 */
function prepareResultJson() {
    try {
        writeResultFile(RESULT_JSON, '');
        return null;
    } catch (err) {
        return err.message;
    }
}

/**
 * Reads the result of the last run.
 *
 * @returns {{payload: object|null, error: string|null}}
 */
function readResultJson() {
    let content;
    try {
        content = fs.readFileSync(RESULT_JSON, 'utf8');
    } catch (err) {
        return {payload: null, error: `Monitor result file ${RESULT_JSON} cannot be read: ${err.code || err.message}`};
    }
    if (content.trim() === '') {
        return {
            payload: null,
            error: `Monitor result file ${RESULT_JSON} is empty - the run ended without a result`
                + ' (crash, timeout or write error, see output)',
        };
    }
    try {
        return {payload: JSON.parse(content), error: null};
    } catch (err) {
        return {payload: null, error: `Monitor result file ${RESULT_JSON} is not valid JSON: ${err.message}`};
    }
}

const server = http.createServer((req, res) => {
    const send = (status, body) => {
        res.writeHead(status, {'Content-Type': 'application/json'});
        res.end(JSON.stringify(body, null, 2));
    };

    if (req.method === 'GET' && req.url === '/health') {
        send(200, {status: 'ok', busy: activeRun !== null});
        return;
    }

    if (req.method === 'POST' && req.url === '/run') {
        if (activeRun !== null) {
            send(409, {error: 'a monitor test run is already in progress'});
            return;
        }
        // Without a writable result.json the run could not report its result.
        const prepareError = prepareResultJson();
        if (prepareError !== null) {
            log('not starting monitor tests:', prepareError);
            send(500, {ok: false, exitCode: null, durationMs: 0, payload: null, error: prepareError, output: ''});
            return;
        }
        runMonitorTests().then((result) => {
            const resultJson = readResultJson();
            // A stopped run may still have written a (partial) result: keep it as payload.
            const error = result.timedOut
                ? `Monitor run exceeded MONITOR_SERVER_RUN_TIMEOUT (${RUN_TIMEOUT_MS} ms) and was stopped`
                : resultJson.error;
            const payload = resultJson.payload;
            if (error !== null) {
                log(error);
            }
            send(200, {
                ok: result.exitCode === 0 && error === null,
                exitCode: result.exitCode,
                durationMs: result.durationMs,
                payload,
                error,
                output: result.output,
            });
        });
        return;
    }

    send(404, {error: 'not found'});
});

server.listen(PORT, () => {
    log(`monitor trigger server listening on port ${PORT}`);
    if (!fs.existsSync(path.join(E2E_DIR, 'node_modules'))) {
        log('WARNING: node_modules not found in', E2E_DIR, '- is the tests volume mounted?');
    }
    try {
        ensureResultFile(RESULT_JSON);
        log('result file:', RESULT_JSON);
    } catch (err) {
        log('WARNING:', err.message);
    }
});

// SIGINT too: the test processes run in their own process group, so Ctrl+C in a terminal
// does not reach them.
for (const signal of ['SIGTERM', 'SIGINT']) {
    process.on(signal, () => {
        log(`${signal} received, shutting down`);
        activeRun?.stop();
        server.close(() => process.exit(0));
    });
}