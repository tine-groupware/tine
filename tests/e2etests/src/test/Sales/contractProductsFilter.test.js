import lib from '../../lib/browser.js';

// the filter "Produkte" of contracts (Sales → Verträge): defined by the fields of the products of the contract (e.g.
// contracts with a product that has no invoice position or no quota yet), or the names of the products ("enthält", as
// before)
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Contract Products ${suffix}`;
const WITH_POSITION = `${TITLE} with position`;
const WITHOUT_POSITION = `${TITLE} without position`;
const APP = '.t-app-sales';
const TIMEOUT = () => lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED');

let setup = null;
// NOTE: the grid sets the filter rows of the filter toolbar to the filter of the answer of each search - a row added or
//       changed meanwhile is gone then. Searches start also without a click on "Suche starten" (e.g. after a filter row
//       was removed, or one when a definition starts - seen in about 1 of 4 runs), so the steps that change rows wait
//       for the searches in flight and check the rows afterwards, and do it again if a search answer rendered them.
// the searches of contracts in flight
let pendingSearches = 0;
const isContractSearch = (request) => request.url().includes('/index.php') && (request.postData() || '').includes('"Sales.searchContracts"');
const waitForNoPendingSearch = async () => {
    const deadline = Date.now() + TIMEOUT();
    while (pendingSearches > 0 && Date.now() < deadline) {
        await global.page.waitForResponse((response) => isContractSearch(response.request()), {timeout: Math.max(deadline - Date.now(), 1)}).catch(() => {});
    }
};
// the filter panel was hidden before the test (its state is saved for the user)
let filterPanelOpened = false;

// the visible rows of the filter toolbar (also the ones of a definition), with their ids
const getFilterRows = () => global.page.evaluate((app) => [...document.querySelectorAll(`${app} tr.fw-ftb-frow`)]
    .filter((row) => row.offsetParent).map((row) => ({
        id: row.id,
        field: row.querySelector(':scope > td.tw-ftb-frow-field input')?.value,
        operator: row.querySelector(':scope > td.tw-ftb-frow-operator input')?.value,
    })), APP);

const getGridTitles = () => global.page.evaluate((app) => [...document.querySelectorAll(`${app} .x-grid3-row .x-grid3-col-title`)]
    .filter((cell) => cell.offsetParent).map((cell) => cell.textContent.trim()), APP);

const waitForGridTitles = (titles) => global.page.waitForFunction((app, expected) => {
    const shown = [...document.querySelectorAll(`${app} .x-grid3-row .x-grid3-col-title`)].filter((cell) => cell.offsetParent)
        .map((cell) => cell.textContent.trim()).sort();
    return JSON.stringify(shown) === JSON.stringify([...expected].sort());
}, {timeout: TIMEOUT()}, APP, titles).catch(() => {});

// picks an item of the combo (field or operator) of a filter row
// NOTE: a combo list opened right after a selection in another combo may be closed by the blur of that one (deferred) -
//       the trigger is clicked again then, like a user would (as pickComboItem of debitorDispatchConfig.test.js)
const pickCombo = async (cellSelector, label) => {
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    for (;;) {
        // NOTE: Ext hides a collapsed list by visibility (it keeps its size and offsetParent)
        const listShown = await global.page.evaluate(() => [...document.querySelectorAll('.x-combo-list')].some((list) => {
            const style = getComputedStyle(list);
            return style.visibility === 'visible' && style.display !== 'none' && list.getBoundingClientRect().height > 0;
        }));
        if (!listShown) {
            await lib.clickOnElement(global.page, `${cellSelector} .x-form-trigger`);
        }
        try {
            await lib.clickOnElementWithLabel(global.page, '.x-combo-list-item', label, {timeout: Math.max(Math.min(2000, deadline - Date.now()), 1)});
            break;
        } catch (err) {
            if (Date.now() >= deadline) throw err;
        }
    }
    return global.page.waitForFunction((selector, value) => document.querySelector(`${selector} input`)?.value === value,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, cellSelector, label).then(() => true, () => false);
};

// a new filter row after the quick search row (button "+" of that row), with the field "Produkte"
const addProductsFilter = async () => {
    for (let attempt = 1; ; attempt++) {
        await waitForNoPendingSearch();
        const rows = await getFilterRows();
        if (rows.length === 1) {
            await lib.clickOnElement(global.page, `#${rows[0].id} td.tw-ftb-frow-pbutton button`);
            await global.page.waitForFunction((app) => [...document.querySelectorAll(`${app} tr.fw-ftb-frow`)].filter((row) => row.offsetParent).length === 2,
                {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, APP);
        }
        const row = (await getFilterRows())[1];
        const picked = await pickCombo(`#${row.id} > td.tw-ftb-frow-field`, 'Produkte');
        await waitForNoPendingSearch();
        const shown = (await getFilterRows()).find((r) => r.id === row.id);
        if (picked && shown?.field === 'Produkte') {
            return row;
        }
        if (attempt >= 3) {
            throw new Error(`no filter row "Produkte" after ${attempt} attempts: ${JSON.stringify(await getFilterRows())}`);
        }
    }
};

