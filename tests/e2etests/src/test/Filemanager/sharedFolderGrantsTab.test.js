import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

const APP = '.t-app-filemanager';

beforeAll(async () => {
    await lib.getBrowser('Dateimanager');
});

describe('a new shared folder', () => {
    test('opens its dialog on the tab of the grants', async () => {
        const folder = 'Grants tab ' + Math.round(Math.random() * 10000000);

        await expectPuppeteer(page).toClick(`${APP} .tine-mainscreen-centerpanel-west-treecards span`,
            {text: 'Gemeinsame Ordner', timeout: 20000});
        // the button is enabled once the shared folders are selected
        await page.waitForFunction((app) => [...document.querySelectorAll(`${app} table.x-btn`)].some(
            (btn) => btn.textContent.trim() === 'Ordner anlegen' && btn.offsetParent !== null
                && !btn.classList.contains('x-item-disabled')), {timeout: 20000}, APP);
        await expectPuppeteer(page).toClick(`${APP} button`, {text: 'Ordner anlegen'});

        const editor = '.x-layer.x-editor.x-small-editor.x-grid-editor input';
        await page.waitForSelector(editor, {visible: true});
        await page.click(editor, {clickCount: 3});
        await page.type(editor, folder);

        // a new folder directly below the shared folders opens its dialog on the tab of the grants
        // (Filemanager nodeActions: activeTabName 'Grants')
        let dialog = lib.getNewWindow();
        await page.keyboard.press('Enter');
        dialog = await dialog;

        await dialog.waitForFunction(() => {
            const active = document.querySelector('.x-tab-strip-active .x-tab-strip-text');
            return active && active.textContent.trim() === 'Berechtigungen';
        }, {timeout: 20000});

        await expectPuppeteer(dialog).toClick('button', {text: 'Abbrechen'});
    });
});

afterAll(async () => {
    await lib.closeBrowser();
});
