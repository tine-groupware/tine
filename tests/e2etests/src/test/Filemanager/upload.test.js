import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

const APP = '.t-app-filemanager';
const TREE = `${APP} .tine-mainscreen-centerpanel-west-treecards`;
const homeFolderName = 'Persönliche Dateien von ' + process.env.TEST_USER;
const uploadFileName = 'upload-test.txt';
// Distinctive prefix: the cleanup deletes only folders created by this test.
const testFolderPrefix = 'e2e-fm-upload-';
const testFolderPattern = /^e2e-fm-upload-\d+$/;
let homeFolderPath;

beforeAll(async () => {
    await lib.getBrowser('Dateimanager');
    // Same as Felamimail/message.test.js: the login name comes from the registry, not from the env.
    homeFolderPath = await global.page.evaluate((folderName) =>
        `/personal/${Tine.Tinebase.registry.get('currentAccount').accountLoginName}/${folderName}/`, homeFolderName);
});

describe('filemanager', () => {
    describe('filemanager grid', () => {
        test('select home folder', async () => {
            // Reset the folder tree to a known (collapsed) state.
            // The reload replaces the child nodes: remember the current "Meine Ordner" node to detect the reload.
            const oldNode = await findTreeNode(global.page, 'Meine Ordner');
            await lib.clickOnElementWithLabel(global.page, `${TREE} a span`, 'Alle Ordner', {button: 'right'});
            await lib.waitForElement(global.page, '.x-menu-item-text', {visible: true});
            await lib.clickOnElementWithLabel(global.page, '.x-menu-item-text', 'Ordner neu laden');
            // Wait until the reload has finished: the old node is detached and a new one is rendered.
            if (oldNode) {
                await global.page.waitForFunction((el) => !el.isConnected,
                    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, oldNode);
                await oldNode.dispose();
            }
            await waitForTreeNode(global.page, 'Meine Ordner');
            await lib.waitForAppReady(global.page);
            await expandTreeNode(global.page, 'Meine Ordner');
            // Children of a freshly expanded node are "pending" for a moment; NodeTreePanel ignores clicks on them.
            await waitForTreeNode(global.page, homeFolderName, {notPending: true});
            await lib.clickOnElementWithLabel(global.page, `${TREE} a span`, homeFolderName);
            // Assert the filter toolbar shows the home folder path.
            await global.page.waitForFunction((sel, expected) =>
                Array.from(document.querySelectorAll(sel)).some((i) => i.value === expected),
                {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
                `${APP} .tw-ftb-frow-value input.x-form-text`, homeFolderPath);
        });

        describe('new folder', () => {
            let editDialog;
            let folder;

            test('create folder', async () => {
                folder = testFolderPrefix + Math.round(Math.random() * 10000000);
                await lib.clickOnElementWithLabel(global.page, `${APP} .x-toolbar-left .x-btn:not(.x-item-disabled) button.x-btn-text`, 'Ordner anlegen');
                const editorInput = '.x-layer.x-editor.x-small-editor.x-grid-editor input';
                await lib.waitForElement(global.page, editorInput, {visible: true});
                await global.page.evaluate((sel) => {
                    const el = document.querySelector(sel);
                    el.focus();
                    el.select();
                }, editorInput);
                await global.page.keyboard.type(folder, {delay: 50});
                await global.page.keyboard.press('Enter');
                await lib.waitForElement(global.page, '.x-grid-editor', {hidden: true});
                await lib.waitForAppReady(global.page);
            });

            test('open editDialog', async () => {
                editDialog = await lib.getEditDialog('Eigenschaften bearbeiten', global.page, {selector: '.t-app-filemanager button'});
                await lib.clickOnElementWithLabel(editDialog, '.x-tab-panel-header span.x-tab-strip-text', 'Berechtigungen');
            });

            test('add user in grantsPanel', async () => {
                await lib.clickOnElementWithLabel(editDialog, '.form-check-label', 'Dieser Ordner hat eigene Berechtigungen');
                await lib.waitForElement(editDialog, '.x-toolbar.x-column-layout-ct', {visible: true});
                const input = await editDialog.$$('.x-panel-tbar.x-panel-tbar-noheader');
                await input[1].click();
                await editDialog.keyboard.press('ArrowDown');
                // The group "Users" has a number in front of its name on installs with the ChurchEdition
                // (e.g. "0000 - Users", from its group import): take the visible item that contains "Users"
                // and click it by its full text.
                const usersGroup = await editDialog.waitForFunction(() => Array.from(document.querySelectorAll('.x-combo-list-item'))
                    .filter((el) => el.getBoundingClientRect().width > 0)
                    .map((el) => (el.textContent || '').replace(/\s+/g, ' ').trim())
                    .find((text) => text.includes('Users')), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')})
                    .then((handle) => handle.jsonValue());
                await lib.clickOnElementWithLabel(editDialog, '.x-combo-list-item', usersGroup);
            });

            test('give new user rights', async () => {
                const checkboxElement = editDialog.locator('xpath=//div[contains(@class, "x-grid3-row ") and contains(., "Users")]');
                await checkboxElement.wait();
                await clickCheckBox(editDialog, 'x-grid3-cc-add');
                await clickCheckBox(editDialog, 'x-grid3-cc-edit');
                await clickCheckBox(editDialog, 'x-grid3-cc-delete');
                await clickCheckBox(editDialog, 'x-grid3-cc-download');
                await clickCheckBox(editDialog, 'x-grid3-cc-publish');
            });

            test('save folder', async () => {
                await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Ok', {closeTimeout: lib.getEnvInt('TEST_TIMEOUT_POPUP_CLOSE') * 2});
            });

            test('navigate into test folder', async () => {
                // Double-click the test folder row to navigate into it (the grid now shows its contents).
                const handle = await global.page.waitForFunction((app, lab) => {
                    const cell = Array.from(document.querySelectorAll(`${app} .x-grid3-cell-inner.x-grid3-col-name`))
                        .find((c) => (c.textContent || '').trim() === lab);
                    if (!cell) return null;
                    const r = cell.getBoundingClientRect();
                    return (r.width > 0 && r.height > 0) ? cell : null;
                }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, APP, folder);
                await handle.asElement().click({count: 2});
                await lib.waitForAppReady(global.page);
                // Assert the filter toolbar shows the test folder path.
                await global.page.waitForFunction((sel, expected) =>
                    Array.from(document.querySelectorAll(sel)).some((i) => i.value === expected),
                    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
                    `${APP} .tw-ftb-frow-value input.x-form-text`, `${homeFolderPath}${folder}/`);
            });

            test('upload file', async () => {
                await lib.uploadFile(global.page, 'src/test/Filemanager/' + uploadFileName);
                // The grid row appears optimistically before the file exists on the server, so wait
                // until the server actually has the file.
                await global.page.waitForFunction(async (folderPath, fileName) => {
                    const result = await Tine.Filemanager.searchNodes([
                        {field: 'path', operator: 'equals', value: folderPath},
                        {field: 'name', operator: 'equals', value: fileName}
                    ]);
                    return result.results.length > 0;
                }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), polling: 500}, `${homeFolderPath}${folder}/`, uploadFileName);
                await lib.waitForAppReady(global.page);
                await expectPuppeteer(global.page).toMatchElement(`${APP} .x-grid3-cell-inner.x-grid3-col-name`, {text: uploadFileName, visible: true});
            });

            test('delete test folder', async () => {
                // Right-click on the test folder in the tree, click on delete and confirm delete dialog.
                await lib.clickOnElementWithLabel(global.page, `${TREE} a span`, folder, {button: 'right'});
                await lib.waitForElement(global.page, '.x-menu-item-text', {visible: true});
                await lib.clickOnElementWithLabel(global.page, '.x-menu-item-text', 'Löschen');
                await lib.clickOnElementWithLabel(global.page, '.x-window .tw-editdialog .x-toolbar-right button', 'Ja');
                await lib.waitForAppReady(global.page);
                // Assert the folder is gone on the server.
                await global.page.waitForFunction(async (folderPath, folderName) => {
                    const result = await Tine.Filemanager.searchNodes([
                        {field: 'path', operator: 'equals', value: folderPath},
                        {field: 'name', operator: 'equals', value: folderName}
                    ]);
                    return result.results.length === 0;
                }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), polling: 500}, homeFolderPath, folder);
            });
        })
    })
});

