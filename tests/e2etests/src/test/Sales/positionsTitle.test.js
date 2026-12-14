import lib from '../../lib/browser.js';

// Titles of positions are often long (e.g. of headings): they wrap in the positions grid and are edited inline in a
// textarea as high as the title. A title has no line breaks: pasted line breaks become spaces, enter (also with shift)
// completes the edit.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Position Title ${suffix}`;
const HEADING = `Chapter ${suffix}: a heading which is much longer than the column of the titles is wide, so it has to wrap - `
    + 'and some more words to make sure that it wraps in a wide column on a big screen as well';

let ids = null;
let dialog = null;

// the title shown in the grid and the title editor (textarea), if shown
const getTitle = () => dialog.evaluate(() => {
    const title = [...document.querySelectorAll('.sales-document-positiongrid-title')]
        .find((el) => el.offsetParent && el.textContent.startsWith('Chapter'));
    // NOTE: a hidden editor is moved out of view (hide mode offsets)
    const editor = [...document.querySelectorAll('.sales-document-positiongrid-title-editor textarea')]
        .find((el) => el.offsetParent && el.getBoundingClientRect().bottom > 0);
    return {
        text: title?.textContent,
        height: title?.getBoundingClientRect().height,
        lineHeight: title && parseFloat(getComputedStyle(title).lineHeight),
        editor: editor && {value: editor.value, height: editor.getBoundingClientRect().height, focused: document.activeElement === editor},
    };
});

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async ({title, heading}) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const positions = [
            {title: heading, sorting: 10000, type: 'HEADING'},
            {title: 'pos 1', pos_number: '1', sorting: 20000, type: 'PRODUCT', quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19},
        ];
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {invoice: invoice.id, customer: customer.id};
    }, {title: TITLE, heading: HEADING});
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    // the quick filter loads the grid with the invoice of the test (a load of all invoices may meet records other tests
    // change meanwhile)
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
    dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await dialog.waitForFunction(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
        .some((el) => el.offsetParent && el.textContent.startsWith('Chapter')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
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

describe('Long titles of positions', () => {
    test('a long title wraps, it is edited in a textarea as high as the title, without line breaks', async () => {
        const before = await getTitle();
        expect(before.text).toBe(HEADING);
        expect(before.height).toBeGreaterThanOrEqual(2 * before.lineHeight);

        // the title editor starts with a click on the title (delayed, a double click opens the position dialog)
        const title = await dialog.evaluateHandle(() => [...document.querySelectorAll('.sales-document-positiongrid-title')]
            .find((el) => el.offsetParent && el.textContent.startsWith('Chapter')));
        await title.click();
        await dialog.waitForFunction(() => document.activeElement?.closest('.sales-document-positiongrid-title-editor'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        const editing = await getTitle();
        expect(editing.editor.value).toBe(HEADING);
        expect(editing.editor.height).toBeGreaterThanOrEqual(editing.height);

        // pasted text with line breaks
        // NOTE: insertText inserts like a paste does (input event) - the clipboard isn't available in headless browsers
        await dialog.keyboard.press('End');
        await dialog.evaluate(() => document.execCommand('insertText', false, ' part 2\npart 3'));
        await dialog.waitForFunction((expected) => document.activeElement?.value === expected,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, `${HEADING} part 2 part 3`);

        // shift + enter (a line break in other textareas) completes the edit
        await dialog.keyboard.down('Shift');
        await dialog.keyboard.press('Enter');
        await dialog.keyboard.up('Shift');
        try {
            await dialog.waitForFunction((expected) => [...document.querySelectorAll('.sales-document-positiongrid-title')]
                .some((el) => el.offsetParent && el.textContent === expected), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
            `${HEADING} part 2 part 3`);
        } catch (e) {
            // report what is shown instead
            expect(await getTitle()).toEqual({text: `${HEADING} part 2 part 3`});
        }
        expect((await getTitle()).editor).toBeUndefined();
    });
});
