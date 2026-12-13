import lib from '../../lib/browser.js';

// The inline editors of the positions grid are shown on the cell they edit:
// - a number removed with tab: the positions are numbered again and the rows rendered again - their descriptions
//   (markdown) are rendered asynchronously, the rows grow after the editor of the title was shown. Before, the editor
//   stayed where the title was before the rows grew: on a row above.
// - the discount of a position without discount type: its editor sets the type when it starts, the row is rendered
//   again. Before, the editor was aligned to the removed cell: at the left edge of the grid.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Position Editors ${suffix}`;
// wide enough for the discount column (responsive layout of the positions grid)
const POPUP_WIDTH = 1920;
const POPUP_HEIGHT = 1080;

let ids = null;
let dialog = null;

// the shown grid editor (with the focus) and the cell of the column in the row of the position, and whether markdown
// is still to be rendered
const getEditorAndCell = (title, column) => dialog.evaluate((title, column) => {
    const box = (el) => {
        if (!el) return null;
        const rect = el.getBoundingClientRect();
        return {left: Math.round(rect.left), top: Math.round(rect.top)};
    };
    const editor = [...document.querySelectorAll('.x-grid-editor')]
        .find((el) => el.offsetParent && el.contains(document.activeElement));
    const row = [...document.querySelectorAll('.x-grid3-row')]
        .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
    return {
        editor: box(editor),
        cell: box(row?.querySelector(`.x-grid3-td-${column}`)),
        markdownLoading: document.querySelectorAll('.tb-markdown-loading').length,
    };
}, title, column);

// waits until the editor is shown on the cell of the column in the row of the position (after markdown was rendered)
const waitForEditorOnCell = async (title, column) => {
    try {
        await dialog.waitForFunction((title, column) => {
            const editor = [...document.querySelectorAll('.x-grid-editor')]
                .find((el) => el.offsetParent && el.contains(document.activeElement));
            const row = [...document.querySelectorAll('.x-grid3-row')]
                .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
            const cell = row?.querySelector(`.x-grid3-td-${column}`);
            if (!editor || !cell || document.querySelectorAll('.tb-markdown-loading').length) return false;
            const editorBox = editor.getBoundingClientRect();
            const cellBox = cell.getBoundingClientRect();
            return Math.abs(editorBox.left - cellBox.left) <= 1 && Math.abs(editorBox.top - cellBox.top) <= 1;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, title, column);
    } catch (e) {
        // report the boxes instead of a timeout
        const state = await getEditorAndCell(title, column);
        expect(state.markdownLoading).toEqual(0);
        expect(state.editor).toEqual(state.cell);
        throw e;
    }
};

// the cell of the column in the row of the position
const getCell = (title, column) => dialog.waitForFunction((title, column) => [...document.querySelectorAll('.x-grid3-row')]
    .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title)
    ?.querySelector(`.x-grid3-td-${column}`), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, title, column);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async (title) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        // descriptions (markdown) in the rows above the edited one
        const positions = ['1', '2', '3'].map((number, i) => ({
            title: `pos ${number}`, description: `description of pos ${number}`, pos_number: number,
            sorting: (i + 1) * 10000, type: 'PRODUCT', quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19,
        }));
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {invoice: invoice.id, customer: customer.id};
    }, TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    // the quick filter loads the grid with the invoice of the test (a load of all invoices may meet records other tests
    // change meanwhile)
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
});

afterAll(async () => {
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
    // after the data: an error dialog left by a failed test would block the quick filter
    await lib.setQuickFilter(global.page, '.t-app-sales', '');
    await lib.closeBrowser();
});

describe('Editors of the positions grid', () => {
    // each test opens the invoice as saved (the changes are not saved)
    beforeEach(async () => {
        dialog = await lib.getEditDialog(TITLE, null,
            {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
        await dialog.setViewport({width: POPUP_WIDTH, height: POPUP_HEIGHT});
        await getCell('pos 3', 'pos_number');
    });

    afterEach(async () => {
        await dialog?.close();
        dialog = null;
    });

    test('a number removed with tab: the editor of the title is on the title of its position', async () => {
        await (await getCell('pos 3', 'pos_number')).click();
        await dialog.waitForFunction(() => document.activeElement?.closest('.x-grid-editor'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        // NOTE: keys (not the form helpers): the test is about what tab does after the number was removed
        await dialog.keyboard.down('Control');
        await dialog.keyboard.press('a');
        await dialog.keyboard.up('Control');
        await dialog.keyboard.press('Backspace');
        await dialog.keyboard.press('Tab');
        await waitForEditorOnCell('pos 3', 'title');
    });

    test('the discount of a position without discount type: its editor is on its cell', async () => {
        await (await getCell('pos 1', 'position_discount_sum')).click();
        await waitForEditorOnCell('pos 1', 'position_discount_sum');
    });
});
