import helpers, {internal} from './browser.helpers.js';
import { expect as expectPuppeteer } from 'expect-puppeteer';
import { setDefaultOptions } from 'expect-puppeteer';
import dotenv from 'dotenv';
dotenv.config();

import path from 'path';
import { fileURLToPath } from 'url';
import { mkdirp } from 'mkdirp';
import fs from 'fs';

// TODO: Cleanup the created content from every test when it fails, maybe using database queries directly?
// TODO: Replace remaining magic timeout numbers with env variables.

export default {
    /**
     * Opens the browser, navigates to tine website, logs in and optionally opens the specified
     * app and module.
     * Switches the browser language to German if not already set.
     * Waits for all loading indicators to disappear.
     *
     * @param {string} app optional app to open after login: its title in the app menu, e.g. 'Zeiterfassung'
     * @param {string} module optional module to open after login (requires app): the exact text of the module in
     *                        the west panel of that app, e.g. 'Stundenzettel' (waits until it is selected and loaded)
     * @returns {Promise<void>}
     */
    getBrowser: async function (app, module) {
        internal.initExpect(setDefaultOptions);

        // Assign the global variables.
        global.browser = await internal.launchBrowser();
        global.page = await internal.createConfiguredPage(global.browser);
        const page = global.page;

        await this.gotoBrowserPage(page);
        await internal.switchToGermanIfNeeded(page);
        await internal.quietClientLogInFirefox(page);

        await internal.login(page, {
            user: this.getEnvStr('TEST_USERNAME'),
            pass: this.getEnvStr('TEST_PASSWORD')
        });

        await this.waitForPageHeader(page);

        // Close modal dialogs which are blocking the menu button, and wait for the DOM to calm down.
        await this.closeModalDialogs(page);
        await this.waitForAppReady(page);

        if (app) {
            // Open App menu and click on desired menu item.
            await this.openAppMenu(page);
            await expectPuppeteer(page).toClick('div.application-menu-item__text', {text: app});

            await this.closeModalDialogs(page);
            await this.waitForAppReady(page);

            // Make sure the app is loaded and we got the right one.
            await expectPuppeteer(page).toMatchElement('title', {
                text: `${this.getEnvStr('TEST_BRANDING_TITLE')} - ${app}`,
                timeout: this.getEnvInt('TEST_TIMEOUT_CONTENT_READY')
            });
        }
        if (app && module) {
            // Auto-detect app class and select the desired module.
            const timeout = this.getEnvInt('TEST_TIMEOUT_CONTENT_READY');
            let appClass;
            try {
                appClass = await page.waitForFunction((title) => {
                    const active = Tine.Tinebase.MainScreen?.getActiveApp();
                    return active?.getTitle() === title ? `t-app-${active.appName.toLowerCase()}` : false;
                }, {timeout}, app).then((handle) => handle.jsonValue());
            } catch (err) {
                throw new Error(`getBrowser: the active app is not "${app}" after ${timeout}ms`, {cause: err});
            }

            const westSelector = `.${appClass} .tine-mainscreen-centerpanel-west`;
            await this.clickOnElementWithLabel(page, `${westSelector} .x-tree-node a span`, module);
            try {
                await page.waitForFunction((sel, label) => Array.from(document.querySelectorAll(`${sel} .x-tree-selected`))
                    .some((node) => node.textContent.replace(/\s+/g, ' ').trim() === label),
                {timeout}, westSelector, module);
            } catch (err) {
                throw new Error(`getBrowser: module "${module}" of "${app}" is not selected after ${timeout}ms`, {cause: err});
            }
            await this.waitForAppReady(page);
        }
    },

    /**
     * Opens the browser, navigates to the setup page, and logs in with setup credentials.
     * Switches the browser language to German if not already set.
     * Waits for all loading indicators to disappear.
     *
     * @returns {Promise<void>} A promise that resolves when the setup process is complete.
     */
    getSetup: async function () {
        internal.initExpect(setDefaultOptions);

        // Assign the global variables.
        global.browser = await internal.launchBrowser();
        global.page = await internal.createConfiguredPage(global.browser,{
            auth: {
                username: this.getEnvStr('HTACCESS_USERNAME'),
                password: this.getEnvStr('HTACCESS_PASSWORD')
            }
        });
        const page = global.page;

        await this.gotoBrowserPage(page, this.getEnvStr('TEST_URL') + '/setup.php');
        await internal.switchToGermanIfNeeded(page);
        await internal.quietClientLogInFirefox(page);

        await internal.login(page, {
            user: this.getEnvStr('SETUP_USERNAME'),
            pass: this.getEnvStr('SETUP_PASSWORD')
        });

        await this.waitForAppReady(page);
    },

    gotoBrowserPage: async function (page, url = this.getEnvStr('TEST_URL')) {
        const response = await page.goto(url, {waitUntil: 'domcontentloaded', timeout: this.getEnvInt('TEST_TIMEOUT_BROWSER')});
        if (response && !response.ok()) {
            throw new Error(`Failed to load ${url}: HTTP ${response.status()} ${response.statusText()}`);
        }
        await this.waitForElement(page, 'body');
        try {
            await expectPuppeteer(page).toMatchElement('title', {text: this.getEnvStr('TEST_BRANDING_TITLE')});
        } catch (error) {
            const message = await page.$eval('.modal.vue-message-box.show', (el) => el.innerText).catch(() => null);
            throw message ? new Error(`tine shows an error instead of the login: ${message}`) : error;
        }
    },

    /**
     * Closes all open pages of the current browser and then the browser itself.
     * When the browser was already running (TEST_BROWSER_URL is set), the browser will not close but only disconnect from the running e2etest.
     *
     * TODO: Find out why sometimes this error appears: "Could not close all open browser pages, error: ProtocolError: Protocol error (Target.closeTarget): No target with given id found"
     *
     * @returns {Promise<void>}
     */
    closeBrowser: async function () {
        if (global.browser) {
            try {
                // Close all pages to ensure clean shutdown, except when the browser was already running (TEST_BROWSER_URL is set).
                if (!internal.isConnectedBrowser()) {
                    const pages = await global.browser.pages();
                    await Promise.all(pages.map(p => p.close()));
                }
            } catch (error) {
                console.warn(`Could not close all open browser pages, error: ${error}`);
            } finally {
                // Close the browser instance.
                // Note: When TEST_BROWSER_URL is set, the browser will not close but only disconnect from the running e2etest.
                await global.browser.close();
            }
        }
    },

    /**
     * Downloads a file by clicking the specified selector and returns the path to the downloaded file.
     * The file will be downloaded to a temporary directory created for each download.
     *
     * TODO: This method is not tested.
     * The only call is in src/test/Felamimail/message.test.js -> test.skip('download attachments')
     *
     * @param {puppeteer.Page} page - The page object to perform the download on.
     * @param {string} selector - The selector of the element to click for initiating the download.
     * @param {Object} [option] - Optional options for the click action.
     * @returns {Promise<string>} A promise that resolves to the path of the downloaded file.
     */
    download: async function (page, selector, option = {}) {
        helpers.assertNotAborted('download');

        const __filename = fileURLToPath(import.meta.url);
        const __dirname = path.dirname(__filename);
        const { v1: uuidv1 } = await import('uuid');
        const downloadPath = path.resolve(__dirname, 'download', uuidv1());
        mkdirp(downloadPath);
        console.log('Downloading file to:', downloadPath);

        let client;
        try {
            client = await page.createCDPSession();
        } catch (err) {
            console.error('download: could not create CDP session — cannot proceed with download', err);
            throw new Error('Failed to create CDP session for download');
        }
        const downloadBehaviorConfig = {
            behavior: 'allow',
            downloadPath: downloadPath
        };
        await client.send('Page.setDownloadBehavior', downloadBehaviorConfig);
        await expectPuppeteer(page).toClick(selector, option);
        let filename = await internal.waitForFileToDownload(fs, downloadPath);
        return path.resolve(downloadPath, filename);
    },

    /**
     * Uploads a file into an input element of type "file", like a user choosing it in the file dialog.
     *
     * Puppeteer's ElementHandle.uploadFile() only passes the path to Chrome, which reads the file from its own file
     * system. With TEST_BROWSER_URL Chrome runs on another machine (e.g. the host, while the tests run in a
     * container), where that path doesn't exist and the upload fails. Then the file is read here and handed to the
     * input as a File object instead (DataTransfer), followed by the input and change events of a file selection.
     *
     * @param {puppeteer.Page} page - The page object to perform the file upload on.
     * @param {string} file - The path to the file that should be uploaded (relative to tests/e2etests).
     * @param {string} [selector='input[type=file]'] - The file input (first match).
     * @returns {Promise<void>} A promise that resolves when the file has been set for upload.
     */
    uploadFile: async function (page, file, selector = 'input[type=file]') {
        helpers.assertNotAborted('uploadFile');

        const inputUploadHandle = await page.waitForSelector(selector);

        if (!internal.isConnectedBrowser()) {
            await inputUploadHandle.uploadFile(file);
            return;
        }

        const types = {'.txt': 'text/plain', '.csv': 'text/csv', '.eml': 'message/rfc822', '.pdf': 'application/pdf',
            '.png': 'image/png', '.jpg': 'image/jpeg'};
        await inputUploadHandle.evaluate((input, name, type, base64) => {
            const bytes = Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
            const transfer = new DataTransfer();
            transfer.items.add(new File([bytes], name, {type}));
            input.files = transfer.files;
            input.dispatchEvent(new Event('input', {bubbles: true, composed: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }, path.basename(file), types[path.extname(file).toLowerCase()] ?? 'application/octet-stream',
            fs.readFileSync(file).toString('base64'));
    },

    /**
     * Waits for a new window to be opened and returns the corresponding page object.
     * Rejects if no new window is opened within TEST_TIMEOUT_POPUP_OPEN ms or if the target is not a page.
     *
     * Call it before the action that opens the window and await the promise afterwards (or use getEditDialog()):
     * Firefox reports the new window before the click returns, a getNewWindow() started after the click misses it.
     *
     * @param {number} [timeout=TEST_TIMEOUT_POPUP_OPEN] - Timeout in milliseconds, defaults to TEST_TIMEOUT_POPUP_OPEN.
     * @returns {Promise<puppeteer.Page>} A promise that resolves to the new page object.
     */
    getNewWindow: function (timeout = this.getEnvInt('TEST_TIMEOUT_POPUP_OPEN')) {
        this.assertNotAborted('getNewWindow');

        if (!global.browser) {
            return Promise.reject(new Error('getNewWindow: global browser is not initialized'));
        }

        const promise = new Promise((resolve, reject) => {
            let timer = null;
            const onTarget = async (target) => {
                if (target.type() !== 'page') {
                    return; // Skip service workers, shared workers, etc.
                }
                global.browser.off('targetcreated', onTarget);
                if (timer !== null) {
                    clearTimeout(timer);
                    timer = null;
                }
                try {
                    const newPage = await target.page();
                    if (!newPage) {
                        reject(new Error('getNewWindow: target is not a page'));
                        return;
                    }
                    // Attach the console/pageerror proxy as early as possible so that
                    // errors during the initial load are not missed (idempotent).
                    await this.proxyConsole(newPage);
                    if (internal.isFirefox()) {
                        await this.waitForLoadedDocumentInFirefox(newPage);
                    }
                    // Simulate slow network and CPU throttling.
                    await internal.applyThrottling(newPage, {mode: 'popup', displayInfo: 'New Window'});
                    resolve(newPage);
                } catch (err) {
                    reject(err);
                }
            };
            if (timeout > 0) {
                timer = setTimeout(() => {
                    global.browser.off('targetcreated', onTarget);
                    reject(new Error('getNewWindow: waiting for new window reached timeout'));
                }, timeout);
            }
            global.browser.on('targetcreated', onTarget);
        });
        // a test that doesn't get to await the promise (e.g. the click that should open the window failed) must not
        // get its rejection after the timeout: unhandled, it failed the next test file of the jest worker ("Test suite
        // failed to run - getNewWindow: waiting for new window reached timeout"). Who awaits it still gets the rejection
        promise.catch(() => {});
        return promise;
    },

    /**
     * Firefox (WebDriver BiDi) reports a new window while it is still about:blank, and the request of its document
     * starts before the request tracking of proxyConsole() - waitForAppReady() would return before the window loaded.
     * So wait until the document of the window is loaded.
     *
     * The document itself is polled with evaluate() instead of page.url() + waitForFunction(): a waitForFunction()
     * started in about:blank doesn't survive the navigation with BiDi. Seen once in a full run: the contact edit
     * dialog was "ready" after one second (page.url() was the url of the window already, the document probably still
     * about:blank), then no field of the loaded dialog was found for 30 seconds and none of its console messages
     * arrived.
     *
     * @param {puppeteer.Page} newPage
     * @returns {Promise<void>}
     */
    waitForLoadedDocumentInFirefox: async function (newPage) {
        const timeout = this.getEnvInt('TEST_TIMEOUT_CONTENT_READY');
        const start = Date.now();
        let state = null;
        while (Date.now() - start < timeout) {
            try {
                state = await newPage.evaluate(() => ({url: location.href, readyState: document.readyState}));
                if (state.url !== 'about:blank' && state.readyState === 'complete') {
                    return;
                }
            } catch (e) {
                // the document is replaced right now
            }
            await new Promise(r => setTimeout(r, 50));
        }
        throw new Error(`getNewWindow: the document of the new window is not loaded after ${timeout}ms: ${JSON.stringify(state)}`);
    },

    /**
     * Clicks a button / element with the specified text and waits for a new window to open.
     * Also waits for any loading indicators to disappear and for the new window to be fully loaded.
     * Recommended: Provide page object (or "null" for main page) and a proper and clear selector option that does not match other apps.
     *
     * @param {string} text - Inner text of the button / element to click on.
     * @param {puppeteer.Page} [page] - The page object, defaults to the main page.
     * @param {Object} [options] - Optional settings.
     * @param {number} [options.clickCount=1] - How many times to click, default is only once.
     * @param {string} [options.selector='.x-btn-text'] - Selector to find the button / element, defaults to typical ExtJS button.
     * @param {number} [options.timeout] - Amount of ms to wait for the new popup window to open.
     * @returns {Promise<puppeteer.Page>} A promise that resolves to the new page object of the opened window.
     */
    getEditDialog: async function (text, page = null, options = {}) {
        this.assertNotAborted('getEditDialog');

        const ctx = page || (typeof global.page !== 'undefined' ? global.page : null);
        if (!ctx) {
            throw new Error('getEditDialog: no page/context available');
        }
        const clickCount = options && options.clickCount ? options.clickCount : 1;
        const selector = options && options.selector ? options.selector : '.x-btn-text';
        const timeoutNewWindow = options && options.timeout ? options.timeout : this.getEnvInt('TEST_TIMEOUT_POPUP_OPEN');

        // Find the desired button / element and wait until it is actionable.
        try {
            await ctx.waitForFunction(
                (sel) => Array.from(document.querySelectorAll(sel))
                    .some((el) => getComputedStyle(el).display !== 'none'),
                {timeout: this.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
                selector
            );
        } catch (err) {
            const error = new Error(`getEditDialog: timed out after ${this.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}ms waiting for "${selector}" to be visible`);
            error.cause = err;
            throw error;
        }

        const popupPromise = this.getNewWindow(timeoutNewWindow);
        // If the click below fails, the pending getNewWindow() promise must not
        // reject unhandled after its timeout.
        popupPromise.catch(() => {
        });
        const clickStart = Date.now();
        // marks the document: if it is gone after the click, the page was reloaded meanwhile
        await ctx.evaluate(() => { window.__e2eGetEditDialogClick = true; });
        // NOTE: a click that didn't reach the element (e.g. it moved meanwhile) is repeated
        const click = await internal.clickOnElementWithLabelChecked(ctx, selector, text, {clickCount});
        const clickTime = Date.now() - clickStart;
        let popupWindow;
        try {
            popupWindow = await popupPromise;
        } catch (err) {
            // No window after the click: report the state of the page, so that a random failure tells its cause.
            const state = await ctx.evaluate(this.getClickTargetState, selector, (text || '').replace(/\s+/g, ' ').trim())
                .catch((e) => `not readable: ${e.message}`);
            // NOTE: the timeout of the new window runs from before the lookup of the element: a slow lookup / click
            //       (busy page, repeated clicks) used up a part of it. And the open pages tell a window that was
            //       opened late (or without its targetcreated event) from no window at all.
            const pages = await global.browser.pages()
                .then((pages) => pages.map((p) => p.url().slice(0, 100)))
                .catch((e) => `not readable: ${e.message}`);
            err.message += ` - click: ${JSON.stringify(click)} - state after the click on "${text}" `
                + `(lookup and click took ${clickTime}ms): ${JSON.stringify(state)}, open pages: ${JSON.stringify(pages)}`;
            throw err;
        }
        // proxyConsole was already attached by getNewWindow() (idempotent).
        await this.waitForAppReady(popupWindow);

        return popupWindow;
    },

    /**
     * Runs in the page (evaluate): the state of the page after a click that opened no window - the clicked element
     * (disabled, covered by another element, focused element), whether the page was reloaded since the click
     * (getEditDialog marks the document), and the visible Ext windows, masks and menus.
     *
     * @param {string} sel - selector of the clicked element
     * @param {string} lab - its text, whitespace-normalized
     * @returns {Object}
     */
    getClickTargetState: function (sel, lab) {
        const norm = (s) => (s || '').replace(/\s+/g, ' ').trim();
        const visible = (el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden';
        };
        const describe = (el) => el ? el.tagName.toLowerCase() + (el.id ? `#${el.id}` : '')
            + Array.from(el.classList).map((c) => `.${c}`).join('') : null;

        const matches = Array.from(document.querySelectorAll(sel)).filter((el) => norm(el.textContent) === lab);
        const el = matches.find(visible);
        let element = matches.length ? 'not visible' : 'not found';
        if (el) {
            const r = el.getBoundingClientRect();
            const top = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
            element = {
                matches: matches.length,
                disabled: !!el.closest('.x-item-disabled, [disabled]'),
                coveredBy: top && !el.contains(top) && !top.contains(el) ? describe(top) : null,
                focused: describe(document.activeElement),
            };
        }
        return {
            reloaded: !window.__e2eGetEditDialogClick,
            element,
            extWindows: Array.from(document.querySelectorAll('.x-window')).filter(visible)
                .map((w) => norm(w.querySelector('.x-window-header-text')?.textContent)),
            masks: Array.from(document.querySelectorAll('.ext-el-mask')).filter(visible).length,
            menus: Array.from(document.querySelectorAll('.x-menu')).filter(visible).length,
        };
    },

    /**
     * Retrieves an element from the page based on the specified type and text content.
     *
     * @param type
     * @param {puppeteer.Page} page
     * @param text
     * @returns {Promise<*>}
     * @deprecated use a scoped CSS selector with expect-puppeteer (toClick / toMatchElement with {text}) instead
     */
    getElement: async function (type, page, text) {
        helpers.assertNotAborted('getElement');
        return page.$$("xpath///" + type + "[contains(., '" + text + "')]");
    },

    /**
     * Retrieves the current user information from the registry on the given page.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<*>}
     */
    getCurrentUser: async function (page) {
        helpers.assertNotAborted('getCurrentUser');
        return page.evaluate(() => Tine.Tinebase.registry.get('currentAccount'));
    },

    /**
     * Checks if any modal dialogs are open and visible.
     * Does for each: clicks on the close button and waits for it to disappear.
     * Multiple tries until the timeout is reached.
     *
     * @param {puppeteer.Page} page
     * @param {number} timeoutOverall
     * @param {number} timeoutDialogClosed
     * @returns {Promise<void>}
     */
    closeModalDialogs: async function (page, timeoutOverall = this.getEnvInt('TEST_TIMEOUT_CONTENT_READY'), timeoutDialogClosed = this.getEnvInt('TEST_TIMEOUT_MODAL_DIALOG')) {
        helpers.assertNotAborted('closeModalDialogs');

        const start = Date.now();
        while (true) {
            // Click the visible modal's close button in-page (no-op if none).
            await page.evaluate(() => {
                const shown = Array.from(document.querySelectorAll('.modal.vue-message-box'))
                    .find((el) => getComputedStyle(el).display !== 'none');
                shown?.querySelector('.btn-close')?.click();
            });

            // Wait until there is no modal dialog visible anymore; its outcome is the exit signal.
            const closed = await page.waitForFunction(
                () => !Array.from(document.querySelectorAll('.modal.vue-message-box'))
                    .some((el) => getComputedStyle(el).display !== 'none'),
                {timeout: timeoutDialogClosed},
            ).then(() => true).catch(() => false);
            if (closed) {
                return;
            }

            // A modal is still visible (no close button, or slow to close): retry until the overall timeout.
            if (Date.now() - start >= timeoutOverall) {
                return;
            }
            await new Promise(r => setTimeout(r, 500));
        }
    },

    /**
     * Opens the application menu robustly: dismisses any blocking modal, ensures
     * the menu button is on top, clicks it, and confirms the menu items rendered.
     * Retries a few times to tolerate the modal appearing late (e.g. under CPU
     * throttling).
     *
     * @param {puppeteer.Page} page
     * @param {number} attempts
     * @returns {Promise<void>}
     */
    openAppMenu: async function (page, attempts = 4) {
        helpers.assertNotAborted('openAppMenu');

        for (let i = 1; i <= attempts; i++) {

            if (await this.isElementUnblocked(page, 'div.action_menu.application-menu-btn')) {
                await expectPuppeteer(page).toClick('div.action_menu.application-menu-btn');
                try {
                    const opts = {visible: true, timeout: this.getEnvInt('TEST_TIMEOUT_ACTIONABLE')};
                    await page.waitForSelector('.application-menu-item', opts);
                    return;
                } catch (err) {
                    console.warn(`openAppMenu: menu did not open (attempt ${i})`);
                }
            } else {
                console.warn(`openAppMenu: menu button still blocked (attempt ${i})`);
            }

            await page.keyboard.press('Escape').catch(() => {});
            await new Promise(r => setTimeout(r, 500));
        }
        throw new Error('openAppMenu: could not open the application menu');
    },

    /**
     * Reloads the registry on the given page by calling the reload method with clearCache option set to true.
     * After triggering the reload, it waits for the app-side loading indicator to report that loading is finished.
     * TODO: This method is not tested yet.
     *
     * @param {puppeteer.Page} page
     * @returns {Promise<void>}
     */
    reloadRegistry: async function (page) {
        helpers.assertNotAborted('reloadRegistry');

        await page.evaluate(() => Tine.Tinebase.common.reload({
            clearCache: true
        }));

        // Wait until the app-side loading indicator (if available) reports finished.
        try {
            await page.waitForFunction(() => {
                // guard: if Tine or the method is missing, return true to avoid hanging
                if (typeof window.Tine === 'undefined' || !window.Tine.Tinebase || !window.Tine.Tinebase.common || typeof window.Tine.Tinebase.common.isLoading !== 'function') {
                    return true;
                }
                return !window.Tine.Tinebase.common.isLoading();
            }, { timeout: 10000 });
        } catch (err) {
            console.warn('reloadRegistry: waitForFunction timed out - continuing to wait for UI selector as fallback');
        }

        await page.waitForSelector('.x-btn-text.tine-grid-row-action-icon.renderer_accountUserIcon', {timeout: 20000});
    },

    /**
     * TODO: make this work / see tests/e2etests/src/test/Felamimail/grid.test.js:9 ('grid adopts to folder selected')
     * TODO: Rename to e.g. assertDisplayOfElement()
     *
     * @param {puppeteer.Page} page
     * @param selector
     * @param visible
     * @returns {Promise<unknown>}
     */
    checkDisplayOfElement: async function (page, selector, visible) {
        helpers.assertNotAborted('checkDisplayOfElement');

        const elementDisplay = await page.evaluate((sel) => {
            const el = document.querySelector(sel);
            if (!el) return null;
            return window.getComputedStyle(el).display;
        }, selector);
        if (elementDisplay === null) {
            return Promise.reject('Error: "' + selector + '" does not exist');
        }
        if (visible && elementDisplay === 'none') {
            return Promise.reject('Error: "' + selector + '" is still visible');
        } else if (!visible && elementDisplay !== 'none') {
            return Promise.reject('Error: "' + selector + '" is still invisible');
        }

        return Promise.resolve();
    },

    /**
     * Clicks a button with the specified text that is part of a split button and handles the click event to open the associated menu.
     *
     * @param {puppeteer.Page} page
     * @param text
     * @returns {Promise<void>}
     */
    clickSplitButton: async function (page, text) {
        helpers.assertNotAborted('clickSplitButton');

        return await page.evaluate((text) => {
            const btn = document.evaluate('//em[button[text()="' + text + '"]]', document).iterateNext();
            const box = btn.getBoundingClientRect();

            // cruid split btn hack
            const tmp = Ext.EventObject.getPageX;
            Ext.EventObject.getPageX = () => {
                return 10000
            }
            document.elementFromPoint(box.x + box.width, box.y).click();
            Ext.EventObject.getPageX = tmp;
        }, text);
    },

    // --- Include the public helper methods from browser.helpers.js ---
    // Spread instead of a list of bound methods: IDEs resolve lib.<helper> to its JSDoc in browser.helpers.js,
    // and new helpers are available without registering them here. The helpers of `internal` are not included.
    ...helpers,
};
