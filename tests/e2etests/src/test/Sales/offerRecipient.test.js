import lib from '../../lib/browser.js';

// The recipient of an offer is picked with the customer: the (default) billing address of the debitor of the
// division of the document category, like the recipient of an invoice. The recipient field of offers has no address
// type of its own (it is "billing" then) - it once offered only postal addresses and threw on the debitors.
// NOTE: "Angebote" are the document offers (feature documentOffersModule, on by default) - the legacy ones are
//       "Angebote (alt)".
const suffix = Math.round(Math.random() * 10000000);
const CUSTOMER = `E2E Offer Recipient ${suffix}`;
const BILLING_STREET = `Rechnungsweg ${suffix}`;
const POSTAL_STREET = `Poststr. ${suffix}`;

let ids = null;
let dialog = null;

beforeAll(async () => {
    await lib.getBrowser('Sales', 'Angebote');
    ids = await global.page.evaluate(async ({name, billingStreet, postalStreet}) => {
        // the debitor belongs to the division of the category a new offer starts with
        const defaultCategory = Tine.Sales.Model.Document_Offer.getDefaultData().document_category;
        const categoryId = defaultCategory?.id || defaultCategory;
        const category = categoryId ? await Tine.Sales.getDocument_Category(categoryId)
            : (await Tine.Sales.searchDocument_Categorys([], {})).results.find((c) => c.division_id);
        const divisionId = category.division_id?.id || category.division_id;
        const customer = await Tine.Sales.saveCustomer({
            name,
            postal: {name, street: postalStreet, postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name, division_id: divisionId,
                billing: [{name, street: billingStreet, postalcode: '20095', locality: 'Hamburg', countryname: 'DE', type: 'billing'}]}],
        });
        return {
            customer: customer.id,
            customerTitle: Tine.Tinebase.data.Record.setFromJson(customer, Tine.Sales.Model.Customer).getTitle(),
            category: category.id,
        };
    }, {name: CUSTOMER, billingStreet: BILLING_STREET, postalStreet: POSTAL_STREET});
});

afterAll(async () => {
    // not saved
    await dialog?.close();
    if (ids) {
        await global.page.evaluate(async ({customer}) => {
            await Tine.Sales.deleteCustomers([customer]);
        }, ids);
    }
    await lib.closeBrowser();
});

describe('Recipient of a new offer', () => {
    test('choosing the customer picks the billing address of its debitor as recipient', async () => {
        dialog = await lib.getEditDialog('Angebot hinzufügen', global.page, {selector: '.t-app-sales .x-btn-text'});
        // the test data is made for the category the dialog starts with
        await dialog.waitForFunction((category) => {
            const field = Ext.ComponentMgr.all.find((c) => c.name === 'document_category' && c.getValue);
            return field?.getValue() === category;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, ids.category);

        await lib.formFillComboField(dialog, {selector: 'input[name="customer_id"]', inputValue: CUSTOMER, itemValue: ids.customerTitle});

        // the dialog picks the recipient in its state check after the customer changed
        await dialog.waitForFunction((street) => document.querySelector('input[name="recipient_id"]')?.value.includes(street),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_DEFAULT')}, BILLING_STREET);
        const recipient = await dialog.$eval('input[name="recipient_id"]', (el) => el.value);
        expect(recipient).toContain(BILLING_STREET);
        expect(recipient).not.toContain(POSTAL_STREET);
    });
});
