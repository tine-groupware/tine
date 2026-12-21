import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

// "Abbrechen" in an edit dialog without any change of the user must close it without asking "Seite verlassen?".
// The dialogs below asked although nothing was changed:
// - group: the dialog replaced the id of the address book by its data (a change of the representation only)
// - absence: the account picker gave '', the dialog undefined (both empty)
// - new product position: the default unit was set after the dialog took over the values of the new position
// - heading / text position: their hidden price fields gave 0 instead of nothing
// see Tine.widgets.dialog.EditDialog.getUnsavedChanges

beforeAll(async () => {
    await lib.getBrowser('Adressbuch', 'Gruppen');
});

/**
 * opens the app (its title in the app menu) and its module (text in the west panel)
 *
 * @param {string} app
 * @param {string} module
 * @returns {Promise<string>} the class of the app, e.g. 't-app-sales'
 */
const openModule = async (app, module) => {
    await lib.openAppMenu(page);
    await expectPuppeteer(page).toClick('div.application-menu-item__text', {text: app});
    await lib.closeModalDialogs(page);
    const timeout = lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');
    const appClass = await page.waitForFunction((title) => {
        const active = Tine.Tinebase.MainScreen?.getActiveApp();
        return active?.getTitle() === title ? `t-app-${active.appName.toLowerCase()}` : false;
    }, {timeout}, app).then((handle) => handle.jsonValue());

    const westSelector = `.${appClass} .tine-mainscreen-centerpanel-west`;
    await lib.clickOnElementWithLabel(page, `${westSelector} .x-tree-node a span`, module);
    await page.waitForFunction((sel, label) => Array.from(document.querySelectorAll(`${sel} .x-tree-selected`))
        .some((node) => node.textContent.replace(/\s+/g, ' ').trim() === label), {timeout}, westSelector, module);
    await lib.waitForAppReady(page);
    return appClass;
};

/**
 * clicks "Abbrechen" in the dialog and expects it to close without a question
 *
 * @param {puppeteer.Page} dialog
 */
const cancelWithoutQuestion = async (dialog) => {
    // the dialog takes over the values of the record shortly after it is loaded, the user can't be faster
    await lib.waitForAppReady(dialog);
    try {
        await lib.clickOnElementWaitPageClosed(dialog, 'button', 'Abbrechen');
    } catch (err) {
        const question = dialog.isClosed() ? null : await dialog.evaluate(() => document.querySelector('.modal.vue-message-box')?.innerText?.replace(/\s+/g, ' ').trim());
        throw new Error(`the dialog didn't close on "Abbrechen"${question ? `, it asked: ${question}` : ''}`, {cause: err});
    }
};

describe('Cancel an edit dialog without changes', () => {
    test('edit a group', async () => {
        const row = '.t-app-addressbook .t-contenttype-list .x-grid3-row';
        await lib.waitForElement(page, row, {visible: true});
        const dialogPromise = lib.getNewWindow();
        await expectPuppeteer(page).toClick(`${row} .x-grid3-cell-inner`, {text: 'Users', count: 2});
        const dialog = await dialogPromise;
        await cancelWithoutQuestion(dialog);
    });

    test('add an absence', async () => {
        const appClass = await openModule('Human Resources', 'Abwesenheiten');
        const dialog = await lib.getEditDialog('Abwesenheit hinzufügen', page, {selector: `.${appClass} .tine-mainscreen-centerpanel-north .x-btn-text`});
        await cancelWithoutQuestion(dialog);
    });
});

describe('Cancel a position dialog of an invoice without changes', () => {
    const TITLE = `E2E Cancel Position ${Math.round(Math.random() * 10000000)}`;
    let ids = null;
    let invoiceDialog = null;

    // selects the row of a position: a click on its number cell (also empty for headings and texts)
    // NOTE: the title cell of a text shows its description too
    const selectPosition = async (title) => {
        const cell = await invoiceDialog.evaluateHandle((title) => [...document.querySelectorAll('.x-grid3-row')]
            .find((row) => row.offsetParent && row.querySelector('.x-grid3-col-title')?.textContent.trim().startsWith(title))
            ?.querySelector('.x-grid3-td-pos_number'), title);
        await cell.click();
        await invoiceDialog.waitForFunction((title) => [...document.querySelectorAll('.x-grid3-row-selected')]
            .some((row) => row.querySelector('.x-grid3-col-title')?.textContent.trim().startsWith(title)),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, title);
    };

    beforeAll(async () => {
        await openModule('Sales', 'Rechnungen');
        ids = await page.evaluate(async (title) => {
            const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
            const customer = await Tine.Sales.saveCustomer({
                name: title,
                postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
                debitors: [{name: title, division_id: division.id}],
            });
            const positions = [
                {title: 'heading', sorting: 10000, type: 'HEADING'},
                {title: 'product', pos_number: '1', sorting: 20000, type: 'PRODUCT', quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19},
                {title: 'text', sorting: 30000, type: 'TEXT', description: 'some text'},
            ];
            const invoice = await Tine.Sales.saveDocument_Invoice({
                document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
            });
            return {invoice: invoice.id, customer: customer.id};
        }, TITLE);
        await lib.setQuickFilter(page, '.t-app-sales', TITLE);
        invoiceDialog = await lib.getEditDialog(TITLE, null,
            {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
        await invoiceDialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-col-title')]
            .some((el) => el.offsetParent && el.textContent.trim().startsWith('text')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    });

    afterAll(async () => {
        await invoiceDialog?.close();
        if (ids) {
            await page.evaluate(async ({invoice, customer}) => {
                await Tine.Sales.deleteDocument_Invoices([invoice]);
                await Tine.Sales.deleteCustomers([customer]);
            }, ids);
        }
        await lib.setQuickFilter(page, '.t-app-sales', '');
    });

    test('add a position', async () => {
        const dialog = await lib.getEditDialog('Rechnungsposition erstellen', invoiceDialog);
        await cancelWithoutQuestion(dialog);
    });

    test.each(['heading', 'product', 'text'])('edit the position "%s"', async (title) => {
        await selectPosition(title);
        const dialog = await lib.getEditDialog('Rechnungsposition bearbeiten', invoiceDialog);
        await cancelWithoutQuestion(dialog);
    });
});

afterAll(async () => {
    await lib.closeBrowser();
});
