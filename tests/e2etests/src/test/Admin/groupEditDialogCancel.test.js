import lib from '../../lib/browser.js';

const APP = '.t-app-admin';
const GROUP_NAME = 'Administrators';

beforeAll(async () => {
    await lib.getBrowser('Admin', 'Gruppen');

    // The groups grid sorts the groups by id and shows one page, so Administrators may not be on it. Its search field
    // loads the grid when the field loses the focus (formFillInputField leaves it with tab) - wait for the load of this
    // search before the tests open the group.
    await page.evaluate((groupName) => {
        const store = Tine.Admin.Groups.Main.gridPanel.getStore();
        window.e2eGroupsSearched = false;
        // the search field sets the filter of each load (beforeload), the load event passes these options
        const onLoad = (s, records, options) => {
            if (options?.params?.filter === groupName) {
                window.e2eGroupsSearched = true;
                store.un('load', onLoad);
            }
        };
        store.on('load', onLoad);
    }, GROUP_NAME);
    await lib.formFillInputField(page, {selector: '#GroupsAdminQuickSearchField', value: GROUP_NAME});
    await page.waitForFunction(() => window.e2eGroupsSearched === true,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
});

afterAll(async () => {
    await lib.closeBrowser();
});

/**
 * opens the edit dialog of the group (double click on its row)
 *
 * @returns {Promise<puppeteer.Page>}
 */
async function openGroupDialog() {
    let groupDialog = lib.getNewWindow();
    await lib.clickOnElementWithLabel(page, `${APP} .x-grid3-cell-inner.x-grid3-col-name`, GROUP_NAME, {clickCount: 2});
    groupDialog = await groupDialog;
    return groupDialog;
}

/**
 * waits until the name field of the group dialog shows the loaded group
 *
 * @param {puppeteer.Page} groupDialog
 * @param {number|string} polling - how often the name field is checked
 */
async function waitForGroupShown(groupDialog, polling = 'raf') {
    await groupDialog.waitForFunction((groupName) => document.querySelector('input[name=name]')?.value === groupName,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'), polling}, GROUP_NAME);
}

describe('group edit dialog', () => {
    test('"Abbrechen" right after the group is shown closes the dialog', async () => {
        const groupDialog = await openGroupDialog();

        // Click "Abbrechen" as soon as the dialog shows the loaded group: 100 ms after the load, the dialog commits the
        // differences between the record and the values of the form (e.g. the id instead of the record object of the
        // addressbook). A cancel before that counted them as unsaved changes and asked "Seite verlassen?" instead of
        // closing. So the button is looked up first, the name is polled every 2 ms (polling per animation frame noticed it
        // too late), and the click follows without a wait. lib.clickOnElementWaitPageClosed looks the button up only
        // then, which is too late.
        const cancelButton = (await groupDialog.waitForFunction(() => Array.from(document.querySelectorAll('button'))
            .find((b) => b.textContent.trim() === 'Abbrechen' && b.getBoundingClientRect().width > 0) || null,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')})).asElement();
        await waitForGroupShown(groupDialog, 2);

        const closed = new Promise((resolve) => groupDialog.once('close', resolve));
        try {
            await cancelButton.click();
        } catch (err) {
            // the popup can close before puppeteer has finished the click (its mouse up)
            if (!/Target closed|Session closed/i.test(String(err && err.message))) {
                throw err;
            }
        }

        const timeout = lib.getEnvInt('TEST_TIMEOUT_POPUP_CLOSE');
        let timer;
        try {
            await Promise.race([closed, new Promise((resolve, reject) => {
                timer = setTimeout(async () => {
                    const text = groupDialog.isClosed() ? '' : await groupDialog.evaluate(() => document.body.innerText);
                    reject(new Error(`the group dialog did not close within ${timeout} ms after "Abbrechen"`
                        + (text.includes('Seite verlassen?') ? ', it asks "Seite verlassen?"' : '')));
                }, timeout);
            })]);
        } finally {
            clearTimeout(timer);
            // a dialog left open would be reused by the next double click on the group, instead of a new popup
            if (!groupDialog.isClosed()) {
                await groupDialog.close();
            }
        }
    });

    test('"Abbrechen" after a change still asks "Seite verlassen?"', async () => {
        const groupDialog = await openGroupDialog();
        await waitForGroupShown(groupDialog);
        // the commit of the load is done when the dialog is ready: a change typed before it would be committed with it
        await lib.waitForAppReady(groupDialog);
        await lib.formFillInputField(groupDialog, {selector: 'textarea[name=description]',
            value: `e2e change ${Math.round(Math.random() * 10000000)}`});

        await lib.clickOnElementWithLabel(groupDialog, 'button', 'Abbrechen');
        // "OK" leaves the dialog without saving the change
        await lib.answerMessageBox(groupDialog, 'ok', {title: 'Seite verlassen?', pageCloses: true});
    });
});
