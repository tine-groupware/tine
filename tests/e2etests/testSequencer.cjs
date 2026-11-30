/**
 * order of the test files: like the default sequencer of jest (failed in the last run first, then by the duration of
 * the last run), without timing information (e.g. in the CI) by the size of the test file *and its local modules*
 *
 * The default uses the size of the test file only: a test file that only runs the cases of a module next to it (e.g.
 * purchaseInvoiceSupplier*.test.js with purchaseInvoiceSupplier.helpers.js) is tiny and would run last - the long
 * test files should start first, so that the workers are not idle at the end of the run.
 */
const Sequencer = require('@jest/test-sequencer').default;
const fs = require('fs');
const path = require('path');

// imports of modules in the directory of the test file (or below), not of the library (../../lib)
const LOCAL_IMPORT = /\bfrom\s+['"](\.\/[^'"]+)['"]/g;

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

class E2eTestSequencer extends Sequencer {
    sort(tests) {
        const sizes = {};
        const size = ({path: file}) => sizes[file] ?? (sizes[file] = sizeWithLocalImports(file));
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
            return size(testA) < size(testB) ? 1 : -1;
        });
    }
}

module.exports = E2eTestSequencer;
