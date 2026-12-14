import lib from '../../lib/browser.js';

// Positions of a document can be inactive (feature documentPositionActive): they keep their prices, but are not in the
// sums (and not exported, not in the eDocument). The feature shows the field active as the first column of the
// positions grid, a click on it (de)activates the position. Inactive positions are dimmed and can't be edited, also
// without the feature (it only shows the column): documents don't change, they just can't be changed back.
// NOTE: the feature is switched in this client only (other test files run in parallel), so the document dialog opens
//       as an Ext window in the same page (a popup would load the config of the server). The server doesn't depend on
//       the feature.
// NOTE: invoices, not offers - "Angebote" are the legacy offers where the feature legacyOffers is on.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Positions Active ${suffix}`;

let ids = null;

const setFeature = (enabled) => global.page.evaluate((enabled) => {
    Tine.Sales.registry.peek('config').features.value.documentPositionActive = enabled;
}, enabled);

// the positions grid of the open document dialog (Ext window)
const GRID = '.x-window .x-grid3-scroller';

// the rows of the positions grid: {title, active (class), opacity of the title cell}, and the header of the first column
// NOTE: only what is shown - hidden columns (e.g. by the responsive layout) keep their cells in the DOM
const getGridState = () => global.page.evaluate((gridSelector) => {
    const scroller = [...document.querySelectorAll(gridSelector)]
        .find((el) => el.offsetParent && el.querySelector('.x-grid3-col-title'));
    const firstHeader = [...(scroller?.closest('.x-grid3')?.querySelectorAll('.x-grid3-header td') || [])]
        .find((td) => td.offsetParent);
    return {
        firstColumn: firstHeader ? [...firstHeader.classList].find((c) => c.startsWith('x-grid3-td-')) : null,
        rows: [...(scroller?.querySelectorAll('.x-grid3-row') || [])]
            .filter((row) => row.querySelector('.sales-document-positiongrid-title'))
            .map((row) => ({
                title: row.querySelector('.sales-document-positiongrid-title').textContent.trim(),
                inactive: row.classList.contains('sales-document-position-inactive'),
                opacity: getComputedStyle(row.querySelector('.x-grid3-td-title')).opacity,
                // the switch of the column active (null without the column or if it isn't shown)
                checked: [...row.querySelectorAll('.x-grid3-td-active .form-switch input[role=switch]')]
                    .find((input) => input.offsetParent)?.checked ?? null,
            })),
    };
}, GRID);

// the net sum of the positions shown in the dialog
const getNetSum = () => global.page.evaluate(() => document.querySelector('.x-window input[name=positions_net_sum]')?.value);

