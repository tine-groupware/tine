import lib from '../../lib/browser.js';

// Number spinner fields of the customer dialog (Sales → Kund*innen): they show the stored values in the German number
// format with their decimal precision, round typed values to it, and save the rounded values.
// The test creates its own customer, so it does not depend on demodata.
const suffix = Math.round(Math.random() * 10000000);
const CUSTOMER = `E2E Spinner ${suffix}`;
const APP = '.t-app-sales';
const FIELDS = {
    creditTerm: 'input[name=credit_term]',
    currencyTransRate: 'input[name=currency_trans_rate]',
    discount: 'input[name=discount]',
};

let customerId = null;

const openCustomer = () => lib.getEditDialog(CUSTOMER, null,
    {selector: `${APP} .t-contenttype-customer .x-grid3-col-name`, clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

// the stored values of the spinner fields
const getStoredValues = () => global.page.evaluate(async (id) => {
    const customer = await Tine.Sales.getCustomer(id);
    return {
        creditTerm: Number(customer.credit_term),
        currencyTransRate: Number(customer.currency_trans_rate),
        discount: Number(customer.discount),
    };
}, customerId);

// the values of the record loaded by the dialog, not values changed by typing - they may take longer
const assertShownValues = async (dialog, {creditTerm, currencyTransRate, discount}) => {
    const options = {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')};
    await lib.assertFormInputValue(dialog, FIELDS.creditTerm, creditTerm, options);
    await lib.assertFormInputValue(dialog, FIELDS.currencyTransRate, currencyTransRate, options);
    await lib.assertFormInputValue(dialog, FIELDS.discount, discount, options);
};

// Saving the customer in the dialog makes the grid re-sort its rows and reload them 100 ms later
// (Tine.widgets.grid.GridPanel.onUpdateRecord). A double click on the row during the reload can get lost.
// Call this before the action that starts the load, then await the returned function.
const watchCustomerGridLoad = async () => {
    const loadId = await global.page.evaluate((appSelector) => {
        const appEl = document.querySelector(appSelector);
        const grid = Ext.ComponentMgr.all.items.find((c) => c instanceof Tine.widgets.grid.GridPanel && c.rendered
            && c.store && c.getEl().hasClass('t-contenttype-customer') && appEl?.contains(c.getEl().dom));
        if (!grid) throw new Error('watchCustomerGridLoad: customer grid not found');
        const id = `e2eCustomerGridLoad${Date.now()}`;
        const done = () => { window[id] = true; };
        grid.store.on('load', done, null, {single: true});
        grid.store.on('exception', done, null, {single: true});
        return id;
    }, APP);
    return () => global.page.waitForFunction((id) => window[id] === true,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, loadId);
};

// types values with more decimals than the fields allow: they are rounded to their decimal precision on blur
const fillSpinners = async (dialog) => {
    await lib.formFillInputField(dialog, {selector: FIELDS.creditTerm, value: '25'});
    await lib.formFillInputField(dialog, {selector: FIELDS.currencyTransRate, value: '25,2458', expectedValue: '25,25'});
    await lib.formFillInputField(dialog, {selector: FIELDS.discount, value: '25,8477', expectedValue: '25,8'});
};

beforeAll(async () => {
    await lib.getBrowser('Sales', 'Kund*innen');
    customerId = await global.page.evaluate(async (name) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name,
            postal: {name, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name, division_id: division.id}],
            credit_term: 30,
            currency_trans_rate: 1,
            discount: 15.2,
        });
        return customer.id;
    }, CUSTOMER);
    // only the customer of the test - there may be more customers than the first page of the grid shows
    await lib.setQuickFilter(global.page, APP, CUSTOMER);
    await global.page.waitForFunction((name) => [...document.querySelectorAll('.t-app-sales .t-contenttype-customer .x-grid3-col-name')]
        .some((cell) => cell.textContent.trim() === name), {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, CUSTOMER);
});

// a failed test leaves its dialog open - the next one wouldn't get a new window for the same record
afterEach(async () => {
    for (const page of await global.browser.pages()) {
        if (page !== global.page) await page.close();
    }
});

afterAll(async () => {
    await global.page?.evaluate(async (id) => Tine.Sales.deleteCustomers([id]), customerId).catch(() => {});
    // after the deletion, so the grid doesn't show the deleted customer (e.g. in a shared debug browser)
    await lib.setQuickFilter(global.page, APP, '').catch(() => {});
    await lib.closeBrowser();
});

describe('Spinner fields of the customer dialog', () => {
    test('stored values are shown formatted, typed values are rounded, cancel discards them', async () => {
        const dialog = await openCustomer();
        await assertShownValues(dialog, {creditTerm: '30', currencyTransRate: '1,00', discount: '15,2'});

        await fillSpinners(dialog);

        // Cancel with unsaved changes asks "Seite verlassen?" - OK closes the dialog without saving.
        await lib.clickOnElementWithLabel(dialog, '.x-panel-btns button', 'Abbrechen');
        await lib.answerMessageBox(dialog, 'ok', {title: 'Seite verlassen?', pageCloses: true});

        expect(await getStoredValues()).toStrictEqual({creditTerm: 30, currencyTransRate: 1, discount: 15.2});
    });

    test('the rounded values are saved and shown again', async () => {
        const dialog = await openCustomer();
        await fillSpinners(dialog);
        const gridLoaded = await watchCustomerGridLoad();
        await lib.clickOnElementWaitPageClosed(dialog, '.x-panel-btns button', 'Ok');
        await gridLoaded();

        expect(await getStoredValues()).toStrictEqual({creditTerm: 25, currencyTransRate: 25.25, discount: 25.8});

        const reopened = await openCustomer();
        await assertShownValues(reopened, {creditTerm: '25', currencyTransRate: '25,25', discount: '25,8'});
        await lib.clickOnElementWaitPageClosed(reopened, '.x-panel-btns button', 'Abbrechen');
    });
});
