import lib from '../../lib/browser.js';

// The positions grid grows with its rows (autoHeight). Its columns can be wider than the grid (e.g. many columns in a
// narrow dialog): the rows scroll horizontally then, and the header scrolls with them. Before, the columns beyond the
// right edge of the grid were cut off and could not be reached.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Positions Scroll ${suffix}`;
// a dialog this wide shows more columns in the positions grid than fit into it: the layout "big" of the grid (wider than
// 1000 px, the dialog from about 1260 px) with the title at its minimum width needs about 1100 px for its columns, the
// grid has about 1040 px here (it fit into the grid of a dialog 1400 px wide without the type column)
const POPUP_WIDTH = 1320;
const POPUP_HEIGHT = 900;

let ids = null;
let dialog = null;

// the last visible column of the positions grid: its header cell and its cell in the row of the position, and the right
// edge of the grid
const getLastColumn = (title) => dialog.evaluate((title) => {
    const row = [...document.querySelectorAll('.x-grid3-row')]
        .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
    const grid = row.closest('.x-grid-panel');
    const headers = [...grid.querySelectorAll('.x-grid3-hd-row td')].filter((td) => td.offsetWidth);
    const header = headers[headers.length - 1];
    const column = [...header.classList].find((cls) => cls.startsWith('x-grid3-td-'));
    const box = (el) => {
        const rect = el.getBoundingClientRect();
        return {left: Math.round(rect.left), right: Math.round(rect.right)};
    };
    return {column, header: box(header), cell: box(row.querySelector(`.${column}`)), gridRight: box(grid).right};
}, title);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async (title) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const positions = ['pos 1', 'pos 2'].map((posTitle, i) => ({
            title: posTitle, pos_number: String(i + 1), sorting: (i + 1) * 10000, type: 'PRODUCT',
            quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19,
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
    await dialog?.close();
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
    // after the data: an error dialog left by a failed test would block the quick filter
    await lib.setQuickFilter(global.page, '.t-app-sales', '');
    await lib.closeBrowser();
});

test('columns wider than the positions grid scroll horizontally, the header follows', async () => {
    dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await dialog.setViewport({width: POPUP_WIDTH, height: POPUP_HEIGHT});
    // the last column is cut off by the right edge of the grid (the grid laid out for the size of the dialog)
    await dialog.waitForFunction((title) => {
        const row = [...document.querySelectorAll('.x-grid3-row')]
            .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
        const grid = row?.closest('.x-grid-panel');
        const headers = grid ? [...grid.querySelectorAll('.x-grid3-hd-row td')].filter((td) => td.offsetWidth) : [];
        return headers.length && headers[headers.length - 1].getBoundingClientRect().right > grid.getBoundingClientRect().right;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, 'pos 2').catch(async () => {
        // the precondition of the test: report the columns instead of a timeout
        throw new Error(`the columns of the positions grid fit into the grid: ${JSON.stringify(await getLastColumn('pos 2'))}`);
    });

    // scroll the rows to the right with the mouse wheel (e.g. shift + wheel, trackpad)
    const row = await dialog.waitForFunction((title) => [...document.querySelectorAll('.x-grid3-row')]
        .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, 'pos 2');
    await row.hover();
    await dialog.mouse.wheel({deltaX: 2000});

    // the last column is in the grid now, its header cell above its cell
    try {
        await dialog.waitForFunction((title) => {
            const row = [...document.querySelectorAll('.x-grid3-row')]
                .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
            const grid = row.closest('.x-grid-panel');
            const headers = [...grid.querySelectorAll('.x-grid3-hd-row td')].filter((td) => td.offsetWidth);
            const header = headers[headers.length - 1];
            const column = [...header.classList].find((cls) => cls.startsWith('x-grid3-td-'));
            const cell = row.querySelector(`.${column}`).getBoundingClientRect();
            return cell.right <= grid.getBoundingClientRect().right
                && Math.round(header.getBoundingClientRect().left) === Math.round(cell.left);
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, 'pos 2');
    } catch (e) {
        // report the boxes instead of a timeout
        const last = await getLastColumn('pos 2');
        expect(last.cell.right).toBeLessThanOrEqual(last.gridRight);
        expect(last.header.left).toEqual(last.cell.left);
        throw e;
    }
});