// starts the search: returns the filter it sent and the number of contracts found (reported if the grid is wrong)
const startSearch = async () => {
    const searched = global.page.waitForResponse((response) => response.request().postData()?.includes('"Sales.searchContracts"'), {timeout: TIMEOUT()});
    await lib.clickOnElementWithLabel(global.page, `${APP} .x-btn-text`, 'Suche starten');
    const response = await searched;
    const sent = JSON.parse(response.request().postData()).params?.filter;
    const found = (await response.json().catch(() => null))?.result?.totalcount;
    return {sent, found};
};

// the titles shown by the grid, and what the search sent and found (diagnostics of a wrong result)
const getSearchResult = async (search) => ({
    titles: await getGridTitles(),
    quickFilter: await global.page.evaluate((app) => [...document.querySelectorAll(`${app} input.x-form-search-trigger`)]
        .find((el) => el.offsetParent)?.value, APP),
    search,
});

beforeAll(async () => {
    await lib.getBrowser('Sales');
    global.page.on('request', (request) => { if (isContractSearch(request)) pendingSearches++; });
    const done = (request) => { if (isContractSearch(request)) pendingSearches--; };
    global.page.on('requestfinished', done);
    global.page.on('requestfailed', done);
    setup = await global.page.evaluate(async (withPosition, withoutPosition) => {
        const product = (await Tine.Sales.searchProducts([], {limit: 1})).results[0];
        const aggregate = {product_id: product.id, quantity: 1, interval: 1, billing_point: 'begin'};
        const contracts = [
            // a quota of 0 is a quota (only an empty one is none)
            await Tine.Sales.saveContract({title: withPosition, products: [{...aggregate, invoice_position_number: '10', quota: 0}]}),
            await Tine.Sales.saveContract({title: withoutPosition, products: [aggregate]}),
        ];
        // the name of the product as the client shows it
        const productName = Tine.Tinebase.data.Record.setFromJson(product, Tine.Sales.Model.Product).getTitle();
        return {contractIds: contracts.map((contract) => contract.id), productName: await productName};
    }, WITH_POSITION, WITHOUT_POSITION);

    await lib.clickOnElementWithLabel(global.page, `${APP} .tine-mainscreen-centerpanel-west .x-tree-node a span`, 'Verträge');
    // the module may have been the active one already (state of the test user)
    await lib.refreshGridAndWaitForReady(global.page, APP);
    if (!(await getFilterRows()).length) {
        filterPanelOpened = true;
        await lib.clickOnElementWithLabel(global.page, `${APP} .x-btn-text`, 'Filter');
        await global.page.waitForFunction((app) => [...document.querySelectorAll(`${app} tr.fw-ftb-frow`)].some((row) => row.offsetParent),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, APP);
    }
});

beforeEach(async () => {
    // a filter row of the test before (button "-" of the row)
    for (const row of (await getFilterRows()).slice(1)) {
        await lib.clickOnElement(global.page, `#${row.id} td.tw-ftb-frow-mbutton button`);
    }
    await global.page.waitForFunction((app) => [...document.querySelectorAll(`${app} tr.fw-ftb-frow`)].filter((row) => row.offsetParent).length === 1,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, APP);
    // only the contracts of the test (quick search)
    await lib.setQuickFilter(global.page, APP, '');
    await lib.setQuickFilter(global.page, APP, TITLE);
    await waitForGridTitles([WITH_POSITION, WITHOUT_POSITION]);
    await waitForNoPendingSearch();
    expect(await getGridTitles()).toEqual(expect.arrayContaining([WITH_POSITION, WITHOUT_POSITION]));
});

