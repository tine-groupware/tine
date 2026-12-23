import lib from '../../lib/browser.js';

// dispatch config of debitors (Sales → Debitoren): the config dialogs of the transport methods, a custom config with
// several transports, and dispatching a booked invoice with the config of its debitor
// NOTE: dialogs open as browser popups (default of preference windowtype). Headless, a popup gets the viewport
//       TEST_RESOLUTION (and the window opening it is 800x600, which skews the zoom correction of the popup size) -
//       the tests give each dialog the size it asked for, as users see it.
// NOTE: the manual dispatch test has no document types. The e-mail dispatch test sends the eDocument only: the paper
//       slip (pdf) needs a document service (OnlyOffice / preview service), which the CI stack doesn't have.
//       Dispatching with a paper slip is covered by Sales_Document_ControllerTest (test preview service). Booked
//       invoices can't be deleted, the invoices stay.
const suffix = Math.round(Math.random() * 10000000);
const CUSTOMER = `E2E Dispatch ${suffix}`;
const DEBITOR = `E2E Debitor ${suffix}`;
const EMAIL = `e2e${suffix}@example.org`;
const OK_BUTTON = 'Ok';
const CANCEL_BUTTON = 'Abbrechen';
const TYPES = {
    custom: 'Benutzer*innendefinierte Konfiguration',
    email: 'E-Mail',
    manual: 'Manueller Versandvorgang',
};

let customer = null;

const fieldWrap = (name) => `.x-form-field-wrap:has(input[name="${name}"])`;
const getFieldValue = (page, name) => page.$eval(`input[name="${name}"]`, (el) => el.value);
const waitForFieldValue = (page, name, value) => page.waitForFunction((n, v) => document.querySelector(`input[name="${n}"]`)?.value === v,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, name, value);
const getGridRows = (page) => page.$$eval('.x-grid3-row', (rows) => rows.filter((row) => row.offsetParent)
    .map((row) => row.textContent.replace(/\s+/g, ' ').trim()));

