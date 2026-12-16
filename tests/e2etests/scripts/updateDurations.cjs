#!/usr/bin/env node
/**
 * updates durations.json (seconds per test file, testSequencer.cjs distributes the test files to the shards by them)
 * from the results of jest runs (npm test -- --json --outputFile=<file>; the CI job js-e2e-tests-source keeps them as
 * artifact tests/e2etests/e2e-results.json of every shard):
 *
 *   node scripts/updateDurations.cjs <results of shard 1> <results of shard 2> ...
 *
 * The test files of the results replace their entries, the others stay (e.g. after a run of some test files only).
 * The durations of a run with the worker count of the CI are best (the test files are slower if more run at once).
 */
const fs = require('fs');
const path = require('path');

const DURATIONS_FILE = path.join(__dirname, '..', 'durations.json');

// the key of testSequencer.cjs (path relative to tests/e2etests) from the absolute path of the run
const durationsKey = (file) => {
    const vendor = file.match(/\/(tine20\/vendor\/.*)$/);
    if (vendor) {
        return `../../${vendor[1]}`;
    }
    const own = file.match(/\/tests\/e2etests\/(.*)$/);
    return own ? own[1] : null;
};

const resultFiles = process.argv.slice(2);
if (resultFiles.length === 0) {
    console.error('usage: node scripts/updateDurations.cjs <jest results json> ...');
    process.exit(1);
}

let durations = {};
try {
    durations = JSON.parse(fs.readFileSync(DURATIONS_FILE, 'utf8'));
} catch (e) {
    // no durations yet
}

let updated = 0;
for (const resultFile of resultFiles) {
    const {testResults} = JSON.parse(fs.readFileSync(resultFile, 'utf8'));
    for (const {name, startTime, endTime} of testResults) {
        const key = durationsKey(name);
        if (key && startTime && endTime) {
            durations[key] = Math.round((endTime - startTime) / 100) / 10;
            updated++;
        }
    }
}

const sorted = Object.fromEntries(Object.keys(durations).sort().map((key) => [key, durations[key]]));
fs.writeFileSync(DURATIONS_FILE, JSON.stringify(sorted, null, 4) + '\n');
console.log(`${updated} test files updated, ${Object.keys(sorted).length} in ${DURATIONS_FILE}`);
