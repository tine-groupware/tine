import pageErrors from './src/lib/pageErrors.js';
import dotenv from 'dotenv';
dotenv.config();
import {red} from 'colorette';

// Let Puppeteer's pageerror handler keep more in-page stack frames (default: 10).
Error.stackTraceLimit = 50;

let startCount = 0;
let testFailed = false;

const envThrowFlag = String(process.env.TEST_THROW_ON_PAGE_ERROR || '').trim().toLowerCase();
const throwOnPageError = ['1', 'true', 'yes', 'on'].includes(envThrowFlag);

const wrapTestFn = (fn) => async function wrapped(...args) {
    try { await fn.apply(this, args); }
    catch (err) { testFailed = true; throw err; }
};
const wrapTest = (testFn) => {
    const wrapped = (...args) => {
        // The test body is the first function argument, wherever it sits:
        // test(fn) | test(name, fn) | test(name, fn, timeout).
        for (let i = 0; i < args.length; i++) {
            if (typeof args[i] === 'function') {
                args[i] = wrapTestFn(args[i]);
                break;
            }
        }
        return testFn.apply(this, args);
    };
    // Keep jest's test.skip / test.only / test.todo / test.concurrent as-is:
    // skipped/todo tests never run a body, and test.only is a local debugging aid.
    for (const k of Object.getOwnPropertyNames(testFn)) {
        if (k === 'length' || k === 'name' || k === 'prototype') continue;
        wrapped[k] = testFn[k];
    }
    return wrapped;
};
global.test = wrapTest(global.test);
if (global.it) global.it = wrapTest(global.it);

// A blocked page (e.g. by a native dialog or a busy main thread) doesn't answer: its screenshot would hang until the
// protocol timeout and let the hook run into its timeout - after the failed test and every following one.
const SCREENSHOT_TIMEOUT = 10000;
const screenshotWithTimeout = async (page, path, url) => {
    let timer = null;
    try {
        await Promise.race([
            page.screenshot({path}),
            new Promise((resolve, reject) => {
                timer = setTimeout(() => reject(new Error(`no answer within ${SCREENSHOT_TIMEOUT}ms`)), SCREENSHOT_TIMEOUT);
            }),
        ]);
    } catch (err) {
        console.warn(`failure screenshot of ${url} skipped: ${err.message}`);
    } finally {
        clearTimeout(timer);
    }
};

global.beforeEach(async () => { startCount = pageErrors.count(); testFailed = false; });

global.afterEach(async () => {
    if (global.browser && testFailed) {
        const name = (expect.getState().currentTestName || 'test').replace(/[^a-z0-9]+/gi, '_');
        const pages = await global.browser.pages();
        for (let i = 0; i < pages.length; i++) {
            // skip empty tabs only (with TEST_BROWSER_URL the main page is often pages[0]): a launched browser has
            // about:blank, a running Chrome has its new tab page (chrome://new-tab-page/)
            const url = pages[i].url();
            if (!url || /^(about|chrome|chrome-search):/.test(url)) {
                continue;
            }
            await screenshotWithTimeout(pages[i], 'screenshots/Error/' + name + i + '.png', url);
        }
    }
    if (throwOnPageError && pageErrors.count() > startCount) {
        throw new Error('Uncaught page error(s) during this test:\n' + pageErrors.format());
    }
});

global.afterAll(async () => {
    if (pageErrors.count() > 0) {
        const message = '\n\n' +
            '========== PAGE ERROR SUMMARY ============\n\n' +
            'Uncaught page error(s) in this file' +
            (throwOnPageError ? ' (tests after the first were aborted)' : '') + ':\n' +
            pageErrors.format() + '\n\n' +
            '==========================================\n\n';
        console.log(red(message));
    }
});