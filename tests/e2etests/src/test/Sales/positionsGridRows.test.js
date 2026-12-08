import lib from '../../lib/browser.js';

// The positions grid of a document shows each position in its own row, and the quick add row at the end, also after
// a position was removed or changed in the position dialog (the dialog replaces the position in the grid: removed
// and inserted again). The renumbering after a removal refreshed the view before the view removed the row itself:
// the row of the next position disappeared, or the quick add fields replaced the title of a position.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Position Rows ${suffix}`;

let ids = null;

// the quick filter of the module shown (the Sales app has one per module)
const setQuickFilter = async (value) => {
    const input = await global.page.evaluateHandle(() => [...document.querySelectorAll('.t-app-sales input.x-form-search-trigger')]
        .find((el) => el.offsetParent));
    await input.click({clickCount: 3});
    await global.page.keyboard.press('Backspace');
    if (value) await input.type(value);
    await global.page.keyboard.press('Enter');
};

// the rows of the positions grid as shown: [Pos., title], the quick add row as 'QUICKADD' (its title cell has the
// product picker)
const getRows = (dialog) => dialog.evaluate(() => {
    const scroller = [...document.querySelectorAll('.x-grid3-scroller')]
        .find((el) => el.offsetParent && el.querySelector('.x-grid3-col-pos_number'));
    return [...scroller.querySelectorAll('.x-grid3-row')].map((row) => {
        const title = row.querySelector('.x-grid3-col-title');
        return title?.querySelector('input') ? 'QUICKADD'
            : [row.querySelector('.x-grid3-col-pos_number')?.textContent.trim(), title?.textContent.trim()];
    });
});

const waitForRows = async (dialog, expected) => {
    try {
        await dialog.waitForFunction((expected) => {
            const scroller = [...document.querySelectorAll('.x-grid3-scroller')]
                .find((el) => el.offsetParent && el.querySelector('.x-grid3-col-pos_number'));
            const rows = [...(scroller?.querySelectorAll('.x-grid3-row') || [])].map((row) => {
                const title = row.querySelector('.x-grid3-col-title');
                return title?.querySelector('input') ? 'QUICKADD'
                    : [row.querySelector('.x-grid3-col-pos_number')?.textContent.trim(), title?.textContent.trim()];
            });
            return JSON.stringify(rows) === JSON.stringify(expected);
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, expected);
    } catch (e) {
        // report what the grid shows instead
        expect(await getRows(dialog)).toEqual(expected);
    }
};

// selects the row of a position: a click on its type cell (no inline editor there)
const selectPosition = async (dialog, title) => {
    const cell = await dialog.evaluateHandle((title) => [...document.querySelectorAll('.x-grid3-row')]
        .find((row) => row.offsetParent && row.querySelector('.x-grid3-col-title')?.textContent.trim() === title)
        ?.querySelector('.x-grid3-td-type'), title);
    await cell.click();
    await dialog.waitForFunction((title) => [...document.querySelectorAll('.x-grid3-row-selected')]
        .some((row) => row.querySelector('.x-grid3-col-title')?.textContent.trim() === title),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, title);
};

const openInvoice = async () => {
    const dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await waitForRows(dialog, [['1', 'pos A'], ['2', 'pos B'], ['3', 'pos C'], 'QUICKADD']);
    return dialog;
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
        const positions = ['A', 'B', 'C'].map((letter, i) => ({title: `pos ${letter}`, pos_number: String(i + 1),
            sorting: (i + 1) * 10000, type: 'PRODUCT', quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19}));
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {invoice: invoice.id, customer: customer.id};
    }, TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
    await setQuickFilter(TITLE);
});

afterAll(async () => {
    await setQuickFilter('');
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
});

describe('Rows of the positions grid', () => {
    test('a position removed in the middle: the other positions stay, the numbers close the gap', async () => {
        const dialog = await openInvoice();
        try {
            await selectPosition(dialog, 'pos B');
            await lib.clickOnElementWithLabel(dialog, '.x-btn-text', 'Entferne Rechnungsposition');
            await waitForRows(dialog, [['1', 'pos A'], ['2', 'pos C'], 'QUICKADD']);
        } finally {
            await dialog.close();
        }
    });

    test('positions changed in the position dialog stay in their rows, the numbers stay', async () => {
        const dialog = await openInvoice();
        try {
            // the last position (above the quick add row) and one in the middle
            for (const title of ['pos C', 'pos B']) {
                await selectPosition(dialog, title);
                const positionDialog = await lib.getEditDialog('Rechnungsposition bearbeiten', dialog);
                await lib.clickOnElementWithLabel(positionDialog, '.x-btn-text', 'Ok');
                await waitForRows(dialog, [['1', 'pos A'], ['2', 'pos B'], ['3', 'pos C'], 'QUICKADD']);
            }
        } finally {
            await dialog.close();
        }
    });
});
