import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

// A new bookmark is saved in the folder selected in the tree, like in the other apps. Bookmarks set its personal
// default folder for every new bookmark and ignored the folder selected in the tree.

const APP = '.t-app-bookmarks';

let container = null;
let popup = null;

beforeAll(async () => {
    await lib.getBrowser('Lesezeichen');
    await page.waitForFunction(() => typeof Tine.Tinebase_Container?.addContainer === 'function');
    // a shared folder only this test uses
    container = await page.evaluate((name) => Tine.Tinebase_Container.addContainer('Bookmarks', name, 'shared',
        'Bookmarks_Model_Bookmark'), `e2e bookmarks ${Date.now() % 1000000}`);
});

afterEach(async () => {
    if (popup && !popup.isClosed()) {
        await popup.close();
    }
    popup = null;
});

afterAll(async () => {
    if (container) {
        await page.evaluate((id) => Tine.Tinebase_Container.deleteContainer(id), container.id);
    }
    await lib.closeBrowser();
});

/**
 * selects a node of the folder tree
 *
 * The children of an expanded node are loaded from the server and slide in (animation). A click during the
 * animation hits whatever is at that position at the moment, so the click is repeated until the node is selected.
 */
const selectTreeNode = async (text) => {
    const isSelected = (app, text) => Array.from(document.querySelectorAll(`${app} .x-tree-selected .x-tree-node-anchor`))
        .some((el) => el.textContent.trim() === text);
    for (let attempt = 0; attempt < 5; attempt++) {
        await expectPuppeteer(page).toClick(`${APP} .x-tree-node-anchor span`, {text, visible: true, timeout: 20000});
        try {
            await page.waitForFunction(isSelected, {timeout: 2000}, APP, text);
            return;
        } catch (e) {
            // the click was too early - try again
        }
    }
    throw new Error(`selectTreeNode: "${text}" could not be selected`);
};

/**
 * "Saved in" of a new bookmark
 */
const containerOfNewBookmark = async () => {
    popup = await lib.getEditDialog('Lesezeichen hinzufügen');
    return popup.evaluate(() => document.querySelector('input[name=container_id]').value);
};

describe.skip('folder of a new bookmark', () => {
    test('the folder selected in the tree', async () => {
        // shared folders are below the node "Gemeinsame Lesezeichenlisten": the arrow in front of it expands it (a
        // click on the text only selects it), its children are loaded from the server
        const arrow = await page.waitForFunction((app) => Array.from(document.querySelectorAll(`${app} .x-tree-node-el`))
            .find((el) => el.textContent.trim() === 'Gemeinsame Lesezeichenlisten')?.querySelector('.x-tree-ec-icon'),
        {timeout: 20000}, APP);
        await arrow.asElement().click();
        await expectPuppeteer(page).toMatchElement(`${APP} .x-tree-node-anchor span`, {text: container.name, visible: true, timeout: 20000});
        await selectTreeNode(container.name);

        expect(await containerOfNewBookmark()).toBe(container.name);
    }, 60000);

    test('the personal default folder without a selected folder', async () => {
        await selectTreeNode('Alle Lesezeichenlisten');

        expect(await containerOfNewBookmark())
            .toBe(await page.evaluate(() => Tine.Bookmarks.registry.get('defaultBookmarksContainer').name));
    }, 60000);
});
