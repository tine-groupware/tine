import lib from '../../lib/browser.js';

// drag and drop scrolls the scrollable container under the mouse near its upper / lower edge (Ext.dd.ScrollManager
// autoScroll), so a drop target out of view can be reached - here: sorting the positions of a proforma invoice
// (DDSortPlugin). NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
// In the document dialog the form scrolls (the positions grid is as high as its rows).
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Drag Scroll ${suffix}`;
const COUNT = 40;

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

// the positions grid: the titles of its rows in their order, and the container that scrolls them (marked)
const getPositions = (dialog) => dialog.evaluate(() => {
    const grid = [...document.querySelectorAll('.x-grid3-scroller')].find((el) => el.offsetParent && el.textContent.includes('pos 1'));
    let scrollEl = grid;
    while (scrollEl && !(['auto', 'scroll'].includes(getComputedStyle(scrollEl).overflowY)
        && scrollEl.scrollHeight > scrollEl.clientHeight + 1)) {
        scrollEl = scrollEl.parentElement;
    }
    scrollEl?.setAttribute('data-e2e-scroll', 'positions');
    const rows = [...grid.querySelectorAll('.x-grid3-row')].filter((row) => /pos \d+/.test(row.textContent));
    const box = scrollEl?.getBoundingClientRect();
    return {
        titles: rows.map((row) => row.textContent.match(/pos \d+/)[0]),
        scrollTop: scrollEl?.scrollTop ?? null,
        visibleRows: box ? rows.filter((row) => row.getBoundingClientRect().bottom <= box.bottom).length : null,
    };
});

const getScrollTop = (dialog) => dialog.$eval('[data-e2e-scroll="positions"]', (el) => el.scrollTop);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async (title, count) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const positions = [...Array(count).keys()].map((i) => ({title: `pos ${i + 1}`, sorting: (i + 1) * 10000, type: 'TEXT'}));
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {invoice: invoice.id, customer: customer.id};
    }, TITLE, COUNT);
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

describe('Drag and drop scrolls near the edges of the scrolled container', () => {
    test('a position dragged to the lower edge is dropped on a position that was out of view', async () => {
        // the invoice: double click on its row (title / customer cell)
        const dialog = await lib.getEditDialog(TITLE, null,
            {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

        try {
            await dialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-scroller')]
                .some((el) => el.offsetParent && el.textContent.includes('pos 1')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
            const before = await getPositions(dialog);
            expect(before.titles).toHaveLength(COUNT);
            expect(before.scrollTop).not.toBeNull();
            expect(before.visibleRows).toBeLessThan(COUNT - 10);

            // the first position in view (the form may show the header first), and the lower edge of the container
            const {from, bottom} = await dialog.evaluate(() => {
                const box = document.querySelector('[data-e2e-scroll="positions"]').getBoundingClientRect();
                const row = [...document.querySelectorAll('.x-grid3-row')].find((el) => el.textContent.includes('pos 1'));
                row.scrollIntoView({block: 'nearest'});
                const rowBox = row.getBoundingClientRect();
                return {
                    from: {x: rowBox.x + rowBox.width / 2, y: rowBox.y + rowBox.height / 2},
                    bottom: {x: rowBox.x + rowBox.width / 2, y: Math.min(box.bottom, window.innerHeight) - 15},
                };
            });
            const scrollTopAtStart = await getScrollTop(dialog);

            // drag the first position to the lower edge and hold it there: the container scrolls slowly
            await dialog.mouse.move(from.x, from.y);
            await dialog.mouse.down();
            await dialog.mouse.move(from.x + 10, from.y + 10, {steps: 5});
            await dialog.mouse.move(bottom.x, bottom.y, {steps: 20});
            await dialog.waitForFunction((start) => document.querySelector('[data-e2e-scroll="positions"]').scrollTop > start + 300,
                {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, scrollTopAtStart);

            // out of the edge zone it stops; drop on the position under the mouse there
            await dialog.mouse.move(bottom.x, bottom.y - 50, {steps: 5});
            const stopped = await getScrollTop(dialog);
            await new Promise((resolve) => setTimeout(resolve, 300));
            expect(await getScrollTop(dialog)).toBe(stopped);
            await dialog.mouse.up();
            // the drag proxy is hidden (visibility) when the drop is done
            await dialog.waitForSelector('.x-dd-drag-proxy', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

            const after = await getPositions(dialog);
            expect(after.titles).toHaveLength(COUNT);
            expect(after.titles[0]).toBe('pos 2');
            // dropped behind positions that were out of view when the drag started
            expect(after.titles.indexOf('pos 1')).toBeGreaterThan(before.visibleRows);
        } finally {
            await dialog.close();
        }
    });
});