const waitForNetSum = async (expected) => {
    try {
        await global.page.waitForFunction((expected) => document.querySelector('.x-window input[name=positions_net_sum]')?.value
            .startsWith(expected), {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, expected);
    } catch (e) {
        throw new Error(`net sum is "${await getNetSum()}", expected "${expected}"`, {cause: e});
    }
};

// clicks a cell of the positions grid where it is now, as soon as nothing covers it (e.g. the backdrop of a closing
// message box) - the grid renders its rows again now and then (e.g. after the sums are calculated), so a handle of the
// cell could be detached from the document by the time of the click
const clickCell = async (title, column, options = {}) => {
    let center;
    try {
        center = await (await global.page.waitForFunction((gridSelector, title, column) => {
            const scroller = [...document.querySelectorAll(gridSelector)]
                .find((el) => el.offsetParent && el.querySelector('.x-grid3-col-title'));
            const row = [...(scroller?.querySelectorAll('.x-grid3-row') || [])]
                .find((r) => r.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
            const cell = row?.querySelector(`.x-grid3-td-${column}`);
            const rect = cell?.getBoundingClientRect();
            if (!rect) return false;
            const point = {x: rect.x + rect.width / 2, y: rect.y + rect.height / 2};
            return cell.contains(document.elementFromPoint(point.x, point.y)) && point;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, GRID, title, column)).jsonValue();
    } catch (e) {
        throw new Error(`the cell "${column}" of the position "${title}" can't be clicked`, {cause: e});
    }
    await global.page.mouse.click(center.x, center.y, options);
};

// opens the invoice as an Ext window (double click on its row)
const openInvoice = async () => {
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .x-grid3-cell-inner', TITLE, {clickCount: 2});
    await global.page.waitForFunction(() => [...document.querySelectorAll('.x-window .sales-document-positiongrid-title')]
        .filter((el) => el.offsetParent).length === 4, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
};

// closes a dialog (Ext window) without saving - confirms the question about unsaved changes if the dialog asks it
const cancelDialog = async (windowSelector) => {
    await lib.clickOnElementWithLabel(global.page, `${windowSelector} .x-toolbar-right-row button`, 'Abbrechen');
    const state = await global.page.waitForFunction((sel) => {
        if (document.querySelector('.modal.vue-message-box.show')) return 'asked';
        return [...document.querySelectorAll(sel)].some((el) => el.offsetParent) ? false : 'closed';
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, windowSelector);
    if (await state.jsonValue() === 'asked') {
        await lib.clickOnElementWithLabel(global.page, '.modal.vue-message-box.show button', 'OK');
        await lib.waitForElement(global.page, windowSelector, {hidden: true});
    }
};

const closeInvoice = () => cancelDialog('.x-window:has(.sales-document-positiongrid-title)');

// a click on the title of an inactive position starts no editor (the inline editor starts delayed)
const expectNoEditorOn = async (title) => {
    await clickCell(title, 'title');
    await global.page.waitForFunction(() => {
        const grid = Ext.ComponentMgr.all.items.find((c) => c.ddSortCol === 'sorting' && c.rendered && c.getEl().isVisible(true));
        return grid && !grid.delayedEditing;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    expect(await global.page.evaluate(() => [...document.querySelectorAll('.x-window .x-editor')]
        .filter((el) => el.offsetParent && getComputedStyle(el).visibility !== 'hidden').length)).toBe(0);
};

// a click on the title of an active position starts its editor - the counterpart of expectNoEditorOn, which would also
// pass with a grid that starts no editor at all
const expectEditorOn = async (title) => {
    await clickCell(title, 'title');
    await global.page.waitForFunction(() => document.activeElement?.closest('.sales-document-positiongrid-title-editor'),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    await global.page.keyboard.press('Escape');
    await global.page.waitForFunction(() => !document.activeElement?.closest('.sales-document-positiongrid-title-editor'),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
};

// the titles of the open windows
const getWindowTitles = () => global.page.evaluate(() => [...document.querySelectorAll('.x-window .x-window-header-text')]
    .filter((el) => el.offsetParent).map((el) => el.textContent.trim()));

// a double click on an inactive position opens no position dialog: checked by the dialog of an active position
// opened after it (the double clicks are handled in their order)
const expectNoDialogFor = async (inactiveTitle, activeTitle) => {
    await clickCell(inactiveTitle, 'title', {count: 2});
    await clickCell(activeTitle, 'title', {count: 2});
    try {
        await global.page.waitForFunction((title) => [...document.querySelectorAll('.x-window .x-window-header-text')]
            .some((el) => el.offsetParent && el.textContent.includes(title)), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, activeTitle);
    } catch (e) {
        throw new Error(`no position dialog of "${activeTitle}", windows: ${JSON.stringify(await getWindowTitles())}`, {cause: e});
    }
    expect((await getWindowTitles()).filter((title) => title.includes(inactiveTitle))).toEqual([]);

    const dialogId = await global.page.evaluate((title) => [...document.querySelectorAll('.x-window')]
        .find((win) => win.offsetParent && win.querySelector('.x-window-header-text')?.textContent.includes(title))?.id, activeTitle);
    await cancelDialog(`#${dialogId}`);
};

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async ({title}) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const position = (name, sorting, price, data = {}) => Object.assign({
            title: name, pos_number: String(sorting / 10000), sorting, type: 'PRODUCT', quantity: 1, unit_price: price,
            unit_price_type: 'net', sales_tax_rate: 19,
        }, data);
        const invoice = await Tine.Sales.saveDocument_Invoice({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions: [
                position('pos A', 10000, 10),
                position('pos B', 20000, 20, {active: false}),
                position('pos C', 30000, 30),
                // headings can be (de)activated too
                position('heading D', 40000, 0, {type: 'HEADING'}),
            ],
        });
        return {invoice: invoice.id, customer: customer.id};
    }, {title: TITLE});
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
    // dialogs as Ext windows in this page, see above
    await global.page.evaluate(() => { Tine.WindowFactory = new Ext.ux.WindowFactory({windowType: 'Ext'}); });
});

afterAll(async () => {
    await setFeature(false).catch(() => {});
    await lib.setQuickFilter(global.page, '.t-app-sales', '').catch(() => {});
    await global.page.evaluate(async ({invoice, customer}) => {
        await Tine.Sales.deleteDocument_Invoices([invoice]);
        await Tine.Sales.deleteCustomers([customer]);
    }, ids);
    await lib.closeBrowser();
});

test('with the feature: the first column activates positions, inactive ones are dimmed, not editable and not in the sums', async () => {
    await setFeature(true);
    await openInvoice();

    let state = await getGridState();
    expect(state.firstColumn).toBe('x-grid3-td-active');
    expect(state.rows.map((r) => [r.title, r.inactive])).toEqual([['pos A', false], ['pos B', true], ['pos C', false], ['heading D', false]]);
    expect(state.rows.map((r) => r.checked)).toEqual([true, false, true, true]);
    expect(Number(state.rows[1].opacity)).toBeLessThan(1);
    expect(Number(state.rows[0].opacity)).toBe(1);
    await waitForNetSum('40,00');

    await expectNoEditorOn('pos B');
    // an inline edit ended with a key (Escape) before: the dialog of a position still closes with the first click on
    // "Abbrechen" - the focus of the dialog doesn't scroll the page and move the dialog under the mouse (Tinebase
    // accessibility.scss, focus-visible after a key)
    await expectEditorOn('pos A');
    await expectNoDialogFor('pos B', 'pos C');

    // deactivate the heading (no prices: the sum stays) and pos A, activate pos B - the clicks are handled in their order
    await clickCell('heading D', 'active');
    await clickCell('pos A', 'active');
    await waitForNetSum('30,00');
    await clickCell('pos B', 'active');
    await waitForNetSum('50,00');
    state = await getGridState();
    expect(state.rows.map((r) => [r.title, r.inactive])).toEqual([['pos A', true], ['pos B', false], ['pos C', false], ['heading D', true]]);
    expect(state.rows.map((r) => r.checked)).toEqual([false, true, true, false]);

    // activated again, it can be edited again (inline)
    await expectEditorOn('pos B');

    await closeInvoice();
});

test('without the feature: no column, inactive positions stay inactive (dimmed, not editable, not in the sums)', async () => {
    await setFeature(false);
    await openInvoice();

    const state = await getGridState();
    expect(state.firstColumn).not.toBe('x-grid3-td-active');
    expect(state.rows.map((r) => r.checked)).toEqual([null, null, null, null]);
    expect(state.rows.map((r) => [r.title, r.inactive])).toEqual([['pos A', false], ['pos B', true], ['pos C', false], ['heading D', false]]);
    await waitForNetSum('40,00');
    await expectNoEditorOn('pos B');

    await closeInvoice();
});
