import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

// "Einstellungen" in Admin > Anwendungen opens the configs of the selected app. For an app without models (no
// Tine.<App>.Model, e.g. OnlyOfficeIntegrator) it threw a TypeError and opened nothing.

const APP = '.t-app-admin';

let popup = null;

beforeAll(async () => {
    await lib.getBrowser('Admin', 'Anwendungen');
});

afterAll(async () => {
    if (popup && !popup.isClosed()) {
        await popup.close();
    }
    await lib.closeBrowser();
});

test('settings of an app without models', async () => {
    await expectPuppeteer(page).toClick(`${APP} .x-grid3-row`, {
        text: 'Only Office Integrator',
        timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')
    });
    // the button is enabled when an app is selected
    await lib.waitForActionableButton(page, 'Einstellungen');

    const popupPromise = lib.getNewWindow();
    await expectPuppeteer(page).toClick(`${APP} .x-btn-text`, {text: 'Einstellungen'});
    popup = await popupPromise;

    // the config grid of the app (its rows depend on the configs of the instance: configs set in a config file are
    // not listed)
    await expectPuppeteer(popup).toMatchElement('.x-tab-strip-text', {
        text: 'Konfiguration',
        timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')
    });
    await expectPuppeteer(popup).toMatchElement('.x-grid3-hd-inner', {text: 'Bezeichner'});
});
