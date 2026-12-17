import lib from '../../lib/browser.js';

// The positions grid of a sales document doesn't show the column of the linked product by default (a shy field). The
// product of a position is an icon in front of its title then: its tooltip names the product, a click opens it. Shown
// with the column menu, the column is "Sales-Produkt" with the product icon (not to be mixed up with the title column
// "Bezeichnung", the product or service of the position), and the icon at the title is gone.
// NOTE: credits - no other test uses them: the test shows the product column, the positions grid of each document
//       type saves its columns for the user (the other tests open invoices with the product column hidden, a shown
//       column moves their cells). Not orders: their module isn't shown on every installation.
const suffix = Math.round(Math.random() * 10000000);
const TITLE = `E2E Positions Product ${suffix}`;
const PRODUCT = `E2E Linked Product ${suffix}`;
const WITH_PRODUCT = 'position with product';
const WITHOUT_PRODUCT = 'position without product';

let ids = null;
let dialog = null;

// the product column of the positions grid (its header if shown, the cell of each position) and the product icons at
// the titles - to wait for and to report
const getGridState = () => dialog.evaluate((titles) => {
    const rows = [...document.querySelectorAll('.x-grid3-row')].filter((el) => el.offsetParent);
    const rowOf = (title) => rows.find((el) => el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
    const grid = rowOf(titles[0])?.closest('.x-grid-panel');
    const header = grid?.querySelector('.x-grid3-hd-row .x-grid3-hd-product_id');
    return {
        productHeader: header?.offsetWidth ? header.textContent.trim() : null,
        rows: titles.map((title) => {
            const row = rowOf(title);
            const cell = row?.querySelector('.x-grid3-td-product_id');
            return {
                title,
                icon: !!row?.querySelector('.sales-document-positiongrid-title .sales-document-positiongrid-product .tine-recordclass-gridicon'),
                productCell: cell?.offsetWidth ? cell.textContent.trim() : null,
            };
        }),
    };
}, [WITH_PRODUCT, WITHOUT_PRODUCT]);

// waits until the grid shows the expected state, reports the state instead of a timeout
const expectGridState = async (expected) => {
    try {
        await dialog.waitForFunction((expected) => {
            const rows = [...document.querySelectorAll('.x-grid3-row')].filter((el) => el.offsetParent);
            const rowOf = (title) => rows.find((el) => el.querySelector('.sales-document-positiongrid-title')?.textContent.trim() === title);
            const grid = rowOf(expected.rows[0].title)?.closest('.x-grid-panel');
            const header = grid?.querySelector('.x-grid3-hd-row .x-grid3-hd-product_id');
            const productHeader = header?.offsetWidth ? header.textContent.trim() : null;
            return grid && productHeader === expected.productHeader && expected.rows.every(({title, icon, productCell}) => {
                const row = rowOf(title);
                const cell = row?.querySelector('.x-grid3-td-product_id');
                return row && icon === !!row.querySelector('.sales-document-positiongrid-product .tine-recordclass-gridicon')
                    && productCell === (cell?.offsetWidth ? cell.textContent.trim() : null);
            });
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, expected);
    } catch (e) {
        expect(await getGridState()).toEqual(expected);
        throw e;
    }
};

// shows / hides the product column with the column menu: header menu of the title column -> "Spalten" -> "Sales-Produkt"
const toggleProductColumn = async () => {
    const header = await dialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-hd-row .x-grid3-hd-title')]
        .find((el) => el.offsetWidth), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    // the menu button of a header shows while the mouse is over it
    await header.hover();
    const button = await dialog.waitForFunction((hd) => {
        const btn = hd.querySelector('.x-grid3-hd-btn');
        return btn?.offsetWidth ? btn : null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, header);
    await button.click();
    const columnsItem = await dialog.waitForFunction(() => [...document.querySelectorAll('.x-menu-item')]
        .find((el) => el.textContent.trim() === 'Spalten' && el.checkVisibility({visibilityProperty: true})),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    await columnsItem.hover();
    await lib.clickOnElementWithLabel(dialog, '.x-menu-item', 'Sales-Produkt');
    // the column menu stays open after a click on a column
    await dialog.keyboard.press('Escape');
};

beforeAll(async () => {
    await lib.getBrowser('Sales');
    ids = await global.page.evaluate(async ({title, productName, withProduct, withoutProduct}) => {
        const division = (await Tine.Sales.searchDivisions([], {limit: 1})).results[0];
        const customer = await Tine.Sales.saveCustomer({
            name: title,
            postal: {name: title, street: 'Teststr. 1', postalcode: '20095', locality: 'Hamburg', countryname: 'DE'},
            debitors: [{name: title, division_id: division.id}],
        });
        const product = await Tine.Sales.saveProduct({
            name: ['de', 'en'].map((language) => ({language, text: productName})),
            salesprice: 10,
        });
        const positions = [[withProduct, product.id], [withoutProduct, null]].map(([posTitle, productId], i) => ({
            title: posTitle, pos_number: String(i + 1), sorting: (i + 1) * 10000, type: 'PRODUCT', product_id: productId,
            quantity: 1, unit_price: 10, unit_price_type: 'net', sales_tax_rate: 19,
        }));
        const credit = await Tine.Sales.saveDocument_Credit({
            document_title: title, customer_id: customer, recipient_id: customer.postal, positions,
        });
        return {credit: credit.id, customer: customer.id, product: product.id};
    }, {title: TITLE, productName: PRODUCT, withProduct: WITH_PRODUCT, withoutProduct: WITHOUT_PRODUCT});
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Gutschriften');
    // the quick filter loads the grid with the credit of the test (a load of all credits may meet records other tests
    // change meanwhile)
    await lib.setQuickFilter(global.page, '.t-app-sales', TITLE);
});

afterAll(async () => {
    await dialog?.close();
    await global.page.evaluate(async ({credit, customer, product}) => {
        await Tine.Sales.deleteDocument_Credits([credit]);
        await Tine.Sales.deleteCustomers([customer]);
        await Tine.Sales.deleteProducts([product]);
    }, ids);
    // after the data: an error dialog left by a failed test would block the quick filter
    await lib.setQuickFilter(global.page, '.t-app-sales', '');
    await lib.closeBrowser();
});

test('the linked product is an icon at the title, or the column "Sales-Produkt" when it is shown', async () => {
    dialog = await lib.getEditDialog(TITLE, null,
        {selector: '.t-app-sales .x-grid3-cell-inner', clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

    // by default: no product column, the icon in front of the title of the position with a product only
    await expectGridState({productHeader: null, rows: [
        {title: WITH_PRODUCT, icon: true, productCell: null},
        {title: WITHOUT_PRODUCT, icon: false, productCell: null},
    ]});

    // the tooltip of the icon names the product
    const icon = await dialog.waitForFunction(() => [...document.querySelectorAll('.sales-document-positiongrid-product .tine-recordclass-gridicon')]
        .find((el) => el.offsetWidth), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    await icon.hover();
    await dialog.waitForFunction((text) => [...document.querySelectorAll('.x-tip')]
        .some((el) => el.checkVisibility({visibilityProperty: true}) && el.textContent.trim() === text),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, `Verknüpftes Produkt: ${PRODUCT}`);

    // shown: the column "Sales-Produkt" with the product, no icon at the title
    await toggleProductColumn();
    await expectGridState({productHeader: 'Sales-Produkt', rows: [
        {title: WITH_PRODUCT, icon: false, productCell: PRODUCT},
        {title: WITHOUT_PRODUCT, icon: false, productCell: ''},
    ]});

    // hidden again (the saved columns of the test user as before): the icon is back
    await toggleProductColumn();
    await expectGridState({productHeader: null, rows: [
        {title: WITH_PRODUCT, icon: true, productCell: null},
        {title: WITHOUT_PRODUCT, icon: false, productCell: null},
    ]});
});
