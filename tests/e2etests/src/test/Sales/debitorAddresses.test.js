import lib from '../../lib/browser.js';

// the billing addresses of a debitor: a grid with a default record (Tine.widgets.grid.DefaultRecordPlugin) - each
// address is shown once, in the order of the store, with the mark on the default one
// NOTE: the plugin handled added / removed records before the grid view inserted / removed their rows. Its refresh of
//       the whole view made the view insert the added record a second time (the last address twice when the addresses
//       came after the grid was rendered, an added address twice), and the new default address after removing the
//       default one replaced the row of the removed one - which the view removed then.
const suffix = Math.round(Math.random() * 10000000);
const CUSTOMER = `E2E Addresses ${suffix}`;
const DEBITOR = `E2E Addresses Debitor ${suffix}`;
const TIMEOUT = () => lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');

let customer = null;

beforeAll(async () => {
    await lib.getBrowser('Sales');
    customer = await global.page.evaluate(async (name, debitor) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        return Tine.Sales.saveCustomer({
            name,
            postal: {name, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            // the grid shows the addresses sorted by locality
            debitors: [{name: debitor, division_id: division.id, billing: [
                {name: 'Billing A', street: 'A-Str. 1', postalcode: '52062', locality: 'Aachen', countryname: 'DE', is_default: true},
                {name: 'Billing B', street: 'B-Str. 2', postalcode: '10115', locality: 'Berlin', countryname: 'DE'},
                {name: 'Billing C', street: 'C-Str. 3', postalcode: '29221', locality: 'Celle', countryname: 'DE'},
            ]}],
        });
    }, CUSTOMER, DEBITOR);
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Debitoren');
    // the module may have been the active one already (state of the test user)
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
    // only the debitor of the test - there may be more debitors than the first page of the grid shows
    await lib.setQuickFilter(global.page, '.t-app-sales', DEBITOR);
    await global.page.waitForFunction((name) => [...document.querySelectorAll('.t-app-sales .x-grid3-col-name')]
        .some((cell) => cell.offsetParent && cell.textContent.trim() === name), {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, DEBITOR);
});

// a failed test leaves its dialogs open - the next one wouldn't get a new window for the same record
afterEach(async () => {
    for (const page of await global.browser.pages()) {
        if (page !== global.page) await page.close();
    }
});

afterAll(async () => {
    await lib.setQuickFilter(global.page, '.t-app-sales', '').catch(() => {});
    await global.page?.evaluate(async (id) => Tine.Sales.deleteCustomers([id]), customer?.id).catch(() => {});
    await lib.closeBrowser();
});

// the grid of the billing addresses (field "billing" of the debitor)
const BILLING = 'billing';

const getGridId = (dialog) => dialog.evaluate((field) => Ext.ComponentMgr.all.items.find((cmp) => cmp.fieldName === field).id, BILLING);

// the rows of the grid of the billing addresses: the name of the address, and whether the row shows the default mark
const getBillingRows = (dialog) => dialog.evaluate((field) => {
    const grid = Ext.ComponentMgr.all.items.find((cmp) => cmp.fieldName === field);
    return [...grid.el.dom.querySelectorAll('.x-grid3-row')].map((row) => ({
        name: row.textContent.match(/Billing [A-Z]/)?.[0] || row.textContent.trim(),
        isDefault: !!row.querySelector('.tb-default-record-mark'),
    }));
}, BILLING);

const waitForBillingCount = (dialog, count) => dialog.waitForFunction(
    (field, n) => Ext.ComponentMgr.all.items.find((cmp) => cmp.fieldName === field)?.store.getCount() === n,
    {timeout: TIMEOUT()}, BILLING, count);

// the grid shows the addresses of the store: the rows show their titles (rendered async)
const waitForBillingRows = (dialog, count) => dialog.waitForFunction((field, n) => {
    const grid = Ext.ComponentMgr.all.items.find((cmp) => cmp.fieldName === field);
    const rows = [...grid.el.dom.querySelectorAll('.x-grid3-row')];
    return grid.store.getCount() === n && rows.length > 0 && rows.every((row) => /Billing [A-Z]/.test(row.textContent));
}, {timeout: TIMEOUT()}, BILLING, count);

const expectBillingRows = async (dialog, names, defaultName) => {
    await waitForBillingRows(dialog, names.length);
    expect(await getBillingRows(dialog)).toStrictEqual(names.map((name) => ({name, isDefault: name === defaultName})));
};

const openDebitor = async () => {
    const dialog = await lib.getEditDialog(DEBITOR, null, {selector: '.t-app-sales .x-grid3-col-name', clickCount: 2, timeout: TIMEOUT()});
    await waitForBillingCount(dialog, 3);
    return dialog;
};

describe('billing addresses of a debitor', () => {
    test('addresses loaded after the grid is rendered are shown once each', async () => {
        // the request of the debitor is held until the grid of the billing addresses and its rows (none yet) are
        // rendered - the addresses come after that, as for a user when the request takes a bit longer
        let heldRequest = null;
        const popupPromise = new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(new Error('the dialog of the debitor did not open')), lib.getEnvInt('TEST_TIMEOUT_POPUP_OPEN'));
            const onTarget = async (target) => {
                if (target.type() !== 'page') return;
                global.browser.off('targetcreated', onTarget);
                clearTimeout(timer);
                const popup = await target.page();
                await popup.setRequestInterception(true);
                popup.on('request', async (request) => {
                    // fetchPostData(): postData() is not available in Firefox (WebDriver BiDi)
                    const postData = request.method() === 'POST' ? ((await request.fetchPostData()) || '') : '';
                    if (postData.includes('"Sales.getDebitor"')) {
                        heldRequest = request;
                    } else {
                        request.continue();
                    }
                });
                resolve(popup);
            };
            global.browser.on('targetcreated', onTarget);
        });
        await lib.clickOnElementWithLabel(global.page, '.t-app-sales .x-grid3-col-name', DEBITOR, {clickCount: 2});
        const dialog = await popupPromise;
        await dialog.waitForFunction((field) => {
            const grid = window.Ext?.ComponentMgr?.all.items.find((cmp) => cmp.fieldName === field);
            // the view renders its rows (here: none) after the grid (deferRowRender)
            return grid?.rendered && grid.getView().mainBody?.dom.innerHTML !== '';
        }, {timeout: TIMEOUT()}, BILLING);
        expect(heldRequest).not.toBeNull();
        await heldRequest.continue();

        await waitForBillingCount(dialog, 3);
        await expectBillingRows(dialog, ['Billing A', 'Billing B', 'Billing C'], 'Billing A');
    });

    test('an added address is shown once', async () => {
        const dialog = await openDebitor();
        const gridId = await getGridId(dialog);
        const addressDialog = await lib.getEditDialog('Anschrift erstellen', dialog, {selector: `#${gridId} .x-btn-text`});
        await lib.formFillInputField(addressDialog, {selector: 'input[name=name]', value: 'Billing D'});
        await lib.formFillInputField(addressDialog, {selector: 'input[name=locality]', value: 'Dresden'});
        await lib.clickOnElementWithLabel(addressDialog, '.x-btn-text', 'Ok');

        await waitForBillingCount(dialog, 4);
        await expectBillingRows(dialog, ['Billing A', 'Billing B', 'Billing C', 'Billing D'], 'Billing A');
    });

    test('removing the default address makes the first one the default', async () => {
        const dialog = await openDebitor();
        const gridId = await getGridId(dialog);
        await expectBillingRows(dialog, ['Billing A', 'Billing B', 'Billing C'], 'Billing A');
        await lib.clickOnElement(dialog, `#${gridId} .x-grid3-row:first-child .x-grid3-cell-inner`);
        await lib.clickOnElementWithLabel(dialog, `#${gridId} .x-btn-text`, 'Entferne Anschrift');

        await waitForBillingCount(dialog, 2);
        await expectBillingRows(dialog, ['Billing B', 'Billing C'], 'Billing B');
    });

    test('"Als Standard festlegen" moves the mark to the selected address', async () => {
        const dialog = await openDebitor();
        const gridId = await getGridId(dialog);
        await expectBillingRows(dialog, ['Billing A', 'Billing B', 'Billing C'], 'Billing A');
        await lib.clickOnElement(dialog, `#${gridId} .x-grid3-row:last-child .x-grid3-cell-inner`);
        await lib.clickOnElementWithLabel(dialog, `#${gridId} .x-btn-text`, 'Als Standard festlegen');

        await dialog.waitForFunction((id) => !!document.querySelector(`#${id} .x-grid3-row:last-child .tb-default-record-mark`),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, gridId);
        await expectBillingRows(dialog, ['Billing A', 'Billing B', 'Billing C'], 'Billing C');
    });
});
