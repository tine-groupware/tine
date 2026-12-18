import pageErrors from './pageErrors.js';
import puppeteer, {DEFAULT_INTERCEPT_RESOLUTION_PRIORITY} from 'puppeteer';
import fs from 'fs';
import { expect as expectPuppeteer } from 'expect-puppeteer';
import dotenv from 'dotenv';
import path from 'path';
import { mkdirp } from 'mkdirp';
dotenv.config();

import simpleConsole from 'console';
import {blue, cyan, green, magenta, red, yellow} from 'colorette';
const colors = {
    LOG: text => text,
    ERR: red,
    WAR: yellow,
    INF: cyan
};
const modes = ['light', 'dark'];
const priorities = {
    EME: 0,  // Emergency: system is unusable
    ALE: 1,  // Alert: action must be taken immediately
    CRI: 2,  // Critical: critical conditions
    ERR: 3,  // Error: error conditions
    WAR: 4,  // Warning: warning conditions
    NOT: 5,  // Notice: normal but significant condition
    INF: 6,  // Informational: informational messages
    LOG: 7,  // Debug: debug messages
    DEB: 7,  // Debug: debug messages
    DBG: 7,  // Debug: debug messages
    TRA: 8   // Debug: debug messages
};
const defaultTypingDelay = 50;
const proxiedPages = new WeakSet();
// Firefox: pending requests per page, see waitForNetworkIdle()
const pendingRequests = new WeakMap();
// all browsers: requests without response per page {request: start time} and number of requests, for the error message
// of waitForNetworkIdle()
const requestsInFlight = new WeakMap();
const requestCounts = new WeakMap();
// Chrome: requests per page that a new document of the page cut off, see proxyConsole()
const cutOffRequests = new WeakMap();
// all browsers: start time per request, also after its end - the log of a failed request tells how long it ran
const requestStarts = new WeakMap();
// a request running longer hangs: it is logged with the others running (see proxyConsole)
const HUNG_REQUEST_MS = 30000;
// the pages of the browser of this test file with request tracking, and the hung requests logged already
const watchedPages = new Set();
const reportedHungRequests = new WeakSet();
// static files: Firefox (WebDriver BiDi) reports no end for some of them (e.g. images from its cache)
const STATIC_FILE_REGEXP = /\.(svg|png|jpe?g|gif|webp|ico|css|woff2?|ttf|eot)(\?|#|$)/i;
// the version check of tine loads a script from this server on every load of the main window, see blockVersionCheck()
const VERSION_CHECK_HOST = 'versioncheck.tine20.net';
const versionCheckBlockedPages = new WeakSet();
const isVersionCheckRequest = request => URL.parse(request.url())?.hostname === VERSION_CHECK_HOST;

// TODO: Verify that all waitFor.. and clickOn... functions display proper and useful error messages.
// TODO: Add regression tests for the above functions.

/**
 * Helpers for the tests - spread into the lib object of browser.js (`lib.<helper>`).
 *
 * A new helper goes here if tests call it (and gets a row in the tables of README.md "Core Library"), otherwise
 * into `internal` below.
 *
 * Call other helpers via `helpers.<name>` / `internal.<name>`, never `this.<name>`: when a test calls a helper,
 * `this` is `lib`, which has no internal helpers - such a call fails only when that code path runs.
 */
const helpers = {
    /**
     * Wait until a button-like element with given visible text is actionable/clickable.
     *
     * @param {puppeteer.Page} page - Page or frame context
     * @param {string} text - Visible button text to match
     * @param {number} [timeout=TEST_TIMEOUT_ACTIONABLE] - Timeout in ms
     * @param {string} [labelSelector='.x-btn-text'] - Selector to find the text element (optional)
     * @returns {Promise<void>}
     */
    waitForActionableButton: async function (page, text, timeout = helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), labelSelector = '.x-btn-text') {
        helpers.assertNotAborted('waitForActionableButton');

        // Runs in page context: uses window.getComputedStyle and DOM checks
        try {
            await page.waitForFunction(
                (labelSelectorInner, textInner) => {
                    const nodes = Array.from(document.querySelectorAll(labelSelectorInner || '.x-btn-text'));
                    const el = nodes.find(e => e.textContent && e.textContent.trim() === textInner);
                    if (!el) return false;
                    const btn = el.closest('button') || el.parentElement;
                    if (!btn) return false;
                    const style = window.getComputedStyle(btn);
                    // offsetParent !== null -> element is laid out; ensure not hidden or disabled
                    // NOTE: Ext sets x-item-disabled on the table of a disabled button, not on the button itself
                    return btn.offsetParent !== null &&
                        style.display !== 'none' &&
                        !btn.disabled &&
                        !btn.closest('.x-item-disabled');
                },
                {timeout},
                labelSelector,
                text
            );
        } catch (err) {
            const error = new Error(`waitForActionableButton: timed out after ${timeout}ms waiting for actionable button "${text}" (${labelSelector})`);
            error.cause = err;
            throw error;
        }
    },

    /**
     * Waits until the main application (dock + bar) is present.
     *
     * @param {puppeteer.Page} page
     * @param {number} timeout
     * @returns {Promise<void>}
     */
    waitForPageHeader: async function (page, timeout = helpers.getEnvInt('TEST_TIMEOUT_CONTENT_READY')) {
        helpers.assertNotAborted('waitForPageHeader');

        await internal.raceWithPageError(
            page.waitForFunction(
                () => !!document.querySelector('.tine-dock') && !!document.querySelector('.tine-bar'),
                {timeout}
            ),
            'waitForPageHeader'
        );
    },

    /**
     * Wait until loading indicators have disappeared, no more network traffic is ongoing, and tine header is available.
     *
     * @param {puppeteer.Page} page
     * @param {Object} [options]
     * @param {number} [options.masksTimeout=TEST_TIMEOUT_MASK]
     * @param {number} [options.networkTimeout=TEST_TIMEOUT_NETWORK_TIMEOUT]
     * @param {number} [options.networkIdle=TEST_TIMEOUT_NETWORK_IDLE]
     * @returns {Promise<void>}
     */
    waitForAppReady: async function (page, options) {
        helpers.assertNotAborted('waitForAppReady');

        const masksTimeout = options && options.masksTimeout ? options.masksTimeout : helpers.getEnvInt('TEST_TIMEOUT_MASK');
        const networkTimeout = options && options.networkTimeout ? options.networkTimeout : helpers.getEnvInt('TEST_TIMEOUT_NETWORK_TIMEOUT');
        const networkIdle = options && options.networkIdle ? options.networkIdle : helpers.getEnvInt('TEST_TIMEOUT_NETWORK_IDLE');

        // Define all selectors of possible masks and loading indicators.
        const maskSelectors = ['.tine-viewport-waitcycle', '.ext-el-mask', '.x-mask-loading'];
        await internal.raceWithPageError(
            (async () => {
                await page.waitForFunction(
                    (masks) => {
                        const isSelectorVisible = (sel) => {
                            const el = document.querySelector(sel);
                            if (!el) return false;
                            const style = window.getComputedStyle(el);
                            if (style.display === 'none' || style.visibility === 'hidden') return false;
                            return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
                        };
                        return masks.every((sel) => !isSelectorVisible(sel));
                    },
                    {timeout: masksTimeout},
                    maskSelectors
                );

                await helpers.waitForNetworkIdle(page, {
                    timeout: networkTimeout,
                    idleTime: networkIdle
                });
            })(),
            'waitForAppReady'
        );
    },

    /**
     * Waits until the network of the page is idle: no request for idleTime ms.
     *
     * Chrome: the requests that a new document of the page (e.g. a reload) cut off don't count. Chrome reports no end
     * for some of them, so page.waitForNetworkIdle() would never resolve (see proxyConsole()).
     *
     * Firefox (WebDriver BiDi) reports no end for some requests of static files (e.g. images from its cache), so
     * page.waitForNetworkIdle() never resolves there. In Firefox only the requests of other resources count (e.g. the
     * json api), tracked since proxyConsole().
     *
     * @param {puppeteer.Page} page
     * @param {Object} opts
     * @param {number} opts.timeout
     * @param {number} [opts.idleTime=500]
     * @returns {Promise<void>}
     */
    waitForNetworkIdle: async function (page, {timeout, idleTime = 500}) {
        const pending = internal.isFirefox() ? pendingRequests.get(page) : null;
        if (!pending) {
            const requestCount = requestCounts.get(page) || 0;
            const cutOff = cutOffRequests.get(page);
            const deadline = Date.now() + timeout;
            try {
                while (true) {
                    // NOTE: page.waitForNetworkIdle() counts the cut-off requests: allow that many in flight
                    const ignored = cutOff ? cutOff.size : 0;
                    await page.waitForNetworkIdle({timeout: Math.max(deadline - Date.now(), 1), idleTime, concurrency: ignored});
                    // one of them ended meanwhile, so another request may have been in flight: wait again without it
                    if (!cutOff || cutOff.size >= ignored) {
                        return;
                    }
                }
            } catch (err) {
                // NOTE: tells a request without end (still pending) from continuous traffic (many requests)
                const inFlight = helpers.describeRequestsInFlight(page);
                throw new Error(`waitForNetworkIdle: timed out after ${timeout}ms, ${(requestCounts.get(page) || 0) - requestCount} requests while waiting, pending requests: ${inFlight.join(', ') || 'none'}`, {cause: err});
            }
        }

        const start = Date.now();
        let idleSince = pending.size === 0 ? start : null;
        while (true) {
            const now = Date.now();
            if (pending.size > 0) {
                idleSince = null;
            } else if (idleSince === null) {
                idleSince = now;
            } else if (now - idleSince >= idleTime) {
                return;
            }
            if (now - start >= timeout) {
                const urls = Array.from(pending, request => request.url()).join(', ');
                throw new Error(`waitForNetworkIdle: timed out after ${timeout}ms, pending requests: ${urls}`);
            }
            await new Promise(resolve => setTimeout(resolve, 50));
        }
    },

    /**
     * Describes the requests of the page that have no response yet (see describeRequest()), for error messages: e.g.
     * a dialog that doesn't get ready because a request of it hangs.
     *
     * @param {puppeteer.Page} page
     * @returns {string[]}
     */
    describeRequestsInFlight: function (page) {
        return Array.from(requestsInFlight.get(page) || [], ([request, start]) => internal.describeRequest(request, start));
    },

    /**
     * Throws immediately if an uncaught page error has been recorded, so that
     * test bodies fail fast (instead of running on and producing cascading
     * timeouts / TypeErrors) once the page is known to be broken.
     *
     * @param {string} context - Label used in the error message.
     */
    assertNotAborted: function (context) {
        if (helpers.getEnvBool('TEST_THROW_ON_PAGE_ERROR') && pageErrors.isAborted()) {
            const error = new Error(`${context}: aborted due to uncaught page error(s):\n${pageErrors.format()}`);
            // TODO: Always including stacktrace for now, make it configurable later.
            //error.stack = '';
            throw error;
        }
    },

    /**
     * Waits for an element without a specific label to be visible (first match!), and clicks on it.
     *
     * @param {puppeteer.Page} page
     * @param {string} selector
     * @param {Object} [options] - Optional settings.
     * @param {number} [options.timeout=TEST_TIMEOUT_ACTIONABLE] - Max time in ms to wait for the element to appear.
     * @param {number} [options.clickCount=1]
     * @param {string} [options.button=left]
     * @returns {Promise<void>}
     */
    clickOnElement: async function (page, selector, options) {
        helpers.assertNotAborted('clickOnElement');

        const timeout = options && options.timeout ? options.timeout : helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
        const clickCount = options && options.clickCount ? options.clickCount : 1;
        const button = options && options.button ? options.button : 'left';

        try {
            await page.waitForSelector(selector, {visible: true, timeout});
        } catch (err) {
            const error = new Error(`clickOnElement: timed out after ${timeout}ms waiting for visible element "${selector}"`);
            error.cause = err;
            throw error;
        }
        await expectPuppeteer(page).toClick(selector, {count: clickCount, button});
    },

    /**
     * Waits for an element matching `selector` whose textContent exactly equals `label`
     * (whitespace-normalized) and is laid out and visible, then clicks it. Elements hidden by offsets (e.g. the grids
     * of the other modules of an app) are skipped.
     * If the element is re-rendered (detached from the document) between lookup and click,
     * the lookup is repeated until the timeout is reached.
     *
     * TODO: Combine with clickOnElement().
     *
     * @param {puppeteer.Page} page
     * @param {string} selector - CSS selector to search within
     * @param {string} label - Exact textContent to match (whitespace-normalized)
     * @param {Object} [options] - Optional settings.
     * @param {number} [options.timeout=TEST_TIMEOUT_ACTIONABLE] - Max time in ms to wait for the element to appear.
     * @param {number} [options.clickCount=1] - Amount of times to click the element.
     * @param {string} [options.button=left] - Mouse button to click on the element.
     * @returns {Promise<void>}
     */
    clickOnElementWithLabel: async function (page, selector, label, options) {
        helpers.assertNotAborted('clickOnElementWithLabel');

        const timeout = options && options.timeout ? options.timeout : helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
        const clickCount = options && options.clickCount ? options.clickCount : 1;
        const button = options && options.button ? options.button : 'left';
        const target = (label || '').replace(/\s+/g, ' ').trim();
        const deadline = Date.now() + timeout;

        for (;;) {
            const remaining = deadline - Date.now();
            if (remaining <= 0) {
                throw new Error(`clickOnElementWithLabel: timed out after ${timeout}ms looking for "${selector}" with exact text "${label}"`);
            }

            let handle;
            try {
                // NOTE: not the elements hidden by offsets (x-hide-offsets: visibility hidden, moved out of sight) - e.g.
                //       the grids of the other modules of an app stay in the DOM: a row there with the same text (e.g. the
                //       customer named like the invoice) came first, and clicking it failed until the timeout
                handle = await page.waitForFunction(
                    (sel, lab) => Array.from(document.querySelectorAll(sel)).find((el) => {
                        const t = (el.textContent || '').replace(/\s+/g, ' ').trim();
                        const r = el.getBoundingClientRect();
                        return t === lab && r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden';
                    }) || null,
                    {timeout: remaining},
                    selector, target
                );
            } catch (err) {
                // waitForFunction timed out: element never appeared (label mismatch,
                // element not rendered, or invalid selector). Surface a descriptive
                // error instead of Puppeteer's generic "Waiting failed: Xms exceeded".
                const error = new Error(`clickOnElementWithLabel: timed out after ${timeout}ms looking for "${selector}" with exact text "${label}"`);
                error.cause = err;
                throw error;
            }

            const el = handle.asElement();
            if (!el) {
                throw new Error(`clickOnElementWithLabel: no element found for "${selector}" with exact text "${label}"`);
            }

            try {
                await el.click({count: clickCount, button, timeout: remaining});
                return;
            } catch (err) {
                // The app may re-render (and thus detach the element) between lookup and click: retry.
                const message = String(err && err.message);
                if (!/detached from document|not clickable or not an Element/i.test(message)) {
                    throw err;
                }
                if (Date.now() >= deadline) {
                    throw err;
                }
                await new Promise(r => setTimeout(r, 200));
            }
        }
    },

    /**
     * Waits for at least one element to match the given selector.
     * If options.visible is set to "true", wait until all matching elements are visible.
     * If options.hidden is set to "true", wait until all matching elements are hidden.
     *
     * @param {puppeteer.Page} page
     * @param {string} selector
     * @param {Object} [options] - Optional settings.
     * @param {boolean} [options.visible=false]
     * @param {boolean} [options.hidden=false]
     * @param {number} [options.timeout=TEST_TIMEOUT_ACTIONABLE]
     * @returns {Promise<void>}
     */
    waitForElement: async function (page, selector, options) {
        helpers.assertNotAborted('waitForElement');

        const mode = options && options.visible ? 'visible' : (options && options.hidden ? 'hidden' : 'exists');
        const timeout = options && options.timeout ? options.timeout : helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE');

        try {
            await page.waitForFunction(
                (sel, m) => {
                    const isNodeVisible = (el) => {
                        const style = window.getComputedStyle(el);
                        if (style.display === 'none' || style.visibility === 'hidden') return false;
                        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
                    };
                    const elements = Array.from(document.querySelectorAll(sel));
                    if (m === 'visible') return elements.length > 0 && elements.every(isNodeVisible);
                    if (m === 'hidden') return elements.every((el) => !isNodeVisible(el));
                    return elements.length > 0;
                },
                {timeout},
                selector,
                mode
            );
        } catch (err) {
            const error = new Error(`waitForElement: timed out after ${timeout}ms waiting for "${selector}" to be ${mode}`);
            error.cause = err;
            throw error;
        }
    },

    /**
     * Returns true if the element at `selector` is actually on top at its center
     * (i.e. not covered by a modal backdrop or loading mask).
     *
     * @param {puppeteer.Page} page
     * @param {string} selector
     * @returns {Promise<*>}
     */
    isElementUnblocked: async function (page, selector) {
        helpers.assertNotAborted('isElementUnblocked');

        return await page.evaluate((sel) => {
            const el = document.querySelector(sel);
            if (!el) return false;
            const r = el.getBoundingClientRect();
            const top = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
            return !!top && (top === el || el.contains(top));
        }, selector);
    },

    /**
     * Waits for an element without a specific label to be visible (first match!), clicks on it,
     * and then waits until the page is closed (e.g. a popup after saving).
     *
     * @param {puppeteer.Page} page - The page that is expected to close.
     * @param {string} selector - CSS selector of the element to click.
     * @param {string} label - Exact textContent of the element to click (whitespace-normalized).
     * @param {Object} [options] - Optional settings.
     * @param {number} [options.clickCount=1] - Amount of times to click the element.
     * @param {string} [options.button=left] - Mouse button to click on the element.
     * @param {number} [options.timeout=TEST_TIMEOUT_ACTIONABLE] - Max time in ms to wait for the element to appear.
     * @param {number} [options.closeTimeout=TEST_TIMEOUT_POPUP_CLOSE] - Max time in ms to wait for the page to close.
     * @returns {Promise<void>}
     */
    clickOnElementWaitPageClosed: async function (page, selector, label, options = {}) {
        helpers.assertNotAborted('clickOnElementWaitPageClosed');

        const closeTimeout = options && options.closeTimeout ? options.closeTimeout : helpers.getEnvInt('TEST_TIMEOUT_POPUP_CLOSE');

        // Wait for the page to be fully closed, so all changes are persisted.
        const pageClosed = new Promise((resolve, reject) => {
            let timer = null;
            const onClose = () => {
                if (timer !== null) {
                    clearTimeout(timer);
                }
                resolve();
            };
            page.once('close', onClose);
            if (closeTimeout > 0) {
                timer = setTimeout(() => {
                    page.off('close', onClose);
                    reject(new Error(`clickOnElementWaitPageClosed: page did not close within ${closeTimeout}ms`));
                }, closeTimeout);
            }
        });

        try {
            try {
                await helpers.clickOnElementWithLabel(page, selector, label, options);
            } catch (err) {
                // the click closes the page: it can close before puppeteer finished the click (its mouse up), the click
                // fails with "Target closed" although it did what it should - the page close decides then
                if (!internal.isTargetClosedError(err)) {
                    throw err;
                }
            }
            await pageClosed;
        } catch (err) {
            // If the click failed, the close-watcher is orphaned: silence its
            // eventual timeout rejection so it cannot surface as an unhandled rejection.
            pageClosed.catch(() => {});
            throw err;
        }
    },

    /**
     * Waits for the message box (Ext.MessageBox, rendered as vue modal), clicks one of its buttons
     * and waits until the message box is closed.
     * NOTE: the modal loses `.show` first, the modal and its backdrop still cover the page for some frames.
     *       Clicks on the page during that time get lost.
     *
     * @param {puppeteer.Page} page
     * @param {string} button - Name of the button (locale independent): 'yes', 'no', 'ok' or 'cancel'.
     * @param {Object} [options] - Optional settings.
     * @param {string} [options.title] - Expected title of the message box, waits for a message box with this title.
     * @param {number} [options.timeout=TEST_TIMEOUT_CONTENT_READY] - Max time in ms to wait for the message box to appear.
     * @param {number} [options.closeTimeout=TEST_TIMEOUT_ACTIONABLE] - Max time in ms to wait for the message box to close
     *        (with `pageCloses`: for the page to close, default TEST_TIMEOUT_POPUP_CLOSE).
     * @param {boolean} [options.pageCloses=false] - The answer closes the page itself (e.g. "Seite verlassen?" of a popup
     *        with unsaved changes): wait for the page to close instead of the message box.
     * @returns {Promise<{title: string, message: string}>} Whitespace-normalized title and message of the answered message box.
     */
    answerMessageBox: async function (page, button, options = {}) {
        helpers.assertNotAborted('answerMessageBox');

        const timeout = options.timeout || helpers.getEnvInt('TEST_TIMEOUT_CONTENT_READY');
        const closeTimeout = options.closeTimeout || helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
        const selector = '.modal.vue-message-box.show';

        try {
            await page.waitForFunction((sel, title) => {
                const box = document.querySelector(sel);
                const boxTitle = (box?.querySelector('.modal-title')?.textContent || '').replace(/\s+/g, ' ').trim();
                return !!box && (!title || boxTitle === title);
            }, {timeout}, selector, options.title || null);
        } catch (err) {
            const shown = await page.evaluate((sel) => (document.querySelector(`${sel} .modal-title`)?.textContent || '').trim(), selector).catch(() => '');
            const error = new Error(`answerMessageBox: no message box${options.title ? ` with title "${options.title}"` : ''} shown within ${timeout}ms${shown ? ` (shown: "${shown}")` : ''}`);
            error.cause = err;
            throw error;
        }

        const content = await page.evaluate((sel) => {
            const normalize = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
            const box = document.querySelector(sel);
            return {title: normalize(box.querySelector('.modal-title')), message: normalize(box.querySelector('.modal-body'))};
        }, selector);

        if (options.pageCloses) {
            // The page is gone after the click, waiting for the message box to disappear would fail.
            const pageCloseTimeout = options.closeTimeout || helpers.getEnvInt('TEST_TIMEOUT_POPUP_CLOSE');
            let onClose = null;
            const pageClosed = new Promise((resolve) => {
                onClose = resolve;
                page.once('close', onClose);
            });
            // NOTE: the click itself can fail because the page closes while it runs (the connection to the page is
            //       gone before puppeteer marks the page as closed). The error only counts if the page doesn't close.
            let clickError = null;
            try {
                await helpers.clickOnElement(page, `${selector} .modal-footer button.${button}-button`);
            } catch (err) {
                clickError = err;
            }
            let timer = null;
            try {
                await Promise.race([pageClosed, new Promise((resolve, reject) => {
                    timer = setTimeout(() => {
                        const error = new Error(`answerMessageBox: page did not close within ${pageCloseTimeout}ms${clickError ? ` (click failed: ${clickError.message})` : ''}`);
                        if (clickError) error.cause = clickError;
                        reject(error);
                    }, pageCloseTimeout);
                })]);
            } finally {
                clearTimeout(timer);
                page.off('close', onClose);
            }
            return content;
        }

        await helpers.clickOnElement(page, `${selector} .modal-footer button.${button}-button`);

        // the message box is closed when neither the modal nor its backdrop are displayed anymore
        await helpers.waitForElement(page, '.modal.vue-message-box', {hidden: true, timeout: closeTimeout});
        await helpers.waitForElement(page, '.modal-backdrop', {hidden: true, timeout: closeTimeout});

        return content;
    },

    /**
     * Takes a screenshot of the given page with the specified options.
     * The env variable TEST_ALL_SCREENSHOT set to 'true' will take screenshots in both light and dark modes.
     * The env variable TEST_SCREENSHOT_RESOLUTIONS (JSON, name => viewport, e.g. {"desktop": {"width": 1280,
     * "height": 720}, "mobile": {"width": 393, "height": 852}}) takes each of them in these sizes too, into
     * screenshots/<name>/... (e.g. screenshots/mobile/Adressbuch/1_adressbuch_light.png): the page gets the size of the
     * screenshot, then its size of before again - one run of the tests for the screenshots of all sizes.
     * A screenshot of a part of the page (clip, clipTo) or with an open menu / list / tooltip is taken in the current
     * size only (see below), and copied into the folders of the other sizes: the manual has a picture in each size.
     *
     * @param {puppeteer.Page} page
     * @param options - The options of page.screenshot(), including the path where the screenshot should be saved, and:
     * @param {string|string[]} [options.clipTo] - Only the part of the page with the visible elements of these
     *   selectors (the box around them, with clipPadding px around it), e.g. '.t-app-sales .x-tree' - instead of a
     *   clip with fixed coordinates, which fit one size of the page only.
     * @param {number} [options.clipPadding=8]
     * @returns {Promise<void>} A promise that resolves when the screenshot(s) have been taken and saved.
     */
    makeScreenshot: async function (page, options) {
        if (options.clipTo) {
            const {clipTo, clipPadding, ...screenshotOptions} = options;
            options = {...screenshotOptions, clip: await internal.getClip(page, clipTo, clipPadding)};
        }
        if (helpers.getEnvBool('TEST_ALL_SCREENSHOT') && !options.onlySingleScreenshot) {
            if (!options.path) {
                throw new Error('makeScreenshot: missing path for saving a screenshot');
            }
            const resolutions = internal.isConnectedBrowser() ? [] : Object.entries(
                helpers.getEnvJson('TEST_SCREENSHOT_RESOLUTIONS', {skipValidation: true, defaultValue: {}}) || {});
            if (!resolutions.length) {
                await internal.makeModeScreenshots(page, options, null);
                return;
            }
            // only one screenshot, in the current size, into the folder of the first size - and copied into the
            // folders of the other sizes (the manual shows the picture of the size of the screen, and has no fallback):
            // - an open menu, combo list or tooltip closes when the window is resized (e.g. Ext.menu.Menu hides on the
            //   window resize) and is placed for the size of before - the test goes on with its menu
            // - a clip has the coordinates of the current size
            if (options.clip || await internal.hasOpenOverlay(page)) {
                console.warn(`makeScreenshot: ${options.path} only in the current size (${options.clip ? 'clip'
                    : 'an open menu / list / tip'}), copied for the other sizes`);
                const firstPath = internal.getResolutionPath(options.path, resolutions[0][0]);
                await internal.makeModeScreenshots(page, {...options, path: firstPath}, page.viewport());
                for (const [name] of resolutions.slice(1)) {
                    await internal.copyModeScreenshots(firstPath, internal.getResolutionPath(options.path, name));
                }
                return;
            }

            // the size of the page after the screenshots: the one of before (popups may have their own size)
            const originalViewport = page.viewport() || helpers.getEnvJson('TEST_RESOLUTION');
            try {
                for (const [name, viewport] of resolutions) {
                    await page.setViewport(viewport);
                    await internal.waitForStableLayout(page);
                    await internal.makeModeScreenshots(page,
                        {...options, path: internal.getResolutionPath(options.path, name)}, viewport);
                }
            } finally {
                if (!page.isClosed()) {
                    await page.setViewport(originalViewport);
                    await internal.waitForStableLayout(page);
                }
            }
        } else {
            if (options.path) {
                await mkdirp(path.dirname(options.path));
            }
            await page.screenshot(options);
        }
    },

    /**
     * Proxies console messages from the given page to the main console, filtering by log level
     * and ignoring messages related to 'sockjs-node'.
     * Uncaught page errors are recorded in pageErrors and, if TEST_PAGE_ERROR_STACKTRACE is
     * enabled, their (Puppeteer-reconstructed) stack trace is printed as well.
     * Idempotent: calling it multiple times for the same page has no effect.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    proxyConsole: async function (page) {
        helpers.assertNotAborted('proxyConsole');

        if (proxiedPages.has(page)) {
            return;
        }
        proxiedPages.add(page);
        if (internal.isFirefox()) {
            const pending = new Set();
            pendingRequests.set(page, pending);
            page
                .on('request', request => {
                    if (!STATIC_FILE_REGEXP.test(request.url())) {
                        pending.add(request);
                    }
                })
                // the request answered by an authentication challenge (e.g. HTTP basic auth of setup.php) is repeated
                // with the credentials as a new request and gets no end of its own
                .on('response', response => {
                    if ([401, 407].includes(response.status())) {
                        pending.delete(response.request());
                    }
                })
                .on('requestfinished', request => pending.delete(request))
                .on('requestfailed', request => pending.delete(request));
        }
        // NOTE: like page.waitForNetworkIdle(), a request ends with its response
        const inFlight = new Map();
        requestsInFlight.set(page, inFlight);
        const cutOff = new Set();
        cutOffRequests.set(page, cutOff);
        const end = (request) => {
            inFlight.delete(request);
            cutOff.delete(request);
        };
        page
            .on('request', request => {
                const start = Date.now();
                inFlight.set(request, start);
                requestStarts.set(request, start);
                requestCounts.set(page, (requestCounts.get(page) || 0) + 1);
            })
            .on('response', response => end(response.request()))
            .on('requestfinished', request => end(request))
            .on('requestfailed', request => end(request));
        // A new document of the page (e.g. a reload) cuts off the requests of the document before it. Chrome reports no
        // end for a request the old document sends while the new one loads (e.g. Felamimail.fillAttachmentCache, sent
        // by a timer 15 s after the start of tine): it stays in flight forever, also for page.waitForNetworkIdle(). So
        // these requests are kept apart from the ones in flight, for waitForNetworkIdle(). The CDP event
        // Page.frameNavigated of the main frame comes for a new document only (puppeteer's event "framenavigated" also
        // for a change of the URL hash).
        if (!internal.isFirefox()) {
            try {
                const cdp = await page.createCDPSession();
                cdp.on('Page.frameNavigated', ({frame}) => {
                    if (!frame.parentId) {
                        for (const request of inFlight.keys()) {
                            cutOff.add(request);
                        }
                        inFlight.clear();
                    }
                });
                await cdp.send('Page.enable');
            } catch (e) {
                // e.g. the page was closed meanwhile - its requests don't matter anymore
            }
        }

        // A request that hangs (e.g. Tinebase.setState for 90 s, then "Unable to connect to the server.") is logged
        // while it runs, once, with the other requests running in the windows of this browser - one of them may hold
        // what it waits for (e.g. a lock or the session of the user). NOTE: not when it fails - it may be aborted only
        // when the browser closes after the timeout of the test, and the log of the abort comes too late then.
        watchedPages.add(page);
        const watchdog = setInterval(() => {
            const now = Date.now();
            for (const [request, start] of inFlight) {
                if (now - start > HUNG_REQUEST_MS && !reportedHungRequests.has(request)) {
                    reportedHungRequests.add(request);
                    const others = Array.from(watchedPages).filter((p) => !p.isClosed())
                        .flatMap((p) => Array.from(requestsInFlight.get(p) || []))
                        .filter(([other]) => other !== request)
                        .map(([other, otherStart]) => internal.describeRequest(other, otherStart));
                    simpleConsole.log(magenta(`HUNG REQUEST ${internal.describeRequest(request, start)} - also in flight: ${others.join(', ') || 'none'}`));
                }
            }
        }, 5000);
        // the interval doesn't keep jest from exiting
        watchdog.unref?.();
        page.once('close', () => {
            clearInterval(watchdog);
            watchedPages.delete(page);
        });

        const logLevel = helpers.getEnvInt('LOGLEVEL', {defaultValue: priorities['INF']});
        const printStacktraces = helpers.getEnvBool('TEST_PAGE_ERROR_STACKTRACE');
        page
            .on('console', message => {
                const type = message.type().substr(0, 3).toUpperCase()
                const messageText = message.text();
                // Chrome logs the blocked version check as an error ("Failed to load resource"), see blockVersionCheck()
                if (URL.parse(message.location()?.url ?? '')?.hostname === VERSION_CHECK_HOST) {
                    return;
                }
                // Unknown types (e.g. 'LOG', 'DBG', 'TRC') are treated as INF.
                if (logLevel >= (priorities[type] ?? priorities['INF']) && !messageText.match('sockjs-node')) {
                    const color = colors[type] || blue
                    simpleConsole.log(color(`${type} ${messageText}`))
                }
            })
            .on('pageerror', err => {
                const message = err instanceof Error ? err.message : String(err);
                if (message.match('sockjs-node')) {
                    return;
                }
                // Firefox (WebDriver BiDi) reports failed connections as page errors, Chrome only logs them to the
                // console - e.g. the websocket of the broadcasthub if it doesn't run
                if (/^Firefox can.t establish a connection to the server at /.test(message)) {
                    return;
                }
                pageErrors.add(message);
                if (logLevel >= priorities['ERR']) {
                    simpleConsole.log(red('PAGE ERROR: ' + message));
                    // Puppeteer reconstructs the in-page stack on the error object
                    // (up to Error.stackTraceLimit frames).
                    if (printStacktraces && err instanceof Error && err.stack) {
                        simpleConsole.log(red(err.stack));
                    }
                }
            })
            .on('response', response => {
                // a server error of the json api reaches the page only as "Unable to connect to the server." (the
                // transport error of Ext.Direct): log which request failed and after how long
                if (response.status() >= 500 && logLevel >= priorities['ERR']) {
                    const request = response.request();
                    simpleConsole.log(magenta(`HTTP ${response.status()} ${internal.describeRequest(request, requestStarts.get(request) ?? Date.now())}`));
                } else if (logLevel >= priorities['DEB']) {
                    simpleConsole.log(green(`${response.status()} ${response.url()}`))
                }
            })
            .on('requestfailed', request => {
                const url = request.url();
                // the version check is blocked on purpose, see blockVersionCheck()
                if (logLevel >= priorities['ERR'] && !url.match('sockjs-node') && !isVersionCheckRequest(request)) {
                    // the method of json api requests (instead of index.php?transactionid=...) and how long it ran:
                    // tells an aborted request (e.g. when its window closed) from one that hung until a timeout
                    simpleConsole.log(magenta(`${request.failure().errorText} ${internal.describeRequest(request, requestStarts.get(request) ?? Date.now())}`))
                }
            })
            // A native dialog blocks the page: all puppeteer calls on it (evaluate, click, screenshot) hang until the
            // protocol timeout (180 s), and the test runs into its timeout without a hint. tine shows one e.g. when a
            // request fails without a response ("Connection lost, please check your network!" of the ExceptionHandler).
            // It is an uncaught page error: record it and close the dialog - unless the test handles dialogs itself.
            .on('dialog', async dialog => {
                if (page.listenerCount('dialog') > 1) {
                    return;
                }
                if (dialog.type() === 'beforeunload') {
                    // leaving the page is what the test wants (e.g. closing a popup)
                    await dialog.accept().catch(() => {});
                    return;
                }
                const message = `native ${dialog.type()} dialog: ${dialog.message()}`;
                pageErrors.add(message);
                if (logLevel >= priorities['ERR']) {
                    simpleConsole.log(red('PAGE ERROR: ' + message));
                }
                await dialog.dismiss().catch(() => {});
            })
    },

    /**
     * Retrieves an environment variable and parses it as an integer.
     * Undefined environment variables or parsing failures will return the default value.
     *
     * @param {string} envName - The name of the environment variable to retrieve..
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {number} [opts.defaultValue=0] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable
     * @returns {number} The integer value of the environment variable, or the default value if not set or invalid.
     */
    getEnvInt: function (envName, opts = {}) {
        return internal.baseGetEnv(envName, { type: 'int', defaultValue: 0, ...opts });
    },

    /**
     * Retrieves an environment variable and parses it as a string.
     * Undefined environment variables or parsing failures will return the default value.
     *
     * @param {string} envName - The name of the environment variable to retrieve.
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {string} [opts.defaultValue=''] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable.
     * @returns {string} The string value of the environment variable, or the default value if not set.
     */
    getEnvStr: function (envName, opts= {}) {
        return internal.baseGetEnv(envName, { type: 'string', defaultValue: '', ...opts });
    },

    /**
     * Alias for {@link getEnvStr}.
     *
     * @param {string} envName - The name of the environment variable to retrieve.
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {string} [opts.defaultValue=''] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable.
     * @returns {string} The string value of the environment variable, or the default value if not set.
     */
    getEnv: function (envName, opts= {}) {
        return helpers.getEnvStr(envName, opts);
    },

    /**
     * Retrieves an environment variable and parses it as a boolean.
     * Undefined environment variables or parsing failures will return the default value.
     *
     * @param {string} envName - The name of the environment variable to retrieve.
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {boolean} [opts.defaultValue=false] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable.
     * @returns {boolean} The boolean value of the environment variable, or the default value if not set or invalid.
     */
    getEnvBool: function (envName, opts= {}) {
        return internal.baseGetEnv(envName, { type: 'bool', defaultValue: false, ...opts });
    },

    /**
     * Retrieves an environment variable and parses it as JSON.
     *
     * @param {string} envName - The name of the environment variable to retrieve.
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {Object|null} [opts.defaultValue={}] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable.
     * @returns {Object} The parsed JSON object from the environment variable, or the default value if not set or invalid.
     */
    getEnvJson: function (envName, opts= {}) {
        return internal.baseGetEnv(envName, { type: 'json', defaultValue: {}, ...opts });
    },

    /**
     * Inserts a value into an <input> or <textarea> field, either plain / autocomplete with dropdown items,
     * or a bigger combo autocomplete field with pagination and items to click on, and waits for the value to be updated.
     *
     * Combo mode is activated when `options.itemValue` is present — the method will type `options.inputValue`,
     * wait for the dropdown, click the matching item, and then wait for the expected value.
     *
     * Regular mode supports `TEST_BYPASS_INPUT_EXTJS_VALIDATION` to set the DOM value directly instead of typing.
     *
     * TODO: Explain auto-detection of DurationSpinner and what "freezeReformat" does.
     *
     * @param {puppeteer.Page} page - The page object to perform the actions on.
     * @param {Object} [options]
     * @param {string} [options.selector] - The selector of the input field.
     * @param {string} [options.value] - The value to insert (regular mode only).
     * @param {string} [options.inputValue] - The text to type into the field (combo mode only).
     * @param {string} [options.itemValue] - The combo box item to click (activates combo mode when present).
     * @param {string|string[]|null} [options.expectedValue=null] - Expected value after insertion, or a list of accepted values. Defaults to `itemValue` (combo) or `value` (regular).
     * @param {number|null} [options.typingDelay=null] - Delay in ms between keystrokes (defaults to 50).
     * @param {boolean|null} [options.freezeReformat=null] - Freeze DurationSpinner reformatting (default: autodetect).
     * @returns {Promise<void>}
     */
    formFillField: async function (page, options) {
        helpers.assertNotAborted('formFillField');

        const {
            selector,
            value,
            inputValue,
            itemValue,
            expectedValue,
            typingDelay,
            freezeReformat
        } = options ?? {};

        const isCombo = itemValue != null;
        const allowedElements = isCombo ? ['input'] : ['input', 'textarea'];
        const inputText = isCombo ? inputValue : value;
        const expected = expectedValue ?? (isCombo ? itemValue : value);
        const delay = typingDelay ?? defaultTypingDelay;

        if (!selector) {
            throw new Error('formFillField: "selector" is required');
        }
        if (isCombo) {
            if (inputValue === undefined || inputValue === null) {
                throw new Error('formFillField: "inputValue" is required for combo mode');
            }
            if (itemValue === undefined || itemValue === null) {
                throw new Error('formFillField: "itemValue" is required for combo mode');
            }
        } else {
            if (value === undefined || value === null) {
                throw new Error('formFillField: "value" is required');
            }
        }

        await page.waitForSelector(selector, {visible: true});

        const isDurationSpinner = await page.evaluate((sel, allow) => {
            const el = document.querySelector(sel);
            if (!el) {
                throw new Error(`formFillField: Selector "${sel}" did not match any element.`);
            }
            if (allow.indexOf(el.tagName.toLowerCase()) === -1) {
                throw new Error(`formFillField: Selector "${sel}" matched a <${el.tagName.toLowerCase()}> element, expected one of ${allow.join(', ')}.`);
            }
            // Auto-detect DurationSpinner (its getValue() reformats the field in place).
            if (el.id && typeof Ext !== 'undefined' && Ext.getCmp) {
                const cmp = Ext.getCmp(el.id);
                if (cmp && Ext.ux?.form?.DurationSpinner) {
                    return cmp instanceof Ext.ux.form.DurationSpinner;
                }
            }
            return false;
        }, selector, allowedElements);

        if (!isCombo && helpers.getEnvBool('TEST_BYPASS_INPUT_EXTJS_VALIDATION')) {
            // OPTION 1: Set the value directly in DOM to bypass ExtJS's intermediate mask/validation.
            // Note: This does not work with combo elements that wants you to click on an item from a list.

            await page.evaluate((sel, val) => {
                const el = document.querySelector(sel);
                el.focus();
                el.value = val;
                // Notify ExtJS that the DOM value changed.
                el.dispatchEvent(new Event('input', {bubbles: true}));
            }, selector, inputText);

            await page.keyboard.press('Tab');
        } else {
            // OPTION 2: Mimic a user typing in the characters.

            // Optionally make DurationSpinner.getValue() side-effect-free while typing, so intermediate
            // values are not corrupted by checkStates/focus/blur handlers calling getValue() mid-typing.
            const frozen = (freezeReformat || isDurationSpinner) ? await internal.freezeDurationSpinnerReformat(page) : false;
            try {
                // Focus the field, wait for ExtJS selectOnFocus to settle, then select all.
                // The first typed character will replace the selection, just like a human would.
                await page.evaluate(async (sel) => {
                    const el = document.querySelector(sel);
                    el.focus();
                    await new Promise(r => setTimeout(r, 50));
                    el.select();
                }, selector);

                // Type the input value with human-like delay into the currently focused element.
                await page.keyboard.type(inputText, {delay: delay});
            } finally {
                // Restore the original getValue() BEFORE unfocusing, so the blur reformat still happens.
                if (frozen) {
                    await internal.thawDurationSpinnerReformat(page);
                }
            }

            if (!isCombo) {
                // Unfocus to trigger ExtJS validation.
                await page.keyboard.press('Tab');
            }
        }

        if (isCombo) {
            // Let the combo list open and click on the desired item.
            await expectPuppeteer(page).toMatchElement('.x-combo-list-item', {text: itemValue, visible: true});
            await expectPuppeteer(page).toClick('.x-combo-list-item', {text: itemValue});
        }

        // Wait for ExtJS to finish formatting/validation and match the expected value.
        try {
            await page.waitForFunction((sel, exp) => {
                const el = document.querySelector(sel);
                return !!el && [].concat(exp).includes(el.value.trim());
            }, {timeout: helpers.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, selector, expected);
        } catch (error) {
            const actualValue = await page.evaluate((sel) => {
                const el = document.querySelector(sel);
                return !!el ? el.value.trim() : null;
            }, selector);
            // The timeout runs in Node, the check in the page: a page that is busy for longer than the timeout (e.g.
            // a slow layout after the Tab on a loaded CI runner) can't run the check in time, although the field
            // already shows the expected value. This read runs only once the page is free again, so it decides.
            if ([].concat(expected).includes(actualValue)) {
                return;
            }
            // Debug output to help identify the issue.
            // JSON shows a list of accepted values as a list and makes empty strings visible.
            const expectedText = JSON.stringify(expected);
            const actualText = JSON.stringify(actualValue);
            const debug = isCombo
                ? `formFillField: unexpected result: selector=${selector} | inputValue=${inputValue} | itemValue=${itemValue} | expected=${expectedText} | actual=${actualText}`
                : `formFillField: unexpected result: selector=${selector} | value=${value} | expected=${expectedText} | actual=${actualText}`;
            console.error(debug);
            throw error;
        }
    },

    /**
     * Inserts a value into an <input> or <textarea> field and waits for the value to be updated in it.
     *
     * @param {puppeteer.Page} page - The page object to perform the actions on.
     * @param {Object} [options]
     * @param {string} [options.selector] - The selector of the input field to insert the value into.
     * @param {string} [options.value] - The value to be inserted into the input field.
     * @param {string|string[]|null} [options.expectedValue=null] - The expected value in the input field after insertion, or a list of accepted values. If null, it defaults to the inserted value.
     * @param {number|null} [options.typingDelay=null] - Increases pause between typing the letters into the field.
     * @returns {Promise<void>} A promise that resolves when the value has been inserted and updated in the input field.
     */
    formFillInputField: async function (page, options) {
        return helpers.formFillField(page, options);
    },

    /**
     * Inserts a value into a combo (autocomplete) input field specified by the selector, picks the desired item from the combo list,
     * and waits for the value to be updated in the input field.
     *
     * @param {puppeteer.Page} page - The page object to perform the actions on.
     * @param {Object} [options]
     * @param {string} [options.selector] - The selector of the input field to insert the value into.
     * @param {string} [options.inputValue] - The value to be inserted into the input field.
     * @param {string} [options.itemValue] - The combo box item to click on.
     * @param {string|string[]|null} [options.expectedValue=null] - The expected value in the input field after insertion, or a list of accepted values. If null, it defaults to the inserted value.
     * @returns {Promise<void>} A promise that resolves when the value has been inserted and updated in the input field.
     */
    formFillComboField: async function (page, options) {
        return helpers.formFillField(page, options);
    },

    /**
     * Clicks on the grid refresh button and waits until the grid is fully loaded again.
     *
     * @param {puppeteer.Page} page - The page object to perform the actions on.
     * @param {string} appSelector - The selector of the current app, e.g. ".t-app-timetracker".
     * @param {number} timeout=TEST_TIMEOUT_GRID_UPDATED - Time in ms to wait for the grid to be updated.
     * @returns {Promise<void>}
     */
    refreshGridAndWaitForReady: async function (page, appSelector, timeout = helpers.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')) {
        helpers.assertNotAborted('refreshGridAndWaitForReady');

        // NOTE: the refresh button stays enabled while the store loads, so waiting for the button alone returns while
        //       the load is still running - its response then re-renders the grid and clears the selection (e.g.
        //       of a row selected right after). Wait for the load (or exception) event of the grid's store.
        const {loadId, refreshMarked} = await page.evaluate((sel) => {
            const appEl = document.querySelector(sel);
            // NOTE: the grids of other modules of the app stay in the DOM, hidden by offsets (x-hide-offsets)
            const onScreen = (el) => { const rect = el.getBoundingClientRect(); return rect.width > 0 && rect.right > 0 && rect.bottom > 0; };
            const grid = window.Ext?.ComponentMgr.all.items.find((c) => c instanceof Tine.widgets.grid.GridPanel &&
                c.rendered && c.store && appEl?.contains(c.getEl().dom) && c.getEl().isVisible(true) && onScreen(c.getEl().dom));
            if (!grid) return {};
            const loadId = `e2eGridLoad${Date.now()}`;
            const done = () => { window[loadId] = true; };
            grid.store.on('load', done, null, {single: true});
            grid.store.on('exception', done, null, {single: true});
            // NOTE: a failed search (e.g. an exception of the server) comes as loadexception of the record proxy - the
            //       grid shows an error dialog then, the test can not go on
            grid.store.on('loadexception', (proxy, type, error) => {
                window[`${loadId}Error`] = String(error?.message || error?.data?.message || JSON.stringify(error)).slice(0, 500);
                done();
            }, null, {single: true});
            // mark the refresh button of this grid
            const button = grid.getEl().dom.querySelector('.x-btn-image.x-tbar-loading');
            if (button) button.dataset.e2eRefresh = loadId;
            grid.getEl().dom.dataset.e2eRefreshGrid = loadId;
            return {loadId, refreshMarked: !!button};
        }, appSelector);

        // Click on "refresh" button to update the grid.
        const buttonSelector = refreshMarked ? `[data-e2e-refresh="${loadId}"]` : `${appSelector} .x-btn-image.x-tbar-loading`;
        await helpers.clickOnElement(page, buttonSelector);

        if (loadId) {
            try {
                await page.waitForFunction((id) => window[id] === true, {timeout}, loadId);
            } catch (err) {
                // what the page shows instead, e.g. another grid of the app on the screen now (a module switch still
                // running when the refresh was clicked), the marked button gone, the grid still loading (mask)
                const state = await page.evaluate((id, sel) => {
                    const appEl = document.querySelector(sel);
                    const onScreen = (el) => { const rect = el.getBoundingClientRect(); return rect.width > 0 && rect.right > 0 && rect.bottom > 0; };
                    const describe = (c) => (c.recordClass?.getMeta?.('modelName') || c.id) + (onScreen(c.getEl().dom) ? '' : ' (off screen)');
                    const grids = (window.Ext?.ComponentMgr.all.items || []).filter((c) => c instanceof Tine.widgets.grid.GridPanel &&
                        c.rendered && appEl?.contains(c.getEl().dom) && c.getEl().isVisible(true));
                    const refreshed = grids.find((c) => c.getEl().dom.dataset.e2eRefreshGrid === id);
                    const button = document.querySelector(`[data-e2e-refresh="${id}"]`);
                    return {
                        refreshedGrid: refreshed ? describe(refreshed) : 'not visible anymore',
                        buttonOnScreen: !!button && onScreen(button),
                        loadMask: !!refreshed?.getEl().dom.querySelector('.ext-el-mask-msg, .x-mask-loading'),
                        visibleGrids: grids.map(describe),
                    };
                }, loadId, appSelector).catch((e) => ({stateError: String(e?.message)}));
                const error = new Error(`refreshGridAndWaitForReady: timed out after ${timeout}ms waiting for the grid store of "${appSelector}" to load - ${JSON.stringify(state)}`);
                error.cause = err;
                throw error;
            }
            const loadError = await page.evaluate((id) => window[`${id}Error`] ?? null, loadId);
            if (loadError !== null) {
                throw new Error(`refreshGridAndWaitForReady: the grid of "${appSelector}" failed to load: ${loadError}`);
            }
        }

        // Wait until the refresh button is actionable again:
        // - The button doesn't contain the class "x-item-disabled".
        // - None of the ancestors until and including a table element contain the class "x-item-disabled".
        try {
            await page.waitForFunction(
                (sel) => {
                    const el = document.querySelector(sel);
                    if (!el) return false;
                    const btn = el.closest('button') || el.parentElement;
                    if (!btn) return false;
                    const style = window.getComputedStyle(btn);

                    // Check disabled state: traverse up to the nearest <table> ancestor
                    let ancestor = btn;
                    while (ancestor && ancestor.tagName !== 'TABLE') {
                        if (ancestor.classList.contains('x-item-disabled')) {
                            return false;
                        }
                        ancestor = ancestor.parentElement;
                    }

                    return btn.offsetParent !== null &&
                        style.display !== 'none' &&
                        !btn.disabled &&
                        ancestor !== null && ancestor.tagName === 'TABLE';
                },
                {timeout},
                buttonSelector
            );
        } catch (err) {
            const error = new Error(`refreshGridAndWaitForReady: timed out after ${timeout}ms waiting for grid to be ready (refresh button "${buttonSelector}")`);
            error.cause = err;
            throw error;
        }
    },

    /**
     * Searches the grid of the shown module with its quick filter (search field of the filter toolbar) and waits until
     * the grid is loaded with it and no other load of the grid runs anymore (e.g. the reload of the grid after an edit
     * dialog loaded its record). An empty value clears the quick filter.
     *
     * Use it before looking for the row of a record of the test: the grid may have many records of other tests and runs,
     * and the rows shown may still be the ones of a load before (e.g. after a dialog saved the record). The load with
     * the filter renders the rows again.
     *
     * @param {puppeteer.Page} page
     * @param {string} appSelector - The selector of the current app, e.g. ".t-app-purchasing".
     * @param {string} value - The search text, '' clears the quick filter.
     * @param {number} timeout=TEST_TIMEOUT_GRID_UPDATED - Time in ms to wait for the grid to be loaded.
     * @returns {Promise<void>}
     */
    setQuickFilter: async function (page, appSelector, value, timeout = helpers.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')) {
        helpers.assertNotAborted('setQuickFilter');

        // NOTE: the toolbars and grids of other modules stay in the DOM as well, hidden by offsets (they have an
        //       offsetParent) - the ones on the screen are used
        const input = (await page.evaluateHandle((sel) => [...document.querySelectorAll(`${sel} input.x-form-search-trigger`)]
            .find((el) => { const rect = el.getBoundingClientRect(); return rect.width > 0 && rect.right > 0 && rect.bottom > 0; }) || null,
        appSelector)).asElement();
        if (!input) {
            throw new Error(`setQuickFilter: no quick filter shown in "${appSelector}"`);
        }

        // NOTE: a load of the grid that is still running (e.g. after a dialog saved a record) sets the quick filter to
        //       the filter it was started with when it is done, the cursor jumps - text typed key by key meanwhile ends
        //       up garbled ("7846614-copy-existing-E2E-7846614-..."). The text is inserted at once (like pasted), and
        //       again if a load replaced it - also if that load is done after the text was typed: before enter is
        //       handled (enter then loads without the text) or after it.
        const typeValue = async () => {
            const deadline = Date.now() + timeout;
            for (;;) {
                await input.click();
                await page.keyboard.down('Control');
                await page.keyboard.press('KeyA');
                await page.keyboard.up('Control');
                await page.keyboard.press('Backspace');
                if (value) {
                    await page.keyboard.sendCharacter(value);
                }
                const typed = await page.waitForFunction((el, v) => el.value === v, {timeout: helpers.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, input, value)
                    .then(() => true, () => false);
                if (typed) {
                    return;
                }
                if (Date.now() >= deadline) {
                    throw new Error(`setQuickFilter: the quick filter of "${appSelector}" shows "${await input.evaluate((el) => el.value)}" instead of "${value}"`);
                }
            }
        };

        // wait for the load of the grid on the screen with this search (not for a load started before)
        // NOTE: a load started before has the same filter if the search text doesn't change, e.g. the reload of the
        //       grid after an edit dialog loaded its record. When it ended while the text was typed, setQuickFilter
        //       returned right after enter - while the load of the search was still running: it disabled the edit
        //       action when it started (the selection stays) and cleared the selection when it ended. A double click
        //       on the selected row meanwhile opened no dialog. So only the loads started by the search (enter) count,
        //       and every load started while this helper watches the store has to be done.
        const loadId = await page.evaluate((sel, v) => {
            const appEl = document.querySelector(sel);
            const onScreen = (el) => { const rect = el.getBoundingClientRect(); return rect.width > 0 && rect.right > 0 && rect.bottom > 0; };
            const grid = window.Ext?.ComponentMgr.all.items.find((c) => c instanceof Tine.widgets.grid.GridPanel &&
                c.rendered && c.store && appEl?.contains(c.getEl().dom) && c.getEl().isVisible(true) && onScreen(c.getEl().dom));
            if (!grid) return null;
            const id = `e2eQuickFilterLoad${Date.now()}`;
            // searching: set before enter is pressed - loads started from then on are loads of the search
            // running: the options of the loads started since (the store passes the same object to beforeload and load)
            const state = window[id] = {searching: false, searchLoaded: false, done: false, running: new Set()};
            const searchLoads = new WeakSet();
            // for the state on a timeout
            window[`${id}Grid`] = grid;
            const onBeforeload = (store, options) => {
                state.running.add(options);
                if (state.searching) searchLoads.add(options);
            };
            const onLoad = (store, records, options) => {
                state.running.delete(options);
                if (searchLoads.has(options) && (!v
                    || JSON.stringify(options?.params?.filter ?? store.lastOptions?.params?.filter ?? '').includes(JSON.stringify(v).slice(1, -1)))) {
                    state.searchLoaded = true;
                }
                if (state.searchLoaded && !state.running.size) {
                    state.done = true;
                    grid.store.un('beforeload', onBeforeload);
                    grid.store.un('load', onLoad);
                }
            };
            grid.store.on('beforeload', onBeforeload);
            grid.store.on('load', onLoad);
            grid.store.on('exception', () => { state.done = true; }, null, {single: true});
            // a failed search (loadexception of the record proxy, the grid shows an error dialog)
            grid.store.on('loadexception', (proxy, type, error) => {
                window[`${id}Error`] = String(error?.message || error?.data?.message || JSON.stringify(error)).slice(0, 500);
                state.done = true;
            }, null, {single: true});
            return id;
        }, appSelector, value);
        if (!loadId) {
            throw new Error(`setQuickFilter: no grid shown in "${appSelector}"`);
        }

        const deadline = Date.now() + timeout;
        for (;;) {
            await typeValue();
            await page.evaluate((id) => { window[id].searching = true; }, loadId);
            await page.keyboard.press('Enter');
            // the load with the search - or a load started before replaced the text again: type it again
            const state = await page.waitForFunction((id, el, v) => (window[id].done && 'loaded') || (el.value !== v && 'replaced'),
                {timeout: Math.max(deadline - Date.now(), 1)}, loadId, input, value)
                .then((handle) => handle.jsonValue(), () => 'timeout');
            if (state === 'loaded') {
                const loadError = await page.evaluate((id) => window[`${id}Error`] ?? null, loadId);
                if (loadError !== null) {
                    throw new Error(`setQuickFilter: the grid of "${appSelector}" failed to load: ${loadError}`);
                }
                return;
            }
            if (state === 'timeout') {
                // what the grid shows instead (the quick filter, the filter of its last load, loading or not)
                const gridState = await page.evaluate((id, el) => {
                    const grid = window[`${id}Grid`];
                    return {
                        quickFilter: el.value,
                        lastLoadFilter: JSON.stringify(grid?.store?.lastOptions?.params?.filter ?? null).slice(0, 300),
                        records: grid?.store?.getCount(),
                        loading: !!grid?.grid?.loadMask?.el?.isMasked?.(),
                        searchLoaded: window[id]?.searchLoaded,
                        loadsRunning: window[id]?.running.size,
                    };
                }, loadId, input).catch((e) => e.message);
                throw new Error(`setQuickFilter: timed out after ${timeout}ms waiting for the grid store of "${appSelector}" to load with "${value}": ${JSON.stringify(gridState)}`);
            }
        }
    },

    /**
     * Clicks on the grid refresh button and waits until the grid is fully loaded again.
     *
     * Alias for refreshGridAndWaitForReady() to ensure compatibility with old tests.
     *
     * @param {puppeteer.Page} page - The page object to perform the actions on.
     * @param {string} appSelector - The selector of the current app, e.g. ".t-app-timetracker".
     * @param {number} timeout=TEST_TIMEOUT_GRID_UPDATED - Time in ms to wait for the grid to be updated.
     * @returns {Promise<void>}
     */
    formRefreshGrid: async function (page, appSelector, timeout = helpers.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')) {
        await helpers.refreshGridAndWaitForReady(page, appSelector, timeout);
    },

    /**
     * Ensures the filter toolbar (ftb) of an app is visible or hidden.
     * The toggle state is persisted server side, so the current state is checked before clicking.
     *
     * @param {Page} page - The Puppeteer page instance.
     * @param {string} appSelector - The selector of the current app, e.g. ".t-app-addressbook".
     * @param {Object} [options]
     * @param {boolean} [options.visible=true] - Whether the filter toolbar should be visible.
     * @param {number} [options.timeout=TEST_TIMEOUT_ACTIONABLE] - Time in ms to wait for the filter toolbar to become visible or hidden.
     * @returns {Promise<void>}
     */
    ensureFilterToolbarVisible: async function (page, appSelector, options) {
        helpers.assertNotAborted('ensureFilterToolbarVisible');

        const visible = options?.visible ?? true;
        const timeout = options?.timeout ?? helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
        const toggleSelector = `${appSelector} table.x-btn:has(.action_filter)`;
        const stateSelector = `${toggleSelector}${visible ? '.x-btn-pressed' : ':not(.x-btn-pressed)'}`;

        try {
            await page.waitForSelector(toggleSelector, {visible: true, timeout});
        } catch (err) {
            const error = new Error(`ensureFilterToolbarVisible: timed out after ${timeout}ms waiting for filter toolbar toggle "${toggleSelector}"`);
            error.cause = err;
            throw error;
        }

        if (!await page.$(stateSelector)) {
            await page.click(`${toggleSelector} button`);
            try {
                await page.waitForSelector(stateSelector, {timeout});
            } catch (err) {
                const error = new Error(`ensureFilterToolbarVisible: timed out after ${timeout}ms waiting for filter toolbar to become ${visible ? 'visible' : 'hidden'} (state "${stateSelector}")`);
                error.cause = err;
                throw error;
            }
        }
    },

    /**
     * Asserts that an <input> or <textarea> field shows the expected value (whitespace-trimmed).
     * Waits for the value, because ExtJS fills and reformats fields asynchronously (e.g. after loading a record
     * or on blur).
     *
     * @param {puppeteer.Page} page
     * @param {string} selector - Selector of the field, the first match is checked.
     * @param {string} expectedValue - Expected value.
     * @param {Object} [options] - Optional settings.
     * @param {number} [options.timeout=TEST_TIMEOUT_FORM_VALUE_CHANGED] - Max time in ms to wait for the value.
     * @returns {Promise<void>}
     */
    assertFormInputValue: async function (page, selector, expectedValue, options = {}) {
        helpers.assertNotAborted('assertFormInputValue');
        if (typeof expectedValue !== 'string') {
            throw new TypeError(`assertFormInputValue: expectedValue must be a string, got ${typeof expectedValue}`);
        }

        const timeout = options.timeout || helpers.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED');

        try {
            await page.waitForFunction((sel, exp) => {
                const el = document.querySelector(sel);
                return !!el && el.value.trim() === exp;
            }, {timeout}, selector, expectedValue);
        } catch (err) {
            const actual = await page.evaluate((sel) => {
                const el = document.querySelector(sel);
                return el ? el.value.trim() : null;
            }, selector).catch(() => null);
            const error = new Error(actual === null
                ? `assertFormInputValue: no element matches "${selector}" (waited ${timeout}ms)`
                : `assertFormInputValue: expected "${expectedValue}" in "${selector}", but got "${actual}" (waited ${timeout}ms)`);
            error.cause = err;
            throw error;
        }
    },
};

/**
 * Helpers used only by the lib itself (browser.js and the helpers above) - not part of `lib`, so tests can't
 * depend on them and they can be changed without touching tests. Same rule as above: no `this.<name>`.
 */
const internal = {
    /**
     * The screenshots of makeScreenshot() in light and dark mode (TEST_ALL_SCREENSHOT): <path>_light.png,
     * <path>_dark.png. The page gets the viewport (default TEST_RESOLUTION) unless the browser is connected.
     *
     * @param {puppeteer.Page} page
     * @param {Object} options - The options of page.screenshot(), with the path.
     * @param {Object|null} viewport - e.g. of TEST_SCREENSHOT_RESOLUTIONS
     * @returns {Promise<void>}
     */
    makeModeScreenshots: async function (page, options, viewport) {
        const basePath = options.path;

        // a page might still be rendering (e.g. a popup that just opened) - wait until tine has set
        // its color scheme class, otherwise the mode switch below has nothing to replace
        await page.waitForFunction(
            () => /(^|\s)(light|dark)-mode(\s|$)/.test(document.body.className),
            {timeout: helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}
        );

        // the mode switch must not leak into the rest of the test (e.g. a debug screenshot mid-test)
        const originalMode = await page.evaluate(
            () => document.body.className.match(/(light|dark)-mode/)[1]
        );
        const setMode = (m) => page.evaluate((m) => {
            document.body.className = document.body.className.replace(
                /(light|dark)-mode/,
                `${m}-mode`
            );
        }, m);

        try {
            for (const mode of modes) {
                const filePath = basePath.replace(
                    /(\.\w+)$/,
                    `_${mode}$1`
                );

                await setMode(mode);

                if (!internal.isConnectedBrowser()) {
                    await page.setViewport(viewport || helpers.getEnvJson('TEST_RESOLUTION'));
                }
                await page.waitForFunction(
                    (m) => document.body.className.includes(`${m}-mode`),
                    {timeout: helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
                    mode
                );

                await mkdirp(path.dirname(filePath));
                await page.screenshot({ ...options, path: filePath });
            }
        } finally {
            if (!page.isClosed()) {
                await setMode(originalMode);
            }
        }
    },

    /**
     * The path of a screenshot in a size of TEST_SCREENSHOT_RESOLUTIONS: the name of the size after "screenshots/"
     * (screenshots/Adressbuch/1.png -> screenshots/mobile/Adressbuch/1.png), else before the file name.
     *
     * @param {string} basePath
     * @param {string} name - e.g. "mobile"
     * @returns {string}
     */
    getResolutionPath: function (basePath, name) {
        const match = basePath.match(/^(.*?screenshots[\\/])(.*)$/);
        return match ? `${match[1]}${name}/${match[2]}` : path.join(path.dirname(basePath), name, path.basename(basePath));
    },

    /**
     * Copies the screenshots of makeModeScreenshots() (<path>_<mode>.png) to another path.
     *
     * @param {string} fromPath - path given to makeModeScreenshots()
     * @param {string} toPath
     * @returns {Promise<void>}
     */
    copyModeScreenshots: async function (fromPath, toPath) {
        await mkdirp(path.dirname(toPath));
        for (const mode of modes) {
            const withMode = (p) => p.replace(/(\.\w+)$/, `_${mode}$1`);
            await fs.promises.copyFile(withMode(fromPath), withMode(toPath));
        }
    },

    /**
     * The clip of page.screenshot() around the visible elements of the selectors (makeScreenshot() clipTo): the box
     * around all of them plus a padding, within the viewport.
     *
     * @param {puppeteer.Page} page
     * @param {string|string[]} selectors
     * @param {number} [padding=8]
     * @returns {Promise<{x: number, y: number, width: number, height: number}>}
     */
    getClip: async function (page, selectors, padding = 8) {
        const clip = await page.evaluate((selectors, padding) => {
            const boxes = selectors.flatMap((selector) => Array.from(document.querySelectorAll(selector)))
                .filter((el) => {
                    const style = getComputedStyle(el);
                    const rect = el.getBoundingClientRect();
                    return rect.width > 0 && rect.height > 0 && rect.right > 0 && rect.bottom > 0
                        && style.visibility !== 'hidden' && style.display !== 'none';
                })
                .map((el) => el.getBoundingClientRect());
            if (!boxes.length) {
                return null;
            }
            const left = Math.max(0, Math.min(...boxes.map((box) => box.left)) - padding);
            const top = Math.max(0, Math.min(...boxes.map((box) => box.top)) - padding);
            const right = Math.min(window.innerWidth, Math.max(...boxes.map((box) => box.right)) + padding);
            const bottom = Math.min(window.innerHeight, Math.max(...boxes.map((box) => box.bottom)) + padding);
            return {x: left, y: top, width: right - left, height: bottom - top};
        }, [].concat(selectors), padding);
        if (!clip) {
            throw new Error(`makeScreenshot: no visible element for clipTo ${JSON.stringify(selectors)}`);
        }
        return clip;
    },

    /**
     * Is a menu, a combo list, a date picker or a tooltip open (Ext, bootstrap dropdowns)?
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<boolean>}
     */
    hasOpenOverlay: async function (page) {
        return page.evaluate(() => Array.from(document.querySelectorAll(
            '.x-menu, .x-combo-list, .x-date-menu, .x-tip, .dropdown-menu.show'
        )).some((el) => {
            const rect = el.getBoundingClientRect();
            const style = getComputedStyle(el);
            return rect.width > 0 && rect.height > 0 && rect.right > 0 && rect.bottom > 0
                && style.visibility !== 'hidden' && style.display !== 'none';
        }));
    },

    /**
     * Waits until the page has its viewport and its layout doesn't change anymore (e.g. after page.setViewport(): Ext
     * lays out the window after its resize event, buffered): the sizes of the panels, toolbars and grids didn't
     * change for 300 ms. Doesn't fail - a screenshot of a layout that keeps changing is better than none.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    waitForStableLayout: async function (page) {
        const viewport = page.viewport();
        try {
            await page.waitForFunction((width) => {
                if (width && window.innerWidth !== width) {
                    return false;
                }
                const sizes = Array.from(document.querySelectorAll('.x-panel, .x-toolbar, .x-grid3, .x-window'))
                    .filter((el) => el.offsetParent !== null)
                    .map((el) => `${el.offsetWidth}x${el.offsetHeight}`).join();
                const signature = `${window.innerWidth}x${window.innerHeight}:${sizes}`;
                if (window.e2eLayoutSignature !== signature) {
                    window.e2eLayoutSignature = signature;
                    window.e2eLayoutSince = Date.now();
                    return false;
                }
                return Date.now() - window.e2eLayoutSince >= 300;
            }, {timeout: helpers.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), polling: 50}, viewport?.width);
        } catch (err) {
            console.warn(`waitForStableLayout: the layout of ${page.url()} didn't settle: ${err.message}`);
        }
    },

    /**
     * Waits for a file to be downloaded in the specified directory and returns the filename.
     * It checks for the presence of a file that does not have the '.crdownload' extension, which indicates an ongoing download in Chrome.
     *
     * TODO: This method is not tested.
     * It is only called in browser.js -> download() and that method is not called right now.
     *
     * @param fs - The file system module to read the directory contents.
     * @param {string} downloadPath - The path to the directory where the file is being downloaded.
     * @param {number} timeout - Number of milliseconds to wait for the file being fully downloaded.
     * @returns {Promise<string>} A promise that resolves to the filename of the downloaded file.
     */
    waitForFileToDownload: async function (fs, downloadPath, timeout = helpers.getEnvInt('TEST_TIMEOUT_DOWNLOAD')) {
        helpers.assertNotAborted('waitForFileToDownload');

        const startTime = Date.now();
        const POLL_INTERVAL = 500;

        console.log('Waiting to download file...');

        while (true) {
            const files = fs.readdirSync(downloadPath);
            const filename = files[0];

            if (filename && !filename.endsWith('.crdownload')) {
                return filename;
            }

            if (Date.now() - startTime > timeout) {
                throw new Error(`Download timed out after ${timeout}ms in ${downloadPath}`);
            }

            // This setTimeout() call is actually necessary.
            await new Promise(resolve => setTimeout(resolve, POLL_INTERVAL));
        }
    },

    /**
     * Describes a request for error messages: the method of json api requests (they all go to index.php), the url
     * otherwise, and since when it is running.
     *
     * @param {puppeteer.HTTPRequest} request
     * @param {number} start - timestamp of the request
     * @returns {string}
     */
    describeRequest: function (request, start) {
        let name = request.url();
        try {
            name = JSON.parse(request.postData() || '').method || name;
        } catch (e) {
            // no json api request
        }
        return `${name} (${((Date.now() - start) / 1000).toFixed(1)}s)`;
    },

    /**
     * Races a wait promise against the page-error abort signal. If an uncaught
     * page error is recorded while the wait is in progress, the returned promise
     * rejects immediately with the recorded error(s) instead of waiting for the
     * wait to time out.
     *
     * @param {Promise<*>} waitPromise - The wait to race against the page error.
     * @param {string} context - Label used in the error message.
     * @returns {Promise<*>}
     */
    raceWithPageError: async function (waitPromise, context) {
        if (!helpers.getEnvBool('TEST_THROW_ON_PAGE_ERROR')) {
            return waitPromise;
        }
        return Promise.race([
            waitPromise,
            pageErrors.onAbort().then(() => {
                throw new Error(`${context}: uncaught page error(s) occurred:\n${pageErrors.format()}`);
            })
        ]);
    },

    /**
     * Like clickOnElementWithLabel(), but checks that the click (with clickCount 2: the double click) reached an element
     * with the label - and clicks again if it didn't (at most twice).
     *
     * A click whose element moves between mouse down and mouse up (e.g. its toolbar is laid out again while the app
     * loads) reaches no element: the browser fires no click event. The CI showed such clicks on "Konto hinzufügen": the
     * button was pressed, no window opened, and the focus was not on the button. A click that reached the element is
     * never repeated (it may have opened a window that is still loading).
     *
     * @param {puppeteer.Page} page
     * @param {string} selector - CSS selector to search within
     * @param {string} label - Exact textContent to match (whitespace-normalized)
     * @param {Object} [options] - see clickOnElementWithLabel()
     * @returns {Promise<Object>} what the (last) click reached: {landed, events, target}
     */
    clickOnElementWithLabelChecked: async function (page, selector, label, options) {
        const eventName = options?.clickCount === 2 ? 'dblclick' : 'click';
        const target = (label || '').replace(/\s+/g, ' ').trim();
        for (let attempt = 1; ; attempt++) {
            // records the click events (in the capture phase, before any handler can stop them)
            await page.evaluate((sel, lab, eventName) => {
                const norm = (s) => (s || '').replace(/\s+/g, ' ').trim();
                // the clickable element around the label: a click on its icon reaches the button too (e.g. the icon of
                // an Ext button lies over the center of its text element), a click on its layout cell doesn't
                // NOTE: the outer element first - the text element of an Ext button is a <button> itself
                const clickable = (el) => el.closest('table.x-btn') || el.closest('.x-grid3-row') || el.closest('.x-menu-item')
                    || el.closest('button, a, [role=button]') || el;
                if (window.__e2eClickCheckListener) {
                    document.removeEventListener(window.__e2eClickCheckListener.eventName, window.__e2eClickCheckListener, true);
                }
                const check = window.__e2eClickCheck = {landed: false, events: 0, target: null};
                const listener = (e) => {
                    check.events++;
                    if (Array.from(document.querySelectorAll(sel)).some((el) => norm(el.textContent) === lab && clickable(el).contains(e.target))) {
                        check.landed = true;
                    } else {
                        const el = e.target;
                        check.target = el?.tagName ? `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${[...el.classList].join('.')}` : String(el);
                    }
                };
                listener.eventName = eventName;
                window.__e2eClickCheckListener = listener;
                document.addEventListener(eventName, listener, true);
            }, selector, target, eventName);

            await helpers.clickOnElementWithLabel(page, selector, label, options);

            const check = await page.evaluate(() => window.__e2eClickCheck).catch(() => ({landed: null, events: null}));
            // landed, or the page changed (e.g. reloaded, closed): nothing to repeat
            if (check?.landed !== false || attempt > 2) {
                return check;
            }
            simpleConsole.log(magenta(`clickOnElementWithLabelChecked: the ${eventName} on "${label}" didn't reach it `
                + `(${check.events} event(s), target: ${check.target || 'none'}) - clicking again`));
        }
    },

    /**
     * an error of puppeteer because its page / target was closed during the call (e.g. by the click itself)
     *
     * @param {Error} err
     * @returns {boolean}
     */
    isTargetClosedError: function (err) {
        return err?.name === 'TargetCloseError' || /Target closed|Session closed/i.test(String(err?.message));
    },

    /**
     * Blocks the requests of the version check of tine (Tine.widgets.VersionCheck) on the page.
     *
     * The main window loads a script from versioncheck.tine20.net on every load (config versionCheck, on in the
     * release branches). The tests must not depend on an external server: if it answers slowly or not at all (e.g.
     * without internet access), the network of the page doesn't get idle and waitForAppReady() times out already at
     * the login. Blocked, tine behaves as if the server can't be reached: no message about a new version.
     * The request handler resolves the requests cooperatively (with a priority), so tests can add own request
     * handlers. Idempotent.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    blockVersionCheck: async function (page) {
        if (versionCheckBlockedPages.has(page)) {
            return;
        }
        versionCheckBlockedPages.add(page);
        await page.setRequestInterception(true);
        page.on('request', request => {
            // e.g. resolved by a request handler of a test without a priority
            if (['disabled', 'already-handled'].includes(request.interceptResolutionState().action)) {
                return;
            }
            if (isVersionCheckRequest(request)) {
                request.abort('blockedbyclient', DEFAULT_INTERCEPT_RESOLUTION_PRIORITY);
            } else {
                request.continue(request.continueRequestOverrides(), DEFAULT_INTERCEPT_RESOLUTION_PRIORITY);
            }
        });
    },

    /**
     * Initializes expect-puppeteer with default options.
     * Sets a default timeout for all expect-puppeteer actions (see TEST_TIMEOUT_DEFAULT).
     *
     * @param {function} setDefaultOptions - The function to set default options for expect-puppeteer.
     * @returns void
     */
    initExpect: function (setDefaultOptions) {
        setDefaultOptions({timeout: helpers.getEnvInt('TEST_TIMEOUT_DEFAULT')});
    },

    /**
     * Launches the Puppeteer browser with specified options and returns the browser instance.
     *
     * @returns {Promise<puppeteer.Browser>}
     */
    launchBrowser: async function () {
        if (internal.isConnectedBrowser()) {
            return await internal.connectBrowser();
        }

        if (internal.isFirefox()) {
            const browser = await puppeteer.launch({
                browser: 'firefox',
                // PUPPETEER_EXECUTABLE_PATH of the e2e image points to chromium, so firefox needs its own path
                executablePath: helpers.getEnvStr('TEST_FIREFOX_EXECUTABLE_PATH', {skipValidation: true})
                    || (fs.existsSync('/usr/bin/firefox-esr') ? '/usr/bin/firefox-esr' : undefined),
                headless: helpers.getEnvStr('TEST_MODE') !== 'debug',
                defaultViewport: helpers.getEnvJson('TEST_RESOLUTION'),
                acceptInsecureCerts: true,
                extraPrefsFirefox: {
                    'intl.accept_languages': 'de-DE,de',
                    // edit dialogs open as popups
                    'dom.disable_open_during_load': false,
                },
            });
            await internal.aliasBidiClassesForExpectPuppeteer(browser);
            return browser;
        }

        const args = [
            '--lang=de-DE,de',
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage',
            '--disable-popup-blocking',
            '--ignore-certificate-errors',
            '--start-maximized'
        ];

        const opts = {
            headless: helpers.getEnvStr('TEST_MODE') !== 'debug',
            //ignoreDefaultArgs: ['--enable-automation'],
            //slowMo: 250,
            defaultViewport: helpers.getEnvJson('TEST_RESOLUTION'),
            args: args
        };

        if (process.platform === 'darwin') {
            opts.executablePath = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
        }

        return await puppeteer.launch(opts);
    },

    /**
     * expect-puppeteer (11.0.0, the latest) recognizes pages, frames and element handles by their CDP class names
     * only ("BidiPage is not supported"). Its matchers use the generic puppeteer API, which works with Firefox (WebDriver
     * BiDi) as well - so the BiDi classes get the names it expects. Only class names (e.g. in error messages) change.
     *
     * @param {puppeteer.Browser} browser
     * @returns {Promise<void>}
     */
    aliasBidiClassesForExpectPuppeteer: async function (browser) {
        const page = (await browser.pages())[0] || await browser.newPage();
        const handle = await page.$('html');
        const aliases = [
            [page.constructor, 'CdpPage'],
            [page.mainFrame().constructor, 'CdpFrame'],
            [handle?.constructor, 'CdpElementHandle'],
        ];
        await handle?.dispose();
        for (const [cls, name] of aliases) {
            if (cls && cls.name.startsWith('Bidi')) {
                Object.defineProperty(cls, 'name', {value: name});
            }
        }
    },

    /**
     * Firefox (WebDriver BiDi) serializes every argument of console messages for the test runner - debug logs of large
     * objects (e.g. 'initComponent: app: ' of every edit dialog) take seconds there: an edit dialog needed ~17 s instead
     * of ~3 s. In Firefox the log priority of the client is lowered to INFO, for this window and (via the localStorage,
     * see tineInit.js) for the popups opened later - unless LOGLEVEL asks for debug output.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    quietClientLogInFirefox: async function (page) {
        // same default as proxyConsole()
        if (!internal.isFirefox() || helpers.getEnvInt('LOGLEVEL', {defaultValue: priorities['INF']}) >= priorities['DEB']) {
            return;
        }
        await page.evaluate((prio) => {
            window.localStorage.setItem('Tine.log.prio', String(prio));
            window.Tine?.log?.setPrio?.(prio);
        }, priorities['INF']);
    },

    /**
     * Returns true if the tests run in Firefox (TEST_BROWSER=firefox) instead of Chrome.
     *
     * @returns {boolean}
     */
    isFirefox: function () {
        return helpers.getEnvStr('TEST_BROWSER', {skipValidation: true}) === 'firefox';
    },

    /**
     * Returns true if the tests use an already running browser (TEST_BROWSER_URL) instead of launching one.
     *
     * @returns {boolean}
     */
    isConnectedBrowser: function () {
        return !!helpers.getEnvStr('TEST_BROWSER_URL', {skipValidation: true});
    },

    /**
     * Connects to the running browser given by TEST_BROWSER_URL (e.g. http://127.0.0.1:9222).
     * browser.close() only disconnects, so the browser and its final state stay visible.
     *
     * @returns {Promise<puppeteer.Browser>}
     */
    connectBrowser: async function () {
        let browser;
        try {
            browser = await puppeteer.connect({
                browserURL: helpers.getEnvStr('TEST_BROWSER_URL'),
                defaultViewport: null
            });
        } catch (err) {
            throw new Error(`Failed to connect to browser via ${helpers.getEnvStr('TEST_BROWSER_URL')}\nIs Chrome browser with remote debugging started?`);
        }
        browser.close = browser.disconnect.bind(browser);
        return browser;
    },

    /**
     * Returns the first tab showing TEST_URL of a connected browser (no popup window), or a new tab.
     * Popup windows of TEST_URL left by a former run are closed.
     * Cookies and storage of TEST_URL are cleared, so the test starts logged out.
     *
     * @param {puppeteer.Browser} browser
     * @returns {Promise<puppeteer.Page>}
     */
    getConnectedPage: async function (browser) {
        const testUrl = helpers.getEnvStr('TEST_URL');
        const pages = await browser.pages();

        // popup windows of tine (edit dialogs) have the same URL, a former run may have left some open: close them,
        // and only reuse a tab that is no popup (popups have an opener)
        const isPopup = p => !!p.target().opener();
        await Promise.all(pages.filter(p => p.url().startsWith(testUrl) && isPopup(p)).map(p => p.close()));
        const page = pages.find(p => !p.isClosed() && p.url().startsWith(testUrl) && !isPopup(p)) || await browser.newPage();

        const session = await page.createCDPSession();
        await session.send('Storage.clearDataForOrigin', {
            origin: new URL(testUrl).origin,
            storageTypes: 'cookies,local_storage,session_storage,indexeddb,cache_storage,service_workers'
        });
        await session.detach();
        await page.bringToFront();

        return page;
    },

    /**
     * Creates a new page in the browser and configures it with necessary settings.
     * Sets up console logging, blocks the version check, HTTP headers, viewport size, and optional authentication.
     *
     * @param {puppeteer.Browser} browser - The Puppeteer browser instance to create the page in.
     * @param {Object} [auth] - Optional authentication credentials for HTTP authentication.
     * @param {string} auth.username - The username for HTTP authentication.
     * @param {string} auth.password - The password for HTTP authentication.
     * @returns {Promise<puppeteer.Page>} A promise that resolves to the configured page object.
     */
    createConfiguredPage: async function (browser, {auth} = {}) {
        helpers.assertNotAborted('createConfiguredPage');

        if (!browser) {
            throw new Error('createConfiguredPage: browser is not initialized');
        }
        const connected = internal.isConnectedBrowser();
        const page = connected ? await internal.getConnectedPage(browser) : await browser.newPage();
        await helpers.proxyConsole(page);
        await internal.blockVersionCheck(page);

        await page.setExtraHTTPHeaders({
            'Accept-Language': 'de'
        });

        if (!connected) {
            await page.setViewport(helpers.getEnvJson('TEST_RESOLUTION'));
        }
        if (auth) {
            await page.authenticate(auth);
        }

        // Simulate slow network and CPU throttling.
        await internal.applyThrottling(page, {mode: 'main', displayInfo: 'Main Page'});

        return page;
    },

    /**
     * Switches the browser language to German if not already set and if running in debug mode
     * (TEST_MODE=debug or connected to a running Chrome via TEST_BROWSER_URL).
     *
     * @param {puppeteer.Page} page - The page object to perform the language switch on.
     * @returns {Promise<void>} A promise that resolves when the language switch is complete.
     */
    switchToGermanIfNeeded: async function (page) {
        helpers.assertNotAborted('switchToGermanIfNeeded');

        // TEST_BROWSER_URL implies debug mode: the running Chrome may have any UI language
        const debugMode = helpers.getEnvStr('TEST_MODE') === 'debug' || internal.isConnectedBrowser();
        if (debugMode && helpers.getEnvStr('TEST_BROWSER_LANGUAGE') !== 'de') {
            console.log('switching to German');
            const langSelector = '#langChooser input[type=text]';
            await page.waitForSelector(langSelector, {visible: true});
            await page.click(langSelector);
            await expectPuppeteer(page).toClick('.x-combo-list-item', {text: 'Deutsch [de]'});
            await page.waitForFunction(() => !document.querySelector('.x-combo-list'), {timeout: 5000}).catch(() => {});
            await page.waitForSelector(langSelector, {visible: true, timeout: 10000});
        }
    },

    /**
     * Performs the login action on the given page using the provided user credentials.
     *
     * @param {puppeteer.Page} page - The page object to perform the login on.
     * @param {Object} credentials - An object containing the username and password for login.
     * @param {string} credentials.user - The username for login.
     * @param {string} credentials.pass - The password for login.
     * @returns {Promise<void>} A promise that resolves when the login process is complete.
     */
    login: async function (page, { user, pass }) {
        helpers.assertNotAborted('login');

        await page.waitForSelector('input[name=username]', { timeout: helpers.getEnvInt('TEST_TIMEOUT_CONTENT_READY') });
        await page.focus('input[name=username]');
        await page.waitForFunction(() => {
            const el = document.querySelector('input[name=username]');
            return !!el && document.activeElement === el && !el.disabled && !el.readOnly;
        }, { timeout: 10000 });

        await expectPuppeteer(page).toFill('input[name=username]', user, { delay: defaultTypingDelay });
        await expectPuppeteer(page).toFill('input[name=password]', pass, { delay: defaultTypingDelay });
        await expectPuppeteer(page).toClick('button', { text: 'Anmelden' });
    },

    /**
     * Applies network and CPU throttling to the given page based on the provided environment variables.
     *
     * @param {puppeteer.Page} page - The page to apply throttling to.
     * @param {Object} opts
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {string} [opts.mode='main']
     * @param {string} [opts.displayInfo='']
     * @returns {Promise<void>} A promise that resolves when the throttling has been applied.
     */
    applyThrottling: async function (page, opts) {
        helpers.assertNotAborted('applyThrottling');

        opts = { mode: 'main', displayInfo: '', ...opts };

        // Object representing the network conditions to apply (see TEST_NETWORK_CONDITIONS_*), or null to skip network throttling.
        const envNetwork = helpers.getEnvJson(`TEST_NETWORK_CONDITIONS_${opts.mode.toUpperCase()}`, {defaultValue: null, skipValidation: true});

        // Number representing the CPU throttling rate to apply (see TEST_CPU_THROTTLING_RATE_*), or 0 to skip CPU throttling.
        const envCpuThrottling = helpers.getEnvInt(`TEST_CPU_THROTTLING_RATE_${opts.mode.toUpperCase()}`, {skipValidation: true});

        if (!envNetwork && !envCpuThrottling) {
            return;
        }

        const DEFAULT_THROUGHPUT = 10 * 1024 * 1024; // 10 MB/s
        const DEFAULT_LATENCY = 20;

        let client;
        try {
            client = await page.createCDPSession();
        } catch (err) {
            console.warn('applyThrottling: could not create CDP session — skipping throttling', err);
            return;
        }

        if (opts.displayInfo) { console.log(`applyThrottling info: ${opts.displayInfo}`); }

        if (envNetwork) {
            if (typeof envNetwork !== 'object' || !['offline', 'downloadThroughput', 'uploadThroughput', 'latency'].some(k => k in envNetwork)) {
                console.warn('applyThrottling: env network conditions is not an object or keys are incorrect - skipping network emulation', envNetwork);
                return;
            }
            // If offline, set values to 0; otherwise use parsed numbers.
            const offline = !!envNetwork.offline;
            const download = offline ? 0 : internal.safeNumber(envNetwork.downloadThroughput, DEFAULT_THROUGHPUT);
            const upload = offline ? 0 : internal.safeNumber(envNetwork.uploadThroughput, DEFAULT_THROUGHPUT);
            const latency = offline ? 0 : internal.safeNumber(envNetwork.latency, DEFAULT_LATENCY);

            if (offline || (Number.isFinite(download) && Number.isFinite(upload))) {
                if (offline) {
                    console.log('applyThrottling: offline network conditions');
                } else {
                    console.log(`applyThrottling: network throttling: ${download} B/s (${Math.round(download / 1024)} kB/s) down, ${upload} B/s (${Math.round(upload / 1024)} kB/s) up, ${latency} ms latency`);
                }

                try {
                    await client.send('Network.enable');
                    await client.send('Network.emulateNetworkConditions', {
                        offline: offline,
                        downloadThroughput: download,
                        uploadThroughput: upload,
                        latency: latency
                    });
                } catch (err) {
                    console.warn('applyThrottling: error applying network emulation - continuing', err);
                }
            } else {
                console.warn('applyThrottling: network config missing numeric download/upload and not offline - skipping network emulation', envNetwork);
            }
        }

        if (envCpuThrottling != null) {
            const rate = internal.safeNumber(envCpuThrottling);
            if (rate >= 1) {
                try {
                    await client.send('Emulation.setCPUThrottlingRate', {rate: rate});
                    console.log(`applyThrottling: CPU throttling: ${rate}x slowdown`);
                } catch (err) {
                    console.warn('applyThrottling: error applying CPU throttling', err);
                }
            } else {
                console.warn('applyThrottling: env CPU throttling value invalid or <1 - skipping', envCpuThrottling);
            }
        }
    },

    /**
     * Retrieves an environment variable and parses it according to the specified type.
     * Supports 'int', 'bool', 'string', 'json' and 'auto' (default) types.
     * Undefined environment variables or parsing failures will return the default value.
     *
     * NOTE: The classic usage process.env[VAR_NAME] still works fine.
     *
     * @param {string} envName - The name of the environment variable to retrieve.
     * @param {Object} [opts] - Optional settings for parsing the environment variable.
     * @param {string} [opts.type='auto'] - The type to parse the environment variable as ('int', 'bool', 'string', 'json' or 'auto').
     * @param {*} [opts.defaultValue=null] - The default value to return if the environment variable is not set or cannot be parsed.
     * @param {boolean} [opts.skipValidation=false] - Skips the existence/type validation of the env variable.
     * @returns {*} The parsed environment variable value, or the default value if not set or invalid.
     */
    baseGetEnv: function (envName, opts = {}) {
        const {type = 'auto', defaultValue = null, skipValidation = false} = opts;

        if (!skipValidation) {
            if (typeof envName !== 'string' || envName.length === 0 || process.env[envName] === undefined) {
                console.warn(`baseGetEnv: variable "${envName}" is not valid, returning default value: ${defaultValue} (type=${typeof defaultValue})`);
                return defaultValue;
            }
        }

        const rawValue = process.env[envName];
        if (rawValue === undefined || rawValue === null) return defaultValue;

        const strValue = String(rawValue).trim();

        if (type === 'int') {
            return Number.isFinite(parseInt(strValue, 10)) ? parseInt(strValue, 10) : defaultValue;
        }
        if (type === 'bool') {
            if (['1', 'true', 'yes', 'on'].includes(strValue.toLowerCase())) return true;
            if (['0', 'false', 'no', 'off'].includes(strValue.toLowerCase())) return false;
            return defaultValue;
        }
        if (type === 'string') {
            return strValue;
        }
        if (type === 'json') {
            try {
                return JSON.parse(strValue);
            } catch {
                return defaultValue;
            }
        }
        // type = auto
        return strValue;
    },

    /**
     * Safely converts a value to a number, and returns fallback value if conversion fails or value is not finite.
     * Supports converting hex to decimal, parsing strings with whitespaces and numbers with units (e.g. '10ms' -> 10).
     *
     * @param {*} v - The value to convert to a number.
     * @param {number} [fallback=0] - The value to return if the conversion fails or if the value is not finite.
     * @returns {number} The converted number, or the fallback value if conversion fails or if the value is not finite.
     */
    safeNumber: function (v, fallback = 0) {
        if (v == null) return fallback;

        if (typeof v === 'number') return Number.isFinite(v) ? v : fallback;

        const n = Number(v);
        if (Number.isFinite(n)) return n;

        if (typeof v === 'string') {
            const s = v.trim();
            if (s === '') return fallback;
            const f = parseFloat(s);
            return Number.isFinite(f) ? f : fallback;
        }
        return fallback;
    },

    /**
     * Helper to avoid race condition when interacting with ExtJS DurationSpinner element.
     * Call thawDurationSpinnerReformat() to restore the original behavior.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<boolean>} true if the patch was applied by this call
     */
    freezeDurationSpinnerReformat: async function (page) {
        helpers.assertNotAborted('freezeDurationSpinnerReformat');

        return page.evaluate(() => {
            const proto = Ext.ux.form.DurationSpinner.prototype;
            if (proto._originalGetValue) {
                return false; // already frozen
            }
            proto._originalGetValue = proto.getValue;
            proto.getValue = function() {
                let value = Ext.ux.form.DurationSpinner.superclass.getValue.call(this);
                value = Ext.ux.form.DurationSpinner.parse(value, this.baseUnit);
                if (value === NaN) {
                    this.markInvalid(i18n._('Not a valid time'));
                    return;
                }
                // Side effect intentionally omitted during freeze.
                return value;
            };
            return true;
        });
    },

    /**
     * Restores original DurationSpinner behavior which was changed by freezeDurationSpinnerReformat().
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    thawDurationSpinnerReformat: async function (page) {
        helpers.assertNotAborted('thawDurationSpinnerReformat');

        return page.evaluate(() => {
            const proto = Ext.ux.form.DurationSpinner.prototype;
            if (proto._originalGetValue) {
                proto.getValue = proto._originalGetValue;
                delete proto._originalGetValue;
            }
        });
    },
};

export {internal};
export default helpers;