/**
 * Returns the .x-tree-node with the given label, or null if there is none.
 */
async function findTreeNode(page, label) {
    const handle = await page.evaluateHandle((sel, lab) =>
        Array.from(document.querySelectorAll(`${sel} .x-tree-node`))
            .find((n) => n.querySelector('a span')?.textContent.trim() === lab) ?? null, TREE, label);
    const el = handle.asElement();
    if (!el) await handle.dispose();
    return el;
}

/**
 * Waits for a rendered, visible tree node with the given label.
 * notPending: also wait until the ExtJS node is no longer in the "pending" state.
 */
async function waitForTreeNode(page, label, {notPending = false} = {}) {
    await page.waitForFunction((sel, lab, checkPending) => {
        const node = Array.from(document.querySelectorAll(`${sel} .x-tree-node`))
            .find((n) => n.querySelector('a span')?.textContent.trim() === lab);
        const icon = node?.querySelector('.x-tree-ec-icon');
        if (!icon || icon.offsetParent === null) return false;
        if (!checkPending) return true;
        const nodeEl = node.querySelector('.x-tree-node-el');
        const id = nodeEl?.getAttribute('ext:tree-node-id');
        const tree = Ext.ComponentMgr.all.items.find((c) => typeof c.getNodeById === 'function' && c.getNodeById(id));
        const extNode = tree?.getNodeById(id);
        return !!extNode && extNode.attributes?.status !== 'pending';
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, TREE, label, notPending);
}

/**
 * Expands the tree node with the given label. The expand icon toggles, so click it only if the node is collapsed.
 */
async function expandTreeNode(page, label) {
    const nodeEl = `${TREE} .x-tree-node-el`;
    const isState = (state) => page.evaluate((sel, lab, cls) => {
        const el = Array.from(document.querySelectorAll(sel)).find((e) => e.querySelector('a span')?.textContent.trim() === lab);
        return !!el?.classList.contains(cls);
    }, nodeEl, label, state);
    if (await isState('x-tree-node-collapsed')) {
        const node = await findTreeNode(page, label);
        await (await node.$('.x-tree-ec-icon')).click();
        await node.dispose();
    }
    // The "expanded" class is set before the slide-in animation of the children starts (TreeNodeUI.animExpand).
    // Clicking a child during the animation hits the wrong node, so also wait until the animation has finished.
    await page.waitForFunction((sel, lab) => {
        const el = Array.from(document.querySelectorAll(sel)).find((e) => e.querySelector('a span')?.textContent.trim() === lab);
        if (!el?.classList.contains('x-tree-node-expanded')) return false;
        const id = el.getAttribute('ext:tree-node-id');
        const tree = Ext.ComponentMgr.all.items.find((c) => typeof c.getNodeById === 'function' && c.getNodeById(id));
        const extNode = tree?.getNodeById(id);
        return !!extNode && extNode.isExpanded() && !extNode.ui.animating;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, nodeEl, label);
}

async function clickCheckBox(page, checkbox) {
    const checkboxElement = page.locator(
        `xpath=//div[contains(@class, "x-grid3-row") and contains(., "Users")]//div[contains(@class, "${checkbox}")]`
    );
    // Wait until the grants grid row for "Users" and the specific permission cell are rendered,
    // then click it. No fixed delay: the locator's wait() covers the (re)rendering.
    await checkboxElement.wait({timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    await checkboxElement.click();
}

async function cleanupHomeFolder() {
    await global.page.waitForFunction(() => typeof Tine.Filemanager?.searchNodes === 'function');
    await global.page.evaluate(async (folderPath, fileName, pattern) => {
        // Delete the folders created by this test (contents deleted recursively).
        const folderRegExp = new RegExp(pattern);
        const result = await Tine.Filemanager.searchNodes([{field: 'path', operator: 'equals', value: folderPath}]);
        const testFolders = result.results.filter((node) => node.type === 'folder' && folderRegExp.test(node.name));
        if (testFolders.length) {
            await Tine.Filemanager.deleteNodes(testFolders.map((node) => node.path));
        }
        // Check for remaining upload-test.txt files.
        const remaining = await Tine.Filemanager.searchNodes([{field: 'path', operator: 'equals', value: folderPath}]);
        const orphanFiles = remaining.results.filter((node) => node.name === fileName);
        if (orphanFiles.length) {
            await Tine.Filemanager.deleteNodes(orphanFiles.map((node) => node.path));
        }
    }, homeFolderPath, uploadFileName, testFolderPattern.source);
}

afterAll(async () => {
    // No page (e.g. getBrowser() failed in beforeAll): nothing to clean up, don't mask the original error.
    if (global.page && homeFolderPath) {
        await cleanupHomeFolder();
    }
    await lib.closeBrowser();
});
