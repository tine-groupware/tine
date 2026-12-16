import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

// The input box of a custom field of type number spans the whole column, so users take it for a bug when the
// number has only a few digits. Like for text fields, the admin can set a length for number fields now: the
// number may have that many characters, and the input box is only as wide as them.

const cfName = 'e2eNumberLength' + Math.round(Math.random() * 10000000);
let popup = null;

/**
 * opens the list of a (not editable) combo box of the dialog and clicks the item with the given text
 */
const selectComboItem = async (dialog, name, text) => {
    await lib.clickOnElement(dialog, `input[name="${name}"]`);
    await lib.clickOnElementWithLabel(dialog, '.x-combo-list-item', text);
    await dialog.waitForFunction((name, text) => document.querySelector(`input[name="${name}"]`).value === text,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, name, text);
};

const isDisabled = (dialog, name) => dialog.$eval(`input[name="${name}"]`, (el) => el.disabled);

beforeAll(async () => {
    await lib.getBrowser('Admin', 'Zusatzfelder');
});

afterAll(async () => {
    if (popup && !popup.isClosed()) {
        await popup.close();
    }
    await global.page.evaluate(async (name) => {
        const {results} = await Tine.Admin.searchCustomfields([{field: 'name', operator: 'equals', value: name}], {});
        if (results.length) {
            await Tine.Admin.deleteCustomfields(results.map((cf) => cf.id), {});
        }
    }, cfName);
    await lib.closeBrowser();
});

describe('length of a custom field of type number', () => {
    test('the admin sets the length of a new custom field of type number', async () => {
        popup = await lib.getEditDialog('Zusatzfeld hinzufügen', global.page, {selector: '.t-app-admin .x-btn-text'});

        // selecting the application also selects its first model (contacts for the addressbook)
        await selectComboItem(popup, 'application_id', 'Adressbuch');
        await popup.waitForFunction(() => document.querySelector('input[name="model"]').value === 'Kontakt',
            {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')});

        // the length is enabled only for the types that support it
        expect(await isDisabled(popup, 'length')).toBe(true);
        await selectComboItem(popup, 'type', 'Zahl');
        expect(await isDisabled(popup, 'length')).toBe(false);

        await lib.formFillInputField(popup, {selector: 'input[name="name"]', value: cfName});
        await lib.formFillInputField(popup, {selector: 'input[name="label"]', value: cfName});
        await lib.formFillInputField(popup, {selector: 'input[name="length"]', value: '5'});
        await lib.clickOnElementWaitPageClosed(popup, 'button', 'Ok');

        const definition = await global.page.evaluate(async (name) => {
            const {results} = await Tine.Admin.searchCustomfields([{field: 'name', operator: 'equals', value: name}], {});
            return results[0]?.definition;
        }, cfName);
        expect(definition).toMatchObject({type: 'integer', length: 5});
    });

    test('the input box of the number field is as wide as five digits', async () => {
        // The client gets the custom fields with the registry: reload it (the page reloads after clearing it).
        // NOTE: lib.reloadRegistry() waits for an element that doesn't exist anymore.
        await Promise.all([
            global.page.waitForNavigation({waitUntil: 'domcontentloaded', timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}),
            global.page.evaluate(() => Tine.Tinebase.common.reload({clearCache: true})),
        ]);
        await lib.waitForPageHeader(global.page);
        await lib.closeModalDialogs(global.page);
        await lib.waitForAppReady(global.page);

        await lib.openAppMenu(global.page);
        await expectPuppeteer(global.page).toClick('div.application-menu-item__text', {text: 'Adressbuch'});
        await lib.closeModalDialogs(global.page);
        await lib.waitForAppReady(global.page);

        popup = await lib.getEditDialog('Kontakt hinzufügen', global.page, {selector: '.t-app-addressbook .x-btn-text'});
        await lib.clickOnElementWithLabel(popup, '.x-tab-strip-text', 'Zusatzfelder');

        const selector = `input[name="customfield_${cfName}"]`;
        await lib.waitForElement(popup, selector, {visible: true});
        await lib.formFillInputField(popup, {selector, value: '12345'});

        const size = await popup.$eval(selector, (el) => ({
            width: el.getBoundingClientRect().width,
            columnWidth: el.closest('fieldset').getBoundingClientRect().width,
            clientWidth: el.clientWidth,
            scrollWidth: el.scrollWidth,
        }));
        // all five digits are visible without scrolling in the box ...
        expect(size.scrollWidth).toBeLessThanOrEqual(size.clientWidth);
        // ... and the box doesn't span the column (it is only a few digits wide)
        expect(size.width).toBeLessThan(size.columnWidth / 4);
    });
});
