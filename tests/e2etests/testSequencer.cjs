/**
 * order of the test files: like the default sequencer of jest (failed in the last run first, then by the duration of
 * the last run), without timing information (e.g. in the CI) by the expected duration (see below)
 *
 * The default uses the size of the test file only: a test file that only runs the cases of a module next to it (e.g.
 * purchaseInvoiceSupplier*.test.js with purchaseInvoiceSupplier.helpers.js) is tiny and would run last - the long
 * test files should start first, so that the workers are not idle at the end of the run.
 *
 * shards (jest --shard=<index>/<count>, in the CI parallel jobs, each with its own tine): the test files are
 * distributed by their expected duration, longest first, each to the shard with the least expected duration so far,
 * so that the shards end at about the same time. The default of jest distributes them by a hash of their path, by
 * number only.
 *
 * expected duration: the seconds of the test file in durations.json (a former run, see scripts/updateDurations.cjs),
 * for a test file not in it the size of the test file *and its local modules*, scaled to seconds by the test files
 * in durations.json (the size alone is a bad estimate: 1.5 - 19 ms per byte)
 */
const Sequencer = require('@jest/test-sequencer').default;
const fs = require('fs');
const path = require('path');

// imports of modules in the directory of the test file (or below), not of the library (../../lib)
const LOCAL_IMPORT = /\bfrom\s+['"](\.\/[^'"]+)['"]/g;

const DURATIONS_FILE = path.join(__dirname, 'durations.json');

const fileSize = (file) => {
    try {
        return fs.statSync(file).size;
    } catch (e) {
        return 0;
    }
};

const sizeWithLocalImports = (file) => {
    let size = fileSize(file);
    let source = '';
    try {
        source = fs.readFileSync(file, 'utf8');
    } catch (e) {
        return size;
    }
    for (const [, module] of source.matchAll(LOCAL_IMPORT)) {
        size += fileSize(path.resolve(path.dirname(file), module));
    }
    return size;
};

const readDurations = () => {
    try {
        return JSON.parse(fs.readFileSync(DURATIONS_FILE, 'utf8'));
    } catch (e) {
        return {};
    }
};

// key of a test file in durations.json: its path relative to the root dir, e.g. src/test/Sales/spinner.test.js
const durationsKey = (test) => path.relative(test.context.config.rootDir, test.path).split(path.sep).join('/');

// longest first, the same order in every shard (independent of the order jest found the test files in)
const byExpectedDuration = (expected) => (testA, testB) =>
    expected.get(testB.path) - expected.get(testA.path) || (durationsKey(testA) < durationsKey(testB) ? -1 : 1);

class E2eTestSequencer extends Sequencer {
    /**
     * @return {Map<string, number>} expected duration (seconds) by the path of the test file
     */
    expectedDurations(tests) {
        const durations = readDurations();
        const expected = new Map();
        const withoutDuration = [];
        let seconds = 0;
        let bytes = 0;
        tests.forEach((test) => {
            const duration = durations[durationsKey(test)];
            if (typeof duration === 'number') {
                expected.set(test.path, duration);
                seconds += duration;
                bytes += sizeWithLocalImports(test.path);
            } else {
                withoutDuration.push(test);
            }
        });
        const secondsPerByte = seconds > 0 && bytes > 0 ? seconds / bytes : 1;
        withoutDuration.forEach((test) => {
            expected.set(test.path, sizeWithLocalImports(test.path) * secondsPerByte);
        });
        return expected;
    }

    shard(tests, {shardIndex, shardCount}) {
        const expected = this.expectedDurations(tests);
        const shards = Array.from({length: shardCount}, () => ({seconds: 0, tests: []}));
        [...tests].sort(byExpectedDuration(expected)).forEach((test) => {
            // the first of the shards with the least expected duration so far
            const shard = shards.reduce((least, current) => current.seconds < least.seconds ? current : least);
            shard.seconds += expected.get(test.path);
            shard.tests.push(test);
        });
        const shard = shards[shardIndex - 1];
        console.log(`shard ${shardIndex}/${shardCount}: ${shard.tests.length} of ${tests.length} test files, `
            + `expected ${Math.round(shard.seconds)} s of ${Math.round(shards.reduce((sum, s) => sum + s.seconds, 0))} s`);
        return shard.tests;
    }

    sort(tests) {
        const expected = this.expectedDurations(tests);
        tests.forEach((test) => {
            test.duration = this.time(test);
        });
        return tests.sort((testA, testB) => {
            const failedA = this.hasFailed(testA);
            const failedB = this.hasFailed(testB);
            const hasTimeA = testA.duration != null;
            if (failedA !== failedB) {
                return failedA ? -1 : 1;
            } else if (hasTimeA !== (testB.duration != null)) {
                // if only one of two tests has timing information, run it last
                return hasTimeA ? 1 : -1;
            } else if (testA.duration != null && testB.duration != null) {
                return testA.duration < testB.duration ? 1 : -1;
            }
            return byExpectedDuration(expected)(testA, testB);
        });
    }
}

module.exports = E2eTestSequencer;
