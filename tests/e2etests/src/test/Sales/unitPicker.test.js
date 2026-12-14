import lib from '../../lib/browser.js';

// The unit picker (units of measure, UN/ECE Recommendation N°20) shows only the active units - the recommendation has
// some 1750 units, only a few of them are active after the install (e.g. "Stück", "Stunde"). "Inaktive anzeigen" in
// the footer of the list shows all of them. Here: the unit of a position, edited inline in the positions grid.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Unit Picker ${suffix}`;

let ids = null;
let dialog = null;

// the shown list of the unit picker: its entries, or its empty text, and the state of "Inaktive anzeigen"
const getList = () => dialog.evaluate(() => {
    const list = [...document.querySelectorAll('.x-combo-list')]
        .find((el) => el.offsetParent && getComputedStyle(el).visibility !== 'hidden' && el.querySelector('.x-toolbar'));
    const button = [...(list?.querySelectorAll('.x-btn') || [])].find((el) => el.textContent.trim() === 'Inaktive anzeigen');
    return list && {
        entries: [...list.querySelectorAll('.x-combo-list-item')].map((el) => el.textContent.trim()),
        text: list.querySelector('.x-combo-list-inner')?.textContent.trim(),
        // NOTE: a button that doesn't fit into the footer is moved into its overflow menu (hidden)
        button: button ? {visible: !!button.offsetParent, pressed: button.classList.contains('x-btn-pressed')} : null,
    };
});

const waitForList = async (expected) => {
    try {
        await dialog.waitForFunction((expected) => {
            const list = [...document.querySelectorAll('.x-combo-list')]
                .find((el) => el.offsetParent && getComputedStyle(el).visibility !== 'hidden' && el.querySelector('.x-toolbar'));
            const entries = [...(list?.querySelectorAll('.x-combo-list-item') || [])].map((el) => el.textContent.trim());
            const pressed = !!list?.querySelector('.x-btn-pressed');
            return JSON.stringify(entries) === JSON.stringify(expected.entries) && pressed === expected.pressed;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, expected);
    } catch (e) {
        // report what the list shows instead
        const list = await getList();
        expect({entries: list?.entries, pressed: list?.button?.pressed}).toEqual(expected);
    }
};

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async (title) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, document_language: 'de',
            positions: [{title: 'pos 1', pos_number: '1', sorting: 10000, type: 'PRODUCT', quantity: 1, unit_price: 10,
                unit_price_type: 'net', sales_tax_rate: 19}],
        });
        return {invoice: invoice.id, customer: customer.id};
    }, TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    // the quick filter loads the grid with the invoice of the test (a load of all invoices may meet records other tests
    // change meanwhile)
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
    dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await dialog.waitForFunction(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
        .some((el) => el.offsetParent && el.textContent.trim() === 'pos 1'), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
});

afterAll(async () => {
    // not saved
    await dialog?.close();
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
    // after the data: an error dialog left by a failed test would block the quick filter
    await lib.setQuickFilter(global.page, '.t-app-sales', '');
    await lib.closeBrowser();
});

describe('Unit picker', () => {
    test('only active units, "Inaktive anzeigen" shows all', async () => {
        // the unit editor of the position starts with a click on its cell (delayed, a double click opens the dialog)
        const cell = await dialog.evaluateHandle(() => [...document.querySelectorAll('.x-grid3-row')]
            .find((row) => row.offsetParent && row.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === 'pos 1')
            ?.querySelector('.x-grid3-td-unit'));
        await cell.click();
        await dialog.waitForFunction(() => document.activeElement?.closest('.x-grid-editor'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

        // NOTE: typed (not with the form helpers): the test is about the list of the picker
        await dialog.keyboard.type('st');
        await waitForList({entries: ['Stück', 'Stunde'], pressed: false});

        // no active unit: the list stays open (empty text), the button is in the footer (not in its overflow menu)
        await dialog.keyboard.press('Backspace');
        await dialog.keyboard.press('Backspace');
        await dialog.keyboard.type('kg');
        await waitForList({entries: [], pressed: false});
        expect((await getList()).button).toEqual({visible: true, pressed: false});

        await lib.clickOnElementWithLabel(dialog, '.x-combo-list .x-btn-text', 'Inaktive anzeigen');
        await waitForList({entries: ['Coulomb pro Kilogramm', 'Kilogramm', 'Kilogramm pro Sekunde'], pressed: true});

        // and back
        await lib.clickOnElementWithLabel(dialog, '.x-combo-list .x-btn-text', 'Inaktive anzeigen');
        await waitForList({entries: [], pressed: false});
        await dialog.keyboard.press('Escape');
    });
});
