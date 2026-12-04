import lib from '../../lib/browser.js';

// A dialog opened by another dialog (popup), e.g. a new electrical equipment of an inventory item, couldn't be
// cancelled any more after its parent was closed: its window object and the callbacks of "Leave site?" belong to the
// closed parent, so "Cancel" and "OK" did nothing.

const APP = '.t-app-inventory';
const MESSAGE_BOX = '.modal.vue-message-box';

let parent = null;
let child = null;

beforeAll(async () => {
    await lib.getBrowser('Inventarisierung');
});

afterAll(async () => {
    for (const popup of [child, parent]) {
        if (popup && !popup.isClosed()) {
            await popup.close();
        }
    }
    await lib.closeBrowser();
});

/**
 * opens a new inventory item and a new electrical equipment from it, inputs `text` (if given) into the electrical
 * equipment
 */
const openChildDialog = async (text) => {
    parent = await lib.getEditDialog('Inventargegenstand hinzufügen', global.page,
        {selector: `${APP} .tine-mainscreen-centerpanel-north .x-btn-text`});
    await lib.clickOnElementWithLabel(parent, '.x-tab-strip-text', 'Electrical Equipment');

    child = await lib.getEditDialog('Electrical Equipment erstellen', parent, {selector: '.x-btn-text'});

    if (!text) {
        return;
    }
    // the first text field of the dialog
    const input = await child.waitForFunction(() => Array.from(document.querySelectorAll('input.x-form-text:not([readonly]):not([disabled])'))
        .find((el) => el.offsetParent), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    await input.asElement().click();
    await child.keyboard.type(text);
};

/**
 * closes the parent dialog with "Abbrechen" (it has no changes of its own, the electrical equipment is not saved yet)
 */
const closeParent = async () => {
    await lib.clickOnElementWaitPageClosed(parent, '.x-btn-text', 'Abbrechen');
};

describe('dialog opened by a closed dialog', () => {
    test('cancel with changes: "Leave site?" -> OK closes it', async () => {
        await openChildDialog(`e2e ${Date.now() % 1000000}`);
        await closeParent();

        await lib.clickOnElementWithLabel(child, '.x-btn-text', 'Abbrechen');
        await lib.waitForElement(child, MESSAGE_BOX, {visible: true});
        await lib.clickOnElementWaitPageClosed(child, `${MESSAGE_BOX} button.ok-button`, 'OK');
        expect(child.isClosed()).toBe(true);
    }, 120000);

    test('cancel without changes closes it', async () => {
        await openChildDialog(null);
        await closeParent();

        await lib.clickOnElementWaitPageClosed(child, '.x-btn-text', 'Abbrechen');
        expect(child.isClosed()).toBe(true);
    }, 120000);
});
