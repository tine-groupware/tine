/**
 * result.json of the monitor tests: written by jest.reporter.monitor.mjs, read by server.mjs.
 *
 * Default location: src/monitor/result.json. MONITOR_RESULT_FILE overrides it (relative paths are
 * resolved against tests/e2etests), e.g. with a path on a writable volume when the e2etests
 * directory is read-only for the container user.
 *
 * Every problem with the file ends in an Error whose message names the path, the uid of the
 * process and the reason, so it shows up in the jest output and the server response.
 */

import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const MONITOR_DIR = path.dirname(fileURLToPath(import.meta.url));
const E2E_DIR = path.resolve(MONITOR_DIR, '../..');

/**
 * Returns the path of the result file. Read lazily: the callers load the env files (dotenv)
 * after their imports are evaluated.
 *
 * @returns {string} Absolute path of the result file.
 */
export function getResultFilePath() {
    const configured = process.env.MONITOR_RESULT_FILE;
    return configured ? path.resolve(E2E_DIR, configured) : path.join(MONITOR_DIR, 'result.json');
}

/**
 * Builds the error for a failed operation on the result file.
 *
 * @param {string} file - Path of the result file.
 * @param {string} problem - What failed, e.g. "cannot be created".
 * @param {Error} [cause] - The original error (its code is added to the message).
 * @returns {Error}
 */
export function resultFileError(file, problem, cause) {
    const uid = typeof process.getuid === 'function' ? ` (uid ${process.getuid()})` : '';
    const reason = cause ? `: ${cause.code || cause.message}` : '';
    return new Error(`Monitor result file ${file} ${problem}${uid}${reason}`
        + ' - make it writable or set MONITOR_RESULT_FILE to a writable path', {cause});
}

/**
 * Makes sure the result file exists and can be read and written by this process: creates it
 * (and its directory) if missing, re-creates it if it exists without these permissions.
 *
 * @param {string} file - Path of the result file.
 * @throws {Error} If the file cannot be made accessible.
 */
export function ensureResultFile(file) {
    if (fs.existsSync(file)) {
        try {
            fs.accessSync(file, fs.constants.R_OK | fs.constants.W_OK);
            return;
        } catch {
            try {
                fs.rmSync(file);
            } catch (err) {
                throw resultFileError(file, 'is not readable and writable and cannot be re-created', err);
            }
        }
    }
    try {
        fs.mkdirSync(path.dirname(file), {recursive: true});
        fs.writeFileSync(file, '', {flag: 'wx'});
    } catch (err) {
        throw resultFileError(file, 'cannot be created', err);
    }
}

/**
 * Writes the result file after making sure it is accessible.
 *
 * @param {string} file - Path of the result file.
 * @param {string} content - New content of the file.
 * @throws {Error} If the file cannot be made accessible or written.
 */
export function writeResultFile(file, content) {
    ensureResultFile(file);
    try {
        fs.writeFileSync(file, content);
    } catch (err) {
        throw resultFileError(file, 'cannot be written', err);
    }
}
