import lib from '../../lib/browser.js';

// the module tree of Sales with the group "Belegpositionen" (the modules of the positions): the tree saves the clicked
// module for the user, the next start of Sales selects it again
// NOTE: a click on the group node itself was saved as module: the next start failed ("Cannot read properties of null
//       (reading 'filterToolbar')"). A module of the collapsed group was selected before its node was rendered: the next
//       start failed as well ("reading 'isVisible'"). Page errors fail the test (TEST_THROW_ON_PAGE_ERROR).
const APP = '.t-app-sales';
const TREE_NODE = `${APP} .tine-mainscreen-centerpanel-west .x-tree-node a span`;
const GROUP = 'Belegpositionen';
const MODULE = 'Rechnungspositionen';
const MODULE_NODE_ID = 'treenode-DocumentPosition_Invoice';
// the arrow of the group node (expand / collapse)
const GROUP_ARROW = `${APP} [ext\\:tree-node-id="modulenode-Document lines"] .x-tree-ec-icon`;
// the toolbar of the module shows its add action
const MODULE_ADD_ACTION = 'Rechnungsposition hinzufügen';

const isStateRequest = (request) => (request.postData() || '').includes('"Tinebase.setState"')
    && (request.postData() || '').includes('moduletree');

// the selected node of the module tree
const getSelectedNode = () => global.page.evaluate((app) => [...document.querySelectorAll(`${app} .tine-mainscreen-centerpanel-west .x-tree-selected a span`)]
    .filter((el) => el.offsetParent).map((el) => el.textContent.trim()), APP);

const waitForModuleShown = () => global.page.waitForFunction((app, label) => [...document.querySelectorAll(`${app} .x-btn-text`)]
    .some((el) => el.offsetParent && el.textContent.trim() === label), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, APP, MODULE_ADD_ACTION);

// the next start of Sales: it applies the saved state of the module tree
const reloadSales = async () => {
    await global.page.reload({waitUntil: 'domcontentloaded'});
    await lib.waitForAppReady(global.page);
    await global.page.waitForFunction((selector) => [...document.querySelectorAll(selector)].some((el) => el.offsetParent),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, TREE_NODE);
};

beforeAll(async () => {
    await lib.getBrowser('Sales');
});

afterAll(async () => {
    // a module outside of the group, as most tests of Sales expect
    if (global.page) {
        const saved = global.page.waitForRequest(isStateRequest, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}).catch(() => {});
        await lib.clickOnElementWithLabel(global.page, TREE_NODE, 'Produkte').catch(() => {});
        await saved;
    }
    await lib.closeBrowser();
});

describe('module tree of Sales with a group of modules', () => {
    test('a module of the group is selected again at the next start', async () => {
        // the arrow of the group (it opens the group without clicking the group node) - if the group is collapsed: the
        // state of the user may have it expanded already
        if (await global.page.$(`${GROUP_ARROW}[class*="-plus"]`)) {
            // the tree saves its state on the expand of the group as well (stateEvents, delayed) - done before the
            // state of the module, which is saved on its click
            const expandSaved = global.page.waitForResponse((response) => isStateRequest(response.request()),
                {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
            await lib.clickOnElement(global.page, GROUP_ARROW);
            await expandSaved;
        }
        await global.page.waitForSelector(`${GROUP_ARROW}[class*="-minus"]`, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        const saved = global.page.waitForResponse((response) => isStateRequest(response.request())
            && response.request().postData().includes(MODULE_NODE_ID), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await lib.clickOnElementWithLabel(global.page, TREE_NODE, MODULE);
        await saved;
        await waitForModuleShown();

        await reloadSales();
        await waitForModuleShown();
        expect(await getSelectedNode()).toEqual([MODULE]);
    });

    test('a module of a collapsed group is selected at the next start', async () => {
        // the state as the tree saved it with the group collapsed (seen after some starts of Sales)
        const saved = global.page.waitForResponse((response) => isStateRequest(response.request())
            && response.request().postData().includes(MODULE_NODE_ID), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await global.page.evaluate((nodeId) => {
            const tree = Ext.ComponentMgr.all.items.find((cmp) => cmp instanceof Tine.widgets.ContentTypeTreePanel
                && cmp.app?.appName === 'Sales');
            Ext.state.Manager.set(tree.getStateId(), {
                expanded: tree.getRootNode().childNodes.map(() => false),
                selected: nodeId,
            });
        }, MODULE_NODE_ID);
        await saved;

        await reloadSales();
        await waitForModuleShown();
        expect(await getSelectedNode()).toEqual([MODULE]);
    });

    test('a click on the group node keeps the module of the next start', async () => {
        await lib.clickOnElementWithLabel(global.page, TREE_NODE, GROUP);
        // the tree saves its state on the collapse of a group, with the module it takes as selected - the group node
        // after the click before the fix
        const saved = global.page.waitForResponse((response) => isStateRequest(response.request()),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await lib.clickOnElement(global.page, GROUP_ARROW);
        await saved;

        await reloadSales();
        await waitForModuleShown();
        expect(await getSelectedNode()).toEqual([MODULE]);
    });
});