// opens a popup by clicking an element (not a button with a label)
const openPopupBy = async (page, click) => {
    const popupPromise = lib.getNewWindow(lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'));
    popupPromise.catch(() => {});
    await click();
    const popup = await popupPromise;
    await lib.waitForAppReady(popup);
    return popup;
};

// the size the dialog asks for: as openWindow of the generated edit dialogs (Tine.Tinebase.ApplicationStarter)
const useDialogSize = async (popup) => {
    const size = await popup.evaluate(() => {
        const dialog = Ext.ComponentMgr.all.items.find((cmp) => cmp instanceof Tine.widgets.dialog.EditDialog);
        return {width: dialog.windowWidth || 600, height: dialog.windowHeight || Tine.widgets.form.RecordForm.getFormHeight(dialog.recordClass)};
    });
    await popup.setViewport(size);
    // the layout follows the resize (buffered): the buttons (Ok / Abbrechen) move to the bottom of the window
    await popup.waitForFunction((height) => {
        const buttons = [...document.querySelectorAll('.x-toolbar-right-row button')].filter((button) => button.offsetParent);
        const bottom = Math.max(...buttons.map((button) => button.getBoundingClientRect().bottom));
        return window.innerHeight === height && bottom <= height && bottom > height - 60;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, size.height);
};

// all fields of the dialog are visible without scrolling: above the buttons (Ok / Abbrechen)
const expectFieldsFit = async (popup) => {
    const cutOff = await popup.evaluate(() => {
        const buttons = [...document.querySelectorAll('.x-toolbar-right-row button')].filter((button) => button.offsetParent);
        const limit = Math.min(...buttons.map((button) => button.getBoundingClientRect().top));
        return [...document.querySelectorAll('.x-form-item')].filter((item) => item.offsetParent)
            .filter((item) => item.getBoundingClientRect().bottom > limit)
            .map((item) => item.querySelector('label')?.textContent.trim() || item.querySelector('input')?.name);
    });
    expect(cutOff).toStrictEqual([]);
};

// all rows of the grid are visible without scrolling
const expectRowsFit = async (popup) => {
    const cutOff = await popup.evaluate(() => [...document.querySelectorAll('.x-grid3-row')].filter((row) => row.offsetParent)
        .filter((row) => row.getBoundingClientRect().bottom > row.closest('.x-grid3-scroller').getBoundingClientRect().bottom + 1)
        .map((row) => row.textContent.trim()));
    expect(cutOff).toStrictEqual([]);
};

/**
 * selects the row of the invoice in the grid of the invoices and clicks "Belegversandt" - again until the click sends
 * the dispatch request
 * NOTE: a reload of the grid after the click on the row (e.g. a change notification of the invoice booked via the API
 *       before) drops the selection and disables the button. A click on the disabled button is lost: in the CI the
 *       grid showed "0 ausgewählt", the invoice was still booked and no message box came.
 */
const dispatchInvoice = async (documentNumber) => {
    const isDispatchRequest = async (req) => ((await req.fetchPostData()) || '').includes('"Sales.dispatchDocument"');
    for (let attempt = 1; ; attempt++) {
        await lib.clickOnElementWithLabel(global.page, '.t-app-sales .x-grid3-col-document_number', documentNumber,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
        const enabled = await lib.waitForActionableButton(global.page, 'Belegversandt', 3000, '.t-app-sales .x-btn-text')
            .then(() => true, () => false);
        if (enabled) {
            // fetchPostData(): postData() is not available in Firefox (WebDriver BiDi)
            const request = global.page.waitForRequest(isDispatchRequest, {timeout: 5000}).then(() => true, () => false);
            await lib.clickOnElementWithLabel(global.page, '.t-app-sales .x-btn-text', 'Belegversandt');
            if (await request) {
                return;
            }
        }
        if (attempt >= 3) {
            throw new Error(`"Belegversandt" sent no dispatch request for ${documentNumber} (${attempt} attempts)`);
        }
    }
};

const openDebitor = () => lib.getEditDialog(DEBITOR, null,
    {selector: '.t-app-sales .x-grid3-col-name', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

// opens the dialog of a config field (edit trigger)
const openConfig = async (page, fieldName) => {
    const dialog = await openPopupBy(page, () => lib.clickOnElement(page, `${fieldWrap(fieldName)} .x-form-trigger`));
    await useDialogSize(dialog);
    await expectFieldsFit(dialog);
    return dialog;
};

// opens a row of the grid of a custom config (double click)
const openRow = async (page, text) => {
    const dialog = await openPopupBy(page, () => lib.clickOnElementWithLabel(page, '.x-grid3-col-dispatch_type', text, {clickCount: 2}));
    await useDialogSize(dialog);
    await expectFieldsFit(dialog);
    return dialog;
};

// picks an item of a combo by its trigger
// NOTE: a combo with blurOnSelect (e.g. the type combo of a custom config) runs its blur 100 ms after a selection, which
//       collapses its list: a list opened again right after closed at once in the CI ("timed out ... looking for
//       .x-combo-list-item"). The trigger is clicked again then, like a user would - but not while the list is shown,
//       that would close it.
const pickComboItem = async (page, fieldName, label) => {
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    for (;;) {
        // NOTE: Ext hides a collapsed list by visibility (it keeps its size and offsetParent)
        const listShown = await page.evaluate(() => [...document.querySelectorAll('.x-combo-list')].some((list) => {
            const style = getComputedStyle(list);
            return style.visibility === 'visible' && style.display !== 'none' && list.getBoundingClientRect().height > 0;
        }));
        if (!listShown) {
            await lib.clickOnElement(page, `${fieldWrap(fieldName)} .x-form-trigger`);
        }
        try {
            await lib.clickOnElementWithLabel(page, '.x-combo-list-item', label, {timeout: Math.max(Math.min(2000, deadline - Date.now()), 1)});
            return;
        } catch (err) {
            if (Date.now() >= deadline) throw err;
        }
    }
};

const selectDispatchType = async (debitorDialog, type, configTitle) => {
    await pickComboItem(debitorDialog, 'edocument_dispatch_type', type);
    await waitForFieldValue(debitorDialog, 'edocument_dispatch_config', configTitle);
};

// picks a transport type in the dialog of a custom config: the selection adds its row to the grid at once
// NOTE: the list opened right after the selection of the previous type collapses about 100 ms later (blur of
//       blurOnSelect, see pickComboItem()). A click on an item in that moment reaches no item: nothing is selected and
//       no row is added (CI: the grid showed the row of the first type only). The type is picked again then - only
//       while its row is missing, as the grid refuses a type twice.
const pickTransportType = async (customDialog, type, rowCount) => {
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    for (;;) {
        await pickComboItem(customDialog, 'dispatch_type', type);
        try {
            await customDialog.waitForFunction((count) => [...document.querySelectorAll('.x-grid3-row')].filter((row) => row.offsetParent).length === count,
                {timeout: Math.max(Math.min(2000, deadline - Date.now()), 1)}, rowCount);
            return;
        } catch (err) {
            if (Date.now() >= deadline) {
                throw new Error(`no row for the transport type "${type}", rows: ${JSON.stringify(await getGridRows(customDialog))}`, {cause: err});
            }
        }
    }
};

const getDebitor = () => global.page.evaluate(async (id) => Tine.Sales.getDebitor(id), customer.debitors[0].id);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    customer = await global.page.evaluate(async (name, debitor, email) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        // electronic address of the buyer: needed by a valid XRechnung (e-mail dispatch test)
        const eas = (await Tine.Sales.searchEDocument_EASs([{field: 'code', operator: 'equals', value: '9930'}], {})).results[0];
        return Tine.Sales.saveCustomer({
            name,
            postal: {name, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: debitor, division_id: division.id, eas_id: eas.id, electronic_address: 'DE123456789',
                edocument_dispatch_type: 'Sales_Model_EDocument_Dispatch_Email',
                edocument_dispatch_config: {email}}],
        });
    }, CUSTOMER, DEBITOR, EMAIL);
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
    // NOTE: the booked invoice keeps the customer
    await global.page?.evaluate(async (id) => Tine.Sales.deleteCustomers([id]), customer?.id).catch(() => {});
    await lib.closeBrowser();
});

describe('Dispatch config of debitors', () => {
    test('saved email config: title, values and dialog', async () => {
        const debitorDialog = await openDebitor();
        expect(await getFieldValue(debitorDialog, 'edocument_dispatch_config')).toBe(`Dispatch to Email: ${EMAIL}`);

        const configDialog = await openConfig(debitorDialog, 'edocument_dispatch_config');
        expect(await getFieldValue(configDialog, 'email')).toBe(EMAIL);
        expect(await getGridRows(configDialog)).toStrictEqual(['Papierbeleg', 'eDokument']);
        expect(await configDialog.$eval('input[name="expects_feedback"]', (el) => el.checked)).toBe(false);

        await lib.formFillInputField(configDialog, {selector: 'input[name="email"]', value: `neu-${EMAIL}`});
        await lib.clickOnElementWaitPageClosed(configDialog, 'button', OK_BUTTON);
        await waitForFieldValue(debitorDialog, 'edocument_dispatch_config', `Dispatch to Email: neu-${EMAIL}`);

        await lib.clickOnElementWaitPageClosed(debitorDialog, 'button', OK_BUTTON);
        const debitor = await getDebitor();
        expect(debitor.edocument_dispatch_type).toBe('Sales_Model_EDocument_Dispatch_Email');
        expect(debitor.edocument_dispatch_config.email).toBe(`neu-${EMAIL}`);
    });

    test('custom config with several transports: reopened before and after saving', async () => {
        const debitorDialog = await openDebitor();
        await selectDispatchType(debitorDialog, TYPES.custom, '...');

        // pick two transports, each one gets a row
        const customDialog = await openConfig(debitorDialog, 'edocument_dispatch_config');
        for (const [index, type] of [TYPES.email, TYPES.manual].entries()) {
            await pickTransportType(customDialog, type, index + 1);
        }
        await expectRowsFit(customDialog);

        // configure each transport: row → its dialog → config dialog of the transport
        const configure = async (type, fieldName, value, title) => {
            const rowDialog = await openRow(customDialog, type);
            const transportDialog = await openConfig(rowDialog, 'dispatch_config');
            await lib.formFillInputField(transportDialog, {selector: `[name="${fieldName}"]`, value});
            await lib.clickOnElementWaitPageClosed(transportDialog, 'button', OK_BUTTON);
            await waitForFieldValue(rowDialog, 'dispatch_config', title);
            await lib.clickOnElementWaitPageClosed(rowDialog, 'button', OK_BUTTON);
        };
        await configure(TYPES.email, 'email', EMAIL, `Dispatch to Email: ${EMAIL}`);
        await configure(TYPES.manual, 'instructions', 'E2E per Post', 'Dispatch manual: E2E per Post');
        const expectedRows = [
            `${TYPES.email} Dispatch to Email: ${EMAIL} (${TYPES.email})`,
            `${TYPES.manual} Dispatch manual: E2E per Post (${TYPES.manual})`,
        ].sort();
        expect((await getGridRows(customDialog)).sort()).toStrictEqual(expectedRows);
        await lib.clickOnElementWaitPageClosed(customDialog, 'button', OK_BUTTON);
        await waitForFieldValue(debitorDialog, 'edocument_dispatch_config', `${TYPES.email}, ${TYPES.manual}`);

        // reopen without saving
        const reopenedDialog = await openConfig(debitorDialog, 'edocument_dispatch_config');
        expect((await getGridRows(reopenedDialog)).sort()).toStrictEqual(expectedRows);
        await expectRowsFit(reopenedDialog);
        await lib.clickOnElementWaitPageClosed(reopenedDialog, 'button', CANCEL_BUTTON);

        await lib.clickOnElementWaitPageClosed(debitorDialog, 'button', OK_BUTTON);
        const debitor = await getDebitor();
        expect(debitor.edocument_dispatch_type).toBe('Sales_Model_EDocument_Dispatch_Custom');
        expect(debitor.edocument_dispatch_config.dispatch_configs
            .map((config) => config.dispatch_config.email || config.dispatch_config.instructions).sort())
            .toStrictEqual(['E2E per Post', EMAIL].sort());

        // reopen after saving
        const savedDebitorDialog = await openDebitor();
        const savedDialog = await openConfig(savedDebitorDialog, 'edocument_dispatch_config');
        expect((await getGridRows(savedDialog)).sort()).toStrictEqual(expectedRows);
        await expectRowsFit(savedDialog);
        const rowDialog = await openRow(savedDialog, TYPES.email);
        const transportDialog = await openConfig(rowDialog, 'dispatch_config');
        expect(await getFieldValue(transportDialog, 'email')).toBe(EMAIL);
        for (const dialog of [transportDialog, rowDialog, savedDialog, savedDebitorDialog]) {
            await lib.clickOnElementWaitPageClosed(dialog, 'button', CANCEL_BUTTON);
        }
    // NOTE: opens 13 dialogs - 45 seconds in the CI, more than the default timeout (60 seconds) on a busy runner
    }, 180000);

    test('dispatch a booked invoice with the manual config of its debitor', async () => {
        // manual dispatch with instructions and without document types
        const debitorDialog = await openDebitor();
        await selectDispatchType(debitorDialog, TYPES.manual, 'Dispatch manual: ');
        const configDialog = await openConfig(debitorDialog, 'edocument_dispatch_config');
        await lib.formFillInputField(configDialog, {selector: '[name="instructions"]', value: 'E2E per Post'});
        for (const documentType of ['Papierbeleg', 'eDokument']) {
            await lib.clickOnElementWithLabel(configDialog, '.x-grid3-cell-inner', documentType);
            await lib.clickOnElementWithLabel(configDialog, '.x-btn-text', 'Entferne Dokumenttyp');
        }
        expect(await getGridRows(configDialog)).toStrictEqual([]);
        await lib.clickOnElementWaitPageClosed(configDialog, 'button', OK_BUTTON);
        await waitForFieldValue(debitorDialog, 'edocument_dispatch_config', 'Dispatch manual: E2E per Post');
        await lib.clickOnElementWaitPageClosed(debitorDialog, 'button', OK_BUTTON);

        const invoice = await global.page.evaluate(async (customerId) => {
            const customer = await Tine.Sales.getCustomer(customerId);
            const product = (await Tine.Sales.searchProducts([], {limit: 1})).results[0];
            const invoice = await Tine.Sales.saveDocument_Invoice({customer_id: customer, recipient_id: customer.postal,
                positions: [{title: 'E2E', product_id: product.id, quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19, type: 'PRODUCT'}]});
            return Tine.Sales.saveDocument_Invoice({...invoice, invoice_status: 'BOOKED'});
        }, customer.id);
        expect(invoice.invoice_status).toBe('BOOKED');

        await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
        await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
        await dispatchInvoice(invoice.document_number);

        const historyPromise = lib.getNewWindow(lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'));
        historyPromise.catch(() => {});
        await lib.answerMessageBox(global.page, 'ok', {title: 'Manueller Versand erforderlich'});
        const historyDialog = await historyPromise;
        await lib.waitForAppReady(historyDialog);
        await historyDialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row')].some((row) => row.textContent.includes('E2E per Post')),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

        const dispatched = await global.page.evaluate(async (id) => Tine.Sales.getDocument_Invoice(id), invoice.id);
        expect(dispatched.invoice_status).toBe('MANUAL_DISPATCH');
        expect(dispatched.dispatch_history.map((entry) => entry.dispatch_report)).toStrictEqual(['E2E per Post']);
        await historyDialog.close();
    });

    test('dispatch a booked invoice by e-mail: the eDocument is sent', async () => {
        // e-mail config with the eDocument (no paper slip: no document service needed), sent with the dispatch account
        // of the division (the account of the test user if the division has none)
        const setup = await global.page.evaluate(async (customerId, email) => {
            const customer = await Tine.Sales.getCustomer(customerId);
            const debitor = customer.debitors[0];
            debitor.edocument_dispatch_type = 'Sales_Model_EDocument_Dispatch_Email';
            debitor.edocument_dispatch_config = {email, document_types: [{document_type: 'edocument'}]};
            await Tine.Sales.saveCustomer(customer);

            const division = await Tine.Sales.getDivision(debitor.division_id.id || debitor.division_id);
            const oldAccountId = division.dispatch_fm_account_id?.id || division.dispatch_fm_account_id || null;
            if (!oldAccountId) {
                const account = (await Tine.Felamimail.searchAccounts([], {})).results
                    .find((acc) => acc.user_id?.id === Tine.Tinebase.registry.get('currentAccount').accountId || acc.type === 'system');
                await Tine.Sales.saveDivision({...division, dispatch_fm_account_id: account.id});
            }

            const product = (await Tine.Sales.searchProducts([], {limit: 1})).results[0];
            const reloaded = await Tine.Sales.getCustomer(customerId);
            const invoice = await Tine.Sales.saveDocument_Invoice({customer_id: reloaded, recipient_id: reloaded.postal,
                positions: [{title: 'E2E Mail', product_id: product.id, quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19, type: 'PRODUCT'}]});
            const booked = await Tine.Sales.saveDocument_Invoice({...invoice, invoice_status: 'BOOKED'});
            return {invoice: booked, divisionId: division.id, oldAccountId, accountSet: !oldAccountId};
        }, customer.id, EMAIL);
        expect(setup.invoice.invoice_status).toBe('BOOKED');

        try {
            await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Rechnungen');
            await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
            // the server dispatches within the request (creates missing documents, sends the mail): a failure (e.g. a
            // document that can't be created) shows in its response, not in the invoice
            const response = global.page.waitForResponse(
                // fetchPostData(): postData() is not available in Firefox (WebDriver BiDi)
                async (res) => ((await res.request().fetchPostData()) || '').includes('"Sales.dispatchDocument"'),
                {timeout: 60000}
            );
            await dispatchInvoice(setup.invoice.document_number);
            const result = await (await response).json();
            expect(result.error?.message).toBeUndefined();
            expect(result.result).toBe(true);

            const dispatched = await global.page.evaluate(async (id) => Tine.Sales.getDocument_Invoice(id), setup.invoice.id);
            // eDocument not valid (validation service of the stack, if there is one): report attached
            expect(dispatched.attachments.map((node) => node.name).filter((name) => name.endsWith('.validation.html')))
                .toStrictEqual([]);
            const history = dispatched.dispatch_history.map((entry) => `${entry.type}: ${entry.dispatch_report}`);
            expect(history).toContain(`start: E-Mail an: ${EMAIL}`);
            expect(history.filter((entry) => entry.startsWith('fail'))).toStrictEqual([]);
            expect(dispatched.invoice_status).toBe('DISPATCHED');
            expect(dispatched.attached_documents.map((doc) => doc.type)).toStrictEqual(['edocument']);
        } finally {
            if (setup.accountSet) {
                await global.page.evaluate(async (divisionId) => {
                    const division = await Tine.Sales.getDivision(divisionId);
                    await Tine.Sales.saveDivision({...division, dispatch_fm_account_id: null});
                }, setup.divisionId);
            }
        }
    }, 120000);
});
