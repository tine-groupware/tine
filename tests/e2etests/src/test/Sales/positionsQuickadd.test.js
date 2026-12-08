import lib from '../../lib/browser.js';

// The quick add row of the positions grid: its title field is a product picker that allows free text. Its list starts
// with an entry for the title typed ("<title>" (ohne Produkt)), which is selected: enter adds a position without product,
// a product is taken with the arrow keys. Enter keeps the title also while the list still shows the result of before
// (e.g. all products after a click on the trigger), because the query for the title is still to come (query delay) or
// running. Before, enter took the first product of the list.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Quickadd ${suffix}`;
const PRODUCT = `E2E Quickadd Product ${suffix}`;
const TYPED_TITLE = `Heading ${suffix}`;

let ids = null;
let dialog = null;

// the quick filter of the module shown (the Sales app has one per module)
const setQuickFilter = async (value) => {
    const input = await global.page.evaluateHandle(() => [...document.querySelectorAll('.t-app-sales input.x-form-search-trigger')]
        .find((el) => el.offsetParent));
    await input.click({clickCount: 3});
    await global.page.keyboard.press('Backspace');
    if (value) await input.type(value);
    await global.page.keyboard.press('Enter');
};

const getTitles = () => dialog.evaluate(() => [...document.querySelectorAll('.x-grid3-row .sales-document-positiongrid-title')]
    .filter((el) => el.offsetParent).map((el) => el.textContent.trim()));

const waitForTitles = async (expected) => {
    try {
        await dialog.waitForFunction((expected) => JSON.stringify([...document.querySelectorAll('.x-grid3-row .sales-document-positiongrid-title')]
            .filter((el) => el.offsetParent).map((el) => el.textContent.trim())) === JSON.stringify(expected),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, expected);
    } catch (e) {
        // report what the grid shows instead
        expect(await getTitles()).toEqual(expected);
    }
};

// the list of the product picker shows products (with the text), the first one is selected
// NOTE: the lists of the other combos of the dialog stay in the DOM, moved out of sight - so the list of the picker
//       component is checked, not any list shown
const waitForPickerList = (field, text) => dialog.waitForFunction((input, text) => {
    const picker = Ext.getCmp(input.id);
    const items = picker.isExpanded() ? [...picker.innerList.dom.querySelectorAll('.x-combo-list-item')] : [];
    return items[0]?.classList.contains('x-combo-selected') && (!text || items.some((item) => item.textContent.includes(text)));
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, field, text);

// the items of the list of the picker, the selected one with *
const getPickerItems = (field) => dialog.evaluate((input) => [...Ext.getCmp(input.id).innerList.dom.querySelectorAll('.x-combo-list-item')]
    .map((item) => (item.classList.contains('x-combo-selected') ? '*' : '') + item.textContent.trim()), field);

// the list of the picker shows the result of the query for the text typed (the query starts after the query delay)
const waitForQueryDone = (field, text) => dialog.waitForFunction((input, text) => {
    const picker = Ext.getCmp(input.id);
    return picker.getRawValue() === text && picker.lastQuery === text && !picker.isQueryRunning && picker.isExpanded();
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, field, text);

// the title field of the quick add row (the product picker) - after an add it moves into the new quick add row
const getQuickaddField = () => dialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row .x-grid3-col-title input')]
    .find((el) => el.offsetParent), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async ({title, productName}) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const product = await Tine.Sales.saveProduct({
            name: ['de', 'en'].map((language) => ({language, text: productName})),
            salesprice: 10,
        });
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions: [],
        });
        return {invoice: invoice.id, customer: customer.id, product: product.id};
    }, {title: TITLE, productName: PRODUCT});
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
    await setQuickFilter(TITLE);
});

afterAll(async () => {
    await setQuickFilter('');
    await global.page.evaluate(async ({invoice, customer, product}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
        await Tine.Sales.deleteProducts([product]);
    }, ids);
    await lib.closeBrowser();
});

describe('Quick add row of the positions grid', () => {
    // each test opens the invoice without positions (the positions added are not saved)
    beforeEach(async () => {
        dialog = await lib.getEditDialog(TITLE, null,
            {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
        await getQuickaddField();
    });

    afterEach(async () => {
        await dialog?.close();
        dialog = null;
    });

    test('a title typed with enter is a position without product, also while the list shows all products', async () => {
        // arrow down in the empty field shows all products (like the trigger), the first one is selected
        const field = await getQuickaddField();
        await field.press('ArrowDown');
        await waitForPickerList(field);

        // NOTE: typed at once (not with the form helpers): enter comes before the query for the title (query delay)
        await field.type(TYPED_TITLE);
        await field.press('Enter');
        await waitForTitles([TYPED_TITLE]);
    });

    test('the list starts with the title typed, enter takes it', async () => {
        const field = await getQuickaddField();
        // NOTE: typed (not with the form helpers): the test is about what enter does with the list
        await field.type(`Product ${suffix}`);
        // the result for the title typed: the entry for the title (selected), then the product found
        await waitForQueryDone(field, `Product ${suffix}`);
        await waitForPickerList(field, PRODUCT);
        expect(await getPickerItems(field)).toEqual([`*„Product ${suffix}“ (ohne Produkt)`, PRODUCT]);
        await field.press('Enter');
        await waitForTitles([`Product ${suffix}`]);
    });

    test('a product is taken with the arrow keys', async () => {
        const field = await getQuickaddField();
        await field.type(`Product ${suffix}`);
        await waitForQueryDone(field, `Product ${suffix}`);
        await waitForPickerList(field, PRODUCT);
        await field.press('ArrowDown');
        await field.press('Enter');
        await waitForTitles([PRODUCT]);
    });

    test('after an add, the next title goes into the add row', async () => {
        const field = await getQuickaddField();
        await field.type(TYPED_TITLE);
        await field.press('Enter');
        await waitForTitles([TYPED_TITLE]);
        // the add row gets the focus back - the grid started editing the title of the new position before, so the
        // next title typed went into that title
        await dialog.waitForFunction((input) => document.activeElement === input, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, field);
        await dialog.keyboard.type(`second ${suffix}`);
        await waitForQueryDone(field, `second ${suffix}`);
        await dialog.keyboard.press('Enter');
        await waitForTitles([TYPED_TITLE, `second ${suffix}`]);
    });
});
