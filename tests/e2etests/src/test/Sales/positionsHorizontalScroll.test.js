import lib from '../../lib/browser.js';

// The positions grid grows with its rows (autoHeight). Its columns can be wider than the grid (e.g. many columns in a
// narrow dialog): the rows scroll horizontally then, and the header scrolls with them. Before, the columns beyond the
// right edge of the grid were cut off and could not be reached.
// The layout chosen by the width of the grid (auto) fits into it, so the test chooses the layout "Large" (all columns,
// about 1800 px) in the column menu of a dialog whose grid is about 1070 px wide (the layout "big" in auto).
// NOTE: an order: the chosen layout is remembered for the user per positions model, and the other tests of the positions
//       grid use invoices, credits and deliveries (in parallel, with the same user). Not offers - "Angebote" are the
//       legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Positions Scroll ${suffix}`;
const POPUP_WIDTH = 1320;
const POPUP_HEIGHT = 900;

let ids = null;
let dialog = null;

// waits until the positions grid laid out for the size of the dialog: its width didn't change for 300 ms
const waitForStableGrid = () => dialog.waitForFunction((title) => {
    const row = [...document.querySelectorAll('.x-grid3-row')]
        .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
    const grid = row?.closest('.x-grid-panel');
    if (!grid) return false;
    const signature = [grid.offsetWidth, window.innerWidth].join();
    if (window.e2eGridSignature !== signature) {
        window.e2eGridSignature = signature;
        window.e2eGridSince = Date.now();
        return false;
    }
    return Date.now() - window.e2eGridSince >= 300;
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), polling: 50}, 'pos 2');

// chooses a layout (e.g. 'large') in the column menu of the positions grid (the button at the right of its header)
// NOTE: not every installation has German translations of the layouts (e.g. "Large" or "Extra groß") -> the label is
//       translated like in the menu (GridViewMenuPlugin)
// NOTE: a menu opened while the dialog still lays out (e.g. after a resize) is hidden again, and the button ignores
//       clicks shortly after its menu got hidden -> wait for the layout, open the menu again if the item doesn't show
const chooseLayout = async (name) => {
    const label = await dialog.evaluate((name) => Ext.util.Format.capitalize(window.i18n._(name)), name);
    for (let attempt = 1; ; attempt++) {
        await waitForStableGrid();
        const button = await dialog.waitForFunction((title) => {
            const row = [...document.querySelectorAll('.x-grid3-row')]
                .find((el) => el.offsetParent && el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
            const btn = row?.closest('.x-grid-panel').querySelector('.ext-ux-grid-gridviewmenuplugin-menuBtn');
            return btn?.offsetWidth ? btn : null;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, 'pos 2');
        await button.click();
        try {
            // hidden menus stay in the DOM, moved out of the viewport
            await dialog.waitForFunction((label) => [...document.querySelectorAll('.x-menu-item')].some((el) => {
                const rect = el.getBoundingClientRect();
                return el.textContent.trim() === label && rect.width && rect.right > 0 && rect.bottom > 0;
            }), {timeout: 2000}, label);
            break;
        } catch (e) {
            if (attempt >= 3) throw e;
        }
    }
    await lib.clickOnElementWithLabel(dialog, '.x-menu-item', label);
};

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
        const order = await Tine.Sales.saveDocument_Order({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {order: order.id, customer: customer.id};
    }, TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Aufträge');
    // the quick filter loads the grid with the order of the test (a load of all orders may meet records other tests
    // change meanwhile)
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
});

afterAll(async () => {
    // the next order dialog of the user follows the width of the grid again (auto)
    await dialog?.evaluate(async () => {
        const provider = Ext.state.Manager.getProvider();
        await Promise.all(Object.keys(provider.state)
            .filter((name) => name.includes('Order Position') && name.endsWith('-responsiveMode'))
            .map((name) => provider.clear(name)));
    }).catch(() => {});
    await dialog?.close();
    await global.page.evaluate(async ({order, customer}) => {
        await Tine.Sales.deleteDocument_Orders([order]);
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
    await chooseLayout('large');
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
