import fs from 'fs';
import path from 'path';
import {fileURLToPath} from 'url';
import dotenv from 'dotenv';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
// Precedence: real env vars (e.g. k8s) > .env.monitor > .env (dotenv never overrides existing vars)
dotenv.config({path: path.resolve(__dirname, '.env.monitor')});
dotenv.config({path: path.resolve(__dirname, '.env')});

/**
 * Extracts the error message from the failure messages of a failed test.
 * Jest provides the raw error stack as a multi-line string; the first line
 * contains the message prefixed with the error name, e.g.
 * "Error: Error: Bookmark Link Not Found | Bookmark: X". The "Error: " prefix
 * is stripped to keep the original message.
 *
 * @param {string[]} failureMessages - Failure messages of a failed test.
 * @returns {string} The error message of the first failure message, or '' if none.
 */
function extractErrorMessage(failureMessages) {
    if (!failureMessages || failureMessages.length === 0) {
        return '';
    }
    for (const line of failureMessages[0].split('\n')) {
        const trimmed = line.trim();
        if (trimmed === '') {
            continue;
        }
        const message = trimmed.replace(/^Error: /, '');
        return message !== '' ? message : trimmed;
    }
    return '';
}

export default class MonitorResultReporter {
    onRunComplete(contexts, results) {
        const ok = results.numTotalTests > 0
            && results.numFailedTests === 0
            && results.numFailedTestSuites === 0;
        const failedTests = [];
        const errorMessages = [];

        results.testResults.forEach(outerTest => {
            outerTest.testResults.forEach((innerTest) => {
                if (innerTest.status === 'failed') {
                    failedTests.push(innerTest.title);
                    const message = extractErrorMessage(innerTest.failureMessages);
                    if (message) {
                        errorMessages.push(message);
                    }
                }
            });
            if (outerTest.testExecError) {
                errorMessages.push(outerTest.testExecError.message);
            }
        });

        const payload = {
            name: process.env.MONITOR_TESTS_NAME || 'E2E Monitoring Tests',
            status: ok ? 'OK' : 'NOT OK',
            failedTests: failedTests.join(', '),
            errorMessages: errorMessages.join(', '),
            timestamp: new Date().toISOString().replace(/\.\d{3}Z$/, 'Z'),
        };
        const outPath = path.resolve(__dirname, 'src', 'monitor', 'result.json');
        fs.writeFileSync(outPath, JSON.stringify(payload, null, 2) + '\n');
    }
}