import lib from '../../lib/browser.js';

// The description of a position is edited inline below its title: tab in the title editor goes to the description
// (also if the position has no description yet, e.g. a new one), tab in the description to the next cell (quantity);
// shift + tab the other way round.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Description Tab ${suffix}`;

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

// the focused editor: 'description' (the textarea of the description editor) or 'cell', and its value
const waitForFocus = async (editor, value) => {
    try {
        await dialog.waitForFunction((editor, value) => {
            const el = document.activeElement;
            const isDescription = !!el?.closest('.sales-document-positiongrid-description-editor');
            return el && ['INPUT', 'TEXTAREA'].includes(el.tagName) && el.offsetParent
                && (editor === 'description') === isDescription && el.value === value;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, editor, value);
    } catch (e) {
        // report what is focused instead
        expect(await dialog.evaluate(() => {
            const el = document.activeElement;
            return {editor: el?.closest('.sales-document-positiongrid-description-editor') ? 'description' : 'cell', value: el?.value, tag: el?.tagName};
        })).toEqual({editor, value, tag: editor === 'description' ? 'TEXTAREA' : 'INPUT'});
    }
};

// the focused description editor in the row of a position: at least one line high, below the title, inside the row
const getDescriptionEditor = (title) => dialog.evaluate((title) => {
    const row = [...document.querySelectorAll('.x-grid3-row')]
        .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
    const titleBox = row.querySelector('.sales-document-positiongrid-title').getBoundingClientRect();
    const rowBox = row.getBoundingClientRect();
    const editor = document.activeElement;
    const box = editor.getBoundingClientRect();
    return {
        oneLine: box.height >= parseFloat(getComputedStyle(editor).lineHeight),
        belowTitle: box.top >= titleBox.bottom - 1,
        insideRow: box.bottom <= rowBox.bottom + 1,
    };
}, title);

// the description shown below the title of a position
const getDescription = (title) => dialog.evaluate((title) => [...document.querySelectorAll('.x-grid3-row')]
    .find((row) => row.offsetParent && row.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title)
    ?.querySelector('.sales-document-positiongrid-description')?.textContent.trim(), title);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async (title) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const positions = [1, 2].map((i) => ({title: `pos ${i}`, description: i === 1 ? 'description of pos 1' : null,
            pos_number: String(i), sorting: i * 10000, type: 'PRODUCT', quantity: 1, unit_price: 10, unit_price_type: 'net',
            sales_tax_rate: 19}));
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {invoice: invoice.id, customer: customer.id};
    }, TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
    await setQuickFilter(TITLE);
    dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await dialog.waitForFunction(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
        .some((el) => el.offsetParent && el.textContent.trim() === 'pos 2'), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
});

afterAll(async () => {
    // not saved
    await dialog?.close();
    await setQuickFilter('');
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
    await lib.closeBrowser();
});

describe('Tab order of a position: title, description, next cell', () => {
    test('a position without description: tab from the title edits its description, then the quantity', async () => {
        // the title editor starts with a click on the title (delayed, a double click opens the position dialog)
        const title = await dialog.evaluateHandle(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
            .find((el) => el.offsetParent && el.textContent.trim() === 'pos 2'));
        await title.click();
        await waitForFocus('cell', 'pos 2');

        await dialog.keyboard.press('Tab');
        await waitForFocus('description', '');
        // the editor of the empty description is shown (it was 3px high), the row grows with it
        expect(await getDescriptionEditor('pos 2')).toEqual({oneLine: true, belowTitle: true, insideRow: true});
        await dialog.keyboard.type('description of pos 2');
        await dialog.keyboard.press('Tab');
        await waitForFocus('cell', '1');
        expect(await getDescription('pos 2')).toBe('description of pos 2');

        // shift + tab: back to the description, then the title
        await dialog.keyboard.down('Shift');
        await dialog.keyboard.press('Tab');
        await waitForFocus('description', 'description of pos 2');
        await dialog.keyboard.press('Tab');
        await dialog.keyboard.up('Shift');
        await waitForFocus('cell', 'pos 2');
        await dialog.keyboard.press('Escape');
    });

    test('a new position: tab from its title edits its description', async () => {
        // the quick add row: the title (product picker) of a new position, enter adds it and the focus stays in the
        // add row for the next one (fluent add)
        const quickadd = await dialog.evaluateHandle(() => [...document.querySelectorAll('.x-grid3-row .x-grid3-col-title input')]
            .find((el) => el.offsetParent));
        await quickadd.click();
        await dialog.waitForFunction((el) => document.activeElement === el, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, quickadd);
        await dialog.keyboard.type('pos 3');
        await dialog.waitForFunction((el) => el.value === 'pos 3', {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, quickadd);
        await dialog.keyboard.press('Enter');
        await dialog.waitForFunction((el) => document.activeElement === el && el.value === '',
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, quickadd);

        // the title editor of the new position starts with a click on its title, like for the others
        const title = await dialog.waitForFunction(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
            .find((el) => el.offsetParent && el.textContent.trim() === 'pos 3'), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await title.click();
        await waitForFocus('cell', 'pos 3');

        await dialog.keyboard.press('Tab');
        await waitForFocus('description', '');
        await dialog.keyboard.type('description of pos 3');
        await dialog.keyboard.press('Tab');
        await waitForFocus('cell', '1');
        await dialog.keyboard.press('Escape');
        expect(await getDescription('pos 3')).toBe('description of pos 3');
        // the other positions: as before
        expect(await getDescription('pos 1')).toBe('description of pos 1');
    });
});
