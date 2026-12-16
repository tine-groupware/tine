/**
 * shards of the e2e tests: in the CI, js-e2e-tests-source runs in parallel jobs, each with its own tine, and
 * JS_E2E_TEST_SHARD=<index>/<count> runs only the test files of shard <index> of <count>.
 *
 * jest 26 has no --shard (since jest 28), so this sequencer selects the test files of the shard: jest runs the test
 * files that sort() returns. They are distributed by their expected duration, longest first, each to the shard with the
 * least expected duration so far, so that the shards end at about the same time. The order within the shard is the
 * default of jest. Without JS_E2E_TEST_SHARD all test files run, in the default order of jest.
 *
 * expected duration: the seconds of the test file in durations.json (a former run, see scripts/updateDurations.cjs),
 * for a test file not in it its size, scaled to seconds by the test files in durations.json
 */
const Sequencer = require('@jest/test-sequencer').default;
const fs = require('fs');
const path = require('path');

const DURATIONS_FILE = path.join(__dirname, 'durations.json');

const fileSize = (file) => {
    try {
        return fs.statSync(file).size;
    } catch (e) {
        return 0;
    }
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

// e.g. "1/2" => {index: 1, count: 2}, null without (valid) shard
const parseShard = (shard) => {
    const match = /^(\d+)\/(\d+)$/.exec(shard || '');
    if (!match) {
        return null;
    }
    const [index, count] = [Number(match[1]), Number(match[2])];
    return index >= 1 && index <= count ? {index, count} : null;
};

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
                bytes += fileSize(test.path);
            } else {
                withoutDuration.push(test);
            }
        });
        const secondsPerByte = seconds > 0 && bytes > 0 ? seconds / bytes : 1;
        withoutDuration.forEach((test) => {
            expected.set(test.path, fileSize(test.path) * secondsPerByte);
        });
        return expected;
    }

    shardTests(tests, {index, count}) {
        const expected = this.expectedDurations(tests);
        const shards = Array.from({length: count}, () => ({seconds: 0, tests: []}));
        // longest first, the same order in every shard (independent of the order jest found the test files in)
        [...tests].sort((testA, testB) => expected.get(testB.path) - expected.get(testA.path)
            || (durationsKey(testA) < durationsKey(testB) ? -1 : 1)
        ).forEach((test) => {
            // the first of the shards with the least expected duration so far
            const shard = shards.reduce((least, current) => current.seconds < least.seconds ? current : least);
            shard.seconds += expected.get(test.path);
            shard.tests.push(test);
        });
        const shard = shards[index - 1];
        console.log(`shard ${index}/${count}: ${shard.tests.length} of ${tests.length} test files, `
            + `expected ${Math.round(shard.seconds)} s of ${Math.round(shards.reduce((sum, s) => sum + s.seconds, 0))} s`);
        return shard.tests;
    }

    sort(tests) {
        const shard = parseShard(process.env.JS_E2E_TEST_SHARD);
        return super.sort(shard ? this.shardTests(tests, shard) : tests);
    }
}

module.exports = E2eTestSequencer;