afterAll(async () => {
    await lib.setQuickFilter(global.page, APP, '').catch(() => {});
    if (filterPanelOpened) {
        await lib.clickOnElementWithLabel(global.page, `${APP} .x-btn-text`, 'Verberge Filter').catch(() => {});
    }
    await global.page?.evaluate(async (ids) => Tine.Sales.deleteContracts(ids), setup?.contractIds).catch(() => {});
    await lib.closeBrowser();
});

describe('filter "Produkte" of contracts', () => {
    test('contains: the names of the products', async () => {
        const productsRow = await addProductsFilter();
        expect(await pickCombo(`#${productsRow.id} > td.tw-ftb-frow-operator`, 'enthält')).toBe(true);
        await lib.formFillInputField(global.page, {selector: `#${productsRow.id} > td.tw-ftb-frow-value input`, value: setup.productName});

        const search = await startSearch();
        await waitForGridTitles([WITH_POSITION, WITHOUT_POSITION]);
        const result = await getSearchResult(search);
        expect({...result, titles: result.titles.sort()}).toMatchObject({titles: [WITH_POSITION, WITHOUT_POSITION].sort()});
        // the filter is sent as before (not as a definition)
        const filter = await global.page.evaluate(() => Ext.ComponentMgr.all.items
            .find((cmp) => cmp.fieldStore && cmp.recordClass?.getMeta?.('modelName') === 'Contract').getValue()
            .find((f) => f.field === 'products'));
        expect(filter).toMatchObject({operator: 'contains', value: setup.productName});
    });

    test.each([
        ['invoice position', 'Rechnungspos.'],
        ['quota', 'Kontingent'],
    ])('defined by: contracts with a product without %s', async (name, fieldLabel) => {
        const productsRow = await addProductsFilter();
        expect((await getFilterRows())[1].operator).toBe('definiert durch');
        const knownRows = (await getFilterRows()).map((row) => row.id);
        await lib.clickOnElementWithLabel(global.page, `#${productsRow.id} td.tw-ftb-frow-value button`, 'Starte Definition');
        // the first row of the definition (the fields of the products of the contract)
        await global.page.waitForFunction((app, known) => [...document.querySelectorAll(`${app} tr.fw-ftb-frow`)]
            .some((row) => row.offsetParent && !known.includes(row.id)), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')},
            APP, knownRows);
        // the definition row: e.g. "Rechnungspos." "ist gleich" (empty) - again if a search answer rendered the
        // definition meanwhile (see the NOTE at the top)
        let definitionRow = null;
        for (let attempt = 1; ; attempt++) {
            await waitForNoPendingSearch();
            definitionRow = (await getFilterRows()).find((row) => !knownRows.includes(row.id));
            const set = await pickCombo(`#${definitionRow.id} > td.tw-ftb-frow-field`, fieldLabel)
                && await pickCombo(`#${definitionRow.id} > td.tw-ftb-frow-operator`, 'ist gleich');
            await waitForNoPendingSearch();
            const shown = (await getFilterRows()).find((row) => row.id === definitionRow.id);
            if (set && shown?.field === fieldLabel && shown?.operator === 'ist gleich') break;
            if (attempt >= 3) {
                throw new Error(`the definition row shows "${shown?.field}" "${shown?.operator}" after ${attempt} attempts`);
            }
        }

        const search = await startSearch();
        await waitForGridTitles([WITHOUT_POSITION]);
        expect(await getSearchResult(search)).toMatchObject({titles: [WITHOUT_POSITION]});

        // back to the filter of the contracts (breadcrumb "Verträge" of the definition), where the next test starts
        await lib.clickOnElementWithLabel(global.page, `${APP} .x-btn-text`, 'Verträge');
        await global.page.waitForFunction((app, id) => document.querySelector(`${app} #${id}`)?.offsetParent,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, APP, productsRow.id);
    });

});
