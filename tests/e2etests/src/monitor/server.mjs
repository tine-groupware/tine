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
 *     "payload": { ...contents of src/monitor/result.json... },
 *     "output": "...tail of the jest stdout/stderr..."
 *   }
 *
 * "payload" is null when the run did not produce a result.json
 * (crash before the reporter ran, or timeout kill).
 *
 * Endpoints:
 *   GET  /health -> 200 {status, busy}
 *   POST /run    -> runs `npm run test:monitor`, single run at a time
 *                   (409 while a run is in progress)
 *
 * A run is killed after MONITOR_SERVER_RUN_TIMEOUT (default 3 minutes).
 * Note: the client's HTTP timeout must be larger than that.
 */

import http from 'node:http';
import {spawn} from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const E2E_DIR = path.resolve(__dirname, '../..');
const RESULT_JSON = path.join(__dirname, 'result.json');

import dotenv from 'dotenv';
// Precedence: real env vars (e.g. k8s) > .env.monitor > .env (dotenv never overrides existing vars)
dotenv.config({path: path.join(E2E_DIR, '.env.monitor')});
dotenv.config({path: path.join(E2E_DIR, '.env')});

const PORT = Number(process.env.MONITOR_SERVER_PORT || 3000);
const RUN_TIMEOUT_MS = Number(process.env.MONITOR_SERVER_RUN_TIMEOUT || 3 * 60 * 1000);
const MAX_OUTPUT_CHARS = 20000;

let activeChild = null;

function log(...args) {
    console.log(new Date().toISOString(), ...args);
}

/**
 * Runs `npm run test:monitor` in the e2etests directory.
 * Resolves with {exitCode, output, durationMs}; never rejects.
 */
function runMonitorTests() {
    return new Promise((resolve) => {
        const startedAt = Date.now();
        log('starting monitor tests in', E2E_DIR);

        // Drop a stale result so a crashed run cannot report a previous result.
        fs.unlink(RESULT_JSON, () => {});

        const child = spawn('npm', ['run', 'test:monitor'], {
            cwd: E2E_DIR,
            env: process.env,
            stdio: ['ignore', 'pipe', 'pipe'],
        });
        activeChild = child;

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

        const timer = setTimeout(() => {
            log('run exceeded timeout, killing child process');
            child.kill('SIGKILL');
        }, RUN_TIMEOUT_MS);

        let done = false;
        const finish = (exitCode) => {
            if (done) {
                return;
            }
            done = true;
            clearTimeout(timer);
            activeChild = null;
            const durationMs = Date.now() - startedAt;
            log(`monitor tests finished with exit code ${exitCode} after ${durationMs}ms`);
            resolve({exitCode, output: output.slice(-MAX_OUTPUT_CHARS), durationMs});
        };

        child.on('error', (err) => {
            log('failed to spawn test process:', err.message);
            finish(-1);
        });
        child.on('close', (code) => finish(code === null ? -1 : code));
    });
}

function readResultJson() {
    try {
        return JSON.parse(fs.readFileSync(RESULT_JSON, 'utf8'));
    } catch {
        return null;
    }
}

const server = http.createServer((req, res) => {
    const send = (status, body) => {
        res.writeHead(status, {'Content-Type': 'application/json'});
        res.end(JSON.stringify(body, null, 2));
    };

    if (req.method === 'GET' && req.url === '/health') {
        send(200, {status: 'ok', busy: activeChild !== null});
        return;
    }

    if (req.method === 'POST' && req.url === '/run') {
        if (activeChild !== null) {
            send(409, {error: 'a monitor test run is already in progress'});
            return;
        }
        runMonitorTests().then((result) => {
            send(200, {
                ok: result.exitCode === 0,
                exitCode: result.exitCode,
                durationMs: result.durationMs,
                payload: readResultJson(),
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
});

process.on('SIGTERM', () => {
    log('SIGTERM received, shutting down');
    if (activeChild) {
        activeChild.kill('SIGTERM');
    }
    server.close(() => process.exit(0));
});